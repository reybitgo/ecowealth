# Product commission remediation and royalty close runbook

**Status:** OPEN — do not sign off the product-commission path yet  
**Date:** 6–7 December 2026 (Asia/Manila; the application and database clocks are on 7 December)  
**Environment used for the evidence:** `ecowealth_sneat` (local development), app at `http://localhost/ecowealth/system/`  
**Scope:** repeat-purchase unilevel, product binary (Self Bonus and pairs), and the monthly Royalty bonus.

This is a working remediation document, not a phase sign-off. It records what already works, what must be fixed or configured, and how to exercise the monthly Royalty close without touching production or waiting for the calendar.

> **Successor execution runbook (7 December 2026):** [`product-path-closeout-runbook.md`](product-path-closeout-runbook.md) turns the remaining F2/F3 work into a signable schedule — the four-layer gate matrix, the catalogue decision sheet, the policy-faithful forced-month Royalty simulation (₱40,000.00 on the reference ladder), cleanup, and the evidence pack. This page remains the history and the original §6.4.B drill; its status stays **OPEN — do not sign off** until the successor's PP-01…PP-12 pass.

---

## 1. Verdict

The **peso calculations** on the product-purchase path are correct. Three product orders produced the expected repeat-purchase awards, Self Bonus, product-binary volume, and one pair. The wallet ledger reconciles.

The feature is **not ready to sign off** because:

1. **Product binary fails its integrity audit.** The product-order path writes volume and updates `left_points` / `right_points`, but does not maintain `left_credited` / `right_credited`. `bin/binary_audit.php` exits 1 with six INV-3 drifts. This is a code defect, even though the current award amounts are correct.
2. **No real catalogue product is configured to earn.** Only the QA fixture `QA Repeat Product` (`#2398`) has a P.V. and the two product switches. Every other product has P.V. 0, repeat-purchase off, product-binary off, and no unilevel ladder. Turning on the global settings does not make those products pay.
3. **Royalty is enabled but has not been exercised.** It is a monthly, rank-gated close, not an order event. The demo has no Supervisor-or-higher rank, and the current month cannot be closed. The settings are on, but there is no completed month and no qualifying rank. This is expected behaviour, not a royalty calculation bug.

The current settings after the investigation are listed in §2.3. No application source files were changed in that pass; the working tree was clean.

---

## 2. Evidence already collected

### 2.1 Product orders

Three real product orders were placed and paid by `DEMO_C` using `QA Repeat Product` (`#2398`: price ₱300, P.V. 250):

| Order | Qty | Total | Points | Side | Repeat-purchase stamp | Self Bonus | Pair |
|---|---:|---:|---:|---|---:|---:|---:|
| `EW26120700001` | 1 | ₱300.00 | 250 | Left | ₱37.50 | ₱12.50 | ₱0.00 |
| `EW26120700002` | 3 | ₱900.00 | 750 | Left | ₱112.50 | ₱37.50 | ₱0.00 |
| `EW26120700003` | 4 | ₱1,200.00 | 1,000 | Right | ₱150.00 | ₱50.00 | ₱100.00 |

What the rows show:

- **Repeat purchase:** 9 pending awards totaling **₱300.00** — `DEMO_B`, `DEMO_A`, and `DEMO_Sponsor` each ₱100.00. The company account produced 3 `skipped` awards totaling ₱60.00.
- **Product binary Self Bonus:** 3 pending awards totaling **₱100.00** (₱12.50 + ₱37.50 + ₱50.00).
- **Product binary pair:** after C reached 1,000 points on each side, **1 pair × ₱100.00** was created. C’s node has `pairs_paid = 1` and `points_matched = 2,000`; its current `left_points` / `right_points` are both 0 after the pair consumed the volume.
- **Pending, not paid:** repeated and binary rewards have a 7-day hold after delivery. Release dry runs showed 9 repeat awards / ₱300.00 and 4 binary awards / ₱200.00 pending, with **0 candidates** because the orders have not been delivered and the hold has not elapsed.
- **Wallets after the test:** `DEMO_C` ₱100.00, `DEMO_A` ₱650.00, `DEMO_B` ₱600.00, `DEMO_Sponsor` ₱1,682.00, `admin` ₱8.00 (the transfer fee). The pending awards are not wallet money yet.
- **Reconciliation:** `php bin/wallet_reconcile.php` exits 0 and reports that wallets, commissions, transfers, payouts, repeat-purchase, royalty, team harvest, general harvest, and product-binary awards reconcile.

### 2.2 The binary audit failure

`php bin/binary_audit.php --check` exited **1** with **6 drifts**:

| Node | Cached `left_credited` | Ledger target | Cached `right_credited` | Ledger target |
|---|---:|---:|---:|---:|
| `admin` (#1) | 0 | 2,000 | 0 | 0 |
| `DEMO_Sponsor` (#1404) | 0 | 0 | 0 | 2,000 |
| `DEMO_A` (#1405) | 0 | 0 | 0 | 2,000 |
| `DEMO_B` (#1406) | 0 | 0 | 0 | 2,000 |
| `DEMO_C` (#1407) | 0 | 1,000 | 0 | 1,000 |

The monetary awards, wallet balances, pair rows, and `wallet_reconcile` were already correct. The failure is specifically the lifetime-volume cache. See §4 for the cause and fix.

### 2.3 Current settings

Product streams:

| Setting | Value |
|---|---|
| `unilevel_enabled` | `1` |
| `unilevel_requires_active_upline` | `1` |
| `unilevel_active_threshold` | `500.50` |
| `unilevel_hold_days` | `7` |
| `unilevel_release_enabled` | `1` |
| `binary_enabled` | `1` |
| `binary_requires_active` | `1` |
| `binary_self_pct` | `5.000` |
| `binary_pair_points` | `1000` |
| `binary_pair_pct` | `10.000` |
| `binary_hold_days` | `7` |
| `binary_release_enabled` | `1` |
| `binary_daily_pair_cap` | `20` |

Royalty:

| Setting | Value |
|---|---|
| `royalty_enabled` | `1` |
| `royalty_pay_enabled` | `1` |
| `royalty_ledger_since` | `2026-11-15 08:18:55` → first payable `2026-12` |
| `royalty_leader_directs` | `10` |
| `royalty_supervisor_leaders` | `10` |
| `royalty_manager_supervisors` | `10` |
| `royalty_director_managers` | `10` |
| Supervisor quota / rates | ₱500,000 · 3% group / 5% personal |
| Manager quota / rates | ₱1,000,000 · 5% group / 10% personal |
| Director quota / rates | ₱5,000,000 · 10% group / 15% personal |

Royalty state at the time of writing:

- `royalty_month_close.php --doctor` is green: 16/16 settings present, ladder valid, tables present, clocks agree, Royalty reconcile clean.
- `royalty_periods = 0`, `royalty_awards = 0`, Royalty ledger rows = 0.
- The dry run reports **nothing to close**: the baseline is `2026-12` and the previous month is `2026-11`, so the baseline is after last month.
- `RoyaltyService::preview('2026-12')` returns `enabled = true`, `eligible = 0`, and rank counts `member = 5`, all paying ranks `0`. The stream is configured; there is simply no rank holder and no completed month.

### 2.4 Catalogue configuration

Only one product is configured:

| Product | P.V. | Repeat-purchase | Binary | Ladder |
|---|---:|---|---|---|
| `QA Repeat Product` (#2398) | 250.00 | on | on | 5/5/5/3/3/2/2/2/1/1 = 29% |

Every other product — Coffee, Immune Booster, Spirulina, Serpentina, Kojic Soap, Stone Buster, Colonics Session, QA Sample Product, EcoWealth Coffee, EcoWealth Immune Spice — has:

- `pv = 0.00`
- `unilevel_enabled = 0`
- `binary_enabled = 0`
- no `product_unilevel_levels` rows

A customer buying any of those products earns **nothing** from repeat-purchase or product binary, even though the global switches are on. Product 2398 is a QA fixture, not a real catalogue product.

---

## 3. Work order and owners

| ID | Work | Severity | Owner | Exit condition |
|---|---|---|---|---|
| **F1** | Fix the product-binary lifetime-volume cache and repair existing caches | Major / release blocker | Developer | `binary_audit --check` exits 0 after product orders and pairs |
| **F2** | Configure the real catalogue products for P.V., repeat-purchase, and product binary | Major / launch blocker | Business owner + admin | Every product intended to earn has a valid P.V., ladder, and switch; a test order produces the expected awards |
| **F3** | Decide Royalty policy, verify a completed-month close, and schedule the monthly job | Test/operations gap | Business owner + operator | A completed-month close is verified on a scratch schema; production baseline, ranks, switches, and cron are approved |

Do F1 first. F2 can be prepared in parallel, but retest it after F1. F3 does not require F1, but its production sign-off should happen after the other two are closed.

---

## 4. F1 — product-binary lifetime-volume cache

### 4.1 What is wrong

`BinaryService::onOrderPaid()` writes volume through `applyVolume()`. That method updates:

- `binary_nodes.left_points` / `right_points` (current side balances), and
- `binary_nodes.personal_points` for the buyer,

but it does **not** update:

- `binary_nodes.left_credited`
- `binary_nodes.right_credited`

The package-binary path does maintain them in `PackageBinaryService::onActivation()` (around lines 205–222), using the positive `own`/`team` volume rows. The product path is missing the equivalent step.

INV-3 in `BinaryService::audit()` defines:

```
left_credited  = Σ positive own/team volume on the left
right_credited = Σ positive own/team volume on the right
```

Pair-consumption rows are negative and `kind = 'pair'`; they must **not** reduce lifetime credited volume. `left_points` / `right_points` are the spendable side balances and are correctly reduced when a pair is consumed.

### 4.2 Code fix

In `BinaryService::onOrderPaid()`, after:

1. `applyVolume()` has written the own/team rows, and
2. the `settleNode()` loop has written any pair-consumption rows,

and before `stamp()`, synchronise the two cache columns for every node in `$ids` from the ledger. Use absolute values, in the existing transaction:

```sql
UPDATE binary_nodes n
JOIN (
    SELECT node_user_id,
           COALESCE(SUM(CASE
               WHEN side = 'left' AND kind IN ('own','team') AND points > 0
               THEN points ELSE 0 END), 0) AS left_credited,
           COALESCE(SUM(CASE
               WHEN side = 'right' AND kind IN ('own','team') AND points > 0
               THEN points ELSE 0 END), 0) AS right_credited
      FROM binary_volume
     WHERE node_user_id IN (?, ?, ...)
     GROUP BY node_user_id
) v ON v.node_user_id = n.user_id
SET n.left_credited  = v.left_credited,
    n.right_credited = v.right_credited,
    n.updated_at     = NOW()
WHERE n.user_id IN (?, ?, ...);
```

Implement it as a small private method, for example `syncCreditedCaches(array $ids, PDO $pdo)`, and call it from the product order path with the same `$ids` already used for the row locks. The absolute recompute is deliberate: it repairs a pre-existing drift as well as maintaining the value, and it is safe if the method is retried.

**Do not** add an unconditional increment inside `applyVolume()` itself. `applyVolume()` is shared with the package path, and `PackageBinaryService` already updates `left_credited` / `right_credited`; adding an increment there would double-count package volume. Either keep the sync in the order path only, or guard it by `source = 'order'` and use absolute values.

### 4.3 Repair existing data

The audit fix is cache-only. It never changes a volume row, award, wallet row, or order total.

```powershell
cd C:\laragon\www\ecowealth\system

# 1. Take a database backup first.
php bin\binary_audit.php --check
php bin\binary_audit.php --fix
php bin\binary_audit.php --check
php bin\wallet_reconcile.php
```

Expected:

- the first check reports the six drifts (or the current drift count);
- `--fix` reports the repaired cache rows;
- the second check exits **0** and reports no drift;
- `wallet_reconcile` still exits **0**.

Run `--fix` on each environment that already has product-binary volume. It is only a repair: if the code is not fixed first, the next product order will recreate the drift.

### 4.4 Regression tests

Add a product-stream regression case next to the existing binary audit/service coverage:

1. Create a product with `pv > 0`, `unilevel_enabled = 0`, `binary_enabled = 1`.
2. Place a paid order on the **left**; assert the buyer and every ancestor have `left_credited` equal to the positive volume, and `binary_audit --check` exits 0.
3. Place a second order on the same side; assert `left_credited` accumulates.
4. Place enough volume on the **right** to consume a pair; assert:
   - `left_points` / `right_points` fall to the post-pair balances,
   - `pairs_paid` and `points_matched` are correct,
   - `left_credited` / `right_credited` remain the **lifetime positive** totals,
   - `binary_audit --check` still exits 0.
5. Run `--fix` on a deliberately corrupted cache; assert it repairs the caches and leaves volume rows, award rows, and wallet balances untouched.

Useful focused groups:

```powershell
php tests\run.php BinaryAudit
php tests\run.php BinaryService
php tests\run.php AdminCommissionLive
```

Once F1 is deployed and the existing data is repaired, rerun the full suite and the product-order scenario in §2.1 on a scratch schema. Acceptance is `binary_audit --check` exit 0 with the lifetime values still correct after a pair.

---

## 5. F2 — configure the real catalogue products

### 5.1 What must be configured

For every product that should earn:

| Field | Where | Rule |
|---|---|---|
| Price | Admin → Products → edit → Pricing & stock | Required, greater than 0 |
| P.V. | Pricing & stock | Set a real business point value above 0 if the product earns binary points or uses a P.V. base |
| Repeat-purchase switch | Repeat-purchase bonus card | On only when the product should pay repeat-purchase |
| Bonus base | Repeat-purchase bonus card | `Auto` (P.V. when set, otherwise price), `P.V.`, or `Retail price` |
| Ten ladder rates | Repeat-purchase bonus card | Levels 1–10; 0–100 each; total at most 100%; at least one positive level when the switch is on |
| Product binary switch | Product binary card | On only when the product should place binary points; requires P.V. above 0 |
| Status | Details | `active` for a sellable product |

The global switches are necessary but not sufficient:

- `/admin/settings#settings-commissions-repeat` — global repeat-purchase switch, active-upline gate, monthly threshold, hold, release.
- `/admin/settings#settings-commissions-product-binary` — global product-binary switch, Self Bonus %, pair points and %, hold, release.

The product-level switches are what make an individual product earn. A product with `pv = 0` or a zero ladder pays nothing even when every global switch is on.

### 5.2 Configure each product

1. Sign in as an administrator.
2. Open **Admin → Products** (`/admin/products`).
3. Edit each product (`/admin/products/{id}/edit`).
4. In **Pricing & stock**, set the price and the real P.V.
5. In **Repeat-purchase bonus**:
   - turn the switch on;
   - choose the bonus base (normally **Auto**);
   - enter the ten rates supplied by the business;
   - save and confirm the ladder total is ≤ 100%.
6. In **Product binary**:
   - turn the switch on if the product should place binary points;
   - confirm the readout shows `P.V. × quantity` points per unit.
7. Save. The product’s badges should now show **Repeat bonus X%** and/or **Product binary N pts**.

Do **not** copy the QA ladder (5/5/5/3/3/2/2/2/1/1) to the catalogue without a business decision. The rates, P.V., and whether a product participates in binary are commercial settings.

### 5.3 Validation queries

Run these against the target environment:

```sql
-- All products, including their ladder totals.
SELECT p.id, p.name, p.price, p.pv,
       p.unilevel_enabled, p.unilevel_base, p.binary_enabled, p.status,
       COALESCE(SUM(l.percent), 0) AS ladder_total
  FROM products p
  LEFT JOIN product_unilevel_levels l ON l.product_id = p.id
 GROUP BY p.id, p.name, p.price, p.pv,
          p.unilevel_enabled, p.unilevel_base, p.binary_enabled, p.status
 ORDER BY p.id;

-- These must return no rows.
SELECT p.id, p.name
  FROM products p
  LEFT JOIN product_unilevel_levels l ON l.product_id = p.id
 GROUP BY p.id, p.name, p.unilevel_enabled, p.binary_enabled, p.pv
HAVING (p.unilevel_enabled = 1 AND COALESCE(SUM(l.percent), 0) = 0)
    OR (p.binary_enabled = 1 AND p.pv <= 0);

-- These must return no rows.
SELECT product_id, SUM(percent) AS total
  FROM product_unilevel_levels
 GROUP BY product_id
HAVING SUM(percent) > 100;
```

`QA Repeat Product` is expected to remain an isolated QA fixture. Do not treat it as evidence that the real catalogue is configured.

### 5.4 Verify a real product order

After configuring one product on a staging/scratch copy:

1. Place a paid order with a known quantity and side.
2. Read the order stamps:
   ```sql
   SELECT order_no, status, total, unilevel_total,
          binary_points, binary_self_total, binary_pair_total
     FROM shop_orders
    WHERE order_no = '<order>';
   ```
3. Read the repeat awards:
   ```sql
   SELECT u.username, a.level, a.rate_pct, a.amount, a.status
     FROM unilevel_awards a
     JOIN users u ON u.id = a.user_id
    WHERE a.order_id = <id>
    ORDER BY a.level;
   ```
4. Read the binary awards:
   ```sql
   SELECT u.username, a.kind, a.side, a.points, a.pair_count,
          a.amount, a.status
     FROM binary_awards a
     JOIN users u ON u.id = a.user_id
    WHERE a.order_id = <id>
    ORDER BY a.id;
   ```
5. Run the binary audit:
   ```powershell
   php bin\binary_audit.php --check
   ```
6. If the order is not delivered, the awards should be `pending` and the release dry run should show **0 candidates** until delivery plus the hold. Do not set `unilevel_hold_days` or `binary_hold_days` to 0 in production just to see a wallet credit; use a scratch schema for that drill.

### 5.5 Definition of done

- [ ] Business has supplied P.V. and ladder rates for every participating product.
- [ ] Every intended product has a valid P.V., ladder, and product switch.
- [ ] No active product has `binary_enabled = 1` with `pv = 0`.
- [ ] No enabled ladder is all-zero or over 100%.
- [ ] A test order on at least one real configured product creates the expected repeat and binary rows.
- [ ] `binary_audit --check` is clean after that order.

---

## 6. F3 — Royalty: what it is and how to test it

### 6.1 The calculation is monthly, not per order

Royalty is deliberately different from repeat-purchase and product binary:

- It is calculated once per **closed calendar month**.
- It pays only **Supervisor, Manager, and Director**; a Leader is a rank but not a paying rank.
- Rank is derived from the sponsor tree as of the period end:
  - Leader: configured number of direct members (currently 10).
  - Supervisor: Leader plus the configured number of downline Leaders (currently 10).
  - Manager: Supervisor plus downline Supervisors (currently 10).
  - Director: Manager plus downline Managers (currently 10).
- The award is:
  ```text
  group volume = own paid line totals + all member descendants' paid line totals
  personal volume = own paid line totals
  quota = the rank's monthly group-volume gate (all-or-nothing)
  amount = round_once(group% × group volume + personal% × personal volume)
  ```
- A month whose group volume is below the quota pays nothing for that rank.
- `royalty_ledger_since` controls the first payable month. The current value `2026-11-15 08:18:55` means the first payable month is `2026-12`; no earlier volume is paid.
- A month that has been evaluated or paid is final. There is no recalculation, void, or clawback. Do not close a real month just to test it.

### 6.2 Current state

- Royalty settings: `royalty_enabled = 1`, `royalty_pay_enabled = 1`.
- Doctor: green.
- Current month preview: `eligible = 0`, rank counts `member = 5`, all paying ranks 0.
- No royalty periods or awards exist.
- The close dry run says nothing is due because the baseline (`2026-12`) is after the previous month (`2026-11`).

So the absence of royalty earnings on the product test is **expected**:

1. the current month has not closed;
2. no demo member holds Supervisor or above;
3. even a rank holder would need the month-end close to be paid.

### 6.3 Production setup checklist

- [ ] Business approves the rank thresholds, quotas, and group/personal rates.
- [ ] Set the 16 `royalty_*` settings through **Admin → Settings → Commissions → Royalty bonus** (`/admin/settings#settings-commissions-royalty`).
- [ ] Decide `royalty_ledger_since`. Use the deployment date or the first day of the first month that should pay. Do not backdate unless the business explicitly wants historical volume paid.
- [ ] Ensure members can actually qualify for Supervisor and above; a demo with only Members will never pay royalty.
- [ ] Keep `royalty_pay_enabled = 1` only when payment is approved. Setting it to 0 evaluates the month but leaves awards pending.
- [ ] Schedule the monthly close on the 1st at 00:30 (Asia/Manila):
  ```cron
  30 0 1 * * /usr/bin/php /path/system/bin/royalty_month_close.php --max-batches=20
  ```
- [ ] Run `php bin/royalty_month_close.php --doctor` after go-live.
- [ ] Monitor the monthly log, `royalty_periods`, `royalty_awards`, and `wallet_reconcile`.

### 6.4 Test the close on a completed month (recommended)

**Never run this on production or on the development database if you care about the data.** A close is final and moves wallet money. Use a disposable scratch schema.

The repository’s pre-provisioned scratch schema is `ecowealth_sneat_tool_a_test`. The application user has `ALL` on it. Do not point `app/config.local.php` at it; use the `ECO_DB_NAME` environment variable for the CLI.

#### A. Quick automated proof

This runs the real close command against a disposable schema and asserts the dry run, evaluation, payment, catch-up, current/future refusal, lock, and log behaviour:

```powershell
cd C:\laragon\www\ecowealth\system
php tests\run.php RoyaltyCloseJob
```

Expected:

```text
Cases: 8   Passed: 8   Failed: 0
All good.
```

That is the fastest way to see that the monthly close works without any manual data setup.

#### B. Manual close with a known ₱40.00 award

This fixture creates three members, a Supervisor at the top, and one ₱500 paid order in the previous month. With the test thresholds (`leader = 1`, `supervisor = 1`, Manager/Director = 99) and the 3% / 5% Supervisor rates, the close must produce exactly **one ₱40.00 award**:

```text
Supervisor: group volume 500, personal volume 500,
            quota 500, 3% group + 5% personal = 15 + 25 = ₱40.00
```

**Step 1 — reset the scratch schema.**

Save this as `%TEMP%\royalty-reset.php` and run it from `system/`:

```php
<?php
declare(strict_types=1);

$appRoot = getcwd();
require $appRoot . '/app/config.php';

$db = 'ecowealth_sneat_tool_a_test';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=%s', DB_HOST, DB_PORT, DB_CHARSET),
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
     PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]
);
$pdo->exec("DROP DATABASE IF EXISTS `$db`");
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$db`");
$pdo->exec(file_get_contents($appRoot . '/database/schema.sql'));
$pdo->exec(file_get_contents($appRoot . '/database/seeds/001_settings.sql'));

if (!isset($argv[1])) {
    fwrite(STDERR, "Pass the fixture SQL path as the first argument.\n");
    exit(1);
}

$pdo->exec(file_get_contents($argv[1]));
echo "scratch ready: $db\n";
```

**Step 2 — save the fixture**, for example as `%TEMP%\royalty-fixture.sql`:

```sql
SET @period = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m');
SET @period_day = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01');
SET @period_start = CONCAT(@period_day, ' 00:00:00');
SET @period_mid = CONCAT(@period_day, ' 15:00:00');
SET @created = CONCAT(@period_day, ' 09:00:00');

UPDATE settings SET value = '1' WHERE key_name = 'royalty_enabled';
UPDATE settings SET value = '1' WHERE key_name = 'royalty_pay_enabled';
UPDATE settings SET value = '1' WHERE key_name = 'royalty_leader_directs';
UPDATE settings SET value = '1' WHERE key_name = 'royalty_supervisor_leaders';
UPDATE settings SET value = '99' WHERE key_name = 'royalty_manager_supervisors';
UPDATE settings SET value = '99' WHERE key_name = 'royalty_director_managers';
UPDATE settings SET value = '500' WHERE key_name = 'royalty_supervisor_quota';
UPDATE settings SET value = '999999999' WHERE key_name = 'royalty_manager_quota';
UPDATE settings SET value = '999999999' WHERE key_name = 'royalty_director_quota';
UPDATE settings SET value = '3.000' WHERE key_name = 'royalty_supervisor_group_pct';
UPDATE settings SET value = '5.000' WHERE key_name = 'royalty_supervisor_personal_pct';
UPDATE settings SET value = '0.000' WHERE key_name = 'royalty_manager_group_pct';
UPDATE settings SET value = '0.000' WHERE key_name = 'royalty_manager_personal_pct';
UPDATE settings SET value = '0.000' WHERE key_name = 'royalty_director_group_pct';
UPDATE settings SET value = '0.000' WHERE key_name = 'royalty_director_personal_pct';
UPDATE settings SET value = @period_start WHERE key_name = 'royalty_ledger_since';

INSERT INTO products (sku, name, slug, price, pv, stock)
VALUES ('QA-RTY-FIX', 'QA Royalty Fixture', 'qa-royalty-fixture', 1.00, 1.00, 100);
SET @product = LAST_INSERT_ID();

INSERT INTO users
  (username, email, password_hash, full_name, role, member_status, sponsor_id, is_active, created_at)
VALUES
  ('QA_RTY_SUP', 'qa_rty_sup@example.test', 'x', 'QA Royalty Supervisor', 'member', 'active', NULL, 1, @created);
SET @sup = LAST_INSERT_ID();

INSERT INTO users
  (username, email, password_hash, full_name, role, member_status, sponsor_id, is_active, created_at)
VALUES
  ('QA_RTY_LEADER', 'qa_rty_leader@example.test', 'x', 'QA Royalty Leader', 'member', 'active', @sup, 1, @created);
SET @leader = LAST_INSERT_ID();

INSERT INTO users
  (username, email, password_hash, full_name, role, member_status, sponsor_id, is_active, created_at)
VALUES
  ('QA_RTY_MEMBER', 'qa_rty_member@example.test', 'x', 'QA Royalty Member', 'member', 'active', @leader, 1, @created);

INSERT INTO shop_orders
  (order_no, user_id, status, payment_method, subtotal, total,
   billing_name, shipping_name, shipping_address, paid_at, terms_accepted_at)
VALUES
  ('EWQA-RTY-1', @sup, 'paid', 'ewallet', 500.00, 500.00,
   'QA Buyer', 'QA Buyer', 'QA Address', @period_mid, @period_mid);
SET @order = LAST_INSERT_ID();

INSERT INTO shop_order_items
  (order_id, product_id, product_name, quantity, unit_price, line_total, reservation_state)
VALUES
  (@order, @product, 'QA Royalty Fixture', 1, 500.00, 500.00, 'committed');

SELECT @period AS period, @period_start AS period_start, @period_mid AS order_paid_at;
```

Run the reset with the fixture:

```powershell
cd C:\laragon\www\ecowealth\system
php "$env:TEMP\royalty-reset.php" "$env:TEMP\royalty-fixture.sql"
```

**Step 3 — point every CLI command at the scratch schema** and calculate the period:

```powershell
$env:ECO_DB_NAME = 'ecowealth_sneat_tool_a_test'
$period = (Get-Date).AddMonths(-1).ToString('yyyy-MM')
```

**Step 4 — dry run (no period/award/wallet rows; the run log is still appended):**

```powershell
php bin\royalty_month_close.php --period=$period --dry-run --json
```

Expected values:

- `"award": 1`
- `"amount": 40`
- `"rank_counts": {"member": 1, "leader": 1, "supervisor": 1, "manager": 0, "director": 0}`
- `"awards"` contains `QA_RTY_SUP`, rank level 2, group volume `500.00`, personal volume `500.00`, quota `500.00`, amount `40.00`.
- `royalty_periods = 0` and `royalty_awards = 0` after the dry run.

**Step 5 — evaluate only (writes awards, no wallet money):**

```powershell
php bin\royalty_month_close.php --period=$period --evaluate-only
```

Expected:

```text
awards:    1 written · 0 skipped
paid:      0 award(s) · ₱0.00
```

Check:

```sql
SELECT period, status, award_count, paid_count, award_total, paid_total
  FROM royalty_periods;
-- 2026-11, evaluated, 1, 0, 40.00, 0.00

SELECT u.username, a.rank_level, a.group_volume, a.personal_volume,
       a.quota, a.group_pct, a.personal_pct, a.amount, a.status
  FROM royalty_awards a
  JOIN users u ON u.id = a.user_id;
-- QA_RTY_SUP, 2, 500.00, 500.00, 500.00, 3.000, 5.000, 40.00, pending
```

The wallet must still show `withdrawable_balance = 0.00`.

**Step 6 — pay only (the only step that moves money):**

```powershell
php bin\royalty_month_close.php --period=$period --pay-only
```

Expected:

```text
paid:      1 award(s) · ₱40.00
```

Check the header, ledger, and wallet:

```sql
SELECT period, status, paid_count, paid_total FROM royalty_periods;
-- paid, 1, 40.00

SELECT l.id, u.username, l.amount, l.ref_type, l.ref_id, l.note
  FROM ewallet_ledger l
  JOIN users u ON u.id = l.user_id
 WHERE l.ref_type = 'royalty';
-- QA_RTY_SUP, 40.00, ref_id = the award id,
-- Royalty bonus — 2026-11 — Supervisor

SELECT username, withdrawable_balance FROM users
 WHERE username = 'QA_RTY_SUP';
-- 40.00
```

**Step 7 — verify immutability and reconciliation:**

```powershell
php bin\royalty_month_close.php --period=$period --pay-only
# exit 1: --pay-only needs an evaluated month; <period> is paid

php bin\royalty_month_close.php --period=$period
# exit 0: already final (Paid) — a closed month is never rewritten

php bin\wallet_reconcile.php
# exit 0; wallets, commissions, ... and royalty awards reconcile
```

**Step 8 — clean up.** Drop or rebuild the scratch schema. Do not leave `QA_RTY_*` rows in the development database; they only exist in `ecowealth_sneat_tool_a_test` in this procedure.

### 6.5 “Force” the current month?

There is no supported `--force-current` switch. Do not change the system clock and do not insert a current-month `royalty_periods` row to bypass the guard:

- The close intentionally refuses the current and future months.
- A closed month is final and cannot be undone.
- Changing the clock can make orders fall outside their real volume window and corrupt rank cutoffs.

Use one of these instead:

1. **Preview the open month read-only** (no close):
   ```powershell
   php -r 'require "app/config.php"; require "app/helpers.php"; require "app/autoload.php"; require "app/database.php"; $p = RoyaltyPeriod::periodOf(); $r = (new RoyaltyService())->preview($p); echo json_encode(["period" => $r["period"], "enabled" => $r["enabled"], "eligible" => $r["eligible"], "rank_counts" => $r["rank_counts"], "award_total" => $r["award_total"]], JSON_PRETTY_PRINT) . PHP_EOL;'
   ```
   This shows “if this month closed now”, but writes nothing. On the current demo it returns `eligible = 0` because there is no qualifying rank.

2. **Close a completed month on a scratch schema** using §6.4. This is the correct way to prove the close end to end.

3. If the business wants a current-month demonstration, wait until the month ends or use a completed-month fixture and label it as a fixture. Do not “make” the current month final in the live database.

### 6.6 Definition of done

- [ ] Royalty policy (thresholds, quotas, rates, baseline) is approved.
- [ ] At least one test member can reach Supervisor and meet the quota in the fixture.
- [ ] The completed-month close passes dry run, evaluate-only, pay-only, replay refusal, and `wallet_reconcile` on scratch.
- [ ] Production has no unintended closed month; the first payable month matches the approved baseline.
- [ ] The monthly cron and the doctor are scheduled and monitored.
- [ ] The team understands that Royalty is not paid on each product order.

---

## 7. Final sign-off sequence

After F1 and F2 are deployed:

1. Repair and audit product-binary caches:
   ```powershell
   php bin\binary_audit.php --fix
   php bin\binary_audit.php --check
   ```
2. Place one paid order on a **real configured product** and verify the order stamps, repeat awards, binary awards, and pair (if both legs are available).
3. Run:
   ```powershell
   php bin\wallet_reconcile.php
   php bin\binary_audit.php --check
   php tests\run.php
   ```
4. Run the Royalty fixture from §6.4 (or `php tests\run.php RoyaltyCloseJob`) and archive its JSON/SQL output under `docs/qa/evidence/`.
5. Run `php bin\royalty_month_close.php --doctor` against the real environment (read-only) and confirm it is green.
6. Record the final numbers in the QA evidence and only then mark the product-commission path signed.

**Do not sign off on the strength of the current dev data alone.** The current orders prove the formulas; they do not prove the catalogue is configured or that the binary audit is clean.

---

## 8. Quick reference

| Purpose | Command |
|---|---|
| Product binary audit | `php bin\binary_audit.php --check` |
| Repair caches only | `php bin\binary_audit.php --fix` |
| Royalty environment check | `php bin\royalty_month_close.php --doctor` |
| Royalty dry run | `php bin\royalty_month_close.php --period=<completed-month> --dry-run --json` |
| Royalty evaluate only | `php bin\royalty_month_close.php --period=<completed-month> --evaluate-only` |
| Royalty pay only | `php bin\royalty_month_close.php --period=<completed-month> --pay-only` |
| Royalty focused tests | `php tests\run.php RoyaltyCloseJob` |
| Wallet reconciliation | `php bin\wallet_reconcile.php` |
| Product catalogue audit | `SELECT ... FROM products LEFT JOIN product_unilevel_levels ...` (§5.3) |

**Golden rule:** test money on scratch, configure products with business-approved values, and treat a closed Royalty month as immutable.
