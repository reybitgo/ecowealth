<?php
declare(strict_types=1);

/* ==============================================================
 *  EcoWealth — menu configuration (plan §3.5)
 *
 *  Sections → items → route, icon, badge. Rendered by
 *  app/layout/sidebar.php inside the member and admin layouts.
 *
 *  Item keys
 *    key    unique within the layout; matches $current_nav
 *    label  menu text
 *    path   app path handed to url()  (never a hard-coded "/…")
 *    icon   Boxicons class
 *    guard  any | member | admin | superadmin — decides visibility
 *    phase  the build phase that ships it. Items from a later phase are
 *           hidden until that phase lands, so every visible link is live.
 *    setting  optional settings key. The item is hidden while that
 *           setting is off (the shop items follow `shop_enabled`).
 *    badge  optional key into $nav_badges
 *    type   'post' renders a CSRF-protected form button (sign out)
 * ============================================================== */

return [
    /* ================= Member portal ============================ */
    'member' => [
        'title'    => 'Member portal',
        'sections' => [
            /* The dashboard is not a shop screen: with `shop_enabled` off the
             * Shopping section disappears, and a dashboard left inside it
             * would vanish with the shop. Its own group keeps the landing
             * page in the menu whatever the shop switch says. */
            [
                'label' => 'Overview',
                'items' => [
                    ['key' => 'dashboard', 'label' => 'Dashboard', 'path' => 'dashboard', 'icon' => 'bx-home-smile', 'guard' => 'member', 'phase' => 1],
                ],
            ],
            [
                'label' => 'Shopping',
                'items' => [
                    ['key' => 'shop', 'label' => 'Shop', 'path' => 'shop', 'icon' => 'bx-store', 'guard' => 'member', 'phase' => 1, 'setting' => 'shop_enabled'],
                    ['key' => 'cart', 'label' => 'Cart', 'path' => 'cart', 'icon' => 'bx-cart', 'guard' => 'member', 'phase' => 4, 'badge' => 'cart', 'setting' => 'shop_enabled'],
                    ['key' => 'orders', 'label' => 'My orders', 'path' => 'orders', 'icon' => 'bx-receipt', 'guard' => 'member', 'phase' => 6, 'setting' => 'shop_enabled'],
                ],
            ],
            [
                'label' => 'Membership',
                'items' => [
                    ['key' => 'packages', 'label' => 'Packages', 'path' => 'packages', 'icon' => 'bx-box', 'guard' => 'member', 'phase' => 3],
                    ['key' => 'membership', 'label' => 'Membership', 'path' => 'membership', 'icon' => 'bx-medal', 'guard' => 'member', 'phase' => 9],
                    ['key' => 'register', 'label' => 'Register', 'path' => 'register', 'icon' => 'bx-user-plus', 'guard' => 'member', 'phase' => 9],
                    ['key' => 'genealogy', 'label' => 'Genealogy', 'path' => 'genealogy', 'icon' => 'bx-git-branch', 'guard' => 'member', 'phase' => 9],
                    ['key' => 'earnings', 'label' => 'Earnings', 'path' => 'earnings', 'icon' => 'bx-line-chart', 'guard' => 'member', 'phase' => 10],
                ],
            ],
            [
                'label' => 'Money',
                'items' => [
                    ['key' => 'wallet', 'label' => 'E-wallet', 'path' => 'wallet', 'icon' => 'bx-wallet', 'guard' => 'member', 'phase' => 5],
                    ['key' => 'transfer', 'label' => 'Send funds', 'path' => 'wallet/transfer', 'icon' => 'bx-paper-plane', 'guard' => 'member', 'phase' => 12],
                    ['key' => 'payouts', 'label' => 'Payouts', 'path' => 'payouts', 'icon' => 'bx-money-withdraw', 'guard' => 'member', 'phase' => 13],
                ],
            ],
            [
                'label' => 'Account',
                'items' => [
                    ['key' => 'profile', 'label' => 'Profile', 'path' => 'profile', 'icon' => 'bx-user-circle', 'guard' => 'member', 'phase' => 6],
                    ['key' => 'password', 'label' => 'Change password', 'path' => 'profile/password', 'icon' => 'bx-lock-alt', 'guard' => 'member', 'phase' => 1],
                    ['key' => 'logout', 'label' => 'Sign out', 'path' => 'logout', 'icon' => 'bx-power-off', 'guard' => 'member', 'type' => 'post'],
                ],
            ],
        ],
    ],

    /* ================= Back office ============================== */
    'admin' => [
        'title'    => 'Back office',
        'sections' => [
            [
                'label' => 'Overview',
                'items' => [
                    ['key' => 'admin.dashboard', 'label' => 'Dashboard', 'path' => 'admin', 'icon' => 'bx-home-smile', 'guard' => 'admin', 'phase' => 1],
                ],
            ],
            /* The member portal's Shopping group, for an administrator who
             * shops: the member guard admits admins, so the shop, the cart
             * and their own order history all have a home here. One shop
             * switch hides the three together, exactly as it does for a
             * member. */
            [
                'label' => 'Shopping',
                'items' => [
                    /* Opens the shop inside the back-office shell, so the label
                     * says which view the administrator is getting (UX-47). */
                    ['key' => 'admin.storefront', 'label' => 'Shop (admin view)', 'path' => 'shop', 'icon' => 'bx-store', 'guard' => 'admin', 'phase' => 1, 'target' => '_blank', 'setting' => 'shop_enabled'],
                    ['key' => 'admin.cart', 'label' => 'Cart', 'path' => 'cart', 'icon' => 'bx-cart', 'guard' => 'admin', 'phase' => 4, 'badge' => 'cart', 'setting' => 'shop_enabled'],
                    /* The member's own order history, not the order desk in
                     * Commerce below (admin.orders). */
                    ['key' => 'admin.my_orders', 'label' => 'My orders', 'path' => 'orders', 'icon' => 'bx-receipt', 'guard' => 'admin', 'phase' => 6, 'setting' => 'shop_enabled'],
                ],
            ],
            [
                'label' => 'Catalogue',
                'items' => [
                    ['key' => 'admin.products', 'label' => 'Products', 'path' => 'admin/products', 'icon' => 'bx-package', 'guard' => 'admin', 'phase' => 2],
                    ['key' => 'admin.packages', 'label' => 'Packages', 'path' => 'admin/packages', 'icon' => 'bx-box', 'guard' => 'admin', 'phase' => 3],
                ],
            ],
            [
                'label' => 'Commerce',
                'items' => [
                    ['key' => 'admin.orders', 'label' => 'Orders', 'path' => 'admin/orders', 'icon' => 'bx-receipt', 'guard' => 'admin', 'phase' => 6],
                    ['key' => 'admin.members', 'label' => 'Members', 'path' => 'admin/members', 'icon' => 'bx-group', 'guard' => 'admin', 'phase' => 9],
                    ['key' => 'admin.activations', 'label' => 'Activations', 'path' => 'admin/activations', 'icon' => 'bx-check-shield', 'guard' => 'admin', 'phase' => 9],
                    ['key' => 'admin.codes', 'label' => 'Codes', 'path' => 'admin/codes', 'icon' => 'bx-key', 'guard' => 'admin', 'phase' => 9],
                ],
            ],
            [
                'label' => 'Finance',
                'items' => [
                    ['key' => 'admin.commissions', 'label' => 'Commissions', 'path' => 'admin/commissions', 'icon' => 'bx-line-chart', 'guard' => 'admin', 'phase' => 10],
                    ['key' => 'admin.wallets', 'label' => 'E-wallet monitor', 'path' => 'admin/wallets', 'icon' => 'bx-wallet', 'guard' => 'admin', 'phase' => 5],
                    /* The queue only: the admin's own withdrawals live in the
                     * My account section below, never beside this one. */
                    ['key' => 'admin.payouts', 'label' => 'Payouts', 'path' => 'admin/payouts', 'icon' => 'bx-money-withdraw', 'guard' => 'admin', 'phase' => 13],
                    ['key' => 'admin.reports', 'label' => 'Reports', 'path' => 'admin/reports', 'icon' => 'bx-bar-chart-alt-2', 'guard' => 'admin', 'phase' => 15],
                ],
            ],
            [
                'label' => 'System',
                'items' => [
                    ['key' => 'admin.settings', 'label' => 'Settings', 'path' => 'admin/settings', 'icon' => 'bx-cog', 'guard' => 'admin', 'phase' => 7],
                    ['key' => 'admin.audit', 'label' => 'Audit log', 'path' => 'admin/audit', 'icon' => 'bx-list-check', 'guard' => 'admin', 'phase' => 15],
                    ['key' => 'admin.slogin', 'label' => 'S-Login console', 'path' => 'slogin', 'icon' => 'bx-shield-quarter', 'guard' => 'superadmin', 'phase' => 14],
                ],
            ],
            /* Personal destinations close the menu, apart from the operational
             * sections above (UX-27): an administrator's own wallet, payouts,
             * membership and profile never read as back-office screens. */
            [
                'label' => 'My account',
                'items' => [
                    /* The top-bar identity row opens this page; admins get the
                     * back-office layout (same pattern as admin.cart / admin.wallet). */
                    ['key' => 'admin.profile', 'label' => 'My profile', 'path' => 'profile', 'icon' => 'bx-user-circle', 'guard' => 'admin', 'phase' => 6],
                    ['key' => 'admin.password', 'label' => 'Change password', 'path' => 'profile/password', 'icon' => 'bx-lock-alt', 'guard' => 'admin', 'phase' => 1],
                    /* Admins may open their own statement; the page lives at
                     * /wallet and renders inside the back-office layout for
                     * them (same pattern as admin.cart, Phase 4). */
                    ['key' => 'admin.wallet', 'label' => 'My e-wallet', 'path' => 'wallet', 'icon' => 'bx-credit-card', 'guard' => 'admin', 'phase' => 5],
                    ['key' => 'admin.transfer', 'label' => 'Send funds', 'path' => 'wallet/transfer', 'icon' => 'bx-paper-plane', 'guard' => 'admin', 'phase' => 12],
                    /* Admins may withdraw their own earnings too; the member
                     * page renders inside the back-office layout for them
                     * (same pattern as admin.wallet / admin.transfer). */
                    ['key' => 'admin.my_payouts', 'label' => 'My payouts', 'path' => 'payouts', 'icon' => 'bx-credit-card-front', 'guard' => 'admin', 'phase' => 13],
                    ['key' => 'admin.membership', 'label' => 'My membership', 'path' => 'membership', 'icon' => 'bx-medal', 'guard' => 'admin', 'phase' => 9],
                    /* Registration is a member-portal flow (standalone page), so
                     * it closes the personal group rather than opening Commerce. */
                    ['key' => 'admin.register', 'label' => 'Register', 'path' => 'register', 'icon' => 'bx-user-plus', 'guard' => 'admin', 'phase' => 9],
                    ['key' => 'admin.genealogy', 'label' => 'My genealogy', 'path' => 'genealogy', 'icon' => 'bx-git-branch', 'guard' => 'admin', 'phase' => 9],
                    ['key' => 'logout', 'label' => 'Sign out', 'path' => 'logout', 'icon' => 'bx-power-off', 'guard' => 'member', 'type' => 'post'],
                ],
            ],
        ],
    ],
];
