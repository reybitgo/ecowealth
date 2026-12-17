<?php
declare(strict_types=1);

/* ==============================================================
 *  PackageViewTest — admin and member package pages
 *  (plan §7 Phase 3, tests P3-T5 / P3-T8 / P3-T7 rendering side)
 * ============================================================== */

/**
 * Render a page through View::page() and return the HTML.
 *
 * @param array<string, mixed> $data
 */
$render = static function (string $layout, string $template, array $data = []): string {
    ob_start();

    try {
        View::page($layout, $template, $data);
    } finally {
        $html = (string) ob_get_clean();
    }

    return $html;
};

return [
    'P3-T8 the packages page lists both packages with prices and bonuses' => function () use ($render): void {
        test_signed_in_as(test_user('packages_member'));

        $html = $render('member', 'shop/packages', [
            'packages' => PackageService::publicCards(),
        ]);

        assert_contains('Associate packages', $html);
        assert_contains('Package A', $html);
        assert_contains('Package B', $html);
        assert_contains(money(4498), $html);
        assert_contains(money(6998), $html);
        assert_contains(money(500), $html);
        assert_contains('Direct referral (level 1)', $html);
        assert_contains('10 of 10 levels pay', $html);
        assert_contains('Colonics Session', $html);

        /* Phase 9 made activation live on /membership. */
        assert_contains('Activate from Membership', $html);
        assert_contains(url('membership'), $html);
    },

    'P3-T8 the packages page shows the full ladder on demand' => function () use ($render): void {
        test_signed_in_as(test_user('packages_member'));

        $html = $render('member', 'shop/packages', ['packages' => PackageService::publicCards()]);

        assert_contains('Level 2', $html);
        assert_contains('Level 10', $html);
        assert_contains('stored on the package', $html);
        assert_contains(money(100), $html);
    },

    'P3-T8 an empty catalogue shows the empty state' => function () use ($render): void {
        test_signed_in_as(test_user('packages_member'));

        $html = $render('member', 'shop/packages', ['packages' => []]);

        assert_contains('No packages are available yet', $html);
        assert_not_contains('Package A', $html);
    },

    'P3-T8 package text is escaped' => function () use ($render): void {
        test_signed_in_as(test_user('packages_member'));

        $card = [
            'id'                    => 1,
            'name'                  => '<script>alert(1)</script>',
            'description'           => '<b>bold</b>',
            'perks'                 => '<img src=x onerror=alert(2)>',
            'price'                 => '10.00',
            'product_value'         => '12.00',
            'direct_referral_bonus' => '1.00',
            'ladder'                => PackageService::ladder(['direct_referral_bonus' => '1.00'], []),
            'ladder_total'          => 1.0,
            'funded_levels'         => 1,
            'contents'              => [],
            'status'                => 'active',
        ];

        $html = $render('member', 'shop/packages', ['packages' => [$card]]);

        assert_not_contains('<script>alert(1)</script>', $html);
        assert_not_contains('<img src=x onerror=alert(2)>', $html);
        assert_contains('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    },

    'P3-T1 the admin list renders packages with their ladder summary' => function () use ($render): void {
        test_signed_in_as(test_user('packages_admin', 'admin'));

        $package = Package::findBySlug('package-a');
        $id      = (int) $package['id'];

        $html = $render('admin', 'admin/packages/index', [
            'packages' => [$package],
            'pager'    => new Paginator(1, 20, 1),
            'filters'  => ['q' => '', 'status' => ''],
            'stats'    => ['total' => 1, 'active' => 1, 'inactive' => 0],
            'levels'   => [$id => Package::levels($id)],
            'contents' => [$id => Package::contents($id)],
            'page_css' => ['assets/vendor/libs/sweetalert2/sweetalert2.css'],
            'page_js'  => [
                'assets/vendor/libs/sweetalert2/sweetalert2.js',
                'assets/js/app-confirm.js',
            ],
        ]);

        assert_contains('Associate packages', $html);
        assert_contains('Package A', $html);
        assert_contains(money(4498), $html);
        assert_contains(money(500), $html);
        assert_contains('9 paying levels', $html);
        assert_contains(url('admin/packages/' . $id . '/edit'), $html);
        assert_contains(url('admin/packages/' . $id . '/status'), $html);
        assert_contains('data-confirm-title="Disable this package?"', $html, 'the toggle asks before hiding it');
    },

    'P3-T5 the admin form renders 9 editable levels and a read-only level 1' => function () use ($render): void {
        test_signed_in_as(test_user('packages_admin', 'admin'));

        $html = $render('admin', 'admin/packages/form', [
            'package'         => null,
            'current'         => [
                'name' => '', 'price' => '4498.00', 'product_value' => '4750.00',
                'direct_referral_bonus' => '500.00', 'description' => '', 'perks' => '',
                'status' => 'active', 'sort_order' => '0', 'indirect_enabled' => '1', 'image' => null,
            ],
            'levels'          => [2 => '100.00', 3 => '', 4 => '', 5 => '', 6 => '', 7 => '', 8 => '', 9 => '', 10 => ''],
            'contents'        => [['product_id' => 0, 'quantity' => 1]],
            'content_options' => PackageService::contentOptions(),
        ]);

        assert_contains('Referral ladder', $html);
        assert_contains('Level 1 — Direct referral', $html);
        assert_not_contains('name="levels[1]"', $html, 'level 1 is not an editable input');
        assert_same(9, substr_count($html, 'name="levels['), 'levels 2–10 each get an input');

        assert_contains('name="levels[2]"', $html);
        assert_contains('value="100.00"', $html);
        assert_contains('name="direct_referral_bonus"', $html);
        assert_contains('Package contents', $html);
        assert_contains('name="content_product_id[]"', $html);
        assert_contains('name="content_quantity[]"', $html);
        assert_contains('Add product', $html);
        assert_contains('Pay the 2–10 unilevel ladder', $html);
    },

    'P30B the Upline Support card is hidden while the global switch is off' => function () use ($render): void {
        test_signed_in_as(test_user('packages_admin', 'admin'));

        $html = $render('admin', 'admin/packages/form', [
            'package'         => null,
            'current'         => [
                'name' => '', 'price' => '4498.00', 'product_value' => '4750.00',
                'direct_referral_bonus' => '500.00', 'description' => '', 'perks' => '',
                'status' => 'active', 'sort_order' => '0', 'indirect_enabled' => '1', 'image' => null,
                'upline_support_enabled' => '0', 'upline_support_levels' => '3', 'upline_support_min_directs' => '3',
            ],
            'levels'          => [2 => '100.00', 3 => '', 4 => '', 5 => '', 6 => '', 7 => '', 8 => '', 9 => '', 10 => ''],
            'contents'        => [['product_id' => 0, 'quantity' => 1]],
            'content_options' => PackageService::contentOptions(),
        ]);

        assert_not_contains('Upline Support', $html);
        assert_not_contains('name="upline_support_enabled"', $html);
        assert_not_contains('name="upline_support_levels"', $html);
        assert_not_contains('name="upline_support_min_directs"', $html);
        assert_not_contains('name="upline_support_percent[', $html);
    },

    'P30B the Upline Support card renders the defaults when the global switch is on' => function () use ($render): void {
        test_signed_in_as(test_user('packages_admin', 'admin'));
        setting_set('upline_support_enabled', '1');
        setting_cache_clear();

        $rates = [];
        foreach (Package::defaultUplineSupportLevels() as $level => $percent) {
            $rates[$level] = number_format($percent, 3, '.', '');
        }

        $html = $render('admin', 'admin/packages/form', [
            'package'         => null,
            'current'         => [
                'name' => '', 'price' => '4498.00', 'product_value' => '4750.00',
                'direct_referral_bonus' => '500.00', 'description' => '', 'perks' => '',
                'status' => 'active', 'sort_order' => '0', 'indirect_enabled' => '1', 'image' => null,
                'upline_support_enabled' => '0', 'upline_support_levels' => '3', 'upline_support_min_directs' => '3',
            ],
            'levels'              => [2 => '100.00', 3 => '', 4 => '', 5 => '', 6 => '', 7 => '', 8 => '', 9 => '', 10 => ''],
            'contents'            => [['product_id' => 0, 'quantity' => 1]],
            'content_options'     => PackageService::contentOptions(),
            'upline_support_percent' => $rates,
        ]);

        assert_contains('Upline Support', $html);
        assert_contains('Upline Support enabled', $html);
        assert_contains('name="upline_support_enabled"', $html);
        assert_contains('name="upline_support_levels"', $html);
        assert_contains('name="upline_support_min_directs"', $html);
        assert_contains('A downline needs at least this many active direct members to receive a share. 0 disables this filter. Recommended: 3.', $html);
        assert_contains('The sum of the used levels must be 100% or less.', $html);

        preg_match('/<input\\b(?=[^>]*type="checkbox")(?=[^>]*name="upline_support_enabled")[^>]*>/', $html, $switch);
        assert_true($switch !== [], 'the package switch renders');
        assert_not_contains('checked', $switch[0], 'the package switch ships off');

        preg_match('/<input\\b[^>]*name="upline_support_levels"[^>]*>/', $html, $levelsInput);
        assert_true($levelsInput !== [], 'the levels input renders');
        assert_contains('value="3"', $levelsInput[0]);
        assert_contains('min="1"', $levelsInput[0]);
        assert_contains('max="10"', $levelsInput[0]);

        preg_match('/<input\\b[^>]*name="upline_support_min_directs"[^>]*>/', $html, $directsInput);
        assert_true($directsInput !== [], 'the directs input renders');
        assert_contains('value="3"', $directsInput[0]);
        assert_contains('min="0"', $directsInput[0]);
        assert_contains('max="100"', $directsInput[0]);

        assert_same(10, substr_count($html, 'name="upline_support_percent['), 'ten rate inputs');
        foreach ([1 => '10.000', 2 => '5.000', 3 => '2.000', 4 => '0.000', 10 => '0.000'] as $level => $value) {
            assert_contains('name="upline_support_percent[' . $level . ']"', $html);
            assert_contains('value="' . $value . '"', $html);
        }
        assert_contains('step="0.001"', $html);
    },

    'P30B the Upline Support card keeps posted values and shows validation errors' => function () use ($render): void {
        test_signed_in_as(test_user('packages_admin', 'admin'));
        setting_set('upline_support_enabled', '1');
        setting_cache_clear();

        errors_set([
            'upline_support_sum'        => 'The sum of the rates for the used levels cannot exceed 100% (currently 110.000%).',
            'upline_support_percent_2'  => 'Upline Support level 2 rate (%) must be at most 100.',
        ]);

        $rates = [1 => '60.000', 2 => '50.000'];
        for ($level = 3; $level <= 10; $level++) {
            $rates[$level] = '0.000';
        }

        $html = $render('admin', 'admin/packages/form', [
            'package'         => null,
            'current'         => [
                'name' => '', 'price' => '4498.00', 'product_value' => '4750.00',
                'direct_referral_bonus' => '500.00', 'description' => '', 'perks' => '',
                'status' => 'active', 'sort_order' => '0', 'indirect_enabled' => '1', 'image' => null,
                'upline_support_enabled' => '1', 'upline_support_levels' => '3', 'upline_support_min_directs' => '3',
            ],
            'levels'              => [2 => '100.00', 3 => '', 4 => '', 5 => '', 6 => '', 7 => '', 8 => '', 9 => '', 10 => ''],
            'contents'            => [['product_id' => 0, 'quantity' => 1]],
            'content_options'     => PackageService::contentOptions(),
            'upline_support_percent' => $rates,
        ]);

        assert_contains('The sum of the rates for the used levels cannot exceed 100% (currently 110.000%).', $html);
        assert_contains('Upline Support level 2 rate (%) must be at most 100.', $html);
        assert_contains('value="60.000"', $html, 'the posted level 1 rate is kept');
        assert_contains('value="50.000"', $html, 'the posted level 2 rate is kept');
        assert_contains('is-invalid', $html);
        assert_contains('checked', $html, 'the posted package switch stays on');
    },

    'P30B a package with no ladder rows renders zero rates, not the defaults' => function () use ($render): void {
        test_signed_in_as(test_user('packages_admin', 'admin'));
        setting_set('upline_support_enabled', '1');
        setting_cache_clear();

        $rates = array_fill(1, 10, '0.000');

        $html = $render('admin', 'admin/packages/form', [
            'package'         => null,
            'current'         => [
                'name' => 'Cleared Ladder', 'price' => '1000.00', 'product_value' => '1200.00',
                'direct_referral_bonus' => '100.00', 'description' => '', 'perks' => '',
                'status' => 'active', 'sort_order' => '0', 'indirect_enabled' => '1', 'image' => null,
                'upline_support_enabled' => '0', 'upline_support_levels' => '3', 'upline_support_min_directs' => '3',
            ],
            'levels'              => [2 => '', 3 => '', 4 => '', 5 => '', 6 => '', 7 => '', 8 => '', 9 => '', 10 => ''],
            'contents'            => [['product_id' => 0, 'quantity' => 1]],
            'content_options'     => PackageService::contentOptions(),
            'upline_support_percent' => $rates,
        ]);

        assert_contains('value="0.000"', $html);
        assert_not_contains('value="10.000"', $html, 'the form does not silently restore 10/5/2');
        assert_not_contains('value="5.000"', $html);
    },

    'P3-T2 the admin form shows validation errors and posted values' => function () use ($render): void {
        test_signed_in_as(test_user('packages_admin', 'admin'));

        errors_set([
            'name'      => 'Package name is required.',
            'level_3'   => 'Level 3 must be at least 0.',
            'contents'  => 'Only active products can be added.',
        ]);
        old_payload_set([
            'input'    => ['name' => '', 'price' => '10.00', 'product_value' => '', 'direct_referral_bonus' => '1.00', 'sort_order' => '0', 'status' => 'active', 'indirect_enabled' => '0'],
            'levels'   => [2 => '', 3 => '-5', 4 => '', 5 => '', 6 => '', 7 => '', 8 => '', 9 => '', 10 => ''],
            'contents' => [],
        ]);

        $payload = old_payload();

        $html = $render('admin', 'admin/packages/form', [
            'package'         => null,
            'current'         => $payload['input'],
            'levels'          => $payload['levels'],
            'contents'        => $payload['contents'],
            'content_options' => PackageService::contentOptions(),
        ]);

        assert_contains('Please fix the highlighted field', $html);
        assert_contains('Package name is required.', $html);
        assert_contains('Level 3 must be at least 0.', $html);
        assert_contains('Only active products can be added.', $html);
        assert_contains('value="-5"', $html, 'the posted level value is kept');
        assert_contains('value="10.00"', $html, 'the posted price is kept');
    },
];
