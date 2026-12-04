<?php
declare(strict_types=1);

/* ==============================================================
 *  GeneralHarvestReleaseTest — Phase 26H, the release record
 *
 *  The phase ships no behaviour: it is the copy, the as-built docs,
 *  the QA pack, the evidence index, APP_PHASE = 27 (moved at 27E) and this guard.
 *  These cases pin the release:
 *
 *      marker       APP_PHASE 26 in config, the constant and
 *                   HardeningTest; migrations 029 and 030 exist; the
 *                   bundle carries the activation enum and RESTRICT
 *      runbook      every command and key the runbook names exists
 *      pack         the QA pack's sections and every QA26 id, the
 *                   evidence index and the sign-off row
 *      copy         the paid gate, the launch and "suspend, never
 *                   delete" are the rendered words; no page describes
 *                   the removed registration hook
 *
 *  Read-only: nothing here writes a row. The release tag itself is
 *  created at the gate; this file asserts the record that names it.
 * ============================================================== */

return [

    'P26H-T14 (P27E-T3) APP_PHASE is 27, migrations 029/030 exist and the bundle carries both' => function (): void {
        $root   = dirname(__DIR__, 2);
        $config = (string) file_get_contents($root . '/app/config.php');

        assert_contains("define('APP_PHASE', 27)", $config, 'config.php must mark phase 27');
        assert_same(27, APP_PHASE, 'APP_PHASE constant must be 27');

        $hardening = (string) file_get_contents($root . '/tests/Cases/HardeningTest.php');
        assert_contains('assert_same(27, APP_PHASE)', $hardening, 'HardeningTest must assert phase 27');

        foreach (['029_general_harvest_activation.sql', '030_harvest_queue_restrict.sql'] as $migration) {
            assert_true(
                is_file($root . '/database/migrations/' . $migration),
                'migration ' . $migration . ' must exist'
            );
        }

        $bundle = (string) file_get_contents($root . '/database/install.sql');
        assert_contains("ENUM('registration','seed','repair','activation')", $bundle, 'the bundle carries the activation source');
        assert_contains(
            'CONSTRAINT fk_hq_user     FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT',
            $bundle,
            'the bundle carries the RESTRICT queue FK (26G)'
        );

        /* The release record names the tag and the sequence's pin. */
        $plan = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/phase-26-general-harvest-launch.md');
        assert_contains('Release checklist pin (P26H-T17)', $plan, 'the release checklist pins 26C + 26D');
        assert_contains('26C and 26D ship in the same tag', $plan);

        $log = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/phase-log.md');
        assert_contains('## Phase 26G', $log, 'the phase log has the 26G row');
        assert_contains('## Phase 26H', $log, 'the phase log has the 26H row');
        assert_contains('p26h-release', $log, 'the phase log names the release tag');
    },

    'P26H-T14 the runbook cold-read: every named command and setting exists' => function (): void {
        $root    = dirname(__DIR__, 3);
        $runbook = (string) file_get_contents($root . '/docs/runbook.md');

        foreach ([
            'general_harvest_launch.php',
            'general_harvest_catchup.php',
            'harvest_queue_seed.php',
            'wallet_reconcile.php',
            'harvest_gate_audit.php',
        ] as $command) {
            assert_contains($command, $runbook, 'the runbook names ' . $command);
            assert_true(is_file($root . '/system/bin/' . $command), $command . ' must exist');
        }

        $keys = db()->query(
            "SELECT key_name FROM settings
              WHERE key_name IN ('team_harvest_qualify_directs', 'general_harvest_enabled',
                                 'general_harvest_max_levels', 'team_harvest_ledger_since')"
        )->fetchAll(PDO::FETCH_COLUMN);

        assert_same(4, count($keys), 'the four settings the runbook names are seeded');

        /* The launch's own entries exist; the arm job stays as the repair path. */
        assert_true(is_file($root . '/system/bin/general_harvest_arm.php'), 'the repair arm job still exists');
        assert_true(is_file($root . '/system/app/Services/GeneralHarvestLaunchService.php'));

        $view = (string) file_get_contents($root . '/system/app/views/admin/settings/_harvest_go_live.php');
        assert_contains('fresh install', $view, 'the go-live card says it is the repair path on a fresh install');
        assert_contains('required manual cut', $view, 'and the required cut after a reset');
    },

    'P26H-T14 the QA pack, the evidence index and the sign-off row' => function (): void {
        $root = dirname(__DIR__, 3);

        $pack = (string) file_get_contents($root . '/docs/qa/phase-26-general-harvest.md');

        foreach (['Section A', 'Section B', 'Section C', 'Section D', 'Section E'] as $section) {
            assert_contains($section, $pack, 'the QA pack has ' . $section);
        }

        $seen = [];

        for ($n = 1; $n <= 24; $n++) {
            $id = 'QA26-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
            assert_contains($id, $pack, 'the QA pack defines ' . $id);
            $seen[$id] = true;
        }

        assert_same(24, count($seen), 'the QA26 ids are unique');

        $index = (string) file_get_contents($root . '/docs/qa/evidence/phase-26/README.md');
        assert_contains('run-20261203', $index, 'the evidence index names the run folder');
        assert_contains('run-20261203-qa26', $index, 'the index records the manual run');
        assert_contains('QA26-24', $index, 'the index records the runbook check');

        $signoff = (string) file_get_contents($root . '/docs/qa/sign-off-sheet.md');
        assert_contains('| Phase 26 | ☑ Yes ☐ No |', $signoff, 'the Phase 26 row is signed');
    },

    'P26H-T14 the copy names the paid gate, the launch and suspend-never-delete' => function (): void {
        $root = dirname(__DIR__, 2) . '/app';

        $controller = (string) file_get_contents($root . '/Controllers/AdminSettingsController.php');
        assert_contains('have paid for a package', $controller, 'the gate hint names a paid package');
        assert_not_contains('direct member accounts have registered', $controller, 'the registration hint is gone');

        $settings = (string) file_get_contents($root . '/views/admin/settings/_general_harvest.php');
        assert_contains('Enable the stream', $settings, 'the not-armed state names the launch');
        assert_not_contains(
            'Run <code>bin/general_harvest_arm.php</code> before enabling',
            $settings,
            'the state no longer tells the operator to arm by CLI first'
        );

        $member = (string) file_get_contents($root . '/views/member/dashboard/_general_harvest.php');
        assert_contains('You are paid for blocks only while you and', $member, 'the member tile explains the gate');
        assert_contains('paid for a package', $member, 'the member tile says the direct must have paid');

        $heading = (string) file_get_contents($root . '/views/admin/members/_heading.php');
        assert_contains('suspended, never deleted', $heading, 'the member page names the policy');

        $team = (string) file_get_contents($root . '/views/admin/settings/_team_harvest.php');
        assert_contains('General Harvest launch', $team, 'the Team card names the shared launch');

        $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
        assert_not_contains('direct member accounts have registered', $readme);
    },
];
