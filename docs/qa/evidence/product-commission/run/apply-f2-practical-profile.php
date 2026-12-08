<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — apply the practical F2 catalogue profile
 *
 *  This is the catalogue decision that closes F2 for the current
 *  build. The values are the "practical settings" the owner asked
 *  for: two earning products with different P.V./ladder/binary
 *  decisions, and every other catalogue row explicitly non-earning.
 *
 *  It writes through the application models (validation + audit),
 *  never with raw UPDATEs, and refuses any database other than the
 *  development catalogue `ecowealth_sneat`.
 *
 *      php this-file                 # dry run: validate + show diff
 *      php this-file --apply --confirm=ecowealth_sneat
 *
 *  A dry run writes nothing. An apply writes the product rows, the
 *  ten ladder rows, the audit entries and the before/after CSVs
 *  under docs/qa/evidence/product-commission/f2-20261208/.
 * ============================================================== */

$appRoot = dirname(__DIR__, 5) . '/system';
require $appRoot . '/app/config.php';
require $appRoot . '/app/helpers.php';
require $appRoot . '/app/autoload.php';
require $appRoot . '/app/database.php';

$pdo = db();
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

if ($database !== 'ecowealth_sneat') {
    fwrite(STDERR, "Refusing: F2 applies to the live development catalogue ecowealth_sneat; this connection is $database.\n");
    exit(1);
}

$apply   = in_array('--apply', $argv, true);
$confirm = '';

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--confirm=')) {
        $confirm = substr($arg, 10);
    }
}

if ($apply && $confirm !== 'ecowealth_sneat') {
    fwrite(STDERR, "Refusing: --apply needs --confirm=ecowealth_sneat.\n");
    exit(1);
}

/* --------------------------------------------------------------
 *  The decision
 *
 *  Earning:
 *    Coffee    P.V. 200, ladder 10/5/4/3/2/2/1/1/1/1 (30%), binary on
 *    Immune    P.V. 400, ladder 8/4/4/3/2/1/1/0/0/0 (23%), binary off
 *
 *  Explicit "does not earn": Spirulina, Serpentina, Kojic, Stone Buster,
 *  Colonics — P.V. 0, ladder off, binary off, still active.
 *
 *  QA fixtures are not catalogue decisions: they are switched off and
 *  hidden, because a launch catalogue must not sell or pay them.
 * -------------------------------------------------------------- */

$profile = [
    'EW-COFFEE' => [
        'pv' => '200.00', 'base' => 'pv', 'unilevel' => 1, 'binary' => 1,
        'status' => 'active', 'levels' => [10, 5, 4, 3, 2, 2, 1, 1, 1, 1],
    ],
    'EW-IMMUNE' => [
        'pv' => '400.00', 'base' => 'pv', 'unilevel' => 1, 'binary' => 0,
        'status' => 'active', 'levels' => [8, 4, 4, 3, 2, 1, 1, 0, 0, 0],
    ],
    'EW-SPIRULINA' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'active', 'levels' => array_fill(0, 10, 0),
    ],
    'EW-SERPENTINA' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'active', 'levels' => array_fill(0, 10, 0),
    ],
    'EW-KOJIC' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'active', 'levels' => array_fill(0, 10, 0),
    ],
    'EW-STONE' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'active', 'levels' => array_fill(0, 10, 0),
    ],
    'EW-COLONICS' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'active', 'levels' => array_fill(0, 10, 0),
    ],
    'QA-SAMPLE-01' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'inactive', 'levels' => array_fill(0, 10, 0),
    ],
    'QA8-COFFEE' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'inactive', 'levels' => array_fill(0, 10, 0),
    ],
    'QA8-SPICE' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'inactive', 'levels' => array_fill(0, 10, 0),
    ],
    'QA-REPEAT-01' => [
        'pv' => '0.00', 'base' => 'auto', 'unilevel' => 0, 'binary' => 0,
        'status' => 'inactive', 'levels' => array_fill(0, 10, 0),
    ],
];

$products = [];

foreach ($pdo->query('SELECT * FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $products[(string) $row['sku']] = $row;
}

$missing = array_diff(array_keys($profile), array_keys($products));

if ($missing !== []) {
    fwrite(STDERR, 'Refusing: missing catalogue SKU(s): ' . implode(', ', $missing) . "\n");
    exit(1);
}

$admin = $pdo->query("SELECT id, username, role FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$actor = $admin === false ? null : [
    'id'   => (int) $admin['id'],
    'role' => (string) $admin['role'],
];

echo 'database: ' . $database . "\n";
echo 'mode: ' . ($apply ? 'APPLY' : 'dry run (nothing is written)') . "\n";
echo 'actor: ' . ($actor === null ? 'system (no admin found)' : 'admin #' . $actor['id']) . "\n\n";

$before = snapshot($pdo);
$errors = [];

foreach ($profile as $sku => $spec) {
    $existing = $products[$sku];
    $levels   = array_combine(range(1, 10), array_map('floatval', $spec['levels']));
    $data     = [
        'name'              => $existing['name'],
        'sku'               => $existing['sku'],
        'price'             => $existing['price'],
        'stock'             => $existing['stock'],
        'sort_order'        => $existing['sort_order'],
        'short_description' => $existing['short_description'],
        'description'       => $existing['description'],
        'image_url'         => $existing['image_url'],
        'status'            => $spec['status'],
        'pv'                => $spec['pv'],
        'unilevel_base'     => $spec['base'],
        'unilevel_enabled'  => $spec['unilevel'] === 1 ? '1' : '0',
        'binary_enabled'    => $spec['binary'] === 1 ? '1' : '0',
    ];

    $productErrors = Product::validate($data, (int) $existing['id']);
    $levelErrors   = ProductUnilevel::validate($levels, $spec['unilevel'] === 1);

    foreach ($productErrors + $levelErrors as $field => $message) {
        $errors[] = $sku . ' ' . $field . ': ' . $message;
    }

    echo sprintf(
        "%-14s pv=%-8s base=%-4s unilevel=%s binary=%s status=%-8s ladder=%s\n",
        $sku,
        $spec['pv'],
        $spec['base'],
        $spec['unilevel'] === 1 ? 'on' : 'off',
        $spec['binary'] === 1 ? 'on' : 'off',
        $spec['status'],
        implode('/', $spec['levels'])
    );
}

if ($errors !== []) {
    fwrite(STDERR, "\nRefusing: validation failed.\n  - " . implode("\n  - ", $errors) . "\n");
    exit(1);
}

echo "\nvalidation: clean (11 products; ladders <= 100%; binary only with P.V.)\n";

if (!$apply) {
    echo "\nDry run complete. Re-run with --apply --confirm=ecowealth_sneat to write.\n";
    exit(0);
}

$directory = dirname(__DIR__) . '/f2-20261208';

if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
    fwrite(STDERR, "Cannot create $directory\n");
    exit(1);
}

writeCsv($directory . '/catalogue-before.csv', $before);

foreach ($profile as $sku => $spec) {
    $existing = $products[$sku];
    $levels   = array_combine(range(1, 10), array_map('floatval', $spec['levels']));
    $data     = [
        'name'              => $existing['name'],
        'sku'               => $existing['sku'],
        'price'             => $existing['price'],
        'stock'             => $existing['stock'],
        'sort_order'        => $existing['sort_order'],
        'short_description' => $existing['short_description'],
        'description'       => $existing['description'],
        'image_url'         => $existing['image_url'],
        'status'            => $spec['status'],
        'pv'                => $spec['pv'],
        'unilevel_base'     => $spec['base'],
        'unilevel_enabled'  => $spec['unilevel'] === 1 ? '1' : '0',
        'binary_enabled'    => $spec['binary'] === 1 ? '1' : '0',
    ];

    Product::save($data, (int) $existing['id'], $levels, $actor);
}

$after = snapshot($pdo);
writeCsv($directory . '/catalogue-after.csv', $after);

echo "\napplied: " . count($profile) . " product(s) through Product::save()\n";
echo "snapshots: $directory/catalogue-before.csv, catalogue-after.csv\n";

echo "\nvalidation queries (each must return no rows):\n";

$violations = [
    'ladder on with no positive rate' =>
        "SELECT p.id, p.name
           FROM products p
           LEFT JOIN product_unilevel_levels l ON l.product_id = p.id
          GROUP BY p.id, p.name, p.unilevel_enabled
         HAVING p.unilevel_enabled = 1 AND COALESCE(SUM(l.percent), 0) = 0",
    'binary on with no P.V.' =>
        'SELECT id, name FROM products WHERE binary_enabled = 1 AND pv <= 0',
    'ladder over 100% or a P.V. base with no P.V.' =>
        "SELECT p.id, p.name, p.unilevel_base, p.pv, COALESCE(SUM(l.percent), 0) AS ladder_total
           FROM products p
           LEFT JOIN product_unilevel_levels l ON l.product_id = p.id
          GROUP BY p.id, p.name, p.unilevel_base, p.pv
         HAVING COALESCE(SUM(l.percent), 0) > 100
             OR (p.unilevel_base = 'pv' AND p.pv <= 0)",
];

$bad = 0;

foreach ($violations as $label => $sql) {
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    echo '  ' . $label . ': ' . count($rows) . " row(s)\n";

    foreach ($rows as $row) {
        echo '    ' . json_encode($row, JSON_UNESCAPED_SLASHES) . "\n";
    }

    $bad += count($rows);
}

echo "\ncatalogue after:\n";

foreach ($after as $row) {
    echo sprintf(
        "  #%-4d %-14s pv=%-8s base=%-4s unilevel=%s binary=%s status=%-8s ladder=%s (%s%%)\n",
        $row['id'],
        $row['sku'],
        $row['pv'],
        $row['unilevel_base'],
        (int) $row['unilevel_enabled'] === 1 ? 'on' : 'off',
        (int) $row['binary_enabled'] === 1 ? 'on' : 'off',
        $row['status'],
        $row['ladder'],
        $row['ladder_total']
    );
}

echo "\naudit rows:\n";

foreach ($pdo->query(
    "SELECT id, action, subject_id, actor_id, created_at
       FROM audit_log
      WHERE action IN ('product.unilevel.update', 'product.binary.update')
      ORDER BY id DESC
      LIMIT 20"
)->fetchAll(PDO::FETCH_ASSOC) as $row) {
    echo sprintf(
        "  #%d %-24s product=%-4d actor=%s %s\n",
        (int) $row['id'],
        (string) $row['action'],
        (int) $row['subject_id'],
        (string) ($row['actor_id'] ?? 'system'),
        (string) $row['created_at']
    );
}

echo "\n" . ($bad === 0 ? 'F2 applied cleanly: no validation violations.' : 'F2 applied with ' . $bad . ' violation(s).') . "\n";

exit($bad === 0 ? 0 : 1);

/* --------------------------------------------------------------
 *  Helpers
 * -------------------------------------------------------------- */

/** @return list<array<string, mixed>> */
function snapshot(PDO $pdo): array
{
    $rows = [];

    foreach ($pdo->query('SELECT * FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $product) {
        $ladder = $pdo->prepare('SELECT level, percent FROM product_unilevel_levels WHERE product_id = ? ORDER BY level');
        $ladder->execute([(int) $product['id']]);
        $levels = [];

        foreach ($ladder->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $levels[(int) $row['level']] = (float) $row['percent'];
        }

        $rates = [];

        for ($level = 1; $level <= 10; $level++) {
            $rates[] = (float) ($levels[$level] ?? 0);
        }

        $rows[] = [
            'id'                => (int) $product['id'],
            'sku'               => (string) $product['sku'],
            'name'              => (string) $product['name'],
            'price'             => (string) $product['price'],
            'pv'                => (string) $product['pv'],
            'unilevel_enabled'  => (int) $product['unilevel_enabled'],
            'unilevel_base'     => (string) $product['unilevel_base'],
            'binary_enabled'    => (int) $product['binary_enabled'],
            'status'            => (string) $product['status'],
            'ladder'            => implode('/', array_map(static fn (float $v): string => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.'), $rates)),
            'ladder_total'      => array_sum($rates),
        ];
    }

    return $rows;
}

/** @param list<array<string, mixed>> $rows */
function writeCsv(string $path, array $rows): void
{
    $handle = fopen($path, 'wb');

    if ($handle === false) {
        throw new RuntimeException('Cannot write ' . $path);
    }

    fputcsv($handle, ['id', 'sku', 'name', 'price', 'pv', 'unilevel_enabled', 'unilevel_base', 'binary_enabled', 'status', 'ladder', 'ladder_total']);

    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }

    fclose($handle);
}
