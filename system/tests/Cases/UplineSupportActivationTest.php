<?php
declare(strict_types=1);

/* ==============================================================
 *  UplineSupportActivationTest — Phase 30D trigger wiring
 *  (plan §3, P30D-T1 … P30D-T3)
 *
 *  Every award is produced by a real package activation path through
 *  ActivationService::complete() or approve(), then CommissionService::
 *  award() calls UplineSupportService::onCommissionAward() inside the
 *  same transaction. Nothing here inserts a commission row directly.
 * ============================================================== */

/** Build a member row with the requested links and status. */
$p30dUser = static function (array $fields = []): array {
    $username = (string) ($fields['username'] ?? ('p30d_' . bin2hex(random_bytes(5))));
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
$p30dActive = static function (array $package, ?int $sponsorId = null, array $extra = []) use ($p30dUser): array {
    return $p30dUser(array_merge([
        'package_id'    => (int) $package['id'],
        'sponsor_id'    => $sponsorId,
        'is_active'     => 1,
        'member_status' => 'active',
        'role'          => 'member',
    ], $extra));
};

/** A fresh pending member waiting to activate. */
$p30dPending = static function (array $package, ?int $sponsorId = null, array $extra = []) use ($p30dUser): array {
    return $p30dUser(array_merge([
        'package_id'    => null,
        'sponsor_id'    => $sponsorId,
        'is_active'     => 1,
        'member_status' => 'pending',
        'role'          => 'member',
    ], $extra));
};

/** Configure Package A for one activation case. */
$p30dPackage = static function (array $options = []): array {
    $package = Package::findBySlug('package-a');
    assert_not_null($package, 'Package A is seeded');

    $options += [
        'direct'           => 100.0,
        'indirect_enabled' => 0,
        'indirect_level2'  => 0.0,
        'support_enabled'  => 1,
        'levels'           => 1,
        'min_directs'      => 0,
        'rates'            => [1 => 10.0],
    ];

    $packageId = (int) $package['id'];

    db()->prepare(
        'UPDATE packages
            SET direct_referral_bonus = ?,
                indirect_enabled = ?,
                upline_support_enabled = ?,
                upline_support_levels = ?,
                upline_support_min_directs = ?
          WHERE id = ?'
    )->execute([
        number_format((float) $options['direct'], 2, '.', ''),
        (int) $options['indirect_enabled'],
        (int) $options['support_enabled'],
        (int) $options['levels'],
        (int) $options['min_directs'],
        $packageId,
    ]);

    $levelUpsert = db()->prepare(
        'INSERT INTO package_levels (package_id, level, amount)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE amount = VALUES(amount)'
    );

    for ($level = 2; $level <= 10; $level++) {
        $amount = $level === 2 ? (float) $options['indirect_level2'] : 0.0;
        $levelUpsert->execute([$packageId, $level, number_format($amount, 2, '.', '')]);
    }

    $supportUpsert = db()->prepare(
        'INSERT INTO package_upline_support_levels (package_id, level, percent)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE percent = VALUES(percent)'
    );
    $rates = (array) $options['rates'];

    for ($level = 1; $level <= 10; $level++) {
        $value = number_format((float) ($rates[$level] ?? 0.0), 3, '.', '');
        $supportUpsert->execute([$packageId, $level, $value]);
    }

    $fresh = Package::find($packageId);
    assert_not_null($fresh, 'configured package exists');

    return $fresh;
};

/** Turn the global Upline Support switch on or off. */
$p30dGlobal = static function (bool $on = true): void {
    setting_set('upline_support_enabled', $on ? '1' : '0');
    setting_cache_clear();
    setting_all();
};

/** Complete an approved activation through the shared real path. */
$p30dActivate = static function (array $member, array $package): array {
    $activationId = Activation::create([
        'user_id'        => (int) $member['id'],
        'package_id'     => (int) $package['id'],
        'amount'         => (float) $package['price'],
        'payment_method' => 'code',
        'status'         => 'approved',
    ]);

    $summary = (new ActivationService())->complete($activationId);

    return $summary + ['activation_id' => $activationId];
};

/** The referral commission row for one activation and leg. */
$p30dCommission = static function (int $activationId, string $type = 'direct_referral', int $level = 1): array {
    foreach (Commission::forActivation($activationId) as $row) {
        if ((string) $row['type'] === $type && (int) $row['level'] === $level) {
            return $row;
        }
    }

    fail('commission row not found for activation #' . $activationId . ' (' . $type . ' level ' . $level . ')');
};

$p30dWallet      = static fn (): WalletService => new WalletService();
$p30dAwardCount  = static fn (): int => (int) db()->query('SELECT COUNT(*) FROM upline_support_awards')->fetchColumn();
$p30dSupportRows = static fn (): int => (int) db()->query(
    "SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'upline_support' AND type = 'credit'"
)->fetchColumn();

return [

    /* ---------- Switches off ------------------------------------- */

    'P30D switches off on a package activation stamps the commission with zero and pays nothing' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet, $p30dSupportRows): void {
        $p30dGlobal(false);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner = $p30dActive($package);
        $child  = $p30dActive($package, (int) $earner['id']);
        $source = $p30dPending($package, (int) $earner['id']);

        $childBefore  = $p30dWallet()->balance((int) $child['id']);
        $sourceBefore = $p30dWallet()->balance((int) $source['id']);
        $ledgerBefore = $p30dSupportRows();

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        assert_not_null($commission['upline_support_processed_at'], 'the commission is stamped processed');
        assert_same(0.0, (float) $commission['upline_support_total']);
        assert_count(0, UplineSupportAward::forCommission((int) $commission['id']));
        assert_same($ledgerBefore, $p30dSupportRows(), 'no upline_support wallet credit');
        assert_same($childBefore, $p30dWallet()->balance((int) $child['id']));
        assert_same($sourceBefore, $p30dWallet()->balance((int) $source['id']));

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok'], 'reconcile stays clean: ' . json_encode($report['problems']));
    },

    /* ---------- Switches on: direct and indirect triggers -------- */

    'P30D direct referral activation pays expected support awards and credits' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet, $p30dSupportRows): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner        = $p30dActive($package);
        $existingChild = $p30dActive($package, (int) $earner['id']);
        $source        = $p30dPending($package, (int) $earner['id']);

        $childBefore  = $p30dWallet()->balance((int) $existingChild['id']);
        $sourceBefore = $p30dWallet()->balance((int) $source['id']);
        $ledgerBefore = $p30dSupportRows();

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        assert_same('direct_referral', $commission['type']);
        assert_same(100.0, (float) $commission['amount']);
        assert_same(10.0, (float) $commission['upline_support_total']);
        assert_not_null($commission['upline_support_processed_at']);

        $rows = UplineSupportAward::forCommission((int) $commission['id']);
        assert_count(2, $rows, 'the existing child and the newly activated source are paid');

        $byUser = [];
        foreach ($rows as $row) {
            $byUser[(int) $row['user_id']] = $row;
        }

        foreach ([$existingChild, $source] as $recipient) {
            $row = $byUser[(int) $recipient['id']] ?? null;
            assert_not_null($row, 'recipient has a support award');
            assert_same('credited', $row['status']);
            assert_same(1, (int) $row['level']);
            assert_same(5.0, $row['amount']);
            assert_same(10.0, $row['pool_amount']);
            assert_same(10.0, $row['rate_pct']);
            assert_same('direct_referral', $row['commission_type']);
            assert_same('Package A', $row['package_name']);
            assert_not_null($row['ledger_id']);
        }

        assert_same($childBefore + 5.0, $p30dWallet()->balance((int) $existingChild['id']));
        assert_same($sourceBefore + 5.0, $p30dWallet()->balance((int) $source['id']));
        assert_same($ledgerBefore + 2, $p30dSupportRows());

        /* P30D-T3: every Commission read helper exposes the stamp fields. */
        $found = Commission::find((int) $commission['id']);
        assert_true(array_key_exists('upline_support_processed_at', $found));
        assert_true(array_key_exists('upline_support_total', $found));
        assert_same(10.0, (float) $found['upline_support_total']);

        $activationRows = Commission::forActivation((int) $run['activation_id']);
        assert_true(array_key_exists('upline_support_processed_at', $activationRows[0]));

        $event = Commission::forEvent('direct_referral', (int) $source['id'], (int) $earner['id'], 1);
        assert_not_null($event);
        assert_not_null($event['upline_support_processed_at']);
        assert_same(10.0, (float) $event['upline_support_total']);

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok'], 'reconcile stays clean: ' . json_encode($report['problems']));
    },

    'P30D indirect referral commission triggers support' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 0.0,
            'indirect_enabled' => 1,
            'indirect_level2'  => 100.0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner         = $p30dActive($package);
        $direct         = $p30dActive($package, (int) $earner['id']);
        $source         = $p30dPending($package, (int) $direct['id']);
        $directBefore   = $p30dWallet()->balance((int) $direct['id']);

        $run = $p30dActivate($source, $package);

        assert_count(1, Commission::forActivation((int) $run['activation_id']), 'zero direct bonus writes no direct row');
        $commission = $p30dCommission((int) $run['activation_id'], 'indirect_referral', 2);

        assert_same((int) $earner['id'], (int) $commission['user_id']);
        assert_same(100.0, (float) $commission['amount']);
        assert_same(10.0, (float) $commission['upline_support_total']);
        assert_not_null($commission['upline_support_processed_at']);

        $rows = UplineSupportAward::forCommission((int) $commission['id']);
        assert_count(1, $rows);
        assert_same((int) $direct['id'], (int) $rows[0]['user_id']);
        assert_same('credited', $rows[0]['status']);
        assert_same(1, (int) $rows[0]['level']);
        assert_same(10.0, $rows[0]['amount']);
        assert_same('indirect_referral', $rows[0]['commission_type']);
        assert_same(2, (int) $rows[0]['commission_level']);

        assert_same($directBefore + 10.0, $p30dWallet()->balance((int) $direct['id']));

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok'], 'reconcile stays clean: ' . json_encode($report['problems']));
    },

    'P30D a skipped referral commission never triggers support' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dUser, $p30dPending, $p30dActivate, $p30dCommission, $p30dSupportRows): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner   = $p30dActive($package);
        $inactive = $p30dUser([
            'package_id'    => (int) $package['id'],
            'sponsor_id'    => (int) $earner['id'],
            'is_active'     => 0,
            'member_status' => 'active',
        ]);
        $source = $p30dPending($package, (int) $inactive['id']);

        $ledgerBefore = $p30dSupportRows();
        $run          = $p30dActivate($source, $package);
        $commission   = $p30dCommission((int) $run['activation_id']);

        assert_same('skipped', $commission['status']);
        assert_null($commission['upline_support_processed_at'], 'a skipped commission is never stamped');
        assert_same(0.0, (float) $commission['upline_support_total']);
        assert_count(0, UplineSupportAward::forCommission((int) $commission['id']));
        assert_same($ledgerBefore, $p30dSupportRows());
    },

    /* ---------- Replay, no backfill, no cascade ------------------ */

    'P30D replay moves no more support money' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet, $p30dSupportRows): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner = $p30dActive($package);
        $source = $p30dPending($package, (int) $earner['id']);

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        $balanceAfter = $p30dWallet()->balance((int) $source['id']);
        $awardsAfter  = UplineSupportAward::forCommission((int) $commission['id']);
        $ledgerAfter  = $p30dSupportRows();
        $stampAfter   = (string) Commission::find((int) $commission['id'])['upline_support_processed_at'];

        assert_count(1, $awardsAfter);
        assert_same(10.0, $balanceAfter);

        $replay = (new UplineSupportService())->onCommissionAward((int) $commission['id']);

        assert_false($replay['processed']);
        assert_true($replay['replayed']);
        assert_same(10.0, $replay['total']);
        assert_same(1, $replay['credited_rows']);
        assert_same(0, $replay['skipped_rows']);

        $activationReplay = (new CommissionService())->onActivation((int) $run['activation_id']);
        assert_same(0.0, (float) $activationReplay['credited'], 'the referral replay credits nothing');

        assert_same($balanceAfter, $p30dWallet()->balance((int) $source['id']));
        assert_count(1, UplineSupportAward::forCommission((int) $commission['id']));
        assert_same($ledgerAfter, $p30dSupportRows());
        assert_same($stampAfter, (string) Commission::find((int) $commission['id'])['upline_support_processed_at']);
    },

    'P30D no backfill leaves a stamped zero commission unpaid after switches turn on' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet, $p30dAwardCount, $p30dSupportRows): void {
        $p30dGlobal(false);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner = $p30dActive($package);
        $source = $p30dPending($package, (int) $earner['id']);

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        assert_not_null($commission['upline_support_processed_at']);
        assert_same(0.0, (float) $commission['upline_support_total']);
        assert_count(0, UplineSupportAward::forCommission((int) $commission['id']));

        $balanceBefore = $p30dWallet()->balance((int) $source['id']);
        $awardsBefore  = $p30dAwardCount();
        $ledgerBefore  = $p30dSupportRows();
        $stampBefore   = (string) $commission['upline_support_processed_at'];

        $p30dGlobal(true);

        $replay = (new UplineSupportService())->onCommissionAward((int) $commission['id']);
        assert_false($replay['processed']);
        assert_true($replay['replayed']);
        assert_same(0.0, $replay['total']);

        $activationReplay = (new CommissionService())->onActivation((int) $run['activation_id']);
        assert_same(0.0, (float) $activationReplay['credited']);

        assert_count(0, UplineSupportAward::forCommission((int) $commission['id']));
        assert_same($awardsBefore, $p30dAwardCount());
        assert_same($ledgerBefore, $p30dSupportRows());
        assert_same($balanceBefore, $p30dWallet()->balance((int) $source['id']));
        assert_same($stampBefore, (string) Commission::find((int) $commission['id'])['upline_support_processed_at']);
        assert_same(0.0, (float) Commission::find((int) $commission['id'])['upline_support_total']);
    },

    'P30D no cascade writes no further commission or support rows' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dAwardCount, $p30dSupportRows): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner = $p30dActive($package);
        $p30dActive($package, (int) $earner['id']);
        $source = $p30dPending($package, (int) $earner['id']);

        $commissionsBefore = (int) db()->query('SELECT COUNT(*) FROM commissions')->fetchColumn();
        $awardsBefore      = $p30dAwardCount();
        $ledgerBefore      = $p30dSupportRows();

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        assert_same($commissionsBefore + 1, (int) db()->query('SELECT COUNT(*) FROM commissions')->fetchColumn(), 'only the referral commission row is written');
        assert_same($awardsBefore + 2, $p30dAwardCount(), 'exactly the two level-one awards are written');
        assert_same($ledgerBefore + 2, $p30dSupportRows(), 'exactly two support credits are written');
        assert_count(2, UplineSupportAward::forCommission((int) $commission['id']));
    },

    /* ---------- Failure rollback --------------------------------- */

    'P30D a wallet failure rolls back the activation, commission and support' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dWallet, $p30dAwardCount, $p30dSupportRows): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner = $p30dActive($package);
        $first  = $p30dActive($package, (int) $earner['id']);
        $broken = $p30dActive($package, (int) $earner['id']);
        $source = $p30dPending($package, (int) $earner['id']);

        /* The first eligible child is credited; the second fails the wallet
         * invariant after that credit. Lowest id order pays $first first. */
        db()->prepare('UPDATE users SET ewallet_balance = 0.00, withdrawable_balance = 50.00 WHERE id = ?')
            ->execute([(int) $broken['id']]);

        $activationId = Activation::create([
            'user_id'        => (int) $source['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => (float) $package['price'],
            'payment_method' => 'gcash',
            'status'         => 'pending_review',
            'reference_no'   => 'P30D-FAIL-' . bin2hex(random_bytes(3)),
        ]);
        $admin = test_user('p30d_admin', 'admin');

        $commissionsBefore = (int) db()->query('SELECT COUNT(*) FROM commissions')->fetchColumn();
        $awardsBefore      = $p30dAwardCount();
        $ledgerBefore      = $p30dSupportRows();
        $firstBefore       = $p30dWallet()->balance((int) $first['id']);
        $earnerBefore      = $p30dWallet()->balance((int) $earner['id']);

        $thrown = assert_throws(
            static fn () => (new ActivationService())->approve($activationId, $admin),
            WalletException::class
        );
        assert_true($thrown instanceof WalletException);

        $activationAfter = Activation::find($activationId);
        assert_not_null($activationAfter);
        assert_same('pending_review', $activationAfter['status'], 'the approval is rolled back');
        assert_null($activationAfter['commission_processed_at']);

        $memberAfter = Member::find((int) $source['id']);
        assert_same('pending', $memberAfter['member_status']);
        assert_null($memberAfter['package_id']);

        assert_same($commissionsBefore, (int) db()->query('SELECT COUNT(*) FROM commissions')->fetchColumn(), 'no commission row survives');
        assert_same($awardsBefore, $p30dAwardCount(), 'no support award survives');
        assert_same($ledgerBefore, $p30dSupportRows(), 'no support credit survives');
        assert_same($firstBefore, $p30dWallet()->balance((int) $first['id']), 'the first recipient balance is restored');
        assert_same($earnerBefore, $p30dWallet()->balance((int) $earner['id']), 'the referral credit is rolled back');

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok'], 'reconcile stays clean after the rollback: ' . json_encode($report['problems']));
    },

    /* ---------- Individual switches ------------------------------ */

    'P30D package switch off stamps zero and pays nothing' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet, $p30dAwardCount, $p30dSupportRows): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 0,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner = $p30dActive($package);
        $child  = $p30dActive($package, (int) $earner['id']);
        $source = $p30dPending($package, (int) $earner['id']);

        $childBefore  = $p30dWallet()->balance((int) $child['id']);
        $sourceBefore = $p30dWallet()->balance((int) $source['id']);
        $awardsBefore = $p30dAwardCount();
        $ledgerBefore = $p30dSupportRows();

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        assert_not_null($commission['upline_support_processed_at']);
        assert_same(0.0, (float) $commission['upline_support_total']);
        assert_count(0, UplineSupportAward::forCommission((int) $commission['id']));
        assert_same($awardsBefore, $p30dAwardCount());
        assert_same($ledgerBefore, $p30dSupportRows());
        assert_same($childBefore, $p30dWallet()->balance((int) $child['id']));
        assert_same($sourceBefore, $p30dWallet()->balance((int) $source['id']));

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok']);
    },

    'P30D global switch off stamps zero and pays nothing' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet, $p30dAwardCount, $p30dSupportRows): void {
        $p30dGlobal(false);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0],
        ]);
        $earner = $p30dActive($package);
        $child  = $p30dActive($package, (int) $earner['id']);
        $source = $p30dPending($package, (int) $earner['id']);

        $childBefore  = $p30dWallet()->balance((int) $child['id']);
        $sourceBefore = $p30dWallet()->balance((int) $source['id']);
        $awardsBefore = $p30dAwardCount();
        $ledgerBefore = $p30dSupportRows();

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        assert_not_null($commission['upline_support_processed_at']);
        assert_same(0.0, (float) $commission['upline_support_total']);
        assert_count(0, UplineSupportAward::forCommission((int) $commission['id']));
        assert_same($awardsBefore, $p30dAwardCount());
        assert_same($ledgerBefore, $p30dSupportRows());
        assert_same($childBefore, $p30dWallet()->balance((int) $child['id']));
        assert_same($sourceBefore, $p30dWallet()->balance((int) $source['id']));

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok']);
    },

    /* ---------- Eligibility, levels and rates -------------------- */

    'P30D eligibility filter pays only downlines with enough active directs' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 1,
            'rates'            => [1 => 10.0],
        ]);
        $earner     = $p30dActive($package);
        $eligible   = $p30dActive($package, (int) $earner['id']);
        $p30dActive($package, (int) $eligible['id']); // one active direct for $eligible
        $ineligible = $p30dActive($package, (int) $earner['id']);
        $source     = $p30dPending($package, (int) $earner['id']);

        $eligibleBefore   = $p30dWallet()->balance((int) $eligible['id']);
        $ineligibleBefore = $p30dWallet()->balance((int) $ineligible['id']);
        $sourceBefore     = $p30dWallet()->balance((int) $source['id']);

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        $rows = UplineSupportAward::forCommission((int) $commission['id']);
        assert_count(3, $rows, 'one credit and two skipped rows at level one');

        $credited = UplineSupportAward::creditedForCommission((int) $commission['id']);
        $skipped  = UplineSupportAward::skippedForCommission((int) $commission['id']);

        assert_count(1, $credited);
        assert_same((int) $eligible['id'], (int) $credited[0]['user_id']);
        assert_same(10.0, $credited[0]['amount']);
        assert_count(2, $skipped);

        foreach ($skipped as $row) {
            assert_same('needs 1 active directs (has 0)', $row['reason']);
            assert_same(0.0, $row['amount']);
            assert_null($row['ledger_id']);
        }

        assert_same($eligibleBefore + 10.0, $p30dWallet()->balance((int) $eligible['id']));
        assert_same($ineligibleBefore, $p30dWallet()->balance((int) $ineligible['id']));
        assert_same($sourceBefore, $p30dWallet()->balance((int) $source['id']));

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok']);
    },

    'P30D no compression walks through an ineligible downline to the next level' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dUser, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 2,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0, 2 => 5.0],
        ]);
        $earner  = $p30dActive($package);
        $blocked = $p30dUser([
            'package_id'    => (int) $package['id'],
            'sponsor_id'    => (int) $earner['id'],
            'is_active'     => 0,
            'member_status' => 'active',
        ]);
        $deep   = $p30dActive($package, (int) $blocked['id']);
        $source = $p30dPending($package, (int) $earner['id']);

        $blockedBefore = $p30dWallet()->balance((int) $blocked['id']);
        $deepBefore    = $p30dWallet()->balance((int) $deep['id']);
        $sourceBefore  = $p30dWallet()->balance((int) $source['id']);

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        $rows = UplineSupportAward::forCommission((int) $commission['id']);
        assert_count(3, $rows, 'level one credit + skipped blocked + level two credit');

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['level'] . ':' . (int) $row['user_id']] = $row;
        }

        $levelOneBlocked = $map['1:' . (int) $blocked['id']] ?? null;
        assert_not_null($levelOneBlocked, 'the inactive level-one member keeps the level');
        assert_same('skipped', $levelOneBlocked['status']);
        assert_same('inactive', $levelOneBlocked['reason']);

        $levelOneSource = $map['1:' . (int) $source['id']] ?? null;
        assert_not_null($levelOneSource);
        assert_same('credited', $levelOneSource['status']);
        assert_same(10.0, $levelOneSource['amount']);

        $levelTwoDeep = $map['2:' . (int) $deep['id']] ?? null;
        assert_not_null($levelTwoDeep, 'the deeper member is still paid at its own level');
        assert_same('credited', $levelTwoDeep['status']);
        assert_same(5.0, $levelTwoDeep['amount']);

        assert_same($blockedBefore, $p30dWallet()->balance((int) $blocked['id']));
        assert_same($deepBefore + 5.0, $p30dWallet()->balance((int) $deep['id']));
        assert_same($sourceBefore + 10.0, $p30dWallet()->balance((int) $source['id']));
        assert_same(15.0, (float) $commission['upline_support_total']);

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok']);
    },

    'P30D levels used caps the walk despite a higher stored rate' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 1,
            'min_directs'      => 0,
            'rates'            => [1 => 10.0, 2 => 5.0],
        ]);
        $earner = $p30dActive($package);
        $childA = $p30dActive($package, (int) $earner['id']);
        $childB = $p30dActive($package, (int) $childA['id']);
        $source = $p30dPending($package, (int) $earner['id']);

        $childABefore = $p30dWallet()->balance((int) $childA['id']);
        $childBBefore = $p30dWallet()->balance((int) $childB['id']);
        $sourceBefore = $p30dWallet()->balance((int) $source['id']);

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        $rows = UplineSupportAward::forCommission((int) $commission['id']);
        assert_count(2, $rows, 'only level one is walked');
        assert_same(0, UplineSupportAward::byLevel()[2]['count'], 'no level-two award is written');

        foreach ($rows as $row) {
            assert_same(1, (int) $row['level']);
            assert_same(5.0, $row['amount']);
        }

        assert_same($childABefore + 5.0, $p30dWallet()->balance((int) $childA['id']));
        assert_same($childBBefore, $p30dWallet()->balance((int) $childB['id']));
        assert_same($sourceBefore + 5.0, $p30dWallet()->balance((int) $source['id']));
        assert_same(10.0, (float) $commission['upline_support_total']);

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok']);
    },

    'P30D zero-rate level writes no rows and deeper levels continue' => function () use ($p30dGlobal, $p30dPackage, $p30dActive, $p30dPending, $p30dActivate, $p30dCommission, $p30dWallet): void {
        $p30dGlobal(true);
        $package = $p30dPackage([
            'direct'           => 100.0,
            'indirect_enabled' => 0,
            'support_enabled'  => 1,
            'levels'           => 2,
            'min_directs'      => 0,
            'rates'            => [1 => 0.0, 2 => 5.0],
        ]);
        $earner = $p30dActive($package);
        $childA = $p30dActive($package, (int) $earner['id']);
        $childB = $p30dActive($package, (int) $childA['id']);
        $source = $p30dPending($package, (int) $earner['id']);

        $childABefore = $p30dWallet()->balance((int) $childA['id']);
        $childBBefore = $p30dWallet()->balance((int) $childB['id']);
        $sourceBefore = $p30dWallet()->balance((int) $source['id']);

        $run        = $p30dActivate($source, $package);
        $commission = $p30dCommission((int) $run['activation_id']);

        $rows = UplineSupportAward::forCommission((int) $commission['id']);
        assert_count(1, $rows, 'the zero-rate level-one writes no rows');
        assert_same((int) $childB['id'], (int) $rows[0]['user_id']);
        assert_same(2, (int) $rows[0]['level']);
        assert_same('credited', $rows[0]['status']);
        assert_same(5.0, $rows[0]['amount']);
        assert_same(5.0, (float) $commission['upline_support_total']);

        assert_same($childABefore, $p30dWallet()->balance((int) $childA['id']));
        assert_same($childBBefore + 5.0, $p30dWallet()->balance((int) $childB['id']));
        assert_same($sourceBefore, $p30dWallet()->balance((int) $source['id']));

        $report = (new UplineSupportService())->reconcile();
        assert_true($report['ok']);
    },
];
