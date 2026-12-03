# Phase 26 — Part 5 screen-check results

**Date:** 2026-12-03 · **Schema:** `ecowealth_sneat_qa26` · **Commit under test:** `3d78796`
**Scope:** Part 4 (point the browser at the scratch schema) and Part 5 (the three screen checks) of
[`docs/qa/phase-26-manual-qa-beginner.md`](../../../phase-26-manual-qa-beginner.md).
Parts 6–7 (the seven automated groups and the runbook check) were **not run** in this session.

## Part 4 — the browser read qa26

Signed in as `superadmin` / `Super@123`. **Members** listed exactly the five demo accounts
(`juan`, `maria`, `peter`, `sarah`, `david`), and no Delete control appeared in the list.
The app was reading `ecowealth_sneat_qa26`, not the development copy.

## Results

| Check | Result | Evidence | Note |
|---|---|---|---|
| QA26-21 | **Pass** | `QA26-21a-admin-card.png`, `QA26-21b-go-live-card.png`, `phase5-qa21-recheck.json` | the first pass found two defects (below); both were fixed and the check re-run on the same qa26 board |
| QA26-22 | **Pass** | `QA26-22-member-below-gate.png` | badge, both sentences, helper; no position, peso amount or date |
| QA26-23 | **Blocked** | `QA26-23-suspend-never-delete.png`, `QA26-23-member-list.png` | david activated, but no queue row was written; the scratch schema is unseeded, so the activation hook is inert (Rule 2). Page copy and the Suspend action were still verified |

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

### QA26-23 — why it is blocked

- Signing in as `david` / `Demo@1234` and redeeming `DEMO-PKGA-2A7K` succeeded:
  *“Welcome aboard! Your membership is active with Package A.”* Activation #1 is `approved`, and
  `users` shows david active with package 1.
- Maria now has **3 paid direct members** (`peter`, `sarah`, `david`).
- `harvest_queue` is still empty:

  ```sql
  SELECT u.username, q.id, q.qualified_at, q.source
    FROM ecowealth_sneat_qa26.harvest_queue q
    JOIN ecowealth_sneat_qa26.users u ON u.id = q.user_id
   ORDER BY q.id;
  -- (no rows)
  ```

- Cause: the Part 3 demo reset leaves the queue **unseeded** (`team_harvest_ledger_since` is empty;
  `bin/wallet_reconcile.php` prints `[unseeded] the queue is not seeded`). `HarvestQueue::qualifyOne()`
  returns `null` until `seeded()` is true — the hook is inert until the seed has run (Rule 2). The
  guide forbids running the real launch, so the precondition cannot be produced by the documented
  steps.
- Per the guide's troubleshooting, the check is recorded **Blocked**; no queue row was inserted by
  hand, and nothing was suspended.

### QA26-23 — what was verified anyway

- Maria's identity bar says **Members are suspended, never deleted: a Harvest position is permanent,
  and the database refuses to delete an account while it holds one (DOC-01).**
- Her account action is **Suspend member**.
- No Delete button, link or menu item exists on her page or in the members list (DOM scan of
  `a`, `button` and `role="menuitem"` controls returned none).

## Housekeeping

- `system/app/config.local.php` was backed up, given the temporary
  `defined('DB_NAME') || define('DB_NAME', 'ecowealth_sneat_qa26');` line for this run, and then
  restored from the backup. The backup file was removed; `DB_NAME` resolves to `ecowealth_sneat`
  again and `grep qa26 system/app/config.local.php` prints nothing.
- `ecowealth_sneat_qa26` is left in place for review, with david activated by the QA26-23 step.
- No application, test or data file was changed by this run.

## Summary

```text
Schema: ecowealth_sneat_qa26        Build: 3d78796 + the QA26-21 fix
Screen checks:  QA26-21 Pass   QA26-22 Pass   QA26-23 Blocked
Totals (of the 3 screen checks): 2 passed · 0 failed · 1 blocked
```
