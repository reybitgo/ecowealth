<?php
declare(strict_types=1);

/**
 * Member repeat-purchase statement — the two-clock Active panel
 * (Phase 17E, plan §9; the rule itself is §12.7).
 *
 * The reference model's two clocks, explained as one picture:
 *
 *      the flag used this month    ← last month's counted purchases
 *      the flag used next month    ← this month's counted purchases
 *
 * Member copy is **Team chain directed**: the member's own purchases do
 * not pay them; they keep the member Active so the repeat-purchase
 * income their Team chain produces can be credited. A skipped level is
 * never hidden — the panel says what the rule does and why.
 *
 * @var array{
 *   period:string, previous:string, next:string, active:bool,
 *   previous_purchases:float, previous_seen:bool, previous_source:string,
 *   current_purchases:float, threshold:float, next_active:bool,
 *   progress:int, remaining:float, requires_active:bool
 * } $status
 */

$status = array_merge([
    'period'             => UnilevelCycle::periodOf(),
    'previous'           => UnilevelCycle::previous(UnilevelCycle::periodOf()),
    'next'               => UnilevelCycle::periodOf(),
    'active'             => true,
    'previous_purchases' => 0.0,
    'previous_seen'      => false,
    'previous_source'    => 'live',
    'current_purchases'  => 0.0,
    'threshold'          => 500.0,
    'next_active'        => false,
    'progress'           => 0,
    'remaining'          => 500.0,
    'requires_active'    => true,
], $status ?? []);

$monthLabel = static fn (string $period): string => format_month($period, $period);

$currentLabel  = $monthLabel((string) $status['period']);
$previousLabel = $monthLabel((string) $status['previous']);
$nextLabel     = $monthLabel((string) $status['next']);

$active       = (bool) $status['active'];
$requires     = (bool) $status['requires_active'];
$threshold    = (float) $status['threshold'];
$previousPaid = (float) $status['previous_purchases'];
$previousSeen = (bool) ($status['previous_seen'] ?? true);
$currentPaid  = (float) $status['current_purchases'];
$progress     = (int) $status['progress'];
$nextActive   = (bool) $status['next_active'];
$source       = (string) $status['previous_source'];

$previousCopy = match (true) {
    $source === 'missing' => sprintf(
        'Your account has no saved result for %s, so you count as Active for %s.',
        $previousLabel,
        $currentLabel
    ),
    $source === 'snapshot' => $active
        ? sprintf(
            'The saved result for %s records %s in counted purchases and qualifies you for %s.',
            $previousLabel,
            money($previousPaid),
            $currentLabel
        )
        : sprintf(
            'The saved result for %s records %s in counted purchases and does not qualify you for %s. '
                . 'A Team chain purchase that reaches your level in %s is skipped and never moved to another member.',
            $previousLabel,
            money($previousPaid),
            $currentLabel,
            $currentLabel
        ),
    $threshold <= 0 => sprintf(
        'The monthly threshold is %s, so every account is Active.',
        money($threshold)
    ),
    !$previousSeen => sprintf(
        'You have no paid purchases in %s, so no flag was set — a missing flag counts as Active for %s.',
        $previousLabel,
        $currentLabel
    ),
    $active => sprintf(
        'Your counted purchases were %s in %s and reached the %s threshold, so you are Active for %s.',
        money($previousPaid),
        $previousLabel,
        money($threshold),
        $currentLabel
    ),
    default => sprintf(
        'Your counted purchases were %s in %s, below the %s threshold, so you are not Active for %s. '
            . 'A Team chain purchase that reaches your level in %s is skipped and never moved to another member.',
        money($previousPaid),
        $previousLabel,
        money($threshold),
        $currentLabel,
        $currentLabel
    ),
};

$nextCopy = match (true) {
    $threshold <= 0 => sprintf('Every counted purchase counts, so you are Active for %s.', $nextLabel),
    $nextActive => sprintf(
        'Your counted purchases this month are %s — that meets the threshold, so you will be Active for %s.',
        money($currentPaid),
        $nextLabel
    ),
    default => sprintf(
        'Your counted purchases this month are %s. Reach %s this month and you will be Active for %s.',
        money($currentPaid),
        money($threshold),
        $nextLabel
    ),
};
?>
              <div class="card mb-6" data-live-region="earnings-repeat-status">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                  <div>
                    <h5 class="mb-1">Your Active status</h5>
                    <p class="text-body-secondary mb-0 small">
                      The month that just ended decides this month; this month decides the next one.
                    </p>
                  </div>
                  <span class="badge <?= $active ? 'bg-label-success' : 'bg-label-secondary' ?>">
                    <?= $active ? 'Active' : 'Not Active' ?> for <?= e($currentLabel) ?>
                  </span>
                </div>
                <div class="card-body">
<?php if (!$requires): ?>
                  <div class="alert alert-info py-2 small mb-6">
                    <i class="icon-base bx bx-info-circle me-1"></i>
                    The monthly Active rule is currently turned off, so every eligible member is paid
                    regardless of their purchases. The figures below are still recorded, but they do not
                    gate a payment while the rule is off.
                  </div>
<?php endif; ?>

                  <div class="row g-4">
                    <div class="col-md-6">
                      <div class="small text-body-secondary">Counted purchases · <?= e($previousLabel) ?></div>
                      <div class="h4 mb-1"><?= e(money($previousPaid)) ?></div>
                      <div class="small text-body-secondary mb-2">
                        Threshold <?= e(money($threshold)) ?>
<?php if ($source === 'live'): ?>
                        · not closed yet, this total is live
<?php elseif ($source === 'snapshot'): ?>
                        · closed month
<?php else: ?>
                        · no saved result for your account
<?php endif; ?>
                      </div>
                      <p class="small mb-0"><?= e($previousCopy) ?></p>
                    </div>

                    <div class="col-md-6">
                      <div class="small text-body-secondary">Counted purchases so far · <?= e($currentLabel) ?></div>
                      <div class="h4 mb-1"><?= e(money($currentPaid)) ?></div>
                      <div class="small text-body-secondary mb-2">Counts toward <?= e($nextLabel) ?></div>
                      <div
                        class="progress"
                        role="progressbar"
                        aria-label="<?= e($currentLabel) ?> progress toward the threshold"
                        aria-valuenow="<?= $progress ?>"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        style="height: 0.4rem"
                      >
                        <div class="progress-bar<?= $nextActive ? ' bg-success' : ' bg-primary' ?>" style="width: <?= $progress ?>%"></div>
                      </div>
                      <p class="small mt-2 mb-0"><?= e($nextCopy) ?></p>
                    </div>
                  </div>

                  <p class="small text-body-secondary border-top pt-3 mt-4 mb-0">
                    <i class="icon-base bx bx-info-circle me-1"></i>
                    Your counted purchases are paid lines from products with the repeat-purchase bonus on;
                    they never pay you a repeat-purchase bonus. Your awards come from your
                    <strong>Team chain</strong>'s paid orders. Your counted purchases keep you Active, and
                    that is what lets your level income be paid.
                  </p>
                </div>
              </div>
