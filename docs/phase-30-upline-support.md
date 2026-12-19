# EcoWealth — Phase 30: Upline Support implementation plan

**Status:** implemented on branch `p27-sweep`. Phases 30A–30H shipped in code, docs and tests (2026-12-18); the QA pack awaits independent sign-off and the `p30g-qa` and `p30-release` tags are open. See [`phase-log.md`](phase-log.md), *Phase 30 — Upline Support*.
**Date:** 2026-12-17
**Related:** [`system/bin/upline_support_sim.php`](../system/bin/upline_support_sim.php) (the simulation), [`phase-log.md`](phase-log.md), [`comp-plan_addons.md`](comp-plan_addons.md), [`admin-guide.md`](admin-guide.md), [`runbook.md`](runbook.md), [`qa/README.md`](qa/README.md).
**Audience:** the developer and the person who signs each phase.

> **How to use this plan.** Work on one phase at a time. Start a phase only when the previous phase's exit gate is green and its tag exists. If a gate fails, fix it inside the same phase. Do not carry a red gate into the next phase. Every phase leaves the application deployable and the named test groups green.

---

## 0. In one page

### 0.1 What Upline Support is

Upline Support is a new, company-funded stream that sits beside the package referral bonus. When an upline earns a package referral commission, the company pays a support pool to that upline's eligible downlines. The earning upline keeps 100% of the commission. The support is an extra company cost, not a deduction.

It is an inverted indirect referral stream: the normal indirect ladder pays uplines; Upline Support pays downlines when their upline earns.

### 0.2 The safe defaults (the contract)

These values are the defaults on a fresh install, on an upgraded database, and on a reset. They are chosen to keep the cost bounded.

| Where | Key / field | Default | Rule |
|---|---|---|---|
| Settings | `upline_support_enabled` | `'0'` (off) | Global master switch in the Commissions card. |
| Package | `upline_support_enabled` | `0` (off) | Per-package switch. |
| Package | `upline_support_levels` | `3` | Levels used, 1–10. |
| Package | `upline_support_min_directs` | `3` | Required active direct members, 0–100. `0` disables only this filter. |
| Ladder | level 1 `percent` | `10.000` | 10% of the triggering referral commission. |
| Ladder | level 2 `percent` | `5.000` | 5%. |
| Ladder | level 3 `percent` | `2.000` | 2%. |
| Ladder | levels 4–10 `percent` | `0.000` | Zero-rate levels write no rows and do not stop deeper levels. |
| Validation | sum of active-level rates | ≤ `100.000` | A package save above 100% is refused. The default sum is 17%. |
| Validation | package switch on | at least one active rate > 0 | A package save with the switch on and no active rate is refused. |

The fixed rules that go with the defaults:

1. **Trigger:** every credited package referral commission — direct and indirect — from a package activation. No other stream triggers Upline Support.
2. **Payout shape:** one pool per level. Pool = rate × the triggering commission. The pool is split among the eligible downlines of the earning upline at that level.
3. **Funding:** the company pays. The earning upline keeps 100% of the commission.
4. **Eligibility:** at payout time, a downline must be active (`role='member'`, `is_active=1`, `member_status='active'`, `package_id IS NOT NULL`) and have at least the package's required active direct members. The direct count uses the same active definition.
5. **No compression:** the walk continues through an ineligible downline to deeper levels.
6. **No cascade:** a Upline Support award never triggers another Upline Support award.
7. **No backfill:** old commissions are never processed. The migration stamps them as processed with zero; the engine only runs on new awards.
8. **Rounding:** all pool math is in integer centavos. The pool rounds half-up to the centavo. The split gives each eligible downline `floor(pool / n)`; the first `pool mod n` downlines by lowest user ID get one extra centavo.
9. **Replay safety:** a commission is processed once. The stamp, the unique award key and the wallet idempotency key each stop a second payment.
10. **Failure:** if any wallet credit fails, the whole transaction rolls back — the commission and all support rows. The operator retries the payment step.

### 0.3 Why these defaults are safe

The simulation at `system/bin/upline_support_sim.php` models the agreed rules with the image ladder (3 levels, 10% / 5% / 2%) and the seeded Package A and B referral amounts. Run it from the project root:

```
php system/bin/upline_support_sim.php
```

Options: `--members=3000`, `--seeds=10`, `--mix-a=50`.

**Hard ceiling.** The sum of the three rates is 17%. Support can never exceed 17% of the referral commissions that trigger it. With a full 10-level referral chain:

| Package | Price | Referral paid | Max Upline Support | Support ÷ referral | Support ÷ price |
|---|---:|---:|---:|---:|---:|
| A | ₱4,498.00 | ₱765.00 | ₱130.05 | 17.00% | 2.89% |
| B | ₱6,998.00 | ₱918.00 | ₱156.06 | 17.00% | 2.23% |

Total payout with the full chain is 19.90% of price for Package A and 15.35% for Package B.

**Simulated growing networks.** 3,000 joiners, 50/50 Package A/B, 10 seeds, 3 required directs, 100% active:

| Network shape | Support ÷ referral | Support ÷ revenue |
|---|---:|---:|
| Chain | 0.00% | 0.00% |
| Random sponsor | 3.87% | 0.55% |
| Preferential sponsor | 5.94% | 0.78% |
| Balanced 3-wide | 4.14% | 0.59% |
| Random, mature | 4.12% | 0.59% |
| Preferential, mature | 6.24% | 0.84% |

At 70% activation the range is 0% (chain) to 5.14% of referral commissions. In these runs the cost stays well below the 17% cap.

**The directs filter is a strong lever.** Random tree, 100% active:

| Required active directs | Support ÷ referral |
|---:|---:|
| 0 | 13.30% |
| 1 | 7.54% |
| 2 | 5.37% |
| 3 (default) | 3.87% |
| 5 | 1.92% |

Keep the default at 3. Lowering it raises the cost sharply.

**The only unbounded reading is rejected.** If each downline received the full rate itself, a saturated 3-wide tree (3 / 9 / 27 eligible) would pay 129% of the triggering commission. The agreed pool rule removes that reading. The sum cap (≤ 100%) is a second guard.

### 0.4 The phases

| Phase | Name | Depends on | Writes money? | Tag |
|---|---|---|---|---|
| **30A** | Schema, defaults and reset lists (inert) | — | no | `p30a-schema` |
| **30B** | Admin settings and package form (inert) | 30A | no | `p30b-settings` |
| **30C** | Engine and award model (not wired) | 30A, 30B | no (tests only) | `p30c-engine` |
| **30D** | Trigger wiring (behind switches) | 30C | yes, only when both switches are on | `p30d-trigger` |
| **30E** | Statements, exports and wallet labels | 30D | no | `p30e-statements` |
| **30F** | Reports, dashboards, health and reconciliation | 30D | no | `p30f-reports` |
| **30G** | QA pack and manual run | 30E, 30F | no | `p30g-qa` |
| **30H** | Docs, phase log and release | 30G | no | `p30-release` |

**The gate rule.** A phase is cleared only when every command in its exit gate passes and its tag exists. Start the next phase only after that. A failed gate is fixed in the same phase.

**The safety rule.** 30A–30C are inert: no money moves. 30D is the first phase that can move money, and only when an admin turns on the global switch and a package switch. Both switches default to off. If any phase is rolled back, turn both switches off first.

### 0.5 What is not in this plan

- No change to the existing direct or indirect referral rules.
- No change to any other stream (repeat purchase, Royalty, Team Harvest, General Harvest, binaries).
- No per-person full-rate payout.
- No compression.
- No cascade.
- No backfill.
- No new `APP_PHASE` bump. Phase 29 left `APP_PHASE` at 27; this plan does not change it.
- No new JavaScript framework or build step.

---

## 1. Agreed rules

### 1.1 Trigger

Upline Support runs for every **credited** `commissions` row whose `type` is `direct_referral` or `indirect_referral`. These rows are created only by `CommissionService::award()` during a package activation. Skipped or voided commission rows never trigger support. No other stream calls the engine.

The trigger is per commission row, not per activation. A Package A activation can create a direct commission and several indirect commissions; each credited commission is a separate base for Upline Support.

### 1.2 Ladder and pool

Each package has its own ladder: 10 percentage inputs, levels 1–10, each 0–100 with up to 3 decimals. The package's `upline_support_levels` field says how many levels are used (1–10). Rates above the used levels are stored but inactive.

For each active level with a rate above zero:

```
base_cents  = round(commission.amount × 100)
rate_millis = round(rate_percent × 1000)
pool_cents  = round_half_up(base_cents × rate_millis / 100000)
```

The pool is split among the eligible downlines at that level:

```
n          = count(eligible downlines at this level)
share      = floor(pool_cents / n)
remainder  = pool_cents mod n
```

The first `remainder` eligible downlines, in ascending `users.id` order, get `share + 1` centavo. The rest get `share`. If `share` is zero for a recipient, write a skipped row with reason `share rounds to zero` and no wallet credit.

A zero-rate level writes no rows and does not stop deeper levels. If a level has no eligible downline, the pool is not paid; ineligible candidates at that level get skipped rows when the pool is above zero.

### 1.3 Eligibility

A downline is eligible at payout time when all of these are true:

- `role = 'member'`
- `is_active = 1`
- `member_status = 'active'`
- `package_id IS NOT NULL`
- the count of active direct members is at least the package's `upline_support_min_directs`

An active direct member is a user with `sponsor_id = candidate.id` and the same four active conditions. The count is computed at payout time, in one grouped query per level (chunked `IN` lists). When `upline_support_min_directs = 0`, the direct-count filter is disabled; the other four conditions still apply.

Ineligible downlines are still walked: their downlines are candidates at deeper levels. This is the no-compression rule.

### 1.4 Funding and limits

The company pays. The earning upline's wallet credit is unchanged. The support credit is a separate withdrawable wallet credit with `ref_type = 'upline_support'` and `ref_id = upline_support_awards.id`.

The sum of the rates for the used levels must be ≤ 100%. With the default ladder the sum is 17%. A package with the switch on must have at least one active rate above zero.

### 1.5 No compression, no cascade, no backfill

- **No compression:** an ineligible downline consumes its level; the walk continues to deeper levels.
- **No cascade:** support awards are not commission rows and never call `CommissionService::award()`. A support credit cannot trigger support.
- **No backfill:** migration 033 stamps every existing commission with `upline_support_processed_at = NOW()` and `upline_support_total = 0.00` on its first application. The engine only runs from `CommissionService::award()` on new commissions. There is no admin button, CLI or route that processes an old commission. Commissions created after 30A and before 30D are never passed to the engine.

### 1.6 Switches and validation

- **Global switch:** `settings.upline_support_enabled`, default `'0'`. It lives in the main Commissions card on `/admin/settings`.
- **Package switch:** `packages.upline_support_enabled`, default `0`. It lives in the Upline Support card on the package form. The card is visible only when the global switch is on. When the card is hidden, the stored package values are preserved.
- **Package validation:** levels used 1–10; required directs 0–100; each rate 0–100 with up to 3 decimals; sum of used-level rates ≤ 100; switch on requires at least one used-level rate > 0.
- **Engine check order:** global switch → package switch → ladder. If any is off or empty, stamp the commission processed with total 0 and pay nothing. This prevents a later switch-on from paying old commissions.

### 1.7 Worked examples

**The ₱1,000,000 example from the image.**

| Level | Rate | Pool | 3 eligible downlines | 10 eligible downlines |
|---|---:|---:|---|---|
| 1 | 10% | ₱100,000.00 | ₱33,333.34 + ₱33,333.33 ×2 | ₱10,000.00 each |
| 2 | 5% | ₱50,000.00 | ₱16,666.67 ×2 + ₱16,666.66 | ₱5,000.00 each |
| 3 | 2% | ₱20,000.00 | ₱6,666.67 ×2 + ₱6,666.66 | ₱2,000.00 each |
| **Total** | **17%** | **₱170,000.00** | **₱170,000.00** | **₱170,000.00** |

The total is fixed at ₱170,000 once each level has at least one eligible downline. More eligible downlines only shrink each share. The smallest structure that pays all three levels has 10 active members below the earner: a chain of three eligible downlines, each with three active directs.

**Package A activation with a full 10-level referral chain.**

| Triggering commission | Amount | Max support (17%) |
|---|---:|---:|
| Direct referral | ₱500.00 | ₱85.00 |
| Indirect levels 2–10 | ₱265.00 | ₱45.05 |
| **Total** | **₱765.00** | **₱130.05** |

**Package B activation with a full 10-level referral chain.**

| Triggering commission | Amount | Max support (17%) |
|---|---:|---:|
| Direct referral | ₱600.00 | ₱102.00 |
| Indirect levels 2–10 | ₱318.00 | ₱54.06 |
| **Total** | **₱918.00** | **₱156.06** |

The cap is per triggering commission. If a level has no eligible downline, that level's pool is not paid, so the actual cost is lower.

---

## 2. Data model — migration 033

**New file:** `system/database/migrations/033_upline_support.sql`

The migration is idempotent. Guard each `ALTER TABLE` with an `information_schema` check. Guard the one-time stamp of existing commissions with a "column did not exist before" flag, like migration 032's `@had_line_unilevel` pattern.

### 2.1 `packages` columns

| Column | Type | Default | Rule |
|---|---|---|---|
| `upline_support_enabled` | `TINYINT(1) NOT NULL` | `0` | Per-package switch. |
| `upline_support_levels` | `TINYINT UNSIGNED NOT NULL` | `3` | Levels used, 1–10. |
| `upline_support_min_directs` | `SMALLINT UNSIGNED NOT NULL` | `3` | Required active directs, 0–100. |

Place them after `indirect_enabled` (or after `binary_points`; keep the schema and migration in the same order). Add them to `schema.sql` and to the `packages` insert in `seeds/004_packages.sql` with the defaults.

### 2.2 `package_upline_support_levels`

```sql
CREATE TABLE IF NOT EXISTS package_upline_support_levels (
  package_id INT UNSIGNED     NOT NULL,
  level      TINYINT UNSIGNED NOT NULL,
  percent    DECIMAL(6,3)     NOT NULL DEFAULT 0.000,
  PRIMARY KEY (package_id, level),
  CONSTRAINT fk_pusl_package FOREIGN KEY (package_id) REFERENCES packages (id) ON DELETE CASCADE,
  CONSTRAINT chk_pusl_level   CHECK (level BETWEEN 1 AND 10),
  CONSTRAINT chk_pusl_percent CHECK (percent >= 0 AND percent <= 100)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

- Natural primary key `(package_id, level)`.
- Missing rows mean zero, like `package_levels`.
- The ladder is catalogue: a business reset keeps it, like `package_levels`.

### 2.3 `upline_support_awards`

```sql
CREATE TABLE IF NOT EXISTS upline_support_awards (
  id                   INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  source_commission_id INT UNSIGNED     NOT NULL,
  earner_id            INT UNSIGNED     NOT NULL,
  user_id              INT UNSIGNED     NOT NULL,
  package_id           INT UNSIGNED     NOT NULL,
  level                TINYINT UNSIGNED NOT NULL,
  base_amount          DECIMAL(12,2)    NOT NULL,
  rate_pct             DECIMAL(6,3)     NOT NULL,
  pool_amount          DECIMAL(12,2)    NOT NULL,
  amount               DECIMAL(12,2)    NOT NULL DEFAULT 0.00,
  status               ENUM('credited','skipped','voided') NOT NULL DEFAULT 'credited',
  reason               VARCHAR(120)     NULL,
  ledger_id            INT UNSIGNED     NULL,
  created_at           TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_upline_support_event (source_commission_id, user_id, level),
  KEY idx_usa_source (source_commission_id),
  KEY idx_usa_user (user_id, created_at),
  KEY idx_usa_earner (earner_id, created_at),
  KEY idx_usa_status (status, created_at),
  KEY idx_usa_ledger (ledger_id),
  CONSTRAINT fk_usa_commission FOREIGN KEY (source_commission_id) REFERENCES commissions (id) ON DELETE CASCADE,
  CONSTRAINT fk_usa_earner     FOREIGN KEY (earner_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_usa_user       FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_usa_package    FOREIGN KEY (package_id) REFERENCES packages (id) ON DELETE RESTRICT,
  CONSTRAINT chk_usa_level     CHECK (level BETWEEN 1 AND 10)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

- `source_commission_id` is the triggering referral commission.
- `earner_id` is the upline who earned that commission (`commissions.user_id`).
- `user_id` is the downline who receives the support.
- `base_amount` is the triggering commission amount.
- `rate_pct` is the rate used for this level.
- `pool_amount` is the whole level pool (rate × base).
- `amount` is the recipient's share; zero for a skipped row.
- `ledger_id` is the `ewallet_ledger` row for a credited share.
- `status = 'skipped'` records an ineligible candidate or a zero-cent share; it never moves money.
- `status = 'voided'` is reserved for a later reversal; this plan writes no voided rows.
- The unique key `(source_commission_id, user_id, level)` is the idempotency anchor.

### 2.4 `commissions` stamp columns

| Column | Type | Default | Rule |
|---|---|---|---|
| `upline_support_processed_at` | `DATETIME NULL` | `NULL` | Set when the support pass has run for this commission, even when it paid nothing. |
| `upline_support_total` | `DECIMAL(12,2) NOT NULL` | `0.00` | Sum of credited support for this commission. |

**One-time stamp of existing commissions.** On the first application of migration 033, after adding the columns, run:

```sql
UPDATE commissions
   SET upline_support_processed_at = NOW(),
       upline_support_total = 0.00
 WHERE upline_support_processed_at IS NULL;
```

Guard this with the "column was just added" flag so a re-run never stamps a new commission. This is the no-backfill guarantee: every commission that existed before the feature is marked processed with zero.

### 2.5 `ewallet_ledger.ref_type`

Append `'upline_support'` **last** to the enum in `schema.sql` and in migration 033, and append it last to `WalletService::REF_TYPES`. The two lists must stay identical; the existing P5-T8 test compares them in both directions. MySQL's in-place ENUM append applies when the new value is last.

### 2.6 Settings and seeds

- `seeds/001_settings.sql`: add `('upline_support_enabled', '0')`.
- Migration 033: `INSERT INTO settings (key_name, value) VALUES ('upline_support_enabled', '0') ON DUPLICATE KEY UPDATE key_name = key_name;`
- `seeds/004_packages.sql`: add the three package columns with defaults (`0`, `3`, `3`) to the Package A and B inserts. Seed the ladder for Package A and B: levels 1–3 = `10.000`, `5.000`, `2.000`; levels 4–10 = `0.000`. Use `INSERT ... SELECT ... WHERE NOT EXISTS (SELECT 1 FROM package_upline_support_levels WHERE package_id = p.id)` so a re-run never overwrites an admin's edit.
- Migration 033: for every existing package that has no ladder rows, insert the same default ladder (levels 1–10, 10/5/2 then zeros). The package switch stays off.
- New packages created through the form default to the same values: switch off, levels 3, min directs 3, rates 10/5/2 on levels 1–3 and 0 on 4–10.

### 2.7 Schema, install bundle, reset and installer lists

| File | Change |
|---|---|
| `system/database/schema.sql` | Add the three `packages` columns, the two new tables, the two `commissions` columns, and append `'upline_support'` to the `ewallet_ledger.ref_type` enum. |
| `system/database/install.sql` | **Do not hand-edit.** Regenerate with `php bin/build_install_sql.php` after the schema and seed edits. |
| `system/app/Services/WalletService.php` | Append `'upline_support'` last to `REF_TYPES`. |
| `system/app/Services/DatabaseResetService.php` | Add `package_upline_support_levels` and `upline_support_awards` to `ALL_TABLES`; add `upline_support_awards` to `ZERO_TABLES` and `AUTO_INCREMENT_TABLES`; add `package_upline_support_levels` to the catalogue delete list in `resetCatalogue()` (before `packages`). Keep the ladder on a business reset, like `package_levels`. |
| `system/app/Services/DatabaseInstaller.php` | Add `upline_support_awards` to `TRANSACTIONAL_TABLES`; update `EXPECTED` (`tables_created` +2, `settings_rows` +1, add `upline_support_levels_rows` = 20); add the count query for `package_upline_support_levels`. |

### 2.8 Migration rules

- Safe to run twice.
- No data loss.
- No money movement.
- The migration does not enable any switch.
- The migration does not create any award rows.
- The migration does not change any existing commission amount or status.

---

## 3. Engine — `UplineSupportService`

**New files:** `system/app/Services/UplineSupportService.php`, `system/app/Models/UplineSupportAward.php`.

### 3.1 Entry point and transaction

```php
public function onCommissionAward(int $commissionId, ?PDO $pdo = null): array
```

- Called from `CommissionService::award()` after `Commission::linkLedger()` and before the transaction commits.
- Uses the same PDO connection as the caller. If no transaction is active (a direct test call), the service starts one and commits or rolls back.
- If any step throws, the whole transaction rolls back: the commission row, its wallet credit and every support row. The caller retries.

### 3.2 Steps

1. **Lock the commission row** with `SELECT ... FOR UPDATE`.
2. **Check the row.** It must exist, have `status = 'credited'`, and have `type` in `direct_referral`, `indirect_referral`. Otherwise return without writing.
3. **Replay check.** If `upline_support_processed_at` is not null, return the existing summary. Do not pay again.
4. **Global switch.** If `setting_bool('upline_support_enabled', false)` is false, stamp the commission processed with total `0.00` and return.
5. **Package switch.** Load the source package. If it is missing or `upline_support_enabled != 1`, stamp processed with `0.00` and return.
6. **Ladder.** Load `package_upline_support_levels` for the package, zero-fill levels 1–10, and keep levels 1..`upline_support_levels`. If no used level has a rate above zero, stamp processed with `0.00` and return.
7. **Walk the downline tree** from the earner (`commission.user_id`) for levels 1..`upline_support_levels`:
   - One query per level: `SELECT id, username, is_active, member_status, package_id FROM users WHERE sponsor_id IN (...) AND role = 'member' ORDER BY id ASC`.
   - Keep a visited set that starts with the earner's ID. Add every found member to the level's candidate list and to the next frontier, active or not.
   - Stop when the frontier is empty.
8. **For each level with a rate above zero and at least one candidate:**
   - Compute the active direct count for every candidate in one grouped query (chunk the `IN` list, e.g. 500 IDs per query).
   - Mark a candidate eligible when it passes the four active conditions and its active direct count is at least `upline_support_min_directs`.
   - Compute the pool in centavos (see §3.3).
   - If the pool is zero, write no rows for this level.
   - If the pool is above zero:
     - Sort eligible candidates by `id ASC`.
     - Split the pool (see §3.3).
     - For each candidate in `id ASC` order:
       - Eligible and share > 0: insert a `credited` award, credit the wallet with `WalletService::credit($userId, $share, 'upline_support', $awardId, $note, true)`, and store the ledger ID on the award.
       - Eligible and share = 0: insert a `skipped` award with reason `share rounds to zero`.
       - Ineligible: insert a `skipped` award with reason `inactive` or `needs N active directs (has M)`.
   - A zero-rate level writes no rows and does not stop deeper levels.
9. **Stamp the commission:** `upline_support_processed_at = NOW()`, `upline_support_total = sum of credited amounts`.
10. **Return a summary:** `processed`, `total`, `credited_rows`, `skipped_rows`, `levels` (per-level pool, eligible count, paid total).

### 3.3 Pool and split math

All math is integer centavos.

```php
$baseCents  = (int) round($baseAmount * 100);
$rateMillis = (int) round($ratePercent * 1000);
$poolCents  = intdiv($baseCents * $rateMillis + 50000, 100000);
```

- `ratePercent` is the `DECIMAL(6,3)` value, e.g. `10.000` → `10000` millis.
- `poolCents` rounds half-up to the nearest centavo.
- `poolAmount` stored on the award is `$poolCents / 100`.

Split:

```php
$n         = count($eligible);          // sorted by user id ASC
$share     = intdiv($poolCents, $n);
$remainder = $poolCents % $n;
// recipient index i (0-based): $share + ($i < $remainder ? 1 : 0)
```

- The first `$remainder` eligible downlines by lowest user ID get one extra centavo.
- If `$share` is zero, the first `$remainder` (= `$poolCents`) recipients get one centavo and the rest get zero. Zero-share recipients get a skipped row, not a zero-amount wallet credit.
- The sum of credited shares equals `$poolCents`.

### 3.4 Eligibility query

```sql
SELECT sponsor_id, COUNT(*) AS active_directs
  FROM users
 WHERE sponsor_id IN (?, ?, ...)
   AND role = 'member'
   AND is_active = 1
   AND member_status = 'active'
   AND package_id IS NOT NULL
 GROUP BY sponsor_id
```

- Chunk the `IN` list (e.g. 500 IDs per query).
- A candidate with no row has zero active directs.
- When `upline_support_min_directs = 0`, skip the count comparison; the four active conditions still apply.
- The walk query does not filter by active status. Inactive members are candidates (they get skipped rows) and their downlines are still walked.

### 3.5 Replay, failure and reconcile

- **Replay:** the stamp check returns the existing summary. The unique key `(source_commission_id, user_id, level)` and the wallet idempotency key `(user_id, ref_type, ref_id, type)` are the second and third guards.
- **Failure:** any exception rolls back the whole transaction. No partial award rows, no one-sided wallet credit.
- **Reconcile:** `UplineSupportService::reconcile()` returns `['ok' => bool, 'checked' => int, 'problems' => list<string>]` and checks:
  1. Sum of `upline_support_awards.amount` where `status = 'credited'` equals sum of `ewallet_ledger.amount` where `ref_type = 'upline_support'` and `type = 'credit'`.
  2. Every credited award has its ledger row (`ref_type = 'upline_support'`, `ref_id = award.id`, same user, same amount) and every `upline_support` ledger credit has its credited award.
  3. Every credited award's source commission has `upline_support_processed_at` set and `upline_support_total` equal to the sum of its credited awards.
  4. No award exists for a commission with `upline_support_processed_at IS NULL`.
  5. No credited award has a null or zero `ledger_id`.
  6. No duplicate `(source_commission_id, user_id, level)`.

### 3.6 What the engine never does

- It never calls `CommissionService::award()` or writes a `commissions` row.
- It never debits the earning upline or any member.
- It never changes a package ladder or a switch.
- It never processes an old commission on demand.
- It never pays a skipped or voided commission.
- It never compresses: it does not skip an ineligible downline's level for the next person.
- It never pays a level whose rate is zero.
- It never writes a wallet credit without its award row, or an award row without its wallet credit.

---

## 4. UI and reports

### 4.1 Admin settings

- Add `upline_support_enabled` to `AdminSettingsController::COMMISSION_TOGGLES`, after the indirect referral toggle.
- Label: `Upline Support`.
- Hint: `Company-funded support paid to eligible downlines when an upline earns a package referral commission. Off by default. Set the ladder on each package.`
- Update the Commissions card intro in `views/admin/settings/_commissions.php` to mention Upline Support.
- The switch is saved by the existing Commissions card save path. No new card, no new save button.

### 4.2 Package form

- New partial `views/admin/packages/_upline_support.php`, included from `views/admin/packages/form.php` only when `setting_bool('upline_support_enabled', false)` is true.
- Fields:
  - Package switch: `upline_support_enabled` (checkbox, default off).
  - Levels used: `upline_support_levels` (number 1–10, default 3).
  - Required active directs: `upline_support_min_directs` (number 0–100, default 3; hint: `A downline needs at least this many active direct members to receive a share. 0 disables this filter. Recommended: 3.`).
  - Ladder: 10 percent inputs `upline_support_percent[1..10]` (0–100, step 0.001, default 10 / 5 / 2 / 0 …). Hint: `Each level's pool = rate × the triggering referral commission. The pool is split among eligible downlines at that level. The sum of the used levels must be 100% or less.`
- When the global switch is off, the card is hidden and the controller preserves the stored values (switch, levels, directs, ladder). Turning the global switch off and on again must not wipe a package's configuration.
- Validation in `Package::validateUplineSupport()`:
  - `upline_support_enabled` in `0,1`.
  - `upline_support_levels` required integer 1–10.
  - `upline_support_min_directs` required integer 0–100.
  - Each rate nullable numeric 0–100, max 3 decimals; blank = 0.
  - Sum of rates for levels 1..`upline_support_levels` ≤ 100.
  - If the package switch is on, at least one rate in levels 1..`upline_support_levels` > 0.
- Save the three columns and upsert all 10 ladder rows in the same transaction as the package save.
- New package defaults: switch off, levels 3, directs 3, rates 10/5/2/0.
- Existing package with no ladder rows: zero-fill in the form (do not silently re-seed 10/5/2 after an admin cleared it).
- No new JavaScript is required.

### 4.3 Admin ledger

- `AdminCommissionController`:
  - Add `TAB_UPLINE_SUPPORT = 'upline_support'`.
  - Add it to `tab()`, `context()`, `listFeed()`, and `export()`.
  - Add `uplineSupportContext()` with filters, stats, rows, pager and export URL.
  - Filters: `status` (credited/skipped/voided), `level` (1–10), `package_id`, `from`, `to`, `q` (recipient, earner or source search).
  - Stats: credited total, credited rows, skipped rows, recipients, average, pool total, this month.
  - Export columns: date, source commission ID, earner, earner commission type, earner commission level, base amount, recipient, recipient level, rate %, pool amount, amount, status, reason, ledger ID.
  - Live: reuse the existing `admin.commissions` surface. No new channel.
- Views:
  - `views/admin/commissions/index.php`: add the Upline Support tab entry.
  - New `views/admin/commissions/_upline_support.php`: summary cards, filters, table shell.
  - New `views/admin/commissions/_upline_support_rows.php`: rows and pagination for the live region.
- The tab shows credited and skipped rows. Skipped rows explain why a downline was not paid.

### 4.4 Member statement

- `EarningsController`:
  - Add `TAB_UPLINE_SUPPORT = 'upline_support'`.
  - Add it to `tab()`, `context()`, `feed()`, and `export()`.
  - Add `uplineSupportContext($userId)`.
  - Filters: `level`, `from`, `to`, `q` (source/earner search).
  - Stats: total credited, this month, count, last at.
  - Export columns: date, earner, source commission type, source commission level, base amount, recipient level, rate %, pool amount, amount, ledger ID.
- Views:
  - `views/member/earnings.php`: add Upline Support to the "More statements" menu (it is a secondary stream).
  - New `views/member/earnings/_upline_support.php`: summary cards, level breakdown, filters, rows, pagination, CSV link.
- The member sees only their own credited awards. Skipped rows stay in the admin ledger.
- Wallet labels in `helpers.php`:
  - `wallet_ref_label('upline_support')` → `Upline Support`.
  - `wallet_ref_icon('upline_support')` → `bx-up-arrow-circle` (or another suitable Boxicons icon).
- `commission_type_label()` needs no change: Upline Support is not a `commissions.type`.

### 4.5 Dashboards, reports, health and reconciliation

- **Member dashboard:** `DashboardController` adds `uplineSupportSummary($userId)` (total credited, this month, count, last at) and a tile partial `views/member/dashboard/_upline_support.php`, included in `views/member/dashboard.php`. Show the tile when the global switch is on or the member has at least one credited award; otherwise hide it.
- **Admin dashboard:** `AdminDashboardController` adds the total paid (this month and all time) to the commissions summary.
- **Admin member page:** `AdminMemberController` and `views/admin/members/show.php` add a Upline Support panel (total, count, recent rows, link to the ledger filtered by recipient).
- **Reports:** `Report::uplineSupportSummary($from, $to)` and `Report::uplineSupportByLevel($from, $to)`; `ReportService` adds the stream label and dashboard summary; `views/admin/reports/index.php` adds a Upline Support section (new partial `views/admin/reports/_upline_support.php`).
- **Health:** `HealthService` adds a Upline Support section that checks the two tables and the `upline_support_enabled` setting. A missing table warns with `Apply migration 033_upline_support.sql` and links to `admin/commissions?ledger=upline_support`. Update `ReportViewTest`'s health check count (it currently asserts 15 checks).
- **Wallet reconcile:** `bin/wallet_reconcile.php` adds `(new UplineSupportService())->reconcile()` to `$ok`, the JSON output and the text output.
- **Reset:** covered in §2.7. The ladder is catalogue and kept; the awards are money and emptied.

---

## 5. The phases

> **Gate rule.** Start a phase only when the previous phase's exit gate is green and its tag exists. Fix a failed gate inside the same phase.

### Phase 30A — Schema, defaults and reset lists (inert)

**Goal.** Add the data model and the safe defaults. No engine, no UI, no money.

**Depends on:** nothing.

**Ships:** migration 033, schema, seeds, installer bundle, wallet ref type, reset and installer lists.

**Tasks**

| ID | Task | Files | Done when |
|---|---|---|---|
| P30A-T1 | Write migration 033: package columns, two tables, commission stamp columns, enum append, settings row, one-time stamp of existing commissions, default ladder for existing packages. | `database/migrations/033_upline_support.sql` | Applies twice cleanly on a scratch database; existing commissions are stamped once; no money moves. |
| P30A-T2 | Update `schema.sql` and seeds. | `database/schema.sql`, `database/seeds/001_settings.sql`, `database/seeds/004_packages.sql` | Fresh install has the columns, tables, enum value, setting `'0'`, package defaults and 10/5/2 ladder for A and B. |
| P30A-T3 | Append `'upline_support'` last to `WalletService::REF_TYPES`. | `app/Services/WalletService.php` | P5-T8 enum sync test passes. |
| P30A-T4 | Update reset and installer lists. | `app/Services/DatabaseResetService.php`, `app/Services/DatabaseInstaller.php` | Reset keeps the ladder, empties the awards, resets the auto-increment; installer expects 44 tables, 92 settings, 20 ladder rows. |
| P30A-T5 | Regenerate the install bundle. | `database/install.sql` | `php bin/build_install_sql.php --check` exits 0. |
| P30A-T6 | Add migration and seed tests. | `tests/Cases/MigrationTest.php`, `InstallSqlTest.php`, `InstallTest.php`, `SeedParityTest.php`, `DbResetTest.php`, `WalletTest.php` | Tests cover the new columns, tables, enum, setting, defaults, idempotency and reset behavior. |

**Exit gate**

```
php tests/run.php Migration
php tests/run.php InstallSql
php tests/run.php Install
php tests/run.php SeedParity
php tests/run.php DbReset
php tests/run.php Wallet
php bin/build_install_sql.php --check
php bin/wallet_reconcile.php
```

- All named groups pass.
- Migration 033 applies twice on a scratch database without error.
- A fresh install and a migrated database have the same schema for the new objects.
- Defaults verified: global switch `'0'`, package switch `0`, levels `3`, directs `3`, rates `10/5/2/0…`.
- No application behavior changes; no money moves.

**Tag:** `p30a-schema`.

**Not in this phase:** settings UI, package form, engine, hook, statements, reports.

---

### Phase 30B — Admin settings and package form (inert)

**Goal.** Let an admin see and edit the switches and the ladder. No engine yet, so even a switched-on package pays nothing.

**Depends on:** 30A.

**Ships:** global switch in the Commissions card; Upline Support card on the package form; validation; defaults; hidden-card preservation.

**Tasks**

| ID | Task | Files | Done when |
|---|---|---|---|
| P30B-T1 | Add `upline_support_enabled` to the Commissions card. | `app/Controllers/AdminSettingsController.php`, `views/admin/settings/_commissions.php` | The toggle renders, saves and defaults to off; the card intro mentions Upline Support. |
| P30B-T2 | Add package model support: columns, validation, ladder read/write, defaults. | `app/Models/Package.php` | `validateUplineSupport()` covers ranges, sum ≤ 100, switch-on needs a rate; `uplineSupportLevels()` zero-fills; save upserts 10 rows in the package transaction. |
| P30B-T3 | Add the package form card and controller wiring. | `app/Controllers/AdminPackageController.php`, `views/admin/packages/form.php`, new `views/admin/packages/_upline_support.php` | Card shows only when the global switch is on; hidden card preserves stored values; new package defaults are 0 / 3 / 3 / 10-5-2-0. |
| P30B-T4 | Add tests. | `tests/Cases/SettingsPageTest.php`, `SettingsTest.php`, `PackageTest.php`, `PackageViewTest.php`, `AdminPackageLiveTest.php` | Tests cover the toggle, card visibility, defaults, validation errors, save, and hidden-card preservation. |

**Exit gate**

```
php tests/run.php SettingsPage
php tests/run.php Settings
php tests/run.php Package
php tests/run.php PackageView
php tests/run.php AdminPackageLive
php bin/build_install_sql.php --check
php bin/wallet_reconcile.php
```

- All named groups pass.
- Manual check on a scratch database: the global switch is off by default; the package card is hidden; turning the global switch on shows the card; saving a package with the defaults stores 10/5/2; turning the global switch off hides the card and keeps the stored values.
- No engine hook exists; no money moves even when both switches are on.

**Tag:** `p30b-settings`.

**Not in this phase:** engine, trigger, statements, reports.

---

### Phase 30C — Engine and award model (not wired)

**Goal.** Build and prove the calculation, eligibility, pool split, persistence and reconciliation. Do not call it from the activation path yet.

**Depends on:** 30A, 30B.

**Ships:** `UplineSupportService`, `UplineSupportAward`, the engine test group.

**Tasks**

| ID | Task | Files | Done when |
|---|---|---|---|
| P30C-T1 | Write `UplineSupportService` with `onCommissionAward()`, the downline walk, the eligibility query, the pool split, the award rows, the wallet credits, the stamp and `reconcile()`. | new `app/Services/UplineSupportService.php` | The service follows §3 exactly. |
| P30C-T2 | Write `UplineSupportAward` for reads, filters, totals and export rows. | new `app/Models/UplineSupportAward.php` | The model returns credited and skipped rows, per-level totals and per-member totals. |
| P30C-T3 | Add the engine test group. | new `tests/Cases/UplineSupportTest.php` | Tests cover: pool math and half-up rounding; odd-centavo split by lowest ID; 3 eligible vs 10 eligible; eligibility filter; required directs 0; no compression; levels used; zero-rate levels; global switch off; package switch off; replay; no cascade; no backfill; zero-share skipped row; failure rollback; reconcile. |

**Exit gate**

```
php tests/run.php UplineSupport
php tests/run.php Commission
php tests/run.php CommissionIndirect
php bin/wallet_reconcile.php
```

- `UplineSupport` passes all cases.
- `Commission` and `CommissionIndirect` still pass unchanged.
- `wallet_reconcile` exits 0.
- `git diff` shows no call to `UplineSupportService` from `CommissionService` yet.
- No production path can move support money.

**Tag:** `p30c-engine`.

**Not in this phase:** the `CommissionService` hook, statements, reports.

---

### Phase 30D — Trigger wiring (behind switches)

**Goal.** Connect the engine to the package referral award path. This is the first phase that can move money, and only when both switches are on.

**Depends on:** 30C.

**Ships:** the hook in `CommissionService::award()`, end-to-end activation tests, replay and rollback tests.

**Tasks**

| ID | Task | Files | Done when |
|---|---|---|---|
| P30D-T1 | Call `UplineSupportService::onCommissionAward($commissionId)` after `Commission::linkLedger()` and before commit. | `app/Services/CommissionService.php` | Direct and indirect referral awards both trigger support; skipped/voided awards do not. |
| P30D-T2 | Add the end-to-end activation test group. | new `tests/Cases/UplineSupportActivationTest.php` | Tests cover: switches off → stamp set, zero rows, zero credits; switches on → expected awards and credits; direct and indirect triggers; replay; no backfill; no cascade; failure rollback; package switch off; global switch off; eligibility filter; no compression; levels used; zero-rate levels. |
| P30D-T3 | Update the `CommissionService` docblock and the `Commission` model read helpers. | `app/Services/CommissionService.php`, `app/Models/Commission.php` | The docblock names Upline Support and the stamp; the model exposes the stamp fields. |

**Exit gate**

```
php tests/run.php UplineSupport
php tests/run.php UplineSupportActivation
php tests/run.php Commission
php tests/run.php CommissionIndirect
php tests/run.php AdminActivationLive
php bin/wallet_reconcile.php
```

- All named groups pass.
- Scratch QA: with both switches off, a package activation writes no `upline_support_awards` rows and no `upline_support` ledger rows, and the commission is stamped processed with 0.
- Scratch QA: with both switches on, a package activation pays the expected support for the direct and indirect commissions; a replay pays nothing more.
- `wallet_reconcile` exits 0.

**Tag:** `p30d-trigger`.

**Not in this phase:** statements, reports, dashboards.

---

### Phase 30E — Statements, exports and wallet labels

**Goal.** Let the admin and the member see the awards, filter them and export them.

**Depends on:** 30D.

**Ships:** admin Upline Support tab, member Upline Support statement, CSV exports, wallet labels and icons, live updates.

**Tasks**

| ID | Task | Files | Done when |
|---|---|---|---|
| P30E-T1 | Add the admin ledger tab, filters, stats, rows, live feed and export. | `app/Controllers/AdminCommissionController.php`, `views/admin/commissions/index.php`, new `views/admin/commissions/_upline_support.php`, new `views/admin/commissions/_upline_support_rows.php` | The tab renders credited and skipped rows; filters and export work; the live feed refreshes the tab. |
| P30E-T2 | Add the member statement, filters, stats, rows, live feed and export. | `app/Controllers/EarningsController.php`, `views/member/earnings.php`, new `views/member/earnings/_upline_support.php` | The member sees only their own credited awards; filters and export work; the live feed refreshes the tab. |
| P30E-T3 | Add the wallet labels and icons. | `app/helpers.php` | `wallet_ref_label('upline_support')` returns `Upline Support`; the icon renders on wallet and ledger pages. |
| P30E-T4 | Add view and export tests. | new `tests/Cases/UplineSupportViewTest.php`, `tests/Cases/WalletViewTest.php`, `tests/Cases/MemberEarningsLiveTest.php` | Tests cover both tabs, filters, totals, CSV columns, live fragments and wallet labels. |

**Exit gate**

```
php tests/run.php UplineSupportView
php tests/run.php WalletView
php tests/run.php MemberEarningsLive
php tests/run.php AdminCommissionLive
php bin/wallet_reconcile.php
```

- All named groups pass.
- Manual read on a scratch database: the admin tab shows credited and skipped rows with the right totals; the member tab shows only the member's credited rows; both CSV files match the screen; the wallet statement shows `Upline Support`.
- No schema change.

**Tag:** `p30e-statements`.

**Not in this phase:** dashboards, reports, health, reconcile CLI.

---

### Phase 30F — Reports, dashboards, health and reconciliation

**Goal.** Add the stream to the places an operator and a member look for totals, and add the health and reconcile checks.

**Depends on:** 30D (and 30E for the links).

**Ships:** member dashboard tile, admin dashboard total, admin member panel, report section, health check, wallet reconcile section.

**Tasks**

| ID | Task | Files | Done when |
|---|---|---|---|
| P30F-T1 | Add report queries and the report section. | `app/Models/Report.php`, `app/Services/ReportService.php`, `views/admin/reports/index.php`, new `views/admin/reports/_upline_support.php` | The report shows credited total, rows, recipients, skipped rows, pool total and per-level totals for the date range. |
| P30F-T2 | Add the member dashboard tile. | `app/Controllers/DashboardController.php`, `views/member/dashboard.php`, new `views/member/dashboard/_upline_support.php` | The tile shows total credited, this month and count; it links to `/earnings?ledger=upline_support`; it is hidden when the stream is off and the member has no awards. |
| P30F-T3 | Add the admin dashboard total and the admin member panel. | `app/Controllers/AdminDashboardController.php`, `app/Controllers/AdminMemberController.php`, `views/admin/members/show.php`, new `views/admin/members/_upline_support.php` | The admin dashboard shows the total; the member page shows the member's total, count and recent rows. |
| P30F-T4 | Add the health check and the reconcile CLI section. | `app/Services/HealthService.php`, `bin/wallet_reconcile.php`, `tests/Cases/ReportViewTest.php` | Health checks the two tables and the setting; `wallet_reconcile` includes Upline Support in its exit code, JSON and text; the health count test is updated. |
| P30F-T5 | Add report, dashboard, health and reconcile tests. | new `tests/Cases/UplineSupportReportTest.php`, new `tests/Cases/UplineSupportReconcileTest.php`, `tests/Cases/MemberDashboardLiveTest.php`, `tests/Cases/AdminDashboardLiveTest.php`, `tests/Cases/AdminMemberLiveTest.php` | Tests cover totals, per-level rows, the tile, the member panel, health pass/warn and reconcile pass/fail. |

**Exit gate**

```
php tests/run.php UplineSupportReport
php tests/run.php UplineSupportReconcile
php tests/run.php MemberDashboardLive
php tests/run.php AdminDashboardLive
php tests/run.php AdminMemberLive
php tests/run.php ReportView
php bin/wallet_reconcile.php
```

- All named groups pass.
- `wallet_reconcile` exits 0 and prints the Upline Support section.
- The report totals equal the sum of the admin ledger rows for the same date range.
- The reset dry-run includes the new tables in the right lists (ladder kept, awards emptied).

**Tag:** `p30f-reports`.

**Not in this phase:** QA pack, docs, release.

---

### Phase 30G — QA pack and manual run

**Goal.** Write the manual QA pack and run it on a scratch database.

**Depends on:** 30E, 30F.

**Ships:** `docs/qa/phase-30-upline-support.md`, evidence index, QA README row.

**Tasks**

| ID | Task | Files | Done when |
|---|---|---|---|
| P30G-T1 | Write the QA pack with sections A–G (about 35 checks). | new `docs/qa/phase-30-upline-support.md` | Every check names the rule, the screen or command, the expected result and the evidence file. |
| P30G-T2 | Create the evidence index. | new `docs/qa/evidence/phase-30/README.md` | The index lists every evidence file the pack names. |
| P30G-T3 | Add the Phase 30 row to the QA README. | `docs/qa/README.md` | The row names the phase, the check count and the evidence folder. |
| P30G-T4 | Run the pack on a scratch database. | evidence files | A tester who did not write the code runs the pack on `ecowealth_sneat_qa30`; every check passes or has a recorded deviation. |

**QA sections**

- **A — Defaults and switches (6 checks):** global off, package off, levels 3, directs 3, ladder 10/5/2/0, sum cap and switch-on validation.
- **B — Settings and package form (5 checks):** card hidden when global off, values preserved, card visible when on, save and validation, settings toggle.
- **C — Engine and eligibility (10 checks):** direct trigger, indirect trigger, pool split, odd centavos, eligibility filter, required directs 0, no compression, levels used, zero-rate levels, no cascade, no backfill, replay.
- **D — Statements and exports (5 checks):** admin tab, member tab, wallet label, CSV exports, live refresh.
- **E — Reports, dashboards, health and reconcile (5 checks):** member dashboard, admin report, member panel, health, wallet reconcile.
- **F — Install, migration and reset (3 checks):** fresh install defaults, migration idempotency, reset keeps the ladder and empties the awards.
- **G — Safety (3 checks):** switches off → no money; switch off after awards → old awards stay, new awards stop; sum cap refusal.

**Exit gate**

- The QA pack is executed on `ecowealth_sneat_qa30` by a tester who did not write the code.
- Every check passes or has a recorded deviation with an owner.
- The evidence index is complete.
- The automated groups named in 30E and 30F still pass.

**Tag:** `p30g-qa`.

**Not in this phase:** docs, phase log, release tag.

---

### Phase 30H — Docs, phase log and release

**Goal.** Document the stream for operators, record the phase, add the release guards and tag the release.

**Depends on:** 30G.

**Ships:** operator docs, spec section, phase log, release test, release tag.

**Tasks**

| ID | Task | Files | Done when |
|---|---|---|---|
| P30H-T1 | Update the admin guide. | `docs/admin-guide.md` | A new section explains the global switch, the package card, the defaults, the admin ledger and the member statement. |
| P30H-T2 | Update the runbook. | `docs/runbook.md` | The runbook explains how to enable, monitor, reconcile and disable Upline Support; it says there is no backfill. |
| P30H-T3 | Add the stream to the comp-plan add-ons. | `docs/comp-plan_addons.md` | A short Upline Support section records the rules, the defaults and the link to this plan. |
| P30H-T4 | Update the system README and deploy notes. | `system/README.md`, `docs/deploy.md` | The settings table, stream list and migration 033 step are current. |
| P30H-T5 | Add the phase log entry. | `docs/phase-log.md` | The entry records what changed, the tests, the docs and the QA result. |
| P30H-T6 | Add the release guard test. | new `tests/Cases/UplineSupportReleaseTest.php` | The test checks migration 033, the schema and install bundle, the defaults, the enum sync, the docs, the QA pack and the phase log entry. |
| P30H-T7 | Run the release checks and tag. | — | The release gate is green; tag `p30-release`. |

**Exit gate**

```
php tests/run.php UplineSupportRelease
php tests/run.php UplineSupport
php tests/run.php UplineSupportActivation
php tests/run.php UplineSupportView
php tests/run.php UplineSupportReport
php tests/run.php UplineSupportReconcile
php bin/build_install_sql.php --check
php bin/wallet_reconcile.php
```

- All named groups pass.
- The full suite is run and recorded. Any failure is listed with its cause; no new failure is caused by Phase 30.
- The smoke script is run if the environment allows it; any pre-existing failure is recorded, not hidden.
- The QA pack is signed.
- The docs and phase log are updated.
- `APP_PHASE` is unchanged (still 27).
- Tag `p30-release`.

**Tag:** `p30-release`.

---

## 6. Test map

| Test group | Phase | What it proves |
|---|---|---|
| `Migration` | 30A | Migration 033 applies twice; columns, tables, enum, setting and defaults exist. |
| `InstallSql` | 30A | The install bundle matches the schema and seeds. |
| `Install` | 30A | A fresh install has the expected table, setting and ladder counts. |
| `SeedParity` | 30A | Seeds and migrations agree. |
| `DbReset` | 30A | The ladder is kept, the awards are emptied, the auto-increment is reset. |
| `Wallet` | 30A | `REF_TYPES` and the enum match in both directions. |
| `SettingsPage`, `Settings` | 30B | The global switch renders, saves and defaults to off. |
| `Package`, `PackageView`, `AdminPackageLive` | 30B | The package card, validation, defaults and hidden-card preservation. |
| `UplineSupport` | 30C | The engine math, eligibility, split, replay, no cascade, no backfill and reconcile. |
| `UplineSupportActivation` | 30D | The activation path triggers support for direct and indirect commissions; switches off means no money. |
| `Commission`, `CommissionIndirect` | 30C, 30D | The existing referral rules are unchanged. |
| `UplineSupportView` | 30E | The admin and member tabs, filters, totals, CSV and live fragments. |
| `WalletView`, `MemberEarningsLive`, `AdminCommissionLive` | 30E | The wallet label and the live surfaces. |
| `UplineSupportReport` | 30F | The report totals and per-level rows. |
| `UplineSupportReconcile` | 30F | The reconcile passes on a clean fixture and fails on a broken one. |
| `MemberDashboardLive`, `AdminDashboardLive`, `AdminMemberLive`, `ReportView` | 30F | The dashboard tiles, member panel and health count. |
| `UplineSupportRelease` | 30H | The release guards. |

---

## 7. Rollback and operations

- **Disable:** turn `upline_support_enabled` off in the Commissions card. New commissions are stamped processed with zero and pay nothing. Existing awards and wallet credits stay.
- **Per package:** turn the package switch off. New commissions from that package pay nothing; other packages are unaffected.
- **Rollback the code:** the schema is additive. Old code ignores the new columns and tables. The `upline_support` enum value stays; old code never writes it. Do not drop the tables or columns on a live database without a backup.
- **Reconcile:** `php bin/wallet_reconcile.php` must exit 0. It now includes the Upline Support section.
- **No backfill:** turning the switch on never pays old commissions. This is by design.
- **No cascade:** support credits never trigger support. Do not add a hook from the support credit path.
- **Never edit a credited award or its ledger row.** A correction is a new audited event, not an edit.

---

## 8. Out of scope and never

| Out of scope | Why |
|---|---|
| Full-rate payout per downline | Unbounded; the pool rule is the agreed shape. |
| Compression | The agreed rule walks through ineligible downlines. |
| Cascade | Support awards never trigger support. |
| Backfill | Old commissions are stamped processed with zero. |
| Changes to the direct or indirect referral rules | The existing streams stay unchanged. |
| Changes to other streams | Repeat purchase, Royalty, Team Harvest, General Harvest and binaries are not touched. |
| `APP_PHASE` bump | Phase 29 left it at 27; this plan does not change it. |
| New JavaScript framework or build step | The card and tabs are server-rendered. |

| Never | Because |
|---|---|
| Deploy 30D without 30A–30C | The tables, defaults or engine would be missing. |
| Turn the global switch on before 30D is deployed | Nothing would pay, and the stamp would mark new commissions processed with zero. |
| Pay a level with a zero rate | Zero-rate levels write no rows and do not stop deeper levels. |
| Pay a skipped or voided commission | Only credited referral commissions trigger support. |
| Write a wallet credit without its award row | The transaction and the reconcile forbid one-sided state. |
| Process an old commission on demand | No backfill. |
| Lower the default required directs below 3 without a new decision | The simulation shows the cost rises sharply. |
| Raise the sum of used-level rates above 100% | The validation refuses it. |

---

## 9. Decisions recorded

| # | Decision | Choice |
|---|---|---|
| D-30-1 | Payout shape | One pool per level, split among eligible downlines at that level. |
| D-30-2 | Funding | Company-funded; the earning upline keeps 100% of the commission. |
| D-30-3 | Trigger scope | Package referral commissions only: every credited direct and indirect referral award. |
| D-30-4 | Safe defaults | Global switch off; package switch off; 3 levels; 3 required active directs; 10% / 5% / 2% on levels 1–3; 0% on levels 4–10; sum cap 100%. |
| D-30-5 | No compression, no cascade, no backfill | As stated in §1.5. |
| D-30-6 | Eligibility check time | At payout time. |
| D-30-7 | Rounding | Integer centavos; half-up pool; odd centavos to lowest user IDs. |
| D-30-8 | Phase order | 30A → 30B → 30C → 30D → 30E → 30F → 30G → 30H; each phase is cleared before the next starts. |
