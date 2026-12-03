# Phase 26 — Part 5 screen-check results

**Date:** 2026-12-03 · **Schema:** `ecowealth_sneat_qa26` · **Build:** `3d78796` + the QA26-21 fix
(`074595e`) + the demo-activation fixture fix described below (Part 7 ran at `4aa828f`)
**Scope:** Part 4 (point the browser at the scratch schema), Part 5 (the three screen checks),
Part 6 (the seven automated groups) and Part 7 (the runbook check, QA26-24) of
[`docs/qa/phase-26-manual-qa-beginner.md`](../../../phase-26-manual-qa-beginner.md).

## Part 4 — the browser read qa26

Signed in as `superadmin` / `Super@123`. **Members** listed exactly the five demo accounts
(`juan`, `maria`, `peter`, `sarah`, `david`), and no Delete control appeared in the list.
The app was reading `ecowealth_sneat_qa26`, not the development copy.

## Results

| Check | Result | Evidence | Note |
|---|---|---|---|
| QA26-21 | **Pass** | `QA26-21a-admin-card.png`, `QA26-21b-go-live-card.png`, `phase5-qa21-recheck.json` | the first pass found two defects (below); both were fixed and the check re-run on the same qa26 board |
| QA26-22 | **Pass** | `QA26-22-member-below-gate.png` | badge, both sentences, helper; no position, peso amount or date |
| QA26-23 | **Pass** | `QA26-23-queue.png`, `QA26-23-queue.txt`, `QA26-23-member-list.png`, `QA26-23-suspend-never-delete.png` | the first pass was Blocked by an unseeded queue and an incomplete demo fixture; both were fixed and the full reset → seed → activate → check sequence re-run |
| QA26-24 | **Pass** | `12-build-check.txt`, `13-runbook-read.md` | `build_install_sql --check` exit 0; the five named scripts exist; every command, path, table, column and refusal reason in the launch section is present; the cold read found no free-registration claim |

## Part 6 — the seven automated groups

Run on 2026-12-03 with `APP_ENV` unset, `ECO_DB_NAME` empty and the qa26 override already removed
from `system/app/config.local.php`, one group at a time. Each transcript is the command's own output
with the exit code appended.

| # | Command | Result | Evidence |
|---|---|---|---|
| 1 | `php tests/run.php GeneralHarvestGate` | 8 / 0 | `05-tests-gate.txt` |
| 2 | `php tests/run.php GeneralHarvestTrigger` | 7 / 0 | `06-tests-trigger.txt` |
| 3 | `php tests/run.php GeneralHarvestSeed` | 6 / 0 | `07-tests-seed.txt` |
| 4 | `php tests/run.php GeneralHarvestLaunch` | 12 / 0 | `08-tests-launch.txt` |
| 5 | `php tests/run.php HarvestQueueGuard` | 2 / 0 | `09-tests-guard.txt` |
| 6 | `php tests/run.php HarvestQueue` | 32 / 0 | `10-tests-queue.txt` |
| 7 | `php tests/run.php GeneralHarvestRelease` | 4 / 0 | `11-tests-release.txt` |

Every group ended `All good.` with exit `0`; the harness recreated its own `ecowealth_sneat_test`
schema and did not touch `ecowealth_sneat_qa26`. The `HarvestQueue` filter also selects the two
`HarvestQueueGuardTest` cases, which is why that transcript opens with them and reports 32.

### QA26-21 — what matched

- Status strip title is exactly **Not armed — no baseline has been recorded.**
- The strip says **Enable the stream** launches the board, the **Harvest go-live** card is the manual
  cut and repair path, and `bin/general_harvest_arm.php` is kept for repairs on an unarmed board.
- Under **Direct members needed to qualify**, the hint says a member enters only when they and at
  least that many direct members have **paid for a package** — *a registered account does not count*.
- The **Harvest go-live** card says a **fresh install** is the repair path and **after a reset** it is
  the required manual cut.

### QA26-21 — the first pass found two defects, now fixed

1. **The switch help had no launch preview.** `admin/settings/index.php` rendered
   `_general_harvest` through `View::capture()` without passing `general_harvest_launch`;
   `View::capture()` extracts only its own `$data`, so `$launchPending` was false and the
   `[data-general-harvest-launch]` paragraph never rendered. Fixed by reading the context the
   controller already supplies (`settingsContext()`) and passing it into the partial.
2. **`N₀` was displayed literally as `N&sub0;`.** `&sub0;` is not an HTML entity. Replaced with the
   character `N₀` in `_general_harvest.php` (strip and preview) and `_harvest_go_live.php`; the view
   assertion in `GeneralHarvestLaunchTest` now expects `N₀`.

Re-checked on `ecowealth_sneat_qa26` as `superadmin`: the switch help now reads *“Turning this on
records the go-live baseline (N₀ = 0), excludes ₱0.00 of already-complete levels (0 baseline rows)
and starts paying from the next completed block. The queue is clean. Nothing is written until you
save.”* `phase5-qa21-recheck.json` is the post-fix capture; `phase5-observations.json` is the
pre-fix capture kept as the finding. `GeneralHarvestLaunch` 12/12, `SettingsPage` 10/10 and
`GeneralHarvestRelease` 4/4 pass.

### QA26-23 — how it was made to pass

The first pass was recordable only as **Blocked**, for two setup reasons that were not product bugs:

1. **The queue was unseeded.** A demo reset leaves `team_harvest_ledger_since` empty on purpose, and
   `HarvestQueue::qualifyOne()` writes nothing until the queue is seeded. The guide had no step for
   this, so the activation hook was inert.
2. **The demo fixture had no purchase records.** `005_demo_tree.sql` gave juan, maria, peter and
   sarah `package_id` and `activated_at`, but no `activations` rows. The gate
   (`HarvestQueue::ACTIVE_BUYER`) requires an **approved activation** carrying the package, so peter
   and sarah did not count as paid directs and maria never reached three when david activated.

Both were fixed rather than hand-patched:

- `system/database/seeds/005_demo_tree.sql` now writes an approved `code` activation for each of the
  four paid demo members (amount = package price, `reviewed_at` = `activated_at`,
  `commission_processed_at` set so a replay cannot pay twice, `binary_processed_at` null). The insert
  is idempotent: a member with an existing activation is skipped. Re-running the seed left the count
  at five (four demo + david's).
- `DemoDataService::verify()` now checks the four approved, package-matched activations, and the
  reset/install verifiers count demo activations as fixture rows instead of leftover business rows.
- The guide gained **Part 3.3 — Seed the queue** (the required `bin/harvest_queue_seed.php` step, run
  after the reset and before the screens) and its QA26-23 troubleshooting row now points there
  first.

The re-run, from a clean reset on `ecowealth_sneat_qa26`:

- Reset (`02a-demo-reset-for-qa23.txt`): five members, four approved demo activations
  (`juan`, `maria`, `peter`, `sarah`), board unarmed, queue empty, ledger unseeded.
- Seed (`04a-queue-seed.txt`): `members: 0`, `inserted: 0`, baseline `2026-12-03 11:42:32`, both
  streams off, *“The activation hook is now live”*.
- QA26-22 re-checked first: maria's card still said **Not queued yet** (peter and sarah paid, david
  pending).
- David activated with `DEMO-PKGA-2A7K`: activation `#8`, `approved`, `code`, reviewed
  `2026-12-03 11:43:11`; *“Welcome aboard! Your membership is active with Package A.”*
- Queue (`QA26-23-queue.txt`):

  ```text
  maria   1   2026-12-03 11:43:11   activation
  ```

  One row, `source = activation`, written by the activation itself — nothing inserted by hand. The
  queue card shows `#1 @maria … activation` (`QA26-23-queue.png`); the members table shows maria with
  **HARVEST #1** (`QA26-23-member-list.png`).

Screen checks on maria's page (`/admin/members/24` in this run):

- The identity bar says **Members are suspended, never deleted: a Harvest position is permanent,
  and the database refuses to delete an account while it holds one (DOC-01).**
- The account action is **Suspend member** (she is active).
- No Delete button, link or menu item exists on her page or in the member list (DOM scan of `a`,
  `button` and `role="menuitem"` controls returned none).
- She was **not** suspended.

## Part 7 — the runbook check (QA26-24)

Run on 2026-12-03 against the same build (`4aa828f`), after the seven groups.

1. `php bin/build_install_sql.php --check` printed nothing and exited `0` — the committed bundle
   matches its sources (`12-build-check.txt`).
2. All five scripts the guide names exist: `general_harvest_launch.php`,
   `general_harvest_catchup.php`, `harvest_queue_seed.php`, `wallet_reconcile.php`,
   `general_harvest_arm.php`.
3. `docs/runbook.md` → **The launch (Phase 26F) — the go-live order** was read once cold. Every
   command and flag it names exists, and so do the settings anchor, the go-live card, the two
   tables and every column in its proof and rollback SQL, and all eight refusal reasons. No page or
   job says a free registration queues someone — line 142 says the opposite, and the surrounding
   mentions of registration describe the old `--legacy` rule as a defect to report.

Nothing in the section failed to match the build. The notes are in `13-runbook-read.md`.

## Housekeeping

- `system/app/config.local.php` was backed up, given the temporary
  `defined('DB_NAME') || define('DB_NAME', 'ecowealth_sneat_qa26');` line for this run, and then
  restored from the backup. The backup file was removed; `DB_NAME` resolves to `ecowealth_sneat`
  again and `grep qa26 system/app/config.local.php` prints nothing.
- `ecowealth_sneat_qa26` is left in place for review. The screenshots above were taken with david
  active and maria queued; a final demo reset afterwards re-verified the new fixture (four approved
  activations, board unarmed, queue unseeded), so the schema now shows the starting state again.
- The only application changes in this session are the QA26-21 fix (`074595e`) and the demo
  activation fixture/verifier change committed with this file.

## Checks run for the fixture change

```text
InstallTest               17 / 17
GeneralHarvestGate         8 / 8
GeneralHarvestTrigger      7 / 7
GeneralHarvestSeed         6 / 6
GeneralHarvestLaunch      12 / 12
HarvestQueue              32 / 32
GeneralHarvestRelease      4 / 4
DbResetTest               29 / 29
```

## Summary

```text
Schema: ecowealth_sneat_qa26        Build: 4aa828f (incl. the QA26-21 and demo-activation fixes)
Screen checks:  QA26-21 Pass   QA26-22 Pass   QA26-23 Pass
Runbook check:  QA26-24 Pass
Totals (of the 4 manual checks): 4 passed · 0 failed · 0 blocked
Automated groups: Gate 8/8 · Trigger 7/7 · Seed 6/6 · Launch 12/12 · Guard 2/2 · Queue 32/32 · Release 4/4 (71/71, 0 failed)
```
