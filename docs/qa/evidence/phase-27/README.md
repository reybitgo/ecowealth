# Phase 27 — the evidence index

Phase 27 is the **Team Harvest copy pass** ([plan](../phase-27-team-harvest-launch.md)): 27B corrected
the gate copy and added the guard, 27C wrote the docs, 27D is this pack and its evidence, and 27E is the
release. **No money, no position, no schema and no migration.**

Tree: `c0c2979` (branch `p27-sweep`) · Date: 2026-12-03 · Schema: `ecowealth_sneat_test`.

**27E released the copy on 2026-12-04**: `APP_PHASE` moved 26 → 27, the five phase-badge guards
follow it, and the tag `p27e-release` is on the record commit. Nothing else in this folder moved.

Every transcript below was produced on that tree, after three corrections: the 27B follow-up `70d2a85`
moved the gate count from `HarvestQueue::directs()` (member accounts) to `HarvestQueue::activeDirects()`
(paid buyers), `11ec079` split the admin card's two counts so one card never carries two different
`of 3` figures, and `c0c2979` labelled the member card's counter (`1 / 3 paid`).

| File | Covers | Command | Result |
|---|---|---|---|
| `sweep-20261203.txt` | QA27-20 — the step-0 sweep: the four lists, the label count, the `_general_*` surfaces out of scope | `grep -rn` over `app/views`, `app/Services`, `app/Models` | recorded, branch only |
| `copy-guard-red-20261203.txt` | QA27-19 — the guard's **red** run on the 26H tree (`1952fa8`, branch `p27b-guard-red`) | `php tests\run.php TeamHarvestCopy` | **1 / 4**, 3 named failures |
| `01-copy-guard.txt` | QA27-01, 05, 19 — the guard and the constants on the corrected tree | `php tests\run.php TeamHarvestCopy` | **4 / 4** |
| `02-member-cards.txt` | QA27-01…05 — the member surfaces rendered from the fixture | `php tests\run.php TeamHarvestMemberView` | **19 / 19** |
| `03-admin-cards.txt` | QA27-06…08 — the admin surfaces rendered from the fixture | `php tests\run.php TeamHarvestAdminView` | **23 / 23** |
| `04-settings-labels.txt` | QA27-09…11 — the label, the hint and the depth rule | `php tests\run.php TeamHarvestConfiguration` and `SettingsPage` | **25 / 25** and **10 / 10** |
| `05-engine-regression.txt` | QA27-13, 14, 16 — the queue contract and the deletion guard | `php tests\run.php HarvestQueue` and `HarvestQueueGuard` | **32 / 32** and **2 / 2** |
| `06-gate-commands.txt` | QA27-17, 18 — the bundle check, the reconcile and the doctor | `php bin\build_install_sql.php --check`, `php bin\wallet_reconcile.php`, `php bin\team_harvest_catchup.php --doctor` | all **exit 0** |
| `07-docs-cold-read.txt` | QA27-12 and 27C's cold read — the three operator docs and the spec's gate sections | `grep -n` over `team-harvest.md`, `system/README.md`, `docs/deploy.md`, `docs/admin-guide.md` | every hit allowed and explained in the file; no stale operator line |
| `08-trigger.txt` | QA27-14, 15 — the activation approval and the upgrade | `php tests\run.php GeneralHarvestTrigger` | **7 / 7** |
| `09-release.txt` | QA27-21…23 — the badge, the four earlier guards, the docs cold read, the tag and the signed row | `php tests\run.php TeamHarvestRelease`, `php -r "require 'app/config.php'; echo APP_PHASE;"`, `git tag -l p27e-release` | **4 / 4**, `27`, the tag on the record commit |
| `manual-read-20261203.txt` | QA27-M1 — the eight screens read in a browser | manual | **NOT RUN** — recorded as manual |

## The two stale cases, and why they were repaired

`TeamHarvestConfiguration` was **23 / 25** on the copy tree, and both failures were stale phase-20
cases, red since 26H:

- `P20B-T1` asserted lowercase *nothing can pay until the queue exists* where the shipped card starts
the sentence with *Nothing* — a one-character drift, not a behaviour change.
- `P20B-T20` asserted `APP_PHASE = 23`. The badge belongs to `HardeningTest` and the four release
guards, not to a configuration case; a literal here would go stale at every release.

`11ec079` fixes the first to match the shipped sentence and removes the second literal, leaving the
case its real subject: the schema (42 tables, 89 settings, ten ladder rows). The group is **25 / 25**.

## One count per question

The same commit fixes **27D-F1**: the admin member card's gate sentence counted paid buyers while the
tile beside it counted member accounts, both against `of 3`. The tile now reads `2 · 1 paid` (accounts,
then how many have paid) and the sentence keeps the gate's own denominator. `P20E-T10` now builds that
fixture — one paid and one unpaid direct — and asserts both strings (`Not qualified: 1 of 3 direct
active buyers.` beside `2 · 1 paid`), so the two numbers are proved to differ and neither is mislabelled;
`03-admin-cards.txt` records the case passing.

**27D-F2 — the member counter's label.** The member earnings card's counter read `Direct members 1 / 3`,
which read as a count of the member's directs while the number was the paid gate. It now reads
`1 / 3 paid`, and the bar's aria-label names the paid package. `02-member-cards.txt` records `P20F-T6`
passing on a fixture with two directs and one paid, which asserts `1 / 3 paid` and forbids
`Direct members 1 / 3`.

## What a manual check means

`manual-read-20261203.txt` is **not** a pass. It is the checklist a second person fills in against a
running app on a scratch schema. Phase 26's pack carries the same rule: a manual check is signed only
after someone who did not write the phase has looked at the screen.
