<?php
declare(strict_types=1);

/* ==============================================================
 *  PackagePayoutReportTest — Phase 31B read-only per-activation
 *  read model (plan §3).
 *
 *  Every case builds its own members/activations through the real
 *  activation path, inside the harness transaction, and scopes the
 *  read model with a unique member-search token so seeded demo rows
 *  never affect the assertions.
 * ============================================================== */

/** Unique token used as a `q` filter to scope a case's fixtures. */
$pprToken = static fn (string $prefix = 'ppr'): string => $prefix . bin2hex(random_bytes(4));

/** Build a member row with the requested links and status. */
$pprMember = static function (string $token, string $label, array $fields = []): array {
    $username = $token . '_' . $label;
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

/** A fresh active member with the package set. */
$pprActive = static function (string $token, string $label, array $package, ?int $sponsorId = null, array $extra = []) use ($pprMember): array {
    return $pprMember($token, $label, array_merge([
        'package_id'    => (int) $package['id'],
        'sponsor_id'    => $sponsorId,
        'is_active'     => 1,
        'member_status' => 'active',
        'role'          => 'member',
    ], $extra));
};

/** A fresh pending member waiting to activate. */
$pprPending = static function (string $token, string $label, ?int $sponsorId = null, array $extra = []) use ($pprMember): array {
    return $pprMember($token, $label, array_merge([
        'package_id'    => null,
        'sponsor_id'    => $sponsorId,
        'is_active'     => 1,
        'member_status' => 'pending',
        'role'          => 'member',
    ], $extra));
};

/** Configure a seeded package and its two ladders for one case. */
$pprPackage = static function (array $options = []): array {
    $slug = (string) ($options['slug'] ?? 'package-a');
    $row  = Package::findBySlug($slug);
    assert_not_null($row, $slug . ' is seeded');

    $packageId = (int) $row['id'];
    $price     = array_key_exists('price', $options) ? (float) $options['price'] : (float) $row['price'];
    $levels    = (array) ($options['levels'] ?? []);
    $rates     = (array) ($options['rates'] ?? []);

    db()->prepare(
        'UPDATE packages
            SET price = ?,
                direct_referral_bonus = ?,
                indirect_enabled = ?,
                upline_support_enabled = ?,
                upline_support_levels = ?,
                upline_support_min_directs = ?,
                binary_enabled = ?,
                binary_points = ?
          WHERE id = ?'
    )->execute([
        number_format($price, 2, '.', ''),
        number_format((float) ($options['direct'] ?? 100.0), 2, '.', ''),
        (int) ($options['indirect_enabled'] ?? 0),
        (int) ($options['support_enabled'] ?? 0),
        (int) ($options['support_levels'] ?? 0),
        (int) ($options['min_directs'] ?? 0),
        (int) ($options['binary_enabled'] ?? 0),
        (int) ($options['binary_points'] ?? 0),
        $packageId,
    ]);

    $levelUpsert = db()->prepare(
        'INSERT INTO package_levels (package_id, level, amount)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE amount = VALUES(amount)'
    );

    for ($level = 2; $level <= 10; $level++) {
        $levelUpsert->execute([
            $packageId,
            $level,
            number_format((float) ($levels[$level] ?? 0.0), 2, '.', ''),
        ]);
    }

    $supportUpsert = db()->prepare(
        'INSERT INTO package_upline_support_levels (package_id, level, percent)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE percent = VALUES(percent)'
    );

    for ($level = 1; $level <= 10; $level++) {
        $supportUpsert->execute([
            $packageId,
            $level,
            number_format((float) ($rates[$level] ?? 0.0), 3, '.', ''),
        ]);
    }

    $fresh = Package::find($packageId);
    assert_not_null($fresh, 'configured package exists');

    return $fresh;
};

/** Reset the global switches relevant to package payout streams. */
$pprSettings = static function (array $values = []): void {
    $defaults = [
        'commission_direct_enabled'          => '1',
        'commission_indirect_enabled'        => '1',
        'commission_indirect_max_levels'     => '10',
        'commission_requires_active_sponsor' => '1',
        'upline_support_enabled'             => '0',
        'package_binary_enabled'             => '0',
        'package_binary_requires_package'    => '1',
        'binary_pair_points'                 => '1000',
        'binary_pair_pct'                    => '10.000',
        'binary_daily_pair_cap'              => '20',
        'binary_requires_active'             => '1',
        'binary_hold_days'                   => '7',
        'binary_reversal_enabled'            => '1',
    ];

    foreach (array_merge($defaults, $values) as $key => $value) {
        setting_set($key, (string) $value);
    }

    setting_cache_clear();
    setting_all();
};

/** Complete an approved activation through the shared real path. */
$pprActivate = static function (array $member, array $package, array $overrides = []): int {
    $data = $overrides + [
        'user_id'        => (int) $member['id'],
        'package_id'     => (int) $package['id'],
        'amount'         => (float) $package['price'],
        'payment_method' => 'code',
        'status'         => 'approved',
    ];

    $activationId = Activation::create($data);

    if ((string) $data['status'] === 'approved') {
        (new ActivationService())->complete($activationId);
    }

    return $activationId;
};

/** The seeded primary admin actor. */
$pprAdmin = static function (): array {
    $admin = db()->query("SELECT * FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id LIMIT 1")->fetch();
    assert_true(is_array($admin), 'seeded admin exists');

    return $admin;
};

/** Find one row by activation id from a perActivation result. */
$pprRow = static function (array $result, int $activationId): array {
    foreach ($result['rows'] as $row) {
        if ((int) $row['activation_id'] === $activationId) {
            return $row;
        }
    }

    fail('activation #' . $activationId . ' not found in perActivation result');
};

/** Force an activation's completion instant (for historical-date fixtures). */
$pprStamp = static function (int $activationId, string $datetime): void {
    db()->prepare('UPDATE activations SET commission_processed_at = ? WHERE id = ?')
        ->execute([$datetime, $activationId]);
};

/** Build a linear sponsor chain ending in a pending buyer. */
$pprChain = static function (string $token, array $package, int $depth, array $inactiveLevels = []) use ($pprActive, $pprPending): array {
    $upline = [];

    for ($i = 1; $i <= $depth; $i++) {
        $upline[$i] = $pprActive(
            $token,
            'u' . $i,
            $package,
            null,
            ['is_active' => in_array($i, $inactiveLevels, true) ? 0 : 1]
        );
    }

    for ($i = 1; $i <= $depth; $i++) {
        db()->prepare('UPDATE users SET sponsor_id = ? WHERE id = ?')
            ->execute([$i < $depth ? (int) $upline[$i + 1]['id'] : null, (int) $upline[$i]['id']]);
    }

    $buyer = $pprPending($token, 'buyer', $depth > 0 ? (int) $upline[1]['id'] : null);

    return ['buyer' => $buyer, 'upline' => $upline];
};

/** Build the standard package-binary tree (admin -> boss -> a -> b -> c -> buyers). */
$pprBinaryTree = static function (string $token, array $package) use ($pprMember, $pprActive, $pprPending, $pprAdmin): array {
    $admin  = $pprAdmin();
    $plain  = ['package_id' => null, 'sponsor_id' => null, 'is_active' => 1, 'member_status' => 'active'];
    $boss   = $pprMember($token, 'boss', $plain);
    $a      = $pprMember($token, 'a', $plain);
    $b      = $pprMember($token, 'b', $plain);
    $c      = $pprActive($token, 'c', $package);
    $sideR  = $pprMember($token, 'sider', $plain);
    $d      = $pprMember($token, 'd', $plain);
    $buyerA = $pprPending($token, 'buyera');
    $buyerB = $pprPending($token, 'buyerb');
    $adminId = (int) $admin['id'];

    $insertNode = static function (int $userId, ?int $uplineId, ?string $side, int $depth, string $path, string $state) use ($adminId): void {
        db()->prepare(
            'INSERT IGNORE INTO binary_nodes
               (user_id, upline_id, side, root_id, depth, path, state, placed_at, placed_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)'
        )->execute([$userId, $uplineId, $side, $adminId, $depth, $path, $state, $adminId]);
    };

    $insertNode($adminId, null, null, 0, '', 'root');
    $insertNode((int) $boss['id'], $adminId, 'right', 1, 'R', 'placed');
    $insertNode((int) $a['id'], (int) $boss['id'], 'left', 2, 'RL', 'placed');
    $insertNode((int) $b['id'], (int) $a['id'], 'left', 3, 'RLL', 'placed');
    $insertNode((int) $c['id'], (int) $b['id'], 'left', 4, 'RLLL', 'placed');
    $insertNode((int) $buyerA['id'], (int) $c['id'], 'left', 5, 'RLLLL', 'placed');
    $insertNode((int) $buyerB['id'], (int) $c['id'], 'right', 5, 'RLLLR', 'placed');
    $insertNode((int) $sideR['id'], (int) $a['id'], 'right', 3, 'RLR', 'placed');
    $insertNode((int) $d['id'], (int) $boss['id'], 'right', 2, 'RR', 'placed');

    return [
        'admin'  => $admin,
        'boss'   => $boss,
        'a'      => $a,
        'b'      => $b,
        'c'      => $c,
        'sideR'  => $sideR,
        'd'      => $d,
        'buyerA' => $buyerA,
        'buyerB' => $buyerB,
    ];
};

return [

    /* ---------- Payment methods and exclusion rules -------------- */

    'P31B payment methods: code, e-wallet and manual approve included; reject, pending, cancelled and unstamped excluded' => function () use ($pprToken, $pprPackage, $pprSettings, $pprPending, $pprAdmin): void {
        $pprSettings();
        $package = $pprPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);
        $token = $pprToken('pprpay');
        $admin = $pprAdmin();

        $service = new ActivationService();

        /* Registration code — real request/redemption path with the seeded unused code. */
        $codeBuyer = $pprPending($token, 'code');
        $codeRun   = $service->request((int) $codeBuyer['id'], [
            'method'     => 'code',
            'reg_code'   => 'DEMO-PKGA-2A7K',
            'package_id' => (string) $package['id'],
        ]);
        $codeId = (int) $codeRun['activation_id'];

        /* E-wallet — real request path after a top-up. */
        $walletBuyer = $pprPending($token, 'ewallet');
        (new WalletService())->credit((int) $walletBuyer['id'], '5000.00', 'topup', null, 'P31B fixture top-up', false);
        $walletRun = $service->request((int) $walletBuyer['id'], [
            'method'     => 'ewallet',
            'package_id' => (string) $package['id'],
        ]);
        $walletId = (int) $walletRun['activation_id'];

        /* Manual gcash approval — real review path. */
        $manualBuyer = $pprPending($token, 'manual_ok');
        $manualId    = Activation::create([
            'user_id'        => (int) $manualBuyer['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => (float) $package['price'],
            'payment_method' => 'gcash',
            'status'         => 'pending_review',
            'reference_no'   => 'PPR-GCASH-OK',
        ]);
        $service->approve($manualId, $admin);

        /* Manual rejected — must not appear. */
        $rejectBuyer = $pprPending($token, 'manual_reject');
        $rejectId    = Activation::create([
            'user_id'        => (int) $rejectBuyer['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => (float) $package['price'],
            'payment_method' => 'gcash',
            'status'         => 'pending_review',
            'reference_no'   => 'PPR-GCASH-NO',
        ]);
        $service->reject($rejectId, $admin, 'Proof unreadable');

        /* Manual pending review — must not appear. */
        $pendingBuyer = $pprPending($token, 'manual_pending');
        $pendingId    = Activation::create([
            'user_id'        => (int) $pendingBuyer['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => (float) $package['price'],
            'payment_method' => 'bank',
            'status'         => 'pending_review',
            'reference_no'   => 'PPR-BANK-PENDING',
        ]);

        /* Pending payment, cancelled, and approved-without-stamp — excluded. */
        $pendingPayBuyer = $pprPending($token, 'pending_pay');
        $pendingPayId    = Activation::create([
            'user_id'        => (int) $pendingPayBuyer['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => (float) $package['price'],
            'payment_method' => 'code',
            'status'         => 'pending_payment',
        ]);

        $cancelledBuyer = $pprPending($token, 'cancelled');
        $cancelledId    = Activation::create([
            'user_id'        => (int) $cancelledBuyer['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => (float) $package['price'],
            'payment_method' => 'bank',
            'status'         => 'cancelled',
        ]);

        $unstampedBuyer = $pprPending($token, 'unstamped');
        $unstampedId    = Activation::create([
            'user_id'        => (int) $unstampedBuyer['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => (float) $package['price'],
            'payment_method' => 'maya',
            'status'         => 'approved',
        ]);

        $page = PackagePayoutReport::perActivation(['q' => $token], 1, 50);
        assert_same(3, $page['total']);
        assert_count(3, $page['rows']);
        assert_same(1, $page['page']);
        assert_same(50, $page['per_page']);
        assert_same(1, $page['pages']);

        $ids = array_map(static fn (array $row): int => (int) $row['activation_id'], $page['rows']);
        sort($ids);
        $expectedIds = [$codeId, $walletId, $manualId];
        sort($expectedIds);
        assert_same($expectedIds, $ids, 'only completed paid entries appear');

        $byId = [];
        foreach ($page['rows'] as $row) {
            $byId[(int) $row['activation_id']] = $row;
        }

        assert_same('code', $byId[$codeId]['payment_method']);
        assert_same('ewallet', $byId[$walletId]['payment_method']);
        assert_same('gcash', $byId[$manualId]['payment_method']);
        assert_same($package['name'], $byId[$manualId]['package_name']);
        assert_same($package['slug'], $byId[$manualId]['package_slug']);
        assert_same((float) $package['price'], $byId[$manualId]['pay_in']);
        assert_same('PPR-GCASH-OK', $byId[$manualId]['reference_no']);
        assert_same($token . '_manual_ok', $byId[$manualId]['username']);
        assert_same(ucfirst($token . '_manual_ok') . ' Test', $byId[$manualId]['member_name']);
        assert_same($token . '_manual_ok@test.local', $byId[$manualId]['email']);
        assert_same((int) $admin['id'], $byId[$manualId]['reviewer_id']);
        assert_same((string) $admin['username'], $byId[$manualId]['reviewer_username']);
        assert_same((string) $admin['full_name'], $byId[$manualId]['reviewer_name']);
        assert_not_null($byId[$manualId]['reviewed_at']);
        assert_not_null($byId[$manualId]['commission_processed_at']);
        assert_same(substr((string) $byId[$manualId]['commission_processed_at'], 0, 10), $byId[$manualId]['completion_date']);
        assert_null($byId[$codeId]['reviewer_id']);
        assert_null($byId[$walletId]['reviewer_id']);
        assert_same(0.0, $byId[$manualId]['actual_committed']);
        assert_same(0.0, $byId[$manualId]['actual_ratio_pct']);
        assert_same('0.00%', $byId[$manualId]['actual_ratio_label']);
        assert_same(PackagePayoutReport::PURCHASE_FIRST, $byId[$manualId]['purchase_marker']);
        assert_true($byId[$manualId]['is_first_purchase']);
        assert_null($byId[$manualId]['configured_ceiling']);
        assert_null($byId[$manualId]['ceiling_ratio_pct']);
        assert_null($byId[$manualId]['ceiling_ratio_label']);
        assert_null($byId[$manualId]['snapshot_basis']);

        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(3, $summary['activation_count']);
        assert_same((float) $package['price'] * 3, $summary['pay_in_total']);
        assert_same(0.0, $summary['actual_committed']);
        assert_same(0.0, $summary['actual_ratio_pct']);
        assert_same('0.00%', $summary['actual_ratio_label']);
        assert_null($summary['configured_ceiling']);
        assert_null($summary['ceiling_ratio_pct']);
        assert_null($summary['ceiling_ratio_label']);
        assert_same(0.0, $summary['captured_pay_in_total']);
        assert_same([
            'captured'                  => 0,
            'backfilled_current_config' => 0,
            'missing'                   => 3,
            'total'                     => 3,
        ], $summary['ceiling_coverage']);

        foreach ([$rejectId, $pendingId, $pendingPayId, $cancelledId, $unstampedId] as $excludedId) {
            assert_null(PackagePayoutReport::findActivation($excludedId), 'excluded activation #' . $excludedId . ' has no detail');
        }

        assert_null(PackagePayoutReport::findActivation(0));
        assert_null(PackagePayoutReport::findActivation(999999999));
    },

    /* ---------- Direct only + purchase marker -------------------- */

    'P31B direct-only activation exposes header, markers and detail lines; a later activation is an upgrade' => function () use ($pprToken, $pprPackage, $pprSettings, $pprActive, $pprPending, $pprActivate, $pprRow): void {
        $pprSettings();
        $package  = $pprPackage(['direct' => 100.0]);
        $packageB = $pprPackage(['slug' => 'package-b', 'direct' => 200.0]);
        $token    = $pprToken('pprdir');

        $sponsorOne = $pprActive($token, 'sponsor1', $package);
        $sponsorTwo = $pprActive($token, 'sponsor2', $package);
        $buyer      = $pprPending($token, 'buyer', (int) $sponsorOne['id']);

        $firstId = $pprActivate($buyer, $package, [
            'amount'         => 4498.00,
            'payment_method' => 'code',
            'reference_no'   => 'PPR-DIRECT-1',
        ]);

        $detail = PackagePayoutReport::findActivation($firstId);
        assert_not_null($detail);
        $header = $detail['header'];

        assert_same($firstId, $header['activation_id']);
        assert_same((int) $buyer['id'], $header['user_id']);
        assert_same($token . '_buyer', $header['username']);
        assert_same(ucfirst($token . '_buyer') . ' Test', $header['member_name']);
        assert_same($token . '_buyer@test.local', $header['email']);
        assert_same((int) $package['id'], $header['package_id']);
        assert_same('Package A', $header['package_name']);
        assert_same('package-a', $header['package_slug']);
        assert_same('code', $header['payment_method']);
        assert_same('PPR-DIRECT-1', $header['reference_no']);
        assert_null($header['reviewer_id']);
        assert_null($header['reviewer_username']);
        assert_null($header['reviewer_name']);
        assert_null($header['reviewed_at']);
        assert_same(4498.0, $header['pay_in']);
        assert_same(100.0, $header['direct_credited']);
        assert_same(0.0, $header['direct_skipped']);
        assert_same(0.0, $header['indirect_credited']);
        assert_same(0.0, $header['indirect_skipped']);
        assert_same([], $header['indirect_levels']);
        assert_same(0, $header['indirect_level_count']);
        assert_same([], $header['indirect_skipped_levels']);
        assert_same(0, $header['skipped_commission_count']);
        assert_same(0, $header['voided_commission_count']);
        assert_same(0.0, $header['upline_support_credited']);
        assert_same(0, $header['upline_support_skipped_count']);
        assert_same(0.0, $header['upline_support_unallocated']);
        assert_same(0.0, $header['upline_support_pool_total']);
        assert_same(0, $header['binary_points']);
        assert_same(0, $header['binary_points_placed']);
        assert_same(0.0, $header['binary_credited']);
        assert_same(0.0, $header['binary_pending']);
        assert_same(0.0, $header['binary_reversed']);
        assert_same(0.0, $header['binary_unrecovered']);
        assert_same(0.0, $header['binary_net']);
        assert_false($header['binary_has_reversal']);
        assert_same(100.0, $header['actual_committed']);
        assert_same(2.22, $header['actual_ratio_pct']);
        assert_same('2.22%', $header['actual_ratio_label']);
        assert_null($header['configured_ceiling']);
        assert_null($header['ceiling_ratio_pct']);
        assert_null($header['ceiling_ratio_label']);
        assert_null($header['snapshot_basis']);
        assert_same(0.0, $header['skipped_commission_due']);
        assert_same(0.0, $header['skipped_due_total']);
        assert_same(PackagePayoutReport::PURCHASE_FIRST, $header['purchase_marker']);
        assert_true($header['is_first_purchase']);
        assert_not_null($header['binary_processed_at']);

        assert_count(1, $detail['lines']['direct']);
        $direct = $detail['lines']['direct'][0];
        assert_same(1, $direct['level']);
        assert_same((int) $sponsorOne['id'], $direct['recipient_id']);
        assert_same($token . '_sponsor1', $direct['recipient_username']);
        assert_same(ucfirst($token . '_sponsor1') . ' Test', $direct['recipient_name']);
        assert_same(100.0, $direct['amount']);
        assert_same('credited', $direct['status']);
        assert_null($direct['reason']);
        assert_not_null($direct['ledger_id']);
        assert_true((int) $direct['commission_id'] > 0);
        assert_true($direct['created_at'] !== '');
        assert_same([], $detail['lines']['indirect']);
        assert_same([], $detail['lines']['upline_support']);
        assert_same([], $detail['lines']['binary']);

        /* A second activation by the same member is marked as an upgrade. */
        db()->prepare('UPDATE users SET sponsor_id = ? WHERE id = ?')
            ->execute([(int) $sponsorTwo['id'], (int) $buyer['id']]);
        $secondId = $pprActivate($buyer, $packageB, [
            'amount'         => 6998.00,
            'payment_method' => 'gcash',
            'reference_no'   => 'PPR-UPGRADE-2',
        ]);

        $result = PackagePayoutReport::perActivation(['q' => $token], 1, 20);
        assert_same(2, $result['total']);
        $firstRow  = $pprRow($result, $firstId);
        $secondRow = $pprRow($result, $secondId);

        assert_same(PackagePayoutReport::PURCHASE_FIRST, $firstRow['purchase_marker']);
        assert_true($firstRow['is_first_purchase']);
        assert_same(PackagePayoutReport::PURCHASE_UPGRADE, $secondRow['purchase_marker']);
        assert_false($secondRow['is_first_purchase']);
        assert_same(200.0, $secondRow['direct_credited']);
        assert_same(200.0, $secondRow['actual_committed']);
        assert_same('package-b', $secondRow['package_slug']);
        assert_same(6998.0, $secondRow['pay_in']);

        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(2, $summary['activation_count']);
        assert_same(11496.0, $summary['pay_in_total']);
        assert_same(300.0, $summary['actual_committed']);
        assert_same(2.61, $summary['actual_ratio_pct']);
        assert_same('2.61%', $summary['actual_ratio_label']);
    },

    /* ---------- Full 10-level chain + Upline Support (worked 2) -- */

    'P31B full 10-level indirect chain + Upline Support matches worked example 2 and Report parity' => function () use ($pprToken, $pprPackage, $pprSettings, $pprMember, $pprActive, $pprPending, $pprAdmin): void {
        $pprSettings(['upline_support_enabled' => '1']);
        $package = $pprPackage([
            'direct'           => 500.0,
            'indirect_enabled' => 1,
            'levels'           => [
                2 => 100.0, 3 => 50.0, 4 => 40.0, 5 => 30.0,
                6 => 20.0, 7 => 10.0, 8 => 5.0, 9 => 5.0, 10 => 5.0,
            ],
            'support_enabled'  => 1,
            'support_levels'   => 3,
            'min_directs'      => 3,
            'rates'            => [1 => 10.0, 2 => 5.0, 3 => 2.0],
        ]);
        $token = $pprToken('pprw2');
        $admin = $pprAdmin();

        $u = [];
        for ($i = 1; $i <= 10; $i++) {
            $u[$i] = $pprMember($token, 'u' . $i, [
                'package_id'    => (int) $package['id'],
                'sponsor_id'    => $i < 10 ? null : null, // linked below once ids exist
                'is_active'     => 1,
                'member_status' => 'active',
                'role'          => 'member',
            ]);
        }

        for ($i = 1; $i <= 10; $i++) {
            db()->prepare('UPDATE users SET sponsor_id = ? WHERE id = ?')
                ->execute([$i < 10 ? (int) $u[$i + 1]['id'] : null, (int) $u[$i]['id']]);
        }

        $f1    = $pprActive($token, 'f1', $package, (int) $u[1]['id']);
        $f2    = $pprActive($token, 'f2', $package, (int) $u[1]['id']);
        $buyer = $pprPending($token, 'buyer', (int) $u[1]['id']);

        $aid = Activation::create([
            'user_id'        => (int) $buyer['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => '4498.00',
            'payment_method' => 'gcash',
            'status'         => 'pending_review',
            'reference_no'   => 'PPR-EX2-GCASH-0001',
        ]);
        (new ActivationService())->approve($aid, $admin);

        $result = PackagePayoutReport::perActivation(['q' => $token], 1, 20);
        assert_same(1, $result['total']);
        assert_count(1, $result['rows']);
        $row = $result['rows'][0];
        assert_same($aid, $row['activation_id']);
        assert_same('gcash', $row['payment_method']);
        assert_same(4498.0, $row['pay_in']);
        assert_same(500.0, $row['direct_credited']);
        assert_same(0.0, $row['direct_skipped']);
        assert_same(265.0, $row['indirect_credited']);
        assert_same(0.0, $row['indirect_skipped']);
        assert_same([2, 3, 4, 5, 6, 7, 8, 9, 10], $row['indirect_levels']);
        assert_same(9, $row['indirect_level_count']);
        assert_same([], $row['indirect_skipped_levels']);
        assert_same(0, $row['skipped_commission_count']);
        assert_same(0, $row['voided_commission_count']);
        assert_same(13.3, $row['upline_support_credited']);
        assert_same(30, $row['upline_support_skipped_count']);
        assert_same(79.75, $row['upline_support_unallocated']);
        assert_same(93.05, $row['upline_support_pool_total']);
        assert_same(0, $row['binary_points']);
        assert_same(0, $row['binary_points_placed']);
        assert_same(0.0, $row['binary_net']);
        assert_same(778.3, $row['actual_committed']);
        assert_same(17.3, $row['actual_ratio_pct']);
        assert_same('17.30%', $row['actual_ratio_label']);
        assert_same(0.0, $row['skipped_commission_due']);
        assert_same(79.75, $row['skipped_due_total']);
        assert_same(PackagePayoutReport::PURCHASE_FIRST, $row['purchase_marker']);
        assert_null($row['configured_ceiling']);
        assert_null($row['ceiling_ratio_pct']);
        assert_null($row['ceiling_ratio_label']);

        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(1, $summary['activation_count']);
        assert_same(4498.0, $summary['pay_in_total']);
        assert_same(778.3, $summary['actual_committed']);
        assert_same(500.0, $summary['direct_credited']);
        assert_same(265.0, $summary['indirect_credited']);
        assert_same(0.0, $summary['direct_skipped']);
        assert_same(0.0, $summary['indirect_skipped']);
        assert_same(13.3, $summary['upline_support_credited']);
        assert_same(30, $summary['upline_support_skipped_count']);
        assert_same(79.75, $summary['upline_support_unallocated']);
        assert_same(93.05, $summary['upline_support_pool_total']);
        assert_same(17.3, $summary['actual_ratio_pct']);
        assert_same('17.30%', $summary['actual_ratio_label']);
        assert_same(0.0, $summary['skipped_commission_due']);
        assert_same(79.75, $summary['skipped_due_total']);
        assert_same(0, $summary['binary_points']);
        assert_same(0, $summary['binary_points_placed']);
        assert_same(0.0, $summary['binary_net']);
        assert_null($summary['configured_ceiling']);
        assert_null($summary['ceiling_ratio_pct']);
        assert_null($summary['ceiling_ratio_label']);
        assert_same(0.0, $summary['captured_pay_in_total']);
        assert_same([
            'captured'                  => 0,
            'backfilled_current_config' => 0,
            'missing'                   => 1,
            'total'                     => 1,
        ], $summary['ceiling_coverage']);

        $detail = PackagePayoutReport::findActivation($aid);
        assert_not_null($detail);
        assert_count(1, $detail['lines']['direct']);
        assert_count(9, $detail['lines']['indirect']);
        assert_count(33, $detail['lines']['upline_support']);
        assert_same([], $detail['lines']['binary']);

        $indirectLevels = array_map(static fn (array $line): int => (int) $line['level'], $detail['lines']['indirect']);
        assert_same([2, 3, 4, 5, 6, 7, 8, 9, 10], $indirectLevels);
        $indirectAmounts = array_map(static fn (array $line): float => (float) $line['amount'], $detail['lines']['indirect']);
        assert_same([100.0, 50.0, 40.0, 30.0, 20.0, 10.0, 5.0, 5.0, 5.0], $indirectAmounts);
        assert_same((int) $u[2]['id'], $detail['lines']['indirect'][0]['recipient_id']);
        assert_same((int) $u[10]['id'], $detail['lines']['indirect'][8]['recipient_id']);

        $creditedSupport = array_values(array_filter(
            $detail['lines']['upline_support'],
            static fn (array $line): bool => $line['status'] === 'credited'
        ));
        $skippedSupport = array_values(array_filter(
            $detail['lines']['upline_support'],
            static fn (array $line): bool => $line['status'] === 'skipped'
        ));
        assert_count(3, $creditedSupport);
        assert_count(30, $skippedSupport);
        foreach ($creditedSupport as $line) {
            assert_same((int) $u[1]['id'], $line['recipient_id']);
            assert_same($u[1]['username'], $line['recipient_username']);
            assert_same('credited', $line['status']);
            assert_null($line['reason']);
            assert_not_null($line['ledger_id']);
        }
        foreach ($skippedSupport as $line) {
            assert_same('skipped', $line['status']);
            assert_not_null($line['reason']);
            assert_null($line['ledger_id']);
        }
        $creditedAmounts = array_map(static fn (array $line): float => (float) $line['amount'], $creditedSupport);
        sort($creditedAmounts);
        assert_same([0.8, 2.5, 10.0], $creditedAmounts);

        /* Parity with the existing Report methods for the same day window. */
        $day = substr((string) $row['commission_processed_at'], 0, 10);
        $commissionsReport = Report::commissionSummary($day, $day);
        $supportReport     = Report::uplineSupportSummary($day, $day);
        $binaryReport      = Report::packageBinarySummary($day, $day);

        assert_same($commissionsReport['amount'], $summary['direct_credited'] + $summary['indirect_credited']);
        assert_same($commissionsReport['skipped'], $summary['skipped_commission_count']);
        assert_same(10, (int) $commissionsReport['count']);
        assert_same(0, (int) $commissionsReport['skipped']);

        assert_same($supportReport['credited'], $summary['upline_support_credited']);
        assert_same($supportReport['skipped'], $summary['upline_support_skipped_count']);
        assert_same(3, (int) $supportReport['count']);
        assert_same(1, (int) $supportReport['recipients']);
        /* Documented definitional difference: Report::uplineSupportSummary
         * pool_total sums distinct pools of CREDITED rows only (13.30); the
         * read model's pool_total/unallocated include skipped-only pools
         * (audit only, never actual money) — 93.05 vs 13.30, difference 79.75. */
        assert_same(13.3, (float) $supportReport['pool_total']);
        assert_same(93.05, $summary['upline_support_pool_total']);
        assert_same(79.75, round($summary['upline_support_pool_total'] - (float) $supportReport['pool_total'], 2));
        assert_same($summary['upline_support_unallocated'], round($summary['upline_support_pool_total'] - $summary['upline_support_credited'], 2));

        assert_same(0.0, (float) $binaryReport['amount']);
        assert_same(0.0, (float) $binaryReport['pending_amount']);
        assert_same(0.0, (float) $binaryReport['unrecovered']);
        assert_same(0.0, $summary['binary_net']);

        /* Wallet ledger parity for the same day window. */
        $ledgerStmt = db()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN ref_type = 'commission' AND type = 'credit' THEN amount ELSE 0 END), 0) AS commission_credits,
                    COALESCE(SUM(CASE WHEN ref_type = 'upline_support' AND type = 'credit' THEN amount ELSE 0 END), 0) AS support_credits,
                    COALESCE(SUM(CASE WHEN ref_type = 'binary' AND type = 'credit' THEN amount ELSE 0 END), 0) AS binary_credits
               FROM ewallet_ledger
              WHERE created_at >= ? AND created_at < ?"
        );
        $ledgerStmt->execute([
            $day . ' 00:00:00',
            date('Y-m-d', (int) strtotime($day . ' +1 day')) . ' 00:00:00',
        ]);
        $ledger = $ledgerStmt->fetch();
        assert_true(is_array($ledger));
        assert_same($summary['direct_credited'] + $summary['indirect_credited'], round((float) $ledger['commission_credits'], 2));
        assert_same($summary['upline_support_credited'], round((float) $ledger['support_credits'], 2));
        assert_same($summary['binary_credited'], round((float) $ledger['binary_credits'], 2));
    },

    /* ---------- Disabled switches and zero levels ----------------- */

    'P31B disabled switches, zero levels and support off leave no stray stream rows' => function () use ($pprToken, $pprPackage, $pprSettings, $pprChain, $pprActivate, $pprRow): void {
        $configure = static function (array $overrides = []) use ($pprPackage): array {
            return $pprPackage($overrides + [
                'price'            => 1000.0,
                'direct'           => 100.0,
                'indirect_enabled' => 1,
                'levels'           => [2 => 50.0, 3 => 40.0],
                'support_enabled'  => 1,
                'support_levels'   => 1,
                'min_directs'      => 0,
                'rates'            => [1 => 10.0, 2 => 5.0],
                'binary_enabled'   => 0,
            ]);
        };

        /* A. Global indirect switch off: only the direct row is written. */
        $pprSettings(['commission_indirect_enabled' => '0']);
        $package = $configure();
        $tokenA  = $pprToken('pprdisa');
        $chainA  = $pprChain($tokenA, $package, 3);
        $aidA    = $pprActivate($chainA['buyer'], $package, ['amount' => 1000.00]);
        $detailA = PackagePayoutReport::findActivation($aidA);
        assert_not_null($detailA);
        $rowA = $detailA['header'];
        assert_same(100.0, $rowA['direct_credited']);
        assert_same(0.0, $rowA['indirect_credited']);
        assert_same([], $rowA['indirect_levels']);
        assert_same(0, $rowA['indirect_level_count']);
        assert_same(100.0, $rowA['actual_committed']);
        assert_same(10.0, $rowA['actual_ratio_pct']);
        assert_same('10.00%', $rowA['actual_ratio_label']);
        assert_count(1, $detailA['lines']['direct']);
        assert_same([], $detailA['lines']['indirect']);
        assert_same([], $detailA['lines']['upline_support']);
        assert_same(0.0, $rowA['upline_support_credited']);
        assert_same(0, $rowA['upline_support_skipped_count']);
        assert_same(0.0, $rowA['upline_support_pool_total']);

        /* B. Package indirect switch off (global on): still direct only. */
        $pprSettings();
        $package = $configure(['indirect_enabled' => 0]);
        $tokenB  = $pprToken('pprdisb');
        $chainB  = $pprChain($tokenB, $package, 2);
        $aidB    = $pprActivate($chainB['buyer'], $package, ['amount' => 1000.00]);
        $rowB    = $pprRow(PackagePayoutReport::perActivation(['q' => $tokenB], 1, 10), $aidB);
        assert_same(100.0, $rowB['direct_credited']);
        assert_same(0.0, $rowB['indirect_credited']);
        assert_same([], $rowB['indirect_levels']);
        assert_same(100.0, $rowB['actual_committed']);

        /* C. Global direct switch off: no direct row at all; indirect ladder runs. */
        $pprSettings(['commission_direct_enabled' => '0']);
        $package = $configure();
        $tokenC  = $pprToken('pprdisc');
        $chainC  = $pprChain($tokenC, $package, 3);
        $aidC    = $pprActivate($chainC['buyer'], $package, ['amount' => 1000.00]);
        $detailC = PackagePayoutReport::findActivation($aidC);
        assert_not_null($detailC);
        $rowC = $detailC['header'];
        assert_same(0.0, $rowC['direct_credited']);
        assert_same(0.0, $rowC['direct_skipped']);
        assert_same(0, $rowC['skipped_commission_count']);
        assert_same(90.0, $rowC['indirect_credited']);
        assert_same([2, 3], $rowC['indirect_levels']);
        assert_same(9.0, $rowC['actual_ratio_pct']);
        assert_same('9.00%', $rowC['actual_ratio_label']);
        assert_same([], $detailC['lines']['direct']);
        assert_count(2, $detailC['lines']['indirect']);

        /* D. Zero level amount is consumed with no row; deeper level keeps its place. */
        $pprSettings();
        $package = $configure(['levels' => [2 => 0.0, 3 => 40.0]]);
        $tokenD  = $pprToken('pprdisd');
        $chainD  = $pprChain($tokenD, $package, 3);
        $aidD    = $pprActivate($chainD['buyer'], $package, ['amount' => 1000.00]);
        $detailD = PackagePayoutReport::findActivation($aidD);
        assert_not_null($detailD);
        $rowD = $detailD['header'];
        assert_same(100.0, $rowD['direct_credited']);
        assert_same(40.0, $rowD['indirect_credited']);
        assert_same([3], $rowD['indirect_levels']);
        assert_same(1, $rowD['indirect_level_count']);
        assert_same(140.0, $rowD['actual_committed']);
        assert_same(14.0, $rowD['actual_ratio_pct']);
        assert_count(1, $detailD['lines']['indirect']);
        assert_same(3, $detailD['lines']['indirect'][0]['level']);
        assert_same(40.0, $detailD['lines']['indirect'][0]['amount']);
        assert_same((int) $chainD['upline'][3]['id'], $detailD['lines']['indirect'][0]['recipient_id']);
        /* Package switch is on but the global Upline Support switch is off: no rows. */
        assert_same(0.0, $rowD['upline_support_credited']);
        assert_same(0, $rowD['upline_support_skipped_count']);
        assert_same(0.0, $rowD['upline_support_pool_total']);
        assert_same([], $detailD['lines']['upline_support']);

        /* E. commission_indirect_max_levels below 2 disables the indirect ladder. */
        $pprSettings(['commission_indirect_max_levels' => '1']);
        $package = $configure();
        $tokenE  = $pprToken('pprdise');
        $chainE  = $pprChain($tokenE, $package, 3);
        $aidE    = $pprActivate($chainE['buyer'], $package, ['amount' => 1000.00]);
        $rowE    = $pprRow(PackagePayoutReport::perActivation(['q' => $tokenE], 1, 10), $aidE);
        assert_same(100.0, $rowE['direct_credited']);
        assert_same(0.0, $rowE['indirect_credited']);
        assert_same([], $rowE['indirect_levels']);
        assert_same(100.0, $rowE['actual_committed']);

        /* F. Global Upline Support on but package switch off: no support awards. */
        $pprSettings(['upline_support_enabled' => '1']);
        $package = $configure(['support_enabled' => 0, 'indirect_enabled' => 0]);
        $tokenF  = $pprToken('pprdiszf');
        $chainF  = $pprChain($tokenF, $package, 1);
        $aidF    = $pprActivate($chainF['buyer'], $package, ['amount' => 1000.00]);
        $detailF = PackagePayoutReport::findActivation($aidF);
        assert_not_null($detailF);
        $rowF = $detailF['header'];
        assert_same(100.0, $rowF['direct_credited']);
        assert_same(0.0, $rowF['upline_support_credited']);
        assert_same(0, $rowF['upline_support_skipped_count']);
        assert_same(0.0, $rowF['upline_support_unallocated']);
        assert_same(0.0, $rowF['upline_support_pool_total']);
        assert_same([], $detailF['lines']['upline_support']);
        assert_same(100.0, $rowF['actual_committed']);
        assert_same(10.0, $rowF['actual_ratio_pct']);
    },

    /* ---------- Skipped sponsors and voided commissions ------------ */

    'P31B skipped sponsors are audit-only, never actual, and voided commissions are excluded' => function () use ($pprToken, $pprPackage, $pprSettings, $pprActive, $pprPending, $pprChain, $pprActivate): void {
        $pprSettings();
        $package = $pprPackage([
            'price'            => 1000.0,
            'direct'           => 100.0,
            'indirect_enabled' => 1,
            'levels'           => [2 => 50.0],
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);

        /* Inactive direct sponsor: direct commission is skipped (due), never actual. */
        $token         = $pprToken('pprskip');
        $sponsor       = $pprActive($token, 'sponsor', $package, null, ['is_active' => 0]);
        $voidRecipient = $pprActive($token, 'voidrecipient', $package);
        $buyer         = $pprPending($token, 'buyer', (int) $sponsor['id']);
        $aid           = $pprActivate($buyer, $package, ['amount' => 1000.00]);

        $voidedCommissionId = Commission::create([
            'user_id'        => (int) $voidRecipient['id'],
            'type'           => 'indirect_referral',
            'amount'         => 77.00,
            'level'          => 9,
            'source_user_id' => (int) $buyer['id'],
            'package_id'     => (int) $package['id'],
            'activation_id'  => $aid,
            'status'         => 'voided',
            'reason'         => 'fixture voided',
        ]);
        assert_true($voidedCommissionId > 0);

        $detail = PackagePayoutReport::findActivation($aid);
        assert_not_null($detail);
        $row = $detail['header'];
        assert_same(0.0, $row['direct_credited']);
        assert_same(100.0, $row['direct_skipped']);
        assert_same(0.0, $row['indirect_credited']);
        assert_same(0.0, $row['indirect_skipped']);
        assert_same([], $row['indirect_levels']);
        assert_same([], $row['indirect_skipped_levels']);
        assert_same(1, $row['skipped_commission_count']);
        assert_same(1, $row['voided_commission_count']);
        assert_same(100.0, $row['skipped_commission_due']);
        assert_same(100.0, $row['skipped_due_total']);
        assert_same(0.0, $row['actual_committed']);
        assert_same(0.0, $row['actual_ratio_pct']);
        assert_same('0.00%', $row['actual_ratio_label']);

        assert_count(1, $detail['lines']['direct']);
        $skippedDirect = $detail['lines']['direct'][0];
        assert_same('skipped', $skippedDirect['status']);
        assert_same(100.0, $skippedDirect['amount']);
        assert_same('recipient is not active', $skippedDirect['reason']);
        assert_null($skippedDirect['ledger_id']);
        assert_count(1, $detail['lines']['indirect']);
        $voidedLine = $detail['lines']['indirect'][0];
        assert_same('voided', $voidedLine['status']);
        assert_same(77.0, $voidedLine['amount']);
        assert_same(9, $voidedLine['level']);
        assert_same('fixture voided', $voidedLine['reason']);
        assert_null($voidedLine['ledger_id']);

        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(1, $summary['activation_count']);
        assert_same(1000.0, $summary['pay_in_total']);
        assert_same(0.0, $summary['actual_committed']);
        assert_same(0.0, $summary['direct_credited']);
        assert_same(100.0, $summary['direct_skipped']);
        assert_same(1, $summary['skipped_commission_count']);
        assert_same(1, $summary['voided_commission_count']);
        assert_same(100.0, $summary['skipped_commission_due']);
        assert_same(100.0, $summary['skipped_due_total']);
        assert_same(0.0, $summary['actual_ratio_pct']);
        assert_same('0.00%', $summary['actual_ratio_label']);

        /* Inactive level-2 sponsor: direct credited, indirect skipped. */
        $token2 = $pprToken('pprskipind');
        $chain2 = $pprChain($token2, $package, 2, [2]);
        $aid2   = $pprActivate($chain2['buyer'], $package, ['amount' => 1000.00]);
        $detail2 = PackagePayoutReport::findActivation($aid2);
        assert_not_null($detail2);
        $row2 = $detail2['header'];
        assert_same(100.0, $row2['direct_credited']);
        assert_same(0.0, $row2['direct_skipped']);
        assert_same(0.0, $row2['indirect_credited']);
        assert_same(50.0, $row2['indirect_skipped']);
        assert_same([], $row2['indirect_levels']);
        assert_same([2], $row2['indirect_skipped_levels']);
        assert_same(1, $row2['skipped_commission_count']);
        assert_same(50.0, $row2['skipped_commission_due']);
        assert_same(50.0, $row2['skipped_due_total']);
        assert_same(100.0, $row2['actual_committed']);
        assert_same(10.0, $row2['actual_ratio_pct']);
        assert_same('10.00%', $row2['actual_ratio_label']);

        assert_count(1, $detail2['lines']['direct']);
        assert_same('credited', $detail2['lines']['direct'][0]['status']);
        assert_same(100.0, $detail2['lines']['direct'][0]['amount']);
        assert_not_null($detail2['lines']['direct'][0]['ledger_id']);
        assert_count(1, $detail2['lines']['indirect']);
        $skippedIndirect = $detail2['lines']['indirect'][0];
        assert_same('skipped', $skippedIndirect['status']);
        assert_same(2, $skippedIndirect['level']);
        assert_same(50.0, $skippedIndirect['amount']);
        assert_same('recipient is not active', $skippedIndirect['reason']);
        assert_same((int) $chain2['upline'][2]['id'], $skippedIndirect['recipient_id']);
        assert_null($skippedIndirect['ledger_id']);
    },

    /* ---------- Upline Support split, skipped and unallocated ------ */

    'P31B Upline Support splits a multi-candidate pool, skips inactive candidates and reports unallocated pools' => function () use ($pprToken, $pprPackage, $pprSettings, $pprActive, $pprPending, $pprActivate): void {
        $pprSettings(['upline_support_enabled' => '1']);
        $package = $pprPackage([
            'price'            => 1000.0,
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'support_levels'   => 2,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0, 2 => 5.0],
            'binary_enabled'   => 0,
        ]);

        $token     = $pprToken('pprsup');
        $earner    = $pprActive($token, 'earner', $package);
        $a1        = $pprActive($token, 'a1', $package, (int) $earner['id']);
        $a2        = $pprActive($token, 'a2', $package, (int) $earner['id']);
        $inactive1 = $pprActive($token, 'inactive1', $package, (int) $earner['id'], ['is_active' => 0]);
        $g1        = $pprActive($token, 'g1', $package, (int) $a1['id'], ['is_active' => 0]);
        $buyer     = $pprPending($token, 'buyer', (int) $earner['id']);

        $aid = $pprActivate($buyer, $package, ['amount' => 1000.00]);

        /* Add a voided support row at an unused level: excluded from all totals, shown in detail. */
        $directCommissionId = 0;

        foreach (Commission::forActivation($aid) as $commissionRow) {
            if ((string) $commissionRow['type'] === 'direct_referral') {
                $directCommissionId = (int) $commissionRow['id'];
                break;
            }
        }

        assert_true($directCommissionId > 0, 'direct commission exists');
        $voidedSupportId = UplineSupportAward::create([
            'source_commission_id' => $directCommissionId,
            'earner_id'            => (int) $earner['id'],
            'user_id'              => (int) $a1['id'],
            'package_id'           => (int) $package['id'],
            'level'                => 3,
            'base_amount'          => 100.00,
            'rate_pct'             => 1.0,
            'pool_amount'          => 1.00,
            'amount'               => 0.00,
            'status'               => 'voided',
            'reason'               => 'fixture voided support',
        ]);
        assert_true($voidedSupportId > 0);

        $detail = PackagePayoutReport::findActivation($aid);
        assert_not_null($detail);
        $row = $detail['header'];

        assert_same(100.0, $row['direct_credited']);
        assert_same(0.0, $row['direct_skipped']);
        assert_same(0.0, $row['indirect_credited']);
        assert_same(10.0, $row['upline_support_credited']);
        assert_same(2, $row['upline_support_skipped_count']);
        assert_same(5.0, $row['upline_support_unallocated']);
        assert_same(15.0, $row['upline_support_pool_total']);
        assert_same(0.0, $row['skipped_commission_due']);
        assert_same(5.0, $row['skipped_due_total']);
        assert_same(110.0, $row['actual_committed']);
        assert_same(11.0, $row['actual_ratio_pct']);
        assert_same('11.00%', $row['actual_ratio_label']);

        assert_count(1, $detail['lines']['direct']);
        assert_count(0, $detail['lines']['indirect']);
        assert_count(0, $detail['lines']['binary']);
        assert_count(6, $detail['lines']['upline_support']);

        $supportByKey = [];
        foreach ($detail['lines']['upline_support'] as $line) {
            $supportByKey[(int) $line['level'] . ':' . (int) $line['recipient_id']] = $line;
        }

        $lineA1 = $supportByKey['1:' . (int) $a1['id']] ?? null;
        assert_not_null($lineA1);
        assert_same('credited', $lineA1['status']);
        assert_same(3.34, $lineA1['amount']);
        assert_same(10.0, $lineA1['pool_amount']);
        assert_same(10.0, $lineA1['rate_pct']);
        assert_same((int) $earner['id'], $lineA1['earner_id']);
        assert_same(1, $lineA1['level']);
        assert_same('direct_referral', $lineA1['commission_type']);
        assert_same(1, $lineA1['commission_level']);
        assert_same($earner['username'], $lineA1['earner_username']);
        assert_same(ucfirst($earner['username']) . ' Test', $lineA1['earner_name']);
        assert_same($a1['username'], $lineA1['recipient_username']);
        assert_same(100.0, $lineA1['base_amount']);
        assert_null($lineA1['reason']);
        assert_not_null($lineA1['ledger_id']);
        assert_same($directCommissionId, $lineA1['source_commission_id']);

        $lineA2 = $supportByKey['1:' . (int) $a2['id']] ?? null;
        assert_not_null($lineA2);
        assert_same('credited', $lineA2['status']);
        assert_same(3.33, $lineA2['amount']);
        assert_same(10.0, $lineA2['pool_amount']);

        $lineBuyer = $supportByKey['1:' . (int) $buyer['id']] ?? null;
        assert_not_null($lineBuyer);
        assert_same('credited', $lineBuyer['status']);
        assert_same(3.33, $lineBuyer['amount']);
        assert_same(10.0, $lineBuyer['pool_amount']);

        $lineInactive = $supportByKey['1:' . (int) $inactive1['id']] ?? null;
        assert_not_null($lineInactive);
        assert_same('skipped', $lineInactive['status']);
        assert_same(0.0, $lineInactive['amount']);
        assert_same(10.0, $lineInactive['pool_amount']);
        assert_same('inactive', $lineInactive['reason']);
        assert_null($lineInactive['ledger_id']);
        assert_same(1, $lineInactive['level']);

        $lineG1 = $supportByKey['2:' . (int) $g1['id']] ?? null;
        assert_not_null($lineG1);
        assert_same('skipped', $lineG1['status']);
        assert_same(0.0, $lineG1['amount']);
        assert_same(5.0, $lineG1['pool_amount']);
        assert_same(5.0, $lineG1['rate_pct']);
        assert_same('inactive', $lineG1['reason']);
        assert_null($lineG1['ledger_id']);
        assert_same(2, $lineG1['level']);

        $lineVoided = $supportByKey['3:' . (int) $a1['id']] ?? null;
        assert_not_null($lineVoided);
        assert_same('voided', $lineVoided['status']);
        assert_same(0.0, $lineVoided['amount']);
        assert_same(1.0, $lineVoided['pool_amount']);
        assert_same('fixture voided support', $lineVoided['reason']);
        assert_null($lineVoided['ledger_id']);

        /* Pool totals are counted once per distinct (commission, level), never
         * per skipped row. L1 = 10.00 fully allocated; L2 = 5.00 unallocated;
         * voided level-3 fixture pool is ignored. */
        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(1, $summary['activation_count']);
        assert_same(1000.0, $summary['pay_in_total']);
        assert_same(100.0, $summary['direct_credited']);
        assert_same(0.0, $summary['indirect_credited']);
        assert_same(10.0, $summary['upline_support_credited']);
        assert_same(2, $summary['upline_support_skipped_count']);
        assert_same(5.0, $summary['upline_support_unallocated']);
        assert_same(15.0, $summary['upline_support_pool_total']);
        assert_same(110.0, $summary['actual_committed']);
        assert_same(11.0, $summary['actual_ratio_pct']);
        assert_same('11.00%', $summary['actual_ratio_label']);
        assert_same(5.0, $summary['skipped_due_total']);
        assert_same(0.0, $summary['skipped_commission_due']);

        /* Page-row sum equals summary. */
        $page = PackagePayoutReport::perActivation(['q' => $token], 1, 10);
        assert_same(1, $page['total']);
        $pageRow = $page['rows'][0];
        assert_same($summary['actual_committed'], $pageRow['actual_committed']);
        assert_same($summary['upline_support_credited'], $pageRow['upline_support_credited']);
        assert_same($summary['upline_support_unallocated'], $pageRow['upline_support_unallocated']);
        assert_same($summary['skipped_due_total'], $pageRow['skipped_due_total']);

        /* Report parity; the documented pool difference is skipped-only L2. */
        $day = substr((string) $row['commission_processed_at'], 0, 10);
        $supportReport = Report::uplineSupportSummary($day, $day);
        assert_same(10.0, (float) $supportReport['credited']);
        assert_same(3, (int) $supportReport['count']);
        assert_same(2, (int) $supportReport['skipped']);
        assert_same(3, (int) $supportReport['recipients']);
        assert_same(10.0, (float) $supportReport['pool_total']);
        assert_same(5.0, round($summary['upline_support_pool_total'] - (float) $supportReport['pool_total'], 2));
    },

    /* ---------- Package binary: worked example 3a/3b ---------------- */

    'P31B package binary pair award with partial reversal values credited, voided and unrecovered shortfall' => function () use ($pprToken, $pprPackage, $pprSettings, $pprBinaryTree, $pprActivate, $pprRow): void {
        $pprSettings([
            'package_binary_enabled'          => '1',
            'package_binary_requires_package' => '1',
            'binary_hold_days'                => '0',
            'binary_reversal_enabled'         => '1',
        ]);
        $package = $pprPackage([
            'price'            => 4498.0,
            'direct'           => 0.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 1,
            'binary_points'    => 1000,
        ]);

        $token = $pprToken('pprbinp');
        $tree  = $pprBinaryTree($token, $package);

        $aidA = $pprActivate($tree['buyerA'], $package, ['amount' => 4498.00, 'payment_method' => 'ewallet']);
        $aidB = $pprActivate($tree['buyerB'], $package, ['amount' => 4498.00, 'payment_method' => 'ewallet']);

        $before = PackagePayoutReport::perActivation(['q' => $token], 1, 10);
        assert_same(2, $before['total']);
        $rowA = $pprRow($before, $aidA);
        $rowB = $pprRow($before, $aidB);

        /* buyerA places 5 ancestors x 1000 points but completes no pair. */
        assert_same(1000, $rowA['binary_points']);
        assert_same(5000, $rowA['binary_points_placed']);
        assert_same(0.0, $rowA['binary_credited']);
        assert_same(0.0, $rowA['binary_pending']);
        assert_same(0.0, $rowA['binary_voided_total']);
        assert_same(0.0, $rowA['binary_reversed']);
        assert_same(0.0, $rowA['binary_unrecovered']);
        assert_same(0.0, $rowA['binary_net']);
        assert_same(0.0, $rowA['actual_committed']);
        assert_same(0.0, $rowA['actual_ratio_pct']);
        assert_same('0.00%', $rowA['actual_ratio_label']);
        assert_false($rowA['binary_has_reversal']);
        $detailA = PackagePayoutReport::findActivation($aidA);
        assert_not_null($detailA);
        assert_count(0, $detailA['lines']['binary']);

        /* buyerB completes one pair at c: 100.00 credited before reversal. */
        assert_same(1000, $rowB['binary_points']);
        assert_same(5000, $rowB['binary_points_placed']);
        assert_same(100.0, $rowB['binary_credited']);
        assert_same(1, $rowB['binary_credited_count']);
        assert_same(0.0, $rowB['binary_pending']);
        assert_same(0.0, $rowB['binary_voided_total']);
        assert_same(0.0, $rowB['binary_reversed']);
        assert_same(0.0, $rowB['binary_unrecovered']);
        assert_same(100.0, $rowB['binary_net']);
        assert_false($rowB['binary_has_reversal']);
        assert_same(100.0, $rowB['actual_committed']);
        assert_same(2.22, $rowB['actual_ratio_pct']);
        assert_same('2.22%', $rowB['actual_ratio_label']);

        $detailB = PackagePayoutReport::findActivation($aidB);
        assert_not_null($detailB);
        assert_count(1, $detailB['lines']['binary']);
        $line = $detailB['lines']['binary'][0];
        assert_same('pair', $line['kind']);
        assert_same('activation', $line['source']);
        assert_same((int) $tree['c']['id'], $line['recipient_id']);
        assert_same($tree['c']['username'], $line['recipient_username']);
        assert_same((int) $tree['buyerB']['id'], $line['buyer_id']);
        assert_same($tree['buyerB']['username'], $line['buyer_username']);
        assert_same('credited', $line['status']);
        assert_same(100.0, $line['amount']);
        assert_same(0.0, $line['reversed_amount']);
        assert_same(0.0, $line['unrecovered']);
        assert_null($line['reason']);
        assert_same(1, $line['pair_count']);
        assert_same(1000, $line['pair_points']);
        assert_same(2000, $line['points']);
        assert_same(10.0, $line['rate_pct']);
        assert_same(0, $line['hold_days']);
        assert_not_null($line['ledger_id']);
        assert_null($line['reversal_ledger_id']);
        assert_not_null($line['credited_at']);
        assert_null($line['voided_at']);

        $beforeSummary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(2, $beforeSummary['activation_count']);
        assert_same(8996.0, $beforeSummary['pay_in_total']);
        assert_same(2000, $beforeSummary['binary_points']);
        assert_same(10000, $beforeSummary['binary_points_placed']);
        assert_same(100.0, $beforeSummary['binary_credited']);
        assert_same(1, $beforeSummary['binary_credited_count']);
        assert_same(100.0, $beforeSummary['binary_net']);
        assert_same(100.0, $beforeSummary['actual_committed']);
        assert_same(1.11, $beforeSummary['actual_ratio_pct']);
        assert_same('1.11%', $beforeSummary['actual_ratio_label']);

        /* Spend 30.00 from c's withdrawable wallet: only 70.00 is recoverable. */
        (new WalletService())->debit(
            (int) $tree['c']['id'],
            '30.00',
            'adjustment',
            null,
            'fixture spend before partial reversal',
            true
        );
        $reversal = (new PackageBinaryService())->reverseActivation($aidB, [
            'apply'  => true,
            'reason' => 'fixture partial reversal',
        ]);
        assert_same(1, $reversal['voided']);
        assert_same(70.0, $reversal['recovered']);
        assert_same(30.0, $reversal['shortfall']);

        $after = PackagePayoutReport::perActivation(['q' => $token], 1, 10);
        $afterA = $pprRow($after, $aidA);
        $afterB = $pprRow($after, $aidB);

        assert_same(0.0, $afterA['binary_net']);
        assert_same(0.0, $afterA['actual_committed']);

        assert_same(1000, $afterB['binary_points']);
        assert_same(5000, $afterB['binary_points_placed']);
        assert_same(0.0, $afterB['binary_credited']);
        assert_same(0, $afterB['binary_credited_count']);
        assert_same(0.0, $afterB['binary_pending']);
        assert_same(100.0, $afterB['binary_voided_total']);
        assert_same(70.0, $afterB['binary_reversed']);
        assert_same(30.0, $afterB['binary_unrecovered']);
        assert_same(1, $afterB['binary_voided_count']);
        assert_same(30.0, $afterB['binary_net']);
        assert_true($afterB['binary_has_reversal']);
        assert_same(30.0, $afterB['actual_committed']);
        assert_same(0.67, $afterB['actual_ratio_pct']);
        assert_same('0.67%', $afterB['actual_ratio_label']);

        $detailBAfter = PackagePayoutReport::findActivation($aidB);
        assert_not_null($detailBAfter);
        assert_count(1, $detailBAfter['lines']['binary']);
        $voidLine = $detailBAfter['lines']['binary'][0];
        assert_same('voided', $voidLine['status']);
        assert_same(100.0, $voidLine['amount']);
        assert_same(70.0, $voidLine['reversed_amount']);
        assert_same(30.0, $voidLine['unrecovered']);
        assert_same('fixture partial reversal', $voidLine['reason']);
        assert_not_null($voidLine['ledger_id']);
        assert_not_null($voidLine['reversal_ledger_id']);
        assert_not_null($voidLine['voided_at']);

        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(2, $summary['activation_count']);
        assert_same(8996.0, $summary['pay_in_total']);
        assert_same(0.0, $summary['binary_credited']);
        assert_same(0, $summary['binary_credited_count']);
        assert_same(100.0, $summary['binary_voided_total']);
        assert_same(70.0, $summary['binary_reversed']);
        assert_same(30.0, $summary['binary_unrecovered']);
        assert_same(1, $summary['binary_voided_count']);
        assert_same(30.0, $summary['binary_net']);
        assert_same(30.0, $summary['actual_committed']);
        assert_same(0.33, $summary['actual_ratio_pct']);
        assert_same('0.33%', $summary['actual_ratio_label']);

        /* Page-row sum equals summary, and skipped/due never enters actual. */
        $pageSum = 0.0;
        $pagePayIn = 0.0;
        foreach ($after['rows'] as $pageRow) {
            $pageSum += $pageRow['actual_committed'];
            $pagePayIn += $pageRow['pay_in'];
            assert_same(0.0, $pageRow['skipped_due_total']);
        }
        assert_same($summary['actual_committed'], round($pageSum, 2));
        assert_same($summary['pay_in_total'], round($pagePayIn, 2));

        /* Parity with Report::packageBinarySummary on the same day window. */
        $day = substr((string) $afterB['commission_processed_at'], 0, 10);
        $binaryReport = Report::packageBinarySummary($day, $day);
        assert_same(0.0, (float) $binaryReport['amount']);
        assert_same(0.0, (float) $binaryReport['pending_amount']);
        assert_same(0, (int) $binaryReport['pending_count']);
        assert_same(30.0, (float) $binaryReport['unrecovered']);
        assert_same(1, (int) $binaryReport['voided']);
        assert_same(100.0, (float) $binaryReport['voided_total']);
        assert_same(1, (int) $binaryReport['count']);
        assert_same(10000, (int) $binaryReport['points_placed']);
        $reportNet = round(
            (float) $binaryReport['amount']
            + (float) $binaryReport['pending_amount']
            + (float) $binaryReport['unrecovered'],
            2
        );
        assert_same($summary['binary_net'], $reportNet);

        /* Binary ledger: 100.00 credited, 70.00 recovered by reversal, 30.00 net. */
        $ledgerStmt = db()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN ref_type = 'binary' AND type = 'credit' THEN amount ELSE 0 END), 0) AS credits,
                    COALESCE(SUM(CASE WHEN ref_type = 'binary_reversal' AND type = 'debit' THEN amount ELSE 0 END), 0) AS reversals
               FROM ewallet_ledger
              WHERE created_at >= ? AND created_at < ?"
        );
        $ledgerStmt->execute([
            $day . ' 00:00:00',
            date('Y-m-d', (int) strtotime($day . ' +1 day')) . ' 00:00:00',
        ]);
        $ledger = $ledgerStmt->fetch();
        assert_true(is_array($ledger));
        assert_same(100.0, round((float) $ledger['credits'], 2));
        assert_same(70.0, round((float) $ledger['reversals'], 2));
        assert_same(30.0, round((float) $ledger['credits'] - (float) $ledger['reversals'], 2));
    },

    'P31B package binary full reversal nets to zero actual and keeps placed points on the activation' => function () use ($pprToken, $pprPackage, $pprSettings, $pprBinaryTree, $pprActivate, $pprRow): void {
        $pprSettings([
            'package_binary_enabled'          => '1',
            'package_binary_requires_package' => '1',
            'binary_hold_days'                => '0',
            'binary_reversal_enabled'         => '1',
        ]);
        $package = $pprPackage([
            'price'            => 4498.0,
            'direct'           => 0.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 1,
            'binary_points'    => 1000,
        ]);

        $token = $pprToken('pprbinf');
        $tree  = $pprBinaryTree($token, $package);

        $aidA = $pprActivate($tree['buyerA'], $package, ['amount' => 4498.00, 'payment_method' => 'ewallet']);
        $aidB = $pprActivate($tree['buyerB'], $package, ['amount' => 4498.00, 'payment_method' => 'ewallet']);

        /* No spend: the full 100.00 pair is recoverable. */
        $reversal = (new PackageBinaryService())->reverseActivation($aidB, [
            'apply'  => true,
            'reason' => 'fixture full reversal',
        ]);
        assert_same(1, $reversal['voided']);
        assert_same(100.0, $reversal['recovered']);
        assert_same(0.0, $reversal['shortfall']);

        $result = PackagePayoutReport::perActivation(['q' => $token], 1, 10);
        assert_same(2, $result['total']);
        $rowA = $pprRow($result, $aidA);
        $rowB = $pprRow($result, $aidB);

        assert_same(0.0, $rowA['binary_net']);
        assert_same(0.0, $rowA['actual_committed']);

        assert_same(1000, $rowB['binary_points']);
        assert_same(5000, $rowB['binary_points_placed']);
        assert_same(0.0, $rowB['binary_credited']);
        assert_same(0, $rowB['binary_credited_count']);
        assert_same(0.0, $rowB['binary_pending']);
        assert_same(100.0, $rowB['binary_voided_total']);
        assert_same(100.0, $rowB['binary_reversed']);
        assert_same(0.0, $rowB['binary_unrecovered']);
        assert_same(1, $rowB['binary_voided_count']);
        assert_same(0.0, $rowB['binary_net']);
        assert_true($rowB['binary_has_reversal']);
        assert_same(0.0, $rowB['actual_committed']);
        assert_same(0.0, $rowB['actual_ratio_pct']);
        assert_same('0.00%', $rowB['actual_ratio_label']);

        $detailB = PackagePayoutReport::findActivation($aidB);
        assert_not_null($detailB);
        assert_count(1, $detailB['lines']['binary']);
        $line = $detailB['lines']['binary'][0];
        assert_same('voided', $line['status']);
        assert_same(100.0, $line['amount']);
        assert_same(100.0, $line['reversed_amount']);
        assert_same(0.0, $line['unrecovered']);
        assert_same('fixture full reversal', $line['reason']);
        assert_not_null($line['ledger_id']);
        assert_not_null($line['reversal_ledger_id']);

        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(2, $summary['activation_count']);
        assert_same(8996.0, $summary['pay_in_total']);
        assert_same(0.0, $summary['binary_credited']);
        assert_same(0.0, $summary['binary_pending']);
        assert_same(100.0, $summary['binary_voided_total']);
        assert_same(100.0, $summary['binary_reversed']);
        assert_same(0.0, $summary['binary_unrecovered']);
        assert_same(1, $summary['binary_voided_count']);
        assert_same(0.0, $summary['binary_net']);
        assert_same(0.0, $summary['actual_committed']);
        assert_same(0.0, $summary['actual_ratio_pct']);
        assert_same('0.00%', $summary['actual_ratio_label']);
        assert_same(10000, $summary['binary_points_placed']);

        $day = substr((string) $rowB['commission_processed_at'], 0, 10);
        $binaryReport = Report::packageBinarySummary($day, $day);
        assert_same(0.0, (float) $binaryReport['amount']);
        assert_same(0.0, (float) $binaryReport['pending_amount']);
        assert_same(0.0, (float) $binaryReport['unrecovered']);
        assert_same(1, (int) $binaryReport['voided']);
        assert_same(100.0, (float) $binaryReport['voided_total']);
        assert_same(10000, (int) $binaryReport['points_placed']);
        $reportNet = round(
            (float) $binaryReport['amount']
            + (float) $binaryReport['pending_amount']
            + (float) $binaryReport['unrecovered'],
            2
        );
        assert_same($summary['binary_net'], $reportNet);

        $ledgerStmt = db()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN ref_type = 'binary' AND type = 'credit' THEN amount ELSE 0 END), 0) AS credits,
                    COALESCE(SUM(CASE WHEN ref_type = 'binary_reversal' AND type = 'debit' THEN amount ELSE 0 END), 0) AS reversals
               FROM ewallet_ledger
              WHERE created_at >= ? AND created_at < ?"
        );
        $ledgerStmt->execute([
            $day . ' 00:00:00',
            date('Y-m-d', (int) strtotime($day . ' +1 day')) . ' 00:00:00',
        ]);
        $ledger = $ledgerStmt->fetch();
        assert_true(is_array($ledger));
        assert_same(100.0, round((float) $ledger['credits'], 2));
        assert_same(100.0, round((float) $ledger['reversals'], 2));
        assert_same(0.0, round((float) $ledger['credits'] - (float) $ledger['reversals'], 2));
    },

    /* ---------- Package binary toggles and states ------------------- */

    'P31B global and package binary switches off stamp zero and write no binary stream rows' => function () use ($pprToken, $pprPackage, $pprSettings, $pprPending, $pprActivate, $pprRow): void {
        $pprSettings(['package_binary_enabled' => '0', 'binary_hold_days' => '0']);
        $package = $pprPackage([
            'price'            => 1000.0,
            'direct'           => 0.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 1,
            'binary_points'    => 1000,
        ]);

        $token = $pprToken('pprbinz');

        /* Global switch off: Package binary enabled on the package but not globally. */
        $globalOff = $pprPending($token, 'goff');
        $aidGlobal = $pprActivate($globalOff, $package, ['amount' => 1000.00]);

        /* Global on, package switch off. */
        $pprSettings(['package_binary_enabled' => '1', 'binary_hold_days' => '0']);
        $packageOff = $pprPackage([
            'price'            => 1000.0,
            'direct'           => 0.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
            'binary_points'    => 1000,
        ]);
        $packageDisabled = $pprPending($token, 'poff');
        $aidPackage = $pprActivate($packageDisabled, $packageOff, ['amount' => 1000.00]);

        /* Both switches on, but the member has no binary_nodes placement. */
        $packageOn = $pprPackage([
            'price'            => 1000.0,
            'direct'           => 0.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 1,
            'binary_points'    => 1000,
        ]);
        $unplaced = $pprPending($token, 'unplaced');
        $aidUnplaced = $pprActivate($unplaced, $packageOn, ['amount' => 1000.00]);

        $result = PackagePayoutReport::perActivation(['q' => $token], 1, 10);
        assert_same(3, $result['total']);

        $ids = [$aidGlobal, $aidPackage, $aidUnplaced];
        $amountStmt = db()->prepare('SELECT COUNT(*) FROM binary_awards WHERE activation_id = ?');
        $volumeStmt = db()->prepare('SELECT COUNT(*) FROM binary_volume WHERE activation_id = ?');

        foreach ($ids as $aid) {
            $row = $pprRow($result, $aid);
            assert_same(0, $row['binary_points']);
            assert_same(0, $row['binary_points_placed']);
            assert_same(0.0, $row['binary_credited']);
            assert_same(0.0, $row['binary_pending']);
            assert_same(0.0, $row['binary_voided_total']);
            assert_same(0.0, $row['binary_reversed']);
            assert_same(0.0, $row['binary_unrecovered']);
            assert_same(0.0, $row['binary_net']);
            assert_same(0.0, $row['actual_committed']);
            assert_same(0.0, $row['actual_ratio_pct']);
            assert_same('0.00%', $row['actual_ratio_label']);
            assert_not_null($row['binary_processed_at']);

            $detail = PackagePayoutReport::findActivation($aid);
            assert_not_null($detail);
            assert_count(0, $detail['lines']['binary']);

            $amountStmt->execute([$aid]);
            $volumeStmt->execute([$aid]);
            assert_same(0, (int) $amountStmt->fetchColumn(), 'no binary award rows for switched-off/unplaced activation');
            assert_same(0, (int) $volumeStmt->fetchColumn(), 'no binary volume rows for switched-off/unplaced activation');
        }

        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(3, $summary['activation_count']);
        assert_same(3000.0, $summary['pay_in_total']);
        assert_same(0, $summary['binary_points']);
        assert_same(0, $summary['binary_points_placed']);
        assert_same(0.0, $summary['binary_credited']);
        assert_same(0.0, $summary['binary_pending']);
        assert_same(0.0, $summary['binary_voided_total']);
        assert_same(0.0, $summary['binary_reversed']);
        assert_same(0.0, $summary['binary_unrecovered']);
        assert_same(0.0, $summary['binary_net']);
        assert_same(0.0, $summary['actual_committed']);
        assert_same(0.0, $summary['actual_ratio_pct']);
    },

    'P31B binary credited, pending, cancelled and voided awards classify correctly and reconcile with Report' => function () use ($pprToken, $pprPackage, $pprSettings, $pprActive, $pprPending, $pprActivate, $pprRow): void {
        $pprSettings([
            'package_binary_enabled'          => '0',
            'package_binary_requires_package' => '0',
            'binary_hold_days'                => '0',
        ]);
        $package = $pprPackage([
            'price'            => 1000.0,
            'direct'           => 0.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
            'binary_points'    => 0,
        ]);

        $token     = $pprToken('pprbinstate');
        $recipient = $pprActive($token, 'recipient', $package);

        $make = static function (string $label) use ($token, $package, $pprPending, $pprActivate): array {
            $member = $pprPending($token, $label);
            $aid    = $pprActivate($member, $package, ['amount' => 1000.00, 'payment_method' => 'code']);

            return [$member, $aid];
        };

        [$m1, $aid1] = $make('b1');
        [$m2, $aid2] = $make('b2');
        [$m3, $aid3] = $make('b3');
        [$m4, $aid4] = $make('b4');
        [$m5, $aid5] = $make('b5');

        $award = static function (array $member, int $aid, float $amount, string $status) use ($recipient): int {
            return BinaryAward::create([
                'kind'          => 'pair',
                'source'        => 'activation',
                'activation_id' => $aid,
                'buyer_id'      => (int) $member['id'],
                'user_id'       => (int) $recipient['id'],
                'side'          => 'left',
                'points'        => 2000,
                'pair_count'    => 1,
                'pair_points'   => 1000,
                'rate_pct'      => 10.0,
                'amount'        => $amount,
                'status'        => $status,
                'hold_days'     => 0,
                'paid_at'       => date('Y-m-d H:i:s'),
            ]);
        };

        /* 1: credited 100.00. */
        $award1 = $award($m1, $aid1, 100.00, 'credited');
        assert_true($award1 > 0);

        /* 2: pending 80.00. */
        $award2 = $award($m2, $aid2, 80.00, 'pending');
        assert_true($award2 > 0);

        /* 3: pending 60.00, then cancelled before any money moves. */
        $award3 = $award($m3, $aid3, 60.00, 'pending');
        assert_true(BinaryAward::cancel($award3, 'fixture cancelled'));

        /* 4: credited 100.00, then voided with full 100.00 recovery. */
        $award4 = $award($m4, $aid4, 100.00, 'credited');
        assert_true(BinaryAward::void($award4, [
            'reversed_amount' => 100.00,
            'void_reason'     => 'fixture full void',
        ]));

        /* 5: credited 100.00, then voided with only 40.00 recovered (60.00 shortfall). */
        $award5 = $award($m5, $aid5, 100.00, 'credited');
        assert_true(BinaryAward::void($award5, [
            'reversed_amount' => 40.00,
            'void_reason'     => 'fixture partial void',
        ]));

        $result = PackagePayoutReport::perActivation(['q' => $token], 1, 10);
        assert_same(5, $result['total']);

        /* 1: credited counts as actual. */
        $row1 = $pprRow($result, $aid1);
        assert_same(100.0, $row1['binary_credited']);
        assert_same(1, $row1['binary_credited_count']);
        assert_same(0.0, $row1['binary_pending']);
        assert_same(0.0, $row1['binary_voided_total']);
        assert_same(0.0, $row1['binary_reversed']);
        assert_same(0.0, $row1['binary_unrecovered']);
        assert_same(0, $row1['binary_cancelled_count']);
        assert_same(100.0, $row1['binary_net']);
        assert_false($row1['binary_has_reversal']);
        assert_same(100.0, $row1['actual_committed']);
        assert_same(10.0, $row1['actual_ratio_pct']);
        assert_same('10.00%', $row1['actual_ratio_label']);

        /* 2: pending counts as actual. */
        $row2 = $pprRow($result, $aid2);
        assert_same(0.0, $row2['binary_credited']);
        assert_same(80.0, $row2['binary_pending']);
        assert_same(1, $row2['binary_pending_count']);
        assert_same(80.0, $row2['binary_net']);
        assert_false($row2['binary_has_reversal']);
        assert_same(80.0, $row2['actual_committed']);
        assert_same(8.0, $row2['actual_ratio_pct']);
        assert_same('8.00%', $row2['actual_ratio_label']);

        /* 3: cancelled is excluded from actual and flagged. */
        $row3 = $pprRow($result, $aid3);
        assert_same(0.0, $row3['binary_credited']);
        assert_same(0.0, $row3['binary_pending']);
        assert_same(0.0, $row3['binary_voided_total']);
        assert_same(0.0, $row3['binary_reversed']);
        assert_same(0.0, $row3['binary_unrecovered']);
        assert_same(0, $row3['binary_voided_count']);
        assert_same(1, $row3['binary_cancelled_count']);
        assert_same(0.0, $row3['binary_net']);
        assert_false($row3['binary_has_reversal']);
        assert_same(0.0, $row3['actual_committed']);
        assert_same(0.0, $row3['actual_ratio_pct']);

        /* 4: fully recovered void nets zero, still carries reversal figures. */
        $row4 = $pprRow($result, $aid4);
        assert_same(0.0, $row4['binary_credited']);
        assert_same(100.0, $row4['binary_voided_total']);
        assert_same(100.0, $row4['binary_reversed']);
        assert_same(0.0, $row4['binary_unrecovered']);
        assert_same(1, $row4['binary_voided_count']);
        assert_same(0.0, $row4['binary_net']);
        assert_true($row4['binary_has_reversal']);
        assert_same(0.0, $row4['actual_committed']);

        /* 5: partial recovery leaves the 60.00 shortfall as actual. */
        $row5 = $pprRow($result, $aid5);
        assert_same(0.0, $row5['binary_credited']);
        assert_same(100.0, $row5['binary_voided_total']);
        assert_same(40.0, $row5['binary_reversed']);
        assert_same(60.0, $row5['binary_unrecovered']);
        assert_same(1, $row5['binary_voided_count']);
        assert_same(60.0, $row5['binary_net']);
        assert_true($row5['binary_has_reversal']);
        assert_same(60.0, $row5['actual_committed']);
        assert_same(6.0, $row5['actual_ratio_pct']);
        assert_same('6.00%', $row5['actual_ratio_label']);

        /* Detail lines carry status, reason and unrecovered values. */
        $detail1 = PackagePayoutReport::findActivation($aid1);
        assert_not_null($detail1);
        assert_count(1, $detail1['lines']['binary']);
        assert_same('credited', $detail1['lines']['binary'][0]['status']);
        assert_same(100.0, $detail1['lines']['binary'][0]['amount']);
        assert_same(0.0, $detail1['lines']['binary'][0]['unrecovered']);
        assert_null($detail1['lines']['binary'][0]['reason']);

        $detail2 = PackagePayoutReport::findActivation($aid2);
        assert_not_null($detail2);
        assert_same('pending', $detail2['lines']['binary'][0]['status']);
        assert_same(80.0, $detail2['lines']['binary'][0]['amount']);
        assert_same(0.0, $detail2['lines']['binary'][0]['unrecovered']);

        $detail3 = PackagePayoutReport::findActivation($aid3);
        assert_not_null($detail3);
        assert_same('cancelled', $detail3['lines']['binary'][0]['status']);
        assert_same(60.0, $detail3['lines']['binary'][0]['amount']);
        assert_same(0.0, $detail3['lines']['binary'][0]['reversed_amount']);
        assert_same(0.0, $detail3['lines']['binary'][0]['unrecovered']);
        assert_same('fixture cancelled', $detail3['lines']['binary'][0]['reason']);

        $detail4 = PackagePayoutReport::findActivation($aid4);
        assert_not_null($detail4);
        assert_same('voided', $detail4['lines']['binary'][0]['status']);
        assert_same(100.0, $detail4['lines']['binary'][0]['reversed_amount']);
        assert_same(0.0, $detail4['lines']['binary'][0]['unrecovered']);
        assert_same('fixture full void', $detail4['lines']['binary'][0]['reason']);

        $detail5 = PackagePayoutReport::findActivation($aid5);
        assert_not_null($detail5);
        assert_same('voided', $detail5['lines']['binary'][0]['status']);
        assert_same(40.0, $detail5['lines']['binary'][0]['reversed_amount']);
        assert_same(60.0, $detail5['lines']['binary'][0]['unrecovered']);
        assert_same('fixture partial void', $detail5['lines']['binary'][0]['reason']);

        $summary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(5, $summary['activation_count']);
        assert_same(5000.0, $summary['pay_in_total']);
        assert_same(0, $summary['binary_points']);
        assert_same(0, $summary['binary_points_placed']);
        assert_same(100.0, $summary['binary_credited']);
        assert_same(1, $summary['binary_credited_count']);
        assert_same(80.0, $summary['binary_pending']);
        assert_same(1, $summary['binary_pending_count']);
        assert_same(200.0, $summary['binary_voided_total']);
        assert_same(140.0, $summary['binary_reversed']);
        assert_same(60.0, $summary['binary_unrecovered']);
        assert_same(2, $summary['binary_voided_count']);
        assert_same(1, $summary['binary_cancelled_count']);
        assert_same(240.0, $summary['binary_net']);
        assert_same(240.0, $summary['actual_committed']);
        assert_same(4.8, $summary['actual_ratio_pct']);
        assert_same('4.80%', $summary['actual_ratio_label']);

        /* Sum of rows across pages equals summary. */
        $rowCount = 0;
        $rowActual = 0.0;
        $rowNet = 0.0;

        for ($page = 1; $page <= 3; $page++) {
            $pageResult = PackagePayoutReport::perActivation(['q' => $token], $page, 2);
            assert_same(3, $pageResult['pages']);
            assert_same($page, $pageResult['page']);
            foreach ($pageResult['rows'] as $row) {
                $rowCount++;
                $rowActual += $row['actual_committed'];
                $rowNet += $row['binary_net'];
            }
        }

        assert_same(5, $rowCount);
        assert_same($summary['actual_committed'], round($rowActual, 2));
        assert_same($summary['binary_net'], round($rowNet, 2));

        /* Parity with Report::packageBinarySummary on the same day window. */
        $day = substr((string) $row1['commission_processed_at'], 0, 10);
        $binaryReport = Report::packageBinarySummary($day, $day);
        assert_same(5, (int) $binaryReport['count']);
        assert_same(1, (int) $binaryReport['recipients']);
        assert_same(5, (int) $binaryReport['activations']);
        assert_same($summary['binary_credited'], (float) $binaryReport['amount']);
        assert_same($summary['binary_pending'], (float) $binaryReport['pending_amount']);
        assert_same($summary['binary_pending_count'], (int) $binaryReport['pending_count']);
        assert_same($summary['binary_cancelled_count'], (int) $binaryReport['cancelled']);
        assert_same(60.0, (float) $binaryReport['cancelled_total']);
        assert_same($summary['binary_voided_count'], (int) $binaryReport['voided']);
        assert_same($summary['binary_voided_total'], (float) $binaryReport['voided_total']);
        assert_same($summary['binary_unrecovered'], (float) $binaryReport['unrecovered']);
        assert_same(0, (int) $binaryReport['points_placed']);
        $reportNet = round(
            (float) $binaryReport['amount']
            + (float) $binaryReport['pending_amount']
            + (float) $binaryReport['unrecovered'],
            2
        );
        assert_same($summary['binary_net'], $reportNet);
        assert_same(240.0, $reportNet);
        /* Cancelled and fully voided money never leaks into actual. */
        assert_same($summary['actual_committed'], $reportNet);

        /* The read model must not write any table. */
        $tables = ['activations', 'commissions', 'upline_support_awards', 'binary_awards', 'binary_volume', 'ewallet_ledger'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = (int) db()->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        }

        PackagePayoutReport::perActivation(['q' => $token], 2, 2);
        PackagePayoutReport::summary(['q' => $token]);
        PackagePayoutReport::findActivation($aid1);
        PackagePayoutReport::findActivation($aid5);

        $after = [];
        foreach ($tables as $table) {
            $after[$table] = (int) db()->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        }

        assert_same($before, $after, 'read model calls must not change table row counts');
    },

    /* ---------- Date boundaries and attribution --------------------- */

    'P31B date range is inclusive on commission_processed_at with half-open day end, stable ordering and activation-date attribution' => function () use ($pprToken, $pprPackage, $pprSettings, $pprActive, $pprPending, $pprActivate, $pprStamp, $pprRow): void {
        $pprSettings([
            'commission_direct_enabled'          => '1',
            'commission_indirect_enabled'        => '0',
            'commission_requires_active_sponsor' => '1',
            'upline_support_enabled'             => '0',
            'package_binary_enabled'             => '0',
        ]);
        $package = $pprPackage([
            'price'            => 1000.0,
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);

        $token = $pprToken('pprdate');
        $make  = static function (string $label, string $stamp) use ($token, $package, $pprActive, $pprPending, $pprActivate, $pprStamp): array {
            $sponsor = $pprActive($token, 'sp_' . $label, $package);
            $buyer   = $pprPending($token, 'b_' . $label, (int) $sponsor['id']);
            $aid     = $pprActivate($buyer, $package, ['amount' => 1000.00, 'payment_method' => 'code']);
            $pprStamp($aid, $stamp);

            return ['aid' => $aid, 'buyer' => $buyer, 'sponsor' => $sponsor];
        };

        $a1 = $make('a1', '2025-01-10 00:00:00'); /* inclusive start, earliest */
        $a2 = $make('a2', '2025-01-10 23:59:59'); /* last second included */
        $a3 = $make('a3', '2025-01-11 00:00:00'); /* next day excluded from Jan 10 */
        $a4 = $make('a4', '2025-01-10 23:59:59'); /* same instant as a2, higher id first */

        /* a1's streams are awarded later (March) but must stay on its Jan 10 activation. */
        $aid1 = $a1['aid'];

        $commissionStmt = db()->prepare(
            "SELECT id FROM commissions WHERE activation_id = ? AND type = 'direct_referral' LIMIT 1"
        );
        $commissionStmt->execute([$aid1]);
        $commissionId = (int) $commissionStmt->fetchColumn();
        assert_true($commissionId > 0, 'a1 direct commission exists');
        db()->prepare("UPDATE commissions SET created_at = '2025-03-01 10:00:00' WHERE id = ?")
            ->execute([$commissionId]);

        $binaryAwardId = BinaryAward::create([
            'kind'          => 'pair',
            'source'        => 'activation',
            'activation_id' => $aid1,
            'buyer_id'      => (int) $a1['buyer']['id'],
            'user_id'       => (int) $a1['sponsor']['id'],
            'side'          => 'left',
            'points'        => 2000,
            'pair_count'    => 1,
            'pair_points'   => 1000,
            'rate_pct'      => 10.0,
            'amount'        => 40.00,
            'status'        => 'credited',
            'hold_days'     => 0,
            'paid_at'       => '2025-03-01 11:00:00',
        ]);
        db()->prepare("UPDATE binary_awards SET created_at = '2025-03-01 11:00:00' WHERE id = ?")
            ->execute([$binaryAwardId]);

        db()->prepare(
            'INSERT INTO binary_volume
               (node_user_id, side, kind, source, points, activation_id, buyer_id, note, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $a1['sponsor']['id'],
            'left',
            'team',
            'activation',
            250,
            $aid1,
            (int) $a1['buyer']['id'],
            'fixture late-attributed binary volume',
            (int) $a1['sponsor']['id'],
            '2025-03-01 12:00:00',
        ]);

        /* Inclusive Jan 10 window: a4 and a2 tie on time, higher id first; a3 excluded. */
        $jan10 = PackagePayoutReport::perActivation([
            'q'    => $token,
            'from' => '2025-01-10',
            'to'   => '2025-01-10',
        ], 1, 10);
        assert_same(3, $jan10['total']);
        assert_same([$a4['aid'], $a2['aid'], $a1['aid']], array_column($jan10['rows'], 'activation_id'));

        $row1 = $pprRow($jan10, $aid1);
        assert_same('2025-01-10 00:00:00', $row1['commission_processed_at']);
        assert_same('2025-01-10', $row1['completion_date']);
        assert_same(1000.0, $row1['pay_in']);
        assert_same(100.0, $row1['direct_credited']);
        assert_same(40.0, $row1['binary_credited']);
        assert_same(1, $row1['binary_credited_count']);
        assert_same(0.0, $row1['binary_pending']);
        assert_same(0.0, $row1['binary_reversed']);
        assert_same(40.0, $row1['binary_net']);
        assert_same(250, $row1['binary_points_placed']);
        assert_same(140.0, $row1['actual_committed']);
        assert_same(14.0, $row1['actual_ratio_pct']);
        assert_same('14.00%', $row1['actual_ratio_label']);
        assert_same(0.0, $row1['skipped_due_total']);

        $row2 = $pprRow($jan10, $a2['aid']);
        assert_same('2025-01-10 23:59:59', $row2['commission_processed_at']);
        assert_same(100.0, $row2['actual_committed']);
        assert_same(10.0, $row2['actual_ratio_pct']);

        $row4 = $pprRow($jan10, $a4['aid']);
        assert_same('2025-01-10 23:59:59', $row4['commission_processed_at']);
        assert_same(100.0, $row4['actual_committed']);

        $detail1 = PackagePayoutReport::findActivation($aid1);
        assert_not_null($detail1);
        assert_same('2025-01-10', $detail1['header']['completion_date']);
        assert_count(1, $detail1['lines']['direct']);
        assert_same('2025-03-01 10:00:00', $detail1['lines']['direct'][0]['created_at']);
        assert_count(1, $detail1['lines']['binary']);
        assert_same('2025-03-01 11:00:00', $detail1['lines']['binary'][0]['created_at']);
        assert_same(40.0, $detail1['lines']['binary'][0]['amount']);
        assert_same('credited', $detail1['lines']['binary'][0]['status']);

        $jan10Summary = PackagePayoutReport::summary([
            'q'    => $token,
            'from' => '2025-01-10',
            'to'   => '2025-01-10',
        ]);
        assert_same(3, $jan10Summary['activation_count']);
        assert_same(3000.0, $jan10Summary['pay_in_total']);
        assert_same(300.0, $jan10Summary['direct_credited']);
        assert_same(40.0, $jan10Summary['binary_credited']);
        assert_same(40.0, $jan10Summary['binary_net']);
        assert_same(250, $jan10Summary['binary_points_placed']);
        assert_same(340.0, $jan10Summary['actual_committed']);
        assert_same(11.33, $jan10Summary['actual_ratio_pct']);
        assert_same('11.33%', $jan10Summary['actual_ratio_label']);

        /* Sum of the page rows equals the summary. */
        $pageActual = 0.0;
        foreach ($jan10['rows'] as $pageRow) {
            $pageActual += $pageRow['actual_committed'];
        }
        assert_same($jan10Summary['actual_committed'], round($pageActual, 2));

        /* to-only bound includes 23:59:59 and excludes the next day at 00:00:00. */
        $toOnly = PackagePayoutReport::perActivation(['q' => $token, 'to' => '2025-01-10'], 1, 10);
        assert_same(3, $toOnly['total']);
        assert_same([$a4['aid'], $a2['aid'], $a1['aid']], array_column($toOnly['rows'], 'activation_id'));

        /* from-only bound starts at 2025-01-11 00:00:00: only a3. */
        $fromOnly = PackagePayoutReport::perActivation(['q' => $token, 'from' => '2025-01-11'], 1, 10);
        assert_same(1, $fromOnly['total']);
        assert_same([$a3['aid']], array_column($fromOnly['rows'], 'activation_id'));
        $fromSummary = PackagePayoutReport::summary(['q' => $token, 'from' => '2025-01-11']);
        assert_same(1, $fromSummary['activation_count']);
        assert_same(1000.0, $fromSummary['pay_in_total']);
        assert_same(100.0, $fromSummary['actual_committed']);
        assert_same(10.0, $fromSummary['actual_ratio_pct']);
        assert_same('10.00%', $fromSummary['actual_ratio_label']);

        /* Reversed dates are swapped by normaliseFilters and include all four. */
        $swapped = PackagePayoutReport::perActivation([
            'q'    => $token,
            'from' => '2025-01-11',
            'to'   => '2025-01-10',
        ], 1, 10);
        assert_same(4, $swapped['total']);
        assert_same(
            [$a3['aid'], $a4['aid'], $a2['aid'], $a1['aid']],
            array_column($swapped['rows'], 'activation_id')
        );

        /* All four rows together. */
        $allSummary = PackagePayoutReport::summary(['q' => $token]);
        assert_same(4, $allSummary['activation_count']);
        assert_same(4000.0, $allSummary['pay_in_total']);
        assert_same(440.0, $allSummary['actual_committed']);
        assert_same(11.0, $allSummary['actual_ratio_pct']);
        assert_same('11.00%', $allSummary['actual_ratio_label']);

        /* Existing Reports bucket by award timestamp; the read model attributes
         * to the activation's completion date (documented definitional difference). */
        $reportJanComm = Report::commissionSummary('2025-01-10', '2025-01-10');
        assert_same(0.0, (float) $reportJanComm['amount']);
        $reportMarComm = Report::commissionSummary('2025-03-01', '2025-03-01');
        assert_same(100.0, (float) $reportMarComm['amount']);
        $reportJanBinary = Report::packageBinarySummary('2025-01-10', '2025-01-10');
        assert_same(0.0, (float) $reportJanBinary['amount']);
        assert_same(0, (int) $reportJanBinary['points_placed']);
        $reportMarBinary = Report::packageBinarySummary('2025-03-01', '2025-03-01');
        assert_same(40.0, (float) $reportMarBinary['amount']);
        assert_same(250, (int) $reportMarBinary['points_placed']);

        /* Querying March by completion date returns nothing for these activations. */
        $marchPage = PackagePayoutReport::perActivation([
            'q'    => $token,
            'from' => '2025-03-01',
            'to'   => '2025-03-01',
        ], 1, 10);
        assert_same(0, $marchPage['total']);
        $marchSummary = PackagePayoutReport::summary([
            'q'    => $token,
            'from' => '2025-03-01',
            'to'   => '2025-03-01',
        ]);
        assert_same(0, $marchSummary['activation_count']);
        assert_same(0.0, $marchSummary['actual_committed']);
        assert_null($marchSummary['actual_ratio_pct']);
        assert_same('n/a', $marchSummary['actual_ratio_label']);
    },

    /* ---------- Filters, search and pagination ---------------------- */

    'P31B filter normalisation, package/method/date filters, member search, pagination and zero-match summary' => function () use ($pprToken, $pprPackage, $pprSettings, $pprActive, $pprPending, $pprActivate, $pprStamp): void {
        $pprSettings([
            'commission_direct_enabled'          => '1',
            'commission_indirect_enabled'        => '1',
            'commission_requires_active_sponsor' => '1',
            'upline_support_enabled'             => '0',
            'package_binary_enabled'             => '0',
        ]);
        $packageA = $pprPackage([
            'slug'             => 'package-a',
            'price'            => 1000.0,
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);
        $packageB = $pprPackage([
            'slug'             => 'package-b',
            'price'            => 2000.0,
            'direct'           => 200.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);

        $token   = $pprToken('pprflt');
        $sponsor = $pprActive($token, 'sponsor', $packageA);

        $make = static function (string $label, array $package, string $method, string $stamp) use ($token, $sponsor, $pprPending, $pprActivate, $pprStamp): array {
            $member = $pprPending($token, $label, (int) $sponsor['id']);
            $aid    = $pprActivate($member, $package, [
                'amount'         => (float) $package['price'],
                'payment_method' => $method,
            ]);
            $pprStamp($aid, $stamp);

            return ['aid' => $aid, 'member' => $member];
        };

        $f1 = $make('m1', $packageA, 'code', '2024-06-15 10:00:00');
        $f2 = $make('m2', $packageA, 'ewallet', '2024-06-15 11:00:00');
        $f3 = $make('m3', $packageB, 'gcash', '2024-06-15 12:00:00');
        $f4 = $make('m4', $packageB, 'bank', '2024-06-15 13:00:00');
        $f5 = $make('m5', $packageA, 'maya', '2024-06-15 14:00:00');

        /* Distinct searchable values per member so each field can be proven. */
        db()->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')->execute([
            'Zebra ' . $token . ' One',
            'alpha.' . $token . '.one@example.test',
            (int) $f1['member']['id'],
        ]);
        db()->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')->execute([
            'Plain Two',
            'mail.' . $token . '.two@example.test',
            (int) $f2['member']['id'],
        ]);
        db()->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')->execute([
            'Plain Three',
            'plain3.' . $token . '@example.test',
            (int) $f3['member']['id'],
        ]);

        $base = ['from' => '2024-06-15', 'to' => '2024-06-15'];

        /* Filter defaults and normalisation. */
        assert_same(
            ['from' => '', 'to' => '', 'package_id' => '', 'payment_method' => '', 'q' => ''],
            PackagePayoutReport::filterDefaults()
        );

        assert_same([
            'from'           => '2024-06-15',
            'to'             => '2024-06-16',
            'package_id'     => (string) $packageB['id'],
            'payment_method' => 'gcash',
            'q'              => 'searched',
        ], PackagePayoutReport::normaliseFilters([
            'from'           => '2024-06-16',
            'to'             => '2024-06-15',
            'package_id'     => (string) $packageB['id'],
            'payment_method' => 'GCASH',
            'q'              => '  searched  ',
            'unknown'        => 'ignored',
        ]));

        assert_same(
            ['from' => '', 'to' => '', 'package_id' => '', 'payment_method' => 'ewallet', 'q' => ''],
            PackagePayoutReport::normaliseFilters(['method' => 'EWALLET'])
        );
        assert_same(
            'code',
            PackagePayoutReport::normaliseFilters(['method' => 'gcash', 'payment_method' => 'code'])['payment_method']
        );
        assert_same(PackagePayoutReport::filterDefaults(), PackagePayoutReport::normaliseFilters([
            'from'           => '2024-02-30',
            'to'             => 'not-a-date',
            'package_id'     => 'abc',
            'payment_method' => 'wire',
            'q'              => ['array'],
        ]));
        assert_same(PackagePayoutReport::filterDefaults(), PackagePayoutReport::normaliseFilters([
            'from'           => ['2024-06-15'],
            'to'             => new stdClass(),
            'package_id'     => ['2'],
            'payment_method' => ['code'],
            'q'              => ['x'],
        ]));
        assert_same('', PackagePayoutReport::normaliseFilters(['package_id' => '0'])['package_id']);
        assert_same('', PackagePayoutReport::normaliseFilters(['package_id' => '-5'])['package_id']);

        /* Full date-window listing, newest completion first. */
        $all = PackagePayoutReport::perActivation($base, 1, 10);
        assert_same(5, $all['total']);
        assert_same(1, $all['page']);
        assert_same(10, $all['per_page']);
        assert_same(1, $all['pages']);
        assert_same(
            [$f5['aid'], $f4['aid'], $f3['aid'], $f2['aid'], $f1['aid']],
            array_column($all['rows'], 'activation_id')
        );

        /* Package filter. */
        $byPackage = PackagePayoutReport::perActivation(
            array_merge($base, ['package_id' => (string) $packageB['id']]),
            1,
            10
        );
        assert_same(2, $byPackage['total']);
        assert_same([$f4['aid'], $f3['aid']], array_column($byPackage['rows'], 'activation_id'));

        /* Payment method filter and `method` alias. */
        $byCode = PackagePayoutReport::perActivation(array_merge($base, ['payment_method' => 'code']), 1, 10);
        assert_same(1, $byCode['total']);
        assert_same([$f1['aid']], array_column($byCode['rows'], 'activation_id'));

        $byAlias = PackagePayoutReport::perActivation(array_merge($base, ['method' => 'gcash']), 1, 10);
        assert_same(1, $byAlias['total']);
        assert_same([$f3['aid']], array_column($byAlias['rows'], 'activation_id'));

        $combined = PackagePayoutReport::perActivation(array_merge($base, [
            'package_id'     => (string) $packageA['id'],
            'payment_method' => 'ewallet',
        ]), 1, 10);
        assert_same(1, $combined['total']);
        assert_same([$f2['aid']], array_column($combined['rows'], 'activation_id'));

        /* Member search matches username, full name and email. */
        $byName = PackagePayoutReport::perActivation(
            array_merge($base, ['q' => 'Zebra ' . $token . ' One']),
            1,
            10
        );
        assert_same(1, $byName['total']);
        assert_same([$f1['aid']], array_column($byName['rows'], 'activation_id'));

        $byEmail = PackagePayoutReport::perActivation(
            array_merge($base, ['q' => 'mail.' . $token . '.two']),
            1,
            10
        );
        assert_same(1, $byEmail['total']);
        assert_same([$f2['aid']], array_column($byEmail['rows'], 'activation_id'));

        $byUsername = PackagePayoutReport::perActivation(
            array_merge($base, ['q' => $token . '_m3']),
            1,
            10
        );
        assert_same(1, $byUsername['total']);
        assert_same([$f3['aid']], array_column($byUsername['rows'], 'activation_id'));

        /* LIKE wildcards in the search text are matched literally. */
        $literalPercent = PackagePayoutReport::perActivation(array_merge($base, ['q' => '%']), 1, 10);
        assert_same(0, $literalPercent['total']);
        $literalUnderscore = PackagePayoutReport::perActivation(
            array_merge($base, ['q' => $token . '_m%']),
            1,
            10
        );
        assert_same(0, $literalUnderscore['total']);

        /* Summary scoping follows the same filters. */
        $summary = PackagePayoutReport::summary($base);
        assert_same(5, $summary['activation_count']);
        assert_same(7000.0, $summary['pay_in_total']);
        assert_same(700.0, $summary['direct_credited']);
        assert_same(0.0, $summary['direct_skipped']);
        assert_same(0.0, $summary['indirect_credited']);
        assert_same(0.0, $summary['indirect_skipped']);
        assert_same(0.0, $summary['upline_support_credited']);
        assert_same(0.0, $summary['upline_support_unallocated']);
        assert_same(0.0, $summary['binary_net']);
        assert_same(700.0, $summary['actual_committed']);
        assert_same(10.0, $summary['actual_ratio_pct']);
        assert_same('10.00%', $summary['actual_ratio_label']);
        assert_same(0.0, $summary['skipped_due_total']);
        assert_null($summary['configured_ceiling']);
        assert_null($summary['ceiling_ratio_pct']);
        assert_null($summary['ceiling_ratio_label']);
        assert_same(0.0, $summary['captured_pay_in_total']);
        assert_same(
            ['captured' => 0, 'backfilled_current_config' => 0, 'missing' => 5, 'total' => 5],
            $summary['ceiling_coverage']
        );

        $summaryPackageB = PackagePayoutReport::summary(
            array_merge($base, ['package_id' => (string) $packageB['id']])
        );
        assert_same(2, $summaryPackageB['activation_count']);
        assert_same(4000.0, $summaryPackageB['pay_in_total']);
        assert_same(400.0, $summaryPackageB['direct_credited']);
        assert_same(400.0, $summaryPackageB['actual_committed']);
        assert_same(10.0, $summaryPackageB['actual_ratio_pct']);
        assert_same(
            ['captured' => 0, 'backfilled_current_config' => 0, 'missing' => 2, 'total' => 2],
            $summaryPackageB['ceiling_coverage']
        );

        $summaryGcash = PackagePayoutReport::summary(array_merge($base, ['method' => 'gcash']));
        assert_same(1, $summaryGcash['activation_count']);
        assert_same(2000.0, $summaryGcash['pay_in_total']);
        assert_same(200.0, $summaryGcash['direct_credited']);
        assert_same(200.0, $summaryGcash['actual_committed']);
        assert_same(10.0, $summaryGcash['actual_ratio_pct']);

        $summaryName = PackagePayoutReport::summary(
            array_merge($base, ['q' => 'Zebra ' . $token . ' One'])
        );
        assert_same(1, $summaryName['activation_count']);
        assert_same(1000.0, $summaryName['pay_in_total']);
        assert_same(100.0, $summaryName['actual_committed']);

        /* Pagination: collect every page, check order and sum against summary. */
        $collectedIds = [];
        $pagePayIn    = 0.0;
        $pageActual   = 0.0;

        for ($pageNo = 1; $pageNo <= 3; $pageNo++) {
            $page = PackagePayoutReport::perActivation($base, $pageNo, 2);
            assert_same(5, $page['total']);
            assert_same(2, $page['per_page']);
            assert_same(3, $page['pages']);
            assert_same($pageNo, $page['page']);

            foreach ($page['rows'] as $pageRow) {
                $collectedIds[] = (int) $pageRow['activation_id'];
                $pagePayIn      += $pageRow['pay_in'];
                $pageActual     += $pageRow['actual_committed'];
            }
        }

        assert_same(
            [$f5['aid'], $f4['aid'], $f3['aid'], $f2['aid'], $f1['aid']],
            $collectedIds
        );
        assert_same($summary['pay_in_total'], round($pagePayIn, 2));
        assert_same($summary['actual_committed'], round($pageActual, 2));

        /* Paginator clamping: page out of range, per_page bounds, negative page. */
        $highPage = PackagePayoutReport::perActivation($base, 99, 2);
        assert_same(3, $highPage['page']);
        assert_same(5, $highPage['total']);
        assert_same([$f1['aid']], array_column($highPage['rows'], 'activation_id'));

        $lowPage = PackagePayoutReport::perActivation($base, 0, 2);
        assert_same(1, $lowPage['page']);
        assert_same([$f5['aid'], $f4['aid']], array_column($lowPage['rows'], 'activation_id'));

        $negativePage = PackagePayoutReport::perActivation($base, -7, 2);
        assert_same(1, $negativePage['page']);

        $zeroPerPage = PackagePayoutReport::perActivation($base, 1, 0);
        assert_same(1, $zeroPerPage['per_page']);
        assert_same(5, $zeroPerPage['pages']);
        assert_count(1, $zeroPerPage['rows']);

        $hugePerPage = PackagePayoutReport::perActivation($base, 1, 500);
        assert_same(200, $hugePerPage['per_page']);
        assert_same(1, $hugePerPage['pages']);
        assert_count(5, $hugePerPage['rows']);

        /* Zero matching rows: empty page and n/a ratio in summary. */
        $noneFilter = array_merge($base, ['q' => 'no-such-member-' . $token]);
        $nonePage   = PackagePayoutReport::perActivation($noneFilter, 5, 2);
        assert_same([], $nonePage['rows']);
        assert_same(0, $nonePage['total']);
        assert_same(1, $nonePage['page']);
        assert_same(2, $nonePage['per_page']);
        assert_same(1, $nonePage['pages']);

        $noneSummary = PackagePayoutReport::summary($noneFilter);
        assert_same(0, $noneSummary['activation_count']);
        assert_same(0.0, $noneSummary['pay_in_total']);
        assert_same(0.0, $noneSummary['actual_committed']);
        assert_null($noneSummary['actual_ratio_pct']);
        assert_same('n/a', $noneSummary['actual_ratio_label']);
        assert_null($noneSummary['configured_ceiling']);
        assert_null($noneSummary['ceiling_ratio_pct']);
        assert_null($noneSummary['ceiling_ratio_label']);
        assert_same(0.0, $noneSummary['captured_pay_in_total']);
        assert_same(
            ['captured' => 0, 'backfilled_current_config' => 0, 'missing' => 0, 'total' => 0],
            $noneSummary['ceiling_coverage']
        );
    },

    /* ---------- Ratio and rounding edge cases ----------------------- */

    'P31B ratios round half-up from unrounded sums, use the filtered denominator and show n/a for non-positive pay-in' => function () use ($pprToken, $pprPackage, $pprSettings, $pprActive, $pprPending, $pprActivate, $pprRow): void {
        $pprSettings([
            'commission_direct_enabled'          => '1',
            'commission_indirect_enabled'        => '0',
            'commission_requires_active_sponsor' => '1',
            'upline_support_enabled'             => '0',
            'package_binary_enabled'             => '0',
        ]);

        $token = $pprToken('pprratio');

        $makePackage = static function (string $label, string $slug, array $options) use ($token, $pprPackage): array {
            db()->prepare(
                'INSERT INTO packages
                   (name, slug, price, product_value, direct_referral_bonus, indirect_enabled,
                    upline_support_enabled, upline_support_levels, upline_support_min_directs,
                    status, sort_order)
                 VALUES (?, ?, ?, 0.00, ?, 0, 0, 0, 0, ?, 0)'
            )->execute([
                'Ratio ' . $label . ' ' . $token,
                $slug,
                number_format((float) $options['price'], 2, '.', ''),
                number_format((float) $options['direct'], 2, '.', ''),
                'active',
            ]);

            return $pprPackage(array_merge(['slug' => $slug], $options));
        };

        $packageA = $pprPackage([
            'slug'             => 'package-a',
            'price'            => 10.00,
            'direct'           => 1.00,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);
        $packageB = $pprPackage([
            'slug'             => 'package-b',
            'price'            => 20.00,
            'direct'           => 5.00,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);
        $packageC = $makePackage('C', $token . '-c', [
            'price'            => 200.00,
            'direct'           => 0.01,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);
        $packageD = $makePackage('D', $token . '-d', [
            'price'            => 0.00,
            'direct'           => 0.00,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'binary_enabled'   => 0,
        ]);

        $sponsor = $pprActive($token, 'sponsor', $packageA);

        $activate = static function (string $label, array $package, float $amount) use ($token, $sponsor, $pprPending, $pprActivate): int {
            $member = $pprPending($token, $label, (int) $sponsor['id']);

            return $pprActivate($member, $package, [
                'amount'         => $amount,
                'payment_method' => 'code',
            ]);
        };

        /* Package A: 1.00 / 3.00 = 33.33%, 1.00 / 7.00 = 14.29%; cumulative 2.00 / 10.00 = 20.00%. */
        $aidA1 = $activate('a1', $packageA, 3.00);
        $aidA2 = $activate('a2', $packageA, 7.00);
        /* Package B: 5.00 / 20.00 = 25.00%. */
        $aidB  = $activate('b1', $packageB, 20.00);
        /* Package C: 0.01 / 200.00 = 0.005% -> half-up 0.01%. */
        $aidC  = $activate('c1', $packageC, 200.00);
        /* Package D: zero and negative pay-in have no numeric ratio. */
        $aidD0 = $activate('d0', $packageD, 0.00);
        $aidDN = $activate('dn', $packageD, -10.00);

        $result = PackagePayoutReport::perActivation(['q' => $token], 1, 20);
        assert_same(6, $result['total']);

        $rowA1 = $pprRow($result, $aidA1);
        assert_same(3.0, $rowA1['pay_in']);
        assert_same(1.0, $rowA1['actual_committed']);
        assert_same(33.33, $rowA1['actual_ratio_pct']);
        assert_same('33.33%', $rowA1['actual_ratio_label']);
        assert_null($rowA1['configured_ceiling']);
        assert_null($rowA1['ceiling_ratio_pct']);
        assert_null($rowA1['ceiling_ratio_label']);
        assert_same(0.0, $rowA1['skipped_due_total']);

        $rowA2 = $pprRow($result, $aidA2);
        assert_same(7.0, $rowA2['pay_in']);
        assert_same(1.0, $rowA2['actual_committed']);
        assert_same(14.29, $rowA2['actual_ratio_pct']);
        assert_same('14.29%', $rowA2['actual_ratio_label']);

        $rowB = $pprRow($result, $aidB);
        assert_same(20.0, $rowB['pay_in']);
        assert_same(5.0, $rowB['actual_committed']);
        assert_same(25.0, $rowB['actual_ratio_pct']);
        assert_same('25.00%', $rowB['actual_ratio_label']);

        $rowC = $pprRow($result, $aidC);
        assert_same(200.0, $rowC['pay_in']);
        assert_same(0.01, $rowC['actual_committed']);
        assert_same(0.01, $rowC['actual_ratio_pct']);
        assert_same('0.01%', $rowC['actual_ratio_label']);

        $rowD0 = $pprRow($result, $aidD0);
        assert_same(0.0, $rowD0['pay_in']);
        assert_same(0.0, $rowD0['actual_committed']);
        assert_null($rowD0['actual_ratio_pct']);
        assert_same('n/a', $rowD0['actual_ratio_label']);
        assert_null($rowD0['ceiling_ratio_pct']);
        assert_null($rowD0['ceiling_ratio_label']);
        assert_same(0.0, $rowD0['skipped_due_total']);

        $rowDN = $pprRow($result, $aidDN);
        assert_same(-10.0, $rowDN['pay_in']);
        assert_same(0.0, $rowDN['actual_committed']);
        assert_null($rowDN['actual_ratio_pct']);
        assert_same('n/a', $rowDN['actual_ratio_label']);

        /* Filtered denominator scoping: package A cumulative is not the average of the row ratios. */
        $summaryA = PackagePayoutReport::summary([
            'q'          => $token,
            'package_id' => (string) $packageA['id'],
        ]);
        assert_same(2, $summaryA['activation_count']);
        assert_same(10.0, $summaryA['pay_in_total']);
        assert_same(2.0, $summaryA['actual_committed']);
        assert_same(20.0, $summaryA['actual_ratio_pct']);
        assert_same('20.00%', $summaryA['actual_ratio_label']);
        assert_same(0.0, $summaryA['skipped_due_total']);
        assert_same(
            ['captured' => 0, 'backfilled_current_config' => 0, 'missing' => 2, 'total' => 2],
            $summaryA['ceiling_coverage']
        );

        $summaryB = PackagePayoutReport::summary([
            'q'          => $token,
            'package_id' => (string) $packageB['id'],
        ]);
        assert_same(1, $summaryB['activation_count']);
        assert_same(20.0, $summaryB['pay_in_total']);
        assert_same(5.0, $summaryB['actual_committed']);
        assert_same(25.0, $summaryB['actual_ratio_pct']);
        assert_same('25.00%', $summaryB['actual_ratio_label']);

        $summaryC = PackagePayoutReport::summary([
            'q'          => $token,
            'package_id' => (string) $packageC['id'],
        ]);
        assert_same(1, $summaryC['activation_count']);
        assert_same(200.0, $summaryC['pay_in_total']);
        assert_same(0.01, $summaryC['actual_committed']);
        assert_same(0.01, $summaryC['actual_ratio_pct']);
        assert_same('0.01%', $summaryC['actual_ratio_label']);

        $summaryD = PackagePayoutReport::summary([
            'q'          => $token,
            'package_id' => (string) $packageD['id'],
        ]);
        assert_same(2, $summaryD['activation_count']);
        assert_same(-10.0, $summaryD['pay_in_total']);
        assert_same(0.0, $summaryD['actual_committed']);
        assert_null($summaryD['actual_ratio_pct']);
        assert_same('n/a', $summaryD['actual_ratio_label']);

        /* All rows: 7.01 / 220.00 = 3.18636...% -> 3.19%, not an average of row ratios. */
        $summaryAll = PackagePayoutReport::summary(['q' => $token]);
        assert_same(6, $summaryAll['activation_count']);
        assert_same(220.0, $summaryAll['pay_in_total']);
        assert_same(7.01, $summaryAll['actual_committed']);
        assert_same(7.01, $summaryAll['direct_credited']);
        assert_same(0.0, $summaryAll['skipped_commission_due']);
        assert_same(0.0, $summaryAll['skipped_due_total']);
        assert_same(3.19, $summaryAll['actual_ratio_pct']);
        assert_same('3.19%', $summaryAll['actual_ratio_label']);
        assert_null($summaryAll['configured_ceiling']);
        assert_null($summaryAll['ceiling_ratio_pct']);
        assert_null($summaryAll['ceiling_ratio_label']);
        assert_same(0.0, $summaryAll['captured_pay_in_total']);

        /* Page-row sums equal the filtered summary on every page. */
        $rowPayIn  = 0.0;
        $rowActual = 0.0;
        $rowCount  = 0;

        for ($pageNo = 1; $pageNo <= 3; $pageNo++) {
            $page = PackagePayoutReport::perActivation(['q' => $token], $pageNo, 2);
            assert_same(6, $page['total']);
            assert_same(3, $page['pages']);
            assert_same($pageNo, $page['page']);

            foreach ($page['rows'] as $pageRow) {
                $rowCount++;
                $rowPayIn  += $pageRow['pay_in'];
                $rowActual += $pageRow['actual_committed'];
                assert_same(0.0, $pageRow['skipped_due_total']);
            }
        }

        assert_same(6, $rowCount);
        assert_same($summaryAll['pay_in_total'], round($rowPayIn, 2));
        assert_same($summaryAll['actual_committed'], round($rowActual, 2));
    },

];
