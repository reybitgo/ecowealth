<?php
declare(strict_types=1);

/**
 * Admin Upline Support ledger — counters, heading, filters and table shell
 * (Phase 30E, plan §4.3).
 *
 * The summary tiles describe the whole ledger; filtering the rows below
 * never rewrites them. The partial also renders its heading and summary
 * as standalone live fragments when `$section` is `header` or `stats`.
 *
 * @var array<string, mixed> $stats
 * @var array{user_id:int, status:string, level:string, package_id:string, from:string, to:string, q:string} $filters
 * @var Paginator $pager
 * @var list<array<string, mixed>> $awards
 * @var list<array<string, mixed>> $packages
 * @var string $section 'all', 'header' or 'stats'
 */

$section = (string) ($section ?? 'all');
$stats   = array_merge([
    'credited_total' => 0.0,
    'credited_rows'  => 0,
    'credited'       => 0,
    'skipped_rows'   => 0,
    'skipped'        => 0,
    'recipients'     => 0,
    'average'        => 0.0,
    'pool_total'     => 0.0,
    'this_month'     => 0.0,
    'rows'           => 0,
], $stats ?? []);
$filters = $filters ?? UplineSupportAward::filterDefaults();
$pager   = $pager ?? new Paginator(0, Paginator::perPageFromRequest());
$awards  = $awards ?? [];
$packages = is_array($packages ?? null) && $packages !== [] ? $packages : Package::all();

$hasFilters = (string) $filters['status'] !== ''
    || (string) $filters['level'] !== ''
    || (string) $filters['package_id'] !== ''
    || (string) $filters['from'] !== ''
    || (string) $filters['to'] !== ''
    || (string) $filters['q'] !== '';

$creditedRows = (int) ($stats['credited_rows'] ?? $stats['credited'] ?? 0);
$skippedRows  = (int) ($stats['skipped_rows'] ?? $stats['skipped'] ?? 0);
$recipients   = (int) $stats['recipients'];

$cards = [
    [
        'label' => 'Credited total',
        'value' => money((float) $stats['credited_total']),
        'hint'  => $creditedRows . ' credited row' . ($creditedRows === 1 ? '' : 's') . ' in the wallets',
        'icon'  => 'bx-wallet',
        'tone'  => 'success',
    ],
    [
        'label' => 'This month',
        'value' => money((float) $stats['this_month']),
        'hint'  => 'Credited since the first of the month',
        'icon'  => 'bx-calendar',
        'tone'  => 'primary',
    ],
    [
        'label' => 'Credited rows',
        'value' => (string) $creditedRows,
        'hint'  => 'Paid shares — one row per recipient and level',
        'icon'  => 'bx-list-check',
        'tone'  => 'info',
    ],
    [
        'label' => 'Skipped rows',
        'value' => (string) $skippedRows,
        'hint'  => 'Ineligible or zero-share rows — no money moved',
        'icon'  => 'bx-block',
        'tone'  => 'warning',
    ],
    [
        'label' => 'Recipients',
        'value' => (string) $recipients,
        'hint'  => 'Members with at least one paid share',
        'icon'  => 'bx-user-check',
        'tone'  => 'secondary',
    ],
    [
        'label' => 'Average',
        'value' => money((float) $stats['average']),
        'hint'  => 'Average credited share',
        'icon'  => 'bx-calculator',
        'tone'  => 'dark',
    ],
    [
        'label' => 'Pool total',
        'value' => money((float) $stats['pool_total']),
        'hint'  => 'Total support pools across credited events',
        'icon'  => 'bx-layer',
        'tone'  => 'dark',
    ],
];

$statusOptions = ['' => 'All statuses'];
foreach (UplineSupportAward::STATUSES as $statusKey) {
    $statusOptions[$statusKey] = UplineSupportAward::STATUS_LABELS[$statusKey] ?? ucfirst($statusKey);
}

$levelOptions = [['value' => '', 'label' => 'All levels']];
for ($level = UplineSupportAward::LEVEL_MIN; $level <= UplineSupportAward::LEVEL_MAX; $level++) {
    $levelOptions[] = ['value' => (string) $level, 'label' => 'Level ' . $level];
}
?>

<?php if ($section === 'stats'): ?>
              <div class="row g-6 mb-6" data-live-region="upline-support-stats">
<?php foreach ($cards as $card): ?>
                <div class="col-6 col-md-4 col-xl-3">
                  <?= View::partial('stat_card', $card) ?>
                </div>
<?php endforeach; ?>
              </div>
              <?php return; ?>
<?php endif; ?>

<?php if ($section === 'header'): ?>
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3" data-live-region="upline-support-header">
                  <div>
                    <h5 class="mb-1">Upline Support ledger</h5>
                    <p class="text-body-secondary mb-0 small">
                      One row per triggering commission, recipient and level. Credited shares are
                      already in the downline's wallet; skipped rows explain why no money moved.
                    </p>
                  </div>
                  <span class="badge bg-label-primary text-nowrap">
                    <?= (int) $pager->total ?> row<?= $pager->total === 1 ? '' : 's' ?>
                  </span>
                </div>
              <?php return; ?>
<?php endif; ?>

              <div class="row g-6 mb-6" data-live-region="upline-support-stats">
<?php foreach ($cards as $card): ?>
                <div class="col-6 col-md-4 col-xl-3">
                  <?= View::partial('stat_card', $card) ?>
                </div>
<?php endforeach; ?>
              </div>

              <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3" data-live-region="upline-support-header">
                  <div>
                    <h5 class="mb-1">Upline Support ledger</h5>
                    <p class="text-body-secondary mb-0 small">
                      One row per triggering commission, recipient and level. Credited shares are
                      already in the downline's wallet; skipped rows explain why no money moved.
                    </p>
                  </div>
                  <span class="badge bg-label-primary text-nowrap">
                    <?= (int) $pager->total ?> row<?= $pager->total === 1 ? '' : 's' ?>
                  </span>
                </div>

                <div class="card-body border-bottom">
                  <form method="GET" action="<?= e($ledger_url ?? url('admin/commissions?ledger=upline_support')) ?>" class="d-flex flex-wrap align-items-end gap-3 commission-filters">
                    <?= per_page_hidden() ?>
                    <input type="hidden" name="ledger" value="upline_support" />

                    <div class="commission-filter-field commission-filter-wide">
                      <label class="form-label" for="upline-support-filter-q">Recipient, earner or source</label>
                      <input
                        type="search"
                        name="q"
                        id="upline-support-filter-q"
                        class="form-control"
                        value="<?= e((string) $filters['q']) ?>"
                        placeholder="Username, name or commission id…"
                      />
                    </div>

                    <div class="commission-filter-field">
                      <label class="form-label" for="upline-support-filter-status">Status</label>
                      <select name="status" id="upline-support-filter-status" class="form-select">
<?php foreach ($statusOptions as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                      </select>
                    </div>

                    <div class="commission-filter-field">
                      <label class="form-label" for="upline-support-filter-level">Level</label>
                      <select name="level" id="upline-support-filter-level" class="form-select">
<?php foreach ($levelOptions as $option): ?>
                        <option value="<?= e($option['value']) ?>" <?= $filters['level'] === $option['value'] ? 'selected' : '' ?>><?= e($option['label']) ?></option>
<?php endforeach; ?>
                      </select>
                    </div>

                    <div class="commission-filter-field commission-filter-wide">
                      <label class="form-label" for="upline-support-filter-package">Package</label>
                      <select name="package_id" id="upline-support-filter-package" class="form-select">
                        <option value="">All packages</option>
<?php foreach ($packages as $package): ?>
                        <option value="<?= (int) $package['id'] ?>" <?= $filters['package_id'] === (string) $package['id'] ? 'selected' : '' ?>><?= e((string) $package['name']) ?></option>
<?php endforeach; ?>
                      </select>
                    </div>

                    <div class="commission-filter-field commission-filter-date">
                      <label class="form-label" for="upline-support-filter-from">From</label>
                      <input type="date" name="from" id="upline-support-filter-from" class="form-control" value="<?= e((string) $filters['from']) ?>" />
                    </div>

                    <div class="commission-filter-field commission-filter-date">
                      <label class="form-label" for="upline-support-filter-to">To</label>
                      <input type="date" name="to" id="upline-support-filter-to" class="form-control" value="<?= e((string) $filters['to']) ?>" />
                    </div>

                    <div class="commission-filter-actions">
                      <button type="submit" class="btn btn-primary">Filter</button>
<?php if ($hasFilters): ?>
                      <a href="<?= e($ledger_url ?? url('admin/commissions?ledger=upline_support')) ?>" class="btn btn-label-secondary ms-2">
                        <i class="icon-base bx bx-x me-1"></i> Clear filters
                      </a>
<?php endif; ?>
                    </div>
                  </form>
                  <div class="text-end">
                    <span class="small text-body-secondary" data-live-status aria-live="polite"></span>
                  </div>
                </div>

                <div class="table-responsive">
                  <table class="table table-hover align-middle commission-table mb-0">
                    <thead>
                      <tr>
                        <th scope="col" class="text-nowrap">Date</th>
                        <th scope="col">Recipient</th>
                        <th scope="col">Earner</th>
                        <th scope="col">Source</th>
                        <th scope="col" class="text-nowrap">Level</th>
                        <th scope="col" class="text-end">Base</th>
                        <th scope="col" class="text-end">Rate</th>
                        <th scope="col" class="text-end">Pool</th>
                        <th scope="col" class="text-end">Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col">Reason</th>
                        <th scope="col" class="text-end">Wallet</th>
                      </tr>
                    </thead>
<?= View::capture('admin/commissions/_upline_support_rows', [
    'awards'  => $awards,
    'filters' => $filters,
    'section' => 'rows',
]) ?>
                  </table>
                </div>

<?= View::capture('admin/commissions/_upline_support_rows', [
    'pager'   => $pager,
    'section' => 'pagination',
]) ?>
              </div>
