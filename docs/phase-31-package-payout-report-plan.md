# EcoWealth — Phase 31: Package payout & set-aside report implementation plan

**Status:** proposed — implementation has not started.
**Date:** 2026-12-29
**Audience:** the developer, the tester, and whoever signs each phase.
**Related:** [`phase-log.md`](phase-log.md), [`admin-guide.md`](admin-guide.md), [`runbook.md`](runbook.md), [`qa/README.md`](qa/README.md), [`qa/sign-off-sheet.md`](qa/sign-off-sheet.md), [`comp-plan_addons.md`](comp-plan_addons.md).

> **How to use this plan.** Work on one phase at a time. Start a phase only when the previous phase's exit gate is green, its evidence is filed, and its tag exists. If a gate fails, fix the problem inside that phase and re-run the gate. Do not carry a red or unverified gate into the next phase. Every phase must leave the application deployable and the named test groups green.

---

## 0. In one page

### 0.1 Goal

Give the admin one read-only report that:

1. lists **one row per successful, fully paid package activation** (whether paid by registration code, e-wallet, or an approved GCash/Maya/bank proof);
2. shows what that activation actually paid or still owes across every package-triggered stream — direct referral, indirect referral, Upline Support, and package binary;
3. shows the **configured payout ceiling** that applied at purchase time (direct + indirect + Upline Support) separately from actual payouts;
4. expresses both actual payouts and the configured ceiling as a **percentage of that purchase's pay-in** (`activations.amount`), so every row answers "how much of this pay-in should be set aside?";
5. shows cumulative pay-ins, cumulative payouts, and a cumulative reserve ratio across the filtered set;
6. shows skipped/due-but-unpaid amounts as an audit note, never as money;
7. provides a clean per-purchase log with filters and CSV export.

### 0.2 What the report will and will not claim

| Number | Meaning | In money totals? |
|---|---|---|
| **Actual committed** | Credited direct + indirect commissions, credited Upline Support, and package binary credited net of reversals, plus any attributable pending binary award. | Yes — headline "Recorded payouts / set aside". |
| **Configured ceiling** | Snapshot at completion of the maximum direct + enabled indirect levels + Upline Support pool ceiling allowed by the settings and package ladder in force at that instant. Binary is excluded because it is not deterministic per purchase. | Shown separately. Never added to actual. |
| **Reserve ratio (% of pay-in)** | Per activation and cumulative: actual committed ÷ pay-in, and configured ceiling ÷ pay-in, where pay-in is the collected package amount (`activations.amount`). Displayed alongside the absolute amounts. Binary stays outside the ceiling ratio and has its own actual ratio. Zero pay-in displays `n/a`. | Yes — this is the "how much of each pay-in to set aside" percentage. |
| **Skipped / due-but-unpaid** | Skipped referral commissions (their due amount) and unallocated Upline Support pools (distinct per commission + level, never repeated skipped-row pool amounts). | No — audit only. |
| **Package binary — actual only** | Binary pairing depends on tree state, placement, daily caps, hold, and reversals. No fabricated per-purchase ceiling. | Included in actual; excluded from ceiling. |
| **Team / General Harvest** | Qualification is triggered by the first approved purchase, but board payouts are shared and cannot be attributed to one activation. | No — shown only as a first-purchase/upgrade marker if useful; existing harvest reports remain authoritative. |

**Recommended headline presentation (to be ratified in 31A):** show both *Recorded payouts (actual committed)* and *Set-aside ceiling (configured maximum, snapshot)* with a capture-coverage count, each with its percentage of pay-in, plus the cumulative ratio for the filtered pay-ins. Do not blend them into one "potential payout" number.

**What the report does and does not guarantee:** it gives the admin a per-pay-in set-aside percentage for the deterministic package-payout streams and a running cumulative reserve ratio, which is the visibility needed to run a reserve policy. It is decision-support, not a solvency guarantee: binary payouts are actual-only (not capped per purchase), harvest boards are pooled separately, and future rule changes affect only future snapshots.

### 0.3 The phases

| Phase | Name | Builds on | Schema change | Writes money? | Tag |
|---|---|---|---|---|---|
| **31A** | Contract, definitions, and baseline audit | — | no | no | `p31a-contract` |
| **31B** | Read-only per-activation read model (actual, skipped, pay-in ratios) | 31A | no | no | `p31b-readmodel` |
| **31C** | Immutable completion snapshot, configured ceiling and ceiling ratios | 31B | yes — additive table | no (snapshot write inside the existing completion transaction) | `p31c-snapshot` |
| **31D** | Admin report page, activation detail, and CSV export | 31B, 31C | no | no | `p31d-admin-report` |
| **31E** | Reconciliation CLI, health coverage, optional labelled backfill, performance | 31D | only if profiling requires an index | no | `p31e-integrity` |
| **31F** | Full QA pack, documentation, evidence, and release sign-off | 31E | no | no | `p31-release` |

**No phase changes commission, Upline Support, or binary payout math.** The only write added to the money path is the snapshot row in the same transaction as an existing completion; it does not move wallet money.

### 0.4 The gate rule

A phase is complete only when:

1. every command in its **Exit gate** passes;
2. the evidence is saved under `docs/qa/evidence/phase-31/<phase>/`;
3. the phase log/docs are updated for that phase (where applicable);
4. the phase tag exists;
5. the tester records the result in the phase QA note.

**If any item fails, the next phase does not start.** Fix inside the current phase and re-run the gate.

---

## 1. Terms and source-of-truth rules

### 1.1 What counts as a completed paid package entry

A **completed paid package entry** is an `activations` row where:

```sql
status = 'approved' AND commission_processed_at IS NOT NULL
```

This covers:

- registration-code activation (`payment_method = 'code'`) — completed immediately;
- e-wallet activation (`payment_method = 'ewallet'`) — completed immediately after the wallet debit;
- manual GCash/Maya/bank proof (`payment_method IN ('gcash','maya','bank')`) — completed only after the admin approves it.

Excluded:

- `pending_payment`, `pending_review`, `rejected`, `cancelled`;
- `approved` rows without `commission_processed_at` (incomplete processing; baseline audit must quantify these);
- repeat product orders, top-ups, transfers, and other non-package money (they have their own reports).

The **completion instant** is `commission_processed_at`. All date filters and cumulative buckets group by this instant. Stream awards attributed to the activation are included regardless of whether a later stream event (for example a binary award on hold or a reversal) happened in a later period.

The **pay-in** for a package entry is the collected amount on the activation row, `activations.amount` — the money the member actually paid for that package at that time. It is not `packages.price` (which can be edited later) and not `product_value`.

### 1.2 Attribution rules

- Direct and indirect commissions: `commissions.activation_id`.
- Upline Support: `upline_support_awards.source_commission_id` → `commissions.id` → `commissions.activation_id`. Only commissions that actually triggered a support pass count; skipped commissions trigger none.
- Package binary: `binary_awards` where `source = 'activation'` and `activation_id = activations.id`. Reversal/void treatment follows the existing `Report::packageBinarySummary()` / ledger rules, including `reversed_amount`, so the report does not treat reversed money as still owed.
- Payment method, package price, reviewer, and reference come from `activations`.
- Never join commissions and Upline Support in one flat query without pre-aggregating each stream per activation; a flat join fans out rows and double-counts money. The read model must aggregate each stream independently, then combine by activation ID.

### 1.3 Reversals, voids, and legacy data

- `commissions.status IN ('credited','skipped','voided')` and `upline_support_awards.status IN ('credited','skipped','voided')` are explicit. Only `credited` counts as actual; `skipped` is audit-only; `voided` is excluded.
- Binary net treatment must be pinned by tests against the existing binary summary/reversal code, including partial recovery (`reversed_amount`) and shortfall.
- Historical completed activations have no settings snapshot. The report never fabricates one. They show **Configured ceiling: not captured** while actual payouts remain complete from the ledgers. The optional backfill in 31E, if approved, must label its rows as `backfilled_current_config`, never as `captured`.

### 1.4 Percentage of pay-in (the set-aside ratio)

- **Per-activation actual ratio** = `actual committed / activation.amount × 100`.
- **Per-activation configured ceiling ratio** = `configured_ceiling / activation.amount × 100`; `null` ("Not captured") when the activation has no snapshot; `n/a` when `activation.amount <= 0`.
- **Cumulative actual ratio** = `sum(actual committed for filtered rows) / sum(activation.amount for filtered rows) × 100`.
- **Cumulative configured ceiling ratio** = `sum(configured_ceiling for filtered captured rows) / sum(activation.amount for those same captured rows) × 100`. The denominator must cover the same captured rows only; missing-snapshot rows are excluded from, and displayed as a coverage count beside, the ceiling ratio.
- Ratios are computed from unrounded centavo-precise sums and displayed to 2 decimal places. Never average or sum per-row rounded percentages.
- Binary actual payouts are included in the actual ratio; binary is excluded from the configured ceiling ratio because it cannot be bounded from one purchase. The detail/summary must label this explicitly so the two percentages are not misread as like-for-like.

---

## 2. Phase 31A — Contract, definitions, and baseline audit

**Purpose:** lock the wording, formulas, labels, and baseline numbers before writing code. No application code changes in this phase.

### Deliverables

- Fill the **Decision record** section (§8) with the approved options:
  - headline labels and which number is primary;
  - exact formulas for actual committed, pending binary, skipped/due, configured ceiling, pay-in, and the per-purchase and cumulative percentages of pay-in;
  - reversal treatment;
  - date attribution rule;
  - rounding/precision and zero-pay-in behaviour for ratios;
  - whether the report lives under Reports as a dedicated page (`/admin/reports/package-payouts`) and links from Commissions;
  - CSV column set (including pay-in and % columns).
- Write three **worked examples** by hand against seeded/current configuration (for example: Package A with no chain, Package A with a full 10-level chain + Upline Support on, and a binary-enabled activation with a reversal). Each stream amount and each pay-in percentage (per-row and cumulative) must be calculated independently and checked against the award rows.
- Capture a baseline on the development database:
  - counts of completed activations split by `code`, `ewallet`, `gcash`, `maya`, `bank`, plus count of `approved` with null `commission_processed_at`;
  - totals in `commissions` by status/type/level, `upline_support_awards` by status, and `binary_awards` (`source = 'activation'`) by status/reversed amount for a fixed window;
  - comparison of those totals with the existing Reports/Commissions totals for the same window, with any difference explained;
  - baseline result of `php tests/run.php`, `php bin/wallet_reconcile.php`, and `php bin/build_install_sql.php --check`.

### Exit gate (QA)

- [x] All decisions in §8 are named, owned, and dated. (D-31-1..D-31-8: DeepSeek, 2026-12-29.)
- [x] All three worked examples reconcile to their source rows with no unexplained centavo difference, and their percentage-of-pay-in figures are independently verified. (`02-worked-example-1-no-chain.txt`, `03-worked-example-2-full-chain.txt`, `04-worked-example-3-binary-reversal.txt`; all PASS, 0.00 difference.)
- [x] Baseline evidence is saved in `docs/qa/evidence/phase-31/31a/` (baseline queries/output and existing-suite result). (`01-baseline-audit.txt`, `05-build-install-sql-check.txt`, `06-wallet-reconcile.txt`, `07-full-suite.txt`, `README.md`.)
- [x] Full suite, `wallet_reconcile`, and `build_install_sql --check` are green at baseline (or a pre-existing failure is listed, proven unrelated, and signed off before 31B). (All exit 0; see evidence files 05-07.)
- [x] No application files changed beyond `docs/`. (`git diff --name-only` limited to `docs/`.)
- [x] Tag `p31a-contract`. (Created at the 31A docs/evidence commit.)

**Stop rule:** 31B does not start until the formulas and labels are signed. Changing a formula later requires a new decision and a re-run of every later phase gate.

---

## 3. Phase 31B — Read-only per-activation read model

**Purpose:** build the single source of truth for per-activation figures, with no UI and no schema change. Everything later reads this model rather than re-implementing SQL.

### Deliverables

- New read model, provisionally `system/app/Models/PackagePayoutReport.php`, with:
  - `perActivation(array $filters, int $page, int $perPage): array` — one row per completed activation with activation/member/package/method/pay-in (`activations.amount`)/reviewer/completion time, direct credited/skipped, indirect credited/skipped/levels, Upline Support credited/skipped/unallocated pool, binary points/credited/pending/reversed, actual committed total, actual ratio % of pay-in, skipped/due total, and a first-purchase/upgrade marker; configured ceiling and ceiling ratio arrive as `null` placeholders until 31C;
  - `summary(array $filters): array` — count of completed activations, gross package amount (pay-ins), total actual committed with per-stream breakdown, cumulative actual ratio % of pay-ins, total pending, total skipped/due, binary reversal/shortfall figures, and (until 31C) a placeholder for ceiling coverage and ceiling ratio;
  - `findActivation(int $activationId): ?array` — header + per-recipient detail lines for direct, indirect, Upline Support, and binary, with status/reason;
  - `filters`: inclusive date range on `commission_processed_at`, package ID, payment method, and member search; sort completion descending then activation ID descending.
- Query implementation uses independent pre-aggregated subqueries/derived tables per stream; no flat multi-stream joins.
- New tests `system/tests/Cases/PackagePayoutReportTest.php`:
  - fixture coverage for code, e-wallet, manual approve, manual reject/pending (must not appear), direct-only, full 10-level indirect, disabled switches, zero levels, skipped sponsor, Upline Support on/off/skipped/multi-candidate split, package binary on/off/pending/reversed;
  - date-boundary and date-attribution tests (binary paid later still belongs to the activation's completion date);
  - filter and pagination tests;
  - ratio tests: per-row and cumulative percentages of pay-in, special characters (`n/a` for zero pay-in), rounding from unrounded sums (a fixture where averaging rounded row percentages gives a different answer), and denominator scoping (cumulative ratio uses the same filtered rows);
  - **parity tests**: for the same window, report totals for direct/indirect commissions, Upline Support, and package binary equal the existing `Report`/ledger totals (with any known definitional difference explicitly tested and documented);
  - sum of page rows equals summary; skipped/due never leaks into actual committed.
- No route, view, controller, migration, or write to any table.

### Exit gate (QA)

Run from `system/`:

- [x] `php tests/run.php PackagePayoutReport` — all green. (13/13 cases passed, 0 failed, exit 0; `01-targeted-tests.txt`.)
- [x] Parity assertions against existing report/ledger queries pass on the fixture window. (Commissions, Upline Support, package binary and wallet ledger parity pass; documented definitional differences tested in `01-targeted-tests.txt` and `02-parity-assertions.txt`.)
- [x] `php tests/run.php` — full suite green. (2074/2074 cases passed, 0 failed, exit 0; `03-full-suite.txt`.)
- [x] `php bin/build_install_sql.php --check` exits 0. (`04-build-install-sql-check.txt`.)
- [x] `php bin/wallet_reconcile.php` exits 0. (`05-wallet-reconcile.txt`.)
- [x] `git diff` shows only the read model, its tests, and QA evidence. (`06-scope-check.txt`; plus Phase 31 plan/log documentation.)
- [x] Evidence saved in `docs/qa/evidence/phase-31/31b/`. (`README.md` and `01`–`06` files.)
- [x] Tag `p31b-readmodel`. (Created at the 31B commit.)

**Stop rule:** do not proceed to snapshot capture if any stream total disagrees with its existing ledger/report without a signed explanation in 31A.

---

## 4. Phase 31C — Completion snapshot and configured ceiling

**Purpose:** persist exactly which settings and package ladder applied when each activation completed, so the configured ceiling is historically stable even after packages or admin settings are edited.

### Deliverables

- Additive migration (next free number, `034_activation_payout_snapshots.sql` at time of writing) creating one row per activation:
  - `activation_id` primary key and FK to `activations(id)` (restrict/cascade chosen to match repo conventions; no seed data);
  - `basis ENUM('captured','backfilled_current_config')` (only `captured` is written in this phase);
  - `config_version` (snapshot schema version);
  - `captured_at`;
  - `direct_ceiling`, `indirect_ceiling`, `upline_ceiling`, `configured_ceiling` (DECIMAL money fields, computed from the snapshot inputs);
  - `config_json` holding the exact inputs: relevant global switches/limits, package direct/indirect config and ladders, Upline Support global/package config and rates, package binary switch/points and binary global values for audit (even though binary has no ceiling), package price/product value.
- Snapshot service/model (provisional `PackagePayoutSnapshotService` and `ActivationPayoutSnapshot`) that reads the config in force and computes the ceiling:
  - direct ceiling = package direct bonus when direct is globally enabled, otherwise 0;
  - indirect ceiling = sum of package indirect ladder amounts for enabled levels up to the lesser of the package ladder and `commission_indirect_max_levels` when indirect is globally enabled and package indirect is enabled;
  - Upline Support ceiling = `(sum of active support rates) x (direct + indirect ceiling commissions)` only when global and package Upline Support are enabled; zero otherwise. This is a ceiling: actual support depends on eligible downlines and can be lower;
  - configured ceiling = direct + indirect + Upline Support. Binary is deliberately excluded.
- Hook the snapshot into `ActivationService::complete()` **inside the same transaction**, capturing before payout hooks run and persisting so that every successful completion path writes exactly one snapshot, and any snapshot failure rolls the completion back (no paid activation without a snapshot after 31C). Replay/idempotency behaviour of `complete()` is unchanged.
- Extend `PackagePayoutReport` to left-join the snapshot: `configured_ceiling` and its ceiling ratio are null and shown as "Not captured" for legacy activations; coverage counts (`captured`, `backfilled_current_config`, `missing`) are returned by `summary()`. Ratios are derived on read from unrounded sums, never stored as rounded per-row values; the cumulative ceiling ratio uses only captured/backfilled rows in both numerator and denominator and displays the coverage count beside it.
- Tests `system/tests/Cases/PackagePayoutSnapshotTest.php`:
  - code, e-wallet, GCash/Maya/bank approval, and registration-time purchase all create one snapshot with expected inputs and ceilings;
  - pending/rejected/cancelled create no snapshot;
  - editing package ladder/bonus/points, Upline Support rates, and global switches after completion does not change the stored snapshot or ceiling;
  - replay/duplicate completion does not create a second snapshot or money;
  - induced snapshot insert failure rolls back the completion (no partial activation/awards);
  - legacy activation returns null ceiling/ratio and counts as missing, never 0;
  - ceiling ratio matches hand-calculated expectation for enabled ladders, Upline Support on/off, zero bonus, and zero-pay-in edge; captured-row cumulative ceiling ratio excludes missing rows from both numerator and denominator;
  - migration upgrade path from a pre-31C schema and fresh install both work; `install.sql`/`schema.sql` parity check passes.
- No changes to `CommissionService`, `UplineSupportService`, or `PackageBinaryService` payout calculations. No backfill in this phase.

### Exit gate (QA)

Run from `system/`:

- [ ] `php tests/run.php PackagePayoutSnapshot` — all green.
- [ ] `php tests/run.php PackagePayoutReport` — all green with new ceiling/coverage cases.
- [ ] `php tests/run.php Migration` and `php tests/run.php InstallSql` (and seed/parity groups applicable to migrations) — green.
- [ ] `php tests/run.php` — full suite green.
- [ ] `php bin/build_install_sql.php --check` exits 0.
- [ ] `php bin/wallet_reconcile.php` exits 0 before and after a fixture activation.
- [ ] Scratch-schema migration replay is clean; a fresh install contains the table.
- [ ] Evidence saved in `docs/qa/evidence/phase-31/31c/`.
- [ ] Tag `p31c-snapshot`.

**Stop rule:** a failing rollback test, a missing snapshot on any completion path, or any change to money calculations stops the phase.

---

## 5. Phase 31D — Admin report page, activation detail, and CSV

**Purpose:** expose the verified read model to admins. Read-only; no write actions on this screen.

### Deliverables

- Routes in `system/app/routes.php` (admin middleware only):
  - `GET /admin/reports/package-payouts` — report page;
  - `GET /admin/reports/package-payouts/export` — CSV export with the same filters;
  - `GET /admin/reports/package-payouts/{id}` — one activation's payout detail.
- Controller `AdminPackagePayoutController` (or extension following existing admin report conventions) that calls only `PackagePayoutReport`.
- Views under `system/app/views/admin/reports/package_payouts/`:
  - filter bar (date range, package, payment method, member search) with reset; filters preserved in pagination, export link, and detail back-link;
  - summary cards: completed paid entries, gross package pay-ins, **Recorded payouts (actual committed)** with per-stream breakdown and cumulative % of pay-ins, **Set-aside ceiling (configured, captured snapshots only)** with its cumulative % of captured pay-ins and captured/missing coverage count, skipped/due (explicitly marked not payable), binary reversals/pending;
  - per-purchase table with one row per completed activation: completion time, activation #, member, package, method, **pay-in**, direct, indirect, Upline Support, package binary, **actual committed + % of pay-in**, **configured ceiling + % of pay-in (or "Not captured")**, skipped/due, marker for first purchase/reversal/snapshot basis; row links to detail;
  - detail page: activation header with pay-in and both ratios, stream lines with recipient/level/amount/status/reason, binary award status/recovery, and the snapshot inputs (switches, ladder, rates) for captured/backfilled rows;
  - empty state, responsive layout consistent with existing admin report pages, escaped output, and CSV formula-injection protection consistent with existing exports.
- Link to the new report from the admin Reports area (and optionally Commissions) without changing existing report sections.
- Tests `system/tests/Cases/PackagePayoutAdminViewTest.php`:
  - admin can load page/detail/export; non-admin/guest is refused per existing auth convention;
  - filters and pagination produce the expected rows and summary; CSV header/rows/totals equal the filtered summary and include all filtered rows, not just the page;
  - legacy rows display "Not captured" (not 0) and actual values/actual ratio still show;
  - CSV includes pay-in, actual ratio, configured ceiling, ceiling ratio; UI card, table, detail, and CSV percentage figures agree for the same filters;
  - escaping checks for member/package text; no payout write controls; no SQL errors on empty data.
- Optional: one new smoke check if the route is part of the smoke page list; otherwise run existing smoke unchanged.

### Exit gate (QA)

Run from `system/`:

- [ ] `php tests/run.php PackagePayoutAdminView` — all green.
- [ ] `php tests/run.php PackagePayoutReport` and `php tests/run.php PackagePayoutSnapshot` — green.
- [ ] `php tests/run.php` — full suite green.
- [ ] `powershell -File tests/smoke.ps1` — green.
- [ ] `php bin/build_install_sql.php --check` exits 0.
- [ ] `php bin/wallet_reconcile.php` exits 0.
- [ ] Manual visual check at desktop and mobile widths on a scratch database; screenshots plus a sample CSV saved in `docs/qa/evidence/phase-31/31d/`.
- [ ] Tag `p31d-admin-report`.

**Stop rule:** any mismatch between UI totals, CSV totals, and read-model totals stops the phase.

---

## 6. Phase 31E — Reconciliation, health coverage, historical handling, performance

**Purpose:** prove the report can be trusted continuously and give the admin a clean way to handle pre-snapshot activations without misleading numbers.

### Deliverables

- Read-only CLI `system/bin/package_payout_reconcile.php` with `--json`, `--from`, `--to`, `--help`; exit 0 clean, 1 discrepancy, 2 environment:
  - report totals equal direct ledger queries for commissions, Upline Support, and activation-sourced binary for the window;
  - every completed activation after the snapshot deployment has a `captured` snapshot; malformed/unknown `config_version` or ceiling mismatch is a discrepancy;
  - snapshot ceiling ratio denominator matches the captured activation's pay-in; zero/negative pay-in is flagged as invalid data rather than silently producing a percentage;
  - snapshots exist only for completed activations; no duplicate rows; legacy missing snapshots are reported as coverage information, not as a ledger error;
  - optional `--require-snapshots-from=<date>` for post-deploy checks.
- Health widget addition (using existing `HealthService`/health view conventions) showing snapshot coverage for recent completed activations and the latest reconcile status; no money mutations.
- Optional, explicitly guarded backfill CLI `system/bin/package_payout_backfill.php`:
  - dry-run by default; requires `--apply` and an explicit confirmation token/flag to write;
  - fills only completed activations with no snapshot; uses the **current** package/settings configuration and writes `basis = 'backfilled_current_config'`; never overwrites `captured`, never touches awards or wallets;
  - audit log entry for each run; report labels these rows as current-config estimates, not historical facts; coverage separates captured vs backfilled vs missing.
- Performance check: load a realistic fixture (for example thousands of activations with full ladders) and `EXPLAIN` the per-activation and summary queries. Add only the indexes proven necessary by the run (for example an index supporting `activations(commission_processed_at)` if absent) in an additive migration; keep migration tests green. If no index is needed, record that finding.
- Tests `system/tests/Cases/PackagePayoutReconcileTest.php`:
  - clean scratch fixture exits 0; intentionally altered fixture exits 1 naming the activation/stream;
  - backfill dry-run writes nothing; apply fills only missing legacy rows; captured rows untouched; basis labels correct; audit recorded;
  - health widget test; migration/index tests if an index is added; CLI `--json` stable and sorted.

### Exit gate (QA)

Run from `system/`:

- [ ] `php tests/run.php PackagePayoutReconcile` — all green.
- [ ] `php tests/run.php` — full suite green.
- [ ] `php bin/package_payout_reconcile.php` exits 0 on a clean scratch database; a corrupted fixture exits 1 with the expected discrepancy (evidence captured).
- [ ] `php bin/wallet_reconcile.php` exits 0.
- [ ] `php bin/build_install_sql.php --check` exits 0.
- [ ] `powershell -File tests/smoke.ps1` — green.
- [ ] Query plan/benchmark evidence saved in `docs/qa/evidence/phase-31/31e/`, including the backfill dry-run output.
- [ ] Tag `p31e-integrity`.

**Stop rule:** if reconciliation finds an unexplained difference, fix the read model/formula (with parity tests) before proceeding. Do not paper over it in UI labels.

---

## 7. Phase 31F — QA pack, documentation, evidence, and release

**Purpose:** independent verification of the whole feature and a clean release record.

### Deliverables

- QA pack `docs/qa/phase-31-package-payout-report.md` with a numbered check list and expected values from a seeded scratch database; evidence index in `docs/qa/evidence/phase-31/README.md`.
- Manual scenarios (each captured with screenshot/CSV/output):
  1. package purchase by registration code;
  2. package purchase by e-wallet;
  3. manual GCash, Maya, and bank proofs — pending/rejected absent, approved present;
  4. direct-only package with indirect ladder disabled;
  5. full indirect ladder with a skipped sponsor;
  6. Upline Support on and off, including a skipped/unallocated support case (no double-count of pool amount);
  7. package binary on/off, pending/credited, and reversal/shortfall;
  8. four-eyes/historical immutability: edit package ladder and admin commission settings after purchase and confirm the captured ceiling and ceiling % do not move;
  9. legacy row before snapshot deployment shows actual amounts + actual % + "Not captured" for ceiling/%;
  10. optional backfill dry-run/apply if shipped, confirming labels and that captured rows are untouched;
  11. filters, pagination, detail page, CSV export, and summary/card/table/CSV parity for amounts and percentages;
  12. permissions (admin vs non-admin/guest).
- Documentation updates:
  - `docs/admin-guide.md`: new report section explaining actual committed vs configured ceiling, **per-purchase and cumulative percentage of pay-in**, skipped/due, binary exclusion from ceiling ratios, snapshot coverage, legacy rows, backfill warning, and the fact that the report supports a reserve policy rather than guaranteeing solvency;
  - `docs/runbook.md`: reconcile/backfill commands and exit codes, migration mention;
  - `docs/comp-plan_addons.md` / `system/README.md`: report and snapshot explanatory notes per repo convention;
  - `docs/phase-log.md`: Phase 31 entry with phase tags, test results, QA result, version/date;
  - `docs/qa/README.md` and sign-off sheet updates.
- Final full verification on the release tree.

### Exit gate (QA)

Run from `system/`:

- [ ] Every check in the QA pack is executed; each has evidence; manual checks are recorded as manual, never as automatic green.
- [ ] All Phase 31 test groups green: `PackagePayoutReport`, `PackagePayoutSnapshot`, `PackagePayoutAdminView`, `PackagePayoutReconcile`.
- [ ] `php tests/run.php` — full suite green.
- [ ] `powershell -File tests/smoke.ps1` — green.
- [ ] `php bin/build_install_sql.php --check` exits 0.
- [ ] `php bin/wallet_reconcile.php` exits 0.
- [ ] `php bin/package_payout_reconcile.php` exits 0.
- [ ] Docs updated and cross-checked against the build; no stale "not implemented" notes.
- [ ] Zero open deviations; any fixed bug was fixed in its owning phase and that phase's gate was re-run, followed by the full 31F gate.
- [ ] QA sign-off recorded in `docs/qa/sign-off-sheet.md` (and `docs/phase-log.md`).
- [ ] Tag `p31-release`.

---

## 8. Decision record (completed in 31A)

| # | Decision | Recommended option | Chosen | Owner / date |
|---|---|---|---|---|
| D-31-1 | Headline numbers | Show two separate figures, each as an amount and a % of pay-in: **Recorded payouts (actual committed)** and **Set-aside ceiling (configured maximum from snapshot, captured rows only)**, plus cumulative ratios. Never blend them. | As recommended. **Recorded payouts (actual committed)** is the primary factual headline (shown first, with per-row and cumulative % of pay-in); **Set-aside ceiling (configured, captured snapshots only)** is the second headline, shown beside it with its own per-row/cumulative % and captured/missing coverage count. Both are shown with equal label prominence and are never added together or combined into one number. | DeepSeek / 2026-12-29 |
| D-31-2 | Completion definition/date and pay-in | `status='approved' AND commission_processed_at IS NOT NULL`; date filter/buckets use `commission_processed_at`; pay-in is `activations.amount`; all stream amounts attributed to that activation regardless of later award/reversal date. | As recommended. Completion = `status='approved' AND commission_processed_at IS NOT NULL`. Date filters/buckets use `commission_processed_at` with the existing half-open window rule (`>= from 00:00:00 AND < dayAfter(to) 00:00:00`). Pay-in per row = `activations.amount`; cumulative pay-in = `SUM(activations.amount)` over filtered completed rows. Attribution: commissions via `commissions.activation_id`; Upline Support via `upline_support_awards.source_commission_id -> commissions.activation_id`; package binary via `binary_awards.activation_id` (`source='activation'`, `kind='pair'`). Every award/reversal/pending event is attributed to its activation regardless of the event's own timestamp. `approved` rows with `commission_processed_at IS NULL` are excluded from every total and are quantified by the baseline audit. | DeepSeek / 2026-12-29 |
| D-31-3 | Actual committed composition | Credited commissions + credited Upline Support + net binary paid/pending treatment as pinned to existing binary logic; skipped excluded; reversals/voids per §1.3. | As recommended. `actual committed` = direct credited + indirect credited + Upline Support credited + package binary net. Direct/indirect credited = `SUM(commissions.amount)` with `status='credited'` and `type='direct_referral'`/`'indirect_referral'`; voided and skipped excluded. Upline Support credited = `SUM(upline_support_awards.amount)` with `status='credited'` through its source commission; voided and skipped excluded. Package binary net = for `binary_awards` with `source='activation' AND kind='pair'`: credited `SUM(amount)` where `status='credited'` + pending `SUM(amount)` where `status='pending'` + voided `SUM(GREATEST(amount - reversed_amount, 0))` where `status='voided'`; cancelled = 0; recovered `reversed_amount` is excluded. A full reversal nets to 0.00; a partial reversal leaves the unrecovered shortfall in actual. Pending binary is included in actual, disclosed as its own component, and never double-counted. Skipped/due (audit only, never in actual or ceiling) = `SUM(commissions.amount)` with `status='skipped'` + unallocated Upline Support pool. Unallocated pool = sum over distinct `(source_commission_id, level)` groups with status in (`credited`,`skipped`) of `GREATEST(MAX(pool_amount) - SUM(credited amount), 0)`; skipped commissions trigger no support pass; repeated skipped-row `pool_amount` is never summed. Existing `Report::packageBinarySummary()` reports credited `amount`, `pending_amount`, `voided_total` and `unrecovered` separately; new binary net = `amount + pending_amount + unrecovered` (reconciliation identity, pinned in the 31A worked examples/tests). | DeepSeek / 2026-12-29 |
| D-31-4 | Configured ceiling and ratios | Direct + enabled indirect ladder + Upline Support ceiling from the transaction-time snapshot. Binary excluded and labelled indeterminate. Per-row and cumulative ratios per §1.4, computed from unrounded sums, with captured-only denominator for the cumulative ceiling ratio. | As recommended. Computed at completion from the immutable transaction-time snapshot: direct ceiling = `direct_referral_bonus` when global `commission_direct_enabled` is on, else 0; indirect ceiling = `SUM(package_levels.amount)` for levels 2..`min(package ladder, commission_indirect_max_levels)` when global and package indirect are on, else 0; Upline Support ceiling = `round_half_up((SUM(active package_upline_support_levels.percent for levels 1..upline_support_levels) / 100) * (direct ceiling + indirect ceiling))` when global and package Upline Support are on, else 0 (missing/zero rates = 0); configured ceiling = direct + indirect + Upline Support ceiling. Package binary is excluded from the ceiling and labelled indeterminate. Ratios: per-row actual % = `actual committed / pay-in * 100`; per-row ceiling % = `configured ceiling / pay-in * 100` when a snapshot exists; cumulative actual % = `SUM(actual committed) / SUM(pay-in) * 100`; cumulative ceiling % = `SUM(configured ceiling of captured rows) / SUM(pay-in of those same captured rows) * 100` with captured/missing coverage shown, never mixing missing rows into the denominator. All ratios are computed from unrounded centavo-precise sums and rounded half-up to 2 decimal places only at display; `pay-in <= 0` displays `n/a`; missing snapshot ceiling displays "Not captured" (`null`). | DeepSeek / 2026-12-29 |
| D-31-5 | Legacy activations | No fabricated snapshot; show "Not captured" with actual amounts still visible. Optional explicit `backfilled_current_config` backfill only in 31E if approved. | As recommended. Legacy completed activations have `configured_ceiling = null` and ceiling ratio `null` (displayed "Not captured"); actual streams and actual ratio remain fully populated from the ledgers. No backfill in 31C. Optional backfill only in 31E if separately approved: explicit apply, `basis='backfilled_current_config'`, separate coverage count and visible label; never labelled `captured`. | DeepSeek / 2026-12-29 |
| D-31-6 | Harvest streams | Not included in per-activation money totals; only a first-purchase/upgrade marker if displayed. Existing harvest reports remain authoritative. | As recommended. Team/General Harvest and other pooled streams are excluded from per-activation actual, skipped/due and configured ceiling. Only the first-purchase/upgrade marker may be displayed. Existing harvest reports remain authoritative. | DeepSeek / 2026-12-29 |
| D-31-7 | UI location and CSV columns | Dedicated report under `/admin/reports/package-payouts`, linked from Reports; CSV mirrors the visible per-purchase table and filters. | As recommended. Read-only admin routes: `GET /admin/reports/package-payouts`, `GET /admin/reports/package-payouts/{id}`, `GET /admin/reports/package-payouts/export`; all use admin middleware and identical filters (date range, package, payment method, search). Linked from Reports (and optionally Commissions) without changing existing report sections. CSV exports all filtered per-purchase rows (not just the current page) with columns in order: Completion time; Activation #; Member; Package; Payment method; Pay-in; Direct credited; Indirect credited; Upline Support credited; Package binary credited; Package binary pending; Package binary reversed (recovered, excluded); Package binary unrecovered (included); Package binary net; Actual committed; Actual % of pay-in; Configured ceiling; Ceiling % of pay-in; Snapshot basis; Skipped/Due (not payable); Skipped commission due; Unallocated Upline Support pool; Marker (first purchase/upgrade/reversal). CSV values and totals match the visible table/summary; missing snapshots render "Not captured", zero pay-in ratios render `n/a`, and existing CSV escaping/formula-injection protection applies. | DeepSeek / 2026-12-29 |
| D-31-8 | Snapshot write failure behaviour | Snapshot is written inside `complete()`'s transaction; failure rolls back the completion so no post-31C paid activation lacks a snapshot. | As recommended. Capture and insert the snapshot inside `ActivationService::complete()`'s existing transaction before payout hooks run; exactly one snapshot per completed activation. Any snapshot write failure rolls back the entire completion so no post-31C paid activation lacks a snapshot. No changes to commission/Upline Support/binary payout math; replay/idempotency unchanged; 31C adds the induced rollback test. | DeepSeek / 2026-12-29 |

---

## 9. Risks and controls

| Risk | Control |
|---|---|
| Flat joins double-count commissions/Upline Support/binary. | Pre-aggregate each stream independently per activation; parity tests against existing ledgers and summary = sum of rows. |
| "Potential payout" is read as one number. | Two clearly named figures with definitions in UI and admin guide; skipped clearly marked not payable. |
| Binary ceiling fabricated or actual overstated after reversal. | Binary excluded from ceiling; actual uses the same status/reversal/recovery treatment as existing binary reports, with tests. |
| Historical settings edited later change "ceiling". | Immutable activation-time snapshot; post-edit immutability test; legacy shows "Not captured". |
| Backfill masquerades as history. | Dry-run default, explicit apply, `basis='backfilled_current_config'`, separate coverage count, UI label, audit log. |
| Snapshot write breaks activation completion or money path. | Same transaction; fault-injection rollback test; no changes to commission/support/binary math; full wallet reconcile and full suite every phase. |
| Reserve percentage is misread as a guarantee or compared across incomparable denominators. | Label actual ratio (includes binary) and ceiling ratio (excludes binary) separately; cumulative ceiling denominator only captured rows with coverage shown; docs state decision-support, not solvency guarantee. |
| Ratio precision drift (averaging rounded rows or summing percentages). | Compute from unrounded sums per §1.4, round only for display, and add a rounding fixture test. |
| Upline Support skipped rows repeat `pool_amount` for multiple candidates. | Unallocated pool computed distinctly per `(source_commission_id, level)`, never summing skipped rows blindly; fixture test with multiple candidates. |
| Date filter drops later-awarded binary or includes later events. | Group/attribute by activation completion; boundary tests using a binary award with a later paid date. |
| Report slow on large data. | Aggregated queries, measured in 31E, index only if proven necessary. |
| Admin-only data leaks or CSV injection. | Existing admin middleware, output escaping, CSV formula-injection protection, permission/escaping tests. |

---

## 10. Out of scope

- Changing any commission, Upline Support, binary, harvest, or payout rule.
- Paying, approving, reversing, or editing awards from the report.
- Attributing Team/General Harvest money to individual activations.
- Automatic historical backfill from current settings.
- Rebuilding or replacing the existing Commissions ledgers and Reports sections.
- Changing `APP_PHASE` or release metadata except as required by the repository's existing release conventions in 31F.
