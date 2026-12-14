<?php
declare(strict_types=1);

/* ==============================================================
 *  MonthCloseSettingsTest — the manual month close (plan §12)
 *
 *  Proves the shared-hosting path for the two monthly jobs:
 *
 *    route     POST /admin/settings/month-close is registered for an
 *              admin and listed in the route inventory;
 *    card      one own form, one CSRF field, one button, no `section`
 *              field, both Royalty switches, both last log lines;
 *    feed      the card is a live fragment, so a refresh keeps it;
 *    locked    a held unilevel lock makes the press a no-op;
 *    run       the unilevel months close before Royalty, both log
 *              lines say `trigger=admin`, and the flash names both;
 *    repeat    a second press closes nothing and says so.
 *
 *  The POST action itself ends in redirect(), so the cases drive the
 *  same service and the same pure flash helper the controller calls;
 *  the smoke suite covers the HTTP round trip.
 * ============================================================== */

/** Render the whole settings page with the data index() builds. */
$renderPage = static function (): string {
    $controller = new AdminSettingsController();

    $data = $controller->settingsContext() + [
        'harvest_go_live'      => ['available' => false],
        'page_title'           => 'Settings',
        'current_nav'          => 'admin.settings',
        'page_css'             => ['assets/css/orders.css'],
        'page_js'              => [],
        'live'                 => Live::meta('admin.settings', 'page'),
        'shop_enabled'         => true,
        'expiry_enabled'       => true,
        'autocomplete_enabled' => true,
        'maintenance_mode'     => false,
        'manual_open'          => true,
    ];

    ob_start();

    try {
        View::page('admin', 'admin/settings/index', $data);
    } finally {
        $html = (string) ob_get_clean();
    }

    return $html;
};

/** Set the two baselines for one case and restore them afterwards. */
$withBaselines = static function (string $since, callable $case): void {
    $beforeUnilevel = (string) setting('unilevel_ledger_since', '');
    $beforeRoyalty  = (string) setting('royalty_ledger_since', '');

    setting_set('unilevel_ledger_since', $since . ' 00:00:00');
    setting_set('royalty_ledger_since', $since . '-01 00:00:00');
    setting_cache_clear();
    setting_all();

    try {
        $case();
    } finally {
        setting_set('unilevel_ledger_since', $beforeUnilevel);
        setting_set('royalty_ledger_since', $beforeRoyalty);
        setting_cache_clear();
        setting_all();
    }
};

return [
    'the month-close route is registered for an admin and in the inventory' => function (): void {
        $route = null;

        foreach (require dirname(__DIR__, 2) . '/app/routes.php' as $row) {
            if ($row[0] === 'POST' && $row[1] === '/admin/settings/month-close') {
                $route = $row;
            }
        }

        assert_not_null($route, 'the month-close route must exist');
        assert_same([AdminSettingsController::class, 'monthClose'], $route[2]);
        assert_same('admin', $route[3], 'any admin may close a month');
        assert_true(method_exists(AdminSettingsController::class, 'monthClose'));

        $inventory = require dirname(__DIR__, 2) . '/app/routes_inventory.php';
        $paths     = [];

        foreach ($inventory['extensions'] ?? [] as $extension) {
            $paths[] = $extension['method'] . ' ' . $extension['path'];
        }

        assert_true(
            in_array('POST /admin/settings/month-close', $paths, true),
            'the route inventory lists the manual close'
        );
    },

    'the card renders one CSRF form, one button and both switches' => function (): void {
        test_signed_in_as(test_user('mc_card', 'admin'));

        $unilevelLine = 'trigger=admin closed=1 period=2026-11 members=4 qualified=2 award_total=12.50 duration=9ms';
        $royaltyLine  = 'trigger=admin closed=1 periods=2026-11 paid=1 amount=5.00 paused=0 duration=7ms';

        assert_true((new CronLog(null, 'unilevel_month_close'))->write('OK', $unilevelLine));
        assert_true((new CronLog(null, 'royalty_month_close'))->write('OK', $royaltyLine));

        $controller = new AdminSettingsController();
        $context    = $controller->settingsContext();

        assert_true(array_key_exists('month_close', $context), 'settingsContext carries the card');
        assert_true(($context['month_close']['available'] ?? false) === true);

        $card = View::capture('admin/settings/_month_close', [
            'month_close' => $context['month_close'],
        ]);

        assert_contains('id="settings-month-close"', $card);
        assert_contains('data-live-region="settings-month-close"', $card);
        assert_same(1, substr_count($card, '<form'), 'one form on the card');
        assert_contains('name="_csrf"', $card);
        assert_same(1, substr_count($card, '<button'), 'one button on the card');
        assert_contains('Run month close', $card);
        assert_contains('action="' . url('admin/settings/month-close') . '"', $card);
        assert_not_contains('name="section"', $card, 'the card is not a settings save');
        assert_not_contains('Save settings', $card);

        assert_contains($unilevelLine, $card, 'the unilevel last line is shown');
        assert_contains($royaltyLine, $card, 'the Royalty last line is shown');

        /* The two switches are read-only badges, not fields. */
        assert_contains('Stream', $card);
        assert_contains('Payouts', $card);
        assert_contains('Off — skipped months', $card, 'the seeded Royalty stream is off');
        assert_contains('On — may pay', $card, 'royalty_pay_enabled is on by default');

        $beforeOn  = (string) setting('royalty_enabled', '0');
        $beforePay = (string) setting('royalty_pay_enabled', '1');

        setting_set('royalty_enabled', '1');
        setting_set('royalty_pay_enabled', '0');
        setting_cache_clear();
        setting_all();

        try {
            $on = View::capture('admin/settings/_month_close', [
                'month_close' => (new AdminSettingsController())->monthCloseContext(),
            ]);

            assert_contains('On — may earn', $on);
            assert_contains('Off — stays evaluated', $on);
        } finally {
            setting_set('royalty_enabled', $beforeOn);
            setting_set('royalty_pay_enabled', $beforePay);
            setting_cache_clear();
            setting_all();
        }

        /* The live feed carries the same card body, so a refresh does not
         * drop it. */
        $payload  = $controller->feedPayload(3, '"admin.settings:3:mcb"', $context);
        $fragment = $payload['fragments']['settings-month-close'] ?? '';

        assert_contains('id="settings-month-close"', (string) $fragment);
        assert_contains('name="_csrf"', (string) $fragment);
        assert_contains('Run month close', (string) $fragment);
    },

    'the card sits outside every settings form, after Royalty' => function () use ($renderPage): void {
        test_signed_in_as(test_user('mc_page', 'admin'));

        $page = $renderPage();

        assert_same(14, substr_count($page, 'Save settings'), 'the card adds no settings save');
        assert_same(14, substr_count($page, 'name="section"'), 'the card adds no settings section');
        assert_same(14, preg_match_all('/<form\b[^>]*class="[^"]*settings-form/', $page), 'fourteen settings forms');

        $position     = strpos($page, 'id="settings-month-close"');
        $royaltyStart = strpos($page, 'id="settings-commissions-royalty"');
        $teamStart    = strpos($page, 'id="settings-commissions-team-harvest"');

        assert_true($position !== false, 'the card renders on the page');
        assert_true($royaltyStart !== false && $position > $royaltyStart, 'the card follows Royalty');
        assert_true($teamStart !== false && $position < $teamStart, 'the card comes before Team Harvest');

        /* Its form is not the Royalty form: the Royalty form closes first. */
        $royaltyForm = strpos($page, 'id="settings-commissions-royalty"');
        $closing     = strpos($page, '</form>', (int) $royaltyForm);

        assert_true($closing !== false && $position > $closing, 'the card is not inside the Royalty form');

        /* The Commissions menu lists the new section. */
        assert_contains('href="#settings-month-close"', $page);
        assert_contains('data-settings-tab="settings-month-close"', $page);
        assert_same(16, substr_count($page, 'data-settings-tab="'), 'one tab per card');
    },

    'a held unilevel lock turns the press into a no-op' => function () use ($withBaselines): void {
        $current = UnilevelCycle::periodOf();
        $first   = UnilevelCycle::previous(UnilevelCycle::previous($current));

        $withBaselines($first, static function () use ($first): void {
            $lock = new CronLock('unilevel_month_close');

            assert_true($lock->acquire(), 'the test holds the job lock');

            try {
                $summary = (new MonthCloseService())->run();
            } finally {
                $lock->release();
            }

            assert_same('locked', $summary['skipped']);
            assert_null($summary['unilevel'], 'a locked press closes nothing');
            assert_null($summary['royalty'], 'Royalty never starts');

            assert_same(
                0,
                (int) db()->query('SELECT COUNT(*) FROM unilevel_periods')->fetchColumn(),
                'no unilevel month was closed'
            );

            $line = (string) (new CronLog(null, 'unilevel_month_close'))->latestLine();

            assert_contains('trigger=admin', $line);
            assert_contains('skipped: another run holds', $line);

            [$type, $message] = MonthCloseService::flashFor($summary);

            assert_same('warning', $type);
            assert_contains('already running', $message);
            assert_contains('Nothing was changed', $message);
        });
    },

    'one press closes unilevel first, then Royalty, and logs trigger=admin' => function () use ($withBaselines): void {
        $current = UnilevelCycle::periodOf();
        $first   = UnilevelCycle::previous(UnilevelCycle::previous($current));
        $last    = UnilevelCycle::previous($current);

        $withBaselines($first, static function () use ($first, $last): void {
            $admin   = test_user('mc_run', 'admin');
            $summary = (new MonthCloseService())->run(50, 5, (int) $admin['id']);

            assert_null($summary['skipped']);
            assert_same(2, $summary['unilevel']['closed'], 'both open unilevel months close');
            assert_same([$first, $last], $summary['unilevel']['periods']);
            assert_same(2, $summary['royalty']['closed'], 'both open Royalty months close');
            assert_same(0, $summary['royalty']['paid'], 'the seeded stream pays nothing');

            assert_same(
                2,
                (int) db()->query('SELECT COUNT(*) FROM unilevel_periods')->fetchColumn()
            );
            assert_same(
                2,
                (int) db()->query('SELECT COUNT(*) FROM royalty_periods')->fetchColumn()
            );

            $unilevelLine = (string) (new CronLog(null, 'unilevel_month_close'))->latestLine();
            $royaltyLine  = (string) (new CronLog(null, 'royalty_month_close'))->latestLine();

            assert_contains('trigger=admin closed=2', $unilevelLine);
            assert_contains($first . ',' . $last, $unilevelLine);
            assert_contains('trigger=admin closed=2', $royaltyLine);
            assert_contains($first, $royaltyLine);

            [$type, $message] = MonthCloseService::flashFor($summary);

            assert_same('success', $type);
            assert_contains('Month close finished', $message);
            assert_contains('2 unilevel month(s)', $message);
            assert_contains('2 Royalty month(s)', $message);

            /* The second press is a no-op and says so. */
            $again = (new MonthCloseService())->run(50, 5, (int) $admin['id']);

            assert_same(0, $again['unilevel']['closed'], 'a closed unilevel month is never rewritten');
            assert_same(0, $again['royalty']['closed'], 'a closed Royalty month is never rewritten');
            assert_same(2, (int) db()->query('SELECT COUNT(*) FROM unilevel_periods')->fetchColumn());
            assert_same(2, (int) db()->query('SELECT COUNT(*) FROM royalty_periods')->fetchColumn());

            [$againType, $againMessage] = MonthCloseService::flashFor($again);

            assert_same('info', $againType);
            assert_contains('Nothing was open', $againMessage);
        });
    },

    'a failed close audits ok=false with the error before the danger flash' => function (): void {
        $admin = test_user('mc_fail', 'admin');

        test_signed_in_as($admin);

        unset($_SESSION['_flash']);

        $error = 'Wallet credit refused for award 9 (test)';

        (new AdminSettingsController())->monthCloseFailure(new RuntimeException($error), $admin);

        $row = db()->query(
            "SELECT actor_id, actor_role, action, meta_json
               FROM audit_log
              WHERE action = 'month_close.run'
              ORDER BY id DESC
              LIMIT 1"
        )->fetch();

        assert_true($row !== false, 'a failed close writes the audit row');
        assert_same((int) $admin['id'], (int) $row['actor_id'], 'the row names the admin');
        assert_same('admin', (string) $row['actor_role']);

        $meta = json_decode((string) $row['meta_json'], true);

        assert_true(is_array($meta), 'the audit meta is JSON');
        assert_same(false, $meta['ok'] ?? null, 'the row says the close failed');
        assert_same($error, $meta['error'] ?? null, 'the row carries the error');
        assert_same('web', $meta['trigger'] ?? null);

        $flash = end($_SESSION['_flash']);

        assert_same('danger', $flash['type'] ?? null, 'the operator sees a danger flash');
        assert_contains('The month close failed', (string) ($flash['message'] ?? ''));
        assert_same(1, count($_SESSION['_flash']), 'one flash for one failure');
    },
];
