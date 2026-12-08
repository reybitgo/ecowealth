# Product path closeout runbook — F2 catalogue, F3 Royalty, and the forced-month simulation

**Status:** **OPEN** — F2 is closed (8 December 2026); PP-12/PP-13 remain blocked on target-host access and the first live close.
**Date:** 8 December 2026 (Asia/Manila)
**Branch:** `p27-sweep` at `054940c` (this runbook); the F1 code fix is `95b1faf`
**Scope:** the product-purchase path — repeat-purchase (unilevel), Product binary (Self Bonus and pairs), the monthly Royalty close, release/escrow, and the configuration and cleanup around them.
**Companions:**

- [`phase-25-product-commissions.md`](phase-25-product-commissions.md) — the 24-check browser walkthrough.
- [`phase-25-run-report.md`](phase-25-run-report.md) — the 30/30 run on a manually configured catalogue.
- [`product-commission-remediation.md`](product-commission-remediation.md) — the F1/F2/F3 history and the original Royalty drill.
- [`product-commission-closeout.md`](product-commission-closeout.md) — what was mechanically proven before this pass.
- [`phase-24-package-commissions.md`](phase-24-package-commissions.md) — the package path this document mirrors.

This runbook does not replace the 24 browser checks. It supplies the missing preconditions that make those checks meaningful: the real catalogue decisions, the gate matrix, the event-time rules, the Royalty policy proof, and a cleanup path that does not fail on a foreign key.

---

## 1. What “clear the product path” means

The package path is clear because its decisions are concrete: a package has a price, a direct bonus, an indirect ladder, and binary points; QA24-08 sets them before the first activation. The product path has the same shape but two missing pieces:

1. **F2 — nobody has decided which real products earn, at what P.V., with which ten-level ladder, and whether each product places binary points.** The **seeded** catalogue is deliberately inert: every seeded product has `pv = 0`, both product switches off, and no ladder. Turning on the global switches does not change that. On the dev copy, 10 of 11 products are still in that state; the eleventh is **`#2398`, the QA fixture behind the drill transcripts** (P.V. 250, `5/5/5/3/3/2/2/2/1/1`, both switches on). It is drill residue, not a launch decision — do not count it as F2.

> **Update 8 December 2026:** F2 is applied. The practical profile is Coffee and Immune earning (different ladders/binary decisions), the other launch products explicitly non-earning, and the QA fixture rows hidden. See §4.1a and `evidence/product-commission/f2-practical-profile.txt`. The paragraph above is the historical state before that decision.
2. **F3 — the Royalty policy has not been approved, and the close has not been run against the approved policy on a disposable copy.** The engine has been proven with a lowered test ladder (₱500 volume; ₱40.00; rank counts member 1 / leader 1 / supervisor 1). This pass adds a policy-faithful simulation on a completed month, using the reference 10/10/10/10 ladder and a ₱500,000 self-purchase, which pays exactly **₱40,000.00**.

The **code** is broadly wired. The **commercial configuration, the production deploy, and the sign-off evidence** are not. “Clear once and for all” means every item below has a named owner, a recorded value, a reproducible transcript, and a pass/fail result — not another exploratory test.

### 1.1 Definition of done

| ID | Item | Owner | Pass condition |
|---|---|---|---|
| **PP-01** | F1 production audit | Developer / operator | `binary_audit --check` exits 0 on the target after the deploy and after one configured product order with a pair |
| **PP-02** | F2 catalogue decisions | Business owner | Every participating product has a signed P.V., base, ladder, binary decision, and status |
| **PP-03** | F2 configuration applied | Admin | Validation queries return no violations; settings and catalogue snapshots are saved |
| **PP-04** | Product-order drill | QA | Stamps, repeat awards, Self Bonus, volume and pairs equal the worksheet to the centavo |
| **PP-05** | Release drill | QA | Pending before delivery/hold; released exactly once after; wallet and ledger agree |
| **PP-06** | Negative/timing drill | QA | A stream switched off at the event stamps zero; re-enabling later pays nothing old |
| **PP-07** | F3 policy approved | Business owner | The 16 Royalty keys and the monthly schedule are signed |
| **PP-08** | Royalty policy simulation | QA / operator | A completed month closes under the approved ladder and pays the calculated amount exactly once |
| **PP-09** | Current-month preview | QA | `preview(current)` computes the same arithmetic and writes no period, award or ledger row |
| **PP-10** | Cleanup and reconcile | QA | QA data removed without FK 1451; reset verifier, `wallet_reconcile`, `binary_audit`, Royalty doctor all clean |
| **PP-11** | Evidence pack | QA | Transcripts, CSVs, screenshots and signatures are indexed under `docs/qa/evidence/product-commission/` |
| **PP-12** | Production deploy | Developer / operator | The branch is deployed to the target host; `binary_audit --check` and `wallet_reconcile` exit 0 there |
| **PP-13** | First live Royalty close | Operator / QA | The first completed month at or after `royalty_ledger_since` closes on the target; awards equal the approved ladder; `--doctor` green the next morning; reconcile exits 0 |
| **PP-14** | Status flip | Owner | This document, the remediation doc and the QA index say CLOSED; stale test counts are corrected |

**Do not mark PP-14 done because the code is green.** It is done only when PP-01 through PP-13 are signed. PP-12 and PP-13 are post-deploy gates: on a workstation with no host access they stay BLOCKED, and the status stays OPEN.

**Status on 8 December 2026:** PP-02/PP-03 (F2) are closed by §4.1a. PP-01/PP-12/PP-13 remain BLOCKED on target-host access; PP-13 is additionally calendar-gated to the first completed month at or after the baseline (December 2026 closes on 1 January 2027). Do not sign “income is live” before PP-13.

---

## 2. The configuration truth table

There are four layers, not one. A global switch is necessary but never sufficient. The per-record layer, the amount layer, and the recipient/timing layer each have their own gate.

| Stream | Global gate | Per-record gate | Amount basis | Recipient / timing |
|---|---|---|---|---|
| **Package direct** | `commission_direct_enabled` (default `1`) | package `direct_referral_bonus > 0` | package bonus | active recipient with a package under `commission_requires_active_sponsor=1`; immediate |
| **Package indirect** | `commission_indirect_enabled` (`1`) + `commission_indirect_max_levels` (`10`) | package `indirect_enabled=1` + `package_levels` rows | level percentages | active recipient with a package; immediate |
| **Package binary** | `package_binary_enabled` (`0`) + `package_binary_requires_package` (`1`) | package `binary_enabled=1` and `binary_points>0` | package points / pairs | active recipient with a package; **immediate**, `hold_days=0` |
| **Product unilevel** | `unilevel_enabled` (`0`) + `unilevel_max_levels` (`10`) | product `unilevel_enabled=1` + ten ladder rows | line base (`auto` = P.V. if > 0, else price) × rate | buyer’s sponsor chain; active gate; company skipped; **pending** until delivery + `unilevel_hold_days` |
| **Product binary** | `binary_enabled` (`0`) | product `binary_enabled=1` and `pv>0` | `round(P.V.) × quantity` points; Self Bonus %; pair points/% | buyer + binary uplines; active/placement gate; company skipped; **pending** until delivery + `binary_hold_days` |
| **Royalty** | `royalty_enabled` (`0`) + `royalty_pay_enabled` (`1`) | rank + quota + group/personal rates + `royalty_ledger_since` | group volume and personal volume for a closed month | Supervisor/Manager/Director only; monthly close; closed month final |
| **Team Harvest** | `team_harvest_enabled` (`0`) | queue seeded + baseline | flat level amount | activation/queue event; immediate |
| **General Harvest** | `general_harvest_enabled` (`0`) | board armed at `baseline_n` | flat level amount | activation/queue event; immediate |

The corrections that matter most:

- **Package indirect is not `unilevel_enabled`.** It uses `commission_indirect_enabled` + `commission_indirect_max_levels` + the package’s own indirect flag and `package_levels`. The product repeat-purchase stream uses `unilevel_enabled` + `unilevel_max_levels` + the product ladder. Do not merge them in one row.
- **Package binary is not `binary_enabled`.** It uses `package_binary_enabled` + the package’s `binary_enabled` / `binary_points`. Product binary uses `binary_enabled` + the product’s `binary_enabled` / P.V.
- **A switch is not an event.** The product order and the package activation stamp their decisions at the event. If a stream is off, the event is stamped “processed, zero”. Turning it on later does not reopen old events.
- **Release is separate from earning.** Product unilevel and Product binary awards are `pending` with a hold. Delivery plus the hold, then `bin/unilevel_release.php`, moves the money. Package commissions and package binary are immediate; Harvest awards are immediate. Do not apply one timing expectation to all streams.

### 2.1 Fresh-install defaults (authoritative)

A fresh QA copy is intentionally inert. These are the seed values; the dev database may differ after investigation work.

| Key | Fresh seed | QA drill value | Note |
|---|---:|---:|---|
| `unilevel_enabled` | `0` | `1` | product repeat-purchase master |
| `unilevel_max_levels` | `10` | `10` | product ladder depth |
| `unilevel_requires_active_upline` | `1` | `1` | monthly Active gate |
| `unilevel_active_threshold` | `500` | `500` | the dev copy may show `500.50` from earlier work |
| `unilevel_hold_days` | `7` | `7` (or `0` on scratch) | never set `0` in production just to see a credit |
| `unilevel_release_enabled` | `1` | `1` | release switch |
| `binary_enabled` | `0` | `1` | product binary master |
| `binary_self_pct` | `5.000` | `5.000` | Self Bonus |
| `binary_pair_points` | `1000` | `1000` | points per pair |
| `binary_pair_pct` | `10.000` | `10.000` | pair value |
| `binary_daily_pair_cap` | `20` | `20` | per recipient per day |
| `binary_requires_active` | `1` | `1` | monthly Active gate |
| `binary_hold_days` | `7` | `7` (or `0` on scratch) | release delay |
| `binary_release_enabled` | `1` | `1` | release switch |
| `royalty_enabled` | `0` | `1` | monthly stream |
| `royalty_pay_enabled` | `1` | `1` | set `0` to evaluate without paying |
| `royalty_ledger_since` | install time | period start on scratch | first payable month; no backdating without approval |
| `shop_cancel_enabled` | `0` | `1` only for cancellation QA | ships off |
| `package_binary_enabled` | `0` | separate package test | does **not** affect product binary |
| `commission_direct_enabled` | `1` | package test only | product path does not use it |
| `commission_indirect_enabled` | `1` | package test only | product path does not use it |

**Never infer the QA baseline from the current dev database.** It may carry investigation settings. Use the seed values, then apply the approved drill values explicitly.

### 2.2 Recipient eligibility is not the same across streams

- **Package direct/indirect/binary:** with `commission_requires_active_sponsor=1`, the recipient must be active **and hold a package**. A standard/no-package sponsor is skipped. The Phase 24 run shows `NoPkg_Sponsor` ₱500 skipped.
- **Product unilevel:** the buyer’s sponsor chain; recipients must be active; when `unilevel_requires_active_upline=1`, the recipient must satisfy the monthly Active gate. A package is **not** required.
- **Product binary:** the buyer and binary uplines; `binary_requires_active=1` applies; a package is **not** required.
- **Royalty:** only Supervisor, Manager and Director; rank is derived from the sponsor tree; the account must be active; the group quota is all-or-nothing.
- **Company account:** never paid on any stream.

Build separate trees. Do not reuse one standard-account tree for package commissions.

---

## 3. Preflight

### 3.1 Use a schema the test harness does not own

The test suite reserves **`ecowealth_sneat_tool_a_test`** and **`ecowealth_sneat_tool_b_test`**. `test_scratch_database('tool_a')` **drops and recreates** `ecowealth_sneat_tool_a_test`; `tool_b` does the same. The original remediation runbook told the reader to use `tool_a` for the manual Royalty drill. That is a collision: running `php tests\run.php RoyaltyCloseJob` after the drill wipes the evidence schema. Use a dedicated manual schema instead:

```text
ecowealth_sneat_qa_product_path
```

The app user `ecowealth` holds global `CREATE` (so it can create the schema and its tables) but not the DML rights — `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `ALTER`, `INDEX`, `DROP`, `REFERENCES` — on a schema it has not been granted. Create the schema and grant it once (phpMyAdmin as root, or the MySQL root account):

```sql
CREATE DATABASE IF NOT EXISTS ecowealth_sneat_qa_product_path
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON ecowealth_sneat_qa_product_path.*
  TO 'ecowealth'@'127.0.0.1';

FLUSH PRIVILEGES;
```

On the machine this runbook was written on, `ecowealth_sneat_qa_product_path` already exists with that grant: the step is already done, and re-running the `GRANT` is harmless.

Do **not** point `app/config.local.php` at this schema. Use `ECO_DB_NAME` for one-off CLI commands; it wins over `DB_NAME` in `app/config.php`.

```powershell
cd C:\laragon\www\ecowealth\system
$env:ECO_DB_NAME = 'ecowealth_sneat_qa_product_path'
```

### 3.2 Snapshot before you change anything

1. Back up the target schema (phpMyAdmin export or `mysqldump`).
2. Record the code and environment:

   ```powershell
   git rev-parse --short HEAD
   php -v
   php -r "echo PHP_VERSION, PHP_EOL;"
   ```

3. Capture the settings that matter:

   ```sql
   SELECT key_name, value
     FROM settings
    WHERE key_name IN (
      'commission_direct_enabled','commission_indirect_enabled','commission_indirect_max_levels',
      'commission_requires_active_sponsor','unilevel_enabled','unilevel_max_levels',
      'unilevel_requires_active_upline','unilevel_active_threshold','unilevel_hold_days',
      'unilevel_release_enabled','binary_enabled','binary_self_pct','binary_pair_points',
      'binary_pair_pct','binary_daily_pair_cap','binary_requires_active','binary_hold_days',
      'binary_release_enabled','royalty_enabled','royalty_pay_enabled','royalty_ledger_since',
      'royalty_leader_directs','royalty_supervisor_leaders','royalty_manager_supervisors',
      'royalty_director_managers','royalty_supervisor_quota','royalty_manager_quota',
      'royalty_director_quota','royalty_supervisor_group_pct','royalty_supervisor_personal_pct',
      'royalty_manager_group_pct','royalty_manager_personal_pct','royalty_director_group_pct',
      'royalty_director_personal_pct','shop_cancel_enabled','package_binary_enabled'
    )
    ORDER BY key_name;
   ```

4. Capture the catalogue (the same query is in §4.4).
5. Run the three health checks and save the output:

   ```powershell
   php bin\wallet_reconcile.php
   php bin\binary_audit.php --check
   php bin\royalty_month_close.php --doctor
   ```

6. Run the full suite **once, sequentially**. Do not run test groups in parallel: the bootstrap recreates `ecowealth_sneat_test`, and concurrent groups collide with `CREATE DATABASE` errors.

   ```powershell
   php tests\run.php
   ```

   On this copy the full suite is **1,958 / 1,958, exit 0** at `8da0769` (8 December 2026), the same total recorded at `5d424bc` on 7 December 2026. The `1,336` and `1,392` figures are historical. Record the actual total on the QA machine; do not inherit any number.

### 3.3 Install-path traps

- `php bin/db_install.php` seeds and arms the Harvest queue/board; importing `database/install.sql` directly may leave the board unarmed. For the product path this is not needed, but if the same copy also runs Harvest checks, use the installer or run `bin/harvest_queue_seed.php` / the go-live card.
- A fresh installer refuses the published default admin password. Every QA schema needs its own admin password.
- Registration signs the browser in as the new member. Registering the next account in the same window fails binary placement with “That upline is outside your subtree.” Use a fresh incognito window per signup.

---

## 4. F2 — the real catalogue

### 4.1 The decision sheet the business owner must sign

Fill one row per sellable product. “No” is a valid decision; an unsigned row is not.

| SKU | Product | Price | P.V. | Base (`auto`/`pv`/`price`) | Repeat on? | Ladder 1→10 | Total | Binary on? | Points/unit | Status | Owner |
|---|---|---:|---:|---|---|---|---:|---|---:|---|---|
| `EX-001` | **EXAMPLE ONLY — not a decision** | 1,000.00 | 800.00 | `auto` | yes | 5/5/5/3/3/2/2/2/1/1 | 29% | yes | 800 | active | — |
|  |  |  |  |  |  |  |  |  |  |  |  |
|  |  |  |  |  |  |  |  |  |  |  |  |

Rules the form enforces:

- `price > 0`; `P.V.` is `0–1,000,000` with two decimals.
- `base = pv` requires `P.V. > 0`; `auto` uses P.V. when it is above 0, otherwise the price.
- Each of the ten rates is `0–100`, up to three decimals; the ten may total **at most 100%**; a switched-on product must have at least one positive rate.
- `binary_enabled = 1` requires `P.V. > 0`; points per unit are `round(P.V.)`, so a fractional P.V. is rounded to an integer point value.
- `status = active` for a sellable product.
- A product with `P.V. = 0` and both switches off is a valid “does not earn” decision. Say so explicitly.

**Do not copy the QA ladder (5/5/5/3/3/2/2/2/1/1) into the real catalogue without a business decision.** It is a reference preset, not an approved rate card.

### 4.2 Approval

Record the approver, date and version on the decision sheet. If no real product is approved to earn, **stop**: the product path cannot be signed off. A QA fixture is not launch evidence, and a launch with an inert catalogue will pay nothing.

### 4.1a Applied decision — practical profile (8 December 2026)

On the owner’s direction to use the practical settings, the following profile was applied to the live
development catalogue. Version: `f2-practical-2026-12-08`.

| SKU | Product | Price | P.V. | Base | Repeat on? | Ladder 1→10 | Total | Binary on? | Status |
|---|---|---:|---:|---|---|---|---:|---|---|
| `EW-COFFEE` | Coffee | 300.00 | 200.00 | `pv` | yes | 10/5/4/3/2/2/1/1/1/1 | 30% | yes | active |
| `EW-IMMUNE` | Immune Booster | 500.00 | 400.00 | `pv` | yes | 8/4/4/3/2/1/1/0/0/0 | 23% | no | active |
| `EW-SPIRULINA` | Spirulina | 400.00 | 0.00 | `auto` | no | — | 0% | no | active — does not earn |
| `EW-SERPENTINA` | Serpentina | 400.00 | 0.00 | `auto` | no | — | 0% | no | active — does not earn |
| `EW-KOJIC` | Kojic Soap | 120.00 | 0.00 | `auto` | no | — | 0% | no | active — does not earn |
| `EW-STONE` | Stone Buster | 600.00 | 0.00 | `auto` | no | — | 0% | no | active — does not earn |
| `EW-COLONICS` | Colonics Session | 1,500.00 | 0.00 | `auto` | no | — | 0% | no | active — does not earn |
| `QA-SAMPLE-01` | QA Sample Product | 149.00 | 0.00 | `auto` | no | — | 0% | no | inactive — QA, not launch |
| `QA8-COFFEE` | EcoWealth Coffee | 300.00 | 0.00 | `auto` | no | — | 0% | no | inactive — QA, not launch |
| `QA8-SPICE` | EcoWealth Immune Spice | 450.00 | 0.00 | `auto` | no | — | 0% | no | inactive — QA, not launch |
| `QA-REPEAT-01` | QA Repeat Product | 300.00 | 0.00 | `auto` | no | — | 0% | no | inactive — QA fixture residue |

Applied through `Product::save()` / `ProductUnilevel::save()` (validation and audit included) by
[`evidence/product-commission/run/apply-f2-practical-profile.php`](evidence/product-commission/run/apply-f2-practical-profile.php).
The three validation queries in §4.4 returned **0 rows**; before/after catalogue CSVs are in
`evidence/product-commission/f2-20261208/`, and the transcript is
[`f2-practical-profile.txt`](evidence/product-commission/f2-practical-profile.txt). Audit rows
`product.unilevel.update` / `product.binary.update` were written for the changed products.

This is the practical launch decision, not a placeholder. Changing a P.V., ladder, binary switch or
status later is a new F2 decision and must be recorded as a new version.

### 4.3 Apply it in the admin

Configure the products **before** turning on the global switches and before triggering any paid order or activation.

1. **Admin → Products** (`/admin/products`) → edit each product.
2. **Pricing & stock**: price, P.V., stock.
3. **Unilevel repeat-purchase bonus**:
   - switch **Pay this product’s ladder** on/off;
   - choose the bonus base (`Auto` is the normal choice);
   - enter levels 1–10;
   - save; confirm the badge says **Repeat bonus X%** and the total is ≤ 100%.
4. **Product binary points**:
   - switch **Pay product binary points** on/off;
   - confirm the readout shows `P.V. × quantity` points per unit;
   - save; confirm the badge says **Product binary N pts** or the readiness panel shows 0 products with binary on and no points.
5. **Details**: status `active`.
6. Global switches:
   - `/admin/settings#settings-commissions-repeat` — `unilevel_enabled`, depth, Active gate, threshold, hold, release.
   - `/admin/settings#settings-commissions-product-binary` — `binary_enabled`, Self %, pair points/%, daily cap, Active gate, hold, release.
7. Save and reload each card. A successful save is audited; a refused ladder leaves the product untouched.
8. Re-run the validation queries (§4.4) and save the “after” snapshots.

Changing a product after orders exist does **not** change those orders. The order stamps its base, points and rates at payment. Future orders use the new configuration; old orders stay as stamped.

### 4.4 Validation queries

Run against the target schema. The first query is the catalogue inventory; the next three must return **no rows**.

```sql
-- 1. Catalogue inventory and ladder totals.
SELECT p.id, p.name, p.price, p.pv,
       p.unilevel_enabled, p.unilevel_base, p.binary_enabled, p.status,
       COALESCE(SUM(l.percent), 0) AS ladder_total
  FROM products p
  LEFT JOIN product_unilevel_levels l ON l.product_id = p.id
 GROUP BY p.id, p.name, p.price, p.pv,
          p.unilevel_enabled, p.unilevel_base, p.binary_enabled, p.status
 ORDER BY p.id;

-- 2. A switched-on ladder with no positive rate.
SELECT p.id, p.name
  FROM products p
  LEFT JOIN product_unilevel_levels l ON l.product_id = p.id
 GROUP BY p.id, p.name, p.unilevel_enabled
HAVING p.unilevel_enabled = 1 AND COALESCE(SUM(l.percent), 0) = 0;

-- 3. Binary on with no P.V.
SELECT p.id, p.name
  FROM products p
 WHERE p.binary_enabled = 1 AND p.pv <= 0;

-- 4. A ladder over 100%, or a P.V. base with no P.V.
SELECT p.id, p.name, p.unilevel_base, p.pv,
       COALESCE(SUM(l.percent), 0) AS ladder_total
  FROM products p
  LEFT JOIN product_unilevel_levels l ON l.product_id = p.id
 GROUP BY p.id, p.name, p.unilevel_base, p.pv
HAVING COALESCE(SUM(l.percent), 0) > 100
    OR (p.unilevel_base = 'pv' AND p.pv <= 0);
```

The **Product binary readiness** panel on `/admin/settings#settings-commissions-product-binary` must show **0** products with binary on and no points. The product list filters `?binary=on` and `?unilevel=on` are quick cross-checks.

### 4.5 The product-order drill

Use [`phase-25-product-commissions.md`](phase-25-product-commissions.md) for the browser steps. Add this worksheet so the expected amounts are not copied from a previous run.

For each line:

```text
base        = auto ? (pv > 0 ? pv : price) : (base == pv ? pv : price)
base_total  = round(base × quantity, 2)
unit_points = round(pv)                  # integer
points      = unit_points × quantity
unilevel_i  = round(base_total × rate_i / 100, 2)   # one rounding per level
self        = round(points × binary_self_pct / 100, 2)
pair_value  = round(binary_pair_points × binary_pair_pct / 100, 2)
pairs       = min(floor(left_points / pair_points), floor(right_points / pair_points))
              # per node, capped by binary_daily_pair_cap per recipient per day
```

Record:

| Order | Product | Qty | Base | Points | L1 | L2 | … | L10 | Self | Pairs | Pair amount |
|---|---|---:|---:|---:|---:|---:|---|---:|---:|---:|---:|
|  |  |  |  |  |  |  |  |  |  |  |  |

Rounding is half-up in integer centavos; do not compute in floating-point pesos and compare to the centavo. Shipping is not part of the royalty volume; the unilevel base is the line base, not the order total.

### 4.6 What to read after the order

```sql
-- The order's decision stamps.
SELECT order_no, status, total,
       unilevel_total, binary_points, binary_self_total, binary_pair_total,
       unilevel_processed_at, binary_processed_at
  FROM shop_orders
 WHERE order_no = '<order>';

-- Repeat-purchase awards.
SELECT u.username, a.level, a.rate_pct, a.base_amount, a.amount, a.status
  FROM unilevel_awards a
  JOIN users u ON u.id = a.user_id
 WHERE a.order_id = <id>
 ORDER BY a.level;

-- Product binary awards.
SELECT u.username, a.kind, a.side, a.points, a.pair_count, a.amount, a.status
  FROM binary_awards a
  JOIN users u ON u.id = a.user_id
 WHERE a.order_id = <id>
 ORDER BY a.id;

-- Volume rows and lifetime caches.
SELECT node_user_id, side, kind, points, order_id, award_id
  FROM binary_volume
 WHERE order_id = <id>
 ORDER BY id;
```

Then:

```powershell
php bin\binary_audit.php --check   # must exit 0
php bin\wallet_reconcile.php       # must exit 0
```

If the order is not delivered, the repeat and binary awards must be `pending`, and the release dry run must show **0 candidates** until delivery plus the hold. Do not set `unilevel_hold_days` or `binary_hold_days` to 0 in production just to see a wallet credit; use a scratch schema for that drill.

### 4.7 Release drill

```powershell
# Before delivery: nothing is due.
php bin\unilevel_release.php --stream=all --dry-run

# Deliver/complete the order in the admin, then:
php bin\unilevel_release.php --stream=all --dry-run
php bin\unilevel_release.php --stream=all
php bin\wallet_reconcile.php
```

Acceptance:

- Before delivery, both streams show `pending` and the release candidates are 0.
- After delivery plus the hold, the dry run lists the order/awards; the real run credits exactly once.
- The wallet movement is `withdrawable`; the ledger note names the stream and order.
- Re-running the release does not credit twice.
- `wallet_reconcile` exits 0.

For a same-day drill on a scratch schema, set both hold days to `0`, deliver, and release. Restore the approved hold before any non-scratch run.

### 4.8 Negative and timing drill

These are the checks that catch “the switch was off” false passes:

1. **Stream off at payment.** Set `unilevel_enabled=0`, place a new paid order, read the stamp: `unilevel_total=0`, no `unilevel_awards` rows. Re-enable the switch, re-read the same order: still zero. The event was stamped.
2. **Product switch off at payment.** Set the product’s `unilevel_enabled=0` (global on), place an order: no rows for that product. Re-enable: the old order stays zero.
3. **Binary off at payment.** Set `binary_enabled=0`, place an order: `binary_points=0`, no Self Bonus, no volume, no pair. Re-enable: the old order stays zero.
4. **Package/no-package sponsor.** A standard/no-package sponsor can still receive product unilevel/binary if otherwise eligible, but must be skipped by package direct/indirect/binary. Verify both in the same tree; do not assume one result implies the other.
5. **Company account.** The company root is skipped on every stream.
6. **Monthly Active gate.** If `unilevel_requires_active_upline=1` or `binary_requires_active=1`, an upline without the prior-month Active status is skipped. Seed the Active status or the award will be zero for a reason unrelated to the ladder.
7. **Cancellation (if in scope).** `shop_cancel_enabled=0` ships off. Turn it on on the scratch copy, cancel before release, and verify the pending awards are cancelled and no wallet movement exists. A cancellation **after** credit is the reversal path (`unilevel_reversal_enabled=1`, `binary_reversal_enabled=1`); do not assume cancellation claws back automatically.

---

## 5. F3 — Royalty policy and the forced-month simulation

### 5.1 The policy sheet the business owner must sign

| Setting | Reference default | Approved value | Owner | Note |
|---|---:|---:|---|---|
| `royalty_enabled` | `0` |  |  | earn switch |
| `royalty_pay_enabled` | `1` |  |  | `0` evaluates but leaves awards pending |
| `royalty_leader_directs` | `10` |  |  | Leader threshold |
| `royalty_supervisor_leaders` | `10` |  |  | downline Leaders |
| `royalty_manager_supervisors` | `10` |  |  | downline Supervisors |
| `royalty_director_managers` | `10` |  |  | downline Managers |
| `royalty_supervisor_quota` | `500,000` |  |  | monthly group quota |
| `royalty_manager_quota` | `1,000,000` |  |  | monthly group quota |
| `royalty_director_quota` | `5,000,000` |  |  | monthly group quota |
| `royalty_supervisor_group_pct` | `3.000` |  |  | group volume |
| `royalty_supervisor_personal_pct` | `5.000` |  |  | personal volume |
| `royalty_manager_group_pct` | `5.000` |  |  | group volume |
| `royalty_manager_personal_pct` | `10.000` |  |  | personal volume |
| `royalty_director_group_pct` | `10.000` |  |  | group volume |
| `royalty_director_personal_pct` | `15.000` |  |  | personal volume |
| `royalty_ledger_since` | install time |  |  | first payable month; no retroactive pay without approval |

Semantics to confirm in the signature:

- Ranks are derived from the **sponsor tree** as of the period end; Leader is a rank but **not a paying rank**.
- `group volume` = the member’s own paid line totals + all member descendants’ paid line totals in the month.
- `personal volume` = the member’s own paid line totals.
- The quota is all-or-nothing; missing it by one centavo pays nothing, including the personal percentage.
- A member’s own purchase sits inside group volume and is paid the personal rate again, so the effective own-purchase rate is **group % + personal %**.
- `royalty_ledger_since` controls the first payable month. Do not backdate unless the business explicitly wants historical volume paid.
- A closed month is final: no recalculation, void, or clawback.

The settings form enforces: integer thresholds, centavo quotas, three-decimal rates, non-decreasing quotas/rates by rank, group + personal ≤ 100%, at least one positive rate when enabled.

**Sign-off basis for Royalty.** The policy-faithful simulation in §5.4 proves the approved ladder, the rank derivation, the volume arithmetic and the one-time payment. It does **not** prove that production pays on schedule: sign the policy and the computation on the simulation, and sign *income is live* only after the first real close on the target host and a green `--doctor` the next morning (PP-13).

### 5.2 Doctor first

```powershell
php bin\royalty_month_close.php --doctor
```

Must be green and exit 0: 16/16 settings present, ladder valid, tables present, clocks agree, Royalty reconcile clean. A warning that a completed month has no period yet is expected on a scratch copy before the drill.

### 5.3 Current-month preview — computes, writes nothing

The close refuses the current month; `RoyaltyService::preview()` is the supported way to see “if this month closed now”. Save this as `%TEMP%\royalty-preview.php`:

```php
<?php
declare(strict_types=1);

require 'C:/laragon/www/ecowealth/system/app/config.php';
require 'C:/laragon/www/ecowealth/system/app/helpers.php';
require 'C:/laragon/www/ecowealth/system/app/autoload.php';
require 'C:/laragon/www/ecowealth/system/app/database.php';

$period = $argv[1] ?? RoyaltyPeriod::periodOf();
$result = (new RoyaltyService())->preview($period);

echo json_encode([
    'period'      => $result['period'],
    'enabled'     => $result['enabled'],
    'eligible'    => $result['eligible'],
    'award_total' => $result['award_total'],
    'rank_counts' => $result['rank_counts'],
    'awards'      => array_map(static fn (array $a): array => [
        'user_id'         => $a['user_id'],
        'rank_level'      => $a['rank_level'],
        'group_volume'    => $a['group_volume'],
        'personal_volume' => $a['personal_volume'],
        'quota'           => $a['quota'],
        'amount'          => $a['amount'],
    ], $result['awards']),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
```

Run it with the scratch schema:

```powershell
$env:ECO_DB_NAME = 'ecowealth_sneat_qa_product_path'
php "$env:TEMP\royalty-preview.php"
```

After it runs, `royalty_periods`, `royalty_awards` and `ewallet_ledger` must have **no new rows**. This proves the arithmetic on the live tree without making the month final.

### 5.4 The forced simulation — fake the month, run the real close

**What “fake the month” means here:** write the fixture’s accounts and paid order with dates inside a **completed calendar month**, set `royalty_ledger_since` to that month’s start, and run the real close for that month. The close sees a completed period and computes. The system clock is never changed; no current-month header is inserted.

This is the same mechanism `RoyaltyCloseJobTest` uses. The difference is that this fixture leaves the **approved policy values unchanged**, so the result proves the real ladder, not a lowered test ladder.

#### 5.4.1 The policy-faithful fixture

The reference policy needs a Supervisor, which needs 10 direct Leaders and 10 downline Leaders. The smallest tree is:

```text
1 top
├─ 10 direct Leaders           (each has 10 directs → Leader)
│  ├─ 10 Members each
└─ total = 1 + 10 + 100 = 111 accounts
```

The top self-funds the quota with one ₱500,000 paid order. With the reference rates:

```text
group    = 500,000.00
personal = 500,000.00
quota    = 500,000.00
award    = 3% × 500,000 + 5% × 500,000
         = 15,000 + 25,000
         = 40,000.00
```

If the approved thresholds differ, the generator reads them and builds `max(leader_directs, supervisor_leaders)` Leaders, each with `leader_directs` Members. Do not hardcode 111; use the generator’s printed tree size.

Save this as `%TEMP%\pp-royalty-fixture.php`:

```php
<?php
declare(strict_types=1);

$appRoot = 'C:/laragon/www/ecowealth/system';
require $appRoot . '/app/config.php';

$db = $argv[1] ?? (getenv('ECO_DB_NAME') ?: '');
if (!preg_match('/^ecowealth_sneat_qa_[a-z0-9_]+$/', $db)) {
    fwrite(STDERR, "Refusing: use a dedicated ecowealth_sneat_qa_* schema.\n");
    exit(1);
}

$period = $argv[2] ?? (new DateTimeImmutable('first day of last month', new DateTimeZone(APP_TIMEZONE)))->format('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
    fwrite(STDERR, "Bad period: $period\n");
    exit(1);
}

$start   = $period . '-01 00:00:00';
$created = $period . '-01 09:00:00';
$paidAt  = $period . '-15 12:00:00';

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=%s', DB_HOST, DB_PORT, DB_CHARSET),
    DB_USER,
    DB_PASS,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
    ]
);

$pdo->exec('DROP DATABASE IF EXISTS `' . str_replace('`', '``', $db) . '`');
$pdo->exec('CREATE DATABASE `' . str_replace('`', '``', $db) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE `' . str_replace('`', '``', $db) . '`');
$pdo->exec(file_get_contents($appRoot . '/database/schema.sql'));
$pdo->exec(file_get_contents($appRoot . '/database/seeds/001_settings.sql'));

$setting = static function (PDO $pdo, string $key): string {
    $stmt = $pdo->prepare('SELECT value FROM settings WHERE key_name = ? LIMIT 1');
    $stmt->execute([$key]);

    return (string) ($stmt->fetchColumn() ?: '');
};

$L = max(1, (int) $setting($pdo, 'royalty_leader_directs'));
$S = max(1, (int) $setting($pdo, 'royalty_supervisor_leaders'));
$leaders = max($L, $S);
$leaves  = $leaders * $L;
$quota   = max(0.0, (float) $setting($pdo, 'royalty_supervisor_quota'));
$groupPct    = (float) $setting($pdo, 'royalty_supervisor_group_pct');
$personalPct = (float) $setting($pdo, 'royalty_supervisor_personal_pct');

if ($groupPct <= 0 && $personalPct <= 0) {
    fwrite(STDERR, "The Supervisor rates are both zero; approve the ladder first.\n");
    exit(1);
}

$amount        = max(1.0, $quota > 0 ? $quota : 500000.0);
$groupCents    = (int) round($amount * 100);
$personalCents = $groupCents;
$gMilli        = (int) round($groupPct * 1000);
$pMilli        = (int) round($personalPct * 1000);
$awardCents    = intdiv($gMilli * $groupCents + $pMilli * $personalCents + 50000, 100000);

$pdo->prepare("UPDATE settings SET value = '1' WHERE key_name IN ('royalty_enabled', 'royalty_pay_enabled')")->execute();
$pdo->prepare("UPDATE settings SET value = ? WHERE key_name = 'royalty_ledger_since'")->execute([$start]);

$pdo->prepare(
    "INSERT INTO products (sku, name, slug, price, pv, stock)
     VALUES ('PP-RTY-POLICY', 'PP Royalty Policy Fixture', 'pp-royalty-policy-fixture', 1.00, 1.00, 100000)"
)->execute();
$productId = (int) $pdo->lastInsertId();

$insertUser = $pdo->prepare(
    "INSERT INTO users
       (username, email, password_hash, full_name, role, member_status, sponsor_id, is_active, created_at)
     VALUES (?, ?, 'x', ?, 'member', 'active', ?, 1, ?)"
);

$insertUser->execute(['PP_RTY_TOP', 'pp_rty_top@example.test', 'PP Royalty Supervisor', null, $created]);
$topId = (int) $pdo->lastInsertId();

$leaderIds = [];
for ($l = 1; $l <= $leaders; $l++) {
    $name = sprintf('PP_RTY_L%02d', $l);
    $insertUser->execute([$name, strtolower($name) . '@example.test', 'PP Leader ' . $l, $topId, $created]);
    $leaderIds[] = (int) $pdo->lastInsertId();
}

for ($l = 1; $l <= $leaders; $l++) {
    for ($m = 1; $m <= $L; $m++) {
        $name = sprintf('PP_RTY_L%02d_M%02d', $l, $m);
        $insertUser->execute([
            $name,
            strtolower($name) . '@example.test',
            'PP Member ' . $l . '-' . $m,
            $leaderIds[$l - 1],
            $created,
        ]);
    }
}

$pdo->prepare(
    "INSERT INTO shop_orders
       (order_no, user_id, status, payment_method, subtotal, total,
        billing_name, shipping_name, shipping_address, paid_at, terms_accepted_at,
        created_at, updated_at)
     VALUES (?, ?, 'paid', 'ewallet', ?, ?, 'PP Buyer', 'PP Buyer', 'PP Address', ?, ?, ?, ?)"
)->execute([
    'PP-RTY-' . $period,
    $topId,
    number_format($amount, 2, '.', ''),
    number_format($amount, 2, '.', ''),
    $paidAt,
    $paidAt,
    $paidAt,
    $paidAt,
]);
$orderId = (int) $pdo->lastInsertId();

$pdo->prepare(
    "INSERT INTO shop_order_items
       (order_id, product_id, product_name, quantity, unit_price, line_total, reservation_state, created_at)
     VALUES (?, ?, 'PP Royalty Policy Fixture', 1, ?, ?, 'committed', ?)"
)->execute([
    $orderId,
    $productId,
    number_format($amount, 2, '.', ''),
    number_format($amount, 2, '.', ''),
    $paidAt,
]);

echo "scratch ready: $db\n";
echo "period: $period\n";
echo "tree: top=1 leaders=$leaders members=$leaves total=" . (1 + $leaders + $leaves) . "\n";
echo "policy: leader_directs=$L supervisor_leaders=$S quota=" . number_format($quota, 2, '.', '') . "\n";
echo "rates: group=$groupPct% personal=$personalPct%\n";
echo "order: $amount (self purchase by PP_RTY_TOP)\n";
echo "expected: group=" . number_format($amount, 2, '.', '') . " personal=" . number_format($amount, 2, '.', '') . " award=" . number_format($awardCents / 100, 2, '.', '') . "\n";
```

The script **rebuilds** the dedicated schema from `schema.sql` + `seed 001_settings.sql`, so the numbers it proves are the **reference** policy in §5.1. It only sets the two master switches and the ledger baseline for the drill. Re-run the fixture before every close: the schema is disposable and may carry orders from an earlier attempt (the dev copy currently holds an undocumented `PP-RTY-2026-12` order), and only a rebuild guarantees the month you close contains exactly the fixture rows.

The paid order and its line are backdated to the fixture month in `paid_at`, `created_at` and `updated_at`, so no fixture row sits in the current month.

**If the owner approves different values, do not run this unchanged.** Apply the approved 16 settings to the scratch schema immediately after the seed (add `UPDATE settings SET value = … WHERE key_name = …` statements to the fixture, or pass an approved-settings SQL file and `exec()` it right after the seed). The generator reads thresholds, quota and rates from the scratch schema, so the tree size and the printed expected award follow the approved policy automatically. Record which values were used in the evidence file; a reference-policy transcript does not prove an approved policy that differs from it.

Run it:

```powershell
cd C:\laragon\www\ecowealth\system
php "$env:TEMP\pp-royalty-fixture.php" ecowealth_sneat_qa_product_path 2026-11
```

Expected (reference policy):

```text
scratch ready: ecowealth_sneat_qa_product_path
period: 2026-11
tree: top=1 leaders=10 members=100 total=111
policy: leader_directs=10 supervisor_leaders=10 quota=500000.00
rates: group=3% personal=5%
order: 500000 (self purchase by PP_RTY_TOP)
expected: group=500000.00 personal=500000.00 award=40000.00
```

#### 5.4.2 Run the close

```powershell
$env:ECO_DB_NAME = 'ecowealth_sneat_qa_product_path'
$period = '2026-11'     # the completed month used above; compute it if you re-run later

php bin\royalty_month_close.php --doctor
php bin\royalty_month_close.php --period=$period --dry-run --json
php bin\royalty_month_close.php --period=$period --evaluate-only
php bin\royalty_month_close.php --period=$period --pay-only
```

Expected:

- Doctor green; 111 members, 0 awards, 0 periods.
- Dry run: `award = 1`, `amount = 40000`, `rank_counts = member 100 / leader 10 / supervisor 1`.
- Evaluate-only: `1 written · 0 skipped`, wallet unchanged.
- Pay-only: `closed = 1`, `paid = 1 award(s) · ₱40,000.00`.

#### 5.4.3 Verify the rows

```sql
SELECT period, status, award_count, paid_count, award_total, paid_total
  FROM royalty_periods;
-- 2026-11 | paid | 1 | 1 | 40000.00 | 40000.00

SELECT u.username, a.rank_level, a.group_volume, a.personal_volume,
       a.quota, a.group_pct, a.personal_pct, a.amount, a.status
  FROM royalty_awards a
  JOIN users u ON u.id = a.user_id;
-- PP_RTY_TOP | 2 | 500000.00 | 500000.00 | 500000.00 | 3.000 | 5.000 | 40000.00 | paid

SELECT l.id, u.username, l.amount, l.ref_type, l.ref_id, l.note
  FROM ewallet_ledger l
  JOIN users u ON u.id = l.user_id
 WHERE l.ref_type = 'royalty';
-- PP_RTY_TOP | 40000.00 | royalty | <award id> | Royalty bonus — 2026-11 — Supervisor

SELECT username, withdrawable_balance
  FROM users
 WHERE username = 'PP_RTY_TOP';
-- 40000.00
```

Then:

```powershell
php bin\wallet_reconcile.php   # exit 0; Royalty: 1 paid award, 40,000.00, ledger 40,000.00
```

#### 5.4.4 Prove the month is final

```powershell
$current = (Get-Date).ToString('yyyy-MM')
$future  = (Get-Date).AddMonths(1).ToString('yyyy-MM')

php bin\royalty_month_close.php --period=$period --pay-only      # exit 1; already paid
php bin\royalty_month_close.php --period=$period                 # exit 0; already final, nothing written
php bin\royalty_month_close.php --period=$current --dry-run      # exit 1; current month refused
php bin\royalty_month_close.php --period=$future --dry-run       # exit 1; future month refused
```

The already-final line reports the **stored** `royalty_periods.paid_total`; it does not recompute the month. Cross-check it against the row if the number ever looks surprising.

The full transcript of this policy-faithful run is in
[`evidence/product-commission/f3-policy-simulation.txt`](evidence/product-commission/f3-policy-simulation.txt).

#### 5.4.5 Optional team-purchase variant

To prove **group-only** volume, put the ₱500,000 order on a downline Member instead of the top:

```text
group    = 500,000.00
personal = 0.00
award    = 3% × 500,000 = 15,000.00
```

Use a **second scratch schema** with its own fixture run — not a second period. With the baseline at `2026-11-01`, the only earlier completed month is `2026-10`, and closing it would mean backdating `royalty_ledger_since` past the approved baseline, which §5.1 forbids. Do not reuse the already-paid period. This variant catches a bug where personal volume is accidentally included in group volume or vice versa.

#### 5.4.6 Practical catalogue variant (provisional values, 8 December 2026)

When the business values are not yet available, the practical demo profile makes the per-product
decisions observable without touching the approved Royalty ladder: three seeded catalogue products
with different decisions (ladder + binary on, ladder on + binary off, both off), four October orders
for the P.V. ladder/binary arithmetic, and one November order for Royalty volume. The real monthly
trigger is then run with no `--period`, exactly as cron does.

```text
ECO_DB_NAME=ecowealth_sneat_qa_product_path \
  php docs/qa/evidence/product-commission/run/practical-product-royalty-demo.php build
php bin/royalty_month_close.php
```

Result: ₱384.00 unilevel, ₱200.00 binary, and a ₱40,000.00 Royalty award on ₱500,000 group and
personal volume; the period is `paid`, the replay is refused, and `wallet_reconcile`/`--doctor` stay
green. Transcript: [`evidence/product-commission/f3-practical-products-forced-close.txt`](evidence/product-commission/f3-practical-products-forced-close.txt).

The script **rebuilds** `ecowealth_sneat_qa_product_path`; the §5.4 policy transcript remains the
record of that earlier close. These are demo values, not the F2 decision: do not copy them to the
live catalogue, and do not treat this transcript as F3 sign-off. It proves the forced trigger and
the computation, not the production schedule.

### 5.5 Why not change the clock or force the current month?

There is no supported `--force-current` switch. Do not:

- change the system or MySQL clock;
- insert a current-month `royalty_periods` row to bypass the guard;
- close the current month by editing its period string;
- run the close on dev or production “just to see”.

The close intentionally refuses the current and future months. A closed month is final and cannot be undone. Changing the clock can move orders outside their real volume window and corrupt rank cutoffs.

The two supported simulations are enough:

1. **Current-month preview** — computes on the live tree, writes nothing.
2. **Synthetic completed month** — writes fixture dates into a past month, then runs the real close.

If a stakeholder still insists on a real current-month close, do it only on a disposable VM/container with no network, no production credentials, and a clock snapshot; destroy it afterwards. It is not required for sign-off and is not supported on a shared QA/dev host.

### 5.6 Production schedule

After the policy and baseline are approved:

```cron
30 0 1 * * /usr/bin/php /path/to/system/bin/royalty_month_close.php --max-batches=20
```

- Run the unilevel close first at 00:15, then Royalty at 00:30.
- `royalty_pay_enabled=1` only when payment is approved; `0` evaluates the month and leaves the awards pending.
- Run `php bin/royalty_month_close.php --doctor` after go-live.
- Monitor `system/storage/logs/royalty_month_close-YYYY-MM.log`, `royalty_periods`, `royalty_awards`, and `wallet_reconcile`.
- The first live close is the first completed month at or after `royalty_ledger_since`. Do not backdate the baseline without a written decision. That close is **PP-13**: archive its transcript before anyone signs royalty income as live.

---

## 6. F1 — the production audit is still part of the close

F1 is code-closed and all local schemas with product-binary volume audit clean. The production deploy was not performed from this workstation. The remaining checklist is not optional:

- [ ] Deploy the code first; the cache repair only holds if the next order writes the cache.
- [ ] Back up the target database.
- [ ] `php bin\binary_audit.php --check` — record the drift count before.
- [ ] `php bin\binary_audit.php --fix` — cache-only; never touches volume, awards or wallets.
- [ ] `php bin\binary_audit.php --check` — must exit 0.
- [ ] `php bin\wallet_reconcile.php` — must exit 0.
- [ ] Place one paid order on a configured product; assert the lifetime caches and `binary_audit --check` remain clean after a pair.

If there is no production access, mark **PP-01 BLOCKED**. Do not sign the product path on localhost alone.

---

## 7. Cleanup and restore

### 7.1 Preferred: reset the dedicated schema

```powershell
php bin\db_reset.php --dry-run --force --confirm=ecowealth_sneat_qa_product_path
php bin\db_reset.php --force --confirm=ecowealth_sneat_qa_product_path
```

The reset preserves staff, settings and the catalogue by default, clears member/business data, and runs the verifier. The verifier is **nine service reconciliations** (wallets, commissions, transfers, payouts, unilevel, Royalty, Team Harvest, General Harvest, product binary) plus member/business-row/staff/catalogue/code/audit/live/AUTO_INCREMENT invariants. The comments in `DatabaseResetService` that say “six” or “seven” are stale.

If the schema is disposable, dropping it is simpler:

```sql
DROP DATABASE ecowealth_sneat_qa_product_path;
```

### 7.2 If you must delete rows on a shared schema

Do **not** start with `DELETE FROM users`. Several foreign keys restrict it:

- `shop_orders.user_id` → `users.id` is `ON DELETE RESTRICT` (product QA orders);
- `binary_volume.award_id` → `binary_awards.id` is `ON DELETE RESTRICT` (package-binary volume);
- `harvest_queue.user_id` → `users.id` is `ON DELETE RESTRICT` (queued members).

The Phase 24 cleanup order is the reference: delete `binary_volume` rows joined to the QA awards, then `harvest_queue` rows, then the QA users; delete registration codes by exact value, never by date range. For a product-only run, orders and their children must also be removed before the buyer accounts. If the cleanup is not part of the test scope, use the reset tool instead of hand-deleting.

After cleanup:

```powershell
php bin\wallet_reconcile.php
php bin\binary_audit.php --check
php bin\royalty_month_close.php --doctor
```

### 7.3 Restore the switches

`db_reset` preserves **settings**, so it does not undo your drill switches. Restore the approved values from the “before” snapshot, especially:

- `unilevel_enabled`, `binary_enabled`, `royalty_enabled`;
- holds and release switches;
- `shop_cancel_enabled`;
- `royalty_ledger_since`;
- per-product switches and ladders if the catalogue is shared.

Save an “after” snapshot and diff it against the “before” snapshot. The QA copy must not be left in a state that pays old events or blocks the next run.

---

## 8. Evidence pack and sign-off

Create `docs/qa/evidence/product-commission/closeout-YYYYMMDD/` and index it:

| File | Content |
|---|---|
| `00-preflight.txt` | git HEAD, PHP/MySQL versions, schema, admin password location (not the password) |
| `01-settings-before.csv` | the settings snapshot |
| `02-catalogue-before.csv` | products, P.V., switches, ladder totals |
| `03-validation-queries.txt` | the four validation queries and their results |
| `04-product-order-<no>.txt` | order stamps, awards, volume, audit, reconcile |
| `05-release-dry-run.txt` | 0 candidates before delivery |
| `05-release-run.txt` | candidates, credited rows, wallet, ledger |
| `06-royalty-doctor.txt` | green doctor |
| `07-royalty-preview.json` | current-month preview and the “no rows written” check |
| `08-f3-policy-simulation.txt` | the 111-account policy-faithful close transcript (copy of the captured file) |
| `09-negative-timing.txt` | stream-off stamps, re-enable does not pay, package-vs-product eligibility |
| `10-reconcile.txt` | `wallet_reconcile`, `binary_audit --check` |
| `11-cleanup.txt` | reset/cleanup output and post-cleanup health |
| `12-full-suite.txt` | actual full-suite total and exit code |
| `13-deploy.txt` | deploy receipt, target host, `binary_audit --check` after the deploy |
| `14-first-live-close.txt` | the first real close: period, awards, ledger, wallet, and `--doctor` the next morning |

Sign-off table:

| Item | Name | Date | Result | Evidence |
|---|---|---|---|---|
| F2 catalogue decisions | Owner direction (session, 8 Dec 2026) | 2026-12-08 | Pass — practical profile `f2-practical-2026-12-08` | `f2-practical-profile.txt` |
| F2 configuration | Admin CLI (`Product::save`) | 2026-12-08 | Pass — 11 products, 0 validation violations, audit rows written | `f2-practical-profile.txt`, `f2-20261208/*.csv` |
| Product-order drill |  |  |  |  |
| Release drill |  |  |  |  |
| F3 policy |  |  |  |  |
| Royalty policy simulation |  |  |  |  |
| Cleanup/reconcile |  |  |  |  |
| F1 production audit |  |  |  |  |
| Production deploy (PP-12) |  |  |  |  |
| First live Royalty close (PP-13) |  |  |  |  |

Only after all rows pass:

1. Change the status at the top of this document to **CLOSED**.
2. Change `product-commission-remediation.md` from **OPEN — do not sign off** to **CLOSED**, with a link to the evidence.
3. Correct the stale test totals in `docs/qa/README.md` and `sign-off-sheet.md` to the actual suite output.
4. Record the deploy date, the approved policy version, and the first live close month.

---

## 9. Quick reference

```powershell
cd C:\laragon\www\ecowealth\system
$env:ECO_DB_NAME = 'ecowealth_sneat_qa_product_path'

# Health
php bin\wallet_reconcile.php
php bin\binary_audit.php --check
php bin\royalty_month_close.php --doctor

# Product order / release
php bin\unilevel_release.php --stream=all --dry-run
php bin\unilevel_release.php --stream=all

# Royalty drill
$period = '2026-11'
php bin\royalty_month_close.php --period=$period --dry-run --json
php bin\royalty_month_close.php --period=$period --evaluate-only
php bin\royalty_month_close.php --period=$period --pay-only

# Reset the scratch copy
php bin\db_reset.php --dry-run --force --confirm=ecowealth_sneat_qa_product_path
php bin\db_reset.php --force --confirm=ecowealth_sneat_qa_product_path

# Full suite — once, sequentially
php tests\run.php
```

---

## 10. Known misleading text

These are real comments or documents in the tree that contradict the implementation. Do not let a tester file a false defect against them; fix or annotate them before handing the QA pack over.

| File | Says | Reality |
|---|---|---|
| `system/app/Services/RegistrationService.php` | “sponsor required”; “no binary placement anywhere” | sponsor is optional and falls back to the company/default sponsor; binary placement is integrated |
| `system/public/register.php` | “No binary placement: the form collects a sponsor only” | the form collects `binary_upline` and `binary_position` |
| `system/database/schema.sql` | “there is no binary tree” | `binary_nodes`, `binary_volume` and `binary_awards` exist and are used |
| `system/app/Services/DatabaseResetService.php` | “six” / “seven” reconciliations | nine service reconciliations plus invariants |
| `docs/qa/README.md` | “1,336 cases” as the expected output | A historical snapshot, now annotated with the 1,958 total at `5d424bc` and `8da0769`; re-record on the QA machine |
| `docs/qa/sign-off-sheet.md` | “current full suite is 1,392” | The 1,392 figure is the Phase 21C snapshot, now annotated with the 1,958 totals at `5d424bc` and `8da0769`; re-record, do not inherit |
| `docs/qa/product-commission-closeout.md` | 1,958 cases | correct at `5d424bc` and `8da0769`; still re-record on the QA machine |

---

## 11. The one-paragraph version

The product path is not blocked by a missing algorithm. It is blocked by **decisions and evidence**. Make the business sign the product-by-product P.V./ladder/binary sheet and the 16 Royalty keys; apply them before any event; run one product order and one release with the worksheet; run the current-month preview; run the policy-faithful Royalty close on a completed month in a dedicated scratch schema; verify the ₱40,000.00 arithmetic, the ledger, the wallet and the reconciliation; clean up with the reset tool; and record the actual suite total. Then — and only then — flip the status to CLOSED.
