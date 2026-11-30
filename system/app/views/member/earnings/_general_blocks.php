<?php
declare(strict_types=1);

/**
 * Member General Harvest statement — the ten-block grid (Phase 21F,
 * plan §10 Rules 2, 4, 6, 9, Appendix C.3/C.7).
 *
 * Shows all ten levels, filled and empty alike, each with its block range
 * (#from–#to), slot count, filled count, amount and status. A level the
 * member has not reached reads `0 of 27` with its amount, because the
 * amount is the offer (Rule 6). The copy states the network rule once,
 * verbatim, and the position gap in numbers (Rules 2 and 3).
 *
 * A block range with at least one occupant links to the roster card, so
 * the "who is in this block" view is reachable without hand-editing the
 * URL. The bar beside the fraction is decorative: the fraction carries
 * the value for a screen reader.
 *
 * @var array<string, mixed> $general_harvest GeneralHarvestService::statusFor()
 */

$general_harvest = $general_harvest ?? [];

$levels   = is_array($general_harvest['levels'] ?? null) ? $general_harvest['levels'] : [];
$queueN   = (int) ($general_harvest['queue_n'] ?? 0);
$enabled  = (bool) ($general_harvest['enabled'] ?? false);
$armed    = (bool) ($general_harvest['armed'] ?? false);
?>
              <div class="card mb-6" data-live-region="earnings-general-blocks">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <div>
                    <h5 class="card-title mb-1">Your ten blocks</h5>
                    <p class="text-body-secondary small mb-0">
                      Each level covers the queue positions in its block; the bar shows how many are filled.
                    </p>
                  </div>
                  <span class="badge bg-label-info text-nowrap">Queue at <?= number_format($queueN) ?></span>
                </div>
                <div class="table-responsive">
                  <table class="table table-hover align-middle commission-table mb-0">
                    <thead>
                      <tr>
                        <th scope="col">Level</th>
                        <th scope="col" class="text-end">Filled</th>
                        <th scope="col" class="text-end">Amount</th>
                        <th scope="col">Status</th>
                      </tr>
                    </thead>
                    <tbody>
<?php foreach ($levels as $levelRow): ?>
<?php
    $level     = (int) ($levelRow['level'] ?? 0);
    $from      = (int) ($levelRow['from'] ?? 0);
    $to        = (int) ($levelRow['to'] ?? 0);
    $filled    = (int) ($levelRow['filled'] ?? 0);
    $slots     = (int) ($levelRow['slots'] ?? 0);
    $complete  = (bool) ($levelRow['complete'] ?? false);
    $amount    = (float) ($levelRow['amount'] ?? 0.0);
    $status    = (string) ($levelRow['status'] ?? '');
    $threshold = (int) ($levelRow['threshold_n'] ?? 0);
    $progress  = (float) ($levelRow['progress'] ?? 0.0);
    $rosterUrl = url('earnings?ledger=general_harvest&roster_level=' . $level);

    /* Member-facing status labels (Appendix C.7): stored statuses keep
     * their badge labels; computed block states read in member vocabulary. */
    $statusLabel = match ($status) {
        GeneralHarvestAward::STATUS_CREDITED    => 'Paid',
        GeneralHarvestAward::STATUS_BASELINE    => 'Before go-live',
        'complete-beyond-depth'                 => 'Not paying at this depth',
        'unpriced'                              => 'No amount configured',
        'progress'                              => 'In progress',
        'waiting'                               => 'Waiting for the queue',
        default                                 => ucfirst(str_replace('_', ' ', $status)),
    };
    $statusTone = match ($status) {
        GeneralHarvestAward::STATUS_CREDITED    => 'success',
        GeneralHarvestAward::STATUS_BASELINE    => 'secondary',
        'complete-beyond-depth'                 => 'info',
        'unpriced'                              => 'warning',
        'progress'                              => 'primary',
        'waiting'                               => 'secondary',
        default                                 => 'secondary',
    };
?>
                      <tr data-live-key="level-<?= $level ?>">
                        <td class="text-nowrap">
                          <span class="fw-medium">Level <?= $level ?></span>
                          <span class="small text-body-secondary d-block">
<?php if ($filled > 0): ?>
                            <a
                              href="<?= e($rosterUrl) ?>"
                              class="link-primary text-decoration-none"
                              title="See the members in this block"
                              aria-label="See the members in Level <?= $level ?>'s block"
                            >#<?= number_format($from) ?>–#<?= number_format($to) ?><i class="icon-base bx bx-group ms-1" aria-hidden="true"></i></a>
<?php else: ?>
                            #<?= number_format($from) ?>–#<?= number_format($to) ?>
<?php endif; ?>
                          </span>
                        </td>
                        <td class="text-end text-nowrap">
                          <span class="fw-semibold"><?= number_format($filled) ?> of <?= number_format($slots) ?></span>
<?php if ($progress > 0.0 && $progress < 100.0): ?>
                          <span class="small text-body-secondary"> · <?= e(number_format($progress, 1, '.', '')) ?>%</span>
<?php endif; ?>
                          <div class="progress commission-block-fill" aria-hidden="true">
                            <div class="progress-bar bg-<?= e($statusTone) ?>" style="width: <?= (float) $progress ?>%"></div>
                          </div>
                        </td>
                        <td class="text-end text-nowrap fw-semibold">
                          <?= e(money($amount)) ?>
                        </td>
                        <td>
                          <span class="badge bg-label-<?= e($statusTone) ?> text-nowrap"><?= e($statusLabel) ?></span>
<?php if (!$complete && $threshold > 0): ?>
                          <span class="small text-body-secondary d-block">
                            needs the queue to reach <?= number_format($threshold) ?>
                          </span>
<?php endif; ?>
                        </td>
                      </tr>
<?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <div class="card-footer small text-body-secondary">
                  A level pays once, ever, and in full: when the queue reaches the last position of
                  its block. A block that is partly filled pays nothing.
                </div>
              </div>
