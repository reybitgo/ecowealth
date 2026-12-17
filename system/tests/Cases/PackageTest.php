<?php
declare(strict_types=1);

/* ==============================================================
 *  PackageTest — associate packages, ladder and contents
 *  (plan §7 Phase 3, tests P3-T1 … P3-T6)
 * ============================================================== */

/** Standard package payload for create/update cases. */
$packageData = static fn (array $overrides = []): array => $overrides + [
    'name'                  => 'Test Package',
    'price'                 => '1000.00',
    'product_value'         => '1200.00',
    'direct_referral_bonus' => '100.00',
    'description'           => 'A test package.',
    'perks'                 => "Perk one\nPerk two",
    'status'                => 'active',
    'sort_order'            => '99',
    'indirect_enabled'      => true,
];

/** The plan's 2–10 ladder. */
$nineLevels = static fn (array $overrides = []): array => $overrides + [
    2  => '100',
    3  => '50',
    4  => '40',
    5  => '30',
    6  => '20',
    7  => '10',
    8  => '5',
    9  => '5',
    10 => '5',
];

$activeId = static fn (): int => (int) (Product::findBySlug('spirulina')['id'] ?? 0);
$immuneId = static fn (): int => (int) (Product::findBySlug('immune-booster')['id'] ?? 0);

return [
    /* ---------- Seed + reads --------------------------------------- */

    'P3-T1 the demo seed loads Package A and Package B' => function (): void {
        $a = Package::findBySlug('package-a');
        $b = Package::findBySlug('package-b');

        assert_not_null($a);
        assert_not_null($b);
        assert_same('4498.00', $a['price']);
        assert_same('4750.00', $a['product_value']);
        assert_same('500.00', $a['direct_referral_bonus']);
        assert_same('6998.00', $b['price']);
        assert_same('600.00', $b['direct_referral_bonus'], 'Package B carries the premium direct bonus');
        assert_same(1, (int) $a['indirect_enabled']);

        $levels = Package::levels((int) $a['id']);
        assert_count(9, $levels);
        assert_same(100.0, $levels[2]);
        assert_same(50.0, $levels[3]);
        assert_same(5.0, $levels[10]);

        $bLevels = Package::levels((int) $b['id']);
        assert_same(120.0, $bLevels[2], 'Package B pays 20% more at level 2');
        assert_same(60.0, $bLevels[3]);
        assert_same(6.0, $bLevels[10]);

        $contents = Package::contents((int) $a['id']);
        assert_count(5, $contents);

        $quantities = array_column($contents, 'quantity', 'name');
        assert_same(1, $quantities['Coffee']);
        assert_same(1, $quantities['Immune Booster']);
        assert_same(2, $quantities['Spirulina Capsule']);
        assert_same(1, $quantities['Serpentina']);
        assert_same(2, $quantities['Kojic Soap']);

        /* Package B bundles the service product. */
        $bContents = array_column(Package::contents((int) $b['id']), 'quantity', 'name');
        assert_same(1, $bContents['Colonics Session']);
    },

    'P3-T1 levelsMap batches the ladder for a page' => function (): void {
        $ids = array_map(
            static fn (array $row): int => (int) $row['id'],
            Package::all()
        );

        $map = Package::levelsMap($ids);

        assert_count(2, $map);
        foreach ($ids as $id) {
            assert_count(9, $map[$id]);
        }

        $a = Package::findBySlug('package-a');
        $b = Package::findBySlug('package-b');
        assert_not_null($a);
        assert_not_null($b);
        assert_same(100.0, $map[(int) $a['id']][2]);
        assert_same(120.0, $map[(int) $b['id']][2], 'the batch map keeps the Package B premium');

        assert_same([], Package::levelsMap([]));
    },

    'P3-T1 contentsMap joins product details' => function (): void {
        $a = Package::findBySlug('package-a');
        assert_not_null($a);

        $map = Package::contentsMap([(int) $a['id']]);

        assert_count(1, $map);
        $rows   = array_column($map[(int) $a['id']], null, 'name');
        $coffee = $rows['Coffee'];
        assert_true(isset($coffee['quantity'], $coffee['status']));
        assert_same('inactive', $coffee['status'], 'a delisted product stays linked to its package');
        assert_same('active', $rows['Immune Booster']['status']);
    },

    'P3-T1 stats count packages by status' => function (): void {
        $stats = Package::stats();

        assert_same(2, $stats['total']);
        assert_same(2, $stats['active']);
        assert_same(0, $stats['inactive']);
    },

    'P3-T1 the admin list filters by search and status' => function (): void {
        $all = Package::adminList([], new Paginator(2, 20, 1));
        assert_count(2, $all);

        $search = Package::adminList(['q' => 'package-b'], new Paginator(1, 20, 1));
        assert_count(1, $search);
        assert_same('Package B', $search[0]['name']);

        assert_same(2, Package::countAdmin([]));
        assert_same(0, Package::countAdmin(['q' => 'nope']));
    },

    /* ---------- Create / update ------------------------------------ */

    'P3-T1 creating a package writes the ladder and contents' => function () use ($packageData, $nineLevels, $activeId, $immuneId): void {
        $contents = Package::normalizeContents([
            ['product_id' => $activeId(), 'quantity' => 2],
            ['product_id' => $immuneId(), 'quantity' => 1],
        ]);
        assert_same([], $contents['errors']);
        assert_count(2, $contents['rows']);

        $id = Package::save($packageData(['name' => 'Created Package']), $nineLevels(), $contents['rows']);
        $package = Package::find($id);

        assert_not_null($package);
        assert_same('created-package', $package['slug']);
        assert_same('1000.00', $package['price']);
        assert_same(9, count(Package::levels($id)));
        assert_same(100.0, Package::levels($id)[2]);
        assert_count(2, Package::contents($id));
    },

    'P3-T2 editing a level persists and keeps the rest' => function () use ($packageData, $nineLevels): void {
        $a = Package::findBySlug('package-a');
        assert_not_null($a);
        $id = (int) $a['id'];

        $levels = Package::levels($id);
        $levels[3] = 50.0;

        Package::save($packageData([
            'name'                  => (string) $a['name'],
            'price'                 => (string) $a['price'],
            'product_value'         => (string) $a['product_value'],
            'direct_referral_bonus' => (string) $a['direct_referral_bonus'],
            'sort_order'            => (string) $a['sort_order'],
        ]), $levels, []);

        $saved = Package::levels($id);
        assert_same(50.0, $saved[3], 'level 3 keeps the edited amount');
        assert_same(100.0, $saved[2]);
        assert_same(5.0, $saved[10]);
        assert_count(9, $saved);
    },

    'P3-T5 level 1 is the direct bonus and never stored as a level row' => function () use ($packageData): void {
        $id = Package::save($packageData([
            'name'                  => 'Level One Probe',
            'direct_referral_bonus' => '750.00',
        ]), [], []);

        $stmt = db()->prepare('SELECT COUNT(*) FROM package_levels WHERE package_id = ? AND level = 1');
        $stmt->execute([$id]);
        assert_same(0, (int) $stmt->fetchColumn(), 'level 1 must not be stored in package_levels');

        $stmt = db()->prepare('SELECT COUNT(*) FROM package_levels WHERE package_id = ?');
        $stmt->execute([$id]);
        assert_same(9, (int) $stmt->fetchColumn(), 'the ladder holds levels 2–10 only');

        $ladder = PackageService::ladder(
            ['direct_referral_bonus' => '750.00'],
            Package::levels($id)
        );

        assert_count(10, $ladder);
        assert_same(750.0, $ladder[1]['amount']);
        assert_true($ladder[1]['read_only']);
        assert_same('Direct referral', $ladder[1]['label']);
    },

    'P3-T1 slugs stay unique across packages' => function () use ($packageData): void {
        $first  = Package::save($packageData(['name' => 'Twin Package', 'price' => '10.00']), [], []);
        $second = Package::save($packageData(['name' => 'Twin Package', 'price' => '20.00']), [], []);

        assert_same('twin-package', Package::find($first)['slug']);
        assert_same('twin-package-2', Package::find($second)['slug']);
    },

    'P3-T3 invalid package fields are rejected' => function (): void {
        $errors = Package::validate([
            'name'                  => 'X',
            'price'                 => '0',
            'direct_referral_bonus' => '-5',
            'product_value'         => 'abc',
            'status'                => 'bogus',
        ]);

        assert_true(isset($errors['name']), 'short name must fail');
        assert_true(isset($errors['price']), 'zero price must fail');
        assert_true(isset($errors['direct_referral_bonus']), 'negative bonus must fail');
        assert_true(isset($errors['product_value']), 'non-numeric product value must fail');
        assert_true(isset($errors['status']), 'unknown status must fail');
    },

    'P3-T3 level amounts reject negatives, 3 decimals and over the cap' => function (): void {
        $negative = Package::validateLevels([2 => '-5']);
        assert_true(isset($negative['level_2']));

        $decimals = Package::validateLevels([3 => '1.234']);
        assert_true(isset($decimals['level_3']));

        $tooLarge = Package::validateLevels([4 => '1000000.01']);
        assert_true(isset($tooLarge['level_4']));

        $notNumeric = Package::validateLevels([5 => 'lots']);
        assert_true(isset($notNumeric['level_5']));

        assert_same([], Package::validateLevels([2 => '', 3 => '0', 4 => '1000000']));
    },

    'P3-T3 a failed save writes nothing' => function () use ($packageData, $nineLevels): void {
        /* The harness opens a transaction per case; this case needs its own
         * so Package::save() owns the transaction it rolls back. */
        if (db()->inTransaction()) {
            db()->commit();
        }

        $before = (int) db()->query('SELECT COUNT(*) FROM packages')->fetchColumn();

        assert_throws(
            static fn () => Package::save(
                $packageData(['name' => 'Rollback Probe']),
                $nineLevels(),
                [['product_id' => 999999, 'quantity' => 1]]   // FK violation
            ),
            PDOException::class
        );

        $after = (int) db()->query('SELECT COUNT(*) FROM packages')->fetchColumn();
        assert_same($before, $after, 'the failed package insert must be rolled back');

        $stmt = db()->prepare('SELECT COUNT(*) FROM packages WHERE name = ?');
        $stmt->execute(['Rollback Probe']);
        assert_same(0, (int) $stmt->fetchColumn());

        $orphanLevels = db()->query(
            'SELECT COUNT(*) FROM package_levels pl
              LEFT JOIN packages p ON p.id = pl.package_id
             WHERE p.id IS NULL'
        )->fetchColumn();
        assert_same(0, (int) $orphanLevels, 'no orphan ladder rows after a rollback');
    },

    /* ---------- Contents (P3-T4) ----------------------------------- */

    'P3-T4 blank rows are dropped and duplicates merged' => function () use ($activeId): void {
        $result = Package::normalizeContents([
            ['product_id' => $activeId(), 'quantity' => 2],
            ['product_id' => 0, 'quantity' => 1],
            ['product_id' => $activeId(), 'quantity' => 3],
        ]);

        assert_same([], $result['errors']);
        assert_count(1, $result['rows']);
        assert_same($activeId(), $result['rows'][0]['product_id']);
        assert_same(5, $result['rows'][0]['quantity']);
    },

    'P3-T4 inactive products cannot be added to contents' => function () use ($packageData): void {
        $productId = Product::save([
            'name'   => 'Retired Product',
            'price'  => '10.00',
            'stock'  => '1',
            'status' => 'inactive',
        ]);

        $result = Package::normalizeContents([['product_id' => $productId, 'quantity' => 1]]);

        assert_true(isset($result['errors']['contents']));
        assert_contains('inactive', $result['errors']['contents']);
        assert_same([], $result['rows']);
    },

    'P3-T4 an already-linked inactive product may stay in its package' => function (): void {
        $coffee = Product::findBySlug('coffee');
        $a      = Package::findBySlug('package-a');
        assert_not_null($coffee);
        assert_not_null($a);

        Product::setStatus((int) $coffee['id'], 'inactive');

        try {
            $result = Package::normalizeContents(
                [['product_id' => (int) $coffee['id'], 'quantity' => 1]],
                (int) $a['id']
            );

            assert_same([], $result['errors']);
            assert_count(1, $result['rows']);
        } finally {
            Product::setStatus((int) $coffee['id'], 'active');
        }
    },

    'P3-T4 content quantities must be between 1 and 1000' => function () use ($activeId): void {
        $zero = Package::normalizeContents([['product_id' => $activeId(), 'quantity' => 0]]);
        assert_true(isset($zero['errors']['contents']));

        $tooMany = Package::normalizeContents([['product_id' => $activeId(), 'quantity' => 1001]]);
        assert_true(isset($tooMany['errors']['contents']));
    },

    'P3-T4 content options are the active catalogue plus linked products' => function (): void {
        $options = PackageService::contentOptions();

        $names = array_column($options, 'name');
        assert_true(in_array('Immune Booster', $names, true));
        assert_false(in_array('Coffee', $names, true), 'an inactive product is not in the plain catalogue');
        assert_false(in_array('Retired Product', $names, true));

        $linked = PackageService::contentOptions((int) (Package::findBySlug('package-a')['id'] ?? 0));
        assert_true($linked !== []);
        assert_true(
            in_array('Coffee', array_column($linked, 'name'), true),
            'a linked inactive product stays selectable in its package'
        );
    },

    /* ---------- Status + public cards (P3-T6) ---------------------- */

    'P3-T6 setStatus toggles packages and refuses unknown statuses' => function (): void {
        $a = Package::findBySlug('package-a');
        assert_not_null($a);

        assert_true(Package::setStatus((int) $a['id'], 'inactive'));
        assert_same('inactive', Package::find((int) $a['id'])['status']);

        assert_true(Package::setStatus((int) $a['id'], 'active'));
        assert_same('active', Package::find((int) $a['id'])['status']);

        assert_throws(static fn () => Package::setStatus((int) $a['id'], 'archived'), InvalidArgumentException::class);
        assert_false(Package::setStatus(999999, 'active'));
    },

    'P3-T6 deactivated packages disappear from the public cards' => function (): void {
        $b = Package::findBySlug('package-b');
        assert_not_null($b);

        Package::setStatus((int) $b['id'], 'inactive');

        $cards = PackageService::publicCards();

        assert_count(1, $cards);
        assert_same('Package A', $cards[0]['name']);
        assert_count(1, Package::all(true));
    },

    /* ---------- Upline Support (Phase 30B) ------------------------- */

    'P30B seeded packages carry the default Upline Support columns and ladder' => function (): void {
        foreach (['package-a', 'package-b'] as $slug) {
            $package = Package::findBySlug($slug);
            assert_not_null($package);

            assert_same(0, (int) $package['upline_support_enabled'], $slug . ' switch is off');
            assert_same(3, (int) $package['upline_support_levels'], $slug . ' levels default to 3');
            assert_same(3, (int) $package['upline_support_min_directs'], $slug . ' directs default to 3');

            $levels = Package::uplineSupportLevels((int) $package['id']);
            assert_count(10, $levels);
            assert_same(10.0, $levels[1]);
            assert_same(5.0, $levels[2]);
            assert_same(2.0, $levels[3]);
            for ($level = 4; $level <= 10; $level++) {
                assert_same(0.0, $levels[$level], $slug . ' level ' . $level . ' starts at zero');
            }
        }
    },

    'P30B uplineSupportLevels zero-fills a package with no ladder rows' => function () use ($packageData): void {
        $id = Package::save($packageData(['name' => 'Upline Zero Fill']), [], []);

        assert_same(10, (int) db()->query(
            'SELECT COUNT(*) FROM package_upline_support_levels WHERE package_id = ' . $id
        )->fetchColumn(), 'a new package gets the ten default levels');

        db()->prepare('DELETE FROM package_upline_support_levels WHERE package_id = ?')->execute([$id]);

        $levels = Package::uplineSupportLevels($id);
        assert_count(10, $levels);
        foreach ($levels as $level => $percent) {
            assert_same(0.0, $percent, 'missing row level ' . $level . ' reads as zero');
        }

        assert_same(0.0, Package::uplineSupportLevels(999999)[1] ?? null, 'unknown package also zero-fills');
    },

    'P30B a new package defaults to off / 3 / 3 and the 10-5-2 ladder' => function () use ($packageData): void {
        $id = Package::save($packageData(['name' => 'Upline Defaults']), [], []);
        $package = Package::find($id);

        assert_not_null($package);
        assert_same(0, (int) $package['upline_support_enabled']);
        assert_same(3, (int) $package['upline_support_levels']);
        assert_same(3, (int) $package['upline_support_min_directs']);

        $levels = Package::uplineSupportLevels($id);
        assert_same(10.0, $levels[1]);
        assert_same(5.0, $levels[2]);
        assert_same(2.0, $levels[3]);
        assert_same(0.0, $levels[4]);
        assert_same(0.0, $levels[10]);
    },

    'P30B validateUplineSupport accepts the default ladder and blank rates' => function (): void {
        $defaults = [
            'upline_support_enabled'     => '0',
            'upline_support_levels'      => '3',
            'upline_support_min_directs' => '3',
        ];
        $rates = [1 => '10', 2 => '5', 3 => '2', 4 => '0'];

        assert_same([], Package::validateUplineSupport($defaults, $rates));
        assert_same([], Package::validateUplineSupport($defaults, []), 'blank rates mean zero');
        assert_same([], Package::validateUplineSupport($defaults, [1 => '', 2 => '', 3 => '']));
        assert_same([], Package::validateUplineSupport(array_merge($defaults, ['upline_support_levels' => '1']), [1 => '100']));
        assert_same([], Package::validateUplineSupport(array_merge($defaults, ['upline_support_levels' => '10', 'upline_support_min_directs' => '0']), [1 => '10.000', 10 => '0.000']));

        /* Switch on with a positive used rate is accepted. */
        assert_same([], Package::validateUplineSupport(array_merge($defaults, ['upline_support_enabled' => '1']), $rates));

        /* Rates above the used levels are stored but ignored for the cap. */
        assert_same([], Package::validateUplineSupport(
            array_merge($defaults, ['upline_support_enabled' => '1']),
            [1 => '60', 2 => '0', 3 => '0', 4 => '80', 5 => '90']
        ), 'rates above the levels used do not count toward the sum');
    },

    'P30B validateUplineSupport rejects out-of-range values and bad precision' => function (): void {
        $base = [
            'upline_support_enabled'     => '0',
            'upline_support_levels'      => '3',
            'upline_support_min_directs' => '3',
        ];

        assert_true(isset(Package::validateUplineSupport(array_merge($base, ['upline_support_enabled' => '2']))['upline_support_enabled']));
        assert_true(isset(Package::validateUplineSupport(array_merge($base, ['upline_support_levels' => '0']))['upline_support_levels']));
        assert_true(isset(Package::validateUplineSupport(array_merge($base, ['upline_support_levels' => '11']))['upline_support_levels']));
        assert_true(isset(Package::validateUplineSupport(array_merge($base, ['upline_support_min_directs' => '-1']))['upline_support_min_directs']));
        assert_true(isset(Package::validateUplineSupport(array_merge($base, ['upline_support_min_directs' => '101']))['upline_support_min_directs']));

        assert_true(isset(Package::validateUplineSupport($base, [1 => '-1'])['upline_support_percent_1']));
        assert_true(isset(Package::validateUplineSupport($base, [1 => '100.001'])['upline_support_percent_1']));
        assert_true(isset(Package::validateUplineSupport($base, [1 => '5.0001'])['upline_support_percent_1']));
        assert_true(isset(Package::validateUplineSupport($base, [1 => 'abc'])['upline_support_percent_1']));
        assert_true(isset(Package::validateUplineSupport($base, [10 => '101'])['upline_support_percent_10']), 'levels above the used ones still check the range');

        assert_same([], Package::validateUplineSupport($base, [1 => '100.000', 2 => '0.000']), '100 is the rate ceiling');
    },

    'P30B validateUplineSupport enforces the 100% sum cap and the switch-on rule' => function (): void {
        $base = [
            'upline_support_enabled'     => '0',
            'upline_support_levels'      => '3',
            'upline_support_min_directs' => '3',
        ];

        $tooMuch = Package::validateUplineSupport($base, [1 => '50', 2 => '30', 3 => '20.001']);
        assert_true(isset($tooMuch['upline_support_sum']), 'a sum above 100% is refused');
        assert_contains('100%', $tooMuch['upline_support_sum']);

        assert_same([], Package::validateUplineSupport($base, [1 => '50', 2 => '30', 3 => '20']), 'exactly 100% is allowed');

        /* Above the used levels does not count toward the cap. */
        assert_same([], Package::validateUplineSupport(array_merge($base, ['upline_support_levels' => '2']), [1 => '60', 2 => '40', 3 => '90']));

        $zero = Package::validateUplineSupport(array_merge($base, ['upline_support_enabled' => '1']), [1 => '0', 2 => '0', 3 => '0']);
        assert_true(isset($zero['upline_support_percent']), 'switch on with no active rate is refused');

        $onlyAbove = Package::validateUplineSupport(array_merge($base, ['upline_support_enabled' => '1']), [1 => '0', 2 => '0', 3 => '0', 4 => '50']);
        assert_true(isset($onlyAbove['upline_support_percent']), 'a rate above the levels used does not satisfy switch on');

        assert_same([], Package::validateUplineSupport($base, [1 => '0', 2 => '0', 3 => '0']), 'switch off with zero rates is valid');
    },

    'P30B Package::save upserts the Upline Support columns and ten ladder rows' => function () use ($packageData): void {
        $id = Package::save($packageData([
            'name'                       => 'Upline Save Probe',
            'upline_support_enabled'     => '1',
            'upline_support_levels'      => '5',
            'upline_support_min_directs' => '2',
            'upline_support_percent'     => [
                1 => '12.500', 2 => '6.250', 3 => '3.125', 4 => '1', 5 => '0.500',
                6 => '0', 7 => '0', 8 => '0', 9 => '0', 10 => '0',
            ],
        ]), [], []);

        $package = Package::find($id);
        assert_not_null($package);
        assert_same(1, (int) $package['upline_support_enabled']);
        assert_same(5, (int) $package['upline_support_levels']);
        assert_same(2, (int) $package['upline_support_min_directs']);

        $levels = Package::uplineSupportLevels($id);
        assert_count(10, $levels);
        assert_same(12.5, $levels[1]);
        assert_same(6.25, $levels[2]);
        assert_same(3.125, $levels[3]);
        assert_same(1.0, $levels[4]);
        assert_same(0.5, $levels[5]);
        assert_same(0.0, $levels[10]);

        Package::save($packageData([
            'name'                       => 'Upline Save Probe',
            'upline_support_enabled'     => '0',
            'upline_support_levels'      => '1',
            'upline_support_min_directs' => '0',
            'upline_support_percent'     => [1 => '7.500'],
        ]), [], [], $id);

        $updated = Package::find($id);
        assert_same(0, (int) $updated['upline_support_enabled']);
        assert_same(1, (int) $updated['upline_support_levels']);
        assert_same(0, (int) $updated['upline_support_min_directs']);

        $levels = Package::uplineSupportLevels($id);
        assert_count(10, $levels);
        assert_same(7.5, $levels[1]);
        assert_same(0.0, $levels[2], 'blank ladder rows are cleared to zero');
        assert_same(10, (int) db()->query(
            'SELECT COUNT(*) FROM package_upline_support_levels WHERE package_id = ' . $id
        )->fetchColumn(), 'still exactly ten rows after the update');
    },

    /* ---------- Service composition -------------------------------- */

    'P3-T8 public cards expose the ladder, totals and contents' => function (): void {
        $cards = PackageService::publicCards();
        assert_count(2, $cards);

        $a = $cards[0];
        assert_same('Package A', $a['name']);
        assert_count(10, $a['ladder']);
        assert_same(10, $a['funded_levels']);
        assert_same(500.0, $a['ladder'][1]['amount']);
        assert_same(765.0, $a['ladder_total']);   // 500 + 250 across levels 2–10
        assert_count(5, $a['contents']);
    },

    'P3-T8 levelsFromInput normalises the posted matrix' => function (): void {
        $levels = PackageService::levelsFromInput([2 => '100', 3 => '', 4 => ' 5.50 ', 11 => '999']);

        assert_count(9, $levels);
        assert_same('100', $levels[2]);
        assert_same('', $levels[3]);
        assert_same('5.50', $levels[4]);
        assert_true(!array_key_exists(11, $levels));
    },

    'P3-T8 contentsFromInput zips the repeater arrays' => function (): void {
        $rows = PackageService::contentsFromInput([5, 7, ''], [2, 1]);

        assert_count(3, $rows);
        assert_same(['product_id' => 5, 'quantity' => 2], $rows[0]);
        assert_same(['product_id' => 7, 'quantity' => 1], $rows[1]);
        assert_same(['product_id' => '', 'quantity' => 0], $rows[2]);
    },
];
