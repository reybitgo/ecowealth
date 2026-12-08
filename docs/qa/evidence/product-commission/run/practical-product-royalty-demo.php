<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — practical catalogue + forced Royalty close demo
 *
 *  Purpose: prove, on a disposable schema, that a small set of
 *  pragmatic product settings (P.V., repeat-purchase ladder,
 *  product-binary switch) produces observable unilevel/binary
 *  computations, and that the real monthly Royalty trigger pays a
 *  completed month without waiting for the calendar.
 *
 *  The product values are DEMO values, not the F2 business decision.
 *  They exist so the money path can be exercised end to end.
 *
 *      ECO_DB_NAME=ecowealth_sneat_qa_<name> php this-file build
 *      ECO_DB_NAME=ecowealth_sneat_qa_<name> php this-file report
 *
 *  The build rebuilds the schema from schema.sql + seeds 001–003,
 *  so re-running is safe and repeatable. It never touches the
 *  application database or any non-QA schema.
 * ============================================================== */

$appRoot = dirname(__DIR__, 5) . '/system';
require $appRoot . '/app/config.php';

$db = (string) (getenv('ECO_DB_NAME') ?: '');

if (!preg_match('/^ecowealth_sneat_qa_[a-z0-9_]+$/', $db)) {
    fwrite(STDERR, "Refusing: set ECO_DB_NAME to a dedicated ecowealth_sneat_qa_* schema.\n");
    exit(1);
}

require $appRoot . '/app/helpers.php';
require $appRoot . '/app/autoload.php';
require $appRoot . '/app/database.php';

$mode = $argv[1] ?? 'build';

if ($mode === 'build') {
    $server = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=%s', DB_HOST, DB_PORT, DB_CHARSET),
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
        ]
    );

    $quoted = '`' . str_replace('`', '``', $db) . '`';
    $server->exec('DROP DATABASE IF EXISTS ' . $quoted);
    $server->exec('CREATE DATABASE ' . $quoted . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $server->exec('USE ' . $quoted);

    foreach ([
        '/database/schema.sql',
        '/database/seeds/001_settings.sql',
        '/database/seeds/002_accounts.sql',
        '/database/seeds/003_products.sql',
    ] as $file) {
        $server->exec(file_get_contents($appRoot . $file));
    }

    $server = null;

    $pdo = db();
    $actual = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

    if ($actual !== $db) {
        fwrite(STDERR, "Refusing: the app connection points at $actual, not $db.\n");
        exit(1);
    }

    buildDemo($pdo);
    exit(0);
}

$pdo = db();
reportDemo($pdo);
exit(0);

/* --------------------------------------------------------------
 *  Build
 * -------------------------------------------------------------- */

function buildDemo(PDO $pdo): void
{
    /* 1. Switches and the Royalty baseline. The Active gates are
     *    turned off because this fixture creates accounts directly,
     *    without a package activation history; the demo is about the
     *    arithmetic, not the qualification gate. */
    $set = $pdo->prepare('UPDATE settings SET value = ? WHERE key_name = ?');

    foreach ([
        'unilevel_enabled'               => '1',
        'unilevel_max_levels'            => '10',
        'unilevel_requires_active_upline'=> '0',
        'unilevel_hold_days'             => '7',
        'binary_enabled'                 => '1',
        'binary_requires_active'         => '0',
        'binary_hold_days'               => '7',
        'binary_self_pct'                => '5.000',
        'binary_pair_points'             => '1000',
        'binary_pair_pct'                => '10.000',
        'binary_daily_pair_cap'          => '20',
        'royalty_enabled'                => '1',
        'royalty_pay_enabled'            => '1',
        'royalty_ledger_since'           => '2026-11-01 00:00:00',
    ] as $key => $value) {
        $set->execute([$value, $key]);
    }

    /* 2. Practical demo catalogue: three real seeded products, three
     *    different per-product decisions. */
    $products = [];

    foreach ($pdo->query('SELECT * FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $products[(string) $row['sku']] = $row;
    }

    $required = ['EW-COFFEE', 'EW-IMMUNE', 'EW-SPIRULINA'];

    foreach ($required as $sku) {
        if (!isset($products[$sku])) {
            throw new RuntimeException('Seed product ' . $sku . ' is missing.');
        }
    }

    configureProduct($pdo, (int) $products['EW-COFFEE']['id'], '200.00', 'pv', 1, [
        1 => '10.000', 2 => '5.000', 3 => '4.000', 4 => '3.000', 5 => '2.000',
        6 => '2.000', 7 => '1.000', 8 => '1.000', 9 => '1.000', 10 => '1.000',
    ]);

    configureProduct($pdo, (int) $products['EW-IMMUNE']['id'], '400.00', 'pv', 0, [
        1 => '8.000', 2 => '4.000', 3 => '4.000', 4 => '3.000', 5 => '2.000',
        6 => '1.000', 7 => '1.000', 8 => '0.000', 9 => '0.000', 10 => '0.000',
    ]);

    configureProduct($pdo, (int) $products['EW-SPIRULINA']['id'], '0.00', 'auto', 0, []);

    $products = [];

    foreach ($pdo->query('SELECT * FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $products[(string) $row['sku']] = $row;
    }

    /* 3. Sponsor tree: 1 top + 10 Leaders (10 directs each = 100
     *    Members), plus a five-account chain under one leaf so the
     *    repeat-purchase ladder has more than one level to pay. */
    $insertUser = $pdo->prepare(
        "INSERT INTO users
           (username, email, password_hash, full_name, role, member_status,
            sponsor_id, is_active, created_at)
         VALUES (?, ?, 'x', ?, 'member', 'active', ?, 1, ?)"
    );

    $users = [];

    $makeUser = static function (string $username, string $name, ?int $sponsorId, string $createdAt) use ($pdo, $insertUser, &$users): int {
        $insertUser->execute([$username, strtolower($username) . '@example.test', $name, $sponsorId, $createdAt]);
        $id = (int) $pdo->lastInsertId();
        $users[$username] = $id;

        return $id;
    };

    $topId = $makeUser('PP_TOP', 'PP Practical Top', null, '2026-10-01 09:00:00');

    $leaderIds = [];

    for ($l = 1; $l <= 10; $l++) {
        $leaderIds[$l] = $makeUser(
            sprintf('PP_L%02d', $l),
            'PP Practical Leader ' . $l,
            $topId,
            '2026-10-02 09:00:00'
        );
    }

    $memberIds = [];

    for ($l = 1; $l <= 10; $l++) {
        for ($m = 1; $m <= 10; $m++) {
            $memberIds[$l][$m] = $makeUser(
                sprintf('PP_L%02d_M%02d', $l, $m),
                sprintf('PP Practical Member %d-%d', $l, $m),
                $leaderIds[$l],
                '2026-10-03 09:00:00'
            );
        }
    }

    $chainIds = [];
    $sponsor  = $memberIds[1][1];

    for ($u = 1; $u <= 5; $u++) {
        $chainIds[$u] = $makeUser(
            sprintf('PP_U%02d', $u),
            'PP Practical Upline ' . $u,
            $sponsor,
            '2026-10-0' . ($u + 3) . ' 09:00:00'
        );
        $sponsor = $chainIds[$u];
    }

    /* 4. Binary placement with the real placement service. L01 and
     *    L06 are deliberately put on opposite legs of the top so one
     *    order on each side makes exactly one pair at the top. */
    $placement = new BinaryPlacementService($pdo);
    $placement->ensureRoot();

    $admin = $pdo->query("SELECT * FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);

    if ($admin === false) {
        throw new RuntimeException('The admin account is missing.');
    }

    $adminId = (int) $admin['id'];
    $context = ['placedBy' => $adminId, 'actorId' => $adminId];

    $placement->placeNew($topId, $adminId, 'left', $context);
    $placement->placeNew($leaderIds[1], $topId, 'left', $context);
    $placement->placeNew($leaderIds[6], $topId, 'right', $context);

    $remaining = [];

    foreach ($leaderIds as $l => $id) {
        if ($l !== 1 && $l !== 6) {
            $remaining[] = $id;
        }
    }

    foreach ($memberIds as $row) {
        foreach ($row as $id) {
            $remaining[] = $id;
        }
    }

    foreach ($chainIds as $id) {
        $remaining[] = $id;
    }

    foreach ($remaining as $id) {
        $placement->placeFirstOpen($id, $adminId, $context);
    }

    /* 5. Real paid orders. October carries the ladder/binary demos;
     *    November carries the Royalty volume. All dates are in
     *    completed months, so the real close can be forced today. */
    $orders = [];

    $orders[] = makeOrder($pdo, $products, $chainIds[5], [
        ['sku' => 'EW-IMMUNE', 'quantity' => 2],
    ], '2026-10-10 10:00:00', null, 'PPD-0001');

    $orders[] = makeOrder($pdo, $products, $leaderIds[1], [
        ['sku' => 'EW-COFFEE', 'quantity' => 5],
    ], '2026-10-12 10:00:00', 'left', 'PPD-0002');

    $orders[] = makeOrder($pdo, $products, $leaderIds[6], [
        ['sku' => 'EW-COFFEE', 'quantity' => 5],
    ], '2026-10-13 10:00:00', 'left', 'PPD-0003');

    $orders[] = makeOrder($pdo, $products, $memberIds[2][1], [
        ['sku' => 'EW-SPIRULINA', 'quantity' => 3],
    ], '2026-10-14 10:00:00', null, 'PPD-0004');

    $orders[] = makeOrder($pdo, $products, $topId, [
        ['sku' => 'EW-IMMUNE', 'quantity' => 1000],
    ], '2026-11-15 12:00:00', null, 'PPD-0005');

    /* 6. Print the configuration and the observable result. */
    echo 'scratch ready: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n";
    echo "products (practical demo values, NOT the F2 decision):\n";

    foreach (['EW-COFFEE', 'EW-IMMUNE', 'EW-SPIRULINA'] as $sku) {
        $p = $products[$sku];
        $ladder = $pdo->prepare('SELECT percent FROM product_unilevel_levels WHERE product_id = ? ORDER BY level');
        $ladder->execute([(int) $p['id']]);
        $rates = array_map(static fn ($v): string => (string) (float) $v, $ladder->fetchAll(PDO::FETCH_COLUMN));

        echo sprintf(
            "  %-12s price=%8.2f pv=%7.2f base=%-5s unilevel=%s binary=%s ladder=%s\n",
            $sku,
            (float) $p['price'],
            (float) $p['pv'],
            (string) $p['unilevel_base'],
            (int) $p['unilevel_enabled'] === 1 ? 'on' : 'off',
            (int) $p['binary_enabled'] === 1 ? 'on' : 'off',
            $rates === [] ? 'off' : implode('/', $rates)
        );
    }

    echo "tree: top=1 leaders=10 members=100 chain=5 total=" . (1 + 10 + 100 + 5) . "\n";
    echo "orders:\n";

    foreach ($orders as $order) {
        echo sprintf(
            "  %s %-10s %s paid=%s delivered=%s total=%s base=%s points=%d unilevel=%s binary=%s\n",
            $order['order_no'],
            $order['username'],
            $order['items'],
            $order['paid_at'],
            $order['delivered_at'],
            fmt_money($order['total']),
            fmt_money($order['base']),
            $order['points'],
            fmt_money($order['unilevel']),
            fmt_money($order['binary'])
        );
    }

    $unilevel = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM unilevel_awards WHERE status = 'pending'")->fetchColumn();
    $binary   = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM binary_awards WHERE status = 'pending'")->fetchColumn();

    echo "pending awards: unilevel=" . fmt_money($unilevel) . " binary=" . fmt_money($binary) . "\n";
    echo "royalty window: 2026-11 only; baseline 2026-11-01; October volume is before the baseline and must stay unpaid.\n";
    echo "expected royalty: group=500000.00 personal=500000.00 quota=500000.00 award=40000.00\n";
    echo "next: run the real release job, then the real monthly close (no --period).\n";
}

/* --------------------------------------------------------------
 *  Report
 * -------------------------------------------------------------- */

function reportDemo(PDO $pdo): void
{
    echo "database: " . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n";

    echo "\nproducts:\n";

    foreach ($pdo->query(
        "SELECT p.*, COALESCE(SUM(l.percent), 0) AS ladder_total
           FROM products p
           LEFT JOIN product_unilevel_levels l ON l.product_id = p.id
          WHERE p.sku IN ('EW-COFFEE', 'EW-IMMUNE', 'EW-SPIRULINA')
             OR p.pv > 0 OR p.unilevel_enabled = 1 OR p.binary_enabled = 1
          GROUP BY p.id
          ORDER BY p.id"
    )->fetchAll(PDO::FETCH_ASSOC) as $p) {
        echo sprintf(
            "  #%d %-14s price=%8.2f pv=%7.2f base=%-5s unilevel=%s binary=%s ladder_total=%.3f%%\n",
            (int) $p['id'],
            (string) $p['sku'],
            (float) $p['price'],
            (float) $p['pv'],
            (string) $p['unilevel_base'],
            (int) $p['unilevel_enabled'] === 1 ? 'on' : 'off',
            (int) $p['binary_enabled'] === 1 ? 'on' : 'off',
            (float) $p['ladder_total']
        );
    }

    $counts = $pdo->query("SELECT role, COUNT(*) AS n FROM users GROUP BY role ORDER BY role")->fetchAll(PDO::FETCH_ASSOC);
    echo "\nusers:";

    foreach ($counts as $row) {
        echo ' ' . $row['role'] . '=' . (int) $row['n'];
    }

    echo "\n";

    echo "\norders:\n";

    foreach ($pdo->query('SELECT * FROM shop_orders ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $u = $pdo->prepare('SELECT username FROM users WHERE id = ?');
        $u->execute([(int) $o['user_id']]);
        echo sprintf(
            "  %-9s %-10s status=%-9s total=%9s unilevel=%8s points=%6d self=%8s pair=%8s binary=%8s paid=%s delivered=%s\n",
            (string) $o['order_no'],
            (string) $u->fetchColumn(),
            (string) $o['status'],
            fmt_money((float) $o['total']),
            fmt_money((float) $o['unilevel_total']),
            (int) $o['binary_points'],
            fmt_money((float) $o['binary_self_total']),
            fmt_money((float) $o['binary_pair_total']),
            fmt_money((float) $o['binary_total']),
            (string) ($o['paid_at'] ?? ''),
            (string) ($o['delivered_at'] ?? '')
        );
    }

    echo "\nunilevel awards:\n";

    foreach ($pdo->query(
        'SELECT a.*, o.order_no, u.username
           FROM unilevel_awards a
           JOIN shop_orders o ON o.id = a.order_id
           JOIN users u ON u.id = a.user_id
          ORDER BY a.order_id, a.level'
    )->fetchAll(PDO::FETCH_ASSOC) as $a) {
        echo sprintf(
            "  %-9s level=%-2d %-10s base=%8s rate=%6.3f%% amount=%8s status=%s\n",
            (string) $a['order_no'],
            (int) $a['level'],
            (string) $a['username'],
            fmt_money((float) $a['base_amount']),
            (float) $a['rate_pct'],
            fmt_money((float) $a['amount']),
            (string) $a['status']
        );
    }

    echo "\nbinary awards:\n";

    foreach ($pdo->query(
        'SELECT a.*, o.order_no, u.username
           FROM binary_awards a
           JOIN shop_orders o ON o.id = a.order_id
           JOIN users u ON u.id = a.user_id
          ORDER BY a.order_id, a.id'
    )->fetchAll(PDO::FETCH_ASSOC) as $a) {
        echo sprintf(
            "  %-9s %-6s %-10s points=%-6d pair_count=%d amount=%8s status=%s\n",
            (string) $a['order_no'],
            (string) $a['kind'],
            (string) $a['username'],
            (int) $a['points'],
            (int) $a['pair_count'],
            fmt_money((float) $a['amount']),
            (string) $a['status']
        );
    }

    echo "\nwallets:\n";

    foreach ($pdo->query(
        "SELECT username, ewallet_balance, withdrawable_balance
           FROM users
          WHERE ewallet_balance > 0 OR withdrawable_balance > 0
          ORDER BY id"
    )->fetchAll(PDO::FETCH_ASSOC) as $w) {
        echo sprintf(
            "  %-10s total=%9s withdrawable=%9s\n",
            (string) $w['username'],
            fmt_money((float) $w['ewallet_balance']),
            fmt_money((float) $w['withdrawable_balance'])
        );
    }

    echo "\nroyalty periods:\n";

    $periods = $pdo->query('SELECT * FROM royalty_periods ORDER BY period')->fetchAll(PDO::FETCH_ASSOC);

    if ($periods === []) {
        echo "  (none)\n";
    }

    foreach ($periods as $p) {
        echo sprintf(
            "  %s status=%-9s awards=%d paid=%d award_total=%s paid_total=%s\n",
            (string) $p['period'],
            (string) $p['status'],
            (int) $p['award_count'],
            (int) $p['paid_count'],
            fmt_money((float) $p['award_total']),
            fmt_money((float) $p['paid_total'])
        );
    }

    echo "\nroyalty awards:\n";

    foreach ($pdo->query(
        'SELECT a.*, u.username
           FROM royalty_awards a
           JOIN users u ON u.id = a.user_id
          ORDER BY a.period, a.id'
    )->fetchAll(PDO::FETCH_ASSOC) as $a) {
        echo sprintf(
            "  %s %-10s rank=%d group=%s personal=%s quota=%s rates=%s/%s amount=%s status=%s\n",
            (string) $a['period'],
            (string) $a['username'],
            (int) $a['rank_level'],
            fmt_money((float) $a['group_volume']),
            fmt_money((float) $a['personal_volume']),
            fmt_money((float) $a['quota']),
            (string) $a['group_pct'],
            (string) $a['personal_pct'],
            fmt_money((float) $a['amount']),
            (string) $a['status']
        );
    }

    echo "\nroyalty ledger:\n";

    foreach ($pdo->query(
        "SELECT l.*, u.username
           FROM ewallet_ledger l
           JOIN users u ON u.id = l.user_id
          WHERE l.ref_type = 'royalty'
          ORDER BY l.id"
    )->fetchAll(PDO::FETCH_ASSOC) as $l) {
        echo sprintf(
            "  %-10s amount=%9s ref_id=%d note=%s\n",
            (string) $l['username'],
            fmt_money((float) $l['amount']),
            (int) $l['ref_id'],
            (string) $l['note']
        );
    }
}

/* --------------------------------------------------------------
 *  Helpers
 * -------------------------------------------------------------- */

function configureProduct(PDO $pdo, int $productId, string $pv, string $base, int $binary, array $ladder): void
{
    $pdo->prepare(
        'UPDATE products
            SET pv = ?, unilevel_base = ?, unilevel_enabled = ?, binary_enabled = ?
          WHERE id = ?'
    )->execute([$pv, $base, $ladder === [] ? 0 : 1, $binary, $productId]);

    $pdo->prepare('DELETE FROM product_unilevel_levels WHERE product_id = ?')->execute([$productId]);

    $insert = $pdo->prepare('INSERT INTO product_unilevel_levels (product_id, level, percent) VALUES (?, ?, ?)');

    foreach ($ladder as $level => $percent) {
        $insert->execute([$productId, $level, $percent]);
    }
}

/**
 * Insert one paid order, stamp both commission streams with the real
 * services, then mark it delivered backdated so the release job is due.
 *
 * @param array<string, array<string, mixed>> $products keyed by sku
 * @param list<array{sku:string, quantity:int}> $items
 * @return array<string, mixed>
 */
function makeOrder(
    PDO $pdo,
    array $products,
    int $userId,
    array $items,
    string $paidAt,
    ?string $position,
    string $orderNo
): array {
    $subtotal  = 0.0;
    $baseTotal = 0.0;
    $lines     = [];

    foreach ($items as $item) {
        $product = $products[$item['sku']] ?? null;

        if ($product === null) {
            throw new RuntimeException('Unknown product ' . $item['sku']);
        }

        $quantity  = (int) $item['quantity'];
        $unitPrice = round((float) $product['price'], 2);
        $lineTotal = round($unitPrice * $quantity, 2);
        $subtotal  = round($subtotal + $lineTotal, 2);
        $base      = ProductUnilevel::baseFor($product, $quantity);
        $baseTotal = round($baseTotal + $base['total'], 2);
        $points    = BinaryService::linePoints(['pv' => (string) $product['pv']], $quantity);

        $lines[] = [
            'product'      => $product,
            'quantity'     => $quantity,
            'unit_price'   => $unitPrice,
            'line_total'   => $lineTotal,
            'unit_base'    => $base['unit'],
            'base_total'   => $base['total'],
            'unit_points'  => $points['unit_points'],
            'points_total' => $points['points_total'],
        ];
    }

    $pdo->prepare(
        "INSERT INTO shop_orders
           (order_no, user_id, status, payment_method, subtotal, shipping_fee, total,
            billing_name, shipping_name, shipping_address, terms_accepted_at,
            paid_at, binary_position, created_at, updated_at)
         VALUES (?, ?, 'paid', 'ewallet', ?, 0, ?, 'PP Demo Buyer', 'PP Demo Buyer',
                 'PP Demo Address', ?, ?, ?, ?, ?)"
    )->execute([
        $orderNo,
        $userId,
        number_format($subtotal, 2, '.', ''),
        number_format($subtotal, 2, '.', ''),
        $paidAt,
        $paidAt,
        $position,
        $paidAt,
        $paidAt,
    ]);

    $orderId = (int) $pdo->lastInsertId();
    $insertItem = $pdo->prepare(
        "INSERT INTO shop_order_items
           (order_id, product_id, product_name, product_sku, quantity, unit_price, line_total,
            unit_base, base_total, unit_points, points_total, reservation_state, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'committed', ?)"
    );

    foreach ($lines as $line) {
        $insertItem->execute([
            $orderId,
            (int) $line['product']['id'],
            (string) $line['product']['name'],
            (string) $line['product']['sku'],
            $line['quantity'],
            number_format($line['unit_price'], 2, '.', ''),
            number_format($line['line_total'], 2, '.', ''),
            number_format($line['unit_base'], 2, '.', ''),
            number_format($line['base_total'], 2, '.', ''),
            $line['unit_points'],
            $line['points_total'],
            $paidAt,
        ]);
    }

    (new UnilevelService($pdo))->onOrderPaid($orderId, $pdo);
    (new BinaryService($pdo))->onOrderPaid($orderId, $pdo);

    $delivered = date('Y-m-d H:i:s', strtotime($paidAt . ' +1 day'));

    $pdo->prepare(
        "UPDATE shop_orders SET status = 'delivered', delivered_at = ?, updated_at = ? WHERE id = ?"
    )->execute([$delivered, $delivered, $orderId]);

    $order = $pdo->prepare('SELECT * FROM shop_orders WHERE id = ?');
    $order->execute([$orderId]);
    $row = $order->fetch(PDO::FETCH_ASSOC);
    $name = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $name->execute([$userId]);

    return [
        'order_no'    => $orderNo,
        'username'    => (string) $name->fetchColumn(),
        'items'       => implode(' + ', array_map(
            static fn (array $l): string => $l['quantity'] . ' x ' . $l['product']['sku'],
            $lines
        )),
        'paid_at'     => $paidAt,
        'delivered_at'=> $delivered,
        'total'       => (float) $row['total'],
        'base'        => $baseTotal,
        'points'      => (int) $row['binary_points'],
        'unilevel'    => (float) $row['unilevel_total'],
        'binary'      => (float) $row['binary_total'],
    ];
}

function fmt_money(float $value): string
{
    return number_format($value, 2, '.', '');
}
