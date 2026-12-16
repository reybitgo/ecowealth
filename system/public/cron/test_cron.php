<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — temporary cron test endpoint
 *
 *  Use this once to prove that Hostinger cron can call a URL (or
 *  run a PHP file). It prints the current server time and appends
 *  one line to storage/logs/test_cron-YYYY-MM.log on every run.
 *
 *      CLI:  php system/public/cron/test_cron.php
 *      URL:  https://site/system/cron/test_cron.php?key=CRON_KEY
 *
 *  Access is the same as every other cron endpoint: the CLI and
 *  loopback are allowed, and any other caller needs ?key= matching
 *  CRON_KEY in app/config.local.php. No database is touched.
 *
 *  Delete this file after the cron test is finished.
 * ============================================================== */

$root = dirname(__DIR__, 2);

require_once $root . '/app/config.php';
require_once $root . '/app/autoload.php';

date_default_timezone_set(APP_TIMEZONE);

$isCli   = PHP_SAPI === 'cli';
$trigger = $isCli ? 'cli' : 'http';

/* --------------------------------------------------------------
 *  HTTP guard — same rules as the other cron endpoints
 * -------------------------------------------------------------- */

if (!$isCli) {
    $allowed = CronAccess::allowed(
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        isset($_GET['key']) ? (string) $_GET['key'] : null,
        CronAccess::configuredKey()
    );

    if (!$allowed) {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store, max-age=0');
            header('X-Robots-Tag: noindex');
        }

        echo 'Forbidden' . PHP_EOL;
        exit(0);
    }

    ini_set('display_errors', '0');

    if (!headers_sent()) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        header('X-Robots-Tag: noindex');
    }
}

/* --------------------------------------------------------------
 *  Print the current time and record the run
 * -------------------------------------------------------------- */

$now = new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE));
$utc = $now->setTimezone(new DateTimeZone('UTC'));

$logDir  = STORAGE_PATH . '/logs';
$logFile = $logDir . '/test_cron-' . $now->format('Y-m') . '.log';
$logged  = false;

if (is_dir($logDir) && is_writable($logDir)) {
    $line = '[' . $now->format('Y-m-d H:i:s P') . '] [OK   ] test_cron trigger='
        . $trigger . ' timezone=' . APP_TIMEZONE . ' php=' . PHP_VERSION . PHP_EOL;

    $logged = file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX) !== false;
}

echo 'EcoWealth cron test' . PHP_EOL;
echo '  current time: ' . $now->format('Y-m-d H:i:s P') . ' (' . APP_TIMEZONE . ')' . PHP_EOL;
echo '  UTC time:     ' . $utc->format('Y-m-d H:i:s P') . PHP_EOL;
echo '  trigger:      ' . $trigger . PHP_EOL;
echo '  PHP:          ' . PHP_VERSION . ' (' . PHP_SAPI . ')' . PHP_EOL;
echo '  log:          ' . ($logged ? $logFile : 'not writable (' . $logDir . ')') . PHP_EOL;
