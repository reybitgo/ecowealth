<?php
declare(strict_types=1);

/**
 * Admin settings — the main Commissions card body.
 *
 * The referral switches and the unilevel depth only. The repeat-purchase,
 * Royalty, Team Harvest, General Harvest and both binary blocks each have
 * their own card and their own **Save settings** button, so this form never
 * validates or writes a key another commission card owns.
 *
 * @var array<string, mixed> $settings
 * @var list<array{key:string, label:string, rule:string, suffix:string, hint:string}> $commission_fields
 * @var array<string, array{label:string, hint:string}> $commission_toggles
 */

$settings          = $settings ?? [];
$commissionFields  = $commission_fields ?? [];
$commissionToggles = $commission_toggles ?? [];

$value = static function (string $key) use ($settings): string {
    return old($key, (string) ($settings[$key] ?? ''));
};

$checked = static function (string $key) use ($settings): bool {
    return old($key, (string) ($settings[$key] ?? '0')) === '1';
};
?>
                    <div class="card-body" data-live-region="settings-commissions" data-live-hold="dirty">
                      <p class="text-body-secondary small mb-4">
                        Paid when a member activates a package. The direct bonus pays the sponsor, the indirect
                        bonus walks the sponsor chain to the unilevel depth below, Upline Support pays eligible
                        downlines when an upline earns a package referral commission, and free registration lets an
                        account exist with no package and no code. The commission streams that follow —
                        repeat purchase, Royalty, Team Harvest, General Harvest and the two binaries — have their
                        own cards below, each with its own switch and its own save.
                      </p>

                      <div class="row g-6">
<?php foreach ($commissionFields as $field): ?>
<?php $key = (string) $field['key']; ?>
                        <div class="col-md-6">
                          <label class="form-label" for="setting-<?= e($key) ?>"><?= e((string) $field['label']) ?></label>
                          <div class="input-group">
                            <input type="number" min="2" max="10" step="1" name="<?= e($key) ?>" id="setting-<?= e($key) ?>"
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

                      <hr class="my-5" />

                      <div class="row g-4">
<?php foreach ($commissionToggles as $key => $toggle): ?>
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
