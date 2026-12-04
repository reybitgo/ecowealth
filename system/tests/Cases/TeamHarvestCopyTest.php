<?php
declare(strict_types=1);

/* ==============================================================
 *  TeamHarvestCopyTest — Phase 27B, the copy guard
 *
 *  Phase 27A signed D-27-1 = A: the Team gate copy changes the
 *  sentences, not the labels. These cases are the guard that keeps the
 *  corrected copy from drifting back to the registration rule:
 *
 *      phrases    no Team surface says a direct member registers, that
 *                 the member registered, that the gate is a count of
 *                 member accounts, or that purchases play no part — the
 *                 five phrases the step-0 sweep found, matched with
 *                 whitespace collapsed and case-insensitively
 *      constants  the member copy lives in TeamHarvestService; the
 *                 exclusions are byte-identical to 26H, PURCHASES_COPY
 *                 names both the package and the slot, and the ladder
 *                 footnote states D-27-2's rule
 *      labels     "Direct members", "Direct members needed to qualify",
 *                 the range 1–10 and the value 3 are unchanged
 *      sentences  the FAQ and the screens name the paid package and the
 *                 approval, in the same words
 *
 *  Read-only: this file reads the tree and writes nothing. Before the
 *  copy changed it was run on the 26H tree and failed on every phrase;
 *  the transcript is docs/qa/evidence/phase-27/copy-guard-red-20261203.txt.
 * ============================================================== */

$appRoot = dirname(__DIR__, 2);

/* Every Team surface the phase corrects, and the README line that
 * documents the setting. The General *_general_* cards are a separate
 * copy pass (D-27-1; plan §2.3) and are not in this list. */
$surfaces = [
    'app/Services/TeamHarvestService.php',
    'app/views/member/earnings.php',
    'app/views/member/earnings/_team_progress.php',
    'app/views/member/earnings/_team_matrix.php',
    'app/views/member/dashboard/_team_harvest.php',
    'app/views/admin/members/_team_harvest.php',
    'app/views/admin/members/_harvest.php',
    'app/views/admin/reports/_team_harvest.php',
    'README.md',
];

$phrases = [
    'direct member registers',
    'when you registered your',
    'direct member accounts',
    'purchases play no part',
    'members register with you',
];

/** The file's text with every run of whitespace collapsed to one space. */
$flatText = static function (string $path) use ($appRoot): string {
    $source = (string) file_get_contents($appRoot . '/' . $path);

    return (string) preg_replace('/\s+/', ' ', $source);
};

return [

    'P27B-T13 no Team surface says a registration opens the gate' => function () use ($surfaces, $phrases, $flatText): void {
        foreach ($surfaces as $path) {
            $source = strtolower($flatText($path));

            foreach ($phrases as $phrase) {
                assert_true(
                    strpos($source, $phrase) === false,
                    $path . ' still says "' . $phrase . '"'
                );
            }
        }
    },

    'P27B-T13 the constants keep the exclusions, both halves of the footnote and the ladder rule' => function (): void {
        /* P27B-T21 — the three "said once" tests pin this exact string. */
        assert_same(
            'Only members who qualify after you count. Direct members who are not qualified do not count.',
            TeamHarvestService::EXCLUSIONS_COPY,
            'EXCLUSIONS_COPY is byte-identical to 26H'
        );

        /* P27B-T15 — the package is the gate; a purchase fills no slot after it. */
        assert_not_contains('does not depend on any purchase', TeamHarvestService::PURCHASES_COPY);
        assert_contains('package', TeamHarvestService::PURCHASES_COPY, 'the footnote names the package');
        assert_contains('slot', TeamHarvestService::PURCHASES_COPY, 'the footnote says a purchase fills no slot');

        assert_contains('pays nothing', TeamHarvestService::ALL_OR_NOTHING_COPY);
        assert_contains('%s', TeamHarvestService::BASELINE_COPY, 'the baseline footnote takes the date');
        assert_contains('award', TeamHarvestService::LADDER_COPY, 'D-27-2: the ladder footnote names the award');

        foreach ([
            'EXCLUSIONS_COPY'     => TeamHarvestService::EXCLUSIONS_COPY,
            'PURCHASES_COPY'      => TeamHarvestService::PURCHASES_COPY,
            'ALL_OR_NOTHING_COPY' => TeamHarvestService::ALL_OR_NOTHING_COPY,
            'BASELINE_COPY'       => TeamHarvestService::BASELINE_COPY,
            'LADDER_COPY'         => TeamHarvestService::LADDER_COPY,
        ] as $name => $copy) {
            assert_true(trim($copy) !== '', $name . ' is not empty');
        }
    },

    'P27B-T13 the labels, the range and the value are unchanged' => function () use ($appRoot): void {
        $settings = (string) file_get_contents($appRoot . '/app/Controllers/AdminSettingsController.php');
        assert_contains('Direct members needed to qualify', $settings, 'P27B-T20: the settings label is unchanged');
        assert_contains('gte:1|lte:10', $settings, 'P27B-T20: the range is unchanged');
        assert_contains('have paid for a package', $settings, 'the hint still names the paid gate');

        assert_same(3, TeamHarvestLevel::GATE_DEFAULT, 'P27B-T20: the value 3 is unchanged');

        $progress = (string) file_get_contents($appRoot . '/app/views/member/earnings/_team_progress.php');
        assert_contains('>Direct members</span>', $progress, 'P27B-T20: the progress label is unchanged');
        assert_contains(
            '<?= $paidDirects ?> / <?= $gate ?> paid',
            $progress,
            '27D-F2: the counter names its population instead of reading as the direct-member count'
        );
        assert_contains(
            'status-tile-label">Direct members<',
            (string) file_get_contents($appRoot . '/app/views/admin/members/_team_harvest.php'),
            'P27B-T20: the admin tile label is unchanged'
        );
    },

    'P27B-T13 the FAQ and the screens name the paid package and the approval' => function () use ($appRoot): void {
        $read = static function (string $path) use ($appRoot): string {
            return (string) preg_replace(
                '/\s+/',
                ' ',
                (string) file_get_contents($appRoot . '/' . $path)
            );
        };

        $faq = $read('app/views/member/earnings.php');
        assert_contains('pay for a package', $faq, 'P27B-T16: the FAQ says a direct member pays');
        assert_contains('an account that has not paid does not count', $faq);
        assert_contains('Buying a package is what opens your gate', $faq, 'P27B-T3: buying opens the gate');
        assert_contains('Repeat purchases do not fill a level', $faq);

        foreach ([
            'app/views/member/earnings/_team_progress.php',
            'app/views/member/dashboard/_team_harvest.php',
        ] as $path) {
            $card = $read($path);
            assert_contains("direct member's package is approved", $card, $path . ': the entry sentence names the approval');
            assert_contains('paid package', $card, $path . ': the rule names the paid package');
        }

        assert_contains(
            "direct member's package was approved",
            $read('app/views/member/earnings/_team_progress.php'),
            'P27B-T5: the queued sentence names the approval'
        );

        /* Row 10a: the gate count reads direct **active buyers**, never the
         * member accounts `HarvestQueue::directs()` returns. */
        foreach ([
            'app/views/member/earnings/_team_progress.php',
            'app/views/member/dashboard/_team_harvest.php',
        ] as $path) {
            assert_contains('direct active buyers.</strong>', $read($path), $path . ': the gate count names active buyers');
            assert_not_contains(' direct members.</strong>', $read($path), $path . ': the old count is gone');
        }

        assert_contains(
            'direct active buyers.</strong>',
            $read('app/views/admin/members/_team_harvest.php'),
            'row 10a: the admin panel counts active buyers'
        );
        assert_not_contains(
            ' direct members.</strong>',
            $read('app/views/admin/members/_team_harvest.php'),
            'row 10a: the admin panel\'s old count is gone'
        );

        $adminMember = $read('app/views/admin/members/_team_harvest.php');
        assert_contains("direct member's package is approved", $adminMember, 'P27B-T7: the admin card names the approval');
        assert_contains('package was approved', $adminMember, 'row 10b: the qualified-at instant is the approval');

        $queue = $read('app/views/admin/members/_harvest.php');
        assert_contains('as an active buyer with', $queue, 'P27B-T8: the queue card names the buyer');
        assert_contains('direct active buyers takes position #1', $queue, 'P27B-T9: the empty queue names paid directs');

        assert_contains(
            'direct active buyers takes position #1',
            $read('app/views/admin/reports/_team_harvest.php'),
            'P27B-T10: the report and the card agree'
        );

        assert_contains(
            'Direct **active buyers**',
            (string) file_get_contents($appRoot . '/README.md'),
            'P27B-T11: the README names the paid gate'
        );
    },
];
