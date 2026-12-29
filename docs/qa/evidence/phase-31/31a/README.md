# Phase 31A — evidence index (contract, definitions, baseline audit)

Phase 31A is the contract, definitions, and baseline audit for Phase 31
([plan](../../../../phase-31-package-payout-report-plan.md)). It is a **docs-only** phase: no
application code, schema, or money-path changes.

- **Captured:** 2026-12-29 (Asia/Manila), owner **DeepSeek**.
- **Baseline database:** development `ecowealth_sneat`, read-only probe, fixed window
  `2026-01-01 .. 2026-12-29` inclusive (half-open `2026-01-01 00:00:00 .. 2026-12-30 00:00:00`).
- **Worked-example scratch schema:** `ecowealth_doc_verify_test`, rebuilt from `system/database/schema.sql`
  plus seeds 001–006 by `system/tests/bootstrap.php`; the development database was not modified.
- **Commands:** run from `C:\laragon\www\ecowealth\system`, PHP 8.3.16.
- **Worked-example configuration:** seeded Package A in the scratch schema (4498.00 price, 500.00 direct,
  seeded 100/50/40/30/20/10/5/5/5 ladder, 10/5/2 Upline Support ladder, `commission_indirect_max_levels=10`).
  Example 2 enables `upline_support_enabled` globally and on Package A; Example 3 enables
  `package_binary_enabled` globally and binary on Package A with `binary_points=1000` (10.000% pair rate).
  Each transcript prints the read-back configuration, source rows, independent hand calculation, and
  PASS/FAIL checks.
- Every `.txt` transcript contains the command, full output, and exit code.

## Evidence files

| File | What it proves | Status |
|---|---|---|
| `01-baseline-audit.txt` | Development DB baseline: completed activations by `code`/`ewallet`/`gcash`/`maya`/`bank`, `approved` with NULL `commission_processed_at`, `commissions` by status/type/level, `upline_support_awards` by status (plus distinct unallocated pool), `binary_awards` (`source='activation'`) by status/reversed amount, existing `Report`/Commissions totals for the same window, and explanations of definitional differences. | Captured, exit 0 |
| `02-worked-example-1-no-chain.txt` | Package A, no sponsor chain (seeded config): pay-in 4498.00; actual 0.00 (0.00%); configured ceiling 765.00 (17.01%); 12 checks PASS; 0.00 reconciliation difference. | Captured, exit 0 |
| `03-worked-example-2-full-chain.txt` | Package A, full 10-level chain + Upline Support on: commissions 765.00 (direct 500.00 + indirect 265.00), Upline Support credited 13.30, audit-only unallocated pool 79.75, actual 778.30 (17.30%), ceiling 895.05 (19.90%); 20 checks PASS; 0.00 reconciliation difference. | Captured, exit 0 |
| `04-worked-example-3-binary-reversal.txt` | Package A binary-enabled activation with reversals: 3a partial recovery (pair 100.00, reversed 70.00, unrecovered 30.00, actual 30.00 / 0.67% for buyerB, cumulative 0.33%), 3b full recovery (reversed 100.00, actual 0.00 / 0.00%); 18 checks PASS each; 0.00 reconciliation difference. | Captured, exit 0 |
| `05-build-install-sql-check.txt` | `php bin/build_install_sql.php --check` exits 0 (silent on success; committed `install.sql` matches its sources byte-for-byte). | Captured, exit 0 |
| `06-wallet-reconcile.txt` | `php bin/wallet_reconcile.php` on development `ecowealth_sneat`: every section OK, exit 0. | Captured, exit 0 |
| `07-full-suite.txt` | `php tests/run.php` full suite on `ecowealth_sneat_test`: 2061 cases passed, 0 failed, exit 0. | Captured, exit 0 |
| `99-baseline-probe-script.php.txt` | Read-only baseline probe source used for `01-baseline-audit.txt` (stored as `.txt`). | Supporting artifact |
| `99-worked-example-runner.php.txt` | Fixture/independent-calculation runner source used for `02`–`04` (stored as `.txt`; refuses to run unless `ECO_DB_NAME=ecowealth_doc_verify_test`). | Supporting artifact |

## Baseline summary (`ecowealth_sneat`, window `2026-01-01 .. 2026-12-29`)

- Completed activations (`status='approved' AND commission_processed_at IS NOT NULL`):
  code 0, ewallet 0, gcash 0, maya 0, bank 0; pay-in 0.00.
- `approved` with `commission_processed_at IS NULL`: 0 all-time; 0 created in the window.
- `commissions`: 0 rows. `upline_support_awards`: 0 rows. `binary_awards` (`source='activation'`): 0 rows.
- Existing `Report` window totals (`commissionSummary`, `commissionsByLevel`, `uplineSupportSummary`,
  `uplineSupportByLevel`, `packageBinarySummary`, `packageBinaryByPackage`): all zero.
- Raw window totals vs existing `Report` window totals: all amounts agree at 0.00 difference.
- Definitional differences documented in `01-baseline-audit.txt`:
  - existing reports filter awards by `created_at`; Phase 31 attributes streams to the parent activation and
    filters by `commission_processed_at`;
  - package binary existing `Report::packageBinarySummary()` reports credited `amount`, `pending_amount`,
    `voided_total` and `unrecovered` separately; the Phase 31 binary net is
    `credited + pending + unrecovered`;
  - Upline Support `pool_total` sums distinct pools among credited rows only; the skipped/due unallocated
    pool is computed once per `(source_commission_id, level)` and is audit-only (never summed from repeated
    skipped-row `pool_amount` values).

## Gate command results

- `php bin/build_install_sql.php --check` (from `system/`): exit 0, no output (`--check` is silent on
  success; committed `database/install.sql` matches its sources byte-for-byte).
- `php bin/wallet_reconcile.php` (from `system/`, `ecowealth_sneat`): every section OK, exit 0.
- `php tests/run.php` (from `system/`, `ecowealth_sneat_test`): **Cases: 2061, Passed: 2061, Failed: 0,
  All good.**, exit 0. Run window 2026-12-29 16:07:29 – 16:57:34. ANSI colour codes were stripped from
  the saved transcript; 4 pre-existing non-fatal PHP `Warning: Undefined array key` notices remain in the
  output (MigrationTest.php line 1600 ×2, BinaryTreeServiceTest.php lines 577–578) and did not fail any
  test. No failures occurred, so there are no pre-existing failures to list.

## Exit-gate summary

| Gate item | Result | Evidence |
|---|---|---|
| All §8 decisions named, owned, dated | D-31-1 … D-31-8 chosen with owner `DeepSeek`, date `2026-12-29` | plan §8 |
| Three worked examples reconcile, percentages independently verified | PASS, no unexplained centavo difference | `02`, `03`, `04` |
| Baseline evidence saved under `docs/qa/evidence/phase-31/31a/` | captured (queries, output, gate commands) | `01`–`07`, this index |
| Full suite, `wallet_reconcile`, `build_install_sql --check` green at baseline | all exit 0 | `05`, `06`, `07` |
| No application files changed beyond `docs/` | confirmed at commit (`git status` docs-only) | plan 31A / commit |
| Tag `p31a-contract` | created at the 31A commit | repository tag |
