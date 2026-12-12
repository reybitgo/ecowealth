<?php
declare(strict_types=1);

/* ==============================================================
 *  ProductBonusToggleTest — the per-product royalty switch (Phase 29)
 *
 *  Covers plan §5 (form, save, list badge) and §7 (royalty volume
 *  reads the saved order-line snapshot, never the product now):
 *
 *      form      one switch, no ladder, after the unilevel card
 *      save      1 / 0 written to products.royalty_enabled
 *      volume    only lines with royalty_enabled = 1 count
 *      snapshot  a later switch change never rewrites an earlier sale
 *      list      the Royalty badge shows only when the switch is on
 *
 *  Run this group alone with:  php tests/run.php ProductBonusToggle
 * ============================================================== */

$product = static function (array $overrides = []): int {
    return Product::save($overrides + [
        'name'            => 'Royalty probe ' . bin2hex(random_bytes(3)),
        'price'           => '100.00',
        'stock'           => '10',
        'status'          => 'active',
        'royalty_enabled' => '1',
    ]);
};

/** One paid order line for the fixture buyer. */
$paidLine = static function (int $userId, float $amount, int $royalty, string $paidAt = '2026-11-12 12:00:00'): int {
    $orderId = test_order($userId, [
        ['product_id' => (int) db()->query('SELECT id FROM products ORDER BY id LIMIT 1')->fetchColumn(), 'royalty_enabled' => $royalty],
    ], 'paid', [
        'paid_at'  => $paidAt,
        'subtotal' => number_format($amount, 2, '.', ''),
        'total'    => number_format($amount, 2, '.', ''),
    ]);

    db()->prepare('UPDATE shop_order_items SET unit_price = ?, line_total = ? WHERE order_id = ?')
        ->execute([number_format($amount, 2, '.', ''), number_format($amount, 2, '.', ''), $orderId]);

    return $orderId;
};

return [
    /* ---------- The form ------------------------------------------- */

    'P29-T1 the product form renders one royalty switch after the unilevel card' => function () use ($product): void {
        test_signed_in_as(test_user('p29_admin', 'admin'));

        $row = [
            'id' => $product(), 'name' => 'Toggle probe', 'sku' => 'P29-1', 'slug' => 'toggle-probe',
            'price' => '100.00', 'pv' => '0.00', 'stock' => 10, 'sort_order' => 0,
            'short_description' => '', 'category' => null, 'pack_size' => null,
            'description' => '', 'status' => 'active', 'image_url' => null,
            'unilevel_enabled' => 0, 'unilevel_base' => 'auto', 'royalty_enabled' => 1,
        ];

        ob_start();

        try {
            View::page('admin', 'admin/products/form', [
                'product' => $row,
                'current' => $row,
            ]);
        } finally {
            $html = (string) ob_get_clean();
        }

        assert_contains('data-royalty-card', $html);
        assert_contains('Product royalty', $html);
        assert_contains('name="royalty_enabled"', $html);
        assert_same(2, preg_match_all('/name="royalty_enabled"/', $html), 'one hidden value and one switch');
        assert_contains('checked', $html);
        assert_not_contains('royalty_levels', $html, 'the product has no royalty ladder');

        $unilevelAt = strpos($html, 'data-unilevel-card');
        $royaltyAt  = strpos($html, 'data-royalty-card');
        $binaryAt   = strpos($html, 'data-binary-card');

        assert_true($unilevelAt !== false && $royaltyAt !== false, 'both cards render');
        assert_true($royaltyAt > $unilevelAt, 'the royalty card sits after the unilevel card');
        assert_true($binaryAt === false || $royaltyAt < $binaryAt, 'and before the binary card');
    },

    'P29-T1 the list shows the Royalty badge only for an enabled product' => function () use ($product): void {
        $on  = $product();
        $off = $product(['name' => 'No royalty probe', 'royalty_enabled' => '0']);

        $rows = [
            Product::find($on),
            Product::find($off),
        ];

        $html = View::capture('admin/products/_rows', [
            'products'   => $rows,
            'references' => [],
            'available'  => [],
            'filters'    => ['q' => '', 'status' => '', 'unilevel' => ''],
            'repeat_totals' => [],
        ]);

        $badge = 'class="badge bg-label-info mt-1">Royalty</span>';
        assert_same(1, substr_count($html, $badge), 'exactly one row carries the badge');
        assert_contains((string) $rows[0]['name'], $html);
        assert_contains((string) $rows[1]['name'], $html);
    },

    /* ---------- Save ------------------------------------------------ */

    'P29-T1 saving the switch stores 1 and clearing it stores 0' => function (): void {
        $id = Product::save([
            'name' => 'Switch writer', 'price' => '10.00', 'stock' => '1',
            'status' => 'active', 'royalty_enabled' => '1',
        ]);

        assert_same(1, (int) Product::find($id)['royalty_enabled']);

        Product::save([
            'name' => 'Switch writer', 'price' => '10.00', 'stock' => '1',
            'status' => 'active', 'royalty_enabled' => '0',
        ], $id);

        assert_same(0, (int) Product::find($id)['royalty_enabled']);
    },

    'P29-T1 validation accepts 0 and 1 and refuses anything else' => function (): void {
        $base = [
            'name' => 'Switch rules', 'price' => '10.00', 'stock' => '1', 'status' => 'active',
        ];

        assert_same([], Product::validate($base + ['royalty_enabled' => '0']));
        assert_same([], Product::validate($base + ['royalty_enabled' => '1']));

        $errors = Product::validate($base + ['royalty_enabled' => '2']);
        assert_true(isset($errors['royalty_enabled']));
        assert_contains('Product royalty', $errors['royalty_enabled']);
    },

    /* ---------- Volume and snapshot --------------------------------- */

    'P29-T1 royalty volume counts only lines with the saved switch on' => function () use ($paidLine): void {
        $buyer = (int) test_user('p29_volume_buyer')['id'];

        $paidLine($buyer, 100.0, 1);
        $paidLine($buyer, 50.0, 0);

        $volumes = (new RoyaltyService())->volumes('2026-11-01 00:00:00', '2026-12-01 00:00:00');

        assert_same(10000, $volumes[$buyer] ?? 0, 'the 100.00 enabled line only; the 50.00 line is off');
    },

    'P29-T1 a later switch change never rewrites a saved line snapshot' => function () use ($product): void {
        $id     = $product();
        $buyer  = (int) test_user('p29_snapshot_buyer')['id'];

        $orderId = test_order($buyer, [['product_id' => $id, 'royalty_enabled' => 1]], 'paid', [
            'paid_at'  => '2026-11-12 12:00:00',
            'subtotal' => '80.00',
            'total'    => '80.00',
        ]);

        db()->prepare('UPDATE shop_order_items SET unit_price = 80.00, line_total = 80.00 WHERE order_id = ?')
            ->execute([$orderId]);

        Product::save([
            'name' => (string) Product::find($id)['name'], 'price' => '100.00', 'stock' => '10',
            'status' => 'active', 'royalty_enabled' => '0',
        ], $id);

        $volumes = (new RoyaltyService())->volumes('2026-11-01 00:00:00', '2026-12-01 00:00:00');

        assert_same(0, (int) Product::find($id)['royalty_enabled'], 'the product switch is now off');
        assert_same(8000, $volumes[$buyer] ?? 0, 'the saved line still counts its 80.00');
    },
];
