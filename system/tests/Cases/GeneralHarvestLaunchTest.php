<?php
declare(strict_types=1);

/* ==============================================================
 *  GeneralHarvestLaunchTest — Phase 26F, the launch
 *
 *  The launch is the one event that writes the go-live baseline:
 *  seed (if needed) → arm → the switch last, never the other way
 *  round. These cases pin the contract of plan §8:
 *
 *      launch        a dry run equals the real run; a launch seeds an
 *                    unseeded board, arms at N0 and never writes money
 *                    (T1/T5/T7/T8)
 *      refusals      legacy_gate, invalid_ladder and seed_blocked name
 *                    the fix and write nothing (T3/T4/T5/T6)
 *      toggle        a superadmin's 0 → 1 save arms in one transaction;
 *                    an admin is refused; a save while armed is a plain
 *                    pause/resume and never re-arms (A-T1/A-T2/A-T3/A-T9,
 *                    T9/T10/T13)
 *      rollback      a refused launch rolls the card's depth and switch
 *                    back with it (T2/T3)
 *      settle        the catch-up after the launch pays exactly the
 *                    open liability from N0 (T14)
 *      install       a fresh schema ends armed at N0 = 0, off, with the
 *                    seed + arm audit pair; a re-run writes nothing
 *                    (T11/T12)
 *
 *  Fixtures: `tests/fixtures/harvest_gate.php` (paid buyers). The queue
 *  is written with **explicit positions**: a rolled-back insert still
 *  advances AUTO_INCREMENT, so the board's gapless rule (COUNT(*) =
 *  MAX(id)) would otherwise refuse a test queue, exactly as the Phase 21
 *  fixtures document. Every case runs in a rolled-back transaction; the
 *  install case uses the tool_b scratch schema.
 *
 *  Run this group alone with:  php tests/run.php GeneralHarvestLaunch
 * ============================================================== */

$fixtures = require __DIR__ . '/../fixtures/harvest_gate.php';

$clean       = $fixtures['clean'];
$account     = $fixtures['account'];
$activeBuyer = $fixtures['activeBuyer'];

/** An unarmed, unseeded board with the reference ladder and no members. */
$reset = static function (bool $seeded = false) use ($clean): void {
    $clean();

    db()->exec('DELETE FROM audit_log');
    db()->exec(
        'UPDATE general_harvest_board
            SET baseline_n = NULL, armed_at = NULL, armed_by = NULL, settled_n = 0, ladder_hash = NULL
          WHERE id = 1'
    );

    foreach ([
        'general_harvest_enabled'      => '0',
        'general_harvest_max_levels'   => '10',
        'team_harvest_enabled'         => '0',
        'team_harvest_qualify_directs' => '3',
        'team_harvest_max_levels'      => '10',
        'team_harvest_ledger_since'    => $seeded ? '2026-11-01 00:00:00' : '',
    ] as $key => $value) {
        setting_set($key, $value);
    }

    GeneralHarvestLevel::save(GeneralHarvestLevel::referencePreset());

    setting_cache_clear();
    setting_all();
};

/** One queue row at an explicit position (the gapless fixture rule). */
$queueAt = static function (
    int $id,
    int $userId,
    string $instant,
    string $source = 'activation',
    int $directs = 3
): void {
    db()->prepare(
        'INSERT INTO harvest_queue
           (id, user_id, qualified_at, directs_at_qualification, teammates, baseline_n, source)
         VALUES (?, ?, ?, ?, 0, 0, ?)'
    )->execute([$id, $userId, $instant, max(1, $directs), $source]);
};

/**
 * Seed a queue with explicit positions 1 … N and the marker, so the
 * launch's arm path (not the seed path) is the subject.
 *
 * @param list<int> $userIds in queue order
 */
$seedQueue = static function (array $userIds) use ($queueAt): int {
    $rules = new HarvestQueue();
    $id    = 1;

    foreach ($userIds as $userId) {
        $instant = (string) $rules->qualificationInstant((int) $userId);

        if ($instant === '') {
            fail('fixture problem: user ' . $userId . ' does not hold the gate');
        }

        $queueAt($id++, (int) $userId, $instant);
    }

    setting_set('team_harvest_ledger_since', '2026-11-01 00:00:00');
    setting_cache_clear();
    setting_all();

    /* The explicit rows carry teammates = 0; the repair drill recomputes
     * the counters so the arm's legacy detector sees a queue the new rule
     * would write (P26E/R8). */
    (new HarvestQueue())->rebuild(false, true);
    setting_cache_clear();
    setting_all();

    return count($userIds);
};

/** One paid tree: a root with three paid directs qualifies (gate 3). */
$qualifiedRoot = static function () use ($activeBuyer): int {
    $root = (int) $activeBuyer(null, 'p26f_root', '2026-01-01 08:00:00')['id'];

    $activeBuyer($root, 'p26f_d1', '2026-02-01 08:00:00');
    $activeBuyer($root, 'p26f_d2', '2026-03-01 08:00:00');
    $activeBuyer($root, 'p26f_d3', '2026-04-01 08:00:00');

    return $root;
};

/**
 * A gate-1 chain A ← B ← C ← D ← E: A, B, C and D hold the gate, in
 * that order, so the seeded queue is four positions.
 *
 * @return list<int>
 */
$gateOneTree = static function () use ($activeBuyer): array {
    setting_set('team_harvest_qualify_directs', '1');
    setting_cache_clear();

    $a = (int) $activeBuyer(null, 'p26f_g1_a', '2026-01-01 08:00:00')['id'];
    $b = (int) $activeBuyer($a, 'p26f_g1_b', '2026-01-02 08:00:00')['id'];
    $c = (int) $activeBuyer($b, 'p26f_g1_c', '2026-01-03 08:00:00')['id'];
    $d = (int) $activeBuyer($c, 'p26f_g1_d', '2026-01-04 08:00:00')['id'];

    $activeBuyer($d, 'p26f_g1_e', '2026-01-05 08:00:00');

    return [$a, $b, $c, $d];
};

/** The board row, freshly read. */
$board = static fn (): array => db()->query(
    'SELECT baseline_n, armed_at, armed_by, settled_n, ladder_hash FROM general_harvest_board WHERE id = 1'
)->fetch();

/** The switch as stored. */
$switch = static fn (): string => (string) setting(GeneralHarvestLevel::ENABLED_KEY, '0');

/** How many audit rows carry one action. */
$audits = static fn (string $action): int => (int) db()->query(
    'SELECT COUNT(*) FROM audit_log WHERE action = ' . db()->quote($action)
)->fetchColumn();

/** Every member wallet balance, summed. */
$walletTotal = static fn (): string => (string) db()->query(
    "SELECT COALESCE(SUM(ewallet_balance), 0) FROM users WHERE role = 'member'"
)->fetchColumn();

/** The latest arm audit's meta. */
$armMeta = static function (): array {
    $row = db()->query(
        "SELECT meta_json FROM audit_log WHERE action = 'general_harvest.arm' ORDER BY id DESC LIMIT 1"
    )->fetch();

    return $row === false ? [] : (array) json_decode((string) $row['meta_json'], true);
};

return [

    /* ==========================================================
     *  The launch: seed, arm, no money (T1/T5/T7)
     * ========================================================== */

    'P26F-T1/T5 the launch seeds an unseeded board at N0 = 0 and never writes money' => function () use ($reset, $board, $switch, $audits, $walletTotal, $armMeta): void {
        $reset();

        $service = new GeneralHarvestLaunchService();
        $dry     = $service->launch(null, 'web', true);

        assert_true((bool) $dry['dry_run']);
        assert_same(0, (int) $dry['n'], 'an empty unseeded board has N0 = 0');
        assert_same(0, (int) $dry['rows']);
        assert_same('', (string) setting('team_harvest_ledger_since', ''), 'a dry run does not seed');
        assert_null($board()['baseline_n'], 'a dry run arms nothing');
        assert_same(0, $audits(GeneralHarvestService::AUDIT_ARM), 'a dry run writes no arm audit');

        $walletsBefore = $walletTotal();

        $launch = $service->enable(null, 'web');

        assert_true((bool) $launch['armed']);
        assert_same(0, (int) $launch['n']);
        assert_same(0, (int) $launch['rows']);
        assert_false((bool) $launch['enabled'], 'enable() never writes the switch');

        assert_true((string) setting('team_harvest_ledger_since', '') !== '', 'the launch seeds the marker');
        assert_same(0, (int) $board()['baseline_n']);
        assert_same(0, (int) $board()['settled_n']);
        assert_not_null($board()['armed_at']);
        assert_not_null($board()['ladder_hash'], 'the arm freezes the ladder');
        assert_same('0', $switch(), 'the launch never switches the stream on');
        assert_same(0, (int) db()->query("SELECT COUNT(*) FROM general_harvest_awards WHERE status = 'credited'")->fetchColumn(), 'the launch pays nobody');
        assert_same(0, (int) db()->query("SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'general_harvest'")->fetchColumn(), 'the launch writes no ledger row');
        assert_same($walletsBefore, $walletTotal(), 'the launch moves no wallet');
        assert_same(1, $audits(GeneralHarvestService::AUDIT_ARM));
        assert_same(1, $audits(HarvestQueue::AUDIT_SEED));
        assert_same(GeneralHarvestLaunchService::VIA_SETTINGS, (string) ($armMeta()['via'] ?? ''));
    },

    'P26F-T8 the dry run equals the arm numbers and the baseline rows are what it printed' => function () use ($reset, $gateOneTree, $seedQueue, $board, $audits): void {
        $reset();

        $users = $gateOneTree();
        $seedQueue($users);

        $dry = (new GeneralHarvestLaunchService())->launch(null, 'web', true);

        assert_true((bool) $dry['dry_run']);
        assert_same(4, (int) $dry['n']);
        assert_true((int) $dry['rows'] > 0, 'four positions complete the first level block');
        assert_same(
            round(GeneralHarvestLevel::boardTotal(4), 2),
            round((float) $dry['excluded'], 2),
            'the excluded amount is the closed form over N0'
        );

        $launch = (new GeneralHarvestLaunchService())->enable(null, 'web');

        assert_same((int) $dry['n'], (int) $launch['n']);
        assert_same((int) $dry['rows'], (int) $launch['rows']);
        assert_same(round((float) $dry['excluded'], 2), round((float) $launch['excluded'], 2));

        assert_same(4, (int) $board()['baseline_n']);
        assert_same(
            (int) $dry['rows'],
            (int) db()->query("SELECT COUNT(*) FROM general_harvest_awards WHERE status = 'baseline'")->fetchColumn(),
            'the baseline rows equal the dry run'
        );
        assert_same(0, (int) db()->query("SELECT COUNT(*) FROM general_harvest_awards WHERE status = 'credited'")->fetchColumn());
        assert_same(1, $audits(GeneralHarvestService::AUDIT_ARM));
    },

    /* ==========================================================
     *  Refusals name the fix and write nothing (T3/T4/T5/T6)
     * ========================================================== */

    'P26F-T4 a legacy queue refuses the launch and names the reset' => function () use ($reset, $account, $queueAt, $board): void {
        $reset(true);

        $member = $account('p26f_legacy');
        $queueAt(1, $member, '2026-01-01 00:00:00', 'registration');

        try {
            (new GeneralHarvestLaunchService())->enable();
            fail('a legacy queue must refuse the launch');
        } catch (GeneralHarvestException $e) {
            assert_same('legacy_gate', $e->reason);
            assert_contains('reset', $e->getMessage(), 'the message names the reset');
        }

        assert_null($board()['baseline_n'], 'nothing was armed');
        assert_same('0', (string) setting(GeneralHarvestLevel::ENABLED_KEY, '0'));
    },

    'P26F-T5 a zero level refuses the launch before a baseline is written' => function () use ($reset, $qualifiedRoot, $seedQueue, $board): void {
        $reset();
        $seedQueue([$qualifiedRoot()]);

        db()->exec("UPDATE general_harvest_levels SET amount = '0.00' WHERE level = 1");

        try {
            (new GeneralHarvestLaunchService())->enable();
            fail('a zero level must refuse the launch');
        } catch (GeneralHarvestException $e) {
            assert_same('invalid_ladder', $e->reason);
            assert_contains('Level 1', $e->getMessage());
        }

        assert_null($board()['baseline_n']);
        assert_same(0, (int) db()->query('SELECT COUNT(*) FROM general_harvest_awards')->fetchColumn());
    },

    'P26F-T6 a non-empty unseeded queue refuses the launch and names the CLI' => function () use ($reset, $account, $queueAt, $board): void {
        $reset();

        $member = $account('p26f_blocked');
        $queueAt(1, $member, '2026-01-01 00:00:00', 'registration');

        try {
            (new GeneralHarvestLaunchService())->enable();
            fail('a non-empty unseeded queue must refuse a web launch');
        } catch (GeneralHarvestException $e) {
            assert_same('seed_blocked', $e->reason);
            assert_contains('bin/harvest_queue_seed.php', $e->getMessage());
        }

        assert_null($board()['baseline_n'], 'nothing was armed');
        assert_same('', (string) setting('team_harvest_ledger_since', ''), 'nothing was seeded');
    },

    /* ==========================================================
     *  The toggle: superadmin, one transaction, pause/resume
     *  (A-T1/A-T2/A-T3/A-T9, T9/T10/T13)
     * ========================================================== */

    'P26F-A-T3 an admin cannot launch; a superadmin can, and the audit names the actor and via' => function () use ($reset, $qualifiedRoot, $seedQueue, $board, $audits, $armMeta): void {
        $reset();
        $seedQueue([$qualifiedRoot()]);

        $controller = new AdminSettingsController();

        test_signed_in_as(test_user('p26f_admin', 'admin'));

        $refused = $controller->applyGeneralHarvestCard([
            GeneralHarvestLevel::ENABLED_KEY => '1',
        ]);

        assert_same('superadmin', (string) ($refused['refused'] ?? ''));
        assert_null($board()['baseline_n'], 'an admin writes no baseline');
        assert_same('0', (string) setting(GeneralHarvestLevel::ENABLED_KEY, '0'));
        assert_same(0, $audits(GeneralHarvestService::AUDIT_ARM));

        $super = test_user('p26f_super', 'superadmin');
        test_signed_in_as($super);

        $result = $controller->applyGeneralHarvestCard([
            GeneralHarvestLevel::ENABLED_KEY => '1',
        ]);

        assert_null($result['refused'] ?? null);
        assert_true(is_array($result['launch'] ?? null), 'the save carries the launch result');
        assert_true((bool) $result['launch']['armed']);
        assert_same('1', (string) setting(GeneralHarvestLevel::ENABLED_KEY, '0'), 'the switch is the last write');
        assert_same(1, (int) $board()['baseline_n']);
        assert_same((int) $super['id'], (int) $board()['armed_by'], 'the board names the actor');

        $meta = $armMeta();

        assert_same(GeneralHarvestLaunchService::VIA_SETTINGS, (string) ($meta['via'] ?? ''));
        assert_same((int) $super['id'], (int) ($meta['armed_by'] ?? 0));
        assert_same(1, $audits('settings.update'), 'the settings trail records the switch');
        assert_same(1, $audits(GeneralHarvestService::AUDIT_ARM));

        $switchAt = (string) db()->query(
            "SELECT created_at FROM audit_log WHERE action = 'settings.update' ORDER BY id DESC LIMIT 1"
        )->fetchColumn();
        $armAt = (string) db()->query(
            "SELECT created_at FROM audit_log WHERE action = 'general_harvest.arm' ORDER BY id DESC LIMIT 1"
        )->fetchColumn();

        assert_true(abs(strtotime($switchAt) - strtotime($armAt)) <= 2, 'both audit rows share the transaction instant');
    },

    'P26F-A-T1/T2/T10 a refused card rolls its depth and switch back; a save while armed never re-arms' => function () use ($reset, $qualifiedRoot, $seedQueue, $account, $queueAt, $board, $audits): void {
        $controller = new AdminSettingsController();
        $super      = test_user('p26f_super_rollback', 'superadmin');

        test_signed_in_as($super);

        /* A refused launch: the card carries a depth change and the
         * switch, and a legacy queue makes the arm refuse. Everything the
         * card wrote must roll back with it. */
        $reset(true);
        $queueAt(1, $account('p26f_rollback_member'), '2026-01-01 00:00:00', 'registration');

        $refused = $controller->applyGeneralHarvestCard([
            GeneralHarvestLevel::ENABLED_KEY => '1',
            GeneralHarvestLevel::DEPTH_KEY   => '9',
        ]);

        assert_same('legacy_gate', (string) ($refused['refused'] ?? ''));
        assert_same('0', (string) setting(GeneralHarvestLevel::ENABLED_KEY, '0'));
        assert_same('10', (string) setting(GeneralHarvestLevel::DEPTH_KEY, ''), 'the depth rolled back with the launch');
        assert_null($board()['baseline_n'], 'the board stays unarmed');
        assert_same(0, $audits(GeneralHarvestService::AUDIT_ARM));

        /* Pause/resume: arm once, then toggle off and on again. */
        $reset();
        $seedQueue([$qualifiedRoot()]);

        $first = $controller->applyGeneralHarvestCard([
            GeneralHarvestLevel::ENABLED_KEY => '1',
        ]);

        assert_null($first['refused'] ?? null);
        assert_same(1, (int) $board()['baseline_n']);

        $off = $controller->applyGeneralHarvestCard([
            GeneralHarvestLevel::ENABLED_KEY => '0',
        ]);
        assert_null($off['refused'] ?? null);
        assert_same('0', (string) setting(GeneralHarvestLevel::ENABLED_KEY, '0'));

        $on = $controller->applyGeneralHarvestCard([
            GeneralHarvestLevel::ENABLED_KEY => '1',
        ]);

        assert_null($on['refused'] ?? null);
        assert_null($on['launch'] ?? null, 'an armed board never launches again');
        assert_same(1, (int) $board()['baseline_n'], 'baseline N0 never moves');
        assert_same(1, (int) $board()['settled_n']);
        assert_same(1, $audits(GeneralHarvestService::AUDIT_ARM), 'pause/resume writes no second arm');
    },

    'P26F-T13 a second launch returns already armed and writes nothing' => function () use ($reset, $qualifiedRoot, $seedQueue, $board, $audits): void {
        $reset();
        $seedQueue([$qualifiedRoot()]);

        (new GeneralHarvestLaunchService())->enable();

        $armAudits  = $audits(GeneralHarvestService::AUDIT_ARM);
        $armedBoard = $board();

        try {
            (new GeneralHarvestLaunchService())->enable();
            fail('a second launch must be refused');
        } catch (GeneralHarvestException $e) {
            assert_same('armed', $e->reason);
            assert_contains('already armed', $e->getMessage());
        }

        assert_same($armedBoard['baseline_n'], $board()['baseline_n']);
        assert_same($armAudits, $audits(GeneralHarvestService::AUDIT_ARM));
    },

    'P26F-A-T4 the card preview equals the launch dry run and the view renders it' => function () use ($reset, $qualifiedRoot, $seedQueue): void {
        $reset();
        $seedQueue([$qualifiedRoot()]);

        test_signed_in_as(test_user('p26f_view_super', 'superadmin'));

        $controller = new AdminSettingsController();
        $context    = $controller->generalHarvestLaunchContext();
        $settings   = $controller->settingsContext();
        $dry        = (new GeneralHarvestLaunchService())->launch(null, 'web', true);

        assert_true((bool) ($context['arms_on_enable'] ?? false));
        assert_true((bool) ($context['can_launch'] ?? false));
        assert_same((int) $dry['n'], (int) ($context['preview']['n'] ?? -1));
        assert_same((int) $dry['rows'], (int) ($context['preview']['rows'] ?? -1));
        assert_same(round((float) $dry['excluded'], 2), round((float) ($context['preview']['excluded'] ?? -1), 2));

        $data = [
            'settings'                  => setting_all(),
            'general_harvest_fields'    => $settings['general_harvest_fields'],
            'general_harvest_toggles'   => $settings['general_harvest_toggles'],
            'general_harvest_amounts'   => GeneralHarvestLevel::forForm(GeneralHarvestLevel::amounts()),
            'general_harvest_ladder'    => $settings['general_harvest_ladder'],
            'general_harvest_positions' => $settings['general_harvest_positions'],
            'general_harvest_board'     => $settings['general_harvest_board'],
            'general_harvest_launch'    => $context,
            'general_harvest_preset'    => GeneralHarvestLevel::forForm(GeneralHarvestLevel::referencePreset()),
        ];

        $html = View::capture('admin/settings/_general_harvest', $data);

        assert_contains('data-general-harvest-launch', $html);
        assert_contains('N&sub0;', $html);
        assert_contains(number_format((int) $context['preview']['n']), $html);
        assert_not_contains('data-general-harvest-launch-blocked', $html);

        /* The admin sees the reason and the link, not a live switch. */
        test_signed_in_as(test_user('p26f_view_admin', 'admin'));
        $adminContext = $controller->generalHarvestLaunchContext();
        $adminHtml    = View::capture('admin/settings/_general_harvest', array_replace($data, [
            'general_harvest_launch' => $adminContext,
        ]));

        assert_false((bool) $adminContext['can_launch']);
        assert_contains('data-general-harvest-launch-blocked', $adminHtml);
        assert_contains('#harvest-go-live', $adminHtml);
        assert_contains('disabled', $adminHtml);
    },

    /* ==========================================================
     *  Atomicity (T2/T3)
     * ========================================================== */

    'P26F-T2/T3 a launch rolled back by the caller leaves enabled = 0, unarmed and no baseline or audit' => function () use ($reset, $qualifiedRoot, $seedQueue, $board, $audits): void {
        $reset();
        $seedQueue([$qualifiedRoot()]);

        $pdo = db();

        /* The harness already owns a transaction, so the fault is undone
         * with a savepoint (a second beginTransaction would fail). */
        $pdo->exec('SAVEPOINT launch_fault');

        try {
            (new GeneralHarvestLaunchService($pdo))->enable();

            assert_not_null($board()['baseline_n'], 'the arm wrote inside the transaction');

            throw new RuntimeException('fault injection: the caller fails after the launch');
        } catch (RuntimeException $e) {
            $pdo->exec('ROLLBACK TO SAVEPOINT launch_fault');

            assert_contains('fault injection', $e->getMessage());
        }

        setting_cache_clear();

        assert_null($board()['baseline_n'], 'the rollback removed the baseline');
        assert_same('0', (string) setting(GeneralHarvestLevel::ENABLED_KEY, '0'), 'never on + unarmed');
        assert_same(0, (int) db()->query('SELECT COUNT(*) FROM general_harvest_awards')->fetchColumn());
        assert_same(0, $audits(GeneralHarvestService::AUDIT_ARM), 'no arm audit survives the rollback');
    },

    /* ==========================================================
     *  The catch-up after the launch (T14)
     * ========================================================== */

    'P26F-T14 the catch-up after the launch pays exactly the open liability from N0' => function () use ($reset, $gateOneTree, $seedQueue, $queueAt, $activeBuyer, $board): void {
        $reset();

        $users = $gateOneTree();
        $seedQueue($users);

        $launch = (new GeneralHarvestLaunchService())->enable();

        assert_same(4, (int) $launch['n']);
        assert_same(4, (int) $board()['baseline_n']);

        /* Append eleven more gate holders down a fresh chain, at
         * explicit positions 5 … 15. */
        $last = (int) $activeBuyer((int) $users[3], 'p26f_t14_f1', '2026-02-01 08:00:00')['id'];
        $appended = [];

        for ($i = 2; $i <= 12; $i++) {
            $last = (int) $activeBuyer($last, 'p26f_t14_f' . $i, sprintf('2026-02-%02d 08:00:00', $i))['id'];
        }

        $rules = new HarvestQueue();
        $id    = 5;

        for ($i = 1; $i <= 11; $i++) {
            $userId = (int) db()->query(
                "SELECT id FROM users WHERE username = 'p26f_t14_f" . $i . "' LIMIT 1"
            )->fetchColumn();

            $appended[] = $userId;
            $queueAt($id++, $userId, (string) $rules->qualificationInstant($userId));
        }

        $n = (int) db()->query('SELECT COUNT(*) FROM harvest_queue')->fetchColumn();
        assert_same(15, $n, 'the queue reaches 15 positions');

        setting_set(GeneralHarvestLevel::ENABLED_KEY, '1');
        setting_cache_clear();

        $open = round(GeneralHarvestLevel::boardTotal($n) - GeneralHarvestLevel::boardTotal(4), 2);

        $settled = (new GeneralHarvestService())->settleAll(100);

        assert_same('settled', (string) ($settled['state'] ?? ''));
        assert_same($n, (int) ($settled['settled_n'] ?? 0));
        assert_same($open, round((float) ($settled['amount'] ?? 0), 2), 'the catch-up writes exactly the open liability');

        $credited = (float) db()->query(
            "SELECT COALESCE(SUM(amount), 0) FROM general_harvest_awards WHERE status = 'credited'"
        )->fetchColumn();

        assert_same($open, round($credited, 2));

        assert_same(
            $open,
            round((float) db()->query(
                "SELECT COALESCE(SUM(amount), 0) FROM ewallet_ledger WHERE ref_type = 'general_harvest' AND type = 'credit'"
            )->fetchColumn(), 2),
            'every credited award carries its wallet movement'
        );

        $healthy = (new GeneralHarvestService())->reconcile();
        assert_true((bool) ($healthy['ok'] ?? false), 'the reconcile passes after the catch-up');
    },

    /* ==========================================================
     *  The install-time launch (T11/T12)
     * ========================================================== */

    'P26F-T11/T12 a fresh install lands armed at N0 = 0 and off; a re-run writes nothing' => function (): void {
        $lockPath = DatabaseInstaller::lockPath();

        if (is_file($lockPath)) {
            @unlink($lockPath);
        }

        [, $database] = test_scratch_database('tool_b');

        try {
            $installer = new DatabaseInstaller(DbTarget::fromConfig(), null, APP_ENV);
            $report    = $installer->install([
                'database'   => $database,
                'admin'      => [
                    'username' => 'admin',
                    'email'    => 'owner@example.com',
                    'password' => 'AdminPassw0rd!23',
                ],
                'superadmin' => [
                    'username' => 'superadmin',
                    'email'    => 'owner+super@example.com',
                    'password' => 'SuperPassw0rd!23',
                ],
                'channel'    => 'cli',
            ]);

            assert_true($report['ok'], 'the install verifies: ' . json_encode($report['verification']['checks'] ?? []));
            assert_true(isset($report['harvest_launch']), 'the report carries the launch');
            assert_true((bool) $report['harvest_launch']['armed']);
            assert_same(0, (int) $report['harvest_launch']['n'], 'a fresh install arms at N0 = 0');
            assert_same(0, (int) $report['harvest_launch']['rows'], 'no baseline row at N0 = 0');
            assert_false((bool) $report['harvest_launch']['enabled'], 'the install never switches the stream on');

            $pdo = DbTarget::fromConfig()->connect($database);

            $board = $pdo->query(
                'SELECT baseline_n, armed_at, armed_by, settled_n, ladder_hash FROM general_harvest_board WHERE id = 1'
            )->fetch(PDO::FETCH_ASSOC);

            assert_same(0, (int) $board['baseline_n']);
            assert_not_null($board['armed_at']);
            assert_null($board['armed_by'], 'the install arms as the system');
            assert_same(0, (int) $board['settled_n']);
            assert_not_null($board['ladder_hash']);
            assert_same('0', (string) $pdo->query(
                "SELECT value FROM settings WHERE key_name = 'general_harvest_enabled'"
            )->fetchColumn());
            assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM general_harvest_awards')->fetchColumn());
            assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM harvest_queue')->fetchColumn());

            $audit = $pdo->query('SELECT action, meta_json FROM audit_log ORDER BY id')->fetchAll();
            assert_same(2, count($audit), 'exactly the seed and the arm');
            assert_same('harvest.seed', (string) $audit[0]['action']);
            assert_same(GeneralHarvestService::AUDIT_ARM, (string) $audit[1]['action']);

            $meta = (array) json_decode((string) $audit[1]['meta_json'], true);
            assert_same(GeneralHarvestLaunchService::VIA_INSTALL, (string) ($meta['via'] ?? ''));
            assert_same(0, (int) ($meta['n'] ?? -1));

            assert_true($installer->verify($pdo, ['database' => $database])['ok'], 'the installed schema verifies');

            /* A re-run never arms a second time: the empty-database guard
             * refuses the imported schema, and the board is untouched. */
            @unlink($lockPath);

            try {
                $installer->install([
                    'database'   => $database,
                    'admin'      => [
                        'username' => 'admin',
                        'email'    => 'owner@example.com',
                        'password' => 'AdminPassw0rd!23',
                    ],
                    'superadmin' => [
                        'username' => 'superadmin',
                        'email'    => 'owner+super@example.com',
                        'password' => 'SuperPassw0rd!23',
                    ],
                    'channel'    => 'cli',
                ]);

                fail('a re-run install over a non-empty schema must be refused');
            } catch (DatabaseToolException $e) {
                assert_same(DatabaseToolException::KIND_NOT_EMPTY, $e->kind);
            }

            $again = $pdo->query(
                'SELECT baseline_n, armed_at, ladder_hash FROM general_harvest_board WHERE id = 1'
            )->fetch(PDO::FETCH_ASSOC);

            assert_same((int) $board['baseline_n'], (int) $again['baseline_n']);
            assert_same((string) $board['armed_at'], (string) $again['armed_at'], 'a re-run never re-arms');
            assert_same((string) $board['ladder_hash'], (string) $again['ladder_hash']);
            assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn(), 'a re-run writes no audit');
        } finally {
            if (is_file($lockPath)) {
                @unlink($lockPath);
            }
        }
    },
];
