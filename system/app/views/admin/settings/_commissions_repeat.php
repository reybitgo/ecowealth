<?php
declare(strict_types=1);

/**
 * Admin settings — the Repeat-purchase bonus card body.
 *
 * Its own card and its own form since the Commissions section was split:
 * the hidden `section=commissions-repeat` field means this save validates,
 * writes and audits only the seven `unilevel_*` keys, and an unticked switch
 * here can never zero another commission card's switch.
 *
 * @var array<string, mixed> $settings
 * @var list<array<string, mixed>> $repeat_fields
 * @var array<string, array{label:string, hint:string}> $repeat_toggles
 */

$settings      = $settings ?? [];
$repeatFields  = $repeat_fields ?? [];
$repeatToggles = $repeat_toggles ?? [];

$value = static function (string $key) use ($settings): string {
    return old($key, (string) ($settings[$key] ?? ''));
};

$checked = static function (string $key) use ($settings): bool {
    return old($key, (string) ($settings[$key] ?? '0')) === '1';
};
?>
                    <div class="card-body" data-live-region="settings-commissions-repeat" data-live-hold="dirty">
                      <p class="text-body-secondary small mb-4">
                        Earned on every <strong>paid shop order</strong> by the buyer's sponsor chain, at the ladder
                        each product carries. The award is held until delivery plus the release delay, then credited
                        to the upline's withdrawable wallet. Independent of the referral bonuses: it has its own
                        master switch, release switch, Active rule and reversal rule. The per-product ladder is
                        edited on the product form; this block holds the values that apply to every award.
                        Cancelling an order is what cancels a pending award, and that action is off by default
                        (<strong>Shop → Enable Cancel of Order</strong>).
                      </p>

                      <div class="row g-6">
<?php foreach ($repeatFields as $field): ?>
<?php
    $key  = (string) $field['key'];
    $min  = $field['min'] ?? null;
    $max  = $field['max'] ?? null;
    $step = $field['step'] ?? null;
?>
                        <div class="col-md-6">
                          <label class="form-label" for="setting-<?= e($key) ?>"><?= e((string) $field['label']) ?></label>
                          <div class="input-group">
                            <input type="number"
                                   <?= $min !== null ? 'min="' . e((string) $min) . '" ' : '' ?><?= $max !== null ? 'max="' . e((string) $max) . '" ' : '' ?><?= $step !== null ? 'step="' . e((string) $step) . '" ' : '' ?>
                                   name="<?= e($key) ?>" id="setting-<?= e($key) ?>"
                                   class="form-control <?= invalid_class($key) ?>" value="<?= $value($key) ?>" />
                            <span class="input-group-text"><?= e((string) $field['suffix']) ?></span>
                          </div>
<?php if (has_error($key)): ?>
                          <div class="invalid-feedback d-block"><?= e(error_for($key)) ?></div>
<?php else: ?>
                          <div class="form-text"><?= e((string) $field['hint']) ?></div>
<?php endif; ?>
                        </div>
<?php endforeach; ?>
                      </div>

                      <div class="row g-4 mt-1">
<?php foreach ($repeatToggles as $key => $toggle): ?>
<?php $key = (string) $key; ?>
                        <div class="col-12">
                          <div class="form-check form-switch">
                            <input class="form-check-input <?= invalid_class($key) ?>" type="checkbox"
                                   role="switch" name="<?= e($key) ?>" value="1" id="setting-<?= e($key) ?>"
                                   <?= $checked($key) ? 'checked' : '' ?> />
                            <label class="form-check-label" for="setting-<?= e($key) ?>">
                              <?= e((string) $toggle['label']) ?>
                            </label>
                          </div>
                          <p class="text-body-secondary small mb-0 ms-5 ps-2"><?= e((string) $toggle['hint']) ?></p>
<?php if (has_error($key)): ?>
                          <div class="text-danger small mt-1"><?= e(error_for($key)) ?></div>
<?php endif; ?>
                        </div>
<?php endforeach; ?>
                      </div>
                    </div>
