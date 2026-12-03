# Phase 26 evidence index

**Phase:** 26 (26A → 26H). **Recorded:** 2026-12-03.
**Schema:** `ecowealth_sneat_test` for the suite; each scratch-schema transcript names its own
(`ecowealth_sneat_tool_a_test`, `ecowealth_sneat_tool_b_test`, `ecowealth_sneat_migration_test`).
The development copy (`ecowealth_sneat`) is never written by these checks.

## Decisions and the audit (26A/26B)

| File | What it is |
|---|---|
| `decision-26-1.md` | D-26-1 = A, signed 2026-12-02 (only a superadmin arms) |
| `decision-26-2.md` | D-26-2 = C, signed 2026-12-02 (install arms a fresh board; first enable arms an unarmed one) |
| `audit/gate-audit-2026-12-02.json` | `bin/harvest_gate_audit.php --json`, the numbers 26A signed against |
| `audit/gate-audit-2026-12-02.txt` | the same run, human-readable |

## The 26H automated run (`run-20261203/`)

| File | Command | Covers |
|---|---|---|
| `01-tests-harvest-gate.txt` | `php tests/run.php GeneralHarvestGate` | QA26-01, 07, 09, 11 |
| `02-tests-trigger.txt` | `php tests/run.php GeneralHarvestTrigger` | QA26-02…06, 08, 10 |
| `03-tests-seed.txt` | `php tests/run.php GeneralHarvestSeed` | QA26-10, 20 |
| `04-tests-launch.txt` | `php tests/run.php GeneralHarvestLaunch` | QA26-12…16 |
| `05-tests-guard.txt` | `php tests/run.php HarvestQueueGuard` | QA26-17…19 |
| `06-tests-queue.txt` | `php tests/run.php HarvestQueue` | the queue contract, the legacy detector |
| `07-launch-dry-run.txt` | `ECO_DB_NAME=ecowealth_sneat_migration_test php bin/general_harvest_launch.php --dry-run` | `N₀`, rows, excluded amount (read-only; the migration schema is unarmed) |
| `08-wallet-reconcile.txt` | `ECO_DB_NAME=ecowealth_sneat_migration_test php bin/wallet_reconcile.php` | no money moved |
| `09-doctor.txt` | `ECO_DB_NAME=ecowealth_sneat_migration_test php bin/general_harvest_catchup.php --doctor` | the board's health |
| `10-install-audit.txt` | `php tests/run.php Install` (launch cases) | a fresh install lands armed and off |
| `11-build-install-check.txt` | `php bin/build_install_sql.php --check` | the bundle carries migrations 029/030 |
| `12-suite-partial.txt` | `php tests/run.php` (stopped after 454 passes) | the partial full suite; its two failures are named below |
| `13-copy.txt` | `php tests/run.php GeneralHarvestRelease` | the copy/screens assertions |
| `14-tests-member-view.txt` | `php tests/run.php GeneralHarvestMemberView` | the member tile now explains the gate |
| `15-seed-rebuild.txt` | `ECO_DB_NAME=ecowealth_sneat_migration_test php bin/harvest_queue_seed.php --rebuild` | 0 drift, 0 missing, 0 legacy |
| `16-regression-groups.txt` | the targeted groups, one command each | the table of every group this change touches |
| `16a-admin-view.txt`…`16d-settings-live.txt` | `GeneralHarvestAdminView`, `GeneralHarvestConfiguration`, the badge groups, `AdminSettingsLive` | the individual transcripts |

## Honest limits

- `07`–`13` are the **automated** checks. `QA26-21…23` are browser checks and are **not executed**
  in this pass; a second person must run them on a scratch copy. The QA pack marks them **manual**.
- `12` records the suite as it ran. Any failure is named in the file and in `docs/phase-log.md`; a
  pre-existing failure is not counted as a Phase 26 regression.
- No transcript in this folder comes from `ecowealth_sneat` or a live shop, and no check arms or
  resets the development board.
