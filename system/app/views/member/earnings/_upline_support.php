<?php
declare(strict_types=1);

/**
 * Member Upline Support statement (Phase 30E, plan §4.4).
 *
 * Shows only the session member's own credited shares: summary cards, the
 * breakdown of non-zero Upline Support ladder levels, filters, rows,
 * pagination and the CSV link. Skipped rows never appear here; they stay
 * in the admin ledger.
 *
 * The partial also renders each live region on its own when `$section` is
 * `stats`, `levels`, `header`, `rows` or `pagination`.
 *
 * @var array{count:int, credited:float, this_month:float, last_at:?string} $totals
 * @var array<int, array<string, mixed>> $levels
 * @var int $user_id
 * @var array{user_id:int, status:string, level:string, package_id:string, from:string, to:string, q:string} $filters
 * @var list<array<string, mixed>> $awards
 * @var Paginator $pager
 * @var string $wallet_url
 * @var string $statement_url
 * @var string $export_url
 * @var string $section 'all', 'stats', 'levels', 'header', 'rows' or 'pagination'
 */

$section = (string) ($section ?? 'all');
$totals  = array_merge([
    'count'      => 0,
    'credited'   => 0.0,
    'this_month' => 0.0,
    'last_at'    => null,
], $totals ?? []);
$levels      = $levels ?? UplineSupportAward::statementLevelsForUser((int) ($user_id ?? 0));
$filters     = $filters ?? UplineSupportAward::filterDefaults();
$awards      = $awards ?? [];
$pager       = $pager ?? new Paginator(0, Paginator::perPageFromRequest());
$wallet_url  = $wallet_url ?? url('wallet');
$statement_url = $statement_url ?? url('earnings?ledger=upline_support');
$export_url  = $export_url ?? url('earnings/export?ledger=upline_support');

$hasFilters = (string) $filters['level'] !== ''
    || (string) $filters['from'] !== ''
    || (string) $filters['to'] !== ''
    || (string) $filters['q'] !== '';

$count      = (int) ($totals['count'] ?? 0);
$lastAt     = $totals['last_at'] ?? null;

$cards = [
    [
        'label' => 'Total credited',
        'value' => money((float) $totals['credited']),
        'hint'  => $count === 0
            ? 'No Upline Support share yet'
            : $count . ' credited share' . ($count === 1 ? '' : 's') . ' in your e-wallet',
        'icon'  => 'bx-wallet',
        'tone'  => 'success',
    ],
    [
        'label' => 'This month',
        'value' => money((float) $totals['this_month']),
        'hint'  => 'Credited since the first of the month',
        'icon'  => 'bx-calendar',
        'tone'  => 'primary',
    ],
    [
        'label' => 'Awards',
        'value' => (string) $count,
        'hint'  => 'Credited shares — one per triggering commission and level',
        'icon'  => 'bx-list-check',
        'tone'  => 'info',
    ],
    [
        'label' => 'Last award',
        'value' => $lastAt === null || $lastAt === '' ? '—' : format_date((string) $lastAt),
        'hint'  => $lastAt === null || $lastAt === ''
            ? 'No award has been credited yet'
            : 'Most recent credited share',
        'icon'  => 'bx-time-five',
        'tone'  => 'secondary',
    ],
];

?>

<?php if ($section === 'stats'): ?>
              <div class="row g-6 mb-6" data-live-region="earnings-upline-support-stats">
<?php foreach ($cards as $card): ?>
                <div class="col-sm-6 col-xl-3">
                  <?= View::partial('stat_card', $card) ?>
                </div>
<?php endforeach; ?>
              </div>
              <?php return; ?>
<?php endif; ?>

<?php if ($section === 'levels'): ?>
              <div class="card mb-6" data-live-region="earnings-upline-support-levels">
                <div class="card-header">
                  <h5 class="card-title mb-0">Level breakdown</h5>
                </div>
                <div class="table-responsive">
                  <table class="table table-hover align-middle commission-table mb-0">
                    <thead>
                      <tr>
                        <th scope="col">Level</th>
                        <th scope="col" class="text-end">Awards</th>
                        <th scope="col" class="text-end">Credited</th>
                      </tr>
                    </thead>
                    <tbody>
<?php foreach ($levels as $level => $row): ?>
<?php
    $level = (int) $level;
    if ($level < UplineSupportAward::LEVEL_MIN || $level > UplineSupportAward::LEVEL_MAX || !is_array($row)) {
        continue;
    }
    $levelRows   = (int) ($row['count'] ?? 0);
    $levelAmount = (float) ($row['amount'] ?? 0.0);
?>
                      <tr>
                        <td class="text-nowrap fw-medium">Level <?= $level ?></td>
                        <td class="text-end text-nowrap"><?= $levelRows ?></td>
                        <td class="text-end text-nowrap <?= $levelAmount > 0 ? 'fw-semibold' : 'text-body-secondary' ?>">
                          <?= e(money($levelAmount)) ?>
                        </td>
                      </tr>
<?php endforeach; ?>
<?php if ($levels === []): ?>
                      <tr>
                        <td colspan="3" class="text-center text-body-secondary py-4">No Upline Support awards yet.</td>
                      </tr>
<?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>
              <?php return; ?>
<?php endif; ?>

<?php if ($section === 'header'): ?>
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3" data-live-region="earnings-upline-support-header">
                  <div>
                    <h5 class="mb-1">Your Upline Support history</h5>
                    <p class="text-body-secondary mb-0 small">
                      Every credited support share from your upline's package referral commissions.
                      Skipped rows stay in the admin ledger.
                    </p>
                  </div>
                  <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-label-primary text-nowrap">
                      <?= (int) $pager->total ?> award<?= $pager->total === 1 ? '' : 's' ?>
                    </span>
                    <a href="<?= e($export_url) ?>" class="btn btn-sm btn-label-secondary">
                      <i class="icon-base bx bx-download me-1"></i> Export CSV
                    </a>
                  </div>
                </div>
                <?php return; ?>
<?php endif; ?>

<?php if ($section === 'rows'): ?>
                    <tbody data-live-region="earnings-upline-support-rows">
<?php if ($awards === []): ?>
                      <tr>
                        <td colspan="9" class="py-0">
<?php
    echo View::partial('empty_state', [
        'icon'  => 'bx bx-up-arrow-circle',
        'title' => $hasFilters ? 'No Upline Support awards match these filters' : 'No Upline Support awards yet',
        'text'  => $hasFilters
            ? 'Try a different level, date range or search.'
            : 'When your upline earns a package referral commission, your eligible support share appears here.',
        'action_href'  => $hasFilters ? $statement_url : '',
        'action_label' => $hasFilters ? 'Clear filters' : '',
    ]);
?>
                        </td>
                      </tr>
<?php endif; ?>
<?php foreach ($awards as $award): ?>
<?php
    $id        = (int) $award['id'];
    $level     = (int) $award['level'];
    $amount    = (float) $award['amount'];
    $status    = (string) $award['status'];
    $isPaid    = $status === UplineSupportAward::STATUS_CREDITED;
    $ledgerId  = ($award['ledger_id'] ?? null) === null ? null : (int) $award['ledger_id'];
    $createdAt = (string) ($award['created_at'] ?? '');
    $earner    = (string) ($award['earner_username'] ?? '');
    $earnerName = trim((string) ($award['earner_name'] ?? ''));
    $sourceId  = (int) $award['source_commission_id'];
    $sourceType = (string) ($award['commission_type'] ?? '');
    $sourceLevel = (int) ($award['commission_level'] ?? 0);
    $packageName = trim((string) ($award['package_name'] ?? ''));
    $walletHref = $wallet_url . '?ref_type=' . UplineSupportAward::REF_TYPE . '&ref_id=' . $id;
?>
                      <tr data-live-key="<?= $id ?>">
                        <td class="text-nowrap commission-col-date">
                          <div><?= e(format_datetime($createdAt)) ?></div>
                        </td>
                        <td>
                          <span class="fw-medium">@<?= e($earner) ?></span>
<?php if ($earnerName !== ''): ?>
                          <div class="small text-body-secondary"><?= e($earnerName) ?></div>
<?php endif; ?>
                        </td>
                        <td>
                          <span class="fw-medium"><?= e(commission_type_label($sourceType)) ?></span>
                          <div class="small text-body-secondary">
                            Source #<?= $sourceId ?><?php if ($sourceLevel > 0): ?> · Level <?= $sourceLevel ?><?php endif; ?>
                          </div>
<?php if ($packageName !== ''): ?>
                          <div class="small text-body-secondary"><?= e($packageName) ?></div>
<?php endif; ?>
                        </td>
                        <td class="text-nowrap fw-medium">Level <?= $level ?></td>
                        <td class="text-end text-nowrap"><?= e(money((float) $award['base_amount'])) ?></td>
                        <td class="text-end text-nowrap"><?= e(number_format((float) $award['rate_pct'], 3, '.', '')) ?>%</td>
                        <td class="text-end text-nowrap"><?= e(money((float) $award['pool_amount'])) ?></td>
                        <td class="text-end text-nowrap fw-semibold <?= $isPaid ? 'commission-amount-credit' : '' ?>">
                          <?= e($isPaid ? money($amount, true) : money($amount)) ?>
                        </td>
                        <td class="text-end text-nowrap">
<?php if ($ledgerId !== null): ?>
                          <a
                            href="<?= e($walletHref) ?>"
                            class="btn btn-sm btn-icon btn-label-secondary"
                            title="Open wallet entry #<?= $ledgerId ?>"
                            aria-label="Open wallet entry"
                          ><i class="icon-base bx bx-wallet"></i></a>
<?php else: ?>
                          <span class="text-body-secondary small">—</span>
<?php endif; ?>
                        </td>
                      </tr>
<?php endforeach; ?>
                    </tbody>
              <?php return; ?>
<?php endif; ?>

<?php if ($section === 'pagination'): ?>
              <nav class="mt-3" aria-label="Upline Support awards" data-live-region="earnings-upline-support-pagination">
                <ul class="pagination justify-content-center small">
<?php if ($pager->page > 1): ?>
                  <li class="page-item">
                    <a class="page-link" href="<?= e(url('earnings?ledger=upline_support&page=' . ($pager->page - 1))) ?>">Previous</a>
                  </li>
<?php endif; ?>
<?php for ($page = max(1, $pager->page - 2); $page <= min($pager->pages, $pager->page + 2); $page++): ?>
                  <li class="page-item<?= $page === $pager->page ? ' active' : '' ?>">
                    <a class="page-link" href="<?= e(url('earnings?ledger=upline_support&page=' . $page)) ?>"><?= $page ?></a>
                  </li>
<?php endfor; ?>
<?php if ($pager->page < $pager->pages): ?>
                  <li class="page-item">
                    <a class="page-link" href="<?= e(url('earnings?ledger=upline_support&page=' . ($pager->page + 1))) ?>">Next</a>
                  </li>
<?php endif; ?>
                </ul>
              </nav>
              <?php return; ?>
<?php endif; ?>

              <div class="row g-6 mb-6" data-live-region="earnings-upline-support-stats">
<?php foreach ($cards as $card): ?>
                <div class="col-sm-6 col-xl-3">
                  <?= View::partial('stat_card', $card) ?>
                </div>
<?php endforeach; ?>
              </div>

              <div class="card mb-6" data-live-region="earnings-upline-support-levels">
                <div class="card-header">
                  <h5 class="card-title mb-0">Level breakdown</h5>
                </div>
                <div class="table-responsive">
                  <table class="table table-hover align-middle commission-table mb-0">
                    <thead>
                      <tr>
                        <th scope="col">Level</th>
                        <th scope="col" class="text-end">Awards</th>
                        <th scope="col" class="text-end">Credited</th>
                      </tr>
                    </thead>
                    <tbody>
<?php foreach ($levels as $level => $row): ?>
<?php
    $level = (int) $level;
    if ($level < UplineSupportAward::LEVEL_MIN || $level > UplineSupportAward::LEVEL_MAX || !is_array($row)) {
        continue;
    }
    $levelRows   = (int) ($row['count'] ?? 0);
    $levelAmount = (float) ($row['amount'] ?? 0.0);
?>
                      <tr>
                        <td class="text-nowrap fw-medium">Level <?= $level ?></td>
                        <td class="text-end text-nowrap"><?= $levelRows ?></td>
                        <td class="text-end text-nowrap <?= $levelAmount > 0 ? 'fw-semibold' : 'text-body-secondary' ?>">
                          <?= e(money($levelAmount)) ?>
                        </td>
                      </tr>
<?php endforeach; ?>
<?php if ($levels === []): ?>
                      <tr>
                        <td colspan="3" class="text-center text-body-secondary py-4">No Upline Support awards yet.</td>
                      </tr>
<?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>

              <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3" data-live-region="earnings-upline-support-header">
                  <div>
                    <h5 class="mb-1">Your Upline Support history</h5>
                    <p class="text-body-secondary mb-0 small">
                      Every credited support share from your upline's package referral commissions.
                      Skipped rows stay in the admin ledger.
                    </p>
                  </div>
                  <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-label-primary text-nowrap">
                      <?= (int) $pager->total ?> award<?= $pager->total === 1 ? '' : 's' ?>
                    </span>
                    <a href="<?= e($export_url) ?>" class="btn btn-sm btn-label-secondary">
                      <i class="icon-base bx bx-download me-1"></i> Export CSV
                    </a>
                  </div>
                </div>

                <div class="card-body border-bottom">
                  <form method="GET" action="<?= e($statement_url) ?>" class="d-flex flex-wrap align-items-end gap-3 commission-filters">
                    <?= per_page_hidden() ?>
                    <input type="hidden" name="ledger" value="upline_support" />

                    <div class="commission-filter-field">
                      <label class="form-label" for="upline-support-filter-level">Level</label>
                      <select name="level" id="upline-support-filter-level" class="form-select">
                        <option value="">All levels</option>
<?php for ($level = UplineSupportAward::LEVEL_MIN; $level <= UplineSupportAward::LEVEL_MAX; $level++): ?>
                        <option value="<?= $level ?>" <?= $filters['level'] === (string) $level ? 'selected' : '' ?>>Level <?= $level ?></option>
<?php endfor; ?>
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

                    <div class="commission-filter-field commission-filter-wide">
                      <label class="form-label" for="upline-support-filter-q">Earner or source</label>
                      <input
                        type="search"
                        name="q"
                        id="upline-support-filter-q"
                        class="form-control"
                        value="<?= e((string) $filters['q']) ?>"
                        placeholder="Earner username, type or source id…"
                      />
                    </div>

                    <div class="commission-filter-actions">
                      <button type="submit" class="btn btn-primary">Filter</button>
<?php if ($hasFilters): ?>
                      <a href="<?= e($statement_url) ?>" class="btn btn-label-secondary ms-2">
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
                        <th scope="col" class="commission-col-date">Date</th>
                        <th scope="col">Earner</th>
                        <th scope="col">Source commission</th>
                        <th scope="col">Level</th>
                        <th scope="col" class="text-end">Base</th>
                        <th scope="col" class="text-end">Rate</th>
                        <th scope="col" class="text-end">Pool</th>
                        <th scope="col" class="text-end">Amount</th>
                        <th scope="col" class="text-end">Wallet</th>
                      </tr>
                    </thead>
                    <tbody data-live-region="earnings-upline-support-rows">
<?php if ($awards === []): ?>
                      <tr>
                        <td colspan="9" class="py-0">
<?php
    echo View::partial('empty_state', [
        'icon'  => 'bx bx-up-arrow-circle',
        'title' => $hasFilters ? 'No Upline Support awards match these filters' : 'No Upline Support awards yet',
        'text'  => $hasFilters
            ? 'Try a different level, date range or search.'
            : 'When your upline earns a package referral commission, your eligible support share appears here.',
        'action_href'  => $hasFilters ? $statement_url : '',
        'action_label' => $hasFilters ? 'Clear filters' : '',
    ]);
?>
                        </td>
                      </tr>
<?php endif; ?>
<?php foreach ($awards as $award): ?>
<?php
    $id        = (int) $award['id'];
    $level     = (int) $award['level'];
    $amount    = (float) $award['amount'];
    $status    = (string) $award['status'];
    $isPaid    = $status === UplineSupportAward::STATUS_CREDITED;
    $ledgerId  = ($award['ledger_id'] ?? null) === null ? null : (int) $award['ledger_id'];
    $createdAt = (string) ($award['created_at'] ?? '');
    $earner    = (string) ($award['earner_username'] ?? '');
    $earnerName = trim((string) ($award['earner_name'] ?? ''));
    $sourceId  = (int) $award['source_commission_id'];
    $sourceType = (string) ($award['commission_type'] ?? '');
    $sourceLevel = (int) ($award['commission_level'] ?? 0);
    $packageName = trim((string) ($award['package_name'] ?? ''));
    $walletHref = $wallet_url . '?ref_type=' . UplineSupportAward::REF_TYPE . '&ref_id=' . $id;
?>
                      <tr data-live-key="<?= $id ?>">
                        <td class="text-nowrap commission-col-date">
                          <div><?= e(format_datetime($createdAt)) ?></div>
                        </td>
                        <td>
                          <span class="fw-medium">@<?= e($earner) ?></span>
<?php if ($earnerName !== ''): ?>
                          <div class="small text-body-secondary"><?= e($earnerName) ?></div>
<?php endif; ?>
                        </td>
                        <td>
                          <span class="fw-medium"><?= e(commission_type_label($sourceType)) ?></span>
                          <div class="small text-body-secondary">
                            Source #<?= $sourceId ?><?php if ($sourceLevel > 0): ?> · Level <?= $sourceLevel ?><?php endif; ?>
                          </div>
<?php if ($packageName !== ''): ?>
                          <div class="small text-body-secondary"><?= e($packageName) ?></div>
<?php endif; ?>
                        </td>
                        <td class="text-nowrap fw-medium">Level <?= $level ?></td>
                        <td class="text-end text-nowrap"><?= e(money((float) $award['base_amount'])) ?></td>
                        <td class="text-end text-nowrap"><?= e(number_format((float) $award['rate_pct'], 3, '.', '')) ?>%</td>
                        <td class="text-end text-nowrap"><?= e(money((float) $award['pool_amount'])) ?></td>
                        <td class="text-end text-nowrap fw-semibold <?= $isPaid ? 'commission-amount-credit' : '' ?>">
                          <?= e($isPaid ? money($amount, true) : money($amount)) ?>
                        </td>
                        <td class="text-end text-nowrap">
<?php if ($ledgerId !== null): ?>
                          <a
                            href="<?= e($walletHref) ?>"
                            class="btn btn-sm btn-icon btn-label-secondary"
                            title="Open wallet entry #<?= $ledgerId ?>"
                            aria-label="Open wallet entry"
                          ><i class="icon-base bx bx-wallet"></i></a>
<?php else: ?>
                          <span class="text-body-secondary small">—</span>
<?php endif; ?>
                        </td>
                      </tr>
<?php endforeach; ?>
                    </tbody>
                  </table>
                </div>

                <div class="card-body pt-3">
                  <nav aria-label="Upline Support awards" data-live-region="earnings-upline-support-pagination">
                    <ul class="pagination justify-content-center small mb-0">
<?php if ($pager->page > 1): ?>
                      <li class="page-item">
                        <a class="page-link" href="<?= e(url('earnings?ledger=upline_support&page=' . ($pager->page - 1))) ?>">Previous</a>
                      </li>
<?php endif; ?>
<?php for ($page = max(1, $pager->page - 2); $page <= min($pager->pages, $pager->page + 2); $page++): ?>
                      <li class="page-item<?= $page === $pager->page ? ' active' : '' ?>">
                        <a class="page-link" href="<?= e(url('earnings?ledger=upline_support&page=' . $page)) ?>"><?= $page ?></a>
                      </li>
<?php endfor; ?>
<?php if ($pager->page < $pager->pages): ?>
                      <li class="page-item">
                        <a class="page-link" href="<?= e(url('earnings?ledger=upline_support&page=' . ($pager->page + 1))) ?>">Next</a>
                      </li>
<?php endif; ?>
                    </ul>
                  </nav>
                </div>
              </div>
