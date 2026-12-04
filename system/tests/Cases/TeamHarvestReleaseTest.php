<?php
declare(strict_types=1);

/* ==============================================================
 *  TeamHarvestReleaseTest — Phase 27E, the release record
 *
 *  Phase 27 ships no behaviour: it is the gate copy, its guard, the
 *  docs, the QA pack, the evidence index and APP_PHASE = 27.
 *  These cases pin the release:
 *
 *      marker       APP_PHASE 27 in config, the constant, HardeningTest
 *                   and the four earlier release guards
 *      docs         the spec's status line reads released; the runbook
 *                   names the screens a member and an admin read; the
 *                   three operator documents name active buyers; the
 *                   build README records the 27 gate
 *      pack         the QA pack's sections A–E and every QA27 id, the
 *                   evidence index, the sign-off row and its tag
 *      guard        the copy guard exists, and its red run on the 26H
 *                   tree is in the evidence; the four labels are
 *                   unchanged (D-27-1 = A)
 *
 *  Read-only: nothing here writes a row, and no case moves money.
 * ============================================================== */

return [

    'P27E-T1 APP_PHASE is 27 in config and in every phase-badge guard' => function (): void {
        $root   = dirname(__DIR__, 2);
        $config = (string) file_get_contents($root . '/app/config.php');

        assert_contains("define('APP_PHASE', 27)", $config, 'config.php must mark phase 27');
        assert_same(27, APP_PHASE, 'APP_PHASE constant must be 27');

        $hardening = (string) file_get_contents($root . '/tests/Cases/HardeningTest.php');
        assert_contains('assert_same(27, APP_PHASE)', $hardening, 'HardeningTest must assert phase 27');
        assert_not_contains('assert_same(26, APP_PHASE)', $hardening, 'HardeningTest must not assert phase 26');

        foreach ([
            'BinaryReleaseTest.php',
            'PackageBinaryReleaseTest.php',
            'GeneralHarvestReleaseTest.php',
            'GeneralHarvestConfigurationTest.php',
        ] as $guard) {
            $source = (string) file_get_contents($root . '/tests/Cases/' . $guard);
            assert_contains('assert_same(27, APP_PHASE', $source, $guard . ' must assert phase 27');
            /* Only the positive form is forbidden here: the guard files quote
             * the old assertion inside their own negative checks. */
            assert_not_contains('assert_same(26, APP_PHASE,', $source, $guard . ' must not assert phase 26');
        }
    },

    'P27E-T4 the docs cold read: the spec is released and the runbook names the screens' => function (): void {
        $repo = dirname(__DIR__, 3);

        $spec = (string) file_get_contents($repo . '/docs/team-harvest.md');
        assert_contains('**Status:** **released** (27E', $spec, 'the spec status line reads released at 27E');
        assert_contains('§10.1 is the record of the 27B copy fix', $spec, 'the status line points at the record');
        assert_contains('D-27-2 = A', $spec, 'the spec carries the ladder decision');

        $runbook = (string) file_get_contents($repo . '/docs/runbook.md');
        assert_contains('### What a member reads at the gate (Phase 27)', $runbook, 'the runbook has the 27 gate note');
        assert_contains('active buyer', $runbook, 'the runbook names the paid gate');
        assert_contains('old-rule queue', $runbook, 'the runbook says an old-rule queue is 26E\'s cutover');
        assert_contains('/admin/settings → Commissions', $runbook, 'the runbook names the settings screen');

        foreach (['system/README.md', 'docs/deploy.md', 'docs/admin-guide.md'] as $doc) {
            $text = (string) file_get_contents($repo . '/' . $doc);
            assert_contains('active buyers', $text, $doc . ' names direct active buyers');
        }

        $readme = (string) file_get_contents($repo . '/system/README.md');
        assert_contains('Current status: Phase 27', $readme, 'the build README records the 27 release');
        assert_contains('| `APP_PHASE` | `27` |', $readme, 'the README table pins APP_PHASE 27');

        /* Every command the runbook tells an operator to run for phase 27 exists. */
        foreach (['build_install_sql.php', 'wallet_reconcile.php', 'team_harvest_catchup.php'] as $command) {
            assert_true(is_file($repo . '/system/bin/' . $command), $command . ' must exist');
        }
    },

    'P27E-T4 the QA pack, the evidence index and the signed sign-off row' => function (): void {
        $repo = dirname(__DIR__, 3);

        $pack = (string) file_get_contents($repo . '/docs/qa/phase-27-team-harvest.md');

        foreach (['## Section A —', '## Section B —', '## Section C —', '## Section D —', '## Section E —'] as $section) {
            assert_contains($section, $pack, 'the QA pack has ' . $section);
        }

        for ($n = 1; $n <= 23; $n++) {
            $id = 'QA27-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
            assert_contains('### ' . $id, $pack, 'the QA pack defines ' . $id);
        }

        assert_contains('**Status (27E, 2026-12-04): pass.**', $pack, 'the release checks are recorded as pass');
        assert_not_contains('pending 27E', $pack, 'no check is left pending after 27E');

        $index = (string) file_get_contents($repo . '/docs/qa/evidence/phase-27/README.md');
        assert_contains('09-release.txt', $index, 'the evidence index lists the release transcript');
        assert_contains('QA27-21', $index, 'the index records QA27-21');
        assert_true(is_file($repo . '/docs/qa/evidence/phase-27/09-release.txt'), 'the release transcript exists');

        $signoff = (string) file_get_contents($repo . '/docs/qa/sign-off-sheet.md');
        assert_contains('| Phase 27 | ☑ Yes ☐ No |', $signoff, 'the Phase 27 row is signed');
        assert_contains('`p27e-release`', $signoff, 'the sign-off row names the release tag');
        assert_contains('D-27-1', $signoff, 'the Phase 27 row cites D-27-1');

        $log = (string) file_get_contents($repo . '/docs/phase-log.md');
        assert_contains('## Phase 27E — the release', $log, 'the phase log has the 27E row');
        assert_contains('`p27e-release`', $log, 'the phase log names the release tag');
        assert_contains('**Gate tag:** `p27e-release`', $log, 'the 27E row records the tag');

        $plan = (string) file_get_contents($repo . '/docs/phase-27-team-harvest-launch.md');
        assert_contains('**27E (the release) landed 2026-12-04**', $plan, 'the plan records 27E as landed');
    },

    'P27E-T4 the copy guard exists, its red run is evidence, and the labels are unchanged' => function (): void {
        $repo = dirname(__DIR__, 3);

        assert_true(
            is_file($repo . '/system/tests/Cases/TeamHarvestCopyTest.php'),
            'the copy guard must exist'
        );

        $red = (string) file_get_contents($repo . '/docs/qa/evidence/phase-27/copy-guard-red-20261203.txt');
        assert_contains('TeamHarvestCopy', $red, 'the red run names the guard');
        assert_contains('FAIL', $red, 'the red run records a failure');

        /* D-27-1 = A: the labels, the value and the range did not move. */
        $admin = (string) file_get_contents($repo . '/system/tests/Cases/TeamHarvestAdminViewTest.php');
        assert_contains("assert_contains('Direct members', \$html);", $admin, 'the admin label is unchanged');

        $configuration = (string) file_get_contents($repo . '/system/tests/Cases/TeamHarvestConfigurationTest.php');
        assert_contains("assert_contains('Direct members needed to qualify', \$html);", $configuration);

        $settings = (string) file_get_contents($repo . '/system/tests/Cases/SettingsPageTest.php');
        assert_contains("assert_same('Direct members needed to qualify'", $settings);

        $smoke = (string) file_get_contents($repo . '/system/tests/smoke.ps1');
        assert_contains("\$p19eTab.Body -match 'Direct members'", $smoke, 'the P19E smoke check still reads the label');
    },
];
