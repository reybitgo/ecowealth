<?php
declare(strict_types=1);

/**
 * Admin product form — the product royalty card (Phase 29, plan §5).
 *
 * ONE switch and no ladder: the royalty rates belong to the global rank
 * ladder, not to a product. The switch only decides whether this
 * product's paid shop lines count toward the monthly Royalty volume.
 * It is copied onto each order line when the order is created, so a
 * later change never affects an earlier sale (plan §2 Rule 3).
 *
 * @var array<string, mixed> $current product row or posted input
 */

$current = $current ?? [];
$enabled = (string) ($current['royalty_enabled'] ?? '0') === '1';
?>
                    <div class="card mb-6" data-royalty-card>
                      <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h5 class="mb-0">Product royalty</h5>
                        <span class="badge bg-label-<?= $enabled ? 'success' : 'secondary' ?>">
                          <?= $enabled ? 'On' : 'Off' ?>
                        </span>
                      </div>
                      <div class="card-body">
                        <p class="text-body-secondary small mb-4">
                          Paid from the monthly Royalty close, not on the order. Only paid shop lines from
                          products with this switch on count toward royalty volume. The switch is copied
                          onto each order line at checkout, so changing it never rewrites an earlier sale.
                        </p>

                        <div class="form-check form-switch mb-1">
                          <input type="hidden" name="royalty_enabled" value="0" />
                          <input
                            class="form-check-input <?= e(invalid_class('royalty_enabled')) ?>"
                            type="checkbox"
                            role="switch"
                            id="productRoyaltyEnabled"
                            name="royalty_enabled"
                            value="1"
                            <?= $enabled ? 'checked' : '' ?>
                          />
                          <label class="form-check-label" for="productRoyaltyEnabled">
                            Count this product's sales toward Royalty
                          </label>
                        </div>
                        <div class="form-text mb-0">
                          Off by default. The global stream switch on
                          <a href="<?= e(url('admin/settings#settings-commissions-royalty')) ?>">Royalty bonus</a>
                          must be on as well — both have to be on for anything to be paid.
                        </div>
<?php if (has_error('royalty_enabled')): ?>
                        <div class="invalid-feedback d-block"><?= e(error_for('royalty_enabled')) ?></div>
<?php endif; ?>
                      </div>
                    </div>
