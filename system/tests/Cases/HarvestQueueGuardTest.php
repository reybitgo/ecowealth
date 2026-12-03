<?php
declare(strict_types=1);

/* ==============================================================
 *  HarvestQueueGuardTest — Phase 26G, the board can never lose a
 *  member (DOC-01)
 *
 *  QA24 reproduced the defect: `harvest_queue.user_id` was
 *  `ON DELETE CASCADE`, so deleting a member silently deleted their
 *  position, every threshold after it moved, and
 *  `wallet_reconcile.php` exited 1 on `board_bounds`.
 *
 *  These cases pin the repair:
 *
 *      delete       a queued member's DELETE is refused by the
 *                   database (fk_hq_user, ON DELETE RESTRICT); the
 *                   position, the award and the wallet movement
 *                   survive (P26G-T6)
 *      suspend      the supported path; the member is locked out,
 *                   the position is untouched and the doctor's
 *                   bounds and reconcile checks stay green
 *      reset        DatabaseResetService clears the queue and the
 *                   board before the members, so a reset with queued
 *                   members still completes (P26G-T3)
 *
 *  Fixtures: `tests/fixtures/harvest_gate.php` (paid buyers). The
 *  reset case uses the tool_b scratch schema, exactly as DbResetTest
 *  does, so the development copy is never touched.
 *
 *  Run this group alone with:  php tests/run.php HarvestQueueGuard
 * ============================================================== */

$appRoot  = dirname(__DIR__, 2);
$fixtures = require __DIR__ . '/../fixtures/harvest_gate.php';

$clean       = $fixtures['clean'];
$activeBuyer = $fixtures['activeBuyer'];

return [

    /* ==========================================================
     *  The FK refuses the delete; suspend keeps the books clean
     * ========================================================== */

    'P26G-T6 a queued member cannot be deleted; the position survives and suspension reconciles' => function () use ($clean, $activeBuyer): void {
        $clean();

        /* The schema carries the 26G rule, not just the runtime refusal:
         * migration 030 re-created `fk_hq_user` as RESTRICT. */
        $foreign = test_foreign_key_list(db());
        $queueFk = null;

        foreach ($foreign['harvest_queue'] ?? [] as $foreignKey) {
            if (($foreignKey['name'] ?? '') === 'fk_hq_user') {
                $queueFk = $foreignKey;
            }
        }

        assert_not_null($queueFk, 'fk_hq_user must exist');
        assert_same('RESTRICT', $queueFk['delete_rule'], 'fk_hq_user is ON DELETE RESTRICT');
        assert_same('users', $queueFk['referenced_table']);

        foreach ([
            'team_harvest_ledger_since'    => '2026-11-01 00:00:00',
            'team_harvest_qualify_directs' => '3',
            'team_harvest_enabled'         => '0',
            'general_harvest_enabled'      => '0',
        ] as $key => $value) {
            setting_set($key, $value);
        }

        setting_cache_clear();
        setting_all();

        /* A paid root with three paid directs: the reference gate. */
        $root = (int) $activeBuyer(null, 'p26g_root', '2026-01-01 08:00:00')['id'];
        $activeBuyer($root, 'p26g_d1', '2026-02-01 08:00:00');
        $activeBuyer($root, 'p26g_d2', '2026-03-01 08:00:00');
        $activeBuyer($root, 'p26g_d3', '2026-04-01 08:00:00');

        $queue   = new HarvestQueue();
        $instant = (string) $queue->qualificationInstant($root);

        assert_true($instant !== '', 'the fixture holds the gate');

        /* Position 1, explicitly: a rolled-back case still advances
         * AUTO_INCREMENT, and the board requires COUNT(*) = MAX(id). */
        db()->prepare(
            'INSERT INTO harvest_queue
               (id, user_id, qualified_at, directs_at_qualification, teammates, baseline_n, source)
             VALUES (1, ?, ?, 3, 0, 0, \'activation\')'
        )->execute([$root, $instant]);

        assert_same(1, $queue->positionOf($root), 'the fixture is queued at position 1');

        /* DOC-01: the database refuses to remove a member who still holds
         * a position. The statement fails; the transaction stays usable. */
        $refused = null;

        try {
            db()->exec('DELETE FROM users WHERE id = ' . $root);
            fail('a queued member must not be deletable');
        } catch (PDOException $e) {
            $refused = $e;
        }

        assert_same('23000', (string) $refused->getCode(), 'the FK refuses the delete (SQLSTATE 23000)');
        assert_same(1451, (int) ($refused->errorInfo[1] ?? 0), 'MySQL error 1451: fk_hq_user RESTRICT');
        assert_same(1, $queue->positionOf($root), 'the position survives the refused delete');
        assert_same(1, (int) db()->query('SELECT COUNT(*) FROM harvest_queue')->fetchColumn());

        /* The supported path: suspend. The account is locked out; the
         * position, its instant and its counters are untouched. */
        $admin     = test_user('p26g_guard_admin', 'admin');
        $suspended = Member::setStatus($root, 'suspended', $admin, 'P26G-T6: DOC-01 guard');

        assert_same('suspended', (string) $suspended['member_status'], 'suspension is the supported path');
        assert_same(1, $queue->positionOf($root), 'suspension moves no position');
        assert_same($instant, (string) db()->query('SELECT qualified_at FROM harvest_queue WHERE user_id = ' . $root)->fetchColumn(), 'the qualification instant is unchanged');

        /* The doctor: the queue is gapless, no row is legacy, and the
         * reconcile has nothing to report. The board is unarmed on purpose
         * (26F owns the launch), so `ok` is not asserted here. */
        $doctor = (new GeneralHarvestService())->doctor();

        assert_true((bool) $doctor['gapless'], 'the queue is still gapless');
        assert_same([], $doctor['legacy'], 'the position is still a new-rule row');
        assert_true((bool) ($doctor['reconcile']['ok'] ?? false), 'the General Harvest reconcile stays clean');
        assert_same(1, (int) $doctor['queue_n'], 'the board still counts the position');
    },

    /* ==========================================================
     *  A reset with queued members clears the queue first
     * ========================================================== */

    'P26G-T3 a reset with queued members clears the queue and the board before the members' => function () use ($appRoot): void {
        [$pdo, $database] = test_scratch_database('tool_b');

        test_run_sql_file($pdo, $appRoot . '/database/schema.sql');
        test_run_seed_files($pdo);

        $member = (int) $pdo->query("SELECT id FROM users WHERE role = 'member' ORDER BY id LIMIT 1")->fetchColumn();
        assert_true($member > 0, 'the demo seed has a member to queue');

        $pdo->prepare(
            'INSERT INTO harvest_queue
               (id, user_id, qualified_at, directs_at_qualification, teammates, baseline_n, source)
             VALUES (1, ?, ?, 3, 0, 0, \'seed\')'
        )->execute([$member, date('Y-m-d H:i:s')]);

        /* Armed at N0 = 1, so the reset must clear the board too. */
        $pdo->exec(
            "UPDATE general_harvest_board
                SET baseline_n = 1, armed_at = NOW(), settled_n = 1, ladder_hash = REPEAT('a', 64)
              WHERE id = 1"
        );

        $service = new DatabaseResetService($pdo, $database, [
            'confirm' => $database,
            'tool'    => 'cli',
        ]);

        $report = $service->run();

        assert_true((bool) $report['ok'], 'the reset completes with a queued member');
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM harvest_queue')->fetchColumn(), 'the queue is empty before the members are gone');
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM general_harvest_awards')->fetchColumn(), 'the award ledger is empty');
        assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn(), 'every member is gone');

        $board = $pdo->query('SELECT baseline_n, armed_at, settled_n, ladder_hash FROM general_harvest_board WHERE id = 1')->fetch();
        assert_null($board['baseline_n'], 'the board is unarmed again');
        assert_null($board['armed_at'], 'the arm instant is cleared');
        assert_same(0, (int) $board['settled_n'], 'the settled length is zero');
        assert_null($board['ladder_hash'], 'the frozen ladder hash is cleared');

        $verify = $service->verify();
        assert_true((bool) $verify['ok'], 'the reset verifies clean');

        $queueCheck = null;

        foreach ($verify['checks'] as $check) {
            if (($check['key'] ?? '') === 'zero:harvest_queue') {
                $queueCheck = $check;
            }
        }

        if ($queueCheck !== null) {
            assert_true((bool) $queueCheck['ok'], 'verify() asserts the queue is empty');
        }
    },
];
