<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — QA only: force one Royalty month
 *
 *  Companion to docs/qa/royalty-unilevel-confirmation.md.
 *
 *  It does ONE thing: it moves this run's fixture into a completed
 *  calendar month so the REAL Royalty close
 *  (bin/royalty_month_close.php) can evaluate it without waiting for
 *  the month to end. The system clock is never changed and the
 *  current month is never closed.
 *
 *  What it moves, in one transaction:
 *
 *    users.created_at            the listed members -> <month>-01 09:00
 *    shop_orders                 their paid orders of the current
 *                                month -> <month>-15 12:00 (created_at,
 *                                paid_at, updated_at)
 *    shop_order_events           those orders -> <month>-15, in id order
 *    unilevel_awards             those orders -> <month>-15 12:00
 *                                (paid_at, created_at)
 *    settings.royalty_ledger_since   -> <month>-01 00:00:00 (first
 *                                payable month = <month>)
 *    settings.unilevel_ledger_since  -> <month>-01 00:00:00
 *
 *  It never writes a royalty_periods or royalty_awards row, never
 *  credits a wallet and never changes a price, a rate or a total.
 *
 *  Usage (from the repository root):
 *
 *    php docs/qa/tools/royalty-forced-month.php \
 *        --month=2026-10 \
 *        --members=THC_R,THC_A,... \
 *        [--dry-run] [--confirm=FORCE]
 *
 *  Guards:
 *    · CLI only.
 *    · the database name must look disposable (sneat / qa / test / local).
 *    · --month must be a real YYYY-MM before the current month.
 *    · every listed member must exist with role = member.
 *    · the month must have no royalty_periods header (a closed month is
 *      never rewritten).
 *    · at least one paid order by those members must sit in the current
 *      month, otherwise there is nothing to force.
 *    · a real run needs --confirm=FORCE.
 *
 *  Exit: 0 success / dry run, 1 refused, 2 usage or environment.
 * ============================================================== */

$system = dirname(__DIR__, 3) . '/system';

require_once $system . '/app/config.php';
require_once $system . '/app/helpers.php';
require_once $system . '/app/autoload.php';
require_once $system . '/app/database.php';

date_default_timezone_set(APP_TIMEZONE);

/* --------------------------------------------------------------
 *  Options
 * -------------------------------------------------------------- */

$options = [
    'month'   => '',
    'members' => '',
    'dry-run' => false,
    'confirm' => '',
    'help'    => false,
];

$parsed = getopt('', ['month:', 'members:', 'dry-run', 'confirm:', 'help']);

if (is_array($parsed)) {
    $options['month']   = isset($parsed['month']) && is_string($parsed['month']) ? trim($parsed['month']) : '';
    $options['members'] = isset($parsed['members']) && is_string($parsed['members']) ? trim($parsed['members']) : '';
    $options['dry-run'] = isset($parsed['dry-run']);
    $options['confirm'] = isset($parsed['confirm']) && is_string($parsed['confirm']) ? trim($parsed['confirm']) : '';
    $options['help']    = isset($parsed['help']);
}

$usage = implode(PHP_EOL, [
    'EcoWealth QA — force one Royalty month (docs/qa/royalty-unilevel-confirmation.md)',
    '',
    'Usage:',
    '  php docs/qa/tools/royalty-forced-month.php --month=YYYY-MM --members=a,b,c [--dry-run] [--confirm=FORCE]',
    '',
    'Required:',
    '  --month=YYYY-MM  a completed month before the current one',
    '  --members=…      the fixture usernames, comma separated',
    'Optional:',
    '  --dry-run        print what would move; write nothing',
    '  --confirm=FORCE  required for the real run',
]);

if ($options['help']) {
    echo $usage . PHP_EOL;
    exit(0);
}

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, 'This tool runs from the CLI only.' . PHP_EOL);
    exit(2);
}

if ($options['month'] === '' || $options['members'] === '') {
    fwrite(STDERR, $usage . PHP_EOL);
    exit(2);
}

if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $options['month'])) {
    fwrite(STDERR, 'Refused: --month must be a calendar month written YYYY-MM.' . PHP_EOL);
    exit(1);
}

/* The current month can never be closed, and a future month does not exist. */
if ($options['month'] >= RoyaltyPeriod::periodOf()) {
    fwrite(STDERR, sprintf(
        'Refused: %s is not a completed month (the current month is %s).' . PHP_EOL,
        $options['month'],
        RoyaltyPeriod::periodOf()
    ));
    exit(1);
}

/* A disposable copy only. The live database name does not match. */
if (preg_match('/(sneat|qa|test|local)/i', DB_NAME) !== 1) {
    fwrite(STDERR, sprintf(
        'Refused: database "%s" does not look like a disposable QA copy.' . PHP_EOL,
        DB_NAME
    ));
    exit(1);
}

if (!$options['dry-run'] && $options['confirm'] !== 'FORCE') {
    fwrite(STDERR, 'Refused: a real run needs --confirm=FORCE (try --dry-run first).' . PHP_EOL);
    exit(1);
}

$members = array_values(array_unique(array_filter(array_map(
    static fn (string $name): string => trim($name),
    explode(',', $options['members'])
), static fn (string $name): bool => $name !== '')));

if ($members === []) {
    fwrite(STDERR, 'Refused: --members listed no username.' . PHP_EOL);
    exit(1);
}

$pdo = db();

/* --------------------------------------------------------------
 *  Guards that need the database
 * -------------------------------------------------------------- */

$stmt = $pdo->prepare('SELECT status FROM royalty_periods WHERE period = ? LIMIT 1');
$stmt->execute([$options['month']]);
$header = $stmt->fetchColumn();

if ($header !== false) {
    fwrite(STDERR, sprintf(
        'Refused: %s already has a Royalty period (%s). A closed month is never rewritten.' . PHP_EOL,
        $options['month'],
        (string) $header
    ));
    exit(1);
}

$findUser = $pdo->prepare("SELECT id, username FROM users WHERE username = ? AND role = 'member' LIMIT 1");
$userIds  = [];
$missing  = [];

foreach ($members as $username) {
    $findUser->execute([$username]);
    $row = $findUser->fetch();

    if ($row === false) {
        $missing[] = $username;
        continue;
    }

    $userIds[(int) $row['id']] = (string) $row['username'];
}

if ($missing !== []) {
    fwrite(STDERR, 'Refused: unknown member(s): ' . implode(', ', $missing) . PHP_EOL);
    exit(1);
}

$idList = implode(',', array_map('intval', array_keys($userIds)));

$monthStart = date('Y-m-01 00:00:00');
$monthEnd   = date('Y-m-01 00:00:00', strtotime('first day of next month'));

$ordersStmt = $pdo->prepare(
    "SELECT id, order_no, user_id, total, status
       FROM shop_orders
      WHERE user_id IN (" . $idList . ")
        AND paid_at IS NOT NULL
        AND paid_at >= ? AND paid_at < ?
      ORDER BY id"
);
$ordersStmt->execute([$monthStart, $monthEnd]);
$orders = $ordersStmt->fetchAll();

if ($orders === []) {
    fwrite(STDERR, 'Refused: no paid order by the listed members in the current month — nothing to force.' . PHP_EOL);
    exit(1);
}

$orderIds   = array_map(static fn (array $order): int => (int) $order['id'], $orders);
$orderList  = implode(',', $orderIds);

$awardStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM unilevel_awards WHERE order_id IN (' . $orderList . ')'
);
$awardStmt->execute();
$awardCount = (int) $awardStmt->fetchColumn();

/* --------------------------------------------------------------
 *  Report and (unless dry-run) write
 * -------------------------------------------------------------- */

$memberDate = $options['month'] . '-01 09:00:00';
$orderDate  = $options['month'] . '-15 12:00:00';
$eventBase  = $options['month'] . '-15 08:00:00';
$baseline   = $options['month'] . '-01 00:00:00';

$lines = [
    'EcoWealth QA — force one Royalty month' . ($options['dry-run'] ? ' (dry run — nothing is written)' : ''),
    '  database:  ' . DB_NAME . ' (' . DB_HOST . ')',
    '  month:     ' . $options['month'],
    '  members:   ' . count($userIds) . ' — ' . implode(', ', $userIds),
    '  orders:    ' . count($orders),
];

foreach ($orders as $order) {
    $lines[] = sprintf(
        '    %s (#%d) · %s · %s · %s',
        (string) $order['order_no'],
        (int) $order['id'],
        (string) ($userIds[(int) $order['user_id']] ?? '?'),
        money((float) $order['total']),
        (string) $order['status']
    );
}

$lines[] = '  unilevel award rows on those orders: ' . $awardCount;
$lines[] = '  new dates: members ' . $memberDate . ' · orders ' . $orderDate;
$lines[] = '  royalty_ledger_since -> ' . $baseline . ' (first payable month ' . $options['month'] . ')';
$lines[] = '  unilevel_ledger_since -> ' . $baseline;

if ($options['dry-run']) {
    echo implode(PHP_EOL, $lines) . PHP_EOL;
    echo '  result:   dry run — nothing was written.' . PHP_EOL;
    exit(0);
}

try {
    $pdo->beginTransaction();

    $updateUser = $pdo->prepare('UPDATE users SET created_at = ? WHERE id = ?');

    foreach (array_keys($userIds) as $userId) {
        $updateUser->execute([$memberDate, $userId]);
    }

    $updateOrder = $pdo->prepare(
        'UPDATE shop_orders SET created_at = ?, paid_at = ?, updated_at = ? WHERE id = ?'
    );
    $updateEvent = $pdo->prepare('UPDATE shop_order_events SET created_at = ? WHERE id = ?');
    $eventIds    = $pdo->prepare('SELECT id FROM shop_order_events WHERE order_id = ? ORDER BY id');
    $updateAward = $pdo->prepare(
        'UPDATE unilevel_awards SET paid_at = ?, created_at = ? WHERE order_id = ?'
    );

    foreach ($orders as $order) {
        $orderId = (int) $order['id'];

        $updateOrder->execute([$orderDate, $orderDate, $orderDate, $orderId]);
        $updateAward->execute([$orderDate, $orderDate, $orderId]);

        $eventIds->execute([$orderId]);
        $index = 0;

        foreach ($eventIds->fetchAll(PDO::FETCH_COLUMN) as $eventId) {
            $updateEvent->execute([
                date('Y-m-d H:i:s', strtotime($eventBase) + $index),
                (int) $eventId,
            ]);
            $index++;
        }
    }

    $updateSetting = $pdo->prepare('UPDATE settings SET value = ? WHERE key_name = ?');
    $updateSetting->execute([$baseline, 'royalty_ledger_since']);
    $updateSetting->execute([$baseline, 'unilevel_ledger_since']);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'FAILED: ' . $e->getMessage() . ' — nothing was written.' . PHP_EOL);
    exit(1);
}

echo implode(PHP_EOL, $lines) . PHP_EOL;
echo '  result:   written in one transaction.' . PHP_EOL;
echo '  next:     run the real close for ' . $options['month'] . '.' . PHP_EOL;

exit(0);
