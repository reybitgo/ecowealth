<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — General Harvest gate audit (plan Phase 26B, P26B-T7)
 *
 *      php bin/harvest_gate_audit.php [flags]
 *      bin\harvest_gate_audit.cmd [flags]          (Windows launcher)
 *
 *  The **read-only** measurement of the Phase 26 change. It answers,
 *  for every member, the five questions 26A has to decide on:
 *
 *    • is the member an active buyer (spec §2)?
 *    • how many direct active buyers do they hold (spec §3.1)?
 *    • what is their qualification instant — the later of their own
 *      activation and their third direct's (spec §3.3)?
 *    • are they in the queue today?
 *    • would the new rule queue them?
 *
 *  and then prints the **difference** between the queue that exists
 *  and the queue the spec describes:
 *
 *    missing  would qualify under the new rule and have no position;
 *    extra    hold a position and would not qualify (not a buyer, or
 *             below the gate, or not a member at all);
 *    instant  hold a position and qualify, but the recorded
 *             `qualified_at` is not the qualification instant.
 *
 *  It never writes: no queue row, no counter, no award, no wallet
 *  movement, no audit row, and no lock that a live path waits on. A
 *  run on a production copy is a read; the arm decides on the numbers.
 *
 *  It is the evidence 26A signs against and the report
 *  `docs/harvest-go-live-analysis.md` quotes. It is not a repair
 *  tool: positions are never renumbered or moved by 26B, and the seed
 *  and rebuild stay where they are until 26E.
 *
 *  Flags:
 *    --limit=N       per-member rows to print, 1–5000 (default 500).
 *                    The counts are always complete.
 *    --summary       counts only — no per-member table.
 *    --json          machine-readable payload (stable, sorted by id).
 *    --help          this text.
 *
 *  Exit codes: 0 no difference (the queue matches the rule); 1 a
 *  difference (missing, extra or an instant that differs); 2
 *  environment (database unreachable, tables missing). Nothing is
 *  written on any of the three.
 * ============================================================== */

$root = dirname(__DIR__);

require_once $root . '/app/config.php';
require_once $root . '/app/helpers.php';
require_once $root . '/app/autoload.php';
require_once $root . '/app/database.php';

date_default_timezone_set(APP_TIMEZONE);

/* --------------------------------------------------------------
 *  Options
 * -------------------------------------------------------------- */

/**
 * @return array{limit:int, summary:bool, json:bool, help:bool}
 */
function harvest_gate_audit_options(): array
{
    $options = [
        'limit'   => 500,
        'summary' => false,
        'json'    => false,
        'help'    => false,
    ];

    $parsed = getopt('', ['limit:', 'summary', 'json', 'help']);

    if (!is_array($parsed)) {
        return $options;
    }

    foreach (['summary', 'json', 'help'] as $flag) {
        $options[$flag] = isset($parsed[$flag]);
    }

    if (isset($parsed['limit']) && is_string($parsed['limit'])) {
        /* A malformed or out-of-range limit is clamped, never
         * trusted — the same rule the other jobs use. */
        $options['limit'] = max(1, min(5000, (int) $parsed['limit']));
    }

    return $options;
}

function harvest_gate_audit_usage(): string
{
    return implode(PHP_EOL, [
        'EcoWealth General Harvest gate audit (read only)',
        '',
        'Usage: php bin/harvest_gate_audit.php [flags]',
        '',
        '  --limit=N   per-member rows to print, 1–5000 (default 500)',
        '  --summary   counts only — no per-member table',
        '  --json      machine-readable payload, sorted by member id',
        '  --help      this text',
        '',
        'For every member it reports: active buyer (yes/no), direct active',
        'buyers, the qualification instant, whether they hold a position, and',
        'whether the new rule would queue them. Then it prints the difference:',
        '',
        '  missing  would qualify under the rule and have no position',
        '  extra    hold a position and would not qualify',
        '  instant  hold a position, qualify, but `qualified_at` differs',
        '',
        'It writes nothing — no queue row, no counter, no award, no wallet',
        'movement. Run it before 26A decides, and again after 26E.',
        '',
        'Exit codes: 0 no difference, 1 a difference, 2 environment',
        '(database unreachable, tables missing).',
        '',
        'The rule is the spec\'s (docs/general-harvest.md §2–§3):',
        'an active buyer — an approved activation that carries a package,',
        'with activated_at set — who holds at least team_harvest_qualify_directs',
        'direct active buyers. `member_status` is not read: a paid member who',
        'is later suspended keeps the purchase, the position and the count.',
    ]);
}

/* --------------------------------------------------------------
 *  Output
 * -------------------------------------------------------------- */

/**
 * @param array<string, mixed> $options
 * @param list<string> $lines
 * @param array<string, mixed> $payload
 */
function harvest_gate_audit_emit(array $options, array $lines, array $payload): void
{
    if ($options['json']) {
        echo json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . PHP_EOL;

        return;
    }

    echo implode(PHP_EOL, $lines) . PHP_EOL;
}

/** @param array<string, mixed> $payload */
function harvest_gate_audit_summary_line(array $payload): string
{
    if (($payload['ok'] ?? false) !== true && !isset($payload['counts'])) {
        return '[FAIL ] ' . (string) ($payload['error'] ?? 'the audit refused');
    }

    $counts = (array) ($payload['counts'] ?? []);

    return sprintf(
        '[%s] members=%d buyers=%d would=%d queued=%d missing=%d extra=%d instant=%d',
        ($payload['ok'] ?? false) === true ? 'OK   ' : 'CHECK',
        (int) ($counts['members'] ?? 0),
        (int) ($counts['buyers'] ?? 0),
        (int) ($counts['would_queue'] ?? 0),
        (int) ($counts['queued'] ?? 0),
        (int) ($counts['missing'] ?? 0),
        (int) ($counts['extra'] ?? 0),
        (int) ($counts['instant'] ?? 0)
    );
}

/* --------------------------------------------------------------
 *  The human report
 * -------------------------------------------------------------- */

/**
 * @param array<string, mixed> $payload
 * @return list<string>
 */
function harvest_gate_audit_format(array $payload): array
{
    $counts = (array) $payload['counts'];
    $queue  = (array) $payload['queue'];

    $lines = [
        'EcoWealth General Harvest — gate audit (read only; nothing is written)',
        '  database:   ' . (string) $payload['database'],
        '  gate:       ' . (int) $payload['gate'] . ' direct active buyer(s) per member',
        '  rule:       an active buyer with ' . (int) $payload['gate']
            . ' or more direct active buyers',
        '',
        '  queue:      ' . (int) $queue['queued'] . ' position(s)'
            . (($queue['positions'] ?? 0) > 0 ? ' · highest #' . (int) $queue['positions'] : ''),
        '  marker:     ' . ((string) ($queue['baseline'] ?? '') === ''
            ? 'not seeded — the live hook is inert, so nobody is queued (Rule 2)'
            : (string) $queue['baseline'] . ' (team_harvest_ledger_since)'),
        '',
        '  members:    ' . (int) $counts['members'] . ' account(s) · '
            . (int) $counts['buyers'] . ' active buyer(s) · '
            . (int) $counts['would_queue'] . ' would qualify',
        '  difference: ' . (int) $counts['missing'] . ' missing · '
            . (int) $counts['extra'] . ' extra · '
            . (int) $counts['instant'] . ' instant',
    ];

    if (($payload['ok'] ?? false) === true) {
        $lines[] = '';
        $lines[] = 'The queue matches the rule: every position is held by a member the new';
        $lines[] = 'gate would queue, at the instant it would record, and nobody is missing.';

        return $lines;
    }

    $lines[] = '';
    $lines[] = 'The queue does NOT match the rule (spec §3). Nothing was changed:';

    /* ASCII placeholders in the table: sprintf pads by bytes, so a
     * multi-byte dash would shift the columns. */
    $lines[] = '  verdict  pos    user                buyer directs instant             stored              note';

    foreach ((array) $payload['members'] as $row) {
        if ((string) $row['verdict'] === 'ok') {
            continue;
        }

        $lines[] = sprintf(
            '  %-8s %-6s @%-18s %-5s %-7s %-19s %-19s %s',
            (string) $row['verdict'],
            $row['position'] === null ? '-' : '#' . (string) $row['position'],
            (string) $row['username'],
            $row['buyer'] === true ? 'yes' : 'no',
            (int) $row['directs'],
            (string) ($row['instant'] ?? '-'),
            (string) ($row['stored'] ?? '-'),
            (string) $row['reason']
        );
    }

    $lines[] = '';
    $lines[] = 'On an unarmed installation the fix is the reset + seed + launch (plan §11);';
    $lines[] = 'do not patch the queue, and never renumber a position.';

    if (($payload['truncated'] ?? false) === true) {
        $lines[] = '  … the table lists the first ' . (int) $payload['limit']
            . ' row(s), differences first; the counts above are complete.';
    }

    return $lines;
}

/* --------------------------------------------------------------
 *  The audit
 * -------------------------------------------------------------- */

/**
 * @param array{limit:int, summary:bool, json:bool, help:bool} $options
 * @return array{0:int, 1:array<string, mixed>} exit code and payload
 */
function harvest_gate_audit_run(array $options): array
{
    $queue = new HarvestQueue();
    $gate  = $queue->gateCount();
    $shape = $queue->stats();

    $members = db()->query('SELECT id, username, role FROM users ORDER BY id')->fetchAll();

    $rows   = [];
    $counts = [
        'members'      => 0,
        'buyers'       => 0,
        'would_queue'  => 0,
        'queued'       => (int) $shape['queued'],
        'missing'      => 0,
        'extra'        => 0,
        'instant'      => 0,
        'ok'           => 0,
    ];

    foreach ($members as $member) {
        $id      = (int) $member['id'];
        $role    = (string) $member['role'];
        $buyer    = $role === 'member' && $queue->isActiveBuyer($id);
        $directs = $role === 'member' ? $queue->activeDirects($id) : [];
        $instant = $buyer ? $queue->qualificationInstant($id) : null;
        $row      = $queue->row($id);
        $stored   = $row === null ? null : (string) $row['qualified_at'];
        $position = $row === null ? null : (int) $row['position'];

        $verdict = 'ok';
        $reason  = '';

        if ($instant !== null && $row === null) {
            $verdict = 'missing';
            $reason  = 'would qualify, no position';
        } elseif ($row !== null && $role !== 'member') {
            $verdict = 'extra';
            $reason  = 'queued account is not a member';
        } elseif ($row !== null && $instant === null) {
            $verdict = 'extra';
            $reason  = $buyer ? 'below the gate' : 'not an active buyer';
        } elseif ($row !== null && $stored !== $instant) {
            $verdict = 'instant';
            $reason  = 'recorded instant differs';
        }

        $counts['members']++;

        if ($buyer) {
            $counts['buyers']++;
        }

        if ($instant !== null) {
            $counts['would_queue']++;
        }

        $counts[$verdict]++;

        $rows[] = [
            'user_id'      => $id,
            'username'     => (string) $member['username'],
            'role'         => $role,
            'buyer'        => $buyer,
            'directs'      => count($directs),
            'instant'      => $instant,
            'queued'       => $row !== null,
            'position'     => $position,
            'stored'       => $stored,
            'verdict'      => $verdict,
            'reason'       => $reason,
        ];
    }

    /* Differences first — the table is what an operator acts on — then
     * the compliant members, each by id, so two runs against the same
     * data are byte-identical (P26B-T16). */
    $rank = ['missing' => 0, 'extra' => 1, 'instant' => 2, 'ok' => 3];

    usort($rows, static fn (array $a, array $b): int =>
        [$rank[$a['verdict']] ?? 9, $a['user_id']]
        <=> [$rank[$b['verdict']] ?? 9, $b['user_id']]);

    $differences = ($counts['missing'] + $counts['extra'] + $counts['instant']) === 0;
    $exit        = $differences ? 0 : 1;

    $payload = [
        'ok'         => $differences,
        'read_only'  => true,
        'phase'      => '26B',
        'database'   => DB_NAME,
        'gate'       => $gate,
        'queue'      => [
            'queued'    => (int) $shape['queued'],
            'positions' => (int) $shape['positions'],
            'next'      => (int) $shape['next'],
            'seeded'    => (bool) $shape['seeded'],
            'baseline'  => $shape['baseline'],
        ],
        'counts'     => $counts,
        'limit'      => (int) $options['limit'],
        'truncated'  => count($rows) > $options['limit'],
        'members'    => array_slice($rows, 0, $options['limit']),
        'exit'       => $exit,
    ];

    return [$exit, $payload];
}

/* --------------------------------------------------------------
 *  Dispatch
 * -------------------------------------------------------------- */

$options = harvest_gate_audit_options();

if ($options['help']) {
    echo harvest_gate_audit_usage() . PHP_EOL;
    exit(0);
}

try {
    /* Probe the connection before db() is touched: db() answers a failed
     * connection with an HTML page and exit 0, which an audit cannot tell
     * from "no difference" (plan §14.10: an unreachable database exits 2).
     * The outer catch turns this PDOException into that exit code. */
    new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $tables = (int) db()->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME IN ('users', 'activations', 'harvest_queue', 'team_harvest_awards')"
    )->fetchColumn();

    if ($tables !== 4) {
        $message = 'The Harvest tables are missing; apply migration 024_team_harvest.sql.';

        if ($options['json'] !== true) {
            fwrite(STDERR, $message . PHP_EOL);
        }

        harvest_gate_audit_emit(
            $options,
            ['General Harvest gate audit FAILED', '  ' . $message],
            ['ok' => false, 'read_only' => true, 'error' => $message]
        );
        exit(2);
    }

    [$exit, $payload] = harvest_gate_audit_run($options);

    /* --json always wins: it is the machine-readable form, and a
     * caller that asks for both wants the payload. */
    if ($options['summary'] && !$options['json']) {
        echo harvest_gate_audit_summary_line($payload) . PHP_EOL;
    } else {
        harvest_gate_audit_emit($options, harvest_gate_audit_format($payload), $payload);
    }
} catch (PDOException $e) {
    $message = 'The gate audit could not reach the database: ' . $e->getMessage();

    if ($options['json'] !== true) {
        fwrite(STDERR, $message . PHP_EOL);
    }

    harvest_gate_audit_emit(
        $options,
        ['General Harvest gate audit FAILED', '  ' . $message],
        ['ok' => false, 'read_only' => true, 'error' => $message]
    );
    exit(2);
} catch (Throwable $e) {
    $message = 'The gate audit failed: ' . $e->getMessage();

    if ($options['json'] !== true) {
        fwrite(STDERR, $message . PHP_EOL);
    }

    harvest_gate_audit_emit(
        $options,
        ['General Harvest gate audit FAILED', '  ' . $message],
        ['ok' => false, 'read_only' => true, 'error' => $message]
    );
    exit(1);
}

exit($exit);
