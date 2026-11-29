<?php
declare(strict_types=1);

/* ==============================================================
 *  HarvestGoLiveTest — the superadmin Settings card
 *
 *  The card is the shared-hosting path for the two one-time jobs that
 *  used to need a terminal. These cases pin:
 *
 *    • the card renders both actions, their dry runs and their
 *      stale-form fingerprints outside every settings form;
 *    • the seed and the arm accept the signed-in staff row and record
 *      `trigger = web` in the audit trail;
 *    • after both have run the services still refuse a repeat — which is
 *      why the controller reads the state first and answers with a plain
 *      "already done" message instead of calling them again.
 * ============================================================== */

$renderCard = static function (array $context): string {
    return View::capture('admin/settings/_harvest_go_live', [
        'harvest_go_live' => $context,
    ]);
};

$lastAudit = static function (string $action): array {
    $entry = db()->query(
        "SELECT actor_id, actor_role, meta_json
           FROM audit_log
          WHERE action = '" . $action . "'
          ORDER BY id DESC
          LIMIT 1"
    )->fetch();

    assert_true($entry !== false, 'audit entry for ' . $action);

    return $entry;
};

return [
    'the go-live card renders two fingerprinted actions outside the settings forms' => function () use ($renderCard): void {
        $super = test_user('hgl_super', 'superadmin');

        test_signed_in_as($super);

        $controller = new AdminSettingsController();
        $context    = $controller->harvestGoLiveContext();

        assert_true($context['available'] ?? false, 'the card reads the Harvest state');
        assert_true($context['can_run'] ?? false, 'a superadmin may run both actions');
        assert_false($context['seeded'] ?? true, 'the fresh schema is unseeded');
        assert_false($context['armed'] ?? true, 'the fresh schema is unarmed');
        assert_same(64, strlen((string) $context['fingerprint_seed']), 'the seed fingerprint');
        assert_same(64, strlen((string) $context['fingerprint_arm']), 'the arm fingerprint');

        $html = $renderCard($context);

        assert_contains('id="harvest-go-live"', $html);
        assert_contains('data-harvest-state="unseeded"', $html);
        assert_contains('data-harvest-form="seed"', $html);
        assert_contains('data-harvest-form="arm"', $html);
        assert_contains('name="action" value="seed"', $html);
        assert_contains('name="action" value="arm"', $html);
        assert_same(2, substr_count($html, 'name="fingerprint"'), 'one fingerprint per action');
        assert_contains('data-harvest-preview="seed"', $html);
        assert_contains('Type <code>SEED</code>', $html);
        assert_not_contains('data-harvest-preview="arm"', $html, 'an unseeded queue cannot be armed');
        assert_not_contains('name="general_harvest_arm', $html, 'the Commissions card stays a settings form');
        assert_not_contains('name="section"', $html, 'the card is not a settings save');

        /* The card is rendered by the real settings page, outside the
         * Commissions form and outside every held live region. */
        $page = (static function () use ($controller, $context): string {
            ob_start();

            try {
                View::page('admin', 'admin/settings/index', $controller->settingsContext() + [
                    'harvest_go_live' => $context,
                    'page_title'      => 'Settings',
                    'current_nav'     => 'admin.settings',
                    'page_css'        => ['assets/css/orders.css'],
                    'page_js'         => [],
                    'live'            => Live::meta('admin.settings', 'page'),
                ]);
            } finally {
                $rendered = (string) ob_get_clean();
            }

            return $rendered;
        })();

        assert_contains('id="harvest-go-live"', $page);
        assert_contains('data-harvest-form="seed"', $page);
        assert_contains('data-harvest-form="arm"', $page);
        assert_same(14, substr_count($page, 'Save settings'), 'the go-live card adds no settings save');
        assert_same(14, substr_count($page, 'name="section"'), 'the go-live card adds no settings section');

        /* The card sits before Product binary, as its Commissions menu entry does. */
        assert_true(
            strpos($page, 'id="harvest-go-live"') < strpos($page, 'id="settings-commissions-product-binary"'),
            'the go-live card renders before the Product binary card'
        );
    },

    'seeding and arming from the web name the actor and record trigger=web' => function () use ($renderCard, $lastAudit): void {
        $super = test_user('hgl_web', 'superadmin');

        test_signed_in_as($super);

        $queue = new HarvestQueue();
        $seed  = $queue->seed(false, false, false, $super);

        assert_true($seed['ok'] ?? false, 'the empty queue seeds');
        assert_true($queue->seeded(), 'the baseline marker is written');

        $seedAudit = $lastAudit('harvest.seed');
        $seedMeta  = json_decode((string) $seedAudit['meta_json'], true);

        assert_same((int) $super['id'], (int) $seedAudit['actor_id'], 'the seed names the superadmin');
        assert_same('superadmin', (string) $seedAudit['actor_role']);
        assert_same('web', (string) $seedMeta['trigger'], 'the seed was not run from a terminal');

        /* Earlier full-suite cases insert and roll back queue rows, and
         * InnoDB never rewinds AUTO_INCREMENT, so this schema can start
         * with MAX(id) far above COUNT(*). A clean seed has no such hole;
         * renumber the fixture so this case tests the web arm rather than
         * the runner's leftover counter. The product's gapless check is
         * deliberately left strict. */
        $queueIds = db()->query('SELECT id FROM harvest_queue ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

        foreach (array_values($queueIds) as $index => $id) {
            db()->prepare('UPDATE harvest_queue SET id = ? WHERE id = ?')
                ->execute([$index + 1, (int) $id]);
        }

        $arm = (new GeneralHarvestService())->arm(false, $super, 'web');

        assert_true($arm['armed'] ?? false, 'the seeded queue arms');

        $armAudit = $lastAudit('general_harvest.arm');
        $armMeta  = json_decode((string) $armAudit['meta_json'], true);

        assert_same((int) $super['id'], (int) $armAudit['actor_id'], 'the arm names the superadmin');
        assert_same('superadmin', (string) $armAudit['actor_role']);
        assert_same('web', (string) $armMeta['trigger']);
        assert_same((int) $arm['n'], (int) $armMeta['n'], 'the audit records the same N0 the arm returned');
        assert_same((int) $arm['rows'], (int) $armMeta['rows'], 'the audit records the rows the arm wrote');

        $context = (new AdminSettingsController())->harvestGoLiveContext();

        assert_true($context['seeded'] ?? false);
        assert_true($context['armed'] ?? false);

        $html = $renderCard($context);

        assert_contains('data-harvest-done="seed"', $html, 'the seed button only reports the state');
        assert_contains('data-harvest-done="arm"', $html, 'the arm button only reports the state');
        assert_not_contains('data-harvest-preview="seed"', $html);
        assert_not_contains('data-harvest-preview="arm"', $html);

        /* The services stay one-shot; the card's idempotency is the state
         * read above, never a silent second run. */
        $again = $queue->seed(false, false, false, $super);
        assert_false($again['ok'] ?? true, 'a second seed is refused');
        assert_same('already', (string) ($again['refused'] ?? ''));

        try {
            (new GeneralHarvestService())->arm(false, $super, 'web');
            fail('a second arm must be refused');
        } catch (GeneralHarvestException $e) {
            assert_same('armed', $e->reason);
        }
    },
];
