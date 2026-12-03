<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — General Harvest launch (plan Phase 26F §8)
 *
 *      php bin/general_harvest_launch.php [flags]
 *      bin\general_harvest_launch.cmd [flags]        (Windows launcher)
 *
 *  The one irreversible event of Phase 26F, for a board that is still
 *  unarmed (an upgrade, a restore, a reset):
 *
 *      seed (if needed) → arm → switch the stream on
 *
 *  all in **one transaction** (`GeneralHarvestLaunchService::launch()`).
 *  The switch is written last, so the board is never `enabled = 1` with
 *  `armed_at IS NULL`; a refusal writes nothing at all.
 *
 *  A fresh install does not need this job: `DatabaseInstaller` runs the
 *  same service's `install()` after the bundle and lands armed at
 *  `N0 = 0` with the stream off (D-26-2 = C). Use the Settings card
 *  (Commissions → General Harvest, a 0 → 1 save) or this job to launch a
 *  board the installer did not arm. Once a baseline exists, this job
 *  refuses: the switch is then a plain pause/resume and there is no
 *  re-arm without a business reset.
 *
 *  It moves no money. Every row it writes is `baseline` with no wallet
 *  reference; the excluded amount is what the network had already
 *  completed before `N0` and will never be paid.
 *
 *  Flags:
 *    --dry-run   compute and print everything; write nothing
 *    --json      the documented summary only
 *    --quiet     only the one-line summary
 *    --help      this text
 *
 *  Exit codes: 0 success (or a clean dry run); 1 refused (armed,
 *  enabled, unseeded/seed_blocked, invalid ladder, not gapless,
 *  legacy_gate, another run holds a lock); 2 environment (database
 *  unreachable, tables missing).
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
function general_harvest_launch_options(): array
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

function general_harvest_launch_usage(): string
{
    return implode(PHP_EOL, [
        'EcoWealth General Harvest launch — seed, arm and enable',
        '',
        'Usage: php bin/general_harvest_launch.php [flags]',
        '',
        '  --dry-run   compute and print everything; write nothing',
        '  --json      the documented summary only',
        '  --quiet     only the one-line summary',
        '  --help      this text',
        '',
        'The launch runs in one transaction: seed (if needed) → arm → switch',
        'on, the switch last. A refusal writes nothing. A fresh install is',
        'already armed at N0 = 0 with the stream off, so this job is for an',
        'unarmed board only (an upgrade, a restore, a reset). Once the board',
        'is armed the switch is a plain pause/resume and this job refuses.',
        '',
        'It moves no money: every row it writes is baseline with no wallet',
        'reference, and everything complete before N0 is never paid.',
        '',
        'Read the dry run before the one irreversible press:',
        '',
        '  php bin/general_harvest_launch.php --dry-run',
        '  php bin/general_harvest_launch.php',
    ]);
}

/* --------------------------------------------------------------
 *  Output
 * -------------------------------------------------------------- */

/** @param array<string, mixed> $payload */
function general_harvest_launch_line(array $payload): string
{
    return sprintf(
        '[%s] %s n=%d rows=%d excluded=%s enabled=%s',
        ($payload['dry_run'] ?? false) === true ? 'DRY  ' : 'OK   ',
        ($payload['armed'] ?? false) === true ? 'armed' : 'not armed',
        (int) ($payload['n'] ?? 0),
        (int) ($payload['rows'] ?? 0),
        money((float) ($payload['excluded'] ?? 0)),
        ($payload['enabled'] ?? false) === true ? 'yes' : 'no'
    );
}

/** @param array<string, mixed> $result */
function general_harvest_launch_report(array $result): array
{
    $dry = ($result['dry_run'] ?? false) === true;

    return [
        'EcoWealth General Harvest launch' . ($dry ? ' (dry run — nothing is written)' : ''),
        '  database:   ' . DB_NAME . ' (' . DB_HOST . ')',
        '  seed:       ' . (($result['seeded_rows'] ?? 0) > 0
            ? (int) $result['seeded_rows'] . ' position(s) added'
            : 'already seeded'),
        '  baseline:   N0 = ' . (int) ($result['n'] ?? 0)
            . ' position(s) · ' . (int) ($result['rows'] ?? 0) . ' baseline row(s)',
        '  excluded:   ' . money((float) ($result['excluded'] ?? 0))
            . ' of already-complete levels — never paid',
        '  switch:     ' . (($result['enabled'] ?? false) === true ? 'on' : 'off'),
        '  money:      no credited award, no wallet movement, no ledger row',
    ];
}

/* --------------------------------------------------------------
 *  Run
 * -------------------------------------------------------------- */

$options = general_harvest_launch_options();

if ($options['help']) {
    echo general_harvest_launch_usage() . PHP_EOL;
    exit(0);
}

try {
    $result = (new GeneralHarvestLaunchService())->launch(null, 'cli', $options['dry-run']);
} catch (GeneralHarvestException $e) {
    $payload = ['ok' => false, 'error' => $e->getMessage(), 'reason' => $e->reason, 'dry_run' => $options['dry-run']];

    if ($options['json']) {
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    } else {
        fwrite(STDERR, '[FAIL ] ' . (string) $payload['error'] . PHP_EOL);
    }

    exit(1);
} catch (Throwable $e) {
    error_log('[ecowealth] General Harvest launch failed: ' . $e->getMessage());

    $payload = [
        'ok'    => false,
        'error' => 'The launch could not run: the database is unreachable or a table is missing.',
        'reason' => 'environment',
        'dry_run' => $options['dry-run'],
    ];

    if ($options['json']) {
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    } else {
        fwrite(STDERR, '[FAIL ] ' . (string) $payload['error'] . PHP_EOL);
    }

    exit(2);
}

if ($options['quiet']) {
    echo general_harvest_launch_line($result) . PHP_EOL;
} elseif ($options['json']) {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} else {
    echo implode(PHP_EOL, general_harvest_launch_report($result)) . PHP_EOL;
}
