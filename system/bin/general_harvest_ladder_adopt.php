<?php
declare(strict_types=1);

/* ==============================================================
 *  general_harvest_ladder_adopt.php — adopt a board's frozen ladder
 *  (migration 028, G-01, QA24-27)
 *
 *  The one repair path for a board armed before
 *  `general_harvest_board.ladder_hash` existed: it records the digest
 *  of the ten stored amounts so `GeneralHarvestService::reconcile()`
 *  can compare the ladder **by value** instead of by row stamps.
 *
 *  It is not a backfill. It refuses unless the audit trail proves no
 *  audited ladder save changed an amount after the arm: every
 *  `general_harvest.ladder.update` row written after the arm must carry
 *  identical `levels` snapshots and no `levels.*` change — the card may
 *  move the switch or the depth in the same save — which is exactly what
 *  the pre-fix settings card recorded when it re-stamped the ten
 *  identical amounts (G-01).
 *
 *  Usage:  php bin/general_harvest_ladder_adopt.php --dry-run
 *          php bin/general_harvest_ladder_adopt.php
 *
 *  Exit:   0  adopted, or a clean dry run
 *          1  refused — nothing was written
 *          2  the environment cannot run it (no column, no tables, no DB)
 *
 *  It moves no money and writes no ladder row: the digest and one
 *  `general_harvest.ladder.adopt` audit row, in one transaction.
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

/** @return array{dry-run:bool, json:bool, quiet:bool, help:bool} */
function general_harvest_adopt_options(): array
{
    $options = [
        'dry-run' => false,
        'json'    => false,
        'quiet'   => false,
        'help'    => false,
    ];

    $parsed = getopt('', ['dry-run', 'json', 'quiet', 'help']);

    if (!is_array($parsed)) {
        return $options;
    }

    foreach (array_keys($options) as $flag) {
        $options[$flag] = isset($parsed[$flag]);
    }

    return $options;
}

function general_harvest_adopt_usage(): string
{
    return implode(PHP_EOL, [
        'EcoWealth General Harvest ladder adoption — record the armed digest',
        '',
        'Usage: php bin/general_harvest_ladder_adopt.php [flags]',
        '',
        '  --dry-run   print the decision and the evidence; write nothing',
        '  --json      the documented summary only (adopted, ladder_hash, evidence)',
        '  --quiet     only the one-line summary',
        '  --help      this text',
        '',
        'For a board armed before migration 028 added `ladder_hash`: run the',
        'dry run, read the evidence, then run it once more without --dry-run.',
        '',
        '  php bin/general_harvest_ladder_adopt.php --dry-run',
        '  php bin/general_harvest_ladder_adopt.php',
        '',
        'It refuses unless every general_harvest.ladder.update audit row written',
        'after the arm changes no ladder amount — its `levels` snapshots match',
        'and no `levels.*` key is in `changes`. A ladder that did change is never',
        'blessed: compare the amounts with the audit trail, or re-arm after a',
        'business reset on the ladder you choose (D-23).',
        '',
        'A board that already carries a digest is refused: the adoption is a',
        'one-off repair, not a way to overwrite a mismatch.',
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
function general_harvest_adopt_emit(array $options, array $lines, array $payload): void
{
    if ($options['quiet']) {
        echo general_harvest_adopt_summary_line($payload) . PHP_EOL;

        return;
    }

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
function general_harvest_adopt_summary_line(array $payload): string
{
    if (($payload['ok'] ?? true) !== true) {
        return '[FAIL ] ' . (string) ($payload['error'] ?? 'the job refused');
    }

    return sprintf(
        '[%s] %s %s',
        ($payload['dry_run'] ?? false) === true ? 'DRY  ' : 'OK   ',
        ($payload['adopted'] ?? false) === true ? 'adopted' : 'not adopted',
        (string) ($payload['ladder_hash'] ?? '')
    );
}

/* --------------------------------------------------------------
 *  The human report
 * -------------------------------------------------------------- */

/**
 * @param array<string, mixed> $result the service's adoptLadder() answer
 * @return list<string>
 */
function general_harvest_adopt_format(array $result): array
{
    $dry = ($result['dry_run'] ?? false) === true;

    $lines = [
        'EcoWealth General Harvest ladder adoption' . ($dry ? ' (dry run — nothing is written)' : ''),
        '  database:    ' . DB_NAME . ' (' . DB_HOST . ')',
        '  board:       armed ' . (string) $result['armed_at']
            . ' · baseline_n = ' . (int) $result['baseline_n']
            . ' · settled_n = ' . (int) $result['settled_n'],
        '  evidence:    ' . general_harvest_adopt_evidence($result),
        '  fingerprint: ' . (string) $result['ladder_hash'],
    ];

    if ($dry) {
        $lines[] = '  audit:       none (a dry run writes nothing)';
        $lines[] = '';
        $lines[] = 'Nothing was written. Run it again without --dry-run to record the digest.';

        return $lines;
    }

    $lines[] = '  audit:       #' . (int) $result['audit_id'] . ' ' . GeneralHarvestService::AUDIT_ADOPT;
    $lines[] = '';
    $lines[] = 'The board now carries the digest. Run php bin/wallet_reconcile.php to confirm;';
    $lines[] = 'a restamp of identical amounts is no longer a change, a different amount still is.';

    return $lines;
}

/** @param array<string, mixed> $result */
function general_harvest_adopt_evidence(array $result): string
{
    $ids = array_map('intval', (array) $result['ladder_audit_ids']);
    $arm = $result['arm_audit_id'];

    $text = 'arm audit ' . ($arm === null ? '(none; the arm instant is the anchor)' : '#' . (int) $arm);

    if ($ids === []) {
        return $text . ' · no ladder save after the arm';
    }

    return $text . ' · ' . count($ids) . ' ladder save(s) after the arm, none changed an amount (#'
        . implode(', #', $ids) . ')';
}

/* --------------------------------------------------------------
 *  Run
 * -------------------------------------------------------------- */

$options = general_harvest_adopt_options();

if ($options['help']) {
    echo general_harvest_adopt_usage() . PHP_EOL;
    exit(0);
}

/* The column is the migration's product: without it there is nothing to
 * write and `GeneralHarvestBoard::state()` cannot even be read. */
try {
    $column = (int) db()->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'general_harvest_board'
            AND COLUMN_NAME = 'ladder_hash'"
    )->fetchColumn();
} catch (PDOException $e) {
    $message = 'The General Harvest ladder adoption could not reach the database: ' . $e->getMessage();

    if (!$options['json']) {
        fwrite(STDERR, $message . PHP_EOL);
    }

    general_harvest_adopt_emit($options, ['General Harvest ladder adoption — FAILED', '  ' . $message], [
        'ok' => false, 'error' => $message,
    ]);
    exit(2);
}

if ($column !== 1) {
    $message = 'general_harvest_board.ladder_hash is missing;'
        . ' apply database/migrations/028_general_harvest_ladder_hash.sql first.';

    if (!$options['json']) {
        fwrite(STDERR, $message . PHP_EOL);
    }

    general_harvest_adopt_emit($options, ['General Harvest ladder adoption — FAILED', '  ' . $message], [
        'ok' => false, 'error' => $message,
    ]);
    exit(2);
}

try {
    $result  = (new GeneralHarvestService())->adoptLadder($options['dry-run']);
    $payload = ['ok' => true] + $result;

    general_harvest_adopt_emit($options, general_harvest_adopt_format($result), $payload);
    exit(0);
} catch (GeneralHarvestException $e) {
    $message = $e->getMessage();

    if (!$options['json']) {
        fwrite(STDERR, 'General Harvest ladder adoption refused (' . $e->reason . '): ' . $message . PHP_EOL);
    }

    general_harvest_adopt_emit(
        $options,
        [
            'EcoWealth General Harvest ladder adoption — REFUSED (' . $e->reason . ')',
            '  ' . $message,
            '',
            'Nothing was written. Fix the cause above and run it again.',
        ],
        ['ok' => false, 'error' => $message, 'reason' => $e->reason]
    );
    exit(1);
} catch (Throwable $e) {
    $message = 'The General Harvest ladder adoption failed: ' . $e->getMessage();

    if (!$options['json']) {
        fwrite(STDERR, $message . PHP_EOL);
    }

    general_harvest_adopt_emit($options, ['General Harvest ladder adoption — FAILED', '  ' . $message], [
        'ok' => false, 'error' => $message,
    ]);
    exit(2);
}
