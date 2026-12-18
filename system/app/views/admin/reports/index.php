<?php
declare(strict_types=1);

/**
 * Admin — reports (plan §7 Phase 15).
 *
 * Sales by day, commissions by level, the wallet statement export, the
 * payout register, registration-code revenue and the reconciliation /
 * health widget. Every table is a live region; the date-range form stays
 * outside them so a background refresh never discards a typed window.
 *
 * @var array{from:string, to:string, days:int, label:string} $range
 * @var array{orders:int, amount:float, average:float} $sales
 * @var array{orders:int, amount:float, average:float} $sales_today
 * @var array{orders:int, amount:float, average:float} $sales_30d
 * @var array{orders:int, amount:float, average:float} $sales_all
 * @var list<array{day:string, orders:int, amount:float}> $sales_by_day
 * @var list<array{method:string, orders:int, amount:float}> $sales_by_method
 * @var list<array{status:string, count:int, amount:float}> $orders
 * @var int $open_orders
 * @var list<array{name:string, sku:?string, units:int, amount:float}> $top_products
 * @var array{amount:float, count:int, skipped:int, recipients:int, all_time:float, this_month:float} $commissions
 * @var list<array{level:int, type:string, count:int, amount:float, skipped:int}> $levels
 * @var array{amount:float, count:int, skipped:int, voided:int, unrecovered:float, recipients:int, all_time:float, this_month:float} $unilevel
 * @var list<array{level:int, count:int, amount:float, skipped:int}> $unilevel_levels
 * @var list<array{product_id:int, product:string, count:int, amount:float, skipped:int}> $unilevel_products
 * @var list<array<string, mixed>> $unilevel_periods
 * @var array{paid:float, pending:float, awarded:float, paid_rows:int, pending_rows:int, recipients:int, paid_recipients:int, skipped:int, average:float, periods:int, paid_sales:float, payout_ratio:float, paid_this_month:float} $royalty
 * @var list<array{rank:int, name:string, recipients:int, paid_recipients:int, paid:float, pending:float, skipped:int, average:float}> $royalty_ranks
 * @var list<array{period:string, status:string, award_count:int, paid_count:int, skipped_count:int, award_total:float, paid_total:float}> $royalty_periods
 * @var array{royalty:float, sales:float, ratio:float} $royalty_ratio
 * @var array{credited:float, count:int, recipients:int, baseline:float, baseline_rows:int, awards:int, average:float, all_time:float, this_month:float} $team_harvest
 * @var list<array{level:int, amount:float, threshold:int, slots:int, credited:int, credited_total:float, baseline:int, baseline_total:float}> $team_harvest_levels
 * @var list<array{month:string, awards:int, credited:int, credited_total:float, baseline:int, baseline_total:float}> $team_harvest_months
 * @var array<string, mixed> $team_harvest_queue
 * @var array{levels:int, members:int, amount:float, by_level:array<int, array<string, mixed>>} $team_harvest_open
 * @var int $team_harvest_max
 * @var array{credited:float, count:int, recipients:int, baseline:float, baseline_rows:int, awards:int, average:float, all_time:float, this_month:float} $general_harvest
 * @var list<array{level:int, amount:float, threshold:int, slots:int, credited:int, credited_total:float, baseline:int, baseline_total:float}> $general_harvest_levels
 * @var list<array{month:string, awards:int, credited:int, credited_total:float, baseline:int, baseline_total:float}> $general_harvest_months
 * @var list<array{band:string, from:int, to:int, nodes:int, paid:float, credited:int, baseline:int}> $general_harvest_bands
 * @var array{state:array<string, mixed>, frontier:list<array<string, mixed>>, backlog:array<string, mixed>, open:array<string, mixed>} $general_harvest_board
 * @var array{amount:float, count:int, cancelled:int, cancelled_total:float, voided:int, voided_total:float, unrecovered:float, recipients:int, all_time:float, this_month:float, pending_amount:float, pending_count:int, self_total:float, pair_total:float, points_left:int, points_right:int} $binary
 * @var list<array{kind:string, count:int, amount:float, recipients:int, credited:int, pending:int}> $binary_by_kind
 * @var list<array{day:string, awards:int, amount:float, pending_amount:float, points_left:int, points_right:int}> $binary_by_day
 * @var list<array{product_id:int, product:string, points_placed:int, awards:int, self_total:float, pair_total:float}> $binary_products
 * @var list<array{user_id:int, username:string, personal_points:int, left_points:int, right_points:int, pairs_paid:int}> $binary_top_nodes
 * @var array{stream_on:bool, products_on_no_points:int, products_off:int, members_unplaced:int, members_total:int} $binary_readiness
 * @var array{amount:float, count:int, cancelled:int, cancelled_total:float, voided:int, voided_total:float, unrecovered:float, recipients:int, all_time:float, this_month:float, pending_amount:float, pending_count:int, points_placed:int, activations:int} $package_binary
 * @var list<array{package_id:int, package:string, activations:int, points_placed:int, pairs:int, amount:float, recipients:int}> $package_binary_by_package
 * @var list<array{activation_id:int, user_id:int, username:string, package:string, points:int, pairs:int, amount:float, status:string, processed_at:?string}> $package_binary_by_activation
 * @var array{accounts:int, float:float, withdrawable:float, credited_today:float, debited_today:float, movements_today:int} $wallet
 * @var array{by_status:list<array{status:string,count:int,amount:float,fees:float}>, by_method:list<array{method:string,count:int,amount:float}>, held:float, held_requests:int, completed_amount:float, completed_fees:float} $payouts
 * @var list<array<string, mixed>> $codes
 * @var array{total:int, members:int, active:int, pending:int, suspended:int, new_30d:int} $members
 * @var array{ok:bool, checked_at:string, totals:array{checks:int,failing:int}, sections:list<array<string,mixed>>} $health
 * @var array<string, string> $export_types
 * @var string $export_url
 * @var array{surface:string, enabled:bool, revision:int, etag:string, interval:int} $live
 */

$live = $live ?? [
    'surface'  => 'admin.reports',
    'enabled'  => false,
    'revision' => 0,
    'etag'     => '',
    'interval' => 30000,
];

$exportTypes    = $export_types ?? ReportService::EXPORTS;

/* Binary officially off: the stream's export entries are hidden with its
 * report sections. A stream that is on keeps its own export. */
$exportTypes = array_filter(
    $exportTypes,
    static fn (string $type): bool => match ($type) {
        'binary'         => BinaryService::enabled(),
        'package_binary' => PackageBinaryService::enabled(),
        default          => true,
    },
    ARRAY_FILTER_USE_KEY
);

$exportUrl      = $export_url ?? url('admin/reports/export');
$query          = '?from=' . rawurlencode((string) $range['from']) . '&to=' . rawurlencode((string) $range['to']);
$defaultRange   = ReportService::range(null, null);
$hasCustomRange = $range['from'] !== $defaultRange['from'] || $range['to'] !== $defaultRange['to'];

/* Binary officially off: the stream's report sections and nav anchor are
 * hidden with the feature (the admin settings switches stay). */
$showProductBinary = BinaryService::enabled();
$showPackageBinary = PackageBinaryService::enabled();
?>

            <div
              class="container-xxl flex-grow-1 container-p-y reports-page"
              data-live-surface="<?= e($live['surface']) ?>"
              data-live-enabled="<?= $live['enabled'] ? '1' : '0' ?>"
              data-live-revision="<?= (int) $live['revision'] ?>"
              data-live-etag="<?= e((string) $live['etag']) ?>"
              data-live-interval="<?= (int) $live['interval'] ?>"
            >
<?= View::partial('page_header', [
    'title'       => 'Reports',
    'description' => 'Sales, commissions, wallets, withdrawals and registration codes for'
        . ' <strong>' . e($range['label']) . '</strong>.'
        . ' <span class="small text-body-secondary" data-live-status aria-live="polite"></span>',
    'actions'     => '<div class="d-flex flex-wrap align-items-center gap-2">'
        . '<div class="dropdown">'
        . '<button class="btn btn-label-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">'
        . '<i class="icon-base bx bx-download me-1"></i> Export CSV</button>'
        . '<ul class="dropdown-menu dropdown-menu-end">'
        . implode('', array_map(
            static fn (string $type, string $label): string => '<li><a class="dropdown-item" href="'
                . e($exportUrl . $query . '&type=' . rawurlencode($type)) . '">'
                . '<i class="icon-base bx bx-file me-2"></i>' . e($label) . '</a></li>',
            array_keys($exportTypes),
            array_values($exportTypes)
        ))
        . '</ul></div>'
        . '<a href="' . e(url('admin/wallets')) . '" class="btn btn-label-primary">'
        . '<i class="icon-base bx bx-wallet me-1"></i> E-wallet monitor</a>'
        . '</div>',
]) ?>

              <div class="card mb-6">
                <div class="card-body">
                  <form method="GET" action="<?= e(url('admin/reports')) ?>" class="d-flex flex-wrap align-items-end gap-3 reports-range">
                    <div class="reports-range-field">
                      <label class="form-label" for="reports-from">From</label>
                      <input type="date" name="from" id="reports-from" class="form-control" value="<?= e($range['from']) ?>" max="<?= e(date('Y-m-d')) ?>" />
                    </div>
                    <div class="reports-range-field">
                      <label class="form-label" for="reports-to">To</label>
                      <input type="date" name="to" id="reports-to" class="form-control" value="<?= e($range['to']) ?>" max="<?= e(date('Y-m-d')) ?>" />
                    </div>
                    <div class="d-flex align-items-center gap-2">
                      <button type="submit" class="btn btn-primary">
                        <i class="icon-base bx bx-filter-alt me-1"></i> Apply
                      </button>
<?php if ($hasCustomRange): ?>
                      <a href="<?= e(url('admin/reports')) ?>" class="btn btn-label-secondary">
                        <i class="icon-base bx bx-x me-1"></i> Clear filters
                      </a>
<?php endif; ?>
                      <a href="<?= e(url('admin/reports')) ?>" class="btn btn-label-secondary">Last 30 days</a>
                    </div>
                    <span class="text-body-secondary small ms-auto">
                      <?= (int) $range['days'] ?> day<?= (int) $range['days'] === 1 ? '' : 's' ?>
                      · windows are capped at <?= ReportService::MAX_DAYS ?> days
                    </span>
                  </form>
                </div>
              </div>

<?= View::capture('admin/reports/_nav') ?>

<?= View::capture('admin/reports/_kpis', [
    'sales'       => $sales,
    'sales_today' => $sales_today,
    'sales_30d'   => $sales_30d,
    'commissions' => $commissions,
    'wallet'      => $wallet,
    'payouts'     => $payouts,
    'codes'       => $codes,
    'range'       => $range,
]) ?>

              <div class="row g-6 mb-6 report-section" id="report-health">
                <div class="col-12 col-xl-7">
<?= View::capture('admin/reports/_health', ['health' => $health]) ?>
                </div>
                <div class="col-12 col-xl-5">
<?= View::capture('admin/reports/_orders', ['orders' => $orders, 'open_orders' => $open_orders]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6 report-section" id="report-sales">
                <div class="col-12 col-xl-8">
<?= View::capture('admin/reports/_sales', [
    'sales'           => $sales,
    'sales_by_day'    => $sales_by_day,
    'sales_by_method' => $sales_by_method,
    'range'           => $range,
]) ?>
                </div>
                <div class="col-12 col-xl-4">
<?= View::capture('admin/reports/_top_products', [
    'top_products' => $top_products,
    'range'        => $range,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6 report-section" id="report-commissions">
                <div class="col-12 col-xl-7">
<?= View::capture('admin/reports/_commissions', [
    'commissions' => $commissions,
    'levels'      => $levels,
    'range'       => $range,
]) ?>
                </div>
                <div class="col-12 col-xl-5">
<?= View::capture('admin/reports/_payouts', [
    'payouts' => $payouts,
    'range'   => $range,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6 report-section" id="report-unilevel">
                <div class="col-12 col-xl-4">
<?= View::capture('admin/reports/_unilevel', [
    'unilevel' => $unilevel,
    'range'    => $range,
]) ?>
                </div>
                <div class="col-12 col-xl-8">
<?= View::capture('admin/reports/_unilevel_levels', [
    'unilevel_levels' => $unilevel_levels,
    'range'           => $range,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6">
                <div class="col-12 col-xl-7">
<?= View::capture('admin/reports/_unilevel_products', [
    'unilevel_products' => $unilevel_products,
    'range'             => $range,
]) ?>
                </div>
                <div class="col-12 col-xl-5">
<?= View::capture('admin/reports/_unilevel_periods', [
    'unilevel_periods' => $unilevel_periods,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6 report-section" id="report-royalty">
                <div class="col-12 col-xl-4">
<?= View::capture('admin/reports/_royalty', [
    'royalty'       => $royalty,
    'royalty_ratio' => $royalty_ratio,
    'range'         => $range,
]) ?>
                </div>
                <div class="col-12 col-xl-8">
<?= View::capture('admin/reports/_royalty_ranks', [
    'royalty_ranks' => $royalty_ranks,
    'range'         => $range,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6">
                <div class="col-12 col-xl-7">
<?= View::capture('admin/reports/_royalty_periods', [
    'royalty_periods' => $royalty_periods,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6 report-section" id="report-team-harvest">
                <div class="col-12">
<?= View::capture('admin/reports/_team_harvest', [
    'team_harvest'        => $team_harvest,
    'team_harvest_levels' => $team_harvest_levels,
    'team_harvest_months' => $team_harvest_months,
    'team_harvest_queue'  => $team_harvest_queue,
    'team_harvest_open'   => $team_harvest_open,
    'team_harvest_max'    => $team_harvest_max,
    'range'               => $range,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6 report-section" id="report-general-harvest">
                <div class="col-12">
<?= View::capture('admin/reports/_general_harvest', [
    'general_harvest'        => $general_harvest,
    'general_harvest_levels' => $general_harvest_levels,
    'general_harvest_months' => $general_harvest_months,
    'general_harvest_bands'  => $general_harvest_bands,
    'general_harvest_board'  => $general_harvest_board,
    'range'                  => $range,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6 report-section" id="report-upline-support">
                <div class="col-12">
<?= View::capture('admin/reports/_upline_support', [
    'upline_support'        => $upline_support ?? [],
    'upline_support_levels' => $upline_support_levels ?? [],
    'range'                 => $range,
]) ?>
                </div>
              </div>

<?php if ($showProductBinary): ?>
              <div class="row g-6 mb-6 report-section" id="report-binary">
                <div class="col-12 col-xl-4">
<?= View::capture('admin/reports/_binary', [
    'binary' => $binary,
    'range'  => $range,
]) ?>
                </div>
                <div class="col-12 col-xl-4">
<?= View::capture('admin/reports/_binary_pairs', [
    'binary_by_kind' => $binary_by_kind,
    'binary_by_day'  => $binary_by_day,
    'range'          => $range,
]) ?>
                </div>
                <div class="col-12 col-xl-4">
<?= View::capture('admin/reports/_binary_products', [
    'binary_products' => $binary_products,
    'range'           => $range,
]) ?>
                </div>
              </div>

              <div class="row g-6 mb-6">
                <div class="col-12">
<?= View::capture('admin/reports/_binary_readiness', [
    'binary_readiness' => $binary_readiness,
]) ?>
                </div>
              </div>
<?php endif; ?>

<?php if ($showPackageBinary): ?>
              <div class="row g-6 mb-6">
                <div class="col-12 col-xl-6">
<?= View::capture('admin/reports/_binary_packages', [
    'package_binary_by_package' => $package_binary_by_package,
    'range'                     => $range,
]) ?>
                </div>
                <div class="col-12 col-xl-6">
<?= View::capture('admin/reports/_binary_activations', [
    'package_binary_by_activation' => $package_binary_by_activation,
    'range'                        => $range,
]) ?>
                </div>
              </div>
<?php endif; ?>

<?= View::capture('admin/reports/_codes', ['codes' => $codes]) ?>
            </div>

            <script>
              window.ECOWEALTH_REPORTS = <?= json_encode(
                  [
                      'sales' => [
                          'labels' => array_map(
                              static fn (array $day): string => format_day((string) $day['day']),
                              $sales_by_day
                          ),
                          'values' => array_map(static fn (array $day): float => (float) $day['amount'], $sales_by_day),
                          'orders' => array_map(static fn (array $day): int => (int) $day['orders'], $sales_by_day),
                      ],
                  ],
                  JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
              ) ?: '{}' ?>;
            </script>
