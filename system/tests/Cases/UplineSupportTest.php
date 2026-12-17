<?php
declare(strict_types=1);

/* ==============================================================
 *  UplineSupportTest — Phase 30C engine and award model
 *  (plan §3, §4.3, §4.4; P30C-T1 … P30C-T3)
 *
 *  Every case runs inside the harness transaction, which rolls back
 *  afterwards. Engine calls therefore share that transaction unless
 *  the case opens a savepoint (the failure-rollback case does).
 *
 *  The fixtures build their own small sponsor trees below a fresh
 *  earner, configure Package A for the case and call
 *  UplineSupportService::onCommissionAward() directly. The service is
 *  not wired into CommissionService in Phase 30C.
 * ============================================================== */

/** Build an active/inactive member row with the requested links. */
$p30cMember = static function (array $fields = []): array {
    $username = (string) ($fields['username'] ?? ('p30c_' . bin2hex(random_bytes(5))));
    $user     = test_user($username);

    db()->prepare(
        'UPDATE users
            SET role = ?, package_id = ?, sponsor_id = ?, is_active = ?, member_status = ?
          WHERE id = ?'
    )->execute([
        (string) ($fields['role'] ?? 'member'),
        array_key_exists('package_id', $fields) ? $fields['package_id'] : null,
        array_key_exists('sponsor_id', $fields) ? $fields['sponsor_id'] : null,
        (int) ($fields['is_active'] ?? 1),
        (string) ($fields['member_status'] ?? 'active'),
        (int) $user['id'],
    ]);

    $member = Member::find((int) $user['id']);
    assert_not_null($member, 'fixture member exists');

    return $member;
};

/** Configure Package A's Upline Support switches and ladder for one case. */
$p30cPackage = static function (array $options = []): array {
    $package = Package::findBySlug('package-a');
    assert_not_null($package, 'Package A is seeded');

    $packageId = (int) $package['id'];
    $enabled   = (int) ($options['enabled'] ?? 1);
    $levels    = (int) ($options['levels'] ?? 3);
    $minDirect = (int) ($options['min_directs'] ?? 3);
    $rates     = (array) ($options['rates'] ?? [1 => 10.0, 2 => 5.0, 3 => 2.0]);

    db()->prepare(
        'UPDATE packages
            SET upline_support_enabled = ?,
                upline_support_levels = ?,
                upline_support_min_directs = ?
          WHERE id = ?'
    )->execute([$enabled, $levels, $minDirect, $packageId]);

    $upsert = db()->prepare(
        'INSERT INTO package_upline_support_levels (package_id, level, percent)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE percent = ?'
    );

    for ($level = 1; $level <= 10; $level++) {
        $value = number_format((float) ($rates[$level] ?? 0.0), 3, '.', '');
        $upsert->execute([$packageId, $level, $value, $value]);
    }

    $fresh = Package::find($packageId);
    assert_not_null($fresh, 'configured package exists');

    return $fresh;
};

/** Turn the global switch on or off. */
$p30cGlobal = static function (bool $on = true): void {
    setting_set('upline_support_enabled', $on ? '1' : '0');
    setting_cache_clear();
    setting_all();
};

/** A fresh active member below a parent with the package set. */
$p30cChild = static function (array $parent, array $package, array $options = []) use ($p30cMember): array {
    return $p30cMember($options + [
        'sponsor_id'    => (int) $parent['id'],
        'package_id'    => (int) $package['id'],
        'is_active'     => 1,
        'member_status' => 'active',
        'role'          => 'member',
    ]);
};

/** Add $count direct members under a candidate. */
$p30cDirects = static function (array $candidate, array $package, int $count = 3, array $options = []) use ($p30cChild): array {
    $out = [];

    for ($i = 0; $i < $count; $i++) {
        $out[] = $p30cChild($candidate, $package, $options);
    }

    return $out;
};

/** Create a fresh earner row. */
$p30cEarner = static function () use ($p30cMember): array {
    return $p30cMember();
};

/** Create a credited referral commission + its approved activation. */
$p30cCommission = static function (
    array $earner,
    array $package,
    float $amount = 100.0,
    string $type = 'direct_referral',
    int $level = 1,
    string $status = 'credited'
): int {
    $source       = test_user('p30c_src_' . bin2hex(random_bytes(5)));
    $activationId = Activation::create([
        'user_id'        => (int) $source['id'],
        'package_id'     => (int) $package['id'],
        'amount'         => (float) $package['price'],
        'payment_method' => 'code',
        'status'         => 'approved',
    ]);

    return Commission::create([
        'user_id'        => (int) $earner['id'],
        'type'           => $type,
        'amount'         => $amount,
        'level'          => $level,
        'source_user_id' => (int) $source['id'],
        'package_id'     => (int) $package['id'],
        'activation_id'  => $activationId,
        'status'         => $status,
        'reason'         => $status === 'skipped' ? 'fixture skip' : null,
    ]);
};

$p30cWallet = static fn (): WalletService => new WalletService();
$p30cRun    = static fn (int $commissionId): array => (new UplineSupportService())->onCommissionAward($commissionId);

$p30cAwardMap = static function (int $commissionId): array {
    $map = [];

    foreach (UplineSupportAward::forCommission($commissionId) as $row) {
        $map[(int) $row['level'] . ':' . (int) $row['user_id']] = $row;
    }

    return $map;
};

return [

    /* ---------- P30C-T1: trigger and pool math ------------------- */

    'P30C an indirect referral commission also triggers support' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $child   = $p30cChild($earner, $package);
        $before  = $p30cWallet()->balance((int) $child['id']);

        $commissionId = $p30cCommission($earner, $package, 100.0, 'indirect_referral', 2);
        $summary      = $p30cRun($commissionId);

        assert_true($summary['processed']);
        assert_same(10.0, $summary['total']);
        assert_same(1, $summary['credited_rows']);
        assert_same($before + 10.0, $p30cWallet()->balance((int) $child['id']));
    },

    'P30C only a credited referral commission is processed' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $child   = $p30cChild($earner, $package);
        $before  = $p30cWallet()->balance((int) $child['id']);

        $commissionId = $p30cCommission($earner, $package, 100.0, 'direct_referral', 1, 'skipped');
        $summary      = $p30cRun($commissionId);

        assert_false($summary['processed']);
        assert_same(0.0, $summary['total']);
        assert_count(0, UplineSupportAward::forCommission($commissionId));
        $row = Commission::find($commissionId);
        assert_null($row['upline_support_processed_at'], 'a skipped commission is never stamped');
        assert_same(0.0, (float) $row['upline_support_total']);
        assert_same($before, $p30cWallet()->balance((int) $child['id']));
    },

    'P30C pool math rounds half-up to the centavo' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $child   = $p30cChild($earner, $package);
        $before  = $p30cWallet()->balance((int) $child['id']);

        /* 0.05 × 10% = 0.005 → one centavo, not zero. */
        $commissionId = $p30cCommission($earner, $package, 0.05);
        $summary      = $p30cRun($commissionId);

        assert_same(0.01, $summary['total']);
        assert_same(0.01, $summary['levels'][1]['pool']);
        assert_same(1, $summary['levels'][1]['eligible']);
        assert_same(0.01, $summary['levels'][1]['paid']);

        $rows = UplineSupportAward::forCommission($commissionId);
        assert_count(1, $rows);
        assert_same('credited', $rows[0]['status']);
        assert_same(0.05, $rows[0]['base_amount']);
        assert_same(10.0, $rows[0]['rate_pct']);
        assert_same(0.01, $rows[0]['pool_amount']);
        assert_same(0.01, $rows[0]['amount']);
        assert_not_null($rows[0]['ledger_id']);
        assert_same($before + 0.01, $p30cWallet()->balance((int) $child['id']));

        $commission = Commission::find($commissionId);
        assert_not_null($commission['upline_support_processed_at']);
        assert_same(0.01, (float) $commission['upline_support_total']);
    },

    'P30C odd-centavo split gives the extra centavo to the lowest IDs' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();

        $recipients = [
            $p30cChild($earner, $package),
            $p30cChild($earner, $package),
            $p30cChild($earner, $package),
        ];

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $recipients);
        sort($ids, SORT_NUMERIC);

        $commissionId = $p30cCommission($earner, $package, 1000.0);
        $summary      = $p30cRun($commissionId);

        assert_same(100.0, $summary['total']);
        assert_same(3, $summary['credited_rows']);
        assert_same(0, $summary['skipped_rows']);

        $credited = UplineSupportAward::creditedForCommission($commissionId);
        assert_count(3, $credited);

        assert_same($ids[0], $credited[0]['user_id']);
        assert_same($ids[1], $credited[1]['user_id']);
        assert_same($ids[2], $credited[2]['user_id']);
        assert_same(33.34, $credited[0]['amount'], 'lowest id gets the extra centavo');
        assert_same(33.33, $credited[1]['amount']);
        assert_same(33.33, $credited[2]['amount']);

        $sum = round($credited[0]['amount'] + $credited[1]['amount'] + $credited[2]['amount'], 2);
        assert_same(100.0, $sum, 'the shares equal the pool');

        foreach ($credited as $row) {
            assert_same(100.0, $row['pool_amount'], 'each row snapshots the whole level pool');
        }
    },

    'P30C three eligible and ten eligible split the same pool to the centavo' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);

        $earnerThree = $p30cEarner();
        for ($i = 0; $i < 3; $i++) {
            $p30cChild($earnerThree, $package);
        }
        $threeCommission = $p30cCommission($earnerThree, $package, 1000.0);
        $threeSummary    = $p30cRun($threeCommission);
        $threeRows       = UplineSupportAward::creditedForCommission($threeCommission);

        assert_same(100.0, $threeSummary['total']);
        assert_same([33.34, 33.33, 33.33], array_map(static fn (array $r): float => $r['amount'], $threeRows));

        $earnerTen = $p30cEarner();
        for ($i = 0; $i < 10; $i++) {
            $p30cChild($earnerTen, $package);
        }
        $tenCommission = $p30cCommission($earnerTen, $package, 1000.0);
        $tenSummary    = $p30cRun($tenCommission);
        $tenRows       = UplineSupportAward::creditedForCommission($tenCommission);

        assert_same(100.0, $tenSummary['total']);
        assert_same(10, $tenSummary['credited_rows']);
        assert_count(10, $tenRows);

        foreach ($tenRows as $row) {
            assert_same(10.0, $row['amount'], 'ten eligible downlines get 10.00 each');
        }
    },

    /* ---------- P30C-T1: eligibility and walk rules -------------- */

    'P30C eligibility requires active package membership and required active directs' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cDirects, $p30cMember, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 3, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();

        $good = $p30cChild($earner, $package);
        $p30cDirects($good, $package, 3);

        $short = $p30cChild($earner, $package);
        $p30cDirects($short, $package, 2);
        $p30cChild($short, $package, ['is_active' => 0]);

        $inactive = $p30cChild($earner, $package, ['is_active' => 0]);
        $p30cDirects($inactive, $package, 3);

        $pending = $p30cChild($earner, $package, ['member_status' => 'pending']);
        $p30cDirects($pending, $package, 3);

        $noPackage = $p30cChild($earner, $package, ['package_id' => null]);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $summary      = $p30cRun($commissionId);

        assert_same(10.0, $summary['total']);
        assert_same(1, $summary['credited_rows']);
        assert_same(4, $summary['skipped_rows']);
        assert_same(1, $summary['levels'][1]['eligible']);

        $map = [];

        foreach (UplineSupportAward::forCommission($commissionId) as $row) {
            $map[$row['user_id']] = $row;
        }

        assert_same('credited', $map[(int) $good['id']]['status']);
        assert_same(10.0, $map[(int) $good['id']]['amount']);
        assert_not_null($map[(int) $good['id']]['ledger_id']);

        assert_same('skipped', $map[(int) $short['id']]['status']);
        assert_same('needs 3 active directs (has 2)', $map[(int) $short['id']]['reason']);
        assert_same(0.0, $map[(int) $short['id']]['amount']);
        assert_null($map[(int) $short['id']]['ledger_id']);

        assert_same('skipped', $map[(int) $inactive['id']]['status']);
        assert_same('inactive', $map[(int) $inactive['id']]['reason']);

        assert_same('skipped', $map[(int) $pending['id']]['status']);
        assert_same('inactive', $map[(int) $pending['id']]['reason']);

        assert_same('skipped', $map[(int) $noPackage['id']]['status']);
        assert_same('inactive', $map[(int) $noPackage['id']]['reason']);

        assert_same(0.0, $p30cWallet()->balance((int) $short['id']), 'a skipped downline gets no money');
        assert_same(10.0, $p30cWallet()->balance((int) $good['id']));
    },

    'P30C required directs zero disables only the direct-count filter' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();

        $active   = $p30cChild($earner, $package);
        $inactive = $p30cChild($earner, $package, ['is_active' => 0]);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $summary      = $p30cRun($commissionId);

        assert_same(1, $summary['credited_rows']);
        assert_same(1, $summary['skipped_rows']);
        assert_same(10.0, $p30cWallet()->balance((int) $active['id']), 'zero directs is enough when the filter is off');
        assert_same(0.0, $p30cWallet()->balance((int) $inactive['id']), 'the other active conditions still apply');

        $rows = [];

        foreach (UplineSupportAward::forCommission($commissionId) as $row) {
            $rows[$row['user_id']] = $row;
        }

        assert_same('credited', $rows[(int) $active['id']]['status']);
        assert_same('skipped', $rows[(int) $inactive['id']]['status']);
        assert_same('inactive', $rows[(int) $inactive['id']]['reason']);
    },

    'P30C no compression consumes an ineligible level and pays a deeper eligible downline' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cDirects, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage([
            'levels'      => 2,
            'min_directs' => 3,
            'rates'       => [1 => 10.0, 2 => 5.0],
        ]);
        $earner = $p30cEarner();

        $levelOne = $p30cChild($earner, $package);
        $levelTwo = $p30cChild($levelOne, $package);
        $p30cDirects($levelTwo, $package, 3);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $summary      = $p30cRun($commissionId);

        assert_same(5.0, $summary['total']);
        assert_same(1, $summary['credited_rows']);
        assert_same(1, $summary['skipped_rows']);
        assert_same(0.0, $p30cWallet()->balance((int) $levelOne['id']), 'the ineligible level-one downline is unpaid');
        assert_same(5.0, $p30cWallet()->balance((int) $levelTwo['id']), 'the level-two downline keeps its own level');

        $rows = UplineSupportAward::forCommission($commissionId);
        assert_count(2, $rows);

        $byLevel = [];

        foreach ($rows as $row) {
            $byLevel[(int) $row['level']] = $row;
        }

        assert_same('skipped', $byLevel[1]['status']);
        assert_same('needs 3 active directs (has 1)', $byLevel[1]['reason']);
        assert_same(0.0, $byLevel[1]['amount']);
        assert_same('credited', $byLevel[2]['status']);
        assert_same(5.0, $byLevel[2]['amount']);
        assert_same((int) $levelTwo['id'], $byLevel[2]['user_id']);
    },

    'P30C levels used caps the walk even when a higher stored rate exists' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage([
            'levels'      => 2,
            'min_directs' => 0,
            'rates'       => [1 => 10.0, 2 => 5.0, 3 => 50.0],
        ]);
        $earner  = $p30cEarner();
        $level1  = $p30cChild($earner, $package);
        $level2  = $p30cChild($level1, $package);
        $level3  = $p30cChild($level2, $package);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $summary      = $p30cRun($commissionId);

        assert_same(15.0, $summary['total']);
        assert_same(2, $summary['credited_rows']);
        assert_count(2, UplineSupportAward::forCommission($commissionId));
        assert_same(0.0, $p30cWallet()->balance((int) $level3['id']), 'level three is outside the used levels');
        assert_same(10.0, $p30cWallet()->balance((int) $level1['id']));
        assert_same(5.0, $p30cWallet()->balance((int) $level2['id']));
    },

    'P30C a zero-rate level writes no rows and deeper levels continue' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage([
            'levels'      => 3,
            'min_directs' => 0,
            'rates'       => [1 => 10.0, 2 => 0.0, 3 => 2.0],
        ]);
        $earner = $p30cEarner();
        $level1 = $p30cChild($earner, $package);
        $level2 = $p30cChild($level1, $package);
        $level3 = $p30cChild($level2, $package);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $summary      = $p30cRun($commissionId);

        assert_same(12.0, $summary['total']);
        assert_same(2, $summary['credited_rows']);
        assert_same(0, $summary['skipped_rows']);
        assert_same(0.0, $summary['levels'][2]['pool']);
        assert_same(0.0, $summary['levels'][2]['paid']);
        assert_same(2.0, $summary['levels'][3]['paid']);

        $rows    = UplineSupportAward::forCommission($commissionId);
        $byLevel = [];

        foreach ($rows as $row) {
            $byLevel[(int) $row['level']] = $row;
        }

        assert_count(2, $rows);
        assert_true(isset($byLevel[1], $byLevel[3]));
        assert_false(isset($byLevel[2]), 'a zero-rate level writes no rows');
        assert_same(0.0, $p30cWallet()->balance((int) $level2['id']));
        assert_same(2.0, $p30cWallet()->balance((int) $level3['id']), 'level three still pays');
    },

    /* ---------- P30C-T1: switches, replay, safety ---------------- */

    'P30C global switch off stamps processed with zero and pays nothing' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(false);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $child   = $p30cChild($earner, $package);
        $before  = $p30cWallet()->balance((int) $child['id']);
        $ledgerBefore = (int) db()->query("SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'upline_support'")->fetchColumn();

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $summary      = $p30cRun($commissionId);

        assert_true($summary['processed']);
        assert_same(0.0, $summary['total']);
        assert_same(0, $summary['credited_rows']);
        assert_same(0, $summary['skipped_rows']);
        assert_same([], $summary['levels']);

        $commission = Commission::find($commissionId);
        assert_not_null($commission['upline_support_processed_at'], 'the commission is stamped even when the switch is off');
        assert_same(0.0, (float) $commission['upline_support_total']);
        assert_count(0, UplineSupportAward::forCommission($commissionId));
        assert_same($ledgerBefore, (int) db()->query("SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'upline_support'")->fetchColumn());
        assert_same($before, $p30cWallet()->balance((int) $child['id']));

        /* Turning the switch on later must not backfill the stamped row. */
        $p30cGlobal(true);
        $replay = $p30cRun($commissionId);
        assert_same(0.0, $replay['total']);
        assert_count(0, UplineSupportAward::forCommission($commissionId));
        assert_same($before, $p30cWallet()->balance((int) $child['id']));
    },

    'P30C package switch off stamps processed with zero and pays nothing' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['enabled' => 0, 'levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $child   = $p30cChild($earner, $package);
        $before  = $p30cWallet()->balance((int) $child['id']);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $summary      = $p30cRun($commissionId);

        assert_true($summary['processed']);
        assert_same(0.0, $summary['total']);
        assert_count(0, UplineSupportAward::forCommission($commissionId));
        $commission = Commission::find($commissionId);
        assert_not_null($commission['upline_support_processed_at']);
        assert_same(0.0, (float) $commission['upline_support_total']);

        db()->prepare('UPDATE packages SET upline_support_enabled = 1 WHERE id = ?')->execute([(int) $package['id']]);
        $replay = $p30cRun($commissionId);
        assert_same(0.0, $replay['total']);
        assert_count(0, UplineSupportAward::forCommission($commissionId));
        assert_same($before, $p30cWallet()->balance((int) $child['id']));
    },

    'P30C replay returns the existing summary and moves no money again' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $first   = $p30cChild($earner, $package);
        $second  = $p30cChild($earner, $package);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $firstRun     = $p30cRun($commissionId);

        assert_same(10.0, $firstRun['total']);
        assert_same(2, $firstRun['credited_rows']);

        $awardsBefore = (int) db()->query(
            'SELECT COUNT(*) FROM upline_support_awards WHERE source_commission_id = ' . $commissionId
        )->fetchColumn();
        $ledgerBefore = (int) db()->query(
            "SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'upline_support'"
        )->fetchColumn();
        $balanceFirst  = $p30cWallet()->balance((int) $first['id']);
        $balanceSecond = $p30cWallet()->balance((int) $second['id']);
        $stampBefore   = (string) Commission::find($commissionId)['upline_support_processed_at'];

        $replay = $p30cRun($commissionId);

        assert_false($replay['processed']);
        assert_true($replay['replayed']);
        assert_same(10.0, $replay['total']);
        assert_same(2, $replay['credited_rows']);
        assert_same(0, $replay['skipped_rows']);
        assert_same(10.0, $replay['levels'][1]['pool']);
        assert_same(2, $replay['levels'][1]['eligible']);
        assert_same(10.0, $replay['levels'][1]['paid']);

        assert_same($awardsBefore, (int) db()->query(
            'SELECT COUNT(*) FROM upline_support_awards WHERE source_commission_id = ' . $commissionId
        )->fetchColumn());
        assert_same($ledgerBefore, (int) db()->query(
            "SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'upline_support'"
        )->fetchColumn());
        assert_same($balanceFirst, $p30cWallet()->balance((int) $first['id']));
        assert_same($balanceSecond, $p30cWallet()->balance((int) $second['id']));
        assert_same($stampBefore, (string) Commission::find($commissionId)['upline_support_processed_at']);
    },

    'P30C no cascade writes no commission rows' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $p30cChild($earner, $package);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $commissionsBefore = (int) db()->query('SELECT COUNT(*) FROM commissions')->fetchColumn();

        $p30cRun($commissionId);

        assert_same($commissionsBefore, (int) db()->query('SELECT COUNT(*) FROM commissions')->fetchColumn(), 'support never inserts a commission');
        assert_count(1, UplineSupportAward::forCommission($commissionId), 'only the original commission paid support');
    },

    'P30C no backfill leaves a pre-stamped commission unpaid after switches turn on' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(false);
        $package = $p30cPackage(['enabled' => 0, 'levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $child   = $p30cChild($earner, $package);
        $before  = $p30cWallet()->balance((int) $child['id']);

        $commissionId = $p30cCommission($earner, $package, 100.0);

        /* Migration 033 stamps every existing commission processed with zero. */
        db()->prepare(
            'UPDATE commissions
                SET upline_support_processed_at = NOW(), upline_support_total = 0.00
              WHERE id = ?'
        )->execute([$commissionId]);

        $p30cGlobal(true);
        db()->prepare('UPDATE packages SET upline_support_enabled = 1 WHERE id = ?')->execute([(int) $package['id']]);

        $summary = $p30cRun($commissionId);

        assert_false($summary['processed']);
        assert_true($summary['replayed']);
        assert_same(0.0, $summary['total']);
        assert_count(0, UplineSupportAward::forCommission($commissionId));
        assert_same($before, $p30cWallet()->balance((int) $child['id']));

        $commission = Commission::find($commissionId);
        assert_not_null($commission['upline_support_processed_at']);
        assert_same(0.0, (float) $commission['upline_support_total']);
    },

    'P30C a zero-share recipient gets a skipped row and no wallet credit' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();

        $recipients = [
            $p30cChild($earner, $package),
            $p30cChild($earner, $package),
            $p30cChild($earner, $package),
        ];

        /* 0.20 × 10% = 2 centavos; three eligible recipients → 1, 1, 0. */
        $commissionId = $p30cCommission($earner, $package, 0.20);
        $summary      = $p30cRun($commissionId);

        assert_same(0.02, $summary['total']);
        assert_same(2, $summary['credited_rows']);
        assert_same(1, $summary['skipped_rows']);
        assert_same(3, $summary['levels'][1]['eligible']);
        assert_same(0.02, $summary['levels'][1]['paid']);

        $rows = UplineSupportAward::forCommission($commissionId);
        assert_count(3, $rows);

        assert_same('credited', $rows[0]['status']);
        assert_same(0.01, $rows[0]['amount']);
        assert_same('credited', $rows[1]['status']);
        assert_same(0.01, $rows[1]['amount']);
        assert_same('skipped', $rows[2]['status']);
        assert_same(0.0, $rows[2]['amount']);
        assert_same('share rounds to zero', $rows[2]['reason']);
        assert_null($rows[2]['ledger_id']);

        assert_same(0.01, $p30cWallet()->balance((int) $recipients[0]['id']));
        assert_same(0.01, $p30cWallet()->balance((int) $recipients[1]['id']));
        assert_same(0.0, $p30cWallet()->balance((int) $recipients[2]['id']));
    },

    'P30C a wallet failure rolls the whole pass back' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cWallet): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $first   = $p30cChild($earner, $package);
        $second  = $p30cChild($earner, $package);

        $commissionId  = $p30cCommission($earner, $package, 100.0);
        $firstBefore   = $p30cWallet()->balance((int) $first['id']);
        $ledgerBefore  = (int) db()->query("SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'upline_support'")->fetchColumn();

        /* The first recipient is credited; the second fails the wallet
         * invariant (withdrawable > total) after that first credit. */
        db()->prepare('UPDATE users SET ewallet_balance = 0.00, withdrawable_balance = 50.00 WHERE id = ?')
            ->execute([(int) $second['id']]);

        /* The harness owns the outer transaction, so the service's own
         * nested savepoint must undo every partial support write before
         * rethrowing to the caller. */
        $pdo    = db();
        $thrown = null;

        try {
            (new UplineSupportService($pdo))->onCommissionAward($commissionId, $pdo);
        } catch (Throwable $e) {
            $thrown = $e;
        }

        assert_not_null($thrown, 'the wallet failure must surface');
        assert_true($thrown instanceof WalletException, 'the failure is a WalletException, got ' . ($thrown === null ? 'none' : $thrown::class));

        assert_count(0, UplineSupportAward::forCommission($commissionId), 'no award row survives');
        assert_same($ledgerBefore, (int) db()->query("SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'upline_support'")->fetchColumn(), 'no wallet credit survives');
        assert_same($firstBefore, $p30cWallet()->balance((int) $first['id']), 'the first recipient balance is restored');

        $commission = Commission::find($commissionId);
        assert_null($commission['upline_support_processed_at'], 'the commission stays retryable');
        assert_same(0.0, (float) $commission['upline_support_total']);

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok'], 'reconcile stays clean after the rollback: ' . json_encode($report['problems']));
    },

    /* ---------- P30C-T1: reconcile ------------------------------- */

    'P30C reconcile passes on a clean pass and on an empty ledger' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun): void {
        $empty = (new UplineSupportService())->reconcile();
        assert_true($empty['ok'], 'an empty Upline Support ledger reconciles');
        assert_same(0, $empty['checked']);
        assert_same([], $empty['problems']);

        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $p30cChild($earner, $package);
        $p30cChild($earner, $package);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $p30cRun($commissionId);

        $report = (new UplineSupportService())->reconcile();

        assert_true($report['ok'], 'clean pass reconciles: ' . json_encode($report['problems']));
        assert_same(2, $report['checked']);
        assert_same([], $report['problems']);
    },

    'P30C reconcile catches a tampered commission stamp total' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $p30cChild($earner, $package);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $p30cRun($commissionId);

        db()->prepare('UPDATE commissions SET upline_support_total = 999.00 WHERE id = ?')->execute([$commissionId]);

        $report = (new UplineSupportService())->reconcile();
        assert_false($report['ok']);
        assert_contains('commission_total', implode("\n", $report['problems']));
    },

    'P30C reconcile catches a missing wallet credit' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $p30cChild($earner, $package);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $p30cRun($commissionId);

        $ledgerId = (int) db()->query(
            "SELECT id FROM ewallet_ledger WHERE ref_type = 'upline_support' ORDER BY id DESC LIMIT 1"
        )->fetchColumn();
        assert_true($ledgerId > 0);

        db()->prepare('DELETE FROM ewallet_ledger WHERE id = ?')->execute([$ledgerId]);

        $report = (new UplineSupportService())->reconcile();
        assert_false($report['ok']);
        $text = implode("\n", $report['problems']);
        assert_contains('missing_ledger', $text);
        assert_contains('credits_total', $text);
    },

    'P30C reconcile catches an unstamped commission with awards' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun): void {
        $p30cGlobal(true);
        $package = $p30cPackage(['levels' => 1, 'min_directs' => 0, 'rates' => [1 => 10.0]]);
        $earner  = $p30cEarner();
        $p30cChild($earner, $package);

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $p30cRun($commissionId);

        db()->prepare('UPDATE commissions SET upline_support_processed_at = NULL WHERE id = ?')->execute([$commissionId]);

        $report = (new UplineSupportService())->reconcile();
        assert_false($report['ok']);
        $text = implode("\n", $report['problems']);
        assert_contains('unstamped_commission', $text);
        assert_contains('unstamped_award', $text);
    },

    /* ---------- P30C-T2: award model ----------------------------- */

    'P30C award model returns credited and skipped rows, filters, totals and exports' => function () use ($p30cPackage, $p30cGlobal, $p30cEarner, $p30cChild, $p30cCommission, $p30cRun): void {
        $p30cGlobal(true);
        $package = $p30cPackage([
            'levels'      => 2,
            'min_directs' => 1,
            'rates'       => [1 => 10.0, 2 => 5.0],
        ]);
        $earner = $p30cEarner();

        $activeA   = $p30cChild($earner, $package);
        $inactiveC = $p30cChild($earner, $package, ['is_active' => 0]);
        $activeB   = $p30cChild($activeA, $package);
        $p30cChild($activeB, $package); // one active direct for B (level 3, not walked)

        $commissionId = $p30cCommission($earner, $package, 100.0);
        $p30cRun($commissionId);

        $all = UplineSupportAward::forCommission($commissionId);
        assert_count(3, $all, 'two credited rows and one skipped row');
        assert_count(2, UplineSupportAward::creditedForCommission($commissionId));
        assert_count(1, UplineSupportAward::skippedForCommission($commissionId));

        $skipped = UplineSupportAward::skippedForCommission($commissionId)[0];
        assert_same('inactive', $skipped['reason']);
        assert_same((int) $inactiveC['id'], $skipped['user_id']);
        assert_same($inactiveC['username'], $skipped['recipient_username']);
        assert_same($earner['username'], $skipped['earner_username']);
        assert_same('direct_referral', $skipped['commission_type']);
        assert_same('direct_referral', $skipped['earner_commission_type']);
        assert_same(1, $skipped['commission_level']);
        assert_same('Package A', $skipped['package_name']);

        $found = UplineSupportAward::find((int) $all[0]['id']);
        assert_not_null($found);
        assert_same((int) $all[0]['id'], $found['id']);

        /* Invalid filters fall back to defaults. */
        $junk = UplineSupportAward::normaliseFilters([
            'status' => 'paid', 'level' => '99', 'package_id' => '0',
            'from' => 'not-a-date', 'to' => '2026-13-40', 'user_id' => -4,
        ]);
        assert_same(UplineSupportAward::filterDefaults(), $junk);

        /* Admin filters. */
        assert_same(3, UplineSupportAward::countAdmin([]));
        assert_same(1, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['status' => 'skipped'])));
        assert_same(2, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['level' => '1'])));
        assert_same(1, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['level' => '2'])));
        assert_same(3, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['package_id' => (string) $package['id']])));
        assert_same(1, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['q' => $activeA['username']])));
        assert_same(3, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['q' => $earner['username']])));
        assert_same(3, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['from' => date('Y-m-d', strtotime('-1 day'))])));
        assert_same(0, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['to' => date('Y-m-d', strtotime('-30 days'))])));

        /* Date filter finds a back-dated skipped row. */
        db()->prepare('UPDATE upline_support_awards SET created_at = DATE_SUB(NOW(), INTERVAL 40 DAY)
                        WHERE source_commission_id = ? AND status = ?')
            ->execute([$commissionId, 'skipped']);

        assert_same(1, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['to' => date('Y-m-d', strtotime('-30 days'))])));
        assert_same(2, UplineSupportAward::countAdmin(UplineSupportAward::normaliseFilters(['from' => date('Y-m-d', strtotime('-1 day'))])));

        /* Admin pagination. */
        $pageOne = UplineSupportAward::adminList([], Paginator::make(3, 1, 2));
        $pageTwo = UplineSupportAward::adminList([], Paginator::make(3, 2, 2));
        assert_count(2, $pageOne);
        assert_count(1, $pageTwo);

        /* Member scope: own credited rows only. */
        $aFilters = UplineSupportAward::normaliseFilters(['status' => 'skipped']);
        assert_same(0, UplineSupportAward::countForUser((int) $activeA['id'], $aFilters), 'a member cannot widen to skipped rows');
        assert_same(1, UplineSupportAward::countForUser((int) $activeA['id'], []));
        $aRows = UplineSupportAward::pageForUser((int) $activeA['id'], [], Paginator::make(1, 1, 10));
        assert_count(1, $aRows);
        assert_same((int) $activeA['id'], $aRows[0]['user_id']);
        assert_same('credited', $aRows[0]['status']);
        assert_same(10.0, $aRows[0]['amount']);

        $memberRows = UplineSupportAward::forMember((int) $activeA['id']);
        assert_count(1, $memberRows);

        /* Member totals and the per-level breakdown. */
        $totals = UplineSupportAward::totalsForUser((int) $activeA['id']);
        assert_same(1, $totals['count']);
        assert_same(10.0, $totals['credited']);
        assert_same(10.0, $totals['this_month']);
        assert_not_null($totals['last_at']);

        $memberLevels = UplineSupportAward::levelBreakdown((int) $activeA['id']);
        assert_same(10.0, $memberLevels[1]['amount']);
        assert_same(1, $memberLevels[1]['count']);
        assert_same(0.0, $memberLevels[2]['amount']);
        assert_same(0, $memberLevels[2]['count']);

        $adminLevels = UplineSupportAward::byLevel();
        assert_same(10.0, $adminLevels[1]['amount']);
        assert_same(1, $adminLevels[1]['count']);
        assert_same(1, $adminLevels[1]['skipped']);
        assert_same(5.0, $adminLevels[2]['amount']);
        assert_same(1, $adminLevels[2]['count']);
        assert_same(0.0, $adminLevels[3]['amount']);
        assert_same(0, $adminLevels[3]['count']);

        /* Admin totals and stats. */
        $adminTotals = UplineSupportAward::totals();
        assert_same(3, $adminTotals['rows']);
        assert_same(2, $adminTotals['credited_rows']);
        assert_same(1, $adminTotals['skipped_rows']);
        assert_same(15.0, $adminTotals['credited_total']);
        assert_same(15.0, $adminTotals['this_month']);
        assert_same(2, $adminTotals['recipients']);
        assert_same(7.5, $adminTotals['average']);
        assert_same(15.0, $adminTotals['pool_total']);
        assert_same(2, $adminTotals['top_level']);

        $stats = UplineSupportAward::stats();
        assert_same($adminTotals['credited_total'], $stats['credited_total']);
        assert_same($adminTotals['credited_rows'], $stats['credited']);
        assert_same($adminTotals['skipped_rows'], $stats['skipped']);

        /* Export rows: both calling conventions; member export is credited-only. */
        assert_count(3, UplineSupportAward::exportRows(null, []));
        assert_count(3, UplineSupportAward::exportRows([]));
        assert_count(1, UplineSupportAward::exportRows(null, ['status' => 'skipped']));
        assert_count(1, UplineSupportAward::exportRows((int) $activeA['id'], []));
        assert_count(1, UplineSupportAward::exportRows([], null, (int) $activeA['id']));

        $headers = UplineSupportAward::csvHeader();
        assert_count(14, $headers);
        $csv = UplineSupportAward::csvRows(UplineSupportAward::exportRows(null, []));
        assert_count(3, $csv);
        assert_count(14, $csv[0]);
        assert_same((string) $commissionId, $csv[0][1], 'CSV carries source commission id');
        assert_same('Package A', UplineSupportAward::find((int) $all[0]['id'])['package_name']);

        assert_count(10, UplineSupportAward::memberCsvHeader());
        $memberCsv = UplineSupportAward::memberCsvRows($memberRows);
        assert_count(1, $memberCsv);
        assert_count(10, $memberCsv[0]);
    },
];
