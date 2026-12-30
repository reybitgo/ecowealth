# Phase 31B — evidence index (read-only per-activation read model)

Phase 31B builds the single read-only source of truth for per-activation package payout
figures in `system/app/Models/PackagePayoutReport.php`, with no UI and no schema change
([plan](../../../../phase-31-package-payout-report-plan.md)).

- **Captured:** 2026-12-30 (Asia/Manila), owner **DeepSeek**.
- **Commands:** run from `C:\laragon\www\ecowealth\system`, PHP 8.3.16.
- **Test database:** `ecowealth_sneat_test` (rebuilt by `tests/bootstrap.php`; development DB untouched).
- Every `.txt` transcript contains the command, output, and exit code.

## Deliverables

- `system/app/Models/PackagePayoutReport.php` (894 lines, read-only):
  - `perActivation(array $filters, int $page = 1, int $perPage = 10): array` — one row per
    completed activation (`status='approved' AND commission_processed_at IS NOT NULL`), newest
    completion first then activation id descending; activation/member/package/method/pay-in
    (`activations.amount`)/reviewer/completion time, direct credited/skipped, indirect
    credited/skipped/levels, Upline Support credited/skipped/unallocated pool, binary
    points/placed/credited/pending/reversed/unrecovered/net, actual committed, actual ratio
    %, skipped/due total, first-purchase/upgrade marker, and `null` ceiling/ceiling-ratio
    placeholders until 31C.
  - `summary(array $filters): array` — completed activation count, pay-ins, actual committed
    with per-stream breakdown, cumulative actual ratio % of pay-in, total pending binary,
    total skipped/due, binary reversal/shortfall figures, and placeholder ceiling coverage
    (`captured=0`, `missing=total`) and ceiling ratio (`null`).
  - `findActivation(int $activationId): ?array` — header + per-recipient detail lines for
    direct, indirect, Upline Support, and binary, with status/reason.
  - Filters: inclusive `commission_processed_at` range (half-open day end), package id,
    payment method (`payment_method` with `method` alias), member search over username/full
    name/email; reversed dates swapped; invalid/unknown values ignored.
  - Independent pre-aggregated subqueries/derived tables per stream (no flat multi-stream
    joins); money in exact integer centavos; ratios rounded half-up from unrounded sums,
    `n/a`/`null` for pay-in <= 0.
- `system/tests/Cases/PackagePayoutReportTest.php` (2587 lines, **13 cases**):
  1. payment methods/exclusions (`code`, `ewallet`, manual GCash approve included; reject,
     pending, cancelled, approved-unstamped excluded; `findActivation` null; placeholders).
  2. direct-only header/detail lines and first-purchase then upgrade marker.
  3. full 10-level indirect + Upline Support worked example 2, Report and wallet-ledger parity,
     documented Upline Support `pool_total` difference.
  4. disabled switches, zero levels, support off (8 sub-cases).
  5. skipped sponsors and voided commissions are audit-only, never actual.
  6. Upline Support multi-candidate split, inactive skipped rows, voided detail, unallocated
     pools, Report parity and documented pool difference.
  7. package binary worked example 3a partial reversal (recovered 70 / shortfall 30), Report
     and wallet-ledger parity.
  8. package binary worked example 3b full reversal (actual nets 0, placed points retained).
  9. global/package binary switches off and unplaced member write no binary stream rows.
  10. binary credited/pending/cancelled/voided classification, Report parity, page-sum vs
      summary, and a read-only row-count check across six tables.
  11. date range inclusivity/half-open end, tie ordering, reversed dates, activation-date
      attribution for later-created awards, and explicit Report definitional difference.
  12. filter defaults/normalisation, package/method/date filters, member search, literal LIKE
      escaping, pagination clamping, zero-match empty page and `n/a` summary.
  13. ratio edge cases: per-row and cumulative percentages, filtered denominator scoping,
      half-up rounding from unrounded sums (0.005% -> 0.01%), zero/negative pay-in `n/a`,
      page-row sums equal summary, skipped/due excluded from actual.
- No route, view, controller, migration, or table write was added. The model contains no
  `INSERT`/`UPDATE`/`DELETE`; tests snapshot row counts before/after read-model calls.

## Evidence files

| File | What it proves | Status |
|---|---|---|
| `01-targeted-tests.txt` | `php tests/run.php PackagePayoutReport` on `ecowealth_sneat_test`: **13 cases passed, 0 failed**, exit 0. | Captured, exit 0 |
| `02-parity-assertions.txt` | Exact parity assertions against `Report::commissionSummary`, `Report::uplineSupportSummary`, `Report::packageBinarySummary`, and `ewallet_ledger`, including all documented definitional differences. | Supporting evidence |
| `03-full-suite.txt` | `php tests/run.php` full suite: **2074 cases passed, 0 failed**, `All good.`, exit 0 (run window 2026-12-30 08:49:51 – 09:38:01). The same 4 pre-existing non-fatal PHP warnings from 31A remain (BinaryTreeServiceTest lines 577–578; MigrationTest line 1600 ×2). | Captured, exit 0 |
| `04-build-install-sql-check.txt` | `php bin/build_install_sql.php --check` exits 0 (silent on success; `database/install.sql` matches its sources byte-for-byte). | Captured, exit 0 |
| `05-wallet-reconcile.txt` | `php bin/wallet_reconcile.php` on development `ecowealth_sneat`: every section OK, `All good`, exit 0. | Captured, exit 0 |
| `06-scope-check.txt` | `git diff` / staged file list shows only the read model, its tests, QA evidence, and Phase 31 plan/log documentation. | Captured after staging |

## Parity and definitional differences

Parity is asserted on the same completion-day window in the fixture cases:

- **Commissions:** read-model `direct_credited + indirect_credited` equals
  `Report::commissionSummary()['amount']` (765.00 in worked example 2); skipped count equals
  the Report skipped count; `ewallet_ledger` `commission` credits equal the same total.
- **Upline Support:** read-model `upline_support_credited` and skipped count equal
  `Report::uplineSupportSummary()`; `ewallet_ledger` `upline_support` credits equal the
  credited total (13.30 in worked example 2, 10.00 in the split fixture).
- **Documented Upline Support definitional difference:** existing `Report` `pool_total`
  sums distinct pools of **credited** rows only; the read model's audit
  `upline_support_pool_total` / unallocated figure includes skipped-only pools once per
  `(source_commission_id, level)` and never enters actual committed. Worked example 2:
  93.05 vs 13.30 (difference 79.75, skipped-only). Split fixture: 15.00 vs 10.00
  (difference 5.00, skipped-only).
- **Package binary:** read-model `binary_net` (credited + pending + unrecovered shortfall)
  equals `Report::packageBinarySummary()`'s `amount + pending_amount + unrecovered`
  (30.00 partial reversal, 0.00 full reversal, 240.00 states fixture); credited, pending,
  cancelled, voided counts/totals, `unrecovered` and `points_placed` match component by
  component; `ewallet_ledger` binary credits and `binary_reversal` debits agree.
- **Documented date-attribution difference:** existing reports filter awards by their own
  `created_at`; the read model attributes all streams to the parent activation and filters
  by `commission_processed_at`. The date test shifts a commission, binary award, and binary
  volume to March while the activation completes 2025-01-10, proving the read model reports
  them on 2025-01-10 while the existing Reports report them on 2025-03-01.

## Exit-gate summary

| Gate item | Result | Evidence |
|---|---|---|
| `php tests/run.php PackagePayoutReport` all green | PASS — 13/13, 0 failed, exit 0 | `01-targeted-tests.txt` |
| Parity assertions against existing report/ledger queries pass | PASS — commissions, Upline Support, binary, wallet ledger; differences documented/tested | `01`, `02` |
| `php tests/run.php` full suite green | PASS — 2074/2074, 0 failed, exit 0 | `03-full-suite.txt` |
| `php bin/build_install_sql.php --check` exits 0 | PASS — exit 0 | `04-build-install-sql-check.txt` |
| `php bin/wallet_reconcile.php` exits 0 | PASS — all sections OK, exit 0 | `05-wallet-reconcile.txt` |
| `git diff` shows only read model, tests, QA evidence | PASS — scope checked before commit | `06-scope-check.txt` |
| Evidence saved under `docs/qa/evidence/phase-31/31b/` | PASS | this index + files above |
| Tag `p31b-readmodel` | Created at the 31B commit | repository tag |
