<?php
declare(strict_types=1);

/**
 * Admin settings — horizontal section menu.
 *
 * One link per independently saveable card, using the shared
 * `.section-nav` pattern (app.css): a sticky, visibly labelled anchor bar
 * with an underline for the section in view, so it cannot be mistaken for
 * the dataset-changing `.view-tabs` pills. The `title` attribute carries
 * the full card name for hover and assistive technology. Plain anchors work
 * without JavaScript; admin-settings.js adds smooth scrolling and keeps the
 * active link in step with the section on screen (including a hash left by
 * a save).
 *
 * The Commissions tab is a drop-down: the section split into nine cards —
 * the main referral rules, Repeat-purchase bonus, Royalty bonus, Month
 * close, Team Harvest bonus, General Harvest bonus, Harvest go-live,
 * Product binary and Package binary — so the bar would overflow if all
 * nine were ordinary tabs. The menu is a native `<details>` disclosure, so it opens
 * and its anchors work with scripts disabled; admin-settings.js only
 * closes it after a jump and marks the group while one of its cards is in
 * view.
 */

$settingsTabs = [
    ['id' => 'settings-general', 'label' => 'General', 'icon' => 'bx-buildings', 'title' => 'General'],
    ['id' => 'settings-shop', 'label' => 'Shop', 'icon' => 'bx-store', 'title' => 'Shop'],
    ['id' => 'settings-accounts', 'label' => 'Accounts', 'icon' => 'bx-receipt', 'title' => 'Receiving accounts'],
    ['id' => 'settings-payouts', 'label' => 'Payouts', 'icon' => 'bx-money-withdraw', 'title' => 'Payout methods'],
    ['id' => 'settings-windows', 'label' => 'Windows', 'icon' => 'bx-time-five', 'title' => 'Payment windows'],
    ['id' => 'settings-fulfilment', 'label' => 'Fulfilment', 'icon' => 'bx-package', 'title' => 'Fulfilment and invoices'],
];

$commissionSections = [
    [
        'id'    => 'settings-commissions',
        'label' => 'Commissions',
        'title' => 'Commissions — referral bonuses and registration rules',
        'icon'  => 'bx-line-chart',
    ],
    [
        'id'    => 'settings-commissions-repeat',
        'label' => 'Repeat-purchase bonus',
        'title' => 'Repeat-purchase bonus',
        'icon'  => 'bx-repeat',
    ],
    [
        'id'    => 'settings-commissions-royalty',
        'label' => 'Royalty bonus',
        'title' => 'Royalty bonus',
        'icon'  => 'bx-crown',
    ],
    [
        'id'    => 'settings-month-close',
        'label' => 'Month close',
        'title' => 'Month close',
        'icon'  => 'bx-calendar-check',
    ],
    [
        'id'    => 'settings-commissions-team-harvest',
        'label' => 'Team Harvest bonus',
        'title' => 'Team Harvest bonus',
        'icon'  => 'bx-group',
    ],
    [
        'id'    => 'settings-commissions-general-harvest',
        'label' => 'General Harvest bonus',
        'title' => 'General Harvest bonus',
        'icon'  => 'bx-globe',
    ],
    [
        'id'    => 'harvest-go-live',
        'label' => 'Harvest go-live',
        'title' => 'Harvest go-live',
        'icon'  => 'bx-rocket',
    ],
    [
        'id'    => 'settings-commissions-product-binary',
        'label' => 'Product binary',
        'title' => 'Product binary',
        'icon'  => 'bx-git-branch',
    ],
    [
        'id'    => 'settings-commissions-package-binary',
        'label' => 'Package binary',
        'title' => 'Package binary',
        'icon'  => 'bx-package',
    ],
];

$transfersTab = ['id' => 'settings-transfers', 'label' => 'Transfers', 'icon' => 'bx-transfer', 'title' => 'Transfers'];

$renderTab = static function (array $tab): void {
    ?>
                    <li class="nav-item" role="listitem">
                      <a
                        class="nav-link text-nowrap"
                        href="#<?= e($tab['id']) ?>"
                        data-settings-tab="<?= e($tab['id']) ?>"
                        title="<?= e($tab['title']) ?>"
                      >
                        <i class="icon-base <?= e(icon_class($tab['icon'])) ?> me-1"></i><?= e($tab['label']) ?>
                      </a>
                    </li>
    <?php
};
?>
              <nav
                class="section-nav"
                aria-label="Settings sections"
                data-settings-tabs
              >
                <span class="section-nav-label">On this page</span>
                <ul class="nav section-nav-list settings-tab-list gap-1 flex-nowrap" role="list">
<?php foreach ($settingsTabs as $tab): ?>
<?php $renderTab($tab); ?>
<?php endforeach; ?>
                </ul>

                <details class="section-nav-more" data-settings-dropdown>
                  <summary
                    class="nav-link"
                    data-settings-group-toggle="settings-commissions"
                    title="Commissions — nine sections"
                  >
                    <i class="icon-base bx bx-line-chart me-1"></i>Commissions<i class="icon-base bx bx-chevron-down ms-1"></i>
                  </summary>
                  <ul class="section-nav-more-menu" role="list">
<?php foreach ($commissionSections as $section): ?>
                    <li role="listitem">
                      <a
                        class="nav-link"
                        href="#<?= e($section['id']) ?>"
                        data-settings-tab="<?= e($section['id']) ?>"
                        data-settings-group="settings-commissions"
                        title="<?= e($section['title']) ?>"
                      >
                        <i class="icon-base <?= e(icon_class($section['icon'])) ?> me-2"></i><?= e($section['label']) ?>
                      </a>
                    </li>
<?php endforeach; ?>
                  </ul>
                </details>

                <ul class="nav section-nav-list settings-tab-tail gap-1 flex-nowrap" role="list">
<?php $renderTab($transfersTab); ?>
                </ul>
              </nav>
