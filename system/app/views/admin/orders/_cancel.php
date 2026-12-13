<?php
declare(strict_types=1);

/**
 * Admin order page — cancel order.
 *
 * The card exists while the order's status is cancellable. It has three
 * states: a locked card when the order is paid and carries a
 * bonus-earning line, a form when Settings → Shop → **Enable Cancel of
 * Order** is on, and a short explanatory card when that switch is off
 * (the default). The hidden wrapper keeps the region in the DOM so
 * another administrator's change replaces it on the next refresh instead
 * of leaving a stale form behind. Only the form card carries
 * data-live-hold="dirty".
 *
 * @var array<string, mixed> $ctx
 */

$order          = $ctx['order'];
$orderId        = (int) $order['id'];
$canCancel      = (bool) $ctx['can_cancel'];
$cancelEnabled  = (bool) ($ctx['cancel_enabled'] ?? Order::cancelEnabled());
$cancelDisabled = (bool) ($ctx['cancel_disabled']
    ?? (!$canCancel && !$cancelEnabled && Order::isAdminCancellableStatus($order)));
$refundOnCancel = (bool) $ctx['refund_on_cancel'];
$cancelReasons  = $ctx['cancel_reasons'];
$cancelBlocked  = (bool) ($ctx['cancel_blocked'] ?? false);
$cancelReason   = trim((string) ($ctx['cancel_block_reason'] ?? ''));
?>
<?php if ($cancelBlocked): ?>
                  <div class="card order-cancel-card" data-live-region="order-cancel">
                    <div class="card-header"><h5 class="mb-0">Cancel order</h5></div>
                    <div class="card-body">
                      <p class="text-body-secondary small mb-3">
                        <i class="icon-base bx bx-lock-alt me-1"></i>
                        <strong>This order cannot be cancelled.</strong>
                        <?= e($cancelReason !== '' ? $cancelReason : PaymentException::BONUS_LOCK_MESSAGE) ?>
                      </p>
                    </div>
                  </div>
<?php elseif (!$canCancel && !$cancelDisabled): ?>
                  <div class="card" data-live-region="order-cancel" hidden></div>
<?php elseif ($cancelDisabled): ?>
                  <div class="card order-cancel-card" data-live-region="order-cancel">
                    <div class="card-header"><h5 class="mb-0">Cancel order</h5></div>
                    <div class="card-body">
                      <p class="text-body-secondary small mb-3">
                        <i class="icon-base bx bx-lock-alt me-1"></i>
                        <strong>Order cancellation is turned off.</strong>
                        Members and administrators cannot cancel an order while this switch is off, so no wallet
                        refund or repeat-purchase escrow reversal is issued.
                      </p>
                      <a href="<?= e(url('admin/settings') . '#settings-shop') ?>" class="btn btn-sm btn-label-primary w-100">
                        <i class="icon-base bx bx-cog me-1"></i> Open Settings → Shop
                      </a>
                    </div>
                  </div>
<?php else: ?>
                  <div class="card order-cancel-card" data-live-region="order-cancel" data-live-hold="dirty">
                    <div class="card-header"><h5 class="mb-0">Cancel order</h5></div>
                    <div class="card-body">
                      <p class="text-body-secondary small mb-3">
<?php if ($refundOnCancel): ?>
                        Cancelling releases the reserved stock and refunds
                        <strong><?= e(money((float) $order['total'])) ?></strong> to the member's e-wallet (the
                        part that was withdrawable stays withdrawable).
<?php else: ?>
                        Cancelling releases the reserved stock. The member was not charged.
<?php endif; ?>
                      </p>
                      <form method="POST" action="<?= e(url('admin/orders/' . $orderId . '/transition')) ?>"
                            class="row g-3"
                            data-confirm
                            data-confirm-title="Cancel this order?"
                            data-confirm-text="The order moves to Cancelled and the reserved stock is released.<?= $refundOnCancel ? ' The wallet refund cannot be undone.' : '' ?>"
                            data-confirm-button="Cancel order"
                            data-confirm-cancel="Keep order"
                            data-confirm-tone="danger">
                        <?= csrf_field() ?>
                        <input type="hidden" name="to" value="cancelled" />
                        <div class="col-12">
                          <label class="form-label" for="cancel-reason-code">Reason</label>
                          <select name="reason_code" id="cancel-reason-code" class="form-select">
<?php foreach ($cancelReasons as $code => $label): ?>
                            <option value="<?= e($code) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                          </select>
                        </div>
                        <div class="col-12">
                          <label class="form-label" for="cancel-note">Note <span class="text-body-secondary">(required for “Other”)</span></label>
                          <input type="text" name="note" id="cancel-note" maxlength="300" class="form-control"
                                 placeholder="Why the order is being cancelled" />
                        </div>
                        <div class="col-12">
                          <button type="submit" class="btn btn-label-danger w-100">
                            <i class="icon-base bx bx-x me-1"></i> Cancel order
                          </button>
                        </div>
                      </form>
                    </div>
                  </div>
<?php endif; ?>
