<?php
declare(strict_types=1);

/* ==============================================================
 *  GeneralHarvestSeedTest — Phase 26E, the seed, the rebuild and the
 *  legacy-gate detector
 *
 *  The seed and the live activation hook must name the same members at
 *  the same instant (R8). These cases prove the reconstruction, the
 *  refusal an old-rule queue earns, and the repair drill:
 *
 *      mixed     a paid-early, paid-late, suspended and free tree; only
 *                the three qualifiers are seeded, at their canonical
 *                instants (P26E-T10)
 *      ties      a sponsor and a buyer at the same instant keep the
 *                ancestor-first order (P26E-T11)
 *      frozen    a seed, --force and --rebuild never rewrite a live row
 *                (P26E-T12)
 *      legacy    --legacy, rebuild and the arm name an old-rule row; the
 *                arm writes nothing (P26E-T13)
 *      repair    a drifted counter is repaired without moving a position
 *                (P26E-T15)
 *
 *  Fixtures: `tests/fixtures/harvest_gate.php`.
 *
 *  Run this group alone with:  php tests/run.php GeneralHarvestSeed
 * ============================================================== */

$appRoot  = dirname(__DIR__, 2);
$fixtures = require __DIR__ . '/../fixtures/harvest_gate.php';

$clean          = $fixtures['clean'];
$account        = $fixtures['account'];
$activeBuyer    = $fixtures['activeBuyer'];
$paidLate       = $fixtures['paidLate'];
$suspendedBuyer = $fixtures['suspendedBuyer'];
$oldGateQueue   = $fixtures['oldGateQueue'];
$queueCount     = $fixtures['queueCount'];
$row            = $fixtures['row'];

/** The live hook's precondition, without reconstructing a queue. */
$arm = static function (): void {
    setting_set('team_harvest_ledger_since', '2026-11-01 00:00:00');
    setting_set('team_harvest_enabled', '0');
    setting_set('general_harvest_enabled', '0');
    setting_set('team_harvest_qualify_directs', '3');
    setting_cache_clear();
    setting_all();
};

/** Leave the queue unseeded (the hook is inert). */
$disarm = static function (): void {
    setting_set('team_harvest_ledger_since', '');
    setting_set('team_harvest_enabled', '0');
    setting_set('general_harvest_enabled', '0');
    setting_set('team_harvest_qualify_directs', '3');
    setting_cache_clear();
    setting_all();
};

return [

    /* ==========================================================
     *  Mixed fixture: the same members as the live path (T10)
     * ========================================================== */

    'P26E-T10 the seed queues only the active-buyer qualifiers, at their instants' => function () use ($clean, $disarm, $account, $activeBuyer, $paidLate, $suspendedBuyer, $queueCount): void {
        $clean();
        $disarm();

        /* R: paid early, three paid directs, the third in April. */
        $root = (int) $activeBuyer(null, 'p26e_root', '2026-01-01 08:00:00')['id'];
        $activeBuyer($root, 'p26e_root_d1', '2026-02-01 08:00:00');
        $activeBuyer($root, 'p26e_root_d2', '2026-03-01 08:00:00');
        $activeBuyer($root, 'p26e_root_d3', '2026-04-01 08:00:00');
        $account('p26e_root_free_d4', $root);   // a free fourth direct changes nothing

        /* S: suspended after paying; the purchase still qualifies. */
        $suspended = (int) $suspendedBuyer(null, 'p26e_suspended', '2026-01-01 08:00:00')['id'];
        $activeBuyer($suspended, 'p26e_susp_d1', '2026-01-02 08:00:00');
        $activeBuyer($suspended, 'p26e_susp_d2', '2026-01-03 08:00:00');
        $activeBuyer($suspended, 'p26e_susp_d3', '2026-01-04 08:00:00');

        /* L: registered free, paid late — the later purchase is the instant. */
        $late = $account('p26e_late');
        $activeBuyer($late, 'p26e_late_d1', '2026-01-10 08:00:00');
        $activeBuyer($late, 'p26e_late_d2', '2026-01-11 08:00:00');
        $activeBuyer($late, 'p26e_late_d3', '2026-01-12 08:00:00');
        $paidLate($late, '2026-05-01 08:00:00', 'ewallet');

        /* F: three free directs and a free account — never a candidate. */
        $free = $account('p26e_free');
        $account('p26e_free_d1', $free);
        $account('p26e_free_d2', $free);
        $account('p26e_free_d3', $free);

        $rules  = new HarvestQueue();
        $result = $rules->seed();

        assert_true((bool) $result['ok']);
        assert_same(3, $queueCount(), 'exactly the three active-buyer qualifiers are seeded');

        $rows = db()->query('SELECT user_id, qualified_at, source FROM harvest_queue ORDER BY id')->fetchAll();

        assert_same(
            [$suspended, $root, $late],
            array_map('intval', array_column($rows, 'user_id')),
            'the order is the canonical instant: January, April, May'
        );

        foreach ($rows as $seeded) {
            assert_same('seed', (string) $seeded['source']);
            assert_same(
                $rules->qualificationInstant((int) $seeded['user_id']),
                (string) $seeded['qualified_at'],
                'a seeded row and the live predicate use one instant (R8)'
            );
        }

        assert_same('2026-01-04 08:00:00', (string) $rows[0]['qualified_at']);
        assert_same('2026-04-01 08:00:00', (string) $rows[1]['qualified_at']);
        assert_same('2026-05-01 08:00:00', (string) $rows[2]['qualified_at']);
        assert_null($rules->positionOf($free), 'a free tree is never queued');
    },

    /* ==========================================================
     *  Ties are ancestor-first (T11)
     * ========================================================== */

    'P26E-T11 a tie keeps the ancestor-first order the live path produces' => function () use ($clean, $disarm, $activeBuyer): void {
        $clean();
        $disarm();

        $root = (int) $activeBuyer(null, 'p26e_tie_root', '2026-06-01 08:00:00')['id'];
        $activeBuyer($root, 'p26e_tie_s1', '2026-06-01 08:00:00');
        $activeBuyer($root, 'p26e_tie_s2', '2026-06-01 08:00:00');

        /* The buyer is the sponsor's third direct and qualifies on the same
         * instant, with three directs of its own at that instant. */
        $buyer = (int) $activeBuyer($root, 'p26e_tie_buyer', '2026-06-01 08:00:00')['id'];
        $activeBuyer($buyer, 'p26e_tie_b1', '2026-06-01 08:00:00');
        $activeBuyer($buyer, 'p26e_tie_b2', '2026-06-01 08:00:00');
        $activeBuyer($buyer, 'p26e_tie_b3', '2026-06-01 08:00:00');

        $result = (new HarvestQueue())->seed();

        assert_true((bool) $result['ok']);
        assert_same(2, (int) $result['inserted']);

        $rows = db()->query('SELECT user_id FROM harvest_queue ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

        assert_same([(string) $root, (string) $buyer], array_map('strval', $rows), 'the ancestor is position 1');
        assert_true(
            (int) $result['positions'][0]['user_id'] === $root,
            'the seed report agrees with the rows'
        );
    },

    /* ==========================================================
     *  A fact is never rewritten (T12)
     * ========================================================== */

    'P26E-T12 a seed, --force and a rebuild never rewrite a live fact' => function () use ($clean, $disarm, $arm, $activeBuyer): void {
        $clean();
        $disarm();

        $root = (int) $activeBuyer(null, 'p26e_frozen_root', '2026-01-01 08:00:00')['id'];
        $activeBuyer($root, 'p26e_frozen_d1', '2026-02-01 08:00:00');
        $activeBuyer($root, 'p26e_frozen_d2', '2026-03-01 08:00:00');
        $activeBuyer($root, 'p26e_frozen_d3', '2026-04-01 08:00:00');

        $rules = new HarvestQueue();
        assert_true((bool) $rules->seed()['ok']);

        $before = db()->query('SELECT id, user_id, qualified_at, teammates, baseline_n, source FROM harvest_queue ORDER BY id')->fetchAll();

        $forced = $rules->seed(false, false, true);
        assert_true((bool) $forced['ok']);
        assert_same(0, (int) $forced['inserted'], '--force appends nothing to a clean queue');

        $rebuilt = $rules->rebuild(false, true);
        assert_true((bool) $rebuilt['ok']);
        assert_same([], $rebuilt['legacy']);

        assert_same(
            $before,
            db()->query('SELECT id, user_id, qualified_at, teammates, baseline_n, source FROM harvest_queue ORDER BY id')->fetchAll(),
            'rows, positions, instants and baselines are facts'
        );

        /* A later live qualification is appended after them, never before. */
        $arm();
        $later = $activeBuyer(null, 'p26e_frozen_later', '2026-07-01 08:00:00');
        $activeBuyer((int) $later['id'], 'p26e_frozen_l1', '2026-07-02 08:00:00');
        $activeBuyer((int) $later['id'], 'p26e_frozen_l2', '2026-07-03 08:00:00');
        $activeBuyer((int) $later['id'], 'p26e_frozen_l3', '2026-07-04 08:00:00');

        assert_not_null($rules->qualifyOne((int) $later['id']));

        $rules->rebuild(false, true);

        $after = db()->query('SELECT id, user_id, qualified_at, teammates, baseline_n, source FROM harvest_queue ORDER BY id')->fetchAll();

        assert_same(
            $before,
            array_slice($after, 0, count($before)),
            'a repair never renumbers or re-instantiates an existing row'
        );
    },

    /* ==========================================================
     *  The old queue is reported, and the arm refuses it (T13)
     * ========================================================== */

    'P26E-T13 a legacy row is named by --legacy, the rebuild and the arm' => function () use ($appRoot, $clean, $arm, $account): void {
        $clean();
        $arm();   // seeded, stream off, board unarmed

        /* A member the old rule queued with no purchase and no directs: the
         * new predicate cannot reproduce their row. Position 1 is explicit so
         * the queue is gapless and the legacy refusal is the one under test. */
        $legacyMember = $account('p26e_legacy_member');

        db()->prepare(
            "INSERT INTO harvest_queue
               (id, user_id, qualified_at, directs_at_qualification, teammates, baseline_n, source)
             VALUES (1, ?, '2026-01-01 00:00:00', 3, 0, 0, 'registration')"
        )->execute([$legacyMember]);

        $rules  = new HarvestQueue();
        $legacy = $rules->legacyRows();

        assert_count(1, $legacy);
        assert_same('legacy_gate', (string) $legacy[0]['reason']);
        assert_same($legacyMember, (int) $legacy[0]['user_id']);

        $rebuild = $rules->rebuild();
        assert_false((bool) $rebuild['ok']);
        assert_count(1, $rebuild['legacy']);
        assert_same([], $rebuild['drift'], 'the row is legacy, not counter drift');

        /* The arm refuses before writing anything. */
        $service = new GeneralHarvestService();
        $error   = assert_throws(
            static fn () => $service->arm(true),
            GeneralHarvestException::class
        );

        assert_same('legacy_gate', $error->reason);
        assert_contains('bin/harvest_queue_seed.php --legacy', $error->getMessage());
        assert_same(0, (int) db()->query('SELECT COUNT(*) FROM general_harvest_awards')->fetchColumn(), 'nothing was written');
        assert_null(GeneralHarvestBoard::state()['armed_at'], 'the board is still unarmed');

        /* The real CLI on a committed scratch schema: --legacy exits 1 and
         * prints the row; an empty queue exits 0. */
        [$pdo, $database] = test_scratch_database('tool_a');
        test_run_sql_file($pdo, $appRoot . '/database/schema.sql');
        test_run_sql_file($pdo, $appRoot . '/database/seeds/001_settings.sql');

        $pdo->exec(
            "INSERT INTO users (username, email, password_hash, role, member_status, referral_code, is_active)
             VALUES ('p26e_cli_legacy', 'p26e_cli_legacy@example.test', 'x', 'member', 'active', 'P26ECLI', 1)"
        );
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO harvest_queue (user_id, qualified_at, directs_at_qualification, source)
             VALUES (?, '2026-01-01 00:00:00', 3, 'registration')"
        )->execute([$userId]);

        $run = static function (array $arguments) use ($appRoot, $database): array {
            $previous = getenv('ECO_DB_NAME');
            putenv('ECO_DB_NAME=' . $database);

            try {
                $command = escapeshellarg(PHP_BINARY) . ' '
                    . escapeshellarg($appRoot . '/bin/harvest_queue_seed.php');

                foreach ($arguments as $argument) {
                    $command .= ' ' . escapeshellarg($argument);
                }

                $lines = [];
                exec($command . ' 2>&1', $lines, $code);
                $output = implode("\n", $lines);
            } finally {
                if ($previous === false) {
                    putenv('ECO_DB_NAME');
                } else {
                    putenv('ECO_DB_NAME=' . $previous);
                }
            }

            return ['exit' => $code, 'output' => $output, 'json' => json_decode($output, true)];
        };

        $report = $run(['--legacy', '--json']);

        assert_same(1, $report['exit'], 'a legacy row exits 1: ' . $report['output']);
        assert_same(1, (int) $report['json']['count']);
        assert_same('legacy_gate', (string) $report['json']['rows'][0]['reason']);

        $pdo->exec('DELETE FROM harvest_queue');
        $cleanReport = $run(['--legacy', '--json']);

        assert_same(0, $cleanReport['exit'], 'a clean queue exits 0: ' . $cleanReport['output']);
        assert_true((bool) $cleanReport['json']['ok']);
    },

    /* ==========================================================
     *  Reset → new seed → arm accepts the new N₀ (T14)
     * ========================================================== */

    'P26E-T14 after a reset and a new seed the arm accepts the new N0' => function () use ($appRoot): void {
        [$pdo, $database] = test_scratch_database('tool_a');
        test_run_sql_file($pdo, $appRoot . '/database/schema.sql');
        test_run_sql_file($pdo, $appRoot . '/database/seeds/001_settings.sql');

        /* A queue built by the old registration rule. */
        $pdo->exec(
            "INSERT INTO users (username, email, password_hash, role, member_status, referral_code, is_active)
             VALUES ('p26e_t14_old', 'p26e_t14_old@example.test', 'x', 'member', 'active', 'P26ET14OLD', 1)"
        );
        $old = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO harvest_queue (user_id, qualified_at, directs_at_qualification, source)
             VALUES (?, '2026-01-01 00:00:00', 3, 'registration')"
        )->execute([$old]);

        /* The maintenance-window reset: Harvest history goes, users stay. */
        $pdo->exec('TRUNCATE TABLE harvest_queue');
        $pdo->exec('DELETE FROM general_harvest_awards');
        $pdo->exec('UPDATE general_harvest_board SET baseline_n = NULL, armed_at = NULL, armed_by = NULL, settled_n = 0, ladder_hash = NULL WHERE id = 1');
        $pdo->exec("UPDATE settings SET value = '' WHERE key_name = 'team_harvest_ledger_since'");

        $package = $pdo->query('SELECT id, price FROM packages ORDER BY id LIMIT 1')->fetch();

        if ($package === false) {
            $pdo->exec("INSERT INTO packages (name, slug, price) VALUES ('Scratch Package', 'scratch-package', 4498.00)");
            $package = $pdo->query('SELECT id, price FROM packages ORDER BY id LIMIT 1')->fetch();
        }

        $packageId = (int) $package['id'];
        $amount    = number_format((float) $package['price'], 2, '.', '');
        $insert    = $pdo->prepare(
            "INSERT INTO users
               (username, email, password_hash, role, member_status, sponsor_id, referral_code,
                is_active, package_id, activated_at)
             VALUES (?, ?, 'x', 'member', 'active', ?, ?, 1, ?, ?)"
        );
        $pay       = $pdo->prepare(
            "INSERT INTO activations
               (user_id, package_id, amount, payment_method, status, reviewed_at)
             VALUES (?, ?, ?, 'code', 'approved', ?)"
        );
        $make      = static function (string $name, ?int $sponsor, string $at) use ($pdo, $insert, $pay, $packageId, $amount): int {
            $insert->execute([$name, $name . '@p26e.test', $sponsor, strtoupper(bin2hex(random_bytes(4))), $packageId, $at]);
            $id = (int) $pdo->lastInsertId();
            $pay->execute([$id, $packageId, $amount, $at]);
            return $id;
        };

        $root = $make('p26e_t14_root', null, '2026-02-01 08:00:00');
        $make('p26e_t14_d1', $root, '2026-02-02 08:00:00');
        $make('p26e_t14_d2', $root, '2026-02-03 08:00:00');
        $make('p26e_t14_d3', $root, '2026-02-04 08:00:00');

        $run = static function (string $script, array $arguments) use ($appRoot, $database): array {
            $previous = getenv('ECO_DB_NAME');
            putenv('ECO_DB_NAME=' . $database);

            try {
                $command = escapeshellarg(PHP_BINARY) . ' '
                    . escapeshellarg($appRoot . '/bin/' . $script);

                foreach ($arguments as $argument) {
                    $command .= ' ' . escapeshellarg($argument);
                }

                $lines = [];
                exec($command . ' 2>&1', $lines, $code);
                $output = implode("\n", $lines);
            } finally {
                if ($previous === false) {
                    putenv('ECO_DB_NAME');
                } else {
                    putenv('ECO_DB_NAME=' . $previous);
                }
            }

            return ['exit' => $code, 'output' => $output, 'json' => json_decode($output, true)];
        };

        $seed = $run('harvest_queue_seed.php', ['--json']);
        assert_same(0, $seed['exit'], 'the new seed runs: ' . $seed['output']);
        assert_same(1, (int) $seed['json']['inserted'], 'only the new root holds the gate');

        $arm = $run('general_harvest_arm.php', ['--json']);
        assert_same(0, $arm['exit'], 'the arm accepts the new queue: ' . $arm['output']);
        assert_same(1, (int) $arm['json']['n'], 'N0 is the new count');
        assert_same(0, (int) $arm['json']['rows'], 'no pre-launch block is complete at N0 = 1');
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM general_harvest_awards')->fetchColumn());
    },

    /* ==========================================================
     *  The counter repair never moves a position (T15)
     * ========================================================== */

    'P26E-T15 a drifted counter is repaired without moving a position' => function () use ($clean, $disarm, $activeBuyer): void {
        $clean();
        $disarm();

        $root = (int) $activeBuyer(null, 'p26e_repair_root', '2026-01-01 08:00:00')['id'];
        $activeBuyer($root, 'p26e_repair_d1', '2026-02-01 08:00:00');
        $activeBuyer($root, 'p26e_repair_d2', '2026-03-01 08:00:00');
        $activeBuyer($root, 'p26e_repair_d3', '2026-04-01 08:00:00');

        $rules = new HarvestQueue();
        assert_true((bool) $rules->seed()['ok']);

        $position = $rules->positionOf($root);
        $before   = (int) db()->query('SELECT teammates FROM harvest_queue WHERE user_id = ' . $root)->fetchColumn();

        db()->prepare('UPDATE harvest_queue SET teammates = ? WHERE user_id = ?')->execute([$before + 4, $root]);

        $report = $rules->rebuild();
        assert_false((bool) $report['ok']);
        assert_count(1, $report['legacy'], 'the drift is reported as a legacy/anomaly row');
        assert_same('counter_drift', (string) $report['legacy'][0]['reason']);

        $applied = $rules->rebuild(false, true);

        assert_true((bool) $applied['ok']);
        assert_same([], $applied['legacy']);
        assert_same($before, (int) db()->query('SELECT teammates FROM harvest_queue WHERE user_id = ' . $root)->fetchColumn());
        assert_same($position, $rules->positionOf($root), 'the position is never moved');
    },
];
