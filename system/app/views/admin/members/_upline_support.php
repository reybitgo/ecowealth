<?php
declare(strict_types=1);

/**
 * Admin member page — Upline Support panel (Phase 30F, plan §4.5).
 *
 * Read-only: the member's credited total, award count, this-month
 * figure and newest credited rows, with a link to the admin ledger
 * filtered to this recipient. The numbers come from
 * `UplineSupportAward::totalsForUser()`, the same read the member
 * statement uses.
 *
 * @var array<string, mixed>      $member
 * @var array<string, mixed>|null $upline_support
 */

$member         = $member ?? [];
$upline_support = $upline_support ?? null;

$username  = (string) ($member['username'] ?? '');
$ledgerUrl = url('admin/commissions?ledger=upline_support&q=' . rawurlencode($username));
?>
                  <div class="card" data-live-region="member-upline-support">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="card-title mb-1">Upline Support</h5>
                        <p class="text-body-secondary small mb-0">
                          Company-funded support this member received when their upline earned a package referral commission.
                        </p>
                      </div>
                      <a href="<?= e($ledgerUrl) ?>" class="btn btn-sm btn-label-primary">Open the ledger</a>
                    </div>
<?php if ($upline_support === null): ?>
                    <div class="card-body">
                      <p class="text-body-secondary mb-0">
                        The Upline Support panel is unavailable right now. The rest of this page is unaffected.
                      </p>
                    </div>
<?php else: ?>
<?php
    $enabled  = (bool) ($upline_support['enabled'] ?? false);
    $credited = (float) ($upline_support['credited'] ?? 0);
    $month    = (float) ($upline_support['this_month'] ?? 0);
    $count    = (int) ($upline_support['count'] ?? 0);
    $lastAt   = $upline_support['last_at'] ?? null;
    $recent   = is_array($upline_support['recent'] ?? null) ? $upline_support['recent'] : [];
?>
                    <div class="card-body">
<?php if (!$enabled): ?>
                      <div class="alert alert-warning py-2 small" role="status">
                        Upline Support is currently off. Existing awards stay; no new award is written until
                        the global switch and the package switch are turned on.
                      </div>
<?php endif; ?>
                      <div class="row g-3">
                        <div class="col-6 col-xl-3">
                          <div class="status-tile">
                            <div class="status-tile-label">Total credited</div>
                            <div class="status-tile-value"><?= e(money($credited)) ?></div>
                          </div>
                        </div>
                        <div class="col-6 col-xl-3">
                          <div class="status-tile">
                            <div class="status-tile-label">This month</div>
                            <div class="status-tile-value"><?= e(money($month)) ?></div>
                          </div>
                        </div>
                        <div class="col-6 col-xl-3">
                          <div class="status-tile">
                            <div class="status-tile-label">Awards</div>
                            <div class="status-tile-value"><?= $count ?></div>
                          </div>
                        </div>
                        <div class="col-6 col-xl-3">
                          <div class="status-tile">
                            <div class="status-tile-label">Last award</div>
                            <div class="status-tile-value small">
                              <?= $lastAt === null ? '—' : e(format_datetime((string) $lastAt)) ?>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>

                    <div class="table-responsive border-top">
                      <table class="table table-sm align-middle mb-0">
                        <thead>
                          <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Earner</th>
                            <th scope="col">Level</th>
                            <th scope="col" class="text-end">Amount</th>
                            <th scope="col" class="text-end">Wallet</th>
                          </tr>
                        </thead>
                        <tbody>
<?php foreach ($recent as $award): ?>
                          <tr>
                            <td class="text-nowrap small text-body-secondary">
                              <?= e(format_datetime((string) ($award['created_at'] ?? ''))) ?>
                            </td>
                            <td>@<?= e((string) ($award['earner_username'] ?? '')) ?></td>
                            <td class="text-nowrap fw-medium">Level <?= (int) ($award['level'] ?? 0) ?></td>
                            <td class="text-end text-nowrap"><?= e(money((float) ($award['amount'] ?? 0))) ?></td>
                            <td class="text-end">
<?php if (($award['ledger_id'] ?? null) !== null): ?>
                              <a
                                href="<?= e(url('admin/wallets/' . (int) ($member['id'] ?? 0))) ?>"
                                class="btn btn-sm btn-icon btn-label-secondary"
                                title="Open the wallet movement (ledger #<?= (int) $award['ledger_id'] ?>)"
                                aria-label="Open the wallet movement"
                              ><i class="icon-base bx bx-wallet"></i></a>
<?php else: ?>
                              <span class="text-body-secondary small">—</span>
<?php endif; ?>
                            </td>
                          </tr>
<?php endforeach; ?>
<?php if ($recent === []): ?>
                          <tr>
                            <td colspan="5" class="py-0">
<?php
    echo View::partial('empty_state', [
        'compact' => true,
        'icon'    => 'bx bx-up-arrow-circle',
        'title'   => 'No Upline Support awards yet',
        'text'    => 'Support is credited when an upline earns a package referral commission.',
    ]);
?>
                            </td>
                          </tr>
<?php endif; ?>
                        </tbody>
                      </table>
                    </div>
<?php endif; ?>
                    <div class="card-footer small text-body-secondary">
                      Read-only. The member sees their own credited awards on the Upline Support statement.
                    </div>
                  </div>
