<?php
declare(strict_types=1);

/* ==============================================================
 *  GeneralHarvestGateTest — Phase 26B, the predicate (plan §4.2)
 *
 *  Proves the canonical gate **before** any live path reads it: the
 *  active buyer, the direct active buyers, the qualification instant and
 *  the read-only audit CLI. Nothing here queues, pays or arms; the phase
 *  adds no route, no view and no schema (P26B-T17).
 *
 *      buyer      a free account, a pending one and each paid route
 *                 (T10)
 *      suspension a paid member stays a buyer and a countable direct
 *                 (T11, T3)
 *      role       staff and the company account count for nothing
 *                 (T12)
 *      gate       two directs do not qualify, three do, a fourth moves
 *                 nothing (T13)
 *      instant    the later purchase, in both orders (T14)
 *      upgrade    no count, no instant, no row (T15)
 *      cli        --json stable and sorted, --help 0, unreachable 2
 *                 (T16)
 *      shape      no migration, no ENUM value, no route (T17)
 *
 *  Fixtures: `tests/fixtures/harvest_gate.php` (the plan's Appendix A
 *  helpers). Every case starts from an empty member tree inside the
 *  harness transaction, so the demo seed's free tree cannot qualify.
 *
 *  Run this group alone with:  php tests/run.php GeneralHarvestGate
 * ============================================================== */

$appRoot  = dirname(__DIR__, 2);
$fixtures = require __DIR__ . '/../fixtures/harvest_gate.php';

$clean          = $fixtures['clean'];
$account        = $fixtures['account'];
$activation     = $fixtures['activation'];
$activeBuyer    = $fixtures['activeBuyer'];
$paidLate       = $fixtures['paidLate'];
$suspendedBuyer = $fixtures['suspendedBuyer'];
$suspend        = $fixtures['suspend'];
$queue          = $fixtures['queue'];
$queueCount     = $fixtures['queueCount'];
$row            = $fixtures['row'];

return [

    /* ==========================================================
     *  The buyer proof (T10)
     * ========================================================== */

    'P26B-T10 a free account, a pending one and every paid route' => function () use ($clean, $account, $activation, $activeBuyer): void {
        $clean();
        $rules = new HarvestQueue();

        $free = $account('p26b_free');
        assert_false($rules->isActiveBuyer($free), 'a free standard account is not a buyer');

        $pending = $account('p26b_pending', null, 'member', 'pending');
        $activation($pending, 'pending_review');
        assert_false($rules->isActiveBuyer($pending), 'a pending activation is not a buyer');

        $paid = [
            'code'    => $activeBuyer(null, 'p26b_code', '2026-09-01 08:00:00', 'code'),
            'ewallet' => $activeBuyer(null, 'p26b_ewallet', '2026-09-02 08:00:00', 'ewallet'),
            'gcash'   => $activeBuyer(null, 'p26b_gcash', '2026-09-03 08:00:00', 'gcash'),
            'maya'    => $activeBuyer(null, 'p26b_maya', '2026-09-04 08:00:00', 'maya'),
            'bank'    => $activeBuyer(null, 'p26b_bank', '2026-09-05 08:00:00', 'bank'),
        ];

        foreach ($paid as $method => $member) {
            assert_true(
                $rules->isActiveBuyer((int) $member['id']),
                'an approved ' . $method . ' activation is a buyer'
            );
        }
    },

    /* ==========================================================
     *  Permanence (T11, T3)
     * ========================================================== */

    'P26B-T11 a suspended buyer keeps the proof and still counts' => function () use ($clean, $account, $activeBuyer, $suspendedBuyer, $suspend, $row): void {
        $clean();
        $rules = new HarvestQueue();

        $sponsor = $account('p26b_susp_sponsor');
        $buyer   = $activeBuyer($sponsor, 'p26b_susp_buyer', '2026-09-02 08:00:00');

        $suspend((int) $buyer['id']);

        $after = $row((int) $buyer['id']);
        assert_same('suspended', (string) $after['member_status']);
        assert_not_null($after['package_id'], 'suspension does not clear the package');
        assert_not_null($after['activated_at'], 'suspension does not clear the instant');

        assert_true($rules->isActiveBuyer((int) $buyer['id']), 'a suspended buyer is still a buyer');

        $list = $rules->activeDirects($sponsor);
        assert_count(1, $list, 'a suspended buyer is still a countable direct');
        assert_same((int) $buyer['id'], $list[0]['user_id']);
        assert_same('2026-09-02 08:00:00', $list[0]['activated_at']);

        $helper = $suspendedBuyer($sponsor, 'p26b_susp_helper', '2026-09-03 08:00:00');
        assert_same('suspended', (string) $helper['member_status']);
        assert_count(2, $rules->activeDirects($sponsor), 'the Appendix A helper builds the same row');
    },

    /* ==========================================================
     *  Roles (T12)
     * ========================================================== */

    'P26B-T12 staff and the company account count for nothing' => function () use ($clean, $account, $activation, $activeBuyer): void {
        $clean();
        $rules = new HarvestQueue();

        $company = (int) db()->query(
            "SELECT id FROM users WHERE role IN ('admin', 'superadmin') ORDER BY id LIMIT 1"
        )->fetchColumn();

        assert_true($company > 0, 'the company account exists');
        assert_false($rules->isActiveBuyer($company), 'the company account is never a buyer');
        assert_false($rules->qualifies($company), 'the company account is never queued');

        $owner = (int) $activeBuyer(null, 'p26b_role_owner')['id'];
        $staff = $account('p26b_role_staff', $owner, 'admin');
        $activation($staff, 'approved', '2026-09-03 08:00:00');

        assert_false($rules->isActiveBuyer($staff), 'staff is never a buyer, even with a paid activation');
        assert_count(0, $rules->activeDirects($owner), 'a staff direct counts for nothing');

        $activeBuyer($owner, 'p26b_role_member');
        assert_count(1, $rules->activeDirects($owner), 'only the member direct counts');
    },

    /* ==========================================================
     *  The gate (T13)
     * ========================================================== */

    'P26B-T13 three active directs qualify; a fourth changes nothing' => function () use ($clean, $activeBuyer, $queue, $queueCount): void {
        $clean();
        $rules = new HarvestQueue();

        $member = (int) $activeBuyer(null, 'p26b_gate_member', '2026-08-01 08:00:00')['id'];

        $activeBuyer($member, 'p26b_gate_d1', '2026-08-05 08:00:00');
        $activeBuyer($member, 'p26b_gate_d2', '2026-08-06 08:00:00');

        assert_false($rules->qualifies($member), 'two directs do not qualify');
        assert_null($rules->qualificationInstant($member));
        assert_count(2, $rules->activeDirects($member));

        $activeBuyer($member, 'p26b_gate_d3', '2026-08-07 08:00:00');

        assert_true($rules->qualifies($member));
        assert_same('2026-08-07 08:00:00', $rules->qualificationInstant($member));

        $rows     = $queueCount();
        $position = $queue($member, '2026-08-07 08:00:00');

        $activeBuyer($member, 'p26b_gate_d4', '2026-08-09 08:00:00');

        assert_same('2026-08-07 08:00:00', $rules->qualificationInstant($member), 'a fourth direct moves no instant');
        assert_count(4, $rules->activeDirects($member));
        assert_same($rows + 1, $queueCount(), 'a fourth direct writes no fourth row');
        assert_same($position, $rules->positionOf($member));
    },

    /* ==========================================================
     *  The instant (T14)
     * ========================================================== */

    'P26B-T14 the instant is the later purchase, in both orders' => function () use ($clean, $account, $activeBuyer, $paidLate): void {
        $clean();
        $rules = new HarvestQueue();

        /* The member paid first; the third direct paid later. */
        $early = (int) $activeBuyer(null, 'p26b_order_buyer_first', '2026-05-01 08:00:00')['id'];
        $activeBuyer($early, 'p26b_order_a1', '2026-05-02 08:00:00');
        $activeBuyer($early, 'p26b_order_a2', '2026-05-03 08:00:00');

        assert_null($rules->qualificationInstant($early), 'two directs are not enough');

        $activeBuyer($early, 'p26b_order_a3', '2026-07-01 09:00:00');
        assert_same('2026-07-01 09:00:00', $rules->qualificationInstant($early));

        /* The three directs paid first; the member paid later. */
        $late = $account('p26b_order_directs_first');
        $activeBuyer($late, 'p26b_order_b1', '2026-05-02 08:00:00');
        $activeBuyer($late, 'p26b_order_b2', '2026-05-03 08:00:00');
        $activeBuyer($late, 'p26b_order_b3', '2026-05-04 08:00:00');

        assert_null($rules->qualificationInstant($late), 'three directs without the member\'s own purchase is not enough');

        $paidLate($late, '2026-07-02 10:00:00');
        assert_same('2026-07-02 10:00:00', $rules->qualificationInstant($late));
    },

    /* ==========================================================
     *  An upgrade is not an eligibility event (T15)
     * ========================================================== */

    'P26B-T15 an upgrade changes no count, no instant and no row' => function () use ($clean, $account, $activeBuyer, $activation, $queue, $queueCount, $row): void {
        $clean();
        $rules = new HarvestQueue();

        $sponsor = $account('p26b_up_sponsor');
        $member  = (int) $activeBuyer($sponsor, 'p26b_up_member', '2026-05-01 08:00:00')['id'];

        $activeBuyer($member, 'p26b_up_d1', '2026-05-02 08:00:00');
        $activeBuyer($member, 'p26b_up_d2', '2026-05-03 08:00:00');
        $activeBuyer($member, 'p26b_up_d3', '2026-05-04 08:00:00');

        $instant = $rules->qualificationInstant($member);
        assert_same('2026-05-04 08:00:00', $instant);

        $position = $queue($member, (string) $instant);
        $rows     = $queueCount();

        /* A second package, completed exactly as complete() leaves it:
         * users.package_id and users.activated_at are rewritten. */
        $activation($member, 'approved', '2026-11-01 09:00:00', 'ewallet', 1);

        $fresh = $row($member);
        assert_same('2026-11-01 09:00:00', (string) $fresh['activated_at'], 'the fixture models complete() moving the copy');

        assert_true($rules->isActiveBuyer($member));
        assert_same($instant, $rules->qualificationInstant($member), 'the first purchase still governs');
        assert_count(3, $rules->activeDirects($member), 'the upgrade adds no direct');
        assert_same($rows, $queueCount(), 'the upgrade adds no position');
        assert_same($position, $rules->positionOf($member));

        $list = $rules->activeDirects($sponsor);
        assert_count(1, $list, 'the sponsor still holds the member');
        assert_same('2026-05-01 08:00:00', $list[0]['activated_at'], 'at the first purchase, not the upgrade');
    },

    /* ==========================================================
     *  The read-only CLI (T16)
     * ========================================================== */

    'P26B-T16 the audit CLI is stable, sorted, complete and safe' => function () use ($appRoot): void {
        /**
         * Run the real CLI against one database.
         *
         * @param list<string> $arguments
         * @return array{exit:int, output:string, json:?array<string, mixed>}
         */
        $run = static function (string $database, array $arguments) use ($appRoot): array {
            $previous = getenv('ECO_DB_NAME');
            putenv('ECO_DB_NAME=' . $database);

            try {
                $command = escapeshellarg(PHP_BINARY) . ' '
                    . escapeshellarg($appRoot . '/bin/harvest_gate_audit.php');

                foreach ($arguments as $argument) {
                    $command .= ' ' . escapeshellarg($argument);
                }

                $lines = [];
                exec($command . ' 2>&1', $lines, $code);
                $output = implode("\n", $lines);
                $json   = json_decode($output, true);
            } finally {
                if ($previous === false) {
                    putenv('ECO_DB_NAME');
                } else {
                    putenv('ECO_DB_NAME=' . $previous);
                }
            }

            return ['exit' => $code, 'output' => $output, 'json' => is_array($json) ? $json : null];
        };

        $help = $run(DB_NAME, ['--help']);

        assert_same(0, $help['exit']);
        foreach (['--json', '--limit', '--summary', '--help'] as $flag) {
            assert_contains($flag, $help['output']);
        }

        $first  = $run(DB_NAME, ['--json']);
        $second = $run(DB_NAME, ['--json']);

        assert_same(0, $first['exit'], 'the seeded baseline is clean: ' . $first['output']);
        assert_not_null($first['json']);
        assert_same($first['output'], $second['output'], 'two runs are byte-identical');

        $json = $first['json'];
        assert_true((bool) $json['read_only']);
        assert_same('26B', (string) $json['phase']);

        $members = (array) $json['members'];
        $accounts = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();

        assert_same($accounts, count($members), 'every account is reported');
        assert_same(count($members), (int) $json['counts']['members']);

        $ids = array_map(static fn (array $member): int => (int) $member['user_id'], $members);
        $sorted = $ids;
        sort($sorted, SORT_NUMERIC);
        assert_same($sorted, $ids, 'sorted by member id');

        assert_same(0, (int) $json['counts']['queued'], 'the baseline queue is empty');
        assert_same(0, (int) $json['counts']['would_queue'], 'the demo tree stays below the gate (maria has two paid directs)');

        $summary = $run(DB_NAME, ['--summary']);
        assert_same(0, $summary['exit']);
        assert_contains('[OK', $summary['output']);

        $limited = $run(DB_NAME, ['--json', '--limit=1']);
        assert_same(1, count((array) $limited['json']['members']));
        assert_true((bool) $limited['json']['truncated']);
        assert_same(count($members), (int) $limited['json']['counts']['members'], 'the counts stay complete');

        $none = $run('ecowealth_sneat_no_such_db_test', ['--json']);
        assert_same(2, $none['exit'], 'an unreachable database exits 2: ' . $none['output']);
        assert_not_null($none['json']);
        assert_false((bool) $none['json']['ok']);
    },

    /* ==========================================================
     *  The phase's shape (T17)
     * ========================================================== */

    'P26B-T17 the gate phase adds no route and no view (26C owns migration 029)' => function () use ($appRoot): void {
        $migrations = glob($appRoot . '/database/migrations/029_*.sql') ?: [];
        assert_count(1, $migrations, '26C adds exactly one migration, 029');
        assert_same('029_general_harvest_activation.sql', basename($migrations[0]), '029 is the activation append');

        $type = strtolower((string) db()->query(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'harvest_queue'
                AND COLUMN_NAME = 'source'"
        )->fetchColumn());

        assert_same(
            "enum('registration','seed','repair','activation')",
            $type,
            '029 appends the activation source'
        );

        $routes = (string) file_get_contents($appRoot . '/app/routes.php');
        assert_not_contains('harvest_gate_audit', $routes, 'the audit is a CLI, not a route');
        assert_count(0, glob($appRoot . '/app/views/*harvest_gate*') ?: [], 'the phase adds no view');
    },

];
