<?php
declare(strict_types=1);

/**
 * Member dashboard — the Upline Support tile (Phase 30F, plan §4.5).
 *
 * A read-out: total credited, this month, award count and a link to the
 * member's Upline Support statement. Hidden when the stream is off and
 * the member has no credited awards.
 *
 * @var array{enabled:bool, credited:float, this_month:float, count:int, last_at:?string}|null $upline_support
 */

$upline_support = $upline_support ?? null;

if (!is_array($upline_support)) {
    return;
}

$enabled  = (bool) ($upline_support['enabled'] ?? false);
$credited = (float) ($upline_support['credited'] ?? 0);
$month    = (float) ($upline_support['this_month'] ?? 0);
$count    = (int) ($upline_support['count'] ?? 0);
$lastAt   = $upline_support['last_at'] ?? null;

/* Off with no awards: nothing to say yet. */
if (!$enabled && $count === 0) {
    return;
}

$statement = url('earnings?ledger=upline_support');
?>
              <div class="row g-6 mb-6" data-live-region="dashboard-upline-support">
                <div class="col-12">
                  <div class="card h-100">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div class="d-flex align-items-center gap-2">
                        <h5 class="card-title mb-0">Upline Support</h5>
                        <span class="badge bg-label-<?= $enabled ? 'info' : 'secondary' ?>">
                          <?= $enabled ? 'Paying' : 'Off' ?>
                        </span>
                      </div>
                      <a href="<?= e($statement) ?>" class="btn btn-sm btn-label-primary">Open statement</a>
                    </div>
                    <div class="card-body">
                      <p class="small text-body-secondary mb-3">
                        Company-funded support paid to you when your upline earns a package referral commission.
                      </p>
                      <div class="row g-3">
                        <div class="col-6 col-lg-4">
                          <div class="small text-body-secondary">Total credited</div>
                          <div class="h5 mb-0 commission-num"><?= e(money($credited)) ?></div>
                        </div>
                        <div class="col-6 col-lg-4">
                          <div class="small text-body-secondary">This month</div>
                          <div class="h5 mb-0 commission-num"><?= e(money($month)) ?></div>
                        </div>
                        <div class="col-6 col-lg-4">
                          <div class="small text-body-secondary">Awards</div>
                          <div class="h5 mb-0"><?= $count ?></div>
                        </div>
                      </div>
                    </div>
                    <div class="card-footer small text-body-secondary">
                      <?= $lastAt === null
                          ? 'No support award yet.'
                          : 'Last award ' . e(format_datetime((string) $lastAt)) . '.' ?>
                      Every award is a separate wallet credit.
                    </div>
                  </div>
                </div>
              </div>
