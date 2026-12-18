<?php
declare(strict_types=1);

/* ==============================================================
 *  UplineSupportReconcileTest — Phase 30F reconciliation and health
 *  (P30F-T4, plan §3.5, §4.5)
 * ============================================================== */

$uplineFixture = require __DIR__ . '/../fixtures/upline_support.php';
$fixture       = $uplineFixture['fixture'];

$appRoot = dirname(__DIR__, 2);

/** Run the real reconciler against the clean committed test schema. */
$runReconcile = static function (array $arguments = []) use ($appRoot): array {
    $previous = getenv('ECO_DB_NAME');
    putenv('ECO_DB_NAME=ecowealth_sneat_test');

    try {
        $command = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg($appRoot . '/bin/wallet_reconcile.php');

        foreach ($arguments as $argument) {
            $command .= ' ' . escapeshellarg($argument);
        }

        $lines = [];
        exec($command . ' 2>&1', $lines, $code);
        $output = implode("\n", $lines);
        $json   = json_decode($output, true);
    } finally {
        if ($previous === false) {
            putenv('ECO_DB_NAME');
        } else {
            putenv('ECO_DB_NAME=' . $previous);
        }
    }

    return ['exit' => $code, 'output' => $output, 'json' => is_array($json) ? $json : null];
};

return [
    'P30F-T4 reconcile passes on a clean fixture' => function () use ($fixture): void {
        $fixture();

        $report = (new UplineSupportService())->reconcile();

        assert_same(true, $report['ok'], 'clean ledger reconciles: ' . json_encode($report['problems']));
        assert_same(3, $report['checked']);
        assert_same([], $report['problems']);
    },

    'P30F-T4 reconcile fails when a credited award no longer matches its ledger row' => function () use ($fixture): void {
        $fx = $fixture();

        $awardId = (int) db()->query(
            "SELECT id FROM upline_support_awards WHERE status = 'credited' ORDER BY id LIMIT 1"
        )->fetchColumn();
        assert_true($awardId > 0);

        db()->prepare('UPDATE upline_support_awards SET amount = 99.00 WHERE id = ?')->execute([$awardId]);

        $report = (new UplineSupportService())->reconcile();

        assert_same(false, $report['ok']);
        assert_true($report['problems'] !== []);
        assert_true(
            (bool) array_filter(
                $report['problems'],
                static fn (string $problem): bool => str_contains($problem, 'credits_total')
                    || str_contains($problem, 'missing_ledger')
            ),
            'the mismatch names the totals or the missing ledger link'
        );
    },

    'P30F-T4 health section checks the tables, setting and reconcile result' => function () use ($fixture): void {
        $fixture();

        $health = (new HealthService())->checks();
        $section = null;

        foreach ($health['sections'] as $row) {
            if ((string) $row['key'] === 'upline_support') {
                $section = $row;
            }
        }

        assert_not_null($section, 'the Upline Support section exists');
        assert_true($section['ok'], 'a clean fixture passes the section');
        assert_contains('Upline Support is on', $section['summary']);
        assert_contains('3 award row(s) checked', $section['summary']);
        assert_same('admin/commissions?ledger=upline_support', $section['href']);

        /* Missing setting row: the section fails and names the migration. */
        db()->exec("DELETE FROM settings WHERE key_name = 'upline_support_enabled'");
        setting_cache_clear();
        setting_all();

        $warned = (new HealthService())->checks();
        $warnSection = null;

        foreach ($warned['sections'] as $row) {
            if ((string) $row['key'] === 'upline_support') {
                $warnSection = $row;
            }
        }

        assert_not_null($warnSection);
        assert_same(false, $warnSection['ok']);
        assert_contains('setting is missing', $warnSection['summary']);
        assert_contains('033_upline_support.sql', implode(' ', $warnSection['details']));
    },

    'P30F-T4 wallet_reconcile prints the Upline Support section in text and JSON' => function () use ($runReconcile): void {
        $result = $runReconcile();

        assert_same(0, $result['exit'], 'a clean build reconciles: ' . $result['output']);
        assert_contains('Upline Support', $result['output']);
        assert_contains('award rows checked:', $result['output']);

        $json = $runReconcile(['--json']);

        assert_same(0, $json['exit']);
        assert_not_null($json['json']);
        assert_same(true, (bool) $json['json']['ok']);
        assert_true(isset($json['json']['upline_support']));
        assert_same(true, (bool) $json['json']['upline_support']['ok']);
        assert_same([], $json['json']['upline_support']['problems']);
    },
];
