# Live setup — package and product commissions (ecw.gawisherbal.com)

**Status:** Open — setup checklist and preparation record. The 73 build files are uploaded and migration 032 is applied. Tick each item as it is done.
**Date:** 16 December 2026 (Asia/Manila)
**Live site:** `https://ecw.gawisherbal.com/system/`
**Basis:** the online `system/` download (`backups/system_online.zip`), the live database dump (`backups/u938213108_ecw2_db.sql`, 16 December 2026), and live HTTP checks on 16 December 2026.
**Related:** [admin-guide.md](admin-guide.md) (§8, §15, §16), [cron.md](cron.md) (§4, §7, §8), [runbook.md](runbook.md) (§2), [plan-realtime-unilevel-royalty.md](plan-realtime-unilevel-royalty.md), [deploy.md](deploy.md).

This guide prepares the live site for **package-purchase commissions** and **product-purchase commissions** (the repeat-purchase bonus and the monthly Royalty bonus). It also covers the security cleanup, the product catalogue, the global switches, the scheduled jobs, the first month close and the checks before the shop opens.

The values recorded below are the live state on 16 December 2026. Check each screen before you save a change.

---

## 1. Preparation status and live findings (16 December 2026)

| Item | Found | What it means |
|---|---|---|
| Build upload | 73 files uploaded; migration 032 applied | Code and schema are ready. Do not run any installer. |
| `GET /system/` and `/system/login.php` | HTTP 200 | The site is up. |
| `GET /system/install.php` | HTTP 200 | Installer page is still reachable. Delete it. |
| `GET /system/reset.php` | HTTP 200 | Reset console is still reachable. Delete it. |
| `APP_ENV` / `APP_URL` | `production` / `https://ecw.gawisherbal.com` | Correct. Do not change. |
| `DB_RESET_ENABLED` in the uploaded live config | `true` | **Unsafe.** Set it to `false`. |
| `CRON_KEY` in the live config | Not defined | Add one before using URL cron. |
| `/system/cron/unilevel_month_close.php` and `/system/cron/royalty_month_close.php` | HTTP 403 | Expected without a matching key. Add `CRON_KEY` and use `?key=`. |
| Shop, unilevel, royalty and binary data | All `shop_*`, `unilevel_*` and `royalty_*` tables had 0 rows | No live money or bonus history yet. |
| Staff and members | `admin`, `superadmin`; extra admin `admin_f4ae3a24`; 7 members `THC_R` and `THC_A` … `THC_F` | Review the extra admin and test members before launch. |

### Settings snapshot

| Setting | Value in the 16 Dec dump | Setup target |
|---|---:|---|
| `shop_enabled` | `0` | On when the catalogue is ready |
| `shop_cancel_enabled` | `0` | Keep off |
| `commission_direct_enabled` | `1` | On |
| `commission_indirect_enabled` | `1` | On |
| `commission_indirect_max_levels` | `2` | Plan depth (2–10, usually 10) |
| `commission_requires_active_sponsor` | `1` | On |
| `free_registration_enabled` | `0` | Keep off |
| `package_binary_enabled` | `0` | Keep off unless package binary is part of the plan |
| `unilevel_enabled` | `0` | On after product switches and ladders are set |
| `unilevel_max_levels` | `10` | Plan depth (1–10) |
| `unilevel_active_threshold` | `500.50` | Plan threshold, for example `500.00` |
| `unilevel_requires_active_upline` | `1` | On if the monthly Active rule is part of the plan |
| `unilevel_hold_days` | `7` | Leave. Not used for new bonuses; old pending awards only. |
| `unilevel_release_enabled` | `1` | Leave. Not used for new bonuses; old pending awards only. |
| `unilevel_ledger_since` | `2026-11-12 16:27:16` | Leave; the first pending month is `2026-11` |
| `royalty_enabled` | `0` | On **before** the 1 January 2027 close |
| `royalty_pay_enabled` | `0` | On before the 1 January 2027 close |
| `royalty_leader_directs` | `10` | Confirm or change to the approved plan |
| `royalty_supervisor_leaders` | `10` | Confirm or change to the approved plan |
| `royalty_manager_supervisors` | `10` | Confirm or change to the approved plan |
| `royalty_director_managers` | `10` | Confirm or change to the approved plan |
| `royalty_supervisor_quota` | `500000` | Confirm or change to the approved plan |
| `royalty_manager_quota` | `1000000` | Confirm or change to the approved plan |
| `royalty_director_quota` | `5000000` | Confirm or change to the approved plan |
| `royalty_supervisor_group_pct` / `personal_pct` | `3.000` / `5.000` | Confirm or change to the approved plan |
| `royalty_manager_group_pct` / `personal_pct` | `5.000` / `10.000` | Confirm or change to the approved plan |
| `royalty_director_group_pct` / `personal_pct` | `10.000` / `15.000` | Confirm or change to the approved plan |
| `royalty_ledger_since` | `2026-11-15 08:18:55` | Do not change. First payable month is `2026-12`. |
| `binary_enabled` | `0` | Keep off unless product binary is part of the plan |
| `team_harvest_enabled` | `1` | Confirm this is intended (separate stream) |
| `general_harvest_enabled` | `1` | Confirm this is intended (separate stream) |

### Packages snapshot

| Package | ID | Status | Price | Direct bonus (level 1) | Levels 2–10 | Binary |
|---|---:|---|---:|---:|---|---|
| Package A | 203 | active | ₱4,498.00 | ₱500.00 | 100 / 50 / 40 / 30 / 20 / 10 / 5 / 5 / 5 | off |
| Package B | 204 | active | ₱6,998.00 | ₱600.00 | 120 / 60 / 48 / 36 / 24 / 12 / 6 / 6 / 6 | off |

Both packages had `indirect_enabled = 1`. Confirm every value against the official plan before launch.

### Catalogue snapshot

Every product had `pv = 0.00`, `unilevel_enabled = 0`, `binary_enabled = 0` and (after migration 032) `royalty_enabled = 0`.

| SKU | Product | Price | Stock | Status |
|---|---|---:|---:|---|
| EW-COFFEE | Coffee | ₱300.00 | 50 | inactive |
| EW-IMMUNE | Immune Booster | ₱500.00 | 40 | active |
| EW-SPIRULINA | Spirulina Capsule | ₱400.00 | 60 | active |
| EW-SERPENTINA | Serpentina | ₱400.00 | 35 | inactive |
| EW-KOJIC | Kojic Soap | ₱100.00 | 100 | inactive |
| EW-STONE | Stone Buster | ₱600.00 | 25 | active |
| EW-COLONICS | Colonics Session | ₱1,500.00 | 20 | inactive |
| EW-PURPLE | Organic Herbal Coffee | ₱0.00 | 0 | active |
| EW-COLLAGEN | Collagen Premium Coffee | ₱0.00 | 0 | active |
| EW-INSULIN | Insulin Herbal Coffee | ₱0.00 | 0 | active |
| EW-VITC | Vitamin C | ₱0.00 | 0 | active |
| EW-EYE | Eye Drops | ₱0.00 | 0 | active |

Five active products had a zero price and zero stock. Set real prices, P.V. and stock before opening the shop.

---

## 2. Secure the live site first

Do these steps before enabling any bonus.

- [x] Open `system/app/config.local.php` in Hostinger File Manager.
  - Leave `APP_ENV` as `production` and `APP_URL` as `https://ecw.gawisherbal.com`.
  - Change `define('DB_RESET_ENABLED', true);` to `false`.
  - Add `define('CRON_KEY', 'put-a-long-random-string-here');`. Use 32 or more random characters. Keep it secret.
  - Confirm `INSTALL_KEY` is absent (the uploaded online config did not define it).
- [x] Delete `system/public/install.php` and `system/public/reset.php` from the server.
- [x] Keep `system/storage/install.lock`. Do not delete it.
- [x] Confirm these URLs return **404**: `/system/install.php` and `/system/reset.php`.
- [x] Sign in as `superadmin`. Change the passwords of `admin` and `superadmin`, if not done already.
- [x] Review the extra admin `admin_f4ae3a24` and the test members `THC_R`, `THC_A` … `THC_F`. Suspend or delete them unless they are real accounts. Test accounts must not receive commissions.
- [x] Confirm the new build is live:
  - **Admin → Settings → Commissions** shows the **Month close** card.
  - A product edit page shows the **Product royalty** card.
  - The **Repeat-purchase bonus** card no longer shows a reversal switch.
- [x] Confirm `storage/`, `storage/logs/`, `storage/locks/` and `public/uploads/` are writable (755 on shared hosting).
- [x] Confirm migration 032 is applied. Do not run an installer or re-import the database. If a column check is needed, run:

```sql
SHOW COLUMNS FROM products LIKE 'royalty_enabled';
SHOW COLUMNS FROM shop_order_items LIKE '%_enabled';
SELECT COUNT(*) FROM settings WHERE key_name = 'unilevel_reversal_enabled';  -- must be 0
```

---

## 3. Set package-purchase commissions

Package commissions pay when an activation is approved. Level 1 is the direct sponsor. Levels 2 to the configured depth pay further up the sponsor chain. A recipient must be active and hold a package.

### 3.1 Packages

- [x] Open **Admin → Packages** (`/system/admin/packages`).
- [x] Check both packages against §1:
  - Package A: price, direct bonus and levels 2–10.
  - Package B: price, direct bonus and levels 2–10.
  - Status: **active**.
  - **Pay the 2–10 unilevel ladder**: on for every package that pays indirect bonuses.
- [x] Save each package. Confirm the official prices and bonuses before launch.
- [x] Leave package binary switches off unless the plan pays package binary pairs.

### 3.2 Global package settings

- [x] Open **Admin → Settings → Commissions** (`#settings-commissions`).
- [x] Set the card and click **Save settings**:

| Field | Value |
|---|---|
| Direct referral bonus | On |
| Indirect referral (unilevel) | On |
| Require an active sponsor | On |
| Unilevel depth (levels) | Plan depth (2–10, usually 10). Change the dumped value `2`. |
| Free standard registration | Off |

> The **Unilevel depth** on this card is the package indirect depth. It is not the product repeat-purchase depth.

- [x] Leave **Package binary** (`#settings-commissions-package-binary`) off unless the plan uses it.

---

## 4. Configure products for product-purchase commissions

Open **Admin → Products** and edit each product you will sell.

### 4.1 Pricing and status

- [x] For every product you will sell, set the real **Price**, **P.V.**, **Stock** and status **Active**.
- [x] In the 16 Dec dump, every product had P.V. `0.00`, and five active products had price `₱0.00` and stock `0`. Fix those before opening the shop.
- [x] Confirm the product description, image, category and pack size.

### 4.2 Repeat-purchase bonus card (Unilevel repeat-purchase bonus)

- [x] Choose **Bonus base**: **Auto** is normal (uses P.V. when it is above 0, otherwise the price), **Point value (P.V.)**, or **Retail price**.
- [x] Enter the rates for levels 1–10. Each rate is 0–100%; the ten levels may total at most 100%. **Load reference ladder** fills `5/5/5/3/3/2/2/2/1/1` (29%); use your approved rates.
- [x] Turn on **Pay this product's ladder** for a product that should earn. Leave it off for a non-earning product.
- [x] Save. The product list shows **Repeat bonus X%** when the switch is on.

Level 1 pays the buyer's direct sponsor. Levels 2–10 pay further uplines. The buyer's own purchase does not pay the buyer.

### 4.3 Product royalty card

- [x] Turn on **Count this product's sales toward Royalty** for a product whose sales should count toward the monthly Royalty volume.
- [x] Leave it off for a product that should not count.
- [x] Save. The product list shows a **Royalty** badge.

Royalty has no per-product ladder. It uses the global five-rank ladder. Only paid lines from products with this switch on count.

### 4.4 Product rules to remember

- Both switches are copied to each order line at checkout (`shop_order_items.unilevel_enabled`, `shop_order_items.royalty_enabled`). Changing a product switch later never changes an earlier order.
- Only **paid** lines count. A pending order counts for nothing.
- When the order is paid, the repeat-purchase bonus goes to each eligible upline's **withdrawable** wallet. This happens for e-wallet payment and for a manual payment that an admin verifies. There is no hold and no delivery wait.
- A paid order that includes a product with the repeat-purchase switch or the Royalty switch on **cannot be cancelled**. There is no reversal switch.
- Leave **Product binary points** off unless the plan uses it. The card is hidden while the global Product binary switch is off.

---

## 5. Set the global product-commission switches

Open **Admin → Settings → Commissions**. Each card saves on its own; use **Save settings** on each card.

### 5.1 Repeat-purchase bonus (`#settings-commissions-repeat`)

| Field | Action |
|---|---|
| Upline depth | Set the plan depth (1–10). Dumped value: `10`. |
| Monthly personal-purchase minimum | Set the approved value, for example `500.00`. Dumped value: `500.50`. |
| Require the monthly Active rule | On if the plan requires it. Dumped value: on. |
| Legacy release delay after delivery | Leave as is. Not used for new bonuses; old pending awards only. |
| Release legacy pending bonuses | Leave as is. Not used for new bonuses; old pending awards only. |
| Repeat-purchase bonus enabled | Turn on after the products and ladders are ready. |

- [x] Save the card.

What the rules mean:

- An upline is **Active** for month M when their own paid purchases of repeat-enabled products in month M−1 reach the **Monthly personal-purchase minimum**. Set the minimum to `0` to remove that requirement.
- Before the first month close, the system computes the previous month live. A member with no order history counts as Active.
- After the first close, every account gets an explicit Active or not-Active row for that month.
- New repeat-purchase awards credit the upline's **withdrawable** wallet **when the order is paid**. This happens for e-wallet payment and for a manual payment that an admin verifies. There is no delivery wait and no pending stage.
- New bonuses do not wait for a cron job. The release job is only for old pending awards.
- A skipped level pays nothing and keeps its level number (no compression).
- Both the global **Repeat-purchase bonus enabled** switch and the product's **Pay this product's ladder** switch must be on.

### 5.2 Royalty bonus (`#settings-commissions-royalty`)

- [x] Check the rank requirements, quotas and rates against the approved plan. Dumped defaults are in §1. Save only if you change a value.
- [x] Turn on **Enable the Royalty bonus**.
- [x] Turn on **Pay Royalty awards**.
- [x] Save the card.

Rules that matter:

- **Royalty is paid once per closed calendar month.** Nothing is paid at checkout.
- Only **Supervisor, Manager and Director** earn. Leader is a rank, not a paying rank.
- The monthly quota is **all-or-nothing**. A member below the quota earns ₱0 for that month, including the personal rate.
- Only paid lines from Royalty-enabled products count. Shipping and cancelled orders are excluded. The volume is the paid line totals.
- The ladder is snapshotted at the close. A later change applies from the next close, never to a closed month.
- If **Enable the Royalty bonus** is off when a month closes, that month is saved as **Skipped (stream off)** and can never be paid later. Turn it on before the close on 1 January 2027.
- If **Pay Royalty awards** is off at the close, the month is evaluated and stays pending. Turn payment on, then pay the pending month by hand.
- `royalty_ledger_since` is `2026-11-15 08:18:55`. The first payable month is **December 2026**. The settings form does not show this baseline. Leave it alone.

### 5.3 Shop (`#settings-shop`)

- [x] Turn on **The shop is open for orders** when the products are ready. The dumped value is off. Members cannot buy products while it is off.
- [x] Leave **Enable Cancel of Order** off. A paid order with a bonus product cannot be cancelled anyway.
- [x] Save the card.

### 5.4 Other switches to confirm

- [x] **Product binary** (`#settings-commissions-product-binary`): off unless the plan uses product binary pairs.
- [x] **Package binary** (`#settings-commissions-package-binary`): off unless the plan uses package binary pairs.
- [x] **Team Harvest** (`#settings-commissions-team-harvest`) and **General Harvest** (`#settings-commissions-general-harvest`): both were on in the 16 Dec dump. They are separate streams. Confirm this is intended; turn them off if they are not part of the launch.
- [x] Fill the real business values in **General**, **Receiving accounts**, **Payout methods**, **Payment windows**, **Fulfilment & invoices** and **Transfers**.

---

## 6. Month-close timing — do not press the button in December

The unilevel baseline is `2026-11-12 16:27:16`, and `unilevel_periods` is empty. The next unilevel close therefore closes **November 2026** first.

November had no repeat-enabled product sales (all switches were off). Its close writes `qualified = 0` for every existing account. That makes every existing member **not Active** for December. Repeat-purchase awards for the rest of December would then be skipped for existing uplines.

- [ ] **Do not press Run month close in December.**
- [ ] **Do not run `unilevel_month_close.php` by hand in December.**
- [ ] On **1 January 2027 at 00:15**, let the unilevel close run. It closes November and December in order. December's snapshot decides January's Active flags from December purchases.
- [ ] On **1 January 2027 at 00:30**, let the Royalty close run. It evaluates and pays **December 2026**, the first payable month.
- [ ] If cron is not available, press **Run month close** once on or after 1 January 2027. It runs the unilevel close first, then Royalty. Do not use the button as a test on live.
- [ ] Before 1 January, check the **Month close** card (`#settings-month-close`):
  - **Stream**: `On — may earn`
  - **Payouts**: `On — may pay`

A press is a real close. It writes real money, real audits and real log lines. A second press changes nothing because a closed month is never rewritten. If a Royalty payment stops at its batch limit, press again to resume.

Legacy note: `unilevel_hold_days` and `unilevel_release_enabled` apply only to old `pending` repeat-purchase awards. The dump has none. New repeat-purchase awards go to the **withdrawable** wallet at payment.

---

## 7. Scheduled jobs on Hostinger

Open **hPanel → Advanced → Cron Jobs**. The two monthly jobs are required for the product path. The other three jobs run the shop. Do not add the unilevel release job; see the note below.

### 7.1 URL cron (no SSH)

Add `CRON_KEY` to `system/app/config.local.php` first (§2). Replace `YOUR_KEY` with the real key.

```cron
*/15 * * * * curl -s "https://ecw.gawisherbal.com/system/cron/shop_expire.php?key=YOUR_KEY" > /dev/null
0 * * * * curl -s "https://ecw.gawisherbal.com/system/cron/order_autocomplete.php?key=YOUR_KEY" > /dev/null
5 0 * * * curl -s "https://ecw.gawisherbal.com/system/cron/reset_transfer_limits.php?key=YOUR_KEY" > /dev/null
15 0 1 * * curl -s "https://ecw.gawisherbal.com/system/cron/unilevel_month_close.php?key=YOUR_KEY" > /dev/null
30 0 1 * * curl -s "https://ecw.gawisherbal.com/system/cron/royalty_month_close.php?key=YOUR_KEY&max-batches=20" > /dev/null
```

### 7.2 Set each time in the hPanel dropdowns

The hPanel form has no free-text time field. Choose **Custom**, then set **Minute**, **Hour**, **Day**, **Month** and **Weekday** with the dropdowns. hPanel runs jobs in **UTC**. Manila time is UTC+8.

- [ ] Add the five jobs with these choices:

| Job | Minute | Hour | Day | Month | Weekday | Runs (Manila time) |
|---|---|---|---|---|---|---|
| `shop_expire.php` | Every 15 minutes (if listed). If not, pick `15` | Every hour | Every day | Every month | Every day | Every 15 minutes, or once per hour at :15 |
| `order_autocomplete.php` | `0` | Every hour | Every day | Every month | Every day | Every hour at :00 |
| `reset_transfer_limits.php` | `5` | `0` | Every day | Every month | Every day | 8:05 AM daily |
| `unilevel_month_close.php` | `15` | `0` | `1` | Every month | Every day | 8:15 AM on the 1st |
| `royalty_month_close.php` | `30` | `0` | `1` | Every month | Every day | 8:30 AM on the 1st |

- For **Hour**, do not pick **Every hour** for the last three jobs. Pick the number `0` (midnight UTC).
- For **Day**, pick the number `1` for the two month-close jobs.
- If **Minute** has no **Every 15 minutes**, pick `15` and **Every hour** for `shop_expire.php`. Its deadlines are in hours, so once per hour is enough.
- For the temporary `test_cron.php` test, pick **Every minute** for Minute and the every option for Hour, Day, Month and Weekday. Delete the job and the file after the test.

### 7.3 PHP CLI cron (with SSH)

Use the real server path in place of `/path/to/system`. CLI needs no key.

```cron
*/15 * * * * /usr/bin/php /path/to/system/bin/shop_expire.php --limit=200
0 * * * * /usr/bin/php /path/to/system/bin/order_autocomplete.php
5 0 * * * /usr/bin/php /path/to/system/bin/reset_transfer_limits.php
15 0 1 * * /usr/bin/php /path/to/system/bin/unilevel_month_close.php
30 0 1 * * /usr/bin/php /path/to/system/bin/royalty_month_close.php --max-batches=20
```

**Do not add `unilevel_release.php`.** New repeat-purchase bonuses go to the **withdrawable** wallet as soon as the order is paid. This happens for e-wallet payment and for a manual payment that an admin verifies. The release job only handles old `pending` awards written before the real-time change. The live database has none. It does no harm if added, but it is not needed for launch. The two monthly close jobs are the required jobs for product commissions.

### 7.4 Doctor checks and logs

Run the two doctors after adding the key:

```text
https://ecw.gawisherbal.com/system/cron/unilevel_month_close.php?key=YOUR_KEY&doctor=1
https://ecw.gawisherbal.com/system/cron/royalty_month_close.php?key=YOUR_KEY&doctor=1
```

With SSH:

```bash
php system/bin/unilevel_month_close.php --doctor
php system/bin/royalty_month_close.php --doctor
php system/bin/wallet_reconcile.php
```

Expected results before 1 January 2027:

- The unilevel doctor shows `2026-11` as a pending month. That is expected. Do not close it now.
- The Royalty doctor shows the baseline, first payable month `2026-12`, the tables, clocks at `+08:00`, writable storage and the key status. Both Royalty switches must read on.
- `wallet_reconcile.php` exits 0.
- Logs are written to `system/storage/logs/unilevel_month_close-YYYY-MM.log` and `system/storage/logs/royalty_month_close-YYYY-MM.log`. A scheduled run says `trigger=cli` or `trigger=http`; a button press says `trigger=admin`.

---

## 8. Final checks and first-close checklist

### Before 1 January 2027

- [ ] Security cleanup is done: `DB_RESET_ENABLED` is `false`; `install.php` and `reset.php` are deleted and return 404; `CRON_KEY` is set.
- [ ] Staff passwords are changed and test accounts are reviewed.
- [ ] Packages, package commissions and product ladders match the approved plan.
- [ ] Every selling product has a real price, P.V., stock, status Active and the correct two switches.
- [ ] Both global switches are on: **Repeat-purchase bonus enabled**, **Enable the Royalty bonus** and **Pay Royalty awards**.
- [ ] The shop is open when you are ready to sell.
- [ ] Both monthly cron jobs are saved.
- [ ] **Admin → Reports → Finance health** shows **All clear**.
- [ ] A test sale uses a small amount. A paid order with a repeat-purchase or Royalty product cannot be cancelled. Test only when you are ready for real money to move.
- [ ] After a paid test order, the order page shows **Credited** repeat-purchase rows (when the sponsor chain has an eligible upline), the Repeat-purchase ledger has the rows, and the upline's wallet shows the withdrawable credit.
- [ ] **Admin → Commissions → Royalty → current month (preview)** shows the December projection and writes nothing.

### On 1 January 2027, after the close

- [ ] **Admin → Commissions → Royalty → Operations** shows December 2026 as final with **Pending periods: None** and **Awaiting payment: None**.
- [ ] **Admin → Commissions → Repeat-purchase bonus** shows the closed month `2026-12` and its snapshot.
- [ ] **Admin → Reports → Finance health** is still **All clear**.
- [ ] `php bin/wallet_reconcile.php` exits 0 (if SSH is available).
- [ ] Check the month log lines in `system/storage/logs/` and confirm no `[ERROR]` or `[FAILED]`.

### Sign-off

| Check | Owner | Date |
|---|---|---|
| Security cleanup done | | |
| Package commissions checked | | |
| Product switches and ladders checked | | |
| Global switches on and shop opened | | |
| Cron jobs saved and doctors green | | |
| First close checked | | |
