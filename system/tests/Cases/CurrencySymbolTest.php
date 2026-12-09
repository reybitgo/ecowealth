<?php
declare(strict_types=1);

/* ==============================================================
 *  CurrencySymbolTest — the model must not use PHP's own constant
 *
 *  Linux builds predefine CURRENCY_SYMBOL as an integer
 *  nl_langinfo() selector (262145 on the host where the bug
 *  appeared). The app keeps its display symbol in
 *  ECO_CURRENCY_SYMBOL; these cases pin that separation, the
 *  formatter and the package form that used to 500 halfway through.
 * ============================================================== */

return [
    'money() formats with the app symbol, not PHP\'s integer CURRENCY_SYMBOL' => function (): void {
        assert_true(is_int(CURRENCY_SYMBOL), 'PHP\'s constant is an integer selector');
        assert_same('₱', ECO_CURRENCY_SYMBOL, 'the app owns a separate string');
        assert_same('₱1,234.50', money(1234.5));
        assert_same('+₱1,234.50', money(1234.5, true));
        assert_same('-₱10.00', money(-10));
        assert_same('₱0.00', money(null));
        assert_same('1234.50', money_amount(1234.5));
    },

    'e() accepts a non-string value instead of throwing' => function (): void {
        assert_same('262145', e(262145));
        assert_same('1.5', e(1.5));
        assert_same('', e(null));
    },

    'the package form prints the peso prefix and renders past level 2' => function (): void {
        $levels = [];

        for ($level = Package::LEVEL_MIN; $level <= Package::LEVEL_MAX; $level++) {
            $levels[$level] = '5.00';
        }

        $html = View::capture('admin/packages/form', [
            'package'         => ['id' => 203, 'slug' => 'package-a'],
            'current'         => [
                'name'                  => 'Package A',
                'price'                 => '4498.00',
                'product_value'         => '4750.00',
                'direct_referral_bonus' => '500.00',
                'sort_order'            => '10',
                'status'                => 'active',
                'indirect_enabled'      => '1',
            ],
            'levels'          => $levels,
            'contents'        => [],
            'content_options' => [],
        ]);

        assert_contains('₱500.00', $html, 'level 1 shows the peso amount');
        assert_contains('name="levels[2]"', $html, 'the ladder renders past level 1');
        assert_contains('name="levels[10]"', $html, 'the ladder reaches level 10');
        assert_contains('>₱</span>', $html, 'the input prefixes show the peso sign');
        assert_not_contains('262145', $html, 'PHP\'s selector never reaches the page');
    },
];
