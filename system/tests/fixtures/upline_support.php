<?php
declare(strict_types=1);

/**
 * Phase 30F Upline Support fixture.
 *
 * Package A is switched on with levels 1–2 at 10% / 5% and 1 required
 * active direct. One earner has an active level-1 downline, an active
 * level-2 downline (below level 1) and one skipped inactive level-1
 * downline. Running the engine on a ₱100.00 direct-referral commission
 * pays ₱10.00 at level 1 and ₱5.00 at level 2: ₱15.00 credited across
 * 2 credited rows and 1 skipped row, pool total ₱15.00.
 *
 * @return array<string, Closure>
 */

$member = static function (array $fields = []): array {
    $username = (string) ($fields['username'] ?? ('p30f_' . bin2hex(random_bytes(5))));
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

    $row = Member::find((int) $user['id']);
    assert_not_null($row, 'fixture member exists');

    return $row;
};

$package = static function (array $options = []): array {
    $row = Package::findBySlug('package-a');
    assert_not_null($row, 'Package A is seeded');

    $packageId = (int) $row['id'];
    $enabled   = (int) ($options['enabled'] ?? 1);
    $levels    = (int) ($options['levels'] ?? 2);
    $minDirect = (int) ($options['min_directs'] ?? 1);
    $rates     = (array) ($options['rates'] ?? [1 => 10.0, 2 => 5.0]);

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

$global = static function (bool $on = true): void {
    setting_set('upline_support_enabled', $on ? '1' : '0');
    setting_cache_clear();
    setting_all();
};

$child = static function (array $parent, array $package, array $options = []) use ($member): array {
    return $member($options + [
        'sponsor_id'    => (int) $parent['id'],
        'package_id'    => (int) $package['id'],
        'is_active'     => 1,
        'member_status' => 'active',
        'role'          => 'member',
    ]);
};

$commission = static function (array $earner, array $package, float $amount = 100.0): int {
    $source       = test_user('p30f_src_' . bin2hex(random_bytes(5)));
    $activationId = Activation::create([
        'user_id'        => (int) $source['id'],
        'package_id'     => (int) $package['id'],
        'amount'         => (float) $package['price'],
        'payment_method' => 'code',
        'status'         => 'approved',
    ]);

    return Commission::create([
        'user_id'        => (int) $earner['id'],
        'type'           => 'direct_referral',
        'amount'         => $amount,
        'level'          => 1,
        'source_user_id' => (int) $source['id'],
        'package_id'     => (int) $package['id'],
        'activation_id'  => $activationId,
        'status'         => 'credited',
    ]);
};

$fixture = static function (bool $run = true) use ($package, $global, $member, $child, $commission): array {
    $global(true);
    $packageRow = $package();
    $earner     = $member();

    $activeA   = $child($earner, $packageRow);
    $inactiveC = $child($earner, $packageRow, ['is_active' => 0]);
    $activeB   = $child($activeA, $packageRow);
    $child($activeB, $packageRow); // activeB's required active direct

    $commissionId = $commission($earner, $packageRow, 100.0);

    if ($run) {
        (new UplineSupportService())->onCommissionAward($commissionId);
    }

    return [
        'package'      => $packageRow,
        'earner'       => $earner,
        'activeA'      => $activeA,
        'activeB'      => $activeB,
        'inactiveC'    => $inactiveC,
        'commissionId' => $commissionId,
    ];
};

return [
    'fixture'    => $fixture,
    'package'    => $package,
    'global'     => $global,
    'member'     => $member,
    'child'      => $child,
    'commission' => $commission,
];
