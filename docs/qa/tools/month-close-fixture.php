<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — QA only: build the manual month-close fixture
 *
 *  Companion to docs/qa/manual-month-close-test.md.
 *
 *  It rebuilds ONE disposable schema (the name must end in `_test`)
 *  from database/schema.sql plus the settings and account seeds, then
 *  creates a finished open month with:
 *
 *    · one Supervisor (mc_sup), one Leader (mc_lead) and one buyer
 *      (mc_buyer), all active members, password Demo@1234;
 *    · one product (MCDOC-01, ₱1,000.00) with both switches on and a
 *      10% / 5% repeat-purchase ladder for levels 1 and 2;
 *    · one paid order (MCDOC-0001) dated in the finished month, whose
 *      line is unilevel-enabled and royalty-enabled;
 *    · the real UnilevelService::onOrderPaid() hook, so the
 *      repeat-purchase credit exists BEFORE the button is pressed;
 *    · both streams enabled and both ledger baselines set to that
 *      finished month, so the Month close button has one month to close.
 *
 *  It never touches ecowealth_sneat: the target must end in `_test`,
 *  and a real run needs --confirm=REBUILD. It does not start a web
 *  server and does not press the button.
 *
 *  Usage (from the repository root):
 *
 *    php docs/qa/tools/month-close-fixture.php --confirm=REBUILD
 *    php docs/qa/tools/month-close-fixture.php --db=ecowealth_sneat_tool_a_test --confirm=REBUILD
 *
 *  Then start the app against that schema (see the guide):
 *
 *    ECO_DB_NAME=ecowealth_sneat_tool_a_test php -S 127.0.0.1:8099 \
 *        -t system/public system/public/router.php
 *
 *  Exit: 0 success, 1 refused or failed, 2 usage.
 * ============================================================== */

$system = dirname(__DIR__, 3) . '/system';

$options = [
    'db'      => 'ecowealth_sneat_tool_a_test',
    'confirm' => '',
    'help'    => false,
];

$parsed = getopt('', ['db:', 'confirm:', 'help']);

if (is_array($parsed)) {
    $options['db']      = isset($parsed['db']) && is_string($parsed['db']) ? trim($parsed['db']) : $options['db'];
    $options['confirm'] = isset($parsed['confirm']) && is_string($parsed['confirm']) ? trim($parsed['confirm']) : '';
    $options['help']    = isset($parsed['help']);
}

$usage = implode(PHP_EOL, [
    'EcoWealth QA — build the manual month-close fixture (docs/qa/manual-month-close-test.md)',
    '',
    'Usage:',
    '  php docs/qa/tools/month-close-fixture.php [--db=NAME_test] --confirm=REBUILD',
    '',
    'Options:',
    '  --db=NAME_test    schema to DROP and rebuild (default ecowealth_sneat_tool_a_test)',
    '  --confirm=REBUILD required; the target is dropped before it is rebuilt',
    '  --help            show this text',
]);

if ($options['help']) {
    echo $usage . PHP_EOL;
    exit(0);
}

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, 'This tool runs from the CLI only.' . PHP_EOL);
    exit(2);
}

if ($options['confirm'] !== 'REBUILD') {
    fwrite(STDERR, 'Refused: this tool drops the target schema. Pass --confirm=REBUILD (try --help first).' . PHP_EOL);
    exit(1);
}

if (preg_match('/^[A-Za-z0-9_]+_test$/', $options['db']) !== 1 || $options['db'] === 'ecowealth_sneat_test') {
    fwrite(STDERR, sprintf(
        'Refused: "%s" is not allowed. Use a disposable schema ending in _test (default ecowealth_sneat_tool_a_test).' . PHP_EOL,
        $options['db']
    ));
    exit(1);
}

/* Point the app at the scratch schema before config.php reads DB_NAME. */
putenv('ECO_DB_NAME=' . $options['db']);
$_ENV['ECO_DB_NAME'] = $options['db'];

require_once $system . '/app/config.php';

if (DB_NAME !== $options['db']) {
    fwrite(STDERR, sprintf(
        'Refused: DB_NAME resolved to "%s", not the requested "%s". Check config.local.php.' . PHP_EOL,
        DB_NAME,
        $options['db']
    ));
    exit(1);
}

$dbName = $options['db'];

$root = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=%s', DB_HOST, DB_PORT, DB_CHARSET),
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$root->exec('DROP DATABASE IF EXISTS `' . $dbName . '`');
$root->exec('CREATE DATABASE `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$root->exec('USE `' . $dbName . '`');

/** Split one repository SQL file the same way the test harness does. */
$statements = static function (string $file): array {
    $out = [];
    $buf = '';

    foreach (preg_split('/\R/', (string) file_get_contents($file)) ?: [] as $line) {
        $trimmed = trim($line);

        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            continue;
        }

        $buf .= $line . "\n";

        if (str_ends_with(rtrim($line), ';')) {
            $out[] = rtrim(trim($buf), ';');
            $buf   = '';
        }
    }

    if (trim($buf) !== '') {
        $out[] = trim($buf);
    }

    return $out;
};

foreach ([
    $system . '/database/schema.sql',
    $system . '/database/seeds/001_settings.sql',
    $system . '/database/seeds/002_accounts.sql',
] as $file) {
    foreach ($statements($file) as $sql) {
        $root->exec($sql);
    }
}

require_once $system . '/app/bootstrap.php';

$set = static function (string $key, string $value) use ($root): void {
    $stmt = $root->prepare('UPDATE settings SET value = ? WHERE key_name = ?');
    $stmt->execute([$value, $key]);

    if ($stmt->rowCount() === 0) {
        $check = $root->prepare('SELECT COUNT(*) FROM settings WHERE key_name = ?');
        $check->execute([$key]);

        if ((int) $check->fetchColumn() === 0) {
            $root->prepare('INSERT INTO settings (key_name, value) VALUES (?, ?)')->execute([$key, $value]);
        }
    }
};

$current = RoyaltyPeriod::periodOf();
$month   = RoyaltyPeriod::previous($current);

if ($month === null || $month === '') {
    fwrite(STDERR, 'FAILED: could not resolve the previous calendar month.' . PHP_EOL);
    exit(1);
}

$monthStart = $month . '-01 00:00:00';
$joinedAt   = $month . '-01 09:00:00';
$placedAt   = $month . '-20 11:55:00';
$paidAt     = $month . '-20 12:00:00';

/* Both streams on, both baselines on the finished month. */
$set('unilevel_enabled', '1');
$set('unilevel_max_levels', '2');
$set('unilevel_ledger_since', $monthStart);
$set('unilevel_requires_active_upline', '1');
$set('unilevel_active_threshold', '500.50');
$set('royalty_enabled', '1');
$set('royalty_pay_enabled', '1');
$set('royalty_ledger_since', $monthStart);
$set('royalty_leader_directs', '1');
$set('royalty_supervisor_leaders', '1');
$set('royalty_manager_supervisors', '1000');
$set('royalty_director_managers', '1000');
$set('royalty_supervisor_quota', '500.00');
$set('royalty_supervisor_group_pct', '3.000');
$set('royalty_supervisor_personal_pct', '5.000');

/* The product: price 1000, both line switches on, 10% / 5% ladder. */
$root->exec(
    "INSERT INTO products
       (sku, name, slug, price, pv, unilevel_enabled, unilevel_base, royalty_enabled, stock, status, short_description)
     VALUES
       ('MCDOC-01', 'Month close test product', 'month-close-test-product', 1000.00, 0.00,
        1, 'price', 1, 1000, 'active', 'Dev month close fixture')"
);
$productId = (int) $root->lastInsertId();

$ladder = $root->prepare('INSERT INTO product_unilevel_levels (product_id, level, percent) VALUES (?, ?, ?)');
$ladder->execute([$productId, 1, '10.000']);
$ladder->execute([$productId, 2, '5.000']);

/* Three active members, all join before the month starts. */
$hash = password_hash('Demo@1234', PASSWORD_BCRYPT);

$makeMember = static function (string $username, string $name, ?int $sponsorId, string $code) use ($root, $hash, $joinedAt): int {
    $stmt = $root->prepare(
        "INSERT INTO users
           (username, email, password_hash, full_name, role, member_status, sponsor_id, is_active,
            referral_code, activated_at, created_at)
         VALUES (?, ?, ?, ?, 'member', 'active', ?, 1, ?, ?, ?)"
    );
    $stmt->execute([$username, $username . '@dev.local', $hash, $name, $sponsorId, $code, $joinedAt, $joinedAt]);

    return (int) $root->lastInsertId();
};

$supId   = $makeMember('mc_sup', 'Month Close Supervisor', null, 'MCSUP');
$leadId  = $makeMember('mc_lead', 'Month Close Leader', $supId, 'MCLEAD');
$buyerId = $makeMember('mc_buyer', 'Month Close Buyer', $leadId, 'MCBUY');

/* One paid order in the finished month. */
$root->prepare(
    "INSERT INTO shop_orders
       (order_no, user_id, status, payment_method, payment_reference, subtotal, total,
        billing_name, shipping_name, shipping_address, terms_accepted_at, paid_at, created_at, updated_at)
     VALUES
       ('MCDOC-0001', ?, 'paid', 'ewallet', 'DEV-MC-1', 1000.00, 1000.00,
        'Month Close Buyer', 'Month Close Buyer', 'Dev test address', ?, ?, ?, ?)"
)->execute([$buyerId, $placedAt, $paidAt, $placedAt, $paidAt]);

$orderId = (int) $root->lastInsertId();

$root->prepare(
    "INSERT INTO shop_order_items
       (order_id, product_id, product_name, product_sku, quantity, unit_price, line_total,
        unit_base, base_total, unilevel_enabled, royalty_enabled, reservation_state, created_at)
     VALUES
       (?, ?, 'Month close test product', 'MCDOC-01', 1, 1000.00, 1000.00,
        1000.00, 1000.00, 1, 1, 'committed', ?)"
)->execute([$orderId, $productId, $placedAt]);

/* The real payment hook: repeat-purchase credits now (real-time). */
$hook = (new UnilevelService())->onOrderPaid($orderId);

$awardCount = (int) $root->query('SELECT COUNT(*) FROM unilevel_awards WHERE status = \'credited\'')->fetchColumn();
$ledgerCount = (int) $root->query("SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type = 'unilevel'")->fetchColumn();

if (($hook['processed'] ?? false) !== true
    || round((float) ($hook['credited'] ?? 0), 2) !== 150.00
    || $awardCount !== 2
    || $ledgerCount !== 2) {
    fwrite(STDERR, 'FAILED: the repeat-purchase fixture did not credit as expected: '
        . json_encode($hook, JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}

if (!in_array($month, UnilevelCycle::pendingPeriods(), true) || !in_array($month, RoyaltyPeriod::pendingPeriods(), true)) {
    fwrite(STDERR, 'FAILED: ' . $month . ' is not pending for both closes.' . PHP_EOL);
    exit(1);
}

echo 'Scratch schema rebuilt: ' . $dbName . PHP_EOL;
echo 'Finished open month:    ' . $month . ' (current month ' . $current . ')' . PHP_EOL;
echo 'Admin:                  admin / Admin@123' . PHP_EOL;
echo 'Members:                mc_sup, mc_lead, mc_buyer — password Demo@1234' . PHP_EOL;
echo 'Product / order:        MCDOC-01 / MCDOC-0001, paid ' . $paidAt . PHP_EOL;
echo PHP_EOL;
echo 'Before the button:' . PHP_EOL;
echo '  Repeat-purchase credit (already in the wallets):' . PHP_EOL;
echo '    mc_lead  level 1  10% of 1000.00 = ₱100.00' . PHP_EOL;
echo '    mc_sup   level 2   5% of 1000.00 =  ₱50.00' . PHP_EOL;
echo '    order unilevel_total = ₱150.00 · two credited awards · two unilevel ledger rows' . PHP_EOL;
echo '  Royalty: not evaluated yet; one Supervisor award of ₱30.00 is expected at the close.' . PHP_EOL;
echo PHP_EOL;
echo 'Next — Git Bash:' . PHP_EOL;
echo '  ECO_DB_NAME=' . $dbName . ' php -S 127.0.0.1:8099 -t system/public system/public/router.php' . PHP_EOL;
echo 'Next — PowerShell:' . PHP_EOL;
echo '  $env:ECO_DB_NAME = \'' . $dbName . '\'; php -S 127.0.0.1:8099 -t system/public system/public/router.php' . PHP_EOL;
echo 'Then open http://127.0.0.1:8099/login, sign in as admin, and press the Month close button.' . PHP_EOL;
echo 'See docs/qa/manual-month-close-test.md for every check.' . PHP_EOL;

exit(0);
