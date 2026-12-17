#!/usr/bin/env php
<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — Upline Support simulation (planning tool, no database)
 *
 *      php bin/upline_support_sim.php [--members=3000] [--seeds=10]
 *                                     [--mix-a=50] [--help]
 *
 *  Models the agreed Upline Support rules with the ladder from the
 *  attached image: 3 levels, 10% / 5% / 2%.
 *
 *    1. Trigger    every credited package referral commission
 *                  (direct and indirect) from a Package A/B activation.
 *    2. Payout     one pool per level = rate x the commission amount.
 *                  The pool is split among the eligible downlines of the
 *                  earning upline at that level.
 *    3. Eligible   an active downline with at least 3 directly sponsored
 *                  active members (checked at payout time).
 *    4. Funding    the company pays. The upline keeps the full commission.
 *    5. Guards     no Upline Support on Upline Support; no backfill;
 *                  an inactive upline earns no referral commission and
 *                  consumes its level (no compression); other streams off.
 *
 *  "Active" in the network simulation means the member activated a
 *  package. Inactive joiners stay in the sponsor tree and can sponsor
 *  others, but they earn no commission and are never eligible.
 *
 *  Everything is in integer centavos. The pool formula is
 *      pool = round_half_up(base x rate)
 *  and the split gives each eligible downline floor(pool / n), the first
 *  (pool mod n) downlines (lowest user id) one extra centavo.
 *
 *  The script prints fixed analysis tables plus seeded Monte Carlo
 *  networks. It never connects to the database and writes no files.
 * ============================================================== */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

/* Image ladder: level => percentage. */
const RATES_PCT = [1 => 10.0, 2 => 5.0, 3 => 2.0];

/* Same rates in thousandths of a percent: 10.000% = 10000. */
const RATE_MILLIS = [1 => 10000, 2 => 5000, 3 => 2000];

const SUPPORT_LEVELS   = 3;
const DEFAULT_MIN_DIRECTS = 3;
const REFERRAL_MAX_LEVEL  = 10;

/* Package A and B as seeded in database/seeds/004_packages.sql. */
const PACKAGES = [
    'A' => [
        'name'           => 'Package A',
        'price_cents'    => 449800,
        'direct_cents'   => 50000,
        'indirect_cents' => [
            2 => 10000, 3 => 5000, 4 => 4000, 5 => 3000,
            6 => 2000, 7 => 1000, 8 => 500, 9 => 500, 10 => 500,
        ],
    ],
    'B' => [
        'name'           => 'Package B',
        'price_cents'    => 699800,
        'direct_cents'   => 60000,
        'indirect_cents' => [
            2 => 12000, 3 => 6000, 4 => 4800, 5 => 3600,
            6 => 2400, 7 => 1200, 8 => 600, 9 => 600, 10 => 600,
        ],
    ],
];

/* ----------------------------------------------------------
 *  Small helpers
 * ---------------------------------------------------------- */

/** Round-half-up pool in centavos: base x rate (rate in millis). */
function pool_cents(int $baseCents, int $rateMillis): int
{
    return intdiv($baseCents * $rateMillis + 50000, 100000);
}

/**
 * Split one pool in centavos among n recipients.
 * The first (pool mod n) recipients (lowest id order) get one extra centavo.
 *
 * @return list<int>
 */
function split_pool(int $poolCents, int $n): array
{
    if ($n <= 0) {
        return [];
    }

    $base = intdiv($poolCents, $n);
    $rem  = $poolCents % $n;
    $out  = [];

    for ($i = 0; $i < $n; $i++) {
        $out[] = $base + ($i < $rem ? 1 : 0);
    }

    return $out;
}

function peso(int $cents, bool $decimals = true): string
{
    return '₱' . number_format($cents / 100, $decimals ? 2 : 0, '.', ',');
}

function pct(float $value, int $dp = 2): string
{
    return number_format($value, $dp) . '%';
}

/** Human label for a split: "₱33,333.34 + ₱33,333.33 ×2". */
function split_label(int $pool, int $n): string
{
    $shares = split_pool($pool, $n);
    $counts = array_count_values($shares);
    krsort($counts);

    $parts = [];

    foreach ($counts as $cents => $count) {
        $parts[] = peso((int) $cents) . ($count > 1 ? ' ×' . $count : '');
    }

    return implode(' + ', $parts);
}

/**
 * Print a plain-text table.
 *
 * @param list<string>      $headers
 * @param list<list<string>> $rows
 * @param list<int>          $rightAlign column indexes to align right
 */
function print_table(array $headers, array $rows, array $rightAlign = []): void
{
    $cols   = count($headers);
    $widths = array_map(static fn ($h): int => mb_strlen((string) $h), $headers);

    foreach ($rows as $row) {
        for ($c = 0; $c < $cols; $c++) {
            $widths[$c] = max($widths[$c], mb_strlen((string) ($row[$c] ?? '')));
        }
    }

    $rule = '+' . implode('+', array_map(static fn (int $w): string => str_repeat('-', $w + 2), $widths)) . '+';
    $right = array_flip($rightAlign);

    $format = static function (array $cells) use ($cols, $widths, $right): string {
        $parts = [];

        for ($c = 0; $c < $cols; $c++) {
            $s    = (string) ($cells[$c] ?? '');
            $pad  = $widths[$c] - mb_strlen($s);
            $body = isset($right[$c])
                ? str_repeat(' ', $pad) . $s
                : $s . str_repeat(' ', $pad);

            $parts[] = ' ' . $body . ' ';
        }

        return '|' . implode('|', $parts) . '|';
    };

    echo $rule, "\n", $format($headers), "\n", $rule, "\n";

    foreach ($rows as $row) {
        echo $format($row), "\n";
    }

    echo $rule, "\n";
}

/* ----------------------------------------------------------
 *  Seeded network simulation
 * ---------------------------------------------------------- */

/** Fenwick tree for weighted sponsor choice (preferential attachment). */
final class Fenwick
{
    /** @var list<int> */
    private array $tree;

    public function __construct(private readonly int $n)
    {
        $this->tree = array_fill(0, $n + 1, 0);
    }

    public function add(int $i, int $delta): void
    {
        for (; $i <= $this->n; $i += $i & -$i) {
            $this->tree[$i] += $delta;
        }
    }

    public function total(): int
    {
        $sum = 0;

        for ($i = $this->n; $i > 0; $i -= $i & -$i) {
            $sum += $this->tree[$i];
        }

        return $sum;
    }

    /** Smallest index whose prefix sum is >= target (1-based). */
    public function lowerBound(int $target): int
    {
        $idx = 0;
        $bit = 1;

        while (($bit << 1) <= $this->n) {
            $bit <<= 1;
        }

        for (; $bit > 0; $bit >>= 1) {
            $next = $idx + $bit;

            if ($next <= $this->n && $this->tree[$next] < $target) {
                $idx   = $next;
                $target -= $this->tree[$next];
            }
        }

        return $idx + 1;
    }
}

/**
 * Simulate one growing network.
 *
 * @param string $strategy chain | random | preferential | balanced3
 * @param int    $warmup   joiners that build the tree first; when > 0, only the
 *                         following $members joiners are measured (mature network)
 * @return array<string, mixed>
 */
function simulate_network(
    int $members,
    float $activeRate,
    int $mixAPercent,
    string $strategy,
    int $minDirects,
    int $seed,
    int $warmup = 0
): array {
    mt_srand($seed);

    $total = $warmup > 0 ? $warmup + $members : $members;

    $parent        = array_fill(0, $total + 1, 0);
    $active        = array_fill(0, $total + 1, 0);
    $eligible      = array_fill(0, $total + 1, 0);
    $activeDirects = array_fill(0, $total + 1, 0);

    /* eligibleBelow L of X = number of eligible downlines at depth L below X. */
    $eb1 = array_fill(0, $total + 1, 0);
    $eb2 = array_fill(0, $total + 1, 0);
    $eb3 = array_fill(0, $total + 1, 0);
    $eb  = [1 => &$eb1, 2 => &$eb2, 3 => &$eb3];

    $markEligible = static function (int $id) use (&$eligible, &$eb1, &$eb2, &$eb3, &$parent): void {
        if ($eligible[$id] === 1) {
            return;
        }

        $eligible[$id] = 1;

        /* This member now counts for its ancestors 1, 2 and 3 levels up. */
        $cur = $parent[$id];

        if ($cur >= 1) {
            $eb1[$cur]++;
            $up = $parent[$cur];

            if ($up >= 1) {
                $eb2[$up]++;
                $up2 = $parent[$up];

                if ($up2 >= 1) {
                    $eb3[$up2]++;
                }
            }
        }
    };

    /* Founder: member 1, no sponsor. Always active. */
    $founderPkg  = mt_rand(1, 100) <= $mixAPercent ? 'A' : 'B';
    $active[1]   = 1;
    $activations = 1;
    $revenue     = PACKAGES[$founderPkg]['price_cents'];

    if ($minDirects === 0) {
        $markEligible(1);
    }

    $fenwick    = $strategy === 'preferential' ? new Fenwick($total) : null;
    $queue      = [1];
    $qHead      = 0;
    $childCount = array_fill(0, $total + 1, 0);

    if ($fenwick !== null) {
        $fenwick->add(1, 1);
    }

    $referral       = 0;
    $support        = 0;
    $awards         = 0;
    $supportLevel   = [1 => 0, 2 => 0, 3 => 0];
    $rows           = [1 => 0, 2 => 0, 3 => 0];
    $poolsPaid      = [1 => 0, 2 => 0, 3 => 0];
    $awardsWithPool = [1 => 0, 2 => 0, 3 => 0];

    $activeThreshold = (int) round($activeRate * 1000000);

    for ($i = 2; $i <= $total; $i++) {
        /* A warm-up run builds the tree first; the books open here. */
        if ($warmup > 0 && $i === $warmup + 1) {
            $activations    = 0;
            $revenue        = 0;
            $referral       = 0;
            $support        = 0;
            $awards         = 0;
            $supportLevel   = [1 => 0, 2 => 0, 3 => 0];
            $rows           = [1 => 0, 2 => 0, 3 => 0];
            $poolsPaid      = [1 => 0, 2 => 0, 3 => 0];
            $awardsWithPool = [1 => 0, 2 => 0, 3 => 0];
        }

        /* ---- Pick the sponsor ---------------------------------- */
        if ($strategy === 'chain') {
            $sponsor = $i - 1;
        } elseif ($strategy === 'random') {
            $sponsor = mt_rand(1, $i - 1);
        } elseif ($strategy === 'preferential') {
            $sponsor = $fenwick->lowerBound(mt_rand(1, $fenwick->total()));
            $fenwick->add($sponsor, 1);   /* the sponsor gains a child */
            $fenwick->add($i, 1);         /* the new member's own weight */
        } elseif ($strategy === 'balanced3') {
            while ($childCount[$queue[$qHead]] >= 3) {
                $qHead++;
            }

            $sponsor = $queue[$qHead];
            $childCount[$sponsor]++;
            $queue[] = $i;
        } else {
            throw new InvalidArgumentException('Unknown strategy: ' . $strategy);
        }

        $parent[$i] = $sponsor;
        $pkg        = mt_rand(1, 100) <= $mixAPercent ? 'A' : 'B';

        /* ---- Inactive joiner: tree only, no money, no eligibility -- */
        if (mt_rand(1, 1000000) > $activeThreshold) {
            continue;
        }

        /* ---- Active joiner: activation and referral commissions --- */
        $active[$i] = 1;
        $activations++;
        $revenue += PACKAGES[$pkg]['price_cents'];
        $activeDirects[$sponsor]++;

        if ($minDirects === 0) {
            /* Any active member is eligible when zero directs are required. */
            $markEligible($i);
        } elseif ($active[$sponsor] === 1 && $eligible[$sponsor] === 0
            && $activeDirects[$sponsor] >= $minDirects) {
            $markEligible($sponsor);
        }

        $data = PACKAGES[$pkg];
        $cur  = $sponsor;

        for ($level = 1; $level <= REFERRAL_MAX_LEVEL && $cur >= 1; $level++) {
            if ($active[$cur] === 1) {
                $amount = $level === 1
                    ? $data['direct_cents']
                    : ($data['indirect_cents'][$level] ?? 0);

                if ($amount > 0) {
                    $referral += $amount;
                    $awards++;

                    /* Upline Support: one pool per level, paid only when
                     * the earner has at least one eligible downline there. */
                    for ($L = 1; $L <= SUPPORT_LEVELS; $L++) {
                        $n = $eb[$L][$cur];

                        if ($n > 0) {
                            $pool = pool_cents($amount, RATE_MILLIS[$L]);

                            if ($pool > 0) {
                                $support += $pool;
                                $supportLevel[$L] += $pool;
                                $rows[$L] += $n;
                                $poolsPaid[$L]++;
                                $awardsWithPool[$L]++;
                            }
                        }
                    }
                }
            }

            $cur = $parent[$cur];
        }
    }

    return [
        'activations'    => $activations,
        'revenue'        => $revenue,
        'referral'       => $referral,
        'support'        => $support,
        'awards'         => $awards,
        'supportLevel'   => $supportLevel,
        'rows'           => $rows,
        'poolsPaid'      => $poolsPaid,
        'awardsWithPool' => $awardsWithPool,
    ];
}

/**
 * Average the metrics over several seeded runs (same seeds for every scenario).
 *
 * @return array<string, mixed>
 */
function average_metrics(
    int $members,
    float $activeRate,
    int $mixAPercent,
    string $strategy,
    int $minDirects,
    int $seeds,
    int $warmup = 0
): array {
    $acc = [
        'activations'    => 0,
        'revenue'        => 0,
        'referral'       => 0,
        'support'        => 0,
        'awards'         => 0,
        'supportLevel'   => [1 => 0, 2 => 0, 3 => 0],
        'rows'           => [1 => 0, 2 => 0, 3 => 0],
        'poolsPaid'      => [1 => 0, 2 => 0, 3 => 0],
        'awardsWithPool' => [1 => 0, 2 => 0, 3 => 0],
    ];

    for ($s = 1; $s <= $seeds; $s++) {
        $r = simulate_network($members, $activeRate, $mixAPercent, $strategy, $minDirects, 100000 + $s * 7919, $warmup);

        foreach (['activations', 'revenue', 'referral', 'support', 'awards'] as $key) {
            $acc[$key] += $r[$key];
        }

        foreach (['supportLevel', 'rows', 'poolsPaid', 'awardsWithPool'] as $key) {
            for ($L = 1; $L <= SUPPORT_LEVELS; $L++) {
                $acc[$key][$L] += $r[$key][$L];
            }
        }
    }

    foreach (['activations', 'revenue', 'referral', 'support', 'awards'] as $key) {
        $acc[$key] /= $seeds;
    }

    foreach (['supportLevel', 'rows', 'poolsPaid', 'awardsWithPool'] as $key) {
        for ($L = 1; $L <= SUPPORT_LEVELS; $L++) {
            $acc[$key][$L] /= $seeds;
        }
    }

    return $acc;
}

function ratio(float $num, float $den): float
{
    return $den > 0 ? ($num / $den) * 100 : 0.0;
}

/* ----------------------------------------------------------
 *  Options
 * ---------------------------------------------------------- */

/**
 * @param list<string> $argv
 * @return array{members:int, seeds:int, mix_a:int, help:bool}
 */
function parse_options(array $argv): array
{
    $opts = ['members' => 3000, 'seeds' => 10, 'mix_a' => 50, 'help' => false];

    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            $opts['help'] = true;
            continue;
        }

        if (preg_match('/^--(members|seeds|mix-a)=(\d+)$/', $arg, $m) === 1) {
            $value = (int) $m[2];

            if ($m[1] === 'members') {
                $opts['members'] = max(50, min(100000, $value));
            } elseif ($m[1] === 'seeds') {
                $opts['seeds'] = max(1, min(100, $value));
            } else {
                $opts['mix_a'] = max(0, min(100, $value));
            }

            continue;
        }

        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }

    return $opts;
}

function print_usage(): void
{
    echo <<<TXT
Usage: php bin/upline_support_sim.php [options]

  --members=N   members per simulated network (50-100000, default 3000)
  --seeds=N     seeded runs averaged per scenario (1-100, default 10)
  --mix-a=P     percent of joiners who pick Package A (0-100, default 50)
  --help        this text

The ladder is fixed to the attached image: 3 levels, 10% / 5% / 2%,
one pool per level, required active directs = 3, company-funded.

TXT;
}

/* ----------------------------------------------------------
 *  Main
 * ---------------------------------------------------------- */

$opts    = parse_options($argv);

if ($opts['help']) {
    print_usage();
    exit(0);
}

$members = $opts['members'];
$seeds   = $opts['seeds'];
$mixA    = $opts['mix_a'];

echo "UPLINE SUPPORT SIMULATION — image ladder (3 levels: 10% / 5% / 2%)\n";
echo str_repeat('=', 78), "\n\n";
echo "No database, no live data. All amounts in Philippine pesos (₱).\n";
echo "Rules: one pool per level, paid by the company, split among active downlines\n";
echo "that each have at least ", DEFAULT_MIN_DIRECTS, " directly sponsored active members.\n";
echo "Trigger: every credited package referral commission (direct + indirect).\n";
echo "No Upline Support on Upline Support. No backfill. Other bonus streams are off.\n";

/* ==========================================================
 *  1. Hard ceiling per package activation
 * ========================================================== */

echo "\n\n1. HARD CEILING PER PACKAGE ACTIVATION (full 10-level referral chain)\n";
echo str_repeat('-', 78), "\n";

$ceilingRows = [];

foreach (PACKAGES as $p) {
    $referral = $p['direct_cents'] + array_sum($p['indirect_cents']);
    $support  = 0;

    $awards = array_merge([$p['direct_cents']], array_values($p['indirect_cents']));

    foreach ($awards as $amount) {
        for ($L = 1; $L <= SUPPORT_LEVELS; $L++) {
            $support += pool_cents($amount, RATE_MILLIS[$L]);
        }
    }

    $total = $referral + $support;

    $ceilingRows[] = [
        $p['name'],
        peso($p['price_cents']),
        peso($referral),
        peso($support),
        pct(ratio($support, $referral)),
        pct(ratio($support, $p['price_cents'])),
        pct(ratio($total, $p['price_cents'])),
    ];
}

print_table(
    ['Package', 'Price', 'Referral paid', 'Max Upline Support', 'Support / Referral', 'Support / Revenue', 'Total payout / Revenue'],
    $ceilingRows,
    [1, 2, 3, 4, 5, 6]
);

echo "\nMax assumes all 10 referral levels are credited and every triggering award\n";
echo "has at least one eligible downline at each of the 3 levels. The support\n";
echo "ceiling is 17.00% of the referral commissions actually credited, because\n";
echo "the three pools are 10% + 5% + 2% of each commission.\n";

/* ==========================================================
 *  2. The attached image: ₱1,000,000 earning
 * ========================================================== */

echo "\n\n2. THE IMAGE EXAMPLE — ₱1,000,000 EARNING, ONE POOL PER LEVEL\n";
echo str_repeat('-', 78), "\n";

$earningCents = 100000000; // ₱1,000,000.00
$exampleRows  = [];
$poolTotal    = 0;

for ($L = 1; $L <= SUPPORT_LEVELS; $L++) {
    $pool = pool_cents($earningCents, RATE_MILLIS[$L]);
    $poolTotal += $pool;

    $exampleRows[] = [
        'Level ' . $L,
        number_format(RATES_PCT[$L], 2) . '%',
        peso($pool),
        split_label($pool, 1),
        split_label($pool, 3),
        split_label($pool, 10),
    ];
}

$exampleRows[] = [
    'Total',
    '17.00%',
    peso($poolTotal),
    peso(pool_cents($earningCents, 10000) + pool_cents($earningCents, 5000) + pool_cents($earningCents, 2000)),
    'same total',
    'same total',
];

print_table(
    ['Level', 'Rate', 'Level pool', '1 eligible downline', '3 eligible downlines (split)', '10 eligible downlines (split)'],
    $exampleRows,
    [1, 2, 3]
);

echo "\nThe total extra cost is fixed at ₱170,000 (17.00%) once each level has at\n";
echo "least one eligible downline. More eligible downlines split the same pool\n";
echo "into smaller shares; they never raise the total. The '4,898' hearts in the\n";
echo "image are treated as decoration. If 4,898 level-1 downlines were all\n";
echo "eligible, the ₱100,000 pool would give each about ₱20.42.\n";
echo "Smallest shape that pays all 3 levels: 10 active members below the earner\n";
echo "(one level-1 member with 3 active directs; one of those level-2 members\n";
echo "with 3 active directs; one of those level-3 members with 3 active directs).\n";

/* Reference only: per-person full rate (not the agreed rule). */
echo "\nREFERENCE ONLY — what the image would cost if every eligible downline\n";
echo "received the full rate itself (no pooling). Not the agreed rule:\n";

$referenceRows = [];

foreach ([[1, 1, 1], [3, 3, 3], [3, 9, 27]] as [$l1, $l2, $l3]) {
    $cost = $l1 * pool_cents($earningCents, RATE_MILLIS[1])
        + $l2 * pool_cents($earningCents, RATE_MILLIS[2])
        + $l3 * pool_cents($earningCents, RATE_MILLIS[3]);

    $referenceRows[] = [
        "{$l1} / {$l2} / {$l3}",
        peso($cost),
        pct(ratio($cost, $earningCents)),
    ];
}

print_table(
    ['Eligible downlines L1 / L2 / L3', 'Full-rate payout', '% of the ₱1,000,000 earning'],
    $referenceRows,
    [1, 2]
);

echo "\nThe 3 / 9 / 27 row is a full 3-wide tree (120 active members below the\n";
echo "earner). There the full-rate reading pays 129% of the earning itself.\n";

/* ==========================================================
 *  3. Simulated growing networks
 * ========================================================== */

echo "\n\n3. SIMULATED NETWORKS (seeded Monte Carlo)\n";
echo str_repeat('-', 78), "\n";
echo "Members per network: ", number_format($members), "   Seeds averaged: {$seeds}   Package mix: {$mixA}% A / ", (100 - $mixA), "% B\n";
echo "Required active directs: ", DEFAULT_MIN_DIRECTS, "   Image ladder: 3 levels, 10% / 5% / 2%, one pool per level\n";
echo "Strategies: Chain = each new member joins under the previous member.\n";
echo "            Random = sponsor picked uniformly from all current members.\n";
echo "            Preferential = chance grows with current direct recruits (1 + directs).\n";
echo "            Balanced 3-wide = breadth-first fill, max 3 direct recruits each.\n";
echo "            'Mature' rows build a full warm-up tree of the same size first, then\n";
echo "            measure the next batch of joiners on that established network.\n";
echo "'Active' = the joiner activated a package. Inactive joiners stay in the tree,\n";
echo "earn no commission and do not count as active directs or eligible downlines.\n";
echo "Money columns are in ₱, rounded to the nearest peso; ratios are exact averages.\n\n";

$scenarios = [
    ['Chain',        'chain',        1.00, 0],
    ['Chain',        'chain',        0.70, 0],
    ['Random',       'random',       1.00, 0],
    ['Random',       'random',       0.70, 0],
    ['Preferential', 'preferential', 1.00, 0],
    ['Preferential', 'preferential', 0.70, 0],
    ['Balanced 3-wide', 'balanced3', 1.00, 0],
    ['Balanced 3-wide', 'balanced3', 0.70, 0],
    ['Random — mature', 'random', 1.00, $members],
    ['Preferential — mature', 'preferential', 1.00, $members],
];

$moneyRows = [];
$poolRows  = [];
$main      = [];

foreach ($scenarios as [$label, $strategy, $rate, $warmup]) {
    $m = average_metrics($members, $rate, $mixA, $strategy, DEFAULT_MIN_DIRECTS, $seeds, $warmup);
    $main[] = ['label' => $label, 'rate' => $rate, 'm' => $m];

    $moneyRows[] = [
        $label . ($warmup > 0 ? ' *' : ''),
        number_format($rate * 100, 0) . '%',
        number_format($m['activations'], 0),
        number_format($m['revenue'] / 100, 0),
        number_format($m['referral'] / 100, 0),
        number_format($m['support'] / 100, 0),
        pct(ratio($m['support'], $m['referral'])),
        pct(ratio($m['support'], $m['revenue'])),
        pct(ratio($m['referral'] + $m['support'], $m['revenue'])),
    ];

    $paidRates = [];
    $avgEligible = [];
    $avgShare = [];

    for ($L = 1; $L <= SUPPORT_LEVELS; $L++) {
        $paidRates[] = $m['awards'] > 0
            ? pct(($m['awardsWithPool'][$L] / $m['awards']) * 100, 1)
            : '—';

        $avgEligible[] = $m['poolsPaid'][$L] > 0
            ? number_format($m['rows'][$L] / $m['poolsPaid'][$L], 1)
            : '—';

        $avgShare[] = $m['rows'][$L] > 0
            ? peso((int) round($m['supportLevel'][$L] / $m['rows'][$L]))
            : '—';
    }

    $poolRows[] = [
        $label . ($warmup > 0 ? ' *' : ''),
        number_format($rate * 100, 0) . '%',
        number_format($m['awards'], 0),
        implode(' / ', $paidRates),
        implode(' / ', $avgEligible),
        implode(' / ', $avgShare),
    ];
}

echo "3A. Money\n";
print_table(
    ['Strategy', 'Active', 'Activations', 'Revenue ₱', 'Referral ₱', 'Support ₱', 'Support/Referral', 'Support/Revenue', 'Payout/Revenue'],
    $moneyRows,
    [1, 2, 3, 4, 5, 6, 7, 8]
);

echo "\n3B. Where the support comes from\n";
print_table(
    ['Strategy', 'Active', 'Referral awards', 'Paid-pool rate L1/L2/L3', 'Eligible per paid pool L1/L2/L3', 'Avg share per recipient L1/L2/L3'],
    $poolRows,
    [1, 2, 3]
);

echo "\n* Mature rows: a warm-up tree of the same size is built first; only the next\n";
echo "  batch of joiners is measured.\n";
echo "Paid-pool rate = share of referral awards whose Upline Support pool had at\n";
echo "least one eligible downline at that level. Avg share = pool ÷ eligible count.\n";

/* ==========================================================
 *  4. Sensitivity to the required-active-directs field
 * ========================================================== */

echo "\n\n4. FILTER SENSITIVITY — the adjustable 'required active directs' field\n";
echo str_repeat('-', 78), "\n";
echo "Strategies: Random sponsor and Chain, ", number_format($members), " members, ", $seeds, " seeds, ", $mixA, "% Package A, 100% active.\n";
echo "Agreed default for the image plan: 3 active direct members.\n\n";

$thresholds   = [0, 1, 2, 3, 5];
$sensitivity  = [];

foreach (['random' => 'Random', 'chain' => 'Chain'] as $strategy => $label) {
    foreach ($thresholds as $threshold) {
        $m = average_metrics($members, 1.00, $mixA, $strategy, $threshold, $seeds);

        $paidRates = [];

        for ($L = 1; $L <= SUPPORT_LEVELS; $L++) {
            $paidRates[] = $m['awards'] > 0
                ? pct(($m['awardsWithPool'][$L] / $m['awards']) * 100, 1)
                : '—';
        }

        $sensitivity[] = [
            $label,
            (string) $threshold,
            pct(ratio($m['support'], $m['referral'])),
            pct(ratio($m['support'], $m['revenue'])),
            implode(' / ', $paidRates),
        ];
    }
}

print_table(
    ['Strategy', 'Required directs', 'Support / Referral', 'Support / Revenue', 'Paid-pool rate L1/L2/L3'],
    $sensitivity,
    [1, 2, 3]
);

/* ==========================================================
 *  5. Verdict from the simulation
 * ========================================================== */

$full100  = [];
$full70   = [];

foreach ($main as $row) {
    if (abs($row['rate'] - 1.00) < 0.0001) {
        $full100[] = $row;
    } else {
        $full70[] = $row;
    }
}

$min100 = null;
$max100 = null;
$min70  = null;
$max70  = null;

foreach ($full100 as $row) {
    $v = ratio($row['m']['support'], $row['m']['referral']);

    if ($min100 === null || $v < $min100['v']) {
        $min100 = ['label' => $row['label'], 'v' => $v];
    }

    if ($max100 === null || $v > $max100['v']) {
        $max100 = ['label' => $row['label'], 'v' => $v];
    }
}

foreach ($full70 as $row) {
    $v = ratio($row['m']['support'], $row['m']['referral']);

    if ($min70 === null || $v < $min70['v']) {
        $min70 = ['label' => $row['label'], 'v' => $v];
    }

    if ($max70 === null || $v > $max70['v']) {
        $max70 = ['label' => $row['label'], 'v' => $v];
    }
}

echo "\n\n5. WHAT THIS SAYS ABOUT OVER-PAYOUT\n";
echo str_repeat('-', 78), "\n";
echo "• Hard ceiling: Upline Support can never exceed 17.00% of the referral\n";
echo "  commissions that trigger it. With the current packages and a full\n";
echo "  10-level chain that is at most ₱130.05 per Package A activation and\n";
echo "  ₱156.06 per Package B activation.\n";
echo "• Extra cost on revenue: at most 2.89% (Package A) or 2.23% (Package B)\n";
echo "  of the activation price, on top of the referral payouts.\n";
echo "• In the 100%-active simulations the support ratio ranged from\n";
echo "  ", pct($min100['v']), " (", $min100['label'], ") to ", pct($max100['v']), " (", $max100['label'], ") of referral commissions.\n";
echo "  At 70% activation it ranged from ", pct($min70['v']), " (", $min70['label'], ") to ", pct($max70['v']), " (", $max70['label'], ").\n";
echo "• The 3-direct-active filter lowers how often a pool is paid. It does\n";
echo "  not raise the 17% ceiling. In a pure chain at 3 required directs the\n";
echo "  support is ₱0. Even at 0 required directs a chain pays only 12.16%,\n";
echo "  because the newest member has no downlines yet for the top two pools\n";
echo "  on the sponsor's direct commission. The 17% ceiling needs a mature\n";
echo "  downline at all three levels for every triggering award.\n";
echo "• The unbounded over-payout exists only if each downline receives the\n";
echo "  full rate itself (reference table: 129% of the earning in a saturated\n";
echo "  3-wide tree). One pool per level removes that risk.\n";
