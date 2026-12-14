<?php
declare(strict_types=1);

/**
 * Admin — settings: identity & maintenance, shop, payment accounts,
 * payout methods, payment windows, fulfilment and invoices, commissions
 * and transfers (plan §7 Phases 7–8; the full settings page in Phase 15).
 *
 * Each card is its own form and saves on its own. The hidden `section`
 * field tells AdminSettingsController::save() which card's keys to
 * validate, write and audit, so pressing one card's **Save settings**
 * never touches another card's values.
 *
 * One live surface (`admin.settings`): each card body is a held region,
 * so a background refresh never replaces typed input; the headers,
 * footers and the explanatory side card stay static. A section menu above
 * the cards jumps to any card and tracks the section on screen.
 *
 * @var array<string, mixed> $settings
 * @var list<array{key:string,label:string,rule:string,max:int,hint:string}> $general_fields
 * @var list<array{title:string, icon:string, method:string, fields:list<array{key:string,label:string,placeholder:string}>}> $account_groups
 * @var list<array{key:string,label:string,hint:string,step:string,suffix:string}> $payout_fields
 * @var list<array{key:string,title:string,icon:string,usdt:bool,toggle:string,fee:string,gas:string}> $payout_channels
 * @var array<string, array{label:string, rule:string, hint:string}> $window_fields
 * @var list<array{key:string,label:string,placeholder:string,type:string}> $seller_fields
 * @var array<string, array{label:string, rule:string, hint:string}> $fulfilment_fields
 * @var list<array{key:string,label:string,rule:string,suffix:string,hint:string}> $commission_fields
 * @var array<string, array{label:string,hint:string}> $commission_toggles
 * @var list<array<string, mixed>> $repeat_fields
 * @var array<string, array{label:string,hint:string}> $repeat_toggles
 * @var list<array<string, mixed>> $royalty_fields
 * @var array<string, array{label:string,hint:string}> $royalty_toggles
 * @var array<string, mixed> $royalty_ladder
 * @var list<array<string, mixed>> $team_harvest_fields
 * @var array<string, array{label:string,hint:string}> $team_harvest_toggles
 * @var array<int, string> $team_harvest_amounts
 * @var array<string, mixed> $team_harvest_ladder
 * @var array<string, mixed> $team_harvest_status
 * @var array<int, string> $team_harvest_preset
 * @var list<array<string, mixed>> $general_harvest_fields
 * @var array<string, array{label:string,hint:string}> $general_harvest_toggles
 * @var array<int, string> $general_harvest_amounts
 * @var array<string, mixed> $general_harvest_ladder
 * @var array<string, mixed> $general_harvest_positions
 * @var array<string, mixed> $general_harvest_board
 * @var array<string, mixed> $general_harvest_launch
 * @var array<int, string> $general_harvest_preset
 * @var list<array{key:string,label:string,rule:string,suffix:string,min:mixed,max:mixed,step:string,hint:string}> $binary_fields
 * @var array<string, array{label:string,hint:string}> $binary_toggles
 * @var list<array<string, mixed>> $package_binary_fields
 * @var array<string, array{label:string,hint:string}> $package_binary_toggles
 * @var array{binary_on_zero_points:int, binary_off:int} $package_binary_readiness
 * @var list<array{key:string,label:string,rule:string,suffix:string,hint:string}> $transfer_fields
 * @var bool $shop_enabled
 * @var bool $expiry_enabled
 * @var bool $autocomplete_enabled
 * @var bool $maintenance_mode
 * @var bool $manual_open
 * @var array<string, mixed> $harvest_go_live
 * @var array<string, mixed> $month_close
 * @var array{surface:string, enabled:bool, revision:int, etag:string, interval:int} $live
 */

$settings         = $settings ?? [];
$generalFields    = $general_fields ?? [];
$accountGroups    = $account_groups ?? [];
$payoutFields     = $payout_fields ?? [];
$payoutChannels   = $payout_channels ?? [];
$windowFields     = $window_fields ?? [];
$sellerFields     = $seller_fields ?? [];
$fulfilmentFields = $fulfilment_fields ?? [];
$commissionFields = $commission_fields ?? [];
$commissionToggles = $commission_toggles ?? [];
$repeatFields     = $repeat_fields ?? [];
$repeatToggles    = $repeat_toggles ?? [];
$royaltyFields    = $royalty_fields ?? [];
$royaltyToggles   = $royalty_toggles ?? [];
$royaltyLadder    = $royalty_ladder ?? [];
$monthClose       = $month_close ?? [];
$teamFields       = $team_harvest_fields ?? [];
$teamToggles      = $team_harvest_toggles ?? [];
$teamAmounts      = $team_harvest_amounts ?? [];
$teamLadder       = $team_harvest_ladder ?? [];
$teamStatus       = $team_harvest_status ?? [];
$teamPreset       = $team_harvest_preset ?? [];
$ghFields         = $general_harvest_fields ?? [];
$ghToggles        = $general_harvest_toggles ?? [];
$ghAmounts        = $general_harvest_amounts ?? [];
$ghLadder         = $general_harvest_ladder ?? [];
$ghPositions      = $general_harvest_positions ?? [];
$ghBoard          = $general_harvest_board ?? [];
$ghLaunch         = $general_harvest_launch ?? [];
$ghPreset         = $general_harvest_preset ?? [];
$binaryFields     = $binary_fields ?? [];
$binaryToggles    = $binary_toggles ?? [];
$binaryReadiness  = $binary_readiness ?? [];
$packageBinaryFields  = $package_binary_fields ?? [];
$packageBinaryToggles = $package_binary_toggles ?? [];
$packageBinaryReadiness = $package_binary_readiness ?? [];
$transferFields   = $transfer_fields ?? [];
$manualOpen       = (bool) ($manual_open ?? true);
$harvestGoLive    = is_array($harvest_go_live ?? null) ? $harvest_go_live : [];

$live = $live ?? [
    'surface'  => 'admin.settings',
    'enabled'  => false,
    'revision' => 0,
    'etag'     => '',
    'interval' => 30000,
];

$action = url('admin/settings');
?>
            <div
              class="container-xxl flex-grow-1 container-p-y settings-page"
              data-live-surface="<?= e($live['surface']) ?>"
              data-live-enabled="<?= $live['enabled'] ? '1' : '0' ?>"
              data-live-revision="<?= (int) $live['revision'] ?>"
              data-live-etag="<?= e((string) $live['etag']) ?>"
              data-live-interval="<?= (int) $live['interval'] ?>"
            >
              <div class="alert alert-warning d-flex align-items-start gap-2 mb-6 d-none" data-live-stale role="status" aria-live="polite">
                <i class="icon-base bx bx-error-circle fs-5"></i>
                <div>
                  <strong>These settings changed in another tab.</strong>
                  Your unsaved input was kept, so this page may be out of date.
                  <a href="<?= e(url('admin/settings')) ?>" class="alert-link" data-live-reload>
                    Reload the page
                  </a>
                  to see the latest.
                </div>
              </div>

<?= View::partial('page_header', [
    'title'       => 'Settings',
    'description' => 'Identity, where buyers send manual payments, how withdrawals are paid out, how long a buyer has to'
        . ' pay, whether an order may be cancelled, what appears on the printed invoice, how commissions,'
        . ' the Royalty bonus and the Team Harvest bonus are earned and what transfers may move.'
        . ' Each card saves on its own and every change is recorded in the audit log.'
        . ' <span class="small text-body-secondary" data-live-status aria-live="polite"></span>',
]) ?>

<?= View::capture('admin/settings/_tabs') ?>

<?= View::capture('admin/settings/_notice', ['manual_open' => $manualOpen]) ?>

              <div class="row g-6">
                <div class="col-xl-8">
                  <!-- General -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-general" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="general" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">General</h5>
                        <p class="text-body-secondary small mb-0">Identity and availability</p>
                      </div>
                    </div>
<?= View::capture('admin/settings/_general', [
    'settings'         => $settings,
    'general_fields'   => $generalFields,
    'maintenance_mode' => (bool) ($maintenance_mode ?? false),
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-buildings me-1"></i>
                        The name appears in the browser title and the layout.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save general settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Shop -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-shop" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="shop" />
                    <div class="card-header"><h5 class="mb-0">Shop</h5></div>
<?= View::capture('admin/settings/_shop', ['settings' => $settings]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-store me-1"></i>
                        Applies to the storefront, the checkout and the order cancel actions immediately.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save shop settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Receiving accounts -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-accounts" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="accounts" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <h5 class="mb-0">Receiving accounts</h5>
                      <span class="small text-body-secondary">Shown at checkout and on the order page</span>
                    </div>
<?= View::capture('admin/settings/_accounts', [
    'settings'       => $settings,
    'account_groups' => $accountGroups,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-receipt me-1"></i>
                        Buyers copy these details on the checkout and order pages.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save receiving accounts">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Payout methods -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-payouts" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="payouts" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <h5 class="mb-0">Payout methods</h5>
                      <span class="small text-body-secondary">Shown on the member&rsquo;s payout page</span>
                    </div>
<?= View::capture('admin/settings/_payouts', [
    'settings'        => $settings,
    'payout_fields'   => $payoutFields,
    'payout_channels' => $payoutChannels,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-money-withdraw me-1"></i>
                        The payout page and the queue pick these up on their next refresh.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save payout methods">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Payment windows -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-windows" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="windows" />
                    <div class="card-header"><h5 class="mb-0">Payment windows</h5></div>
<?= View::capture('admin/settings/_windows', [
    'settings'       => $settings,
    'window_fields'  => $windowFields,
    'expiry_enabled' => (bool) ($expiry_enabled ?? true),
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-time-five me-1"></i>
                        The expiry job reads these windows; see <code>bin/shop_expire.php</code>.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save payment windows">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Fulfilment & invoices -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-fulfilment" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="fulfilment" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <h5 class="mb-0">Fulfilment &amp; invoices</h5>
                      <span class="small text-body-secondary">Printed on every issued invoice</span>
                    </div>
<?= View::capture('admin/settings/_fulfilment', [
    'settings'             => $settings,
    'seller_fields'        => $sellerFields,
    'fulfilment_fields'    => $fulfilmentFields,
    'autocomplete_enabled' => (bool) ($autocomplete_enabled ?? true),
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-receipt me-1"></i>
                        Frozen at payment · completion runs from <code>bin/order_autocomplete.php</code>.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save fulfilment and invoice settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Commissions — the main referral rules -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-commissions" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="commissions" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">Commissions</h5>
                        <p class="text-body-secondary small mb-0">Referral bonuses and registration</p>
                      </div>
                      <span class="badge bg-label-primary">Main</span>
                    </div>
<?= View::capture('admin/settings/_commissions', [
    'settings'           => $settings,
    'commission_fields'  => $commissionFields,
    'commission_toggles' => $commissionToggles,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-line-chart me-1"></i>
                        A disabled leg pays nothing on the next activation; the ledger keeps every past award.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save commission settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Repeat-purchase bonus -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-commissions-repeat" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="commissions-repeat" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">Repeat-purchase bonus</h5>
                        <p class="text-body-secondary small mb-0">Paid on every paid shop order, at each product's ladder</p>
                      </div>
                      <span class="badge bg-label-primary">Levels 1–10, per product</span>
                    </div>
<?= View::capture('admin/settings/_commissions_repeat', [
    'settings'       => $settings,
    'repeat_fields'  => $repeatFields,
    'repeat_toggles' => $repeatToggles,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-repeat me-1"></i>
                        Held until delivery plus the release delay; cancelling an order cancels its pending award.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save repeat-purchase bonus settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Royalty bonus -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-commissions-royalty" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="commissions-royalty" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">Royalty bonus</h5>
                        <p class="text-body-secondary small mb-0">Monthly override on the sponsor tree</p>
                      </div>
                      <span class="badge bg-label-primary">Monthly · 5 ranks</span>
                    </div>
<?= View::capture('admin/settings/_commissions_royalty', [
    'settings'        => $settings,
    'royalty_fields'  => $royaltyFields,
    'royalty_toggles' => $royaltyToggles,
    'royalty_ladder'  => $royaltyLadder,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-crown me-1"></i>
                        Supervisor, Manager and Director only; a month already closed keeps its ladder.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save royalty bonus settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Month close — its own job form, outside every settings card -->
<?= View::capture('admin/settings/_month_close', [
    'month_close' => $monthClose,
]) ?>

                  <!-- Team Harvest bonus -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-commissions-team-harvest" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="commissions-team-harvest" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">Team Harvest bonus</h5>
                        <p class="text-body-secondary small mb-0">A private 3&times;10 matrix per qualified member</p>
                      </div>
                      <span class="badge bg-label-primary">Levels 1–10 · 3×10 matrix</span>
                    </div>
<?= View::capture('admin/settings/_team_harvest', [
    'settings'             => $settings,
    'team_harvest_fields'  => $teamFields,
    'team_harvest_toggles' => $teamToggles,
    'team_harvest_amounts' => $teamAmounts,
    'team_harvest_ladder'  => $teamLadder,
    'team_harvest_status'  => $teamStatus,
    'team_harvest_preset'  => $teamPreset,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-group me-1"></i>
                        A level pays once, when its block is full; saving never moves a member's position.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save team harvest settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- General Harvest bonus -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-commissions-general-harvest" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="commissions-general-harvest" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">General Harvest bonus</h5>
                        <p class="text-body-secondary small mb-0">One board for the whole network</p>
                      </div>
                      <span class="badge bg-label-primary">One board · levels 1–10</span>
                    </div>
<?= View::capture('admin/settings/_general_harvest', [
    'settings'                  => $settings,
    'general_harvest_fields'    => $ghFields,
    'general_harvest_toggles'   => $ghToggles,
    'general_harvest_amounts'   => $ghAmounts,
    'general_harvest_ladder'    => $ghLadder,
    'general_harvest_positions' => $ghPositions,
    'general_harvest_board'     => $ghBoard,
    'general_harvest_launch'    => $ghLaunch,
    'general_harvest_preset'    => $ghPreset,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-globe me-1"></i>
                        Nothing pays until the board is armed in the Harvest go-live card below.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save general harvest settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Harvest go-live: the two one-time jobs, outside every settings form -->
<?= View::capture('admin/settings/_harvest_go_live', [
    'harvest_go_live' => $harvestGoLive,
]) ?>

                  <!-- Product binary -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-commissions-product-binary" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="commissions-product-binary" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">Product binary</h5>
                        <p class="text-body-secondary small mb-0">Placement tree over repeat-purchase points</p>
                      </div>
                      <span class="badge bg-label-<?= (string) ($settings['binary_enabled'] ?? '0') === '1' ? 'success' : 'secondary' ?>"><?= (string) ($settings['binary_enabled'] ?? '0') === '1' ? 'Configured — money engine arrives next' : 'Off — nothing pays' ?></span>
                    </div>
<?= View::capture('admin/settings/_commissions_product_binary', [
    'settings'         => $settings,
    'binary_fields'    => $binaryFields,
    'binary_toggles'   => $binaryToggles,
    'binary_readiness' => $binaryReadiness,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-git-branch me-1"></i>
                        A product controls only its switch and its P.V.; no per-product pair size or rate.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save product binary settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Package binary -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-commissions-package-binary" class="card mb-6 settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="commissions-package-binary" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">Package binary</h5>
                        <p class="text-body-secondary small mb-0">Package points contributed once, to the team only</p>
                      </div>
                      <span class="badge bg-label-<?= (string) ($settings['package_binary_enabled'] ?? '0') === '1' ? 'success' : 'secondary' ?>"><?= (string) ($settings['package_binary_enabled'] ?? '0') === '1' ? 'Configured — money engine arrives next' : 'Off — nothing pays' ?></span>
                    </div>
<?= View::capture('admin/settings/_commissions_package_binary', [
    'settings'                 => $settings,
    'package_binary_fields'    => $packageBinaryFields,
    'package_binary_toggles'   => $packageBinaryToggles,
    'package_binary_readiness' => $packageBinaryReadiness,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-package me-1"></i>
                        Pair rate, cap and hold are shared — they live on the Product binary card above.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save package binary settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>

                  <!-- Transfers -->
                  <form method="POST" action="<?= e($action) ?>" id="settings-transfers" class="card settings-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="transfers" />
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <div>
                        <h5 class="mb-1">Transfers</h5>
                        <p class="text-body-secondary small mb-0">Member-to-member fee and limits</p>
                      </div>
                    </div>
<?= View::capture('admin/settings/_transfers', [
    'settings'        => $settings,
    'transfer_fields' => $transferFields,
]) ?>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <span class="small text-body-secondary">
                        <i class="icon-base bx bx-transfer me-1"></i>
                        The transfer page and the admin monitor pick these up on their next refresh.
                      </span>
                      <button type="submit" class="btn btn-primary" aria-label="Save transfer settings">
                        <i class="icon-base bx bx-save me-1"></i> Save settings
                      </button>
                    </div>
                  </form>
                </div>

                <div class="col-xl-4">
                  <div class="card">
                    <div class="card-header"><h5 class="mb-0">How these are used</h5></div>
                    <div class="card-body">
                      <div class="settings-note">
                        <div class="d-flex gap-2">
                          <i class="icon-base bx bx-receipt text-primary mt-1"></i>
                          <div>
                            <div class="fw-medium">Checkout</div>
                            <p class="text-body-secondary small mb-0">
                              The GCash / Maya / bank details appear when the member chooses a manual method.
                              E-wallet checkout does not use them.
                            </p>
                          </div>
                        </div>
                      </div>
                      <div class="settings-note">
                        <div class="d-flex gap-2">
                          <i class="icon-base bx bx-money-withdraw text-primary mt-1"></i>
                          <div>
                            <div class="fw-medium">Withdrawals</div>
                            <p class="text-body-secondary small mb-0">
                              Payout methods are the withdrawal side: the minimum, each channel&rsquo;s fee and
                              switch, and the <?= e(ECO_CURRENCY_SYMBOL) ?>/USDT rate. Members see them on <code>/payouts</code>; a rate left
                              at 0 keeps both USDT channels closed.
                            </p>
                          </div>
                        </div>
                      </div>
                      <div class="settings-note">
                        <div class="d-flex gap-2">
                          <i class="icon-base bx bx-upload text-info mt-1"></i>
                          <div>
                            <div class="fw-medium">Payment proof</div>
                            <p class="text-body-secondary small mb-0">
                              Members upload a JPG, PNG, WebP or PDF up to 5&nbsp;MB. Only the review team can open it.
                            </p>
                          </div>
                        </div>
                      </div>
                      <div class="settings-note">
                        <div class="d-flex gap-2">
                          <i class="icon-base bx bx-check-shield text-success mt-1"></i>
                          <div>
                            <div class="fw-medium">Review</div>
                            <p class="text-body-secondary small mb-0">
                              A verification needs the exact amount and a reference no other order uses. A
                              rejection releases the stock and opens the correction window.
                            </p>
                          </div>
                        </div>
                      </div>
                      <div class="settings-note">
                        <div class="d-flex gap-2">
                          <i class="icon-base bx bx-x-circle text-danger mt-1"></i>
                          <div>
                            <div class="fw-medium">Cancellation &amp; refunds</div>
                            <p class="text-body-secondary small mb-0">
                              <strong>Enable Cancel of Order</strong> is off by default: neither members nor
                              administrators can cancel an order, so no wallet refund or repeat-purchase escrow
                              reversal is issued. Turn it on only for a special case.
                            </p>
                          </div>
                        </div>
                      </div>
                      <div class="settings-note">
                        <div class="d-flex gap-2">
                          <i class="icon-base bx bx-error text-warning mt-1"></i>
                          <div>
                            <div class="fw-medium">Expiry &amp; completion</div>
                            <p class="text-body-secondary small mb-0">
                              Unpaid orders are cancelled by the expiry job when their window closes (its own
                              switch); delivered orders complete themselves when the auto-complete window passes.
                            </p>
                          </div>
                        </div>
                      </div>
                      <div class="settings-note mb-0">
                        <div class="d-flex gap-2">
                          <i class="icon-base bx bx-receipt text-primary mt-1"></i>
                          <div>
                            <div class="fw-medium">Invoice</div>
                            <p class="text-body-secondary small mb-0">
                              The seller block below is frozen onto each invoice when an order is paid. Editing
                              it later never rewrites a document that was already issued.
                            </p>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
