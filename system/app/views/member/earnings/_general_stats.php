<?php
declare(strict_types=1);

/**
 * Member General Harvest statement — the summary row (Phase 21F, plan §10,
 * Appendix C.3).
 *
 * Four tiles answer the questions a member opens this tab with: what have
 * I earned, how many levels paid, what comes next, and what was recorded
 * before go-live. Baseline money is never part of *Earned* (Rule 8); it
 * keeps its own tile.
 *
 * Everything is `GeneralHarvestService::statusFor()` — the view formats
 * and never computes (Rule 10).
 *
 * @var array<string, mixed> $general_harvest GeneralHarvestService::statusFor()
 */

$general_harvest = $general_harvest ?? [];

$paidLevels     = (int) ($general_harvest['paid_levels'] ?? 0);
$baselineLevels = (int) ($general_harvest['baseline_levels'] ?? 0);
$creditedAmount = (float) ($general_harvest['credited_amount'] ?? 0.0);
$baselineAmount = (float) ($general_harvest['baseline_earned'] ?? 0.0);
$levels         = is_array($general_harvest['levels'] ?? null) ? $general_harvest['levels'] : [];
$levelCount     = count($levels) > 0 ? count($levels) : 10;
$next           = is_array($general_harvest['next'] ?? null) ? $general_harvest['next'] : null;

$cards = [
    [
        'label' => 'Earned',
        'value' => money($creditedAmount),
        'hint'  => $paidLevels === 0
            ? 'No level has paid yet'
            : $paidLevels . ' level' . ($paidLevels === 1 ? '' : 's') . ' paid into your e-wallet',
        'icon'  => 'bx-wallet',
        'tone'  => 'success',
    ],
    [
        'label' => 'Levels paid',
        'value' => $paidLevels . ' of ' . $levelCount,
        'hint'  => 'A level pays once, ever, and in full',
        'icon'  => 'bx-check-circle',
        'tone'  => 'primary',
    ],
    [
        'label' => 'Next block',
        'value' => $next === null ? '—' : 'Level ' . (int) $next['level'],
        'hint'  => $next === null
            ? 'Every level that pays at this depth is complete'
            : number_format((int) $next['filled']) . ' of ' . number_format((int) $next['slots']) . ' slots · '
                . money((float) $next['amount']) . ' when the block is full',
        'icon'  => 'bx-grid-alt',
        'tone'  => 'info',
    ],
    [
        'label' => 'Before go-live',
        'value' => money($baselineAmount),
        'hint'  => $baselineLevels === 0
            ? 'Nothing was recorded before go-live'
            : $baselineLevels . ' level' . ($baselineLevels === 1 ? '' : 's') . ' recorded, never paid',
        'icon'  => 'bx-time-five',
        'tone'  => 'secondary',
    ],
];
?>
              <div class="row g-6 mb-6" data-live-region="earnings-general-stats">
<?php foreach ($cards as $card): ?>
                <div class="col-sm-6 col-xl">
                  <?= View::partial('stat_card', $card) ?>
                </div>
<?php endforeach; ?>
              </div>
