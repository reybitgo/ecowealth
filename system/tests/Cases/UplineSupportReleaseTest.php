<?php
declare(strict_types=1);

/* ==============================================================
 *  UplineSupportReleaseTest — Phase 30H, the release record
 *
 *  Pins the Upline Support release:
 *
 *      marker       APP_PHASE stays 27; migration 033 exists and is
 *                   guarded/idempotent; schema, seeds, install bundle
 *                   and WalletService carry the new objects
 *      defaults     setting off, packages off / 3 / 3, ladder
 *                   10 / 5 / 2 / 0 with 20 rows, installer counts
 *      docs         admin guide §28, runbook §11 with no backfill,
 *                   comp-plan §14 with the plan link, README and deploy
 *                   name migration 033, phase log has Phase 30
 *      pack         QA pack has sections A–H and QA30-01…39; the
 *                   evidence index names all 39 files and each exists
 *                   and is not empty; the QA README has the Phase 30 row
 *
 *  Read-only: nothing here writes a row and no case moves money.
 * ============================================================== */

return [

    'P30H-T1 APP_PHASE is 27 and migration 033 is present and guarded' => function (): void {
        $root = dirname(__DIR__, 2);

        assert_same(27, APP_PHASE, 'APP_PHASE must stay 27');
        $config = (string) file_get_contents($root . '/app/config.php');
        assert_contains("define('APP_PHASE', 27)", $config, 'config.php must mark phase 27');

        $path = $root . '/database/migrations/033_upline_support.sql';
        assert_true(is_file($path), 'migration 033_upline_support.sql must exist');
        $sql = (string) file_get_contents($path);

        assert_contains("packages ADD COLUMN upline_support_enabled", $sql, 'package switch column');
        assert_contains("packages ADD COLUMN upline_support_levels", $sql, 'levels used column');
        assert_contains("packages ADD COLUMN upline_support_min_directs", $sql, 'required directs column');
        assert_contains('CREATE TABLE IF NOT EXISTS package_upline_support_levels', $sql, 'ladder table');
        assert_contains('CREATE TABLE IF NOT EXISTS upline_support_awards', $sql, 'awards table');
        assert_contains("commissions ADD COLUMN upline_support_processed_at", $sql, 'commission stamp column');
        assert_contains("commissions ADD COLUMN upline_support_total", $sql, 'commission total column');
        assert_contains('@had_comm_upline_processed', $sql, 'one-time stamp guard');
        assert_contains("'upline_support_enabled', '0'", $sql, 'global switch seeded off');
        assert_contains("''upline_support'') NOT NULL", $sql, 'enum appends upline_support last');
        assert_contains('information_schema.COLUMNS', $sql, 'ALTER guards use information_schema');
        assert_contains('DO 0', $sql, 'guarded branches are no-ops on a re-run');
    },

    'P30H-T1 schema, seeds, bundle, WalletService and installer counts agree' => function (): void {
        $root = dirname(__DIR__, 2);

        $schema = (string) file_get_contents($root . '/database/schema.sql');
        assert_contains('upline_support_enabled', $schema, 'schema has the package switch');
        assert_contains('package_upline_support_levels', $schema, 'schema has the ladder table');
        assert_contains('upline_support_awards', $schema, 'schema has the awards table');
        assert_contains('upline_support_processed_at', $schema, 'schema has the commission stamp');
        assert_contains("'binary_reversal','upline_support')", $schema, 'schema enum ends with upline_support');

        $seeds = (string) file_get_contents($root . '/database/seeds/001_settings.sql');
        assert_contains("('upline_support_enabled',            '0')", $seeds, 'settings seed has the switch off');
        $packageSeed = (string) file_get_contents($root . '/database/seeds/004_packages.sql');
        assert_contains('package_upline_support_levels', $packageSeed, 'package seed seeds the ladder');
        assert_contains('SELECT 1 AS level, 10.000 AS percent', $packageSeed, 'ladder seed starts at 10%');

        $bundle = (string) file_get_contents($root . '/database/install.sql');
        assert_contains('package_upline_support_levels', $bundle, 'install bundle has the ladder table');
        assert_contains('upline_support_awards', $bundle, 'install bundle has the awards table');
        assert_contains("'binary_reversal','upline_support')", $bundle, 'install bundle enum ends with upline_support');

        $wallet = (string) file_get_contents($root . '/app/Services/WalletService.php');
        $pos = strpos($wallet, "'upline_support',");
        assert_true($pos !== false, 'WalletService::REF_TYPES has upline_support');
        $tail = substr($wallet, (int) $pos, 40);
        assert_contains("'upline_support',\n    ];", str_replace("\r\n", "\n", $tail), 'upline_support is the last REF_TYPES entry');

        $installer = (string) file_get_contents($root . '/app/Services/DatabaseInstaller.php');
        assert_contains("'tables_created' => 44", $installer, 'installer expects 44 tables');
        assert_contains("'settings_rows'  => 92", $installer, 'installer expects 92 settings');
        assert_contains("'upline_support_levels_rows'  => 20", $installer, 'installer expects 20 ladder rows');
    },

    'P30H-T1 the live defaults are off and the ladder is 10 / 5 / 2 / 0' => function (): void {
        $value = db()->query("SELECT value FROM settings WHERE key_name = 'upline_support_enabled'")->fetchColumn();
        assert_same('0', (string) $value, 'the global switch is off');

        $packages = db()->query(
            "SELECT upline_support_enabled, upline_support_levels, upline_support_min_directs
               FROM packages WHERE slug IN ('package-a', 'package-b') ORDER BY id"
        )->fetchAll(PDO::FETCH_ASSOC);
        assert_same(2, count($packages), 'the two seeded packages exist');
        foreach ($packages as $package) {
            assert_same(0, (int) $package['upline_support_enabled'], 'package switch is off');
            assert_same(3, (int) $package['upline_support_levels'], 'levels used default to 3');
            assert_same(3, (int) $package['upline_support_min_directs'], 'required directs default to 3');
        }

        $rows = db()->query(
            "SELECT l.package_id, l.level, l.percent
               FROM package_upline_support_levels l
               JOIN packages p ON p.id = l.package_id
              WHERE p.slug IN ('package-a', 'package-b')
              ORDER BY l.package_id, l.level"
        )->fetchAll(PDO::FETCH_ASSOC);
        assert_same(20, count($rows), 'the two seeded packages have 20 ladder rows');

        $byLevel = [];
        foreach ($rows as $row) {
            $byLevel[(int) $row['package_id']][(int) $row['level']] = (string) $row['percent'];
        }
        foreach ($byLevel as $packageId => $levels) {
            assert_same('10.000', $levels[1] ?? null, 'level 1 is 10% for package ' . $packageId);
            assert_same('5.000', $levels[2] ?? null, 'level 2 is 5% for package ' . $packageId);
            assert_same('2.000', $levels[3] ?? null, 'level 3 is 2% for package ' . $packageId);
            for ($level = 4; $level <= 10; $level++) {
                assert_same('0.000', $levels[$level] ?? null, 'level ' . $level . ' is 0%');
            }
        }

        $enum = (string) db()->query("SHOW COLUMNS FROM ewallet_ledger LIKE 'ref_type'")->fetch(PDO::FETCH_ASSOC)['Type'];
        assert_contains("'upline_support')", $enum, 'the live enum ends with upline_support');
    },

    'P30H-T2 the docs cold-read: admin guide, runbook, comp-plan, README, deploy and phase log' => function (): void {
        $repo = dirname(__DIR__, 3);

        $guide = (string) file_get_contents($repo . '/docs/admin-guide.md');
        assert_contains('## 28. Upline Support (Phase 30)', $guide, 'admin guide has §28');
        assert_contains('Global switch', $guide, 'admin guide names the global switch');
        assert_contains('Upline Support enabled', $guide, 'admin guide names the package card');
        assert_contains('/admin/commissions?ledger=upline_support', $guide, 'admin guide names the admin ledger');
        assert_contains('/earnings?ledger=upline_support', $guide, 'admin guide names the member statement');
        assert_contains('Upline Support (Phase 30)', $guide, 'the Commissions row mentions Upline Support');

        $runbook = (string) file_get_contents($repo . '/docs/runbook.md');
        assert_contains('## 11. Upline Support operations (Phase 30)', $runbook, 'runbook has §11');
        assert_contains('no backfill', $runbook, 'runbook says there is no backfill');
        assert_contains('no cascade', $runbook, 'runbook says there is no cascade');
        assert_contains('033_upline_support.sql', $runbook, 'runbook names migration 033');
        assert_contains('wallet_reconcile.php', $runbook, 'runbook names the reconcile command');
        assert_contains('Admin → Settings → Commissions', $runbook, 'runbook names the settings screen');

        $comp = (string) file_get_contents($repo . '/docs/comp-plan_addons.md');
        assert_contains('14. [Upline Support (Phase 30)]', $comp, 'comp-plan contents has entry 14');
        assert_contains('## 14. Upline Support (Phase 30)', $comp, 'comp-plan has §14');
        assert_contains('(phase-30-upline-support.md)', $comp, 'comp-plan links the phase 30 plan');
        assert_contains('No compression, no cascade, no backfill', $comp, 'comp-plan states the safety rules');

        $readme = (string) file_get_contents($repo . '/system/README.md');
        assert_contains('upline_support_enabled', $readme, 'README settings row names the switch');
        assert_contains('033_upline_support', $readme, 'README migration list names 033');
        assert_contains('## Upline Support (Phase 30)', $readme, 'README has the stream section');
        assert_contains('UplineSupportRelease', $readme, 'README names the release guard');

        $deploy = (string) file_get_contents($repo . '/docs/deploy.md');
        assert_contains('## Step 6 addendum — Upline Support (Phase 30)', $deploy, 'deploy has the addendum');
        assert_contains('033_upline_support.sql', $deploy, 'deploy addendum names migration 033');
        assert_contains('no new cron entry', $deploy, 'deploy addendum says no new cron');

        $log = (string) file_get_contents($repo . '/docs/phase-log.md');
        assert_contains('## Phase 30 — Upline Support', $log, 'the phase log has the Phase 30 entry');
        assert_contains('QA result', $log, 'the phase log records the QA result');
        assert_contains('P30G-T4', $log, 'the phase log records the open independent sign-off');
    },

    'P30H-T3 the QA pack, the evidence index and every evidence file' => function (): void {
        $repo = dirname(__DIR__, 3);

        $pack = (string) file_get_contents($repo . '/docs/qa/phase-30-upline-support.md');
        foreach (['Section A', 'Section B', 'Section C', 'Section D', 'Section E', 'Section F', 'Section G', 'Section H'] as $section) {
            assert_contains('## ' . $section, $pack, 'the QA pack has ' . $section);
        }
        for ($n = 1; $n <= 39; $n++) {
            $id = 'QA30-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
            assert_contains('### ' . $id, $pack, 'the QA pack defines ' . $id);
        }

        $files = [
            'QA30-01-default-off.txt',
            'QA30-02-package-off.txt',
            'QA30-03-levels-three.txt',
            'QA30-04-directs-three.txt',
            'QA30-05-default-ladder.txt',
            'QA30-06-validation.txt',
            'QA30-07-card-hidden.png',
            'QA30-08-values-preserved.png',
            'QA30-09-card-visible.png',
            'QA30-10-package-save.txt',
            'QA30-11-settings-toggle.png',
            'QA30-12-direct-trigger.txt',
            'QA30-13-indirect-trigger.txt',
            'QA30-14-pool-split.txt',
            'QA30-15-odd-centavos.txt',
            'QA30-16-eligibility.txt',
            'QA30-17-directs-zero.txt',
            'QA30-18-no-compression.txt',
            'QA30-19-levels-used.txt',
            'QA30-20-zero-rate-levels.txt',
            'QA30-21-no-cascade-backfill-replay.txt',
            'QA30-22-admin-ledger.png',
            'QA30-23-member-statement.png',
            'QA30-24-wallet-label.png',
            'QA30-25-csv-exports.txt',
            'QA30-26-live-refresh.txt',
            'QA30-27-member-dashboard.png',
            'QA30-28-admin-report.png',
            'QA30-29-member-panel.png',
            'QA30-30-health.png',
            'QA30-31-wallet-reconcile.txt',
            'QA30-32-fresh-install.txt',
            'QA30-33-migration-idempotent.txt',
            'QA30-34-reset-dry-run.txt',
            'QA30-35-switches-off.txt',
            'QA30-36-switch-off-after-awards.txt',
            'QA30-37-sum-cap-refusal.txt',
            'QA30-38-admin-dashboard.txt',
            'QA30-39-zero-ladder.txt',
        ];

        $index = (string) file_get_contents($repo . '/docs/qa/evidence/phase-30/README.md');
        foreach ($files as $file) {
            assert_contains($file, $index, 'the evidence index names ' . $file);
            $path = $repo . '/docs/qa/evidence/phase-30/' . $file;
            assert_true(is_file($path), 'the evidence file exists: ' . $file);
            assert_true((int) filesize($path) > 0, 'the evidence file is not empty: ' . $file);
        }

        $qaReadme = (string) file_get_contents($repo . '/docs/qa/README.md');
        assert_contains('phase-30-upline-support.md', $qaReadme, 'the QA README contents has the Phase 30 row');
        assert_contains('39 (A 6 · B 5 · C 10 · D 5 · E 5 · F 3 · G 3 · H 2)', $qaReadme, 'the QA README records the 39 checks');
        assert_contains('evidence/phase-30/', $qaReadme, 'the QA README names the Phase 30 evidence folder');
    },
];
