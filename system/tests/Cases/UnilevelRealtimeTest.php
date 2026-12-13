<?php
declare(strict_types=1);

/* ==============================================================
 *  UnilevelRealtimeTest — step 4 of the real-time plan
 *
 *  Replaces UnilevelEscrowTest. The contract changed:
 *
 *      credit      a paid order writes its awards and credits the
 *                  withdrawable wallet in the same transaction
 *      snapshot    the saved line switch gates the line, not the
 *                  product's current switch
 *      replay      a second hook call moves nothing
 *      failure     a wallet error rolls the payment back
 *      cancel      a paid order with a bonus line cannot be cancelled
 *      legacy      the release job still pays old `pending` rows
 *                  (UnilevelReleaseJobTest covers the job itself)
 *
 *  Every case runs inside the harness transaction and rolls back.
 * ============================================================== */

$appRoot = dirname(__DIR__, 2);

/* --------------------------------------------------------------
 *  Fixtures
 * -------------------------------------------------------------- */

$makeUser = static function (string $prefix = 'p29'): array {
    return test_user($prefix . '_' . bin2hex(random_bytes(4)));
};

/** `buyer → L1 → L2 … → Ldepth → NULL`. */
$makeChain = static function (int $depth, string $prefix = 'p29') use ($makeUser): array {
    $buyer  = $makeUser($prefix . '_buyer');
    $levels = [];
    $child  = $buyer;

    for ($level = 1; $level <= $depth; $level++) {
        $upline = $makeUser($prefix . '_u' . $level);

        db()->prepare('UPDATE users SET sponsor_id = ? WHERE id = ?')
            ->execute([(int) $upline['id'], (int) $child['id']]);

        $levels[$level] = $upline;
        $child          = $upline;
    }

    return ['buyer' => $buyer, 'levels' => $levels];
};

$makeProduct = static function (array $overrides = []): int {
    return Product::save($overrides + [
        'name'             => 'P29 Product ' . bin2hex(random_bytes(3)),
        'sku'              => 'P29-' . strtoupper(bin2hex(random_bytes(3))),
        'price'            => '300.00',
        'pv'               => '250.00',
        'unilevel_enabled' => '1',
        'unilevel_base'    => 'auto',
        'stock'            => '100',
        'status'           => 'active',
    ], null, ProductUnilevel::referencePreset());
};

/**
 * A paid order. Two units of a ₱250 P.V. product give a ₱500 base;
 * the reference ladder pays 5% at levels 1 and 2, so ₱25 each.
 */
$paidOrder = static function (int $buyerId, int $productId, array $line = []): int {
    return test_order($buyerId, [$line + ['product_id' => $productId, 'quantity' => 2]], 'paid', [
        'paid_at'  => date('Y-m-d H:i:s'),
        'subtotal' => '600.00',
        'total'    => '600.00',
    ]);
};

$settings = static function (array $values): void {
    foreach ($values as $key => $value) {
        setting_set((string) $key, (string) $value);
    }

    setting_cache_clear();
};

$enable = static function () use ($settings): void {
    $settings([
        'unilevel_enabled'                => 1,
        'unilevel_max_levels'             => 10,
        'unilevel_requires_active_upline' => 0,
        'unilevel_active_threshold'       => 500,
        'unilevel_hold_days'              => 7,
        'unilevel_release_enabled'        => 1,
    ]);
};

$run     = static fn (int $orderId): array => (new UnilevelService())->onOrderPaid($orderId);
$awards  = static fn (int $orderId): array => UnilevelAward::forOrder($orderId);
$wallet  = static fn (int $userId): float => (new WalletService())->withdrawable($userId);
$balance = static fn (int $userId): float => (new WalletService())->balance($userId);

$ledgerRows = static function (int $orderId): array {
    $stmt = db()->prepare(
        "SELECT * FROM ewallet_ledger
          WHERE ref_type = 'unilevel'
            AND ref_id IN (SELECT id FROM unilevel_awards WHERE order_id = ?)
          ORDER BY id"
    );
    $stmt->execute([$orderId]);

    return $stmt->fetchAll();
};

return [
    /* ==========================================================
     *  Real-time credit
     * ========================================================== */

    'P29-T1 a paid order credits the ladder to the withdrawable wallets' => function () use ($enable, $makeChain, $makeProduct, $paidOrder, $run, $awards, $ledgerRows, $wallet, $balance): void {
        $enable();
        $chain = $makeChain(2, 'p29_t1');
        $order = $paidOrder((int) $chain['buyer']['id'], $makeProduct());

        $summary = $run($order);
        $rows    = $awards($order);

        assert_same(true, $summary['processed']);
        assert_same(50.0, (float) $summary['credited']);
        assert_same(0.0, (float) $summary['pending'], 'no award waits for release');
        assert_count(2, $rows, 'two chain hops pay two awards');

        foreach ($rows as $row) {
            assert_same('credited', $row['status']);
            assert_not_null($row['ledger_id'], 'the award points at its wallet movement');
            assert_not_null($row['credited_at']);
            assert_same(0, (int) $row['hold_days'], 'a real-time award has no hold');
        }

        assert_same(25.0, $wallet((int) $chain['levels'][1]['id']));
        assert_same(25.0, $wallet((int) $chain['levels'][2]['id']));
        assert_same(25.0, $balance((int) $chain['levels'][1]['id']));
        assert_count(2, $ledgerRows($order), 'one unilevel ledger row per award');

        $saved = Order::find($order);
        assert_not_null($saved['unilevel_processed_at'], 'the order is stamped at payment');
        assert_same('50.00', number_format((float) $saved['unilevel_total'], 2, '.', ''));
    },

    'P29-T2 the saved line switch gates the award, not the product switch' => function () use ($enable, $makeChain, $makeProduct, $paidOrder, $run, $awards, $ledgerRows, $wallet): void {
        $enable();
        $chain = $makeChain(2, 'p29_t2');
        $order = $paidOrder((int) $chain['buyer']['id'], $makeProduct(), ['unilevel_enabled' => 0]);

        $summary = $run($order);

        assert_same(true, $summary['processed']);
        assert_count(0, $awards($order), 'a line bought with the switch off pays nothing');
        assert_count(0, $ledgerRows($order));
        assert_same(0.0, $wallet((int) $chain['levels'][1]['id']));
        assert_same('0.00', number_format((float) Order::find($order)['unilevel_total'], 2, '.', ''));

        /* The same turn-off must not stop a line that was saved on. */
        $second = $paidOrder((int) $chain['buyer']['id'], (int) db()->query(
            'SELECT product_id FROM shop_order_items WHERE order_id = ' . $order
        )->fetchColumn(), ['unilevel_enabled' => 1]);
        $run($second);

        assert_count(2, $awards($second), 'the saved snapshot still pays');
    },

    'P29-T3 a product switch change after the sale never changes the award' => function () use ($enable, $makeChain, $makeProduct, $paidOrder, $run, $awards, $wallet): void {
        $enable();
        $product = $makeProduct();
        $chain   = $makeChain(2, 'p29_t3');
        $order   = $paidOrder((int) $chain['buyer']['id'], $product, ['unilevel_enabled' => 1]);

        db()->prepare('UPDATE products SET unilevel_enabled = 0 WHERE id = ?')->execute([$product]);

        $run($order);

        assert_count(2, $awards($order), 'the sale keeps the switch it was bought with');
        assert_same(25.0, $wallet((int) $chain['levels'][1]['id']));
    },

    'P29-T4 replaying the hook adds no row and no money' => function () use ($enable, $makeChain, $makeProduct, $paidOrder, $run, $awards, $ledgerRows, $wallet): void {
        $enable();
        $chain = $makeChain(2, 'p29_t4');
        $order = $paidOrder((int) $chain['buyer']['id'], $makeProduct());

        $run($order);
        $count = count($awards($order));
        $paid  = $wallet((int) $chain['levels'][1]['id']);

        $second = $run($order);

        assert_same(false, $second['processed']);
        assert_same(true, $second['replayed']);
        assert_same($count, count($awards($order)), 'no second set of rows');
        assert_same($paid, $wallet((int) $chain['levels'][1]['id']), 'no second credit');
        assert_count(2, $ledgerRows($order));
    },

    'P29-T5 a wallet failure rolls the whole payment back' => function () use ($enable, $makeChain, $makeProduct, $paidOrder, $run, $awards, $ledgerRows): void {
        $enable();
        $chain = $makeChain(2, 'p29_t5');
        $order = $paidOrder((int) $chain['buyer']['id'], $makeProduct());

        /* The withdrawable bucket exceeds the total: the credit's
         * invariant check refuses the movement. */
        db()->prepare('UPDATE users SET ewallet_balance = 0.00, withdrawable_balance = 50.00
                        WHERE id IN (?, ?)')
            ->execute([
                (int) $chain['levels'][1]['id'],
                (int) $chain['levels'][2]['id'],
            ]);

        $pdo = db();
        $pdo->exec('SAVEPOINT p29_wallet_failure');

        try {
            $run($order);
            throw new TestFailure('the wallet failure must surface');
        } catch (TestFailure $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            /* Expected: the caller's transaction rollback follows. */
        }

        $pdo->exec('ROLLBACK TO SAVEPOINT p29_wallet_failure');

        assert_count(0, $awards($order), 'no award survived the rollback');
        assert_count(0, $ledgerRows($order), 'no movement survived the rollback');
        assert_null(Order::find($order)['unilevel_processed_at'], 'the order stays retryable');
    },

    /* ==========================================================
     *  The paid-order cancel block
     * ========================================================== */

    'P29-T6 a paid order with a bonus line cannot be cancelled' => function () use ($enable, $makeChain, $makeProduct, $paidOrder, $run, $awards, $wallet): void {
        test_enable_order_cancel();

        $enable();
        $chain = $makeChain(1, 'p29_t6');
        $order = $paidOrder((int) $chain['buyer']['id'], $makeProduct());

        $run($order);

        $error = assert_throws(
            static fn (): array => (new PaymentService())->cancelByAdmin(
                (int) Member::primaryAdmin()['id'],
                $order,
                'admin_cancel'
            ),
            PaymentException::class
        );

        assert_same('cancel_bonus_locked', $error->reason);
        assert_contains('cannot be cancelled', $error->getMessage());
        assert_same('paid', (string) Order::find($order)['status']);
        assert_same(25.0, $wallet((int) $chain['levels'][1]['id']), 'the credit stays');

        foreach ($awards($order) as $row) {
            assert_same('credited', $row['status']);
            assert_same(0.0, (float) $row['reversed_amount']);
        }
    },

    'P29-T7 an unpaid order with a bonus line can still be cancelled' => function () use ($enable, $makeChain, $makeProduct, $awards): void {
        test_enable_order_cancel();

        $enable();
        $chain = $makeChain(1, 'p29_t7');
        $order = test_order((int) $chain['buyer']['id'], [[
            'product_id'       => $makeProduct(),
            'quantity'         => 1,
            'unilevel_enabled' => 1,
        ]], 'pending', ['payment_method' => 'gcash', 'total' => '0.00', 'subtotal' => '0.00']);

        $result = (new PaymentService())->cancelByAdmin(
            (int) Member::primaryAdmin()['id'],
            $order,
            'customer_request'
        );

        assert_same('cancelled', $result['status']);
        assert_count(0, $awards($order), 'an unpaid order never produced a bonus');
    },

    'P29-T8 a paid order without a bonus line can still be cancelled' => function () use ($enable, $makeChain, $makeProduct, $awards): void {
        test_enable_order_cancel();

        $enable();
        $chain = $makeChain(1, 'p29_t8');
        $order = test_order((int) $chain['buyer']['id'], [[
            'product_id'       => $makeProduct(),
            'quantity'         => 1,
            'unilevel_enabled' => 0,
            'royalty_enabled'  => 0,
        ]], 'paid', [
            'paid_at'        => date('Y-m-d H:i:s'),
            'payment_method' => 'gcash',
            'subtotal'       => '0.00',
            'total'          => '0.00',
        ]);

        $result = (new PaymentService())->cancelByAdmin(
            (int) Member::primaryAdmin()['id'],
            $order,
            'admin_cancel'
        );

        assert_same('cancelled', $result['status']);
        assert_count(0, $awards($order));
    },

    /* ==========================================================
     *  Books
     * ========================================================== */

    'P29-T9 the reconcile is clean after real-time credit' => function () use ($enable, $makeChain, $makeProduct, $paidOrder, $run): void {
        $enable();
        $chain = $makeChain(2, 'p29_t9');
        $order = $paidOrder((int) $chain['buyer']['id'], $makeProduct());

        $run($order);

        $reconcile = (new UnilevelService())->reconcile();

        assert_true($reconcile['ok'], json_encode($reconcile['mismatches']));
        assert_same(2, $reconcile['credited_rows']);
        assert_same(50.0, $reconcile['credited_total']);
        assert_same(50.0, $reconcile['ledger_total']);
        assert_same(0, $reconcile['pending_rows'], 'real-time credit leaves nothing pending');
        assert_same(0, $reconcile['voided_rows']);
    },

    'P29-T10 the pending summary is empty and the member totals read credited' => function () use ($enable, $makeChain, $makeProduct, $paidOrder, $run): void {
        $enable();
        $chain  = $makeChain(1, 'p29_t10');
        $member = (int) $chain['levels'][1]['id'];

        $run($paidOrder((int) $chain['buyer']['id'], $makeProduct()));

        $pending = UnilevelAward::pendingSummaryForUser($member);
        assert_same(0.0, $pending['total']);
        assert_same(0, $pending['count']);
        assert_null($pending['next_release_at']);

        $totals = UnilevelAward::totalsForUser($member);
        assert_same(25.0, $totals['credited']);
        assert_same(0.0, $totals['pending']);
        assert_same(25.0, $totals['total_awarded']);
    },
];
