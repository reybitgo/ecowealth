# EcoWealth routes — browser checklist

All routes of the app, member side first, then the admin side, for checking each page in
desktop and mobile mode.

- **Base URL:** `http://localhost/ecowealth/system`
  (for example `http://localhost/ecowealth/system/dashboard`)
- **Source:** `system/app/routes.php` — 92 routes, checked against the route table on 21 Dec 2026.
- Tick `Desktop` and `Mobile` as you check each page.

## Before you start

- **Member side:** sign in as `juan` (or `maria`, `peter`, `sarah`) with password
  `Demo@1234`. These demo members exist only after a demo install/reset
  (`php bin/db_reset.php --force --confirm=<db> --demo`).
- **Admin side:** sign in as `admin` with password `Admin@123`.
  **Superadmin:** `superadmin` with password `Super@123`.
- To test both sides at the same time, use two browsers or one normal window and one
  private window. The session cookie is shared per browser profile.
- **The admin account can open member pages too.** The `member` guard accepts any signed-in
  user, so those pages render in the back-office layout for an admin.
- **`{id}` means a real record number.** Take it from the list page (see
  [Routes with `{id}`](#routes-with-id)). A missing record returns the 404 page.
- **GET routes are pages you can open in the address bar.** POST routes are form actions:
  the menu and page buttons trigger them, and a direct visit does nothing useful. They are
  listed after the pages of each side for completeness.
- Pages such as orders, proofs, wallets and invoices need data. A fresh database has no
  orders. Use the demo seed or create records through the UI first.
- When `shop_enabled` is off, the Shopping menu group (Shop, Cart, My orders) is hidden
  from the menu, but the URLs still open.

---

## 1. Member side (signed in as a member)

### Pages to check (GET)

| Page | URL | Desktop | Mobile |
|---|---|---|---|
| Dashboard | http://localhost/ecowealth/system/dashboard | [ ] | [ ] |
| Shop (catalogue) | http://localhost/ecowealth/system/shop | [ ] | [ ] |
| Product detail (needs an active product id) | http://localhost/ecowealth/system/shop/{id} | [ ] | [ ] |
| Cart | http://localhost/ecowealth/system/cart | [ ] | [ ] |
| Checkout | http://localhost/ecowealth/system/checkout | [ ] | [ ] |
| My orders | http://localhost/ecowealth/system/orders | [ ] | [ ] |
| Order detail (needs your order id) | http://localhost/ecowealth/system/orders/{id} | [ ] | [ ] |
| Order invoice (needs your paid order id) | http://localhost/ecowealth/system/orders/{id}/invoice | [ ] | [ ] |
| Packages | http://localhost/ecowealth/system/packages | [ ] | [ ] |
| Membership (activation) | http://localhost/ecowealth/system/membership | [ ] | [ ] |
| Genealogy | http://localhost/ecowealth/system/genealogy | [ ] | [ ] |
| Earnings | http://localhost/ecowealth/system/earnings | [ ] | [ ] |
| E-wallet (statement) | http://localhost/ecowealth/system/wallet | [ ] | [ ] |
| Send funds (wallet transfer) | http://localhost/ecowealth/system/wallet/transfer | [ ] | [ ] |
| Payouts | http://localhost/ecowealth/system/payouts | [ ] | [ ] |
| Profile + address book | http://localhost/ecowealth/system/profile | [ ] | [ ] |
| Change password | http://localhost/ecowealth/system/profile/password | [ ] | [ ] |
| Global search (use the topbar field, e.g. `?q=`) | http://localhost/ecowealth/system/search | [ ] | [ ] |

### Data downloads (GET, not HTML pages)

| What | URL | Desktop | Mobile |
|---|---|---|---|
| Unilevel earnings CSV | http://localhost/ecowealth/system/earnings/export | [ ] | [ ] |
| Cart count (JSON, used by the badge) | http://localhost/ecowealth/system/cart/count | n/a | n/a |

### Member actions (POST, triggered by buttons and forms)

| Action | Route |
|---|---|
| Add item to cart | `POST /cart/add` |
| Change cart item quantity | `POST /cart/update` |
| Remove cart item | `POST /cart/remove` |
| Place order | `POST /checkout` |
| Cancel an order | `POST /orders/{id}/cancel` |
| Upload payment proof | `POST /orders/{id}/proof` |
| Confirm receipt | `POST /orders/{id}/confirm` |
| Save profile | `POST /profile` |
| Save payout account | `POST /profile/payment` |
| Save address | `POST /profile/address` |
| Delete address | `POST /profile/address/{id}/delete` |
| Set default address | `POST /profile/address/{id}/default` |
| Change password | `POST /profile/password` |
| Activate membership | `POST /membership/activate` |
| Send wallet funds | `POST /wallet/transfer` |
| Request payout | `POST /payouts/request` |
| Exit a super-login session (banner action) | `POST /slogin/exit` |

### Standalone pages used from the member menu

| Page | URL | Desktop | Mobile |
|---|---|---|---|
| Register (new member) | http://localhost/ecowealth/system/register | [ ] | [ ] |

---

## 2. Admin side (signed in as admin or superadmin)

### Pages to check (GET) — back office

| Page | URL | Desktop | Mobile |
|---|---|---|---|
| Dashboard | http://localhost/ecowealth/system/admin | [ ] | [ ] |
| Shop (admin view, opens in a new tab) | http://localhost/ecowealth/system/shop | [ ] | [ ] |
| Cart (admin's own) | http://localhost/ecowealth/system/cart | [ ] | [ ] |
| My orders (admin's own) | http://localhost/ecowealth/system/orders | [ ] | [ ] |
| Products | http://localhost/ecowealth/system/admin/products | [ ] | [ ] |
| New product | http://localhost/ecowealth/system/admin/products/new | [ ] | [ ] |
| Edit product (needs a product id) | http://localhost/ecowealth/system/admin/products/{id}/edit | [ ] | [ ] |
| Packages | http://localhost/ecowealth/system/admin/packages | [ ] | [ ] |
| New package | http://localhost/ecowealth/system/admin/packages/new | [ ] | [ ] |
| Edit package (needs a package id) | http://localhost/ecowealth/system/admin/packages/{id}/edit | [ ] | [ ] |
| Orders (order desk) | http://localhost/ecowealth/system/admin/orders | [ ] | [ ] |
| Order detail (needs an order id) | http://localhost/ecowealth/system/admin/orders/{id} | [ ] | [ ] |
| Order invoice (needs a paid order id) | http://localhost/ecowealth/system/admin/orders/{id}/invoice | [ ] | [ ] |
| Payment proof (needs a proof id) | http://localhost/ecowealth/system/admin/proofs/{id} | [ ] | [ ] |
| Members | http://localhost/ecowealth/system/admin/members | [ ] | [ ] |
| Member detail (needs a member id) | http://localhost/ecowealth/system/admin/members/{id} | [ ] | [ ] |
| Activations (review queue) | http://localhost/ecowealth/system/admin/activations | [ ] | [ ] |
| Activation proof (needs an activation id) | http://localhost/ecowealth/system/admin/activations/{id}/proof | [ ] | [ ] |
| Codes | http://localhost/ecowealth/system/admin/codes | [ ] | [ ] |
| Commissions | http://localhost/ecowealth/system/admin/commissions | [ ] | [ ] |
| E-wallet monitor | http://localhost/ecowealth/system/admin/wallets | [ ] | [ ] |
| Member wallet + top-up (needs a member id) | http://localhost/ecowealth/system/admin/wallets/{id} | [ ] | [ ] |
| Payouts (queue) | http://localhost/ecowealth/system/admin/payouts | [ ] | [ ] |
| Reports | http://localhost/ecowealth/system/admin/reports | [ ] | [ ] |
| Settings | http://localhost/ecowealth/system/admin/settings | [ ] | [ ] |
| Audit log | http://localhost/ecowealth/system/admin/audit | [ ] | [ ] |
| Impersonation log (no menu link) | http://localhost/ecowealth/system/admin/impersonations | [ ] | [ ] |
| S-Login console (superadmin only) | http://localhost/ecowealth/system/slogin | [ ] | [ ] |

### Pages in the "My account" menu group (GET)

These are member routes. For an admin they open inside the back-office layout.

| Page | URL | Desktop | Mobile |
|---|---|---|---|
| My profile | http://localhost/ecowealth/system/profile | [ ] | [ ] |
| Change password | http://localhost/ecowealth/system/profile/password | [ ] | [ ] |
| My e-wallet | http://localhost/ecowealth/system/wallet | [ ] | [ ] |
| Send funds | http://localhost/ecowealth/system/wallet/transfer | [ ] | [ ] |
| My payouts | http://localhost/ecowealth/system/payouts | [ ] | [ ] |
| My membership | http://localhost/ecowealth/system/membership | [ ] | [ ] |
| My genealogy | http://localhost/ecowealth/system/genealogy | [ ] | [ ] |
| Register (standalone page) | http://localhost/ecowealth/system/register | [ ] | [ ] |

### Data downloads (GET, CSV)

| What | URL | Desktop | Mobile |
|---|---|---|---|
| Registration codes CSV | http://localhost/ecowealth/system/admin/codes/export | [ ] | [ ] |
| Commissions ledger CSV | http://localhost/ecowealth/system/admin/commissions/export | [ ] | [ ] |
| Reports CSV | http://localhost/ecowealth/system/admin/reports/export | [ ] | [ ] |

### Admin actions (POST, triggered by buttons and forms)

| Action | Route |
|---|---|
| Save product (create or edit) | `POST /admin/products/save` |
| Change product status | `POST /admin/products/{id}/status` |
| Delete product | `POST /admin/products/{id}/delete` |
| Save package (create or edit) | `POST /admin/packages/save` |
| Change package status | `POST /admin/packages/{id}/status` |
| Credit a member wallet (top-up) | `POST /admin/wallets/{id}/credit` |
| Move an order to the next status | `POST /admin/orders/{id}/transition` |
| Mark an order as shipped | `POST /admin/orders/{id}/ship` |
| Mark an order as delivered | `POST /admin/orders/{id}/deliver` |
| Save settings | `POST /admin/settings` |
| Arm the Harvest go-live (superadmin only) | `POST /admin/settings/harvest` |
| Run the manual month close | `POST /admin/settings/month-close` |
| Change member status | `POST /admin/members/{id}/status` |
| Toggle member active/inactive | `POST /admin/members/{id}/toggle` |
| Move a member to an empty placement slot | `POST /admin/members/{id}/placement` |
| Generate registration codes | `POST /admin/codes/generate` |
| Approve an activation | `POST /admin/activations/{id}/approve` |
| Reject an activation | `POST /admin/activations/{id}/reject` |
| Approve a payout | `POST /admin/payouts/{id}/approve` |
| Reject a payout | `POST /admin/payouts/{id}/reject` |
| Complete a payout | `POST /admin/payouts/{id}/complete` |

### Superadmin actions (POST)

| Action | Route |
|---|---|
| Start a super-login (impersonate a member) | `POST /slogin` |
| Arm the Harvest go-live (form on `/admin/settings`) | `POST /admin/settings/harvest` |

---

## 3. Signed-out pages

| Page | URL | Notes | Desktop | Mobile |
|---|---|---|---|---|
| Home | http://localhost/ecowealth/system/ | Redirects to `/dashboard` when signed in, `/login` when signed out | [ ] | [ ] |
| Login | http://localhost/ecowealth/system/login | Sign-in form | [ ] | [ ] |
| Register | http://localhost/ecowealth/system/register | Registration form (four modes) | [ ] | [ ] |
| Logout | http://localhost/ecowealth/system/logout | POST + button only; a direct visit returns to `/login` | n/a | n/a |
| Legacy dashboard link | http://localhost/ecowealth/system/dashboard.php | Redirects to `/dashboard` | n/a | n/a |

Registration form JSON helpers (POST, used by the form script): `/register/validate-code`,
`/register/check-username`, `/register/check-sponsor`. JSON package list (GET):
`/register/packages`.

---

## 4. Development and operations tools (not UI pages)

| Tool | URL | Notes |
|---|---|---|
| Installer | http://localhost/ecowealth/system/install.php | Development/QA and first install only. Delete it before go-live. |
| Reset console | http://localhost/ecowealth/system/reset.php | Development/QA only; needs an admin or superadmin sign-in. Delete it before go-live. |
| Expiry job | http://localhost/ecowealth/system/cron/shop_expire.php | Guarded job URL |
| Auto-complete job | http://localhost/ecowealth/system/cron/order_autocomplete.php | Guarded job URL |
| Transfer-limit reset | http://localhost/ecowealth/system/cron/reset_transfer_limits.php | Guarded job URL |
| Unilevel month close | http://localhost/ecowealth/system/cron/unilevel_month_close.php | Guarded job URL |
| Unilevel release | http://localhost/ecowealth/system/cron/unilevel_release.php | Guarded job URL |
| Royalty month close | http://localhost/ecowealth/system/cron/royalty_month_close.php | Guarded job URL |
| Cron test | http://localhost/ecowealth/system/cron/test_cron.php | Guarded test URL |

See `docs/cron.md` for the cron key and schedule.

---

## Routes with `{id}`

| Route | What `{id}` is | Get it from | Notes |
|---|---|---|---|
| `/shop/{id}` | Product id | `/shop` (click a product) | Only active products; others return 404 |
| `/orders/{id}` | Your own order id | `/orders` | Another member's order returns 404 |
| `/orders/{id}/invoice` | Your own order id | `/orders/{id}` | Needs a paid order |
| `/admin/products/{id}/edit` | Product id | `/admin/products` | |
| `/admin/packages/{id}/edit` | Package id | `/admin/packages` | |
| `/admin/orders/{id}` | Order id | `/admin/orders` | |
| `/admin/orders/{id}/invoice` | Order id | `/admin/orders` | Needs a paid order |
| `/admin/proofs/{id}` | Payment proof id | Proof link on `/admin/orders/{id}` | Plain-text 404 when there is no proof |
| `/admin/members/{id}` | Member user id | `/admin/members` | |
| `/admin/wallets/{id}` | Member user id | `/admin/wallets` or `/admin/members` | |
| `/admin/activations/{id}/proof` | Activation id | `/admin/activations` | Needs an activation with an uploaded proof |

POST routes with `{id}` (`/profile/address/{id}/…`, `/admin/…/{id}/…`) take the same ids as
the list page or detail page for that record.
