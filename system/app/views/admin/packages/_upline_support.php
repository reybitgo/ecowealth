<?php
declare(strict_types=1);

/**
 * Admin package form — the Upline Support card.
 *
 * Shown only while the global Upline Support switch is on. The card is
 * inert: it saves the package switch, the levels used, the required
 * active directs and the ten-level ladder. No engine reads them yet.
 *
 * @var array<string, mixed> $current package row or posted input
 * @var array<int, string>    $upline_support_percent posted/stored rates, levels 1–10
 */

$current = $current ?? [];

$uplineEnabled = (string) ($current['upline_support_enabled'] ?? '0') === '1';
$levelsUsed    = (string) ($current['upline_support_levels'] ?? (string) Package::UPLINE_SUPPORT_DEFAULT_LEVELS);
$minDirects    = (string) ($current['upline_support_min_directs'] ?? (string) Package::UPLINE_SUPPORT_DEFAULT_DIRECTS);

$rates = $upline_support_percent ?? [];
if (!is_array($rates) || $rates === []) {
    $rates = [];
    foreach (Package::defaultUplineSupportLevels() as $level => $percent) {
        $rates[$level] = number_format($percent, 3, '.', '');
    }
}
for ($level = Package::UPLINE_SUPPORT_LEVEL_MIN; $level <= Package::UPLINE_SUPPORT_LEVEL_MAX; $level++) {
    $rates[$level] = is_scalar($rates[$level] ?? null) ? (string) ($rates[$level] ?? '') : '';
}
?>
                    <div class="card mb-6" data-upline-support-card>
                      <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h5 class="mb-0">Upline Support</h5>
                        <span class="badge bg-label-<?= $uplineEnabled ? 'success' : 'secondary' ?>">
                          <?= $uplineEnabled ? 'On' : 'Off' ?>
                        </span>
                      </div>
                      <div class="card-body">
                        <p class="text-body-secondary small mb-4">
                          Company-funded support paid to eligible downlines when an upline earns a package referral
                          commission. The earning upline keeps 100% of the commission. Each level&rsquo;s pool is
                          split among the eligible downlines at that level.
                        </p>

                        <div class="form-check form-switch mb-4">
                          <input type="hidden" name="upline_support_enabled" value="0" />
                          <input
                            class="form-check-input <?= e(invalid_class('upline_support_enabled')) ?>"
                            type="checkbox"
                            role="switch"
                            id="packageUplineSupportEnabled"
                            name="upline_support_enabled"
                            value="1"
                            <?= $uplineEnabled ? 'checked' : '' ?>
                          />
                          <label class="form-check-label" for="packageUplineSupportEnabled">
                            Upline Support enabled
                          </label>
<?php if (has_error('upline_support_enabled')): ?>
                          <div class="invalid-feedback d-block"><?= e(error_for('upline_support_enabled')) ?></div>
<?php endif; ?>
                          <div class="form-text">
                            Off by default. The global Upline Support switch on
                            <a href="<?= e(url('admin/settings#settings-commissions')) ?>">Commissions</a>
                            must also be on.
                          </div>
                        </div>

                        <div class="row g-4 mb-4">
                          <div class="col-md-6">
                            <label class="form-label" for="packageUplineSupportLevels">Levels used <?= required_marker() ?></label>
                            <div class="input-group input-group-sm" style="max-width: 12rem">
                              <input
                                type="number"
                                class="form-control <?= e(invalid_class('upline_support_levels')) ?>"
                                id="packageUplineSupportLevels"
                                name="upline_support_levels"
                                min="1"
                                max="10"
                                step="1"
                                value="<?= e($levelsUsed) ?>"
                                required
                              />
                              <span class="input-group-text">levels</span>
                            </div>
<?php if (has_error('upline_support_levels')): ?>
                            <div class="invalid-feedback d-block"><?= e(error_for('upline_support_levels')) ?></div>
<?php else: ?>
                            <div class="form-text">Levels 1–10. Rates above this count are stored but inactive.</div>
<?php endif; ?>
                          </div>

                          <div class="col-md-6">
                            <label class="form-label" for="packageUplineSupportMinDirects">Required active directs <?= required_marker() ?></label>
                            <div class="input-group input-group-sm" style="max-width: 12rem">
                              <input
                                type="number"
                                class="form-control <?= e(invalid_class('upline_support_min_directs')) ?>"
                                id="packageUplineSupportMinDirects"
                                name="upline_support_min_directs"
                                min="0"
                                max="100"
                                step="1"
                                value="<?= e($minDirects) ?>"
                                required
                              />
                              <span class="input-group-text">directs</span>
                            </div>
<?php if (has_error('upline_support_min_directs')): ?>
                            <div class="invalid-feedback d-block"><?= e(error_for('upline_support_min_directs')) ?></div>
<?php else: ?>
                            <div class="form-text">A downline needs at least this many active direct members to receive a share. 0 disables this filter. Recommended: 3.</div>
<?php endif; ?>
                          </div>
                        </div>

<?php if (has_error('upline_support_sum')): ?>
                        <div class="alert alert-danger py-2" role="alert"><?= e(error_for('upline_support_sum')) ?></div>
<?php endif; ?>
<?php if (has_error('upline_support_percent')): ?>
                        <div class="alert alert-danger py-2" role="alert"><?= e(error_for('upline_support_percent')) ?></div>
<?php endif; ?>

                        <div class="table-responsive">
                          <table class="table align-middle mb-0 package-ladder-table">
                            <thead>
                              <tr>
                                <th scope="col" style="width: 30%">Level</th>
                                <th scope="col" style="width: 30%">Rate</th>
                                <th scope="col">Note</th>
                              </tr>
                            </thead>
                            <tbody>
<?php for ($level = Package::UPLINE_SUPPORT_LEVEL_MIN; $level <= Package::UPLINE_SUPPORT_LEVEL_MAX; $level++): ?>
                              <tr>
                                <td>Level <?= $level ?></td>
                                <td>
                                  <div class="input-group input-group-sm package-ladder-group package-uplinesupport-rate">
                                    <input
                                      type="number"
                                      class="form-control <?= e(invalid_class('upline_support_percent_' . $level)) ?>"
                                      name="upline_support_percent[<?= $level ?>]"
                                      min="0"
                                      max="100"
                                      step="0.001"
                                      value="<?= e($rates[$level]) ?>"
                                      aria-label="Upline Support level <?= $level ?> rate"
                                    />
                                    <span class="input-group-text">%</span>
                                  </div>
<?php if (has_error('upline_support_percent_' . $level)): ?>
                                  <div class="invalid-feedback d-block"><?= e(error_for('upline_support_percent_' . $level)) ?></div>
<?php endif; ?>
                                </td>
                                <td class="small text-body-secondary"><?= $level <= (int) $levelsUsed ? 'Active level' : 'Stored, above the levels used' ?></td>
                              </tr>
<?php endfor; ?>
                            </tbody>
                          </table>
                        </div>

                        <p class="text-body-secondary small mb-0 mt-3">
                          Each level's pool = rate &times; the triggering referral commission. The pool is split among
                          eligible downlines at that level. The sum of the used levels must be 100% or less.
                        </p>
                      </div>
                    </div>
