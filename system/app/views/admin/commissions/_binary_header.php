<?php
declare(strict_types=1);

/**
 * Admin binary ledger — card heading (Phase 22E, plan §9; Phase 23D adds
 * the Source column, and the ledger is split into the Product binary and
 * Package binary tabs).
 *
 * @var Paginator $pager
 * @var string    $source 'order' (Product binary) or 'activation' (Package binary)
 */

$source    = $source ?? BinaryAward::sourceFromActivation();
$isProduct = $source === BinaryAward::sourceFromOrder();
?>
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3" data-live-region="binary-header">
                  <div>
                    <h5 class="mb-1"><?= $isProduct ? 'Product binary ledger' : 'Package binary ledger' ?></h5>
                    <p class="text-body-secondary mb-0 small">
<?php if ($isProduct): ?>
                      Every product binary award a paid repeat purchase earned — a self award to the buyer and pair
                      awards at matching nodes. Credited, pending, cancelled or voided.
<?php else: ?>
                      Every package binary award an approved package activation earned — a pair award paid at a node.
                      Credited, pending, cancelled or voided.
<?php endif; ?>
                    </p>
                  </div>
                  <span class="badge bg-label-primary"><?= (int) $pager->total ?> row<?= $pager->total === 1 ? '' : 's' ?></span>
                </div>
