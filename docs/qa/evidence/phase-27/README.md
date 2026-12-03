# Phase 27 — the evidence index

Phase 27 is the **Team Harvest copy pass** ([plan](../phase-27-team-harvest-launch.md)): 27B corrected
the gate copy and added the guard, 27C wrote the docs, 27D is this pack and its evidence, and 27E is the
release. **No money, no position, no schema and no migration.**

Tree: `70d2a85` (branch `p27-sweep`) · Date: 2026-12-03 · Schema: `ecowealth_sneat_test`.

Every transcript below was produced after the 27B follow-up `70d2a85`, which moved the gate count from
`HarvestQueue::directs()` (member accounts) to `HarvestQueue::activeDirects()` (paid buyers).

| File | Covers | Command | Result |
|---|---|---|---|
| `sweep-20261203.txt` | QA27-20 — the step-0 sweep: the four lists, the label count, the `_general_*` surfaces out of scope | `grep -rn` over `app/views`, `app/Services`, `app/Models` | recorded, branch only |
| `copy-guard-red-20261203.txt` | QA27-19 — the guard's **red** run on the 26H tree (`1952fa8`, branch `p27b-guard-red`) | `php tests\run.php TeamHarvestCopy` | **1 / 4**, 3 named failures |
| `01-copy-guard.txt` | QA27-01, 05, 19 — the guard and the constants on the corrected tree | `php tests\run.php TeamHarvestCopy` | **4 / 4** |
| `02-member-cards.txt` | QA27-01…05 — the member surfaces rendered from the fixture | `php tests\run.php TeamHarvestMemberView` | **19 / 19** |
| `03-admin-cards.txt` | QA27-06…08 — the admin surfaces rendered from the fixture | `php tests\run.php TeamHarvestAdminView` | **23 / 23** |
| `04-settings-labels.txt` | QA27-09…11 — the label, the hint and the depth rule | `php tests\run.php TeamHarvestConfiguration` and `SettingsPage` | `SettingsPage` **10 / 10**; `TeamHarvestConfiguration` **23 / 25** — see the note below |
| `05-engine-regression.txt` | QA27-13, 14, 16 — the queue contract and the deletion guard | `php tests\run.php HarvestQueue` and `HarvestQueueGuard` | **32 / 32** and **2 / 2** |
| `06-gate-commands.txt` | QA27-17, 18 — the bundle check, the reconcile and the doctor | `php bin\build_install_sql.php --check`, `php bin\wallet_reconcile.php`, `php bin\team_harvest_catchup.php --doctor` | all **exit 0** |
| `07-docs-cold-read.txt` | QA27-12 and 27C's cold read — the three operator docs and the spec's gate sections | `grep -n` over `team-harvest.md`, `system/README.md`, `docs/deploy.md`, `docs/admin-guide.md` | every hit allowed and explained in the file; no stale operator line |
| `08-trigger.txt` | QA27-14, 15 — the activation approval and the upgrade | `php tests\run.php GeneralHarvestTrigger` | **7 / 7** |
| `manual-read-20261203.txt` | QA27-M1 — the eight screens read in a browser | manual | **NOT RUN** — recorded as manual |

## The two red lines in `04-settings-labels.txt`

`TeamHarvestConfiguration` reports **23 / 25**. Both failures are **pre-existing and unrelated to
27B**, and neither file was edited by this phase:

- `P20B-T1` asserts the settings card says *nothing can pay until the queue exists*. 26H (`42ec994`)
  replaced that copy with the shared-launch state; the case pins a phrase that is no longer shipped.
- `P20B-T20` asserts `APP_PHASE = 23` with the comment *23G owns the release badge*. The badge has been
  24 and then 26 since; the case is a phase-23 record.

They are recorded here and in the phase log, not fixed in 27D: a phase-record assertion is corrected in
its own phase, and 27D proves a tree — it never changes one.

## What a manual check means

`manual-read-20261203.txt` is **not** a pass. It is the checklist a second person fills in against a
running app on a scratch schema. Phase 26's pack carries the same rule: a manual check is signed only
after someone who did not write the phase has looked at the screen.
