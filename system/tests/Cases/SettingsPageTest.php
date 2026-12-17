<?php
declare(strict_types=1);

/* ==============================================================
 *  SettingsPageTest — one independent form per settings card
 *  (plan §7 Phase 7/8, §9.5; supports P7-T4 and P8-T16)
 *
 *  Every card on /admin/settings posts its own `section` and its own
 *  Save settings button. The controller must only validate, write and
 *  audit that card's keys, so this file checks both the rendered
 *  structure and the section catalogue behind the save.
 * ============================================================== */

/**
 * Render the settings page with the data AdminSettingsController::index()
 * builds and return the HTML.
 *
 * @param array<string, mixed> $overrides
 */
$render = static function (array $overrides = []): string {
    $data = array_merge([
        'page_title'        => 'Settings',
        'current_nav'       => 'admin.settings',
        'page_css'          => ['assets/css/orders.css'],
        'settings'          => setting_all(),
        'harvest_go_live'   => (new AdminSettingsController())->harvestGoLiveContext(),
    ], (new AdminSettingsController())->settingsContext(), [
        'shop_enabled'      => true,
        'expiry_enabled'    => true,
        'autocomplete_enabled' => true,
        'maintenance_mode'  => false,
        'manual_open'       => true,
    ], $overrides);

    ob_start();

    try {
        View::page('admin', 'admin/settings/index', $data);
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }

    return (string) ob_get_clean();
};

/** The markup of one form (there are no nested forms on the page). */
$form = static function (string $html, string $id): string {
    $pattern = '/<form\b[^>]*\bid="' . preg_quote($id, '/') . '"[^>]*>(.*?)<\/form>/s';

    return preg_match($pattern, $html, $m) === 1 ? $m[0] : '';
};

/** Call a private static method on the settings controller. */
$sectionMethod = static function (string $method, string $section): array {
    $reflection = new ReflectionMethod(AdminSettingsController::class, $method);
    $reflection->setAccessible(true);

    return $reflection->invoke(null, $section);
};

return [
    /* ---------- The rendered page --------------------------------- */

    'P7-T4 each settings card has its own form and Save settings button' => function () use ($render, $form): void {
        test_signed_in_as(test_user('st_admin', 'admin'));

        $html = $render();

        $cards = [
            'settings-general'    => 'general',
            'settings-shop'       => 'shop',
            'settings-accounts'   => 'accounts',
            'settings-payouts'    => 'payouts',
            'settings-windows'    => 'windows',
            'settings-fulfilment' => 'fulfilment',
            'settings-commissions' => 'commissions',
            'settings-commissions-repeat' => 'commissions-repeat',
            'settings-commissions-royalty' => 'commissions-royalty',
            'settings-commissions-team-harvest' => 'commissions-team-harvest',
            'settings-commissions-general-harvest' => 'commissions-general-harvest',
            'settings-commissions-product-binary' => 'commissions-product-binary',
            'settings-commissions-package-binary' => 'commissions-package-binary',
            'settings-transfers'  => 'transfers',
        ];

        foreach ($cards as $id => $section) {
            $scope = $form($html, $id);

            assert_true($scope !== '', $id . ' form must render');
            assert_contains('name="section" value="' . $section . '"', $scope);
            assert_contains('name="_csrf"', $scope);
            assert_same(1, substr_count($scope, 'Save settings'), $id . ' has exactly one save button');
            assert_contains('action="' . url('admin/settings') . '"', $scope);
        }

        assert_same(14, substr_count($html, 'Save settings'), 'one save button per card');
        assert_same(14, substr_count($html, 'name="section"'), 'one section marker per form');

        /* Screen-reader labels distinguish the fourteen buttons. */
        assert_contains('aria-label="Save general settings"', $html);
        assert_contains('aria-label="Save shop settings"', $html);
        assert_contains('aria-label="Save receiving accounts"', $html);
        assert_contains('aria-label="Save payout methods"', $html);
        assert_contains('aria-label="Save payment windows"', $html);
        assert_contains('aria-label="Save fulfilment and invoice settings"', $html);
        assert_contains('aria-label="Save commission settings"', $html);
        assert_contains('aria-label="Save repeat-purchase bonus settings"', $html);
        assert_contains('aria-label="Save royalty bonus settings"', $html);
        assert_contains('aria-label="Save team harvest settings"', $html);
        assert_contains('aria-label="Save general harvest settings"', $html);
        assert_contains('aria-label="Save product binary settings"', $html);
        assert_contains('aria-label="Save package binary settings"', $html);
        assert_contains('aria-label="Save transfer settings"', $html);
    },

    'UX-06 the settings cards never show build-phase numbers' => function () use ($render): void {
        test_signed_in_as(test_user('st_admin', 'admin'));

        $html = $render();

        /* Scan the text an administrator actually reads: comments and
           script/style bodies are developer-facing and out of scope. */
        $markup = preg_replace('/<!--.*?-->/s', '', $html);
        $markup = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $markup);
        $visible = strip_tags((string) $markup);

        preg_match_all('/\bPhase\s*\d[0-9A-Za-z]*/i', $visible, $matches);

        assert_same([], $matches[0], 'no build-phase numbers reach the settings UI');
    },

    'P7-T4 a card only contains its own fields' => function () use ($render, $form): void {
        test_signed_in_as(test_user('st_admin', 'admin'));

        $html = $render();

        $shop       = $form($html, 'settings-shop');
        $accounts   = $form($html, 'settings-accounts');
        $payouts    = $form($html, 'settings-payouts');
        $windows    = $form($html, 'settings-windows');
        $fulfilment = $form($html, 'settings-fulfilment');
        $general    = $form($html, 'settings-general');
        $commissions = $form($html, 'settings-commissions');
        $repeat      = $form($html, 'settings-commissions-repeat');
        $royalty     = $form($html, 'settings-commissions-royalty');
        $teamHarvest = $form($html, 'settings-commissions-team-harvest');
        $generalHarvest = $form($html, 'settings-commissions-general-harvest');
        $productBinary  = $form($html, 'settings-commissions-product-binary');
        $packageBinary  = $form($html, 'settings-commissions-package-binary');
        $transfers  = $form($html, 'settings-transfers');

        /* Phase 15 cards: identity, commission switches and transfer rules. */
        assert_contains('name="site_name"', $general);
        assert_contains('name="site_tagline"', $general);
        assert_contains('name="maintenance_mode"', $general);
        assert_not_contains('name="shop_enabled"', $general);
        assert_not_contains('name="commission_direct_enabled"', $general);

        assert_contains('name="commission_indirect_max_levels"', $commissions);
        assert_contains('name="commission_direct_enabled"', $commissions);
        assert_contains('name="commission_indirect_enabled"', $commissions);
        assert_contains('name="upline_support_enabled"', $commissions);
        assert_contains('name="commission_requires_active_sponsor"', $commissions);
        assert_contains('name="free_registration_enabled"', $commissions);
        assert_not_contains('name="unilevel_max_levels"', $commissions, 'the repeat-purchase card owns that number');
        assert_not_contains('name="royalty_enabled"', $commissions);
        assert_not_contains('name="team_harvest_enabled"', $commissions);
        assert_not_contains('name="general_harvest_enabled"', $commissions);
        assert_not_contains('name="binary_enabled"', $commissions);
        assert_not_contains('name="package_binary_enabled"', $commissions);
        assert_not_contains('name="ewallet_transfer_fee"', $commissions);
        assert_not_contains('name="site_name"', $commissions);

        /* Each commission card owns one block, and only that block. */
        assert_contains('Repeat-purchase bonus', $repeat);
        assert_contains('name="unilevel_max_levels"', $repeat);
        assert_contains('name="unilevel_enabled"', $repeat);
        assert_not_contains('name="commission_indirect_max_levels"', $repeat);
        assert_not_contains('name="royalty_enabled"', $repeat);

        assert_contains('Royalty bonus', $royalty);
        assert_contains('name="royalty_enabled"', $royalty);
        assert_contains('name="royalty_pay_enabled"', $royalty);
        assert_contains('name="royalty_supervisor_quota"', $royalty);
        assert_not_contains('name="royalty_ledger_since"', $royalty);
        assert_not_contains('name="team_harvest_enabled"', $royalty);

        assert_contains('Team Harvest bonus', $teamHarvest);
        assert_contains('name="team_harvest_enabled"', $teamHarvest);
        assert_contains('name="team_harvest_qualify_directs"', $teamHarvest);
        assert_contains('name="team_harvest_max_levels"', $teamHarvest);
        assert_contains('name="team_harvest_amounts[1]"', $teamHarvest);
        assert_contains('data-team-harvest-table', $teamHarvest);
        assert_not_contains('name="team_harvest_ledger_since"', $teamHarvest);
        assert_not_contains('name="general_harvest_enabled"', $teamHarvest);

        assert_contains('General Harvest bonus', $generalHarvest);
        assert_contains('name="general_harvest_enabled"', $generalHarvest);
        assert_contains('name="general_harvest_max_levels"', $generalHarvest);
        assert_contains('name="general_harvest_amounts[1]"', $generalHarvest);
        assert_contains('data-general-harvest-table', $generalHarvest);
        assert_contains('data-general-harvest-state="unarmed"', $generalHarvest);
        assert_not_contains('name="general_harvest_arm', $generalHarvest);
        assert_not_contains('name="binary_enabled"', $generalHarvest);

        assert_contains('Product binary', $productBinary);
        assert_contains('name="binary_enabled"', $productBinary);
        assert_contains('name="binary_pair_points"', $productBinary);
        assert_not_contains('name="binary_ledger_since"', $productBinary);
        assert_not_contains('name="package_binary_enabled"', $productBinary);

        assert_contains('Package binary', $packageBinary);
        assert_contains('name="package_binary_enabled"', $packageBinary);
        assert_contains('name="package_binary_requires_package"', $packageBinary);
        assert_not_contains('name="package_binary_ledger_since"', $packageBinary);
        assert_not_contains('name="binary_enabled"', $packageBinary);

        assert_contains('name="ewallet_transfer_fee"', $transfers);
        assert_contains('name="ewallet_min_transfer"', $transfers);
        assert_contains('name="ewallet_transfer_daily_limit"', $transfers);
        assert_contains('name="ewallet_transfer_weekly_limit"', $transfers);
        assert_not_contains('name="commission_direct_enabled"', $transfers);
        assert_not_contains('name="min_payout"', $transfers);

        assert_contains('name="shop_enabled"', $shop);
        assert_contains('name="shop_cancel_enabled"', $shop);
        assert_contains('Enable Cancel of Order', $shop);
        assert_not_contains('name="payment_gcash_number"', $shop);
        assert_not_contains('name="seller_name"', $shop);

        assert_contains('name="payment_gcash_number"', $accounts);
        assert_contains('name="payment_bank_account_number"', $accounts);
        assert_not_contains('name="shop_payment_deadline_hours"', $accounts);
        assert_not_contains('name="seller_name"', $accounts);
        assert_not_contains('name="min_payout"', $accounts);

        /* The payout card owns the withdrawal rules, not the receiving
         * accounts or the shop windows. */
        assert_contains('name="min_payout"', $payouts);
        assert_contains('name="usdt_rate"', $payouts);
        assert_contains('name="payout_gcash_enabled"', $payouts);
        assert_contains('name="service_fee_gcash"', $payouts);
        assert_contains('name="payout_usdt_trc20_enabled"', $payouts);
        assert_contains('name="service_fee_usdt_trc20"', $payouts);
        assert_contains('name="usdt_trc20_gas_fee"', $payouts);
        assert_contains('name="usdt_bep20_gas_fee"', $payouts);
        assert_not_contains('name="payment_gcash_number"', $payouts);
        assert_not_contains('name="shop_payment_deadline_hours"', $payouts);
        assert_not_contains('name="seller_name"', $payouts);

        assert_contains('name="shop_payment_deadline_hours"', $windows);
        assert_contains('name="shop_correction_window_hours"', $windows);
        assert_contains('name="shop_expiry_enabled"', $windows);
        assert_not_contains('name="seller_name"', $windows);
        assert_not_contains('name="shop_autocomplete_days"', $windows);
        assert_not_contains('name="usdt_rate"', $windows);

        assert_contains('name="seller_name"', $fulfilment);
        assert_contains('name="seller_address"', $fulfilment);
        assert_contains('name="shop_autocomplete_days"', $fulfilment);
        assert_contains('name="shop_autocomplete_enabled"', $fulfilment);
        assert_not_contains('name="payment_gcash_number"', $fulfilment);
        assert_not_contains('name="shop_expiry_enabled"', $fulfilment);
    },

    'P7-T4 errors and typed values stay inside their own card' => function () use ($render, $form): void {
        test_signed_in_as(test_user('st_admin', 'admin'));

        errors_set([
            'shop_payment_deadline_hours' => 'Payment window (hours) must be at least 1.',
            'shop_autocomplete_days'      => 'Auto-complete delivered orders after (days) must be at least 1.',
        ]);
        old_set([
            'shop_payment_deadline_hours' => '0',
            'shop_autocomplete_days'      => '0',
        ]);

        $html    = $render();
        $windows = $form($html, 'settings-windows');
        $fulfil  = $form($html, 'settings-fulfilment');

        assert_contains('must be at least 1', $windows);
        assert_contains('value="0"', $windows);
        assert_not_contains('Auto-complete delivered orders after', $windows);
        assert_not_contains('value="Typed Seller"', $windows);

        assert_contains('Auto-complete delivered orders after', $fulfil);
        assert_contains('value="0"', $fulfil);
        assert_not_contains('Payment window (hours) must be at least 1.', $fulfil);

        /* A seller error does not leak into the accounts card. */
        errors_set(['seller_name' => 'Registered business name is required.']);
        old_set(['seller_name' => 'Typed Seller']);

        $second      = $render();
        $fulfilment2 = $form($second, 'settings-fulfilment');
        $accounts    = $form($second, 'settings-accounts');

        assert_contains('value="Typed Seller"', $fulfilment2);
        assert_contains('Registered business name is required.', $fulfilment2);
        assert_not_contains('Typed Seller', $accounts);
    },

    'P7-T4 the legacy all-in-one form is gone' => function () use ($render): void {
        test_signed_in_as(test_user('st_admin', 'admin'));

        $html = $render();

        assert_not_contains('class="row g-6 settings-form"', $html, 'no form wraps the whole grid');
        assert_same(14, preg_match_all('/<form\b[^>]*class="[^"]*settings-form/', $html), 'fourteen card forms');
    },

    'P30B the Commissions card renders Upline Support after indirect and off by default' => function () use ($render, $form): void {
        test_signed_in_as(test_user('p30b_card_admin', 'admin'));

        $html        = $render();
        $commissions = $form($html, 'settings-commissions');

        assert_contains('Upline Support', $commissions);
        assert_contains('Company-funded support paid to eligible downlines', $commissions);
        assert_contains('Set the ladder on each package.', $commissions);
        assert_contains('Upline Support pays eligible', $commissions, 'the card intro mentions Upline Support');

        $indirect = strpos($commissions, 'name="commission_indirect_enabled"');
        $upline   = strpos($commissions, 'name="upline_support_enabled"');
        $sponsor  = strpos($commissions, 'name="commission_requires_active_sponsor"');

        assert_true($indirect !== false && $upline !== false && $sponsor !== false, 'the three toggles render');
        assert_true($indirect < $upline && $upline < $sponsor, 'Upline Support sits after indirect and before the sponsor rule');

        preg_match('/<input\\b[^>]*name="upline_support_enabled"[^>]*>/', $commissions, $input);
        assert_true($input !== [], 'the Upline Support switch renders');
        assert_not_contains('checked', $input[0], 'the switch ships off');
        assert_same('0', setting('upline_support_enabled'));
    },

    'P30B saving the Commissions card turns Upline Support on and off' => function () use ($render, $form): void {
        $admin = test_user('p30b_save_admin', 'admin');
        test_signed_in_as($admin);

        $keys = [
            'commission_indirect_max_levels'      => setting('commission_indirect_max_levels'),
            'commission_direct_enabled'           => setting('commission_direct_enabled'),
            'commission_indirect_enabled'         => setting('commission_indirect_enabled'),
            'commission_requires_active_sponsor'  => setting('commission_requires_active_sponsor'),
            'commission_compression'              => setting('commission_compression'),
            'free_registration_enabled'           => setting('free_registration_enabled'),
        ];

        $controller = new AdminSettingsController();

        $on = $controller->applySection('commissions', $keys + ['upline_support_enabled' => '1']);
        assert_same([], $on['errors'], 'the toggle saves');
        assert_same('1', setting('upline_support_enabled'));
        assert_same('0', $on['changes']['upline_support_enabled']['from']);
        assert_same('1', $on['changes']['upline_support_enabled']['to']);

        $html        = $render();
        $commissions = $form($html, 'settings-commissions');
        preg_match('/<input\\b[^>]*name="upline_support_enabled"[^>]*>/', $commissions, $input);
        assert_true($input !== [], 'the switch renders after the save');
        assert_contains('checked', $input[0], 'the saved switch renders checked');

        $off = $controller->applySection('commissions', $keys);
        assert_same([], $off['errors'], 'the switch saves off');
        assert_same('0', setting('upline_support_enabled'));
    },

    'the settings page has a section menu for every card' => function () use ($render): void {
        test_signed_in_as(test_user('st_admin', 'admin'));

        $html = $render();

        assert_contains('data-settings-tabs', $html);
        assert_contains('aria-label="Settings sections"', $html);

        preg_match('/<nav\b[^>]*data-settings-tabs[^>]*>(.*?)<\/nav>/s', $html, $menu);
        $menu = $menu[1] ?? '';

        assert_true($menu !== '', 'the section menu must render');
        assert_same(16, substr_count($menu, 'data-settings-tab="'), 'one tab per settings card');

        $tabs = [
            'settings-general'     => 'General',
            'settings-shop'        => 'Shop',
            'settings-accounts'    => 'Accounts',
            'settings-payouts'     => 'Payouts',
            'settings-windows'     => 'Windows',
            'settings-fulfilment'  => 'Fulfilment',
            'settings-commissions' => 'Commissions',
            'settings-commissions-repeat' => 'Repeat-purchase bonus',
            'settings-commissions-royalty' => 'Royalty bonus',
            'settings-month-close' => 'Month close',
            'settings-commissions-team-harvest' => 'Team Harvest bonus',
            'settings-commissions-general-harvest' => 'General Harvest bonus',
            'harvest-go-live' => 'Harvest go-live',
            'settings-commissions-product-binary' => 'Product binary',
            'settings-commissions-package-binary' => 'Package binary',
            'settings-transfers'   => 'Transfers',
        ];

        foreach ($tabs as $id => $label) {
            assert_contains('href="#' . $id . '"', $menu, $id . ' tab target');
            assert_contains('data-settings-tab="' . $id . '"', $menu, $id . ' tab hook');
            assert_contains($label, $menu, $id . ' tab label');
            assert_contains('id="' . $id . '"', $html, $id . ' card must exist');
        }

        /* The Commissions entry is a drop-down holding its nine cards. */
        assert_contains('data-settings-dropdown', $menu, 'the Commissions tab is a drop-down');
        assert_contains('data-settings-group-toggle="settings-commissions"', $menu);
        assert_contains('Commissions', $menu);

        /* The Harvest go-live entry sits before Product binary. */
        assert_true(
            strpos($menu, 'data-settings-tab="harvest-go-live"') < strpos($menu, 'data-settings-tab="settings-commissions-product-binary"'),
            'Harvest go-live comes before Product binary in the Commissions menu'
        );

        assert_true(
            strpos($html, 'data-settings-tabs') < strpos($html, 'id="settings-general"'),
            'the menu sits above the first card'
        );

        /* The menu is statically rendered, so it survives a live refresh
         * and never becomes a held form body. */
        assert_not_contains('data-live-hold', $menu);
    },

    'the settings cards keep a gap when they follow one another' => function () use ($render): void {
        test_signed_in_as(test_user('st_admin', 'admin'));

        $html = $render();

        preg_match('/<form\b[^>]*\bid="settings-fulfilment"[^>]*>/s', $html, $form);
        $fulfilment = $form[0] ?? '';

        assert_true($fulfilment !== '', 'the fulfilment card must render');
        assert_contains('mb-6', $fulfilment, 'Fulfilment & invoices keeps a gap before Commissions');
        assert_contains('card', $fulfilment);
    },

    'the shop card renders Enable Cancel of Order off by default and on when enabled' => function () use ($render, $form): void {
        test_signed_in_as(test_user('st_admin', 'admin'));

        assert_same('0', setting('shop_cancel_enabled'), 'the seed ships the switch off');
        assert_false(Order::cancelEnabled());

        $html = $render();
        $shop = $form($html, 'settings-shop');

        assert_contains('name="shop_cancel_enabled"', $shop);
        assert_contains('Enable Cancel of Order', $shop);
        assert_contains('Off by default', $shop);

        preg_match('/<input\b[^>]*name="shop_cancel_enabled"[^>]*>/', $shop, $input);
        assert_true($input !== [], 'the switch renders');
        assert_not_contains('checked', $input[0], 'the default is unchecked');

        test_enable_order_cancel();
        assert_true(Order::cancelEnabled());

        $html = $render();
        $shop = $form($html, 'settings-shop');

        preg_match('/<input\b[^>]*name="shop_cancel_enabled"[^>]*>/', $shop, $input);
        assert_true($input !== [], 'the switch renders after the save');
        assert_contains('checked', $input[0], 'an enabled switch renders checked');
    },

    /* ---------- The section catalogue behind the save ------------- */

    'P7-T4 the field catalog is partitioned by section' => function () use ($sectionMethod): void {
        $accounts   = $sectionMethod('sectionKeys', 'accounts');
        $payouts    = $sectionMethod('sectionKeys', 'payouts');
        $windows    = $sectionMethod('sectionKeys', 'windows');
        $fulfilment = $sectionMethod('sectionKeys', 'fulfilment');
        $shop       = $sectionMethod('sectionKeys', 'shop');
        $general    = $sectionMethod('sectionKeys', 'general');
        $commissions = $sectionMethod('sectionKeys', 'commissions');
        $repeat      = $sectionMethod('sectionKeys', 'commissions-repeat');
        $royalty     = $sectionMethod('sectionKeys', 'commissions-royalty');
        $teamHarvest = $sectionMethod('sectionKeys', 'commissions-team-harvest');
        $generalHarvest = $sectionMethod('sectionKeys', 'commissions-general-harvest');
        $productBinary  = $sectionMethod('sectionKeys', 'commissions-product-binary');
        $packageBinary  = $sectionMethod('sectionKeys', 'commissions-package-binary');
        $transfers  = $sectionMethod('sectionKeys', 'transfers');

        assert_same(['site_name', 'site_tagline'], $general);
        assert_same(['commission_indirect_max_levels'], $commissions, 'the main card owns the referral depth only');
        assert_same(
            ['unilevel_max_levels', 'unilevel_active_threshold', 'unilevel_hold_days'],
            $repeat,
            'the repeat-purchase card owns its three numbers'
        );
        assert_same(
            [
                'royalty_leader_directs',
                'royalty_supervisor_leaders',
                'royalty_manager_supervisors',
                'royalty_director_managers',
                'royalty_supervisor_quota',
                'royalty_manager_quota',
                'royalty_director_quota',
                'royalty_supervisor_group_pct',
                'royalty_supervisor_personal_pct',
                'royalty_manager_group_pct',
                'royalty_manager_personal_pct',
                'royalty_director_group_pct',
                'royalty_director_personal_pct',
            ],
            $royalty,
            'the Royalty card owns the thirteen ladder values'
        );
        assert_same(
            [
                'team_harvest_qualify_directs',
                'team_harvest_max_levels',
                'team_harvest_amounts.1',
                'team_harvest_amounts.2',
                'team_harvest_amounts.3',
                'team_harvest_amounts.4',
                'team_harvest_amounts.5',
                'team_harvest_amounts.6',
                'team_harvest_amounts.7',
                'team_harvest_amounts.8',
                'team_harvest_amounts.9',
                'team_harvest_amounts.10',
            ],
            $teamHarvest,
            'the Team Harvest card owns its two knobs and ten amounts'
        );
        assert_same(
            [
                'general_harvest_max_levels',
                'general_harvest_amounts.1',
                'general_harvest_amounts.2',
                'general_harvest_amounts.3',
                'general_harvest_amounts.4',
                'general_harvest_amounts.5',
                'general_harvest_amounts.6',
                'general_harvest_amounts.7',
                'general_harvest_amounts.8',
                'general_harvest_amounts.9',
                'general_harvest_amounts.10',
            ],
            $generalHarvest,
            'the General Harvest card owns its depth and ten amounts'
        );
        assert_same(
            [
                'binary_self_pct',
                'binary_pair_points',
                'binary_pair_pct',
                'binary_daily_pair_cap',
                'binary_hold_days',
            ],
            $productBinary,
            'the Product binary card owns its five knobs'
        );
        assert_same([], $packageBinary, 'the Package binary card has switches only');
        assert_same(
            [
                'ewallet_transfer_fee',
                'ewallet_min_transfer',
                'ewallet_transfer_daily_limit',
                'ewallet_transfer_weekly_limit',
            ],
            $transfers
        );
        assert_same([], array_intersect($general, $commissions), 'no identity key in commissions');
        assert_same([], array_intersect($commissions, $transfers), 'no commission key in transfers');
        assert_same([], array_intersect($commissions, $repeat), 'the referral depth is not a repeat-purchase key');
        assert_same([], array_intersect($repeat, $royalty), 'no repeat-purchase key in Royalty');
        assert_same([], array_intersect($royalty, $teamHarvest), 'no Royalty key in Team Harvest');
        assert_same([], array_intersect($teamHarvest, $generalHarvest), 'the two ladders never share a key');
        assert_same([], array_intersect($generalHarvest, $productBinary), 'no General Harvest key in Product binary');
        assert_same([], array_intersect($productBinary, $packageBinary), 'the two binaries never share a key');
        assert_same([], array_intersect($transfers, $payouts), 'the transfer card owns no payout key');

        assert_same([], $shop, 'the shop card carries only its switch');
        assert_true(in_array('payment_gcash_number', $accounts, true));
        assert_true(in_array('payment_bank_account_number', $accounts, true));
        assert_same([], array_intersect($accounts, $windows), 'no window key in accounts');
        assert_same([], array_intersect($accounts, $fulfilment), 'no seller key in accounts');
        assert_same([], array_intersect($accounts, $payouts), 'no payout key in accounts');

        assert_same(
            [
                'min_payout',
                'usdt_rate',
                'service_fee_gcash',
                'service_fee_maya',
                'service_fee_usdt_trc20',
                'usdt_trc20_gas_fee',
                'service_fee_usdt_bep20',
                'usdt_bep20_gas_fee',
            ],
            $payouts,
            'the payout card owns the floor, every fee, and both USDT gas fees'
        );
        assert_same([], array_intersect($payouts, $windows), 'no window key in payouts');
        assert_same([], array_intersect($payouts, $fulfilment), 'no seller key in payouts');

        assert_same(
            ['shop_payment_deadline_hours', 'shop_correction_window_hours', 'shop_max_proof_attempts'],
            $windows
        );
        assert_same([], array_intersect($windows, $fulfilment), 'no seller key in windows');

        assert_true(in_array('seller_name', $fulfilment, true));
        assert_true(in_array('seller_address', $fulfilment, true));
        assert_true(in_array('shop_autocomplete_days', $fulfilment, true));
        assert_same([], array_intersect($fulfilment, $accounts), 'no account key in fulfilment');

        assert_same([], $sectionMethod('sectionKeys', 'nope'));
        assert_same([], $sectionMethod('sectionToggles', 'nope'));
    },

    'P7-T4 each section validates and saves only its own keys' => function () use ($sectionMethod): void {
        assert_same(['shop_enabled', 'shop_cancel_enabled'], $sectionMethod('sectionToggles', 'shop'));
        assert_same(
            [
                'payout_gcash_enabled',
                'payout_maya_enabled',
                'payout_usdt_trc20_enabled',
                'payout_usdt_bep20_enabled',
            ],
            $sectionMethod('sectionToggles', 'payouts'),
            'one switch per payout channel'
        );
        assert_same(['shop_expiry_enabled'], $sectionMethod('sectionToggles', 'windows'));
        assert_same(['shop_autocomplete_enabled'], $sectionMethod('sectionToggles', 'fulfilment'));
        assert_same([], $sectionMethod('sectionToggles', 'accounts'));
        assert_same(['maintenance_mode'], $sectionMethod('sectionToggles', 'general'));
        assert_same(
            [
                'commission_direct_enabled',
                'commission_indirect_enabled',
                'upline_support_enabled',
                'commission_requires_active_sponsor',
                'commission_compression',
                'free_registration_enabled',
            ],
            $sectionMethod('sectionToggles', 'commissions'),
            'the main card owns the six referral switches'
        );
        assert_same(
            [
                'unilevel_enabled',
                'unilevel_requires_active_upline',
                'unilevel_release_enabled',
            ],
            $sectionMethod('sectionToggles', 'commissions-repeat')
        );
        assert_same(
            ['royalty_enabled', 'royalty_pay_enabled'],
            $sectionMethod('sectionToggles', 'commissions-royalty')
        );
        assert_same(['team_harvest_enabled'], $sectionMethod('sectionToggles', 'commissions-team-harvest'));
        assert_same(['general_harvest_enabled'], $sectionMethod('sectionToggles', 'commissions-general-harvest'));
        assert_same(
            ['binary_enabled', 'binary_requires_active', 'binary_release_enabled', 'binary_reversal_enabled'],
            $sectionMethod('sectionToggles', 'commissions-product-binary')
        );
        assert_same(
            ['package_binary_enabled', 'package_binary_requires_package'],
            $sectionMethod('sectionToggles', 'commissions-package-binary')
        );
        assert_same([], $sectionMethod('sectionToggles', 'transfers'));

        $shopRules = $sectionMethod('sectionRules', 'shop');
        assert_same(['shop_enabled', 'shop_cancel_enabled'], array_keys($shopRules));

        $accountRules = $sectionMethod('sectionRules', 'accounts');
        assert_same(
            array_values(array_diff($sectionMethod('sectionKeys', 'accounts'), [])),
            array_keys($accountRules),
            'every account field is validated and nothing else'
        );
        assert_false(array_key_exists('shop_payment_deadline_hours', $accountRules));

        $windowRules = $sectionMethod('sectionRules', 'windows');
        assert_same(
            [
                'shop_expiry_enabled',
                'shop_payment_deadline_hours',
                'shop_correction_window_hours',
                'shop_max_proof_attempts',
            ],
            array_keys($windowRules),
            'the windows card validates its fields plus its switch'
        );

        $fulfilmentRules = $sectionMethod('sectionRules', 'fulfilment');
        assert_true(array_key_exists('seller_name', $fulfilmentRules));
        assert_true(array_key_exists('shop_autocomplete_days', $fulfilmentRules));
        assert_true(array_key_exists('shop_autocomplete_enabled', $fulfilmentRules));
        assert_false(array_key_exists('payment_gcash_number', $fulfilmentRules));
        assert_false(array_key_exists('shop_payment_deadline_hours', $fulfilmentRules));

        /* The payout card validates its own keys only, with the money and
         * precision rules the columns store. */
        $payoutRules = $sectionMethod('sectionRules', 'payouts');
        assert_same('required|in:0,1', $payoutRules['payout_usdt_trc20_enabled'] ?? '');
        assert_contains('gte:0', $payoutRules['min_payout'] ?? '');
        assert_contains('decimal:2', $payoutRules['min_payout'] ?? '');
        assert_contains('decimal:4', $payoutRules['usdt_rate'] ?? '');
        assert_contains('lte:100', $payoutRules['service_fee_usdt_trc20'] ?? '');
        assert_contains('decimal:4', $payoutRules['usdt_trc20_gas_fee'] ?? '');
        assert_false(array_key_exists('payment_gcash_number', $payoutRules));
        assert_false(array_key_exists('shop_enabled', $payoutRules));
        assert_false(array_key_exists('seller_name', $payoutRules));
        assert_same([], array_diff(array_keys($payoutRules), array_merge(
            $sectionMethod('sectionKeys', 'payouts'),
            $sectionMethod('sectionToggles', 'payouts')
        )), 'the payout card validates nothing it does not own');

        /* Labels follow the same partition, so messages name the right field. */
        $labels = $sectionMethod('sectionLabels', 'fulfilment');
        assert_same('Invoice Registered business name', $labels['seller_name'] ?? '');
        assert_same('Automatic completion', $labels['shop_autocomplete_enabled'] ?? '');
        assert_false(array_key_exists('payment_gcash_number', $labels));

        $payoutLabels = $sectionMethod('sectionLabels', 'payouts');
        assert_same('Minimum payout', $payoutLabels['min_payout'] ?? '');
        assert_same('USDT rate', $payoutLabels['usdt_rate'] ?? '');
        assert_same('USDT (TRC20) payouts', $payoutLabels['payout_usdt_trc20_enabled'] ?? '');
        assert_same('USDT (TRC20) service fee (%)', $payoutLabels['service_fee_usdt_trc20'] ?? '');
        assert_same('USDT (BEP20) network fee (USDT)', $payoutLabels['usdt_bep20_gas_fee'] ?? '');
        assert_false(array_key_exists('seller_name', $payoutLabels));

        /* The Phase 15 cards validate only their own keys. */
        $generalRules = $sectionMethod('sectionRules', 'general');
        assert_same(
            ['maintenance_mode', 'site_name', 'site_tagline'],
            array_keys($generalRules),
            'identity fields plus the maintenance switch'
        );
        assert_contains('required', $generalRules['site_name'] ?? '');
        assert_same('required|in:0,1', $generalRules['maintenance_mode'] ?? '');

        $commissionRules = $sectionMethod('sectionRules', 'commissions');
        assert_contains('gte:2', $commissionRules['commission_indirect_max_levels'] ?? '');
        assert_contains('lte:10', $commissionRules['commission_indirect_max_levels'] ?? '');
        assert_same('required|in:0,1', $commissionRules['commission_direct_enabled'] ?? '');
        assert_false(array_key_exists('ewallet_transfer_fee', $commissionRules));
        assert_false(array_key_exists('royalty_leader_directs', $commissionRules), 'Royalty has its own card');

        /* The Royalty card validates the thirteen ladder values and its two
         * switches; the baseline is never a field. */
        $royaltyRules = $sectionMethod('sectionRules', 'commissions-royalty');
        assert_contains('gte:1', $royaltyRules['royalty_leader_directs'] ?? '');
        assert_contains('lte:1000', $royaltyRules['royalty_leader_directs'] ?? '');
        assert_contains('decimal:2', $royaltyRules['royalty_supervisor_quota'] ?? '');
        assert_contains('decimal:3', $royaltyRules['royalty_director_personal_pct'] ?? '');
        assert_same('required|in:0,1', $royaltyRules['royalty_enabled'] ?? '');
        assert_same('required|in:0,1', $royaltyRules['royalty_pay_enabled'] ?? '');
        assert_false(array_key_exists('royalty_ledger_since', $royaltyRules), 'the baseline is never validated');

        $repeatRules = $sectionMethod('sectionRules', 'commissions-repeat');
        assert_contains('gte:1', $repeatRules['unilevel_max_levels'] ?? '');
        assert_contains('lte:10', $repeatRules['unilevel_max_levels'] ?? '');
        assert_false(array_key_exists('commission_indirect_max_levels', $repeatRules));

        /* The Team Harvest card: two small integers, ten money amounts and
         * one switch; the seed's baseline is never a field. */
        $teamRules = $sectionMethod('sectionRules', 'commissions-team-harvest');
        assert_same('required|integer|gte:1|lte:10', $teamRules['team_harvest_qualify_directs'] ?? '');
        assert_same('required|integer|gte:1|lte:10', $teamRules['team_harvest_max_levels'] ?? '');
        assert_same(TeamHarvestLevel::AMOUNT_RULE, $teamRules['team_harvest_amounts.1'] ?? '');
        assert_same(TeamHarvestLevel::AMOUNT_RULE, $teamRules['team_harvest_amounts.10'] ?? '');
        assert_same('required|in:0,1', $teamRules['team_harvest_enabled'] ?? '');
        assert_false(array_key_exists('team_harvest_ledger_since', $teamRules));

        $generalHarvestRules = $sectionMethod('sectionRules', 'commissions-general-harvest');
        assert_same('required|integer|gte:1|lte:10', $generalHarvestRules['general_harvest_max_levels'] ?? '');
        assert_same(GeneralHarvestLevel::AMOUNT_RULE, $generalHarvestRules['general_harvest_amounts.1'] ?? '');
        assert_same('required|in:0,1', $generalHarvestRules['general_harvest_enabled'] ?? '');

        $binaryRules = $sectionMethod('sectionRules', 'commissions-product-binary');
        assert_same('required|in:0,1', $binaryRules['binary_enabled'] ?? '');
        assert_false(array_key_exists('binary_ledger_since', $binaryRules));

        $packageBinaryRules = $sectionMethod('sectionRules', 'commissions-package-binary');
        assert_same('required|in:0,1', $packageBinaryRules['package_binary_enabled'] ?? '');
        assert_same('required|in:0,1', $packageBinaryRules['package_binary_requires_package'] ?? '');

        $commissionLabels = $sectionMethod('sectionLabels', 'commissions-team-harvest');
        assert_same('Level 3 amount', $commissionLabels['team_harvest_amounts.3'] ?? '');
        assert_same('Direct members needed to qualify', $commissionLabels['team_harvest_qualify_directs'] ?? '');
        assert_same('Enable the Team Harvest bonus', $commissionLabels['team_harvest_enabled'] ?? '');

        $transferRules = $sectionMethod('sectionRules', 'transfers');
        foreach (['ewallet_transfer_fee', 'ewallet_min_transfer', 'ewallet_transfer_daily_limit', 'ewallet_transfer_weekly_limit'] as $key) {
            assert_contains('decimal:2', $transferRules[$key] ?? '', $key . ' keeps the column precision');
            assert_contains('gte:0', $transferRules[$key] ?? '', $key . ' cannot go negative');
        }
        assert_false(array_key_exists('commission_direct_enabled', $transferRules));

        $generalLabels = $sectionMethod('sectionLabels', 'general');
        assert_same('Site name', $generalLabels['site_name'] ?? '');
        assert_same('Maintenance mode', $generalLabels['maintenance_mode'] ?? '');

        $transferLabels = $sectionMethod('sectionLabels', 'transfers');
        assert_same('Transfer fee', $transferLabels['ewallet_transfer_fee'] ?? '');
        assert_same('Daily limit', $transferLabels['ewallet_transfer_daily_limit'] ?? '');
    },
];
