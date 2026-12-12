<?php
declare(strict_types=1);

/* ==============================================================
 *  ProductTest — catalogue model and stock service
 *  (plan §7 Phase 2, tests P2-T1 … P2-T9)
 *
 *  The Phase 4 cart and Phase 6 order tables exist in the schema, so
 *  the reservation and delete-reference cases use real rows instead of
 *  local DDL (which would commit the harness transaction).
 * ============================================================== */

return [
    /* ---------- Seed + reads --------------------------------------- */

    'P2-T1 the seed loads the landing products and the starter rows' => function (): void {
        $products = Product::all();
        $names    = array_column($products, 'name');

        /* Eight landing products, four inactive starter rows, and the
         * Colonics service product that Package B bundles. */
        assert_count(12, $products);

        foreach ([
            'Organic Herbal Coffee', 'Collagen Premium Coffee', 'Insulin Herbal Coffee',
            'Immune Booster', 'Spirulina Capsule', 'Stone Buster', 'Vitamin C', 'Eye Drops',
        ] as $expected) {
            assert_true(in_array($expected, $names, true), 'missing landing product: ' . $expected);
        }

        assert_true(in_array('Colonics Session', $names, true), 'missing the service product');

        /* The inactive starter row still sorts first in the full list. */
        assert_same('Coffee', $products[0]['name']);
        assert_same('inactive', $products[0]['status']);

        /* The storefront starts with the first landing product. */
        $catalog = Product::catalogList([], new Paginator(0, 20, 1));
        assert_same('Organic Herbal Coffee', $catalog[0]['name']);
        assert_same('active', $catalog[0]['status']);
        assert_same('assets/img/products/purple-coffee.webp', $catalog[0]['image_url']);

        /* Three starter rows intentionally have no image. */
        $withoutImage = array_filter($products, static fn (array $p): bool => $p['image_url'] === null);
        assert_count(3, $withoutImage);
    },

    'P2-T4 the storefront list is ordered and filtered by status' => function (): void {
        $eye = Product::findBySlug('eye-drops');
        assert_not_null($eye);

        Product::setStatus((int) $eye['id'], 'inactive');

        $catalog = Product::catalogList([], new Paginator(0, 20, 1));
        assert_count(7, $catalog, 'eight active products, one deactivated');

        $names = array_column($catalog, 'name');
        assert_false(in_array('Eye Drops', $names, true));

        $admin = Product::adminList([], new Paginator(0, 20, 1));
        assert_count(12, $admin, 'the admin list keeps the inactive row');

        /* The rest of the suite expects the seed untouched. */
        Product::setStatus((int) $eye['id'], 'active');
    },

    'P2-T8 search matches name, SKU and short description' => function (): void {
        assert_same(1, Product::countCatalog(['q' => 'spirulina']));
        assert_same(1, Product::countCatalog(['q' => 'EW-VITC']));
        assert_same(1, Product::countCatalog(['q' => 'trace minerals']));
        assert_same(0, Product::countCatalog(['q' => 'no-such-product']));
    },

    'P2-T8 LIKE wildcards in the search term are escaped' => function (): void {
        assert_same(0, Product::countCatalog(['q' => '%']));
        assert_same(0, Product::countCatalog(['q' => '_']));
    },

    'P2-T8 the admin list paginates and keeps filters' => function (): void {
        $first = Product::adminList([], new Paginator(12, 5, 1));
        $last  = Product::adminList([], new Paginator(12, 5, 3));

        assert_count(5, $first);
        assert_count(2, $last, 'the last page holds the two remaining rows');

        $pager = new Paginator(12, 5, 2);
        assert_same(3, $pager->pages);
        assert_contains('page=2', $pager->url(2));
    },

    /* ---------- Writes ---------------------------------------------- */

    'P2-T1 creating a product generates a unique slug' => function (): void {
        $id = Product::save([
            'name'  => 'Test Widget',
            'price' => '99.50',
            'stock' => '7',
            'status' => 'active',
        ]);

        $product = Product::find($id);
        assert_not_null($product);
        assert_same('test-widget', $product['slug']);
        assert_same('99.50', $product['price']);
        assert_same(7, (int) $product['stock']);
        assert_null($product['sku']);

        $secondId = Product::save([
            'name'  => 'Test Widget',
            'price' => '5.00',
            'stock' => '1',
            'status' => 'active',
        ]);
        assert_same('test-widget-2', Product::find($secondId)['slug']);
    },

    'P2-T4 updating keeps the slug and stores the new price' => function (): void {
        $id = Product::save([
            'name'  => 'Slug Keeper',
            'price' => '10.00',
            'stock' => '3',
            'status' => 'active',
        ]);

        Product::save([
            'name'  => 'Slug Keeper Renamed',
            'price' => '12.75',
            'stock' => '4',
            'status' => 'inactive',
        ], $id);

        $product = Product::find($id);
        assert_same('slug-keeper', $product['slug']);
        assert_same('Slug Keeper Renamed', $product['name']);
        assert_same('12.75', $product['price']);
        assert_same('inactive', $product['status']);
    },

    'P2-T2 validation rejects empty name, zero price and negative stock' => function (): void {
        $errors = Product::validate([
            'name'  => ' ',
            'price' => '0',
            'stock' => '-1',
            'status' => 'bogus',
        ]);

        assert_true(isset($errors['name']), 'name must fail');
        assert_true(isset($errors['price']), 'price must fail');
        assert_true(isset($errors['stock']), 'stock must fail');
        assert_true(isset($errors['status']), 'status must fail');
    },

    'P2-T2 validation enforces the description length' => function (): void {
        $errors = Product::validate([
            'name'        => 'Long copy',
            'price'       => '1.00',
            'stock'       => '1',
            'status'      => 'active',
            'description' => str_repeat('x', 5001),
        ]);

        assert_true(isset($errors['description']));
        assert_contains('at most 5000', $errors['description']);
    },

    'P2-T1 a valid product passes validation' => function (): void {
        $errors = Product::validate([
            'name'              => 'Valid Product',
            'sku'               => 'VAL-1',
            'price'             => '19.99',
            'stock'             => '0',
            'sort_order'        => '10',
            'short_description' => 'Short line',
            'description'       => 'Longer copy.',
            'status'            => 'active',
            'royalty_enabled'   => '0',
        ]);

        assert_same([], $errors);
    },

    'P2-T1 SKUs stay unique while empty SKUs may repeat' => function (): void {
        $id = Product::save([
            'name'  => 'SKU Owner',
            'sku'   => 'TEST-SKU-1',
            'price' => '10.00',
            'stock' => '1',
            'status' => 'active',
        ]);

        $errors = Product::validate([
            'name'  => 'Other',
            'sku'   => 'TEST-SKU-1',
            'price' => '10.00',
            'stock' => '1',
            'status' => 'active',
        ]);
        assert_true(isset($errors['sku']), 'duplicate SKU must fail');

        /* The same row may keep its own SKU. */
        assert_same([], Product::validate([
            'name'  => 'SKU Owner',
            'sku'   => 'TEST-SKU-1',
            'price' => '10.00',
            'stock' => '1',
            'status' => 'active',
            'royalty_enabled' => '0',
        ], $id));

        /* Two products without a SKU are fine (NULL is not unique). */
        Product::save(['name' => 'No SKU A', 'price' => '1.00', 'stock' => '1', 'status' => 'active']);
        $secondId = Product::save(['name' => 'No SKU B', 'price' => '1.00', 'stock' => '1', 'status' => 'active']);
        assert_null(Product::find($secondId)['sku']);
    },

    'P2-T5 setStatus toggles products and refuses unknown statuses' => function (): void {
        $id = Product::save(['name' => 'Toggle Me', 'price' => '1.00', 'stock' => '1', 'status' => 'active']);

        assert_true(Product::setStatus($id, 'inactive'));
        assert_same('inactive', Product::find($id)['status']);

        assert_true(Product::setStatus($id, 'active'));
        assert_same('active', Product::find($id)['status']);

        assert_throws(static fn () => Product::setStatus($id, 'archived'), InvalidArgumentException::class);
        assert_false(Product::setStatus(999999, 'inactive'));
    },

    /* ---------- Delete guards (P2-T6, P2-T7) ------------------------- */

    'P2-T6 an unreferenced product can be deleted' => function (): void {
        $id = Product::save(['name' => 'Delete Me', 'price' => '1.00', 'stock' => '1', 'status' => 'active']);

        $result = Product::delete($id);

        assert_true($result['ok']);
        assert_null(Product::find($id));
        assert_same('missing', Product::delete($id)['reason']);
    },

    'P2-T6 deleting a product removes its uploaded image' => function (): void {
        $tmp = sys_get_temp_dir() . '/eco-delete-image-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($tmp, TEST_PNG_BYTES);

        $upload = UploadService::image([
            'name'     => 'delete-me.png',
            'tmp_name' => $tmp,
            'error'    => UPLOAD_ERR_OK,
            'size'     => (int) filesize($tmp),
        ], 'products');

        assert_true($upload['ok'], 'upload failed: ' . (string) $upload['error']);

        $id = Product::save([
            'name'      => 'With An Image',
            'price'     => '1.00',
            'stock'     => '1',
            'status'    => 'active',
            'image_url' => $upload['path'],
        ]);

        $absolute = Upload::root() . substr((string) $upload['path'], strlen('uploads/'));
        assert_true(is_file($absolute), 'uploaded image should exist before the delete');

        assert_true(Product::delete($id)['ok']);
        assert_false(is_file($absolute), 'the uploaded image should be removed with the product');
    },

    'P2-T7 delete is refused while a cart references the product' => function (): void {
        $id   = Product::save(['name' => 'In A Cart', 'price' => '1.00', 'stock' => '1', 'status' => 'active']);
        $user = test_user('cart_ref_member');

        db()->prepare("INSERT INTO carts (user_id, status) VALUES (?, 'active')")->execute([(int) $user['id']]);
        $cartId = (int) db()->lastInsertId();

        db()->prepare('INSERT INTO cart_items (cart_id, product_id, quantity, unit_price) VALUES (?, ?, 2, 1.00)')
            ->execute([$cartId, $id]);

        $result = Product::delete($id);

        assert_false($result['ok']);
        assert_same('referenced', $result['reason']);
        assert_same(1, $result['carts']);
        assert_not_null(Product::find($id), 'the product must survive');
    },

    'P2-T7 delete is refused while an order references the product' => function (): void {
        $id     = Product::save(['name' => 'In An Order', 'price' => '1.00', 'stock' => '1', 'status' => 'active']);
        $member = test_user('order_ref_member');

        $orderId = test_order((int) $member['id'], [
            ['product_id' => $id, 'quantity' => 1],
        ]);

        $result = Product::delete($id);

        assert_false($result['ok']);
        assert_same('referenced', $result['reason']);
        assert_same(1, $result['orders']);

        /* Once the order is gone, the product is deletable again. */
        test_delete_order($orderId);

        $deleted = Product::delete($id);
        assert_true($deleted['ok']);
        assert_null(Product::find($id));
    },

    'P3-T4 delete is refused while a package contains the product' => function (): void {
        /* Coffee is bundled by Package A and Package B. Deleting it would hit
         * the package_products foreign key — the guard must refuse first. */
        $coffee = Product::findBySlug('coffee');
        assert_not_null($coffee);

        $result = Product::delete((int) $coffee['id']);

        assert_false($result['ok']);
        assert_same('referenced', $result['reason']);
        assert_same(2, $result['packages']);
        assert_same(0, $result['orders']);
        assert_not_null(Product::find((int) $coffee['id']), 'the product must survive');
    },

    'P2-T7 referencesMap batches counts for a page of products' => function (): void {
        $a     = Product::save(['name' => 'Ref A', 'price' => '1.00', 'stock' => '1', 'status' => 'active']);
        $b     = Product::save(['name' => 'Ref B', 'price' => '1.00', 'stock' => '1', 'status' => 'active']);
        $userA = test_user('ref_member_a');
        $userB = test_user('ref_member_b');

        db()->prepare("INSERT INTO carts (user_id, status) VALUES (?, 'active')")->execute([(int) $userA['id']]);
        $cartA = (int) db()->lastInsertId();
        db()->prepare("INSERT INTO carts (user_id, status) VALUES (?, 'active')")->execute([(int) $userB['id']]);
        $cartB = (int) db()->lastInsertId();

        db()->prepare('INSERT INTO cart_items (cart_id, product_id, quantity, unit_price) VALUES (?, ?, 1, 1.00), (?, ?, 3, 1.00)')
            ->execute([$cartA, $a, $cartB, $a]);

        $map = Product::referencesMap([$a, $b, 999999]);

        assert_same(2, $map[$a]['carts']);
        assert_same(0, $map[$b]['carts']);
        assert_same(['orders' => 0, 'carts' => 0, 'packages' => 0, 'awards' => 0, 'binary' => 0], $map[999999]);
    },

    /* ---------- StockService ---------------------------------------- */

    'P2-T2 StockService labels stock levels' => function (): void {
        assert_same('out', StockService::label(0)['key']);
        assert_same('Sold out', StockService::label(0)['label']);
        assert_same('low', StockService::label(1)['key']);
        assert_same('1 left', StockService::label(1)['label']);
        assert_same('5 left', StockService::label(5)['label']);
        assert_same('in', StockService::label(6)['key']);
        assert_same('In stock', StockService::label(6)['label']);
    },

    'P2-T2 available stock is the physical count while no orders exist' => function (): void {
        $coffee = Product::findBySlug('coffee');
        assert_not_null($coffee);

        assert_same((int) $coffee['stock'], StockService::available((int) $coffee['id']));
        assert_same(0, StockService::available(999999));

        $map = StockService::availableMap([(int) $coffee['id'], 999999]);
        assert_same((int) $coffee['stock'], $map[(int) $coffee['id']]);
        assert_false(array_key_exists(999999, $map), 'missing products are omitted');
    },

    'P2-T2 reservations from non-terminal orders reduce availability' => function (): void {
        $coffee = Product::findBySlug('coffee');
        assert_not_null($coffee);
        $id    = (int) $coffee['id'];
        $stock = (int) $coffee['stock'];
        $member = test_user('reservation_member');

        $pending   = test_order((int) $member['id'], [['product_id' => $id, 'quantity' => 3]], 'pending');
        test_order((int) $member['id'], [['product_id' => $id, 'quantity' => 4]], 'cancelled');
        test_order((int) $member['id'], [['product_id' => $id, 'quantity' => 5]], 'completed');

        /* Only the pending order holds stock. */
        assert_same($stock - 3, StockService::available($id));
        assert_same($stock - 3, StockService::availableMap([$id])[$id]);

        db()->prepare("UPDATE shop_orders SET status = 'cancelled' WHERE id = ?")->execute([$pending]);
        assert_same($stock, StockService::available($id), 'cancelling releases the reservation');

        db()->prepare("UPDATE shop_orders SET status = 'pending' WHERE id = ?")->execute([$pending]);
        db()->prepare("UPDATE shop_order_items SET reservation_state = 'deducted' WHERE order_id = ?")->execute([$pending]);
        assert_same($stock, StockService::available($id), 'shipped stock is deducted, not reserved');
    },

    'P2-T2 availability never drops below zero' => function (): void {
        $id     = Product::save(['name' => 'Zero Stock', 'price' => '1.00', 'stock' => '2', 'status' => 'active']);
        $member = test_user('zero_stock_member');

        test_order((int) $member['id'], [['product_id' => $id, 'quantity' => 9]], 'paid');

        assert_same(0, StockService::available($id));
    },

    /* ---------- Upload service (P2-T3) ------------------------------- */

    'P2-T3 UploadService replaces a product image and removes the old file' => function (): void {
        $path = sys_get_temp_dir() . '/eco-product-image-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($path, TEST_PNG_BYTES);

        $first = UploadService::image([
            'name'     => 'one.png',
            'tmp_name' => $path,
            'error'    => UPLOAD_ERR_OK,
            'size'     => (int) filesize($path),
        ], 'products');

        assert_true($first['ok'], 'first upload failed: ' . (string) $first['error']);

        $path2 = sys_get_temp_dir() . '/eco-product-image-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($path2, TEST_PNG_BYTES);

        $second = UploadService::replace($first['path'], [
            'name'     => 'two.png',
            'tmp_name' => $path2,
            'error'    => UPLOAD_ERR_OK,
            'size'     => (int) filesize($path2),
        ], 'products');

        assert_true($second['ok'], 'second upload failed: ' . (string) $second['error']);
        assert_not_same($first['path'], $second['path']);

        $oldFile = Upload::root() . substr((string) $first['path'], strlen('uploads/'));
        $newFile = Upload::root() . substr((string) $second['path'], strlen('uploads/'));
        assert_false(is_file($oldFile), 'the replaced image should be gone');
        assert_true(is_file($newFile), 'the new image should exist');

        UploadService::remove((string) $second['path']);
    },

    'P2-T3 UploadService ignores seeded asset paths when removing' => function (): void {
        /* assets/… is not user content — remove() must refuse it. */
        assert_false(UploadService::remove('assets/img/products/collagen-coffee.webp'));
        assert_true(is_file(dirname(__DIR__, 2) . '/public/assets/img/products/collagen-coffee.webp'));
    },

    /* ---------- Slug helper ----------------------------------------- */

    'P2-T1 slugify normalises names safely' => function (): void {
        assert_same('coffee', slugify('Coffee'));
        assert_same('immune-booster', slugify('  Immune   Booster! '));
        assert_same('kojic-soap-100g', slugify('Kojic Soap (100g)'));
        assert_same('cafe-creme', slugify('Café Crème'));
        assert_same('', slugify('!!!'));
    },
];
