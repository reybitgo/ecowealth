<?php
declare(strict_types=1);

/**
 * Admin settings — the manual month close card.
 *
 * One press runs the two monthly jobs in the order the schedule uses:
 * the unilevel close first, then the Royalty close. The card is NOT a
 * settings save: it has its own form, CSRF and one button, and no
 * `section` field, so it never touches the fourteen settings forms.
 *
 * The two switch badges are read-only. They say whether the Royalty
 * stream may earn and whether it may pay; this card never changes them.
 *
 * @var array<string, mixed> $month_close
 */

$monthClose = $month_close ?? [];

$lastUnilevel = trim((string) ($monthClose['unilevel_last'] ?? ''));
$lastRoyalty  = trim((string) ($monthClose['royalty_last'] ?? ''));
$royaltyOn    = (bool) ($monthClose['royalty_enabled'] ?? false);
$royaltyPay   = (bool) ($monthClose['royalty_pay_enabled'] ?? false);

$badge = static function (bool $on, string $label): string {
    return '<span class="badge bg-label-' . ($on ? 'success' : 'secondary') . '">' . e($label) . '</span>';
};
?>
<section class="card mb-6" id="settings-month-close" data-live-region="settings-month-close">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
      <h5 class="mb-1">Month close</h5>
      <p class="text-body-secondary small mb-0">Close every finished month by hand — unilevel first, then Royalty</p>
    </div>
    <span class="badge bg-label-primary">Manual · two jobs</span>
  </div>
  <div class="card-body">
    <p class="text-body-secondary small mb-4">
      This runs the same two jobs as the monthly schedule, in the same order: the
      <strong>unilevel</strong> close for every finished month that is still open, then the
      <strong>Royalty</strong> close, which resumes a paused month before it evaluates the next one.
      A month already closed is never rewritten. A payment that stops at its batch limit finishes
      on the next press, so it is safe to press the button twice.
    </p>

    <div class="row g-4 mb-4">
      <div class="col-12 col-xl-6">
        <h6 class="d-flex flex-wrap align-items-center gap-2">
          <span>1 · Unilevel close</span>
          <?= $badge(true, 'First') ?>
        </h6>
        <dl class="row small mb-0">
          <dt class="col-5 text-body-secondary">Last run</dt>
          <dd class="col-7 mb-1">
<?php if ($lastUnilevel === ''): ?>
            <span class="text-body-secondary">No run recorded this month.</span>
<?php else: ?>
            <code class="d-block text-break"><?= e($lastUnilevel) ?></code>
<?php endif; ?>
          </dd>
        </dl>
      </div>

      <div class="col-12 col-xl-6">
        <h6 class="d-flex flex-wrap align-items-center gap-2">
          <span>2 · Royalty close</span>
          <?= $badge(true, 'Second') ?>
        </h6>
        <dl class="row small mb-0">
          <dt class="col-5 text-body-secondary">Stream</dt>
          <dd class="col-7 mb-1"><?= $badge($royaltyOn, $royaltyOn ? 'On — may earn' : 'Off — skipped months') ?></dd>
          <dt class="col-5 text-body-secondary">Payouts</dt>
          <dd class="col-7 mb-1"><?= $badge($royaltyPay, $royaltyPay ? 'On — may pay' : 'Off — stays evaluated') ?></dd>
          <dt class="col-5 text-body-secondary">Last run</dt>
          <dd class="col-7 mb-1">
<?php if ($lastRoyalty === ''): ?>
            <span class="text-body-secondary">No run recorded this month.</span>
<?php else: ?>
            <code class="d-block text-break"><?= e($lastRoyalty) ?></code>
<?php endif; ?>
          </dd>
        </dl>
      </div>
    </div>

    <form method="POST" action="<?= e(url('admin/settings/month-close')) ?>" data-month-close-form>
      <?= csrf_field() ?>
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-top pt-4">
        <span class="small text-body-secondary">
          <i class="icon-base bx bx-time-five me-1"></i>
          The two switches above are read-only here; change them in the Royalty bonus card.
        </span>
        <button type="submit" class="btn btn-primary" aria-label="Run the month close">
          <i class="icon-base bx bx-calendar-check me-1"></i> Run month close
        </button>
      </div>
    </form>
  </div>
</section>
