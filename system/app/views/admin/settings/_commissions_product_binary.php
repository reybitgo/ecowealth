<?php
declare(strict_types=1);

/**
 * Admin settings — the Product binary card body.
 *
 * One card, one form, one save: the hidden `section=commissions-product-binary`
 * field limits the save to `binary_enabled`, the five knobs and the other
 * three binary switches. `binary_ledger_since` is the reconciliation
 * baseline and is never rendered.
 *
 * @var array<string, mixed> $settings
 * @var list<array<string, mixed>> $binary_fields
 * @var array<string, array{label:string, hint:string}> $binary_toggles
 * @var array{binary_on_zero_pv:int, binary_off:int} $binary_readiness
 */

$settings     = $settings ?? [];
$binaryFields = $binary_fields ?? [];
$binaryToggles = $binary_toggles ?? [];

$value = static function (string $key) use ($settings): string {
    return old($key, (string) ($settings[$key] ?? ''));
};

$checked = static function (string $key) use ($settings): bool {
    return old($key, (string) ($settings[$key] ?? '0')) === '1';
};

$binaryEnabled   = (string) ($settings['binary_enabled'] ?? '0') === '1';
$pairPoints      = (string) ($settings['binary_pair_points'] ?? '1000');
$pairPct         = (string) ($settings['binary_pair_pct'] ?? '10.000');

$pairValue  = round((float) $pairPoints * (float) $pairPct / 100, 2);
$pairPointsLabel = number_format((int) $pairPoints, 0, '', ',');
$pairPctLabel    = rtrim(rtrim(number_format((float) $pairPct, 3, '.', ''), '0'), '.');
?>
                    <div class="card-body" data-live-region="settings-commissions-product-binary" data-live-hold="dirty">
                      <p class="text-body-secondary small mb-4">
                        A placement tree over repeat-purchase points: the buyer earns a Self Bonus on their own
                        purchase, and every purchase points left against right to pay pairs up the binary tree.
                        Points and money stay in separate ledgers. This card only configures the stream — no
                        award is written until the money engine ships, and the master switch below is off by
                        default. A product controls only its switch and its P.V.; there is no per-product pair
                        size, pair rate or self rate.
                      </p>

                      <!-- Master switch first -->
                      <div class="row g-4">
                        <div class="col-12">
                          <div class="form-check form-switch">
                            <input class="form-check-input <?= invalid_class('binary_enabled') ?>" type="checkbox"
                                   role="switch" name="binary_enabled" value="1" id="setting-binary_enabled"
                                   <?= $checked('binary_enabled') ? 'checked' : '' ?> />
                            <label class="form-check-label" for="setting-binary_enabled">
                              <?= e((string) ($binaryToggles['binary_enabled']['label'] ?? 'Product binary enabled')) ?>
                            </label>
                          </div>
                          <p class="text-body-secondary small mb-0 ms-5 ps-2"><?= e((string) ($binaryToggles['binary_enabled']['hint'] ?? '')) ?></p>
<?php if ($binaryEnabled): ?>
                          <div class="text-warning small mt-1">Orders now place points and pay awards when the money engine is live. Turn this off to stop new awards.</div>
<?php endif; ?>
<?php if (has_error('binary_enabled')): ?>
                          <div class="text-danger small mt-1"><?= e(error_for('binary_enabled')) ?></div>
<?php endif; ?>
                        </div>
                      </div>

                      <hr class="my-4" />

                      <div class="row g-6">
<?php foreach ($binaryFields as $field): ?>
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
<?php foreach (array_slice($binaryToggles, 1) as $key => $toggle): ?>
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

                      <!-- Readiness panel -->
                      <?php
                      $readiness = $binary_readiness ?? [];
                      $onZeroPv  = (int) ($readiness['binary_on_zero_pv'] ?? 0);
                      $off       = (int) ($readiness['binary_off'] ?? 0);
                      ?>
                      <div class="card mt-6">
                        <div class="card-header"><h6 class="mb-0">Product binary readiness</h6></div>
                        <div class="card-body py-3">
                          <div class="row g-3">
                            <div class="col-md-3">
                              <p class="text-body-secondary small mb-1">Product binary on, no points</p>
                              <strong class="d-block"><?= $onZeroPv ?></strong>
                              <p class="text-body-secondary small mb-0">
                                <?= $onZeroPv === 0 ? 'All flagged products earn points.' : sprintf('<a href="%s">%s product(s) flagged but earn 0 points — set a P.V. or switch them off.</a>', e(url('admin/products?binary=on')), $onZeroPv); ?>
                              </p>
                            </div>
                            <div class="col-md-3">
                              <p class="text-body-secondary small mb-1">Product binary off</p>
                              <strong class="d-block"><?= $off ?></strong>
                              <p class="text-body-secondary small mb-0">
                                <?= $off === 0 ? 'Every product places points.' : sprintf('<a href="%s">%s product(s) do not place points.</a>', e(url('admin/products?binary=off')), $off); ?>
                              </p>
                            </div>
                            <div class="col-md-3">
                              <p class="text-body-secondary small mb-1">Global switch</p>
                              <strong class="d-block"><?= $binaryEnabled ? 'On' : 'Off' ?></strong>
                              <p class="text-body-secondary small mb-0"><?= $binaryEnabled ? 'The stream is live — new paid orders place points and pay.' : 'The stream is off. Nothing is paid.' ?></p>
                            </div>
                            <div class="col-md-3">
                              <p class="text-body-secondary small mb-1">Preset check</p>
                              <p class="text-body-secondary small mb-0">
                                <?= e($pairPointsLabel) ?> points per pair pays <?= e(money($pairValue)) ?> at <?= e($pairPctLabel) ?>%.
                              </p>
                            </div>
                          </div>
                          <div class="mt-3">
                            <a href="<?= e(url('admin/reports')) ?>" class="small text-decoration-none">
                              <i class="bx bx-compass me-1"></i> Open the health panel — the four Product binary checks render there, read-only.
                            </a>
                          </div>
                        </div>
                      </div>
                    </div>
