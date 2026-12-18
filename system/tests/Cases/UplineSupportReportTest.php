<?php
declare(strict_types=1);

/* ==============================================================
 *  UplineSupportReportTest — Phase 30F reports screen (P30F-T1)
 *
 *  Covers `Report::uplineSupportSummary()`, `Report::uplineSupportByLevel()`,
 *  the reports page section, the live fragment and the CSV export.
 * ============================================================== */

$uplineFixture = require __DIR__ . '/../fixtures/upline_support.php';
$fixture       = $uplineFixture['fixture'];

$renderReports = static function (): string {
    $range = ReportService::rangeFromRequest();
    $data  = (new ReportService())->page($range) + [
        'page_title'   => 'Reports',
        'current_nav'  => 'admin.reports',
        'page_css'     => ['assets/css/reports.css'],
        'page_js'      => ['assets/js/admin-reports.js'],
        'live'         => Live::meta('admin.reports', 'test'),
        'export_types' => ReportService::EXPORTS,
        'export_url'   => url('admin/reports/export'),
        'canonical'    => url('admin/reports'),
    ];

    ob_start();

    try {
        View::page('admin', 'admin/reports/index', $data);
    } finally {
        $html = (string) ob_get_clean();
    }

    return $html;
};

return [
    'P30F-T1 report summary and per-level totals match the ledger rows' => function () use ($fixture): void {
        $fx  = $fixture();
        $day = date('Y-m-d');

        $summary = Report::uplineSupportSummary($day, $day);

        assert_same(15.0, $summary['credited']);
        assert_same(2, $summary['count']);
        assert_same(2, $summary['recipients']);
        assert_same(1, $summary['skipped']);
        assert_same(15.0, $summary['pool_total']);
        assert_same(7.5, $summary['average']);
        assert_same(15.0, $summary['this_month']);
        assert_same(15.0, $summary['all_time']);

        $levels = Report::uplineSupportByLevel($day, $day);
        assert_count(10, $levels);

        assert_same(1, $levels[0]['level']);
        assert_same(1, $levels[0]['count']);
        assert_same(10.0, $levels[0]['amount']);
        assert_same(1, $levels[0]['skipped']);
        assert_same(10.0, $levels[0]['pool_total']);

        assert_same(2, $levels[1]['level']);
        assert_same(1, $levels[1]['count']);
        assert_same(5.0, $levels[1]['amount']);
        assert_same(0, $levels[1]['skipped']);
        assert_same(5.0, $levels[1]['pool_total']);

        for ($index = 2; $index < 10; $index++) {
            assert_same(0, $levels[$index]['count']);
            assert_same(0.0, $levels[$index]['amount']);
            assert_same(0.0, $levels[$index]['pool_total']);
        }

        /* Window comparison: a window that excludes the awards is empty. */
        $past = Report::uplineSupportSummary('2020-01-01', '2020-01-02');
        assert_same(0.0, $past['credited']);
        assert_same(0, $past['count']);
        assert_same(15.0, $past['all_time'], 'all-time stays independent of the window');

        /* ReportService page carries the same read. */
        $page = (new ReportService())->page(ReportService::range(null, null));
        assert_same(15.0, $page['upline_support']['credited']);
        assert_count(10, $page['upline_support_levels']);

        /* The total equals the sum of the admin ledger rows in the window. */
        $ledgerRows = UplineSupportAward::exportRows(['from' => $day, 'to' => $day]);
        $ledgerTotal = 0.0;
        foreach ($ledgerRows as $row) {
            if ((string) $row['status'] === 'credited') {
                $ledgerTotal += (float) $row['amount'];
            }
        }
        assert_same(round($ledgerTotal, 2), $summary['credited']);
        assert_same(count(array_filter(
            $ledgerRows,
            static fn (array $row): bool => (string) $row['status'] === 'credited'
        )), $summary['count']);
    },

    'P30F-T1 report page renders the section, nav link and export entry' => function () use ($fixture, $renderReports): void {
        $fixture();
        test_signed_in_as(test_user('p30f_rpt_admin_' . bin2hex(random_bytes(4)), 'admin'));

        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/admin/reports';

        $html = $renderReports();

        assert_contains('id="report-upline-support"', $html);
        assert_contains('data-live-region="report-upline-support"', $html);
        assert_contains('Upline Support', $html);
        assert_contains('Company-funded pool shares', $html);
        assert_contains(money(15.0), $html);
        assert_contains('Credited total', $html);
        assert_contains('Credited rows', $html);
        assert_contains('Recipients', $html);
        assert_contains('Skipped rows', $html);
        assert_contains('Pool total', $html);
        assert_contains('Level 1', $html);
        assert_contains('Level 10', $html);
        assert_contains('admin/commissions?ledger=upline_support', $html);
        assert_contains('type=upline_support', $html);
        assert_contains('href="#report-upline-support"', $html);
        assert_contains('Report sections', $html);
    },

    'P30F-T1 report CSV carries the 14 documented columns for the window' => function () use ($fixture): void {
        $fx  = $fixture();
        $day = date('Y-m-d');
        $range = ['from' => $day, 'to' => $day, 'days' => 1, 'label' => $day];

        $export = (new ReportService())->export('upline_support', $range);

        assert_same('ecowealth_upline_support_' . $day . '_' . $day . '.csv', $export['filename']);
        assert_same(UplineSupportAward::csvHeader(), $export['header']);
        assert_count(14, $export['header']);
        assert_same(3, count($export['rows']));

        $rows = [];
        foreach ($export['rows'] as $row) {
            assert_count(14, $row);
            $rows[(string) $row[6]] = $row;
        }

        $rowA = $rows[(string) $fx['activeA']['username']] ?? null;
        $rowB = $rows[(string) $fx['activeB']['username']] ?? null;
        $rowC = $rows[(string) $fx['inactiveC']['username']] ?? null;

        assert_not_null($rowA);
        assert_not_null($rowB);
        assert_not_null($rowC);
        assert_same('credited', $rowA[11]);
        assert_same('10.00', $rowA[10]);
        assert_same('credited', $rowB[11]);
        assert_same('5.00', $rowB[10]);
        assert_same('skipped', $rowC[11]);
        assert_same('0.00', $rowC[10]);

        /* A window with no awards exports no rows. */
        $empty = (new ReportService())->export('upline_support', [
            'from' => '2020-01-01', 'to' => '2020-01-02', 'days' => 2, 'label' => '2020',
        ]);
        assert_same([], $empty['rows']);
        assert_same($export['header'], $empty['header']);
    },

    'P30F-T1 reports feed includes the upline-support fragment' => function () use ($fixture): void {
        $fixture();
        test_signed_in_as(test_user('p30f_rpt_feed_' . bin2hex(random_bytes(4)), 'admin'));

        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/admin/reports';

        $controller = new AdminReportController();
        $payload    = $controller->feedPayload(4, '"admin.reports:4:us"', $controller->pageContext());

        assert_true(isset($payload['fragments']['report-upline-support']), 'the report fragment exists');
        $fragment = $payload['fragments']['report-upline-support'];
        assert_contains('data-live-region="report-upline-support"', $fragment);
        assert_contains(money(15.0), $fragment);
        assert_contains('Level 1', $fragment);
        assert_contains('type=upline_support', $fragment);
    },
];
