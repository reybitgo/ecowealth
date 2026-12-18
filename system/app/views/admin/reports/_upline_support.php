<?php
declare(strict_types=1);

/**
 * Reports — Upline Support (Phase 30F).
 *
 * The window's credited total, rows, recipients, skipped rows and pool
 * total, plus the ten downline levels. The numbers come from
 * `Report::uplineSupportSummary()` / `uplineSupportByLevel()`, the same
 * read model the admin ledger uses, so the desk and the ledger cannot
 * disagree.
 *
 * @var array{credited:float, count:int, recipients:int, skipped:int,
 *            pool_total:float, average:float, all_time:float, this_month:float} $upline_support
 * @var list<array{level:int, count:int, amount:float, skipped:int, pool_total:float}> $upline_support_levels
 * @var array{from:string, to:string, days:int, label:string} $range
 */

$summary = array_merge([
    'credited' => 0.0, 'count' => 0, 'recipients' => 0, 'skipped' => 0,
    'pool_total' => 0.0, 'average' => 0.0, 'all_time' => 0.0, 'this_month' => 0.0,
], $upline_support ?? []);

$levels  = is_array($upline_support_levels ?? null) ? $upline_support_levels : [];
$range   = $range ?? ['label' => ''];
$ledger  = url('admin/commissions?ledger=upline_support');
$export  = url('admin/reports/export') . '?from=' . rawurlencode((string) ($range['from'] ?? ''))
    . '&to=' . rawurlencode((string) ($range['to'] ?? '')) . '&type=upline_support';
?>
              <div class="card mb-6 report-upline-support-card" data-live-region="report-upline-support">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <div>
                    <h5 class="mb-1">Upline Support</h5>
                    <p class="text-body-secondary small mb-0">
                      Company-funded pool shares decided in <?= e($range['label']) ?>.
                    </p>
                  </div>
                  <div class="d-flex flex-wrap align-items-center gap-2">
                    <a href="<?= e($ledger) ?>" class="btn btn-sm btn-label-primary">Ledger</a>
                    <a href="<?= e($export) ?>" class="btn btn-sm btn-label-secondary">Export CSV</a>
                  </div>
                </div>
                <div class="card-body">
                  <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3">
                    <h3 class="mb-0"><?= e(money((float) $summary['credited'])) ?></h3>
                    <span class="text-body-secondary small">
                      credited in this window across <?= (int) $summary['count'] ?>
                      award<?= (int) $summary['count'] === 1 ? '' : 's' ?>
                      to <?= (int) $summary['recipients'] ?> recipient<?= (int) $summary['recipients'] === 1 ? '' : 's' ?>
                    </span>
                  </div>

                  <div class="row g-3">
                    <div class="col-6 col-md-4 col-xl-4">
                      <div class="text-body-secondary small">Credited total</div>
                      <div class="fw-semibold"><?= e(money((float) $summary['credited'])) ?></div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-4">
                      <div class="text-body-secondary small">Credited rows</div>
                      <div class="fw-semibold"><?= (int) $summary['count'] ?></div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-4">
                      <div class="text-body-secondary small">Recipients</div>
                      <div class="fw-semibold"><?= (int) $summary['recipients'] ?></div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-4">
                      <div class="text-body-secondary small">Skipped rows</div>
                      <div class="fw-semibold"><?= (int) $summary['skipped'] ?></div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-4">
                      <div class="text-body-secondary small">Pool total</div>
                      <div class="fw-semibold"><?= e(money((float) $summary['pool_total'])) ?></div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-4">
                      <div class="text-body-secondary small">This month</div>
                      <div class="fw-semibold"><?= e(money((float) $summary['this_month'])) ?></div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-4">
                      <div class="text-body-secondary small">All time</div>
                      <div class="fw-semibold"><?= e(money((float) $summary['all_time'])) ?></div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-4">
                      <div class="text-body-secondary small">Average share</div>
                      <div class="fw-semibold"><?= e(money((float) $summary['average'])) ?></div>
                    </div>
                  </div>

                  <hr class="my-3" />

                  <h6 class="mb-2">By downline level</h6>
                  <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 report-table">
                      <thead>
                        <tr>
                          <th scope="col">Level</th>
                          <th scope="col" class="text-end">Credited rows</th>
                          <th scope="col" class="text-end">Skipped</th>
                          <th scope="col" class="text-end">Pool total</th>
                          <th scope="col" class="text-end">Credited total</th>
                        </tr>
                      </thead>
                      <tbody>
<?php foreach ($levels as $level): ?>
                        <tr>
                          <td class="text-nowrap fw-medium">Level <?= (int) $level['level'] ?></td>
                          <td class="text-end"><?= (int) $level['count'] ?></td>
                          <td class="text-end"><?= (int) $level['skipped'] ?></td>
                          <td class="text-end text-nowrap"><?= e(money((float) $level['pool_total'])) ?></td>
                          <td class="text-end text-nowrap"><?= e(money((float) $level['amount'])) ?></td>
                        </tr>
<?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
                <div class="card-footer small text-body-secondary">
                  Skipped rows are audit notes and never money. A credited row is already in the
                  recipient's wallet; the pool total counts each level pool once.
                </div>
              </div>
