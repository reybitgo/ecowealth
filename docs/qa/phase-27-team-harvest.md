# Phase 27 — Team Harvest copy pass: the QA walkthrough

**Phase:** 27 (27A the decisions → 27B the copy → 27C the docs → 27D this pack → 27E the release).
**Date:** 2026-12-03; released at 27E on 2026-12-04.
**Scope:** the Team Harvest gate copy — a member enters as an **active buyer** with N direct **active
buyers**, and the qualification instant is the later **package approval** — the guard that keeps the
registration rule out, and the regression that proves the engine did not change.
**Audience:** a tester who did **not** write 27B. Every check names the spec section
([`../team-harvest.md`](../team-harvest.md) §2, §3.1, §3.2, §6.1, §10.1) and an evidence file under
[`evidence/phase-27/`](evidence/phase-27/).

> **Read this first.** The copy checks need **no database and no browser**: the fragments are rendered
> from the test fixture and asserted by the view tests, and the guard reads the files. The engine
> regression runs on the **test schema** (`ecowealth_sneat_test`); never point it at `ecowealth_sneat`
> or a live shop. A check marked **manual** needs a running app and a browser and is **not** a pass until
> a second person has looked at the screen.

**How to run the automated checks**

```powershell
cd C:\laragon\www\ecowealth\system

php tests\run.php TeamHarvestCopy           # QA27-01, 02, 05…08, 12, 19
php tests\run.php TeamHarvestMemberView     # QA27-01…05
php tests\run.php TeamHarvestAdminView      # QA27-06…08
php tests\run.php TeamHarvestConfiguration  # QA27-09…11
php tests\run.php SettingsPage              # QA27-09, 10
php tests\run.php HarvestQueue              # QA27-13, 14
php tests\run.php HarvestQueueGuard         # QA27-16
php tests\run.php GeneralHarvestTrigger     # QA27-14, 15
php tests\run.php TeamHarvestRelease        # QA27-21…23
```

Each command is self-contained: it creates its own fixture, runs in a rolled-back transaction and prints
one PASS/FAIL line per case. Capture the output into the evidence file the check names. Run the groups
**one at a time** — each rebuilds `ecowealth_sneat_test`, and two at once collide.

---

## Section A — The copy, card by card (spec §2, §3.1, §3.2, §10.1)

### QA27-01 — The matrix card's purchases footnote

| Why it matters | This is the one sentence that must say both halves: the package is the gate, and a purchase fills no slot after it. |
|---|---|
| Where | `/earnings` → Team Harvest, matrix card; `TeamHarvestService::PURCHASES_COPY` |
| Evidence | `01-copy-guard.txt`, `02-member-cards.txt` |

Steps
1. Run `php tests\run.php TeamHarvestCopy`.
2. Run `php tests\run.php TeamHarvestMemberView`.
3. Read `PURCHASES_COPY` in `app/Services/TeamHarvestService.php`.

Expected
- The footnote names the **package** as the entry gate and says that once you qualify no purchase — yours
  or your teammates' — fills a slot.
- It does **not** contain *does not depend on any purchase*.
- The matrix card renders it once (`P20F-T14`).

### QA27-02 — The progress card, not queued

| Why it matters | The member must know what to ask their directs for: a paid package, not a signup. |
|---|---|
| Where | `/earnings` → Team Harvest, progress card |
| Evidence | `02-member-cards.txt` |

Steps: run `php tests\run.php TeamHarvestMemberView`.

Expected: the entry sentence says **when your Nth direct member's package is approved, you enter the
queue**; the count reads `X of Y direct active buyers`; the counter under the bar reads `X / Y paid`;
the rule names a **paid package**.

### QA27-03 — The progress card, queued

| Why it matters | The date on the card and the sentence beside it must name the same event. |
|---|---|
| Where | `/earnings` → Team Harvest, progress card, queued state |
| Evidence | `02-member-cards.txt` |

Expected: **you qualified … when that direct member's package was approved** — not *registered*.

### QA27-04 — The dashboard card

| Why it matters | Two cards for the same event must not argue. |
|---|---|
| Where | `/dashboard`, Team Harvest tile |
| Evidence | `02-member-cards.txt` |

Expected: the same words as QA27-02 for the same event.

### QA27-05 — The earnings FAQ's two answers

| Why it matters | A new member reads the FAQ before the card. |
|---|---|
| Where | `/earnings` → Team Harvest, FAQ |
| Evidence | `02-member-cards.txt` |

Expected
- *How do I qualify?* — N direct members **pay for a package**; an account that has not paid does not
  count.
- *Does buying anything help?* — buying a package is what opens your gate; repeat purchases do not fill a
  level.
- Neither answer says *register*.

### QA27-06 — The admin member card

| Why it matters | An administrator must be able to answer a member's question without the runbook. |
|---|---|
| Where | `/admin/members/{id}` → Team Harvest |
| Evidence | `03-admin-cards.txt` |

Expected: the queue sentence says **their Nth direct member's package is approved**; the qualified-at
sentence names the approval; the tile label still reads **Direct members**. The tile counts **accounts**
and names how many have paid (`2 · 1 paid`), while the sentence counts **paid buyers** against the gate
(`1 of 3`) — one card, two questions, two numbers that are allowed to differ.

### QA27-07 — The admin queue card, empty and populated

| Why it matters | The empty state is where an operator forms the rule. |
|---|---|
| Where | `/admin/members`, Team Harvest queue card |
| Evidence | `03-admin-cards.txt` |

Expected: *a member enters the queue as an **active buyer** with N direct **active buyers***; *the first
member to reach N direct active buyers takes position #1*; positions never renumber.

### QA27-08 — The admin report

| Why it matters | The report and the card must agree word for word. |
|---|---|
| Where | `/admin/reports` → Team Harvest bonus |
| Evidence | `03-admin-cards.txt` |

Expected: the empty-state sentence names N direct **active buyers**.

> **The manual read — recorded as manual, not run in this pass.** The eight fragments above read in a
> browser, as the member and as the admin, are QA27-M1 in
> [`evidence/phase-27/manual-read-20261203.txt`](evidence/phase-27/manual-read-20261203.txt). That file
> carries the one-line-per-screen checklist; it is **not** a pass until a second person has signed it.
> A screen that contradicts the card is a **27B** defect, fixed in 27B, never a 27D pass.
>
> **27E read the eight screens again** on a fresh scratch install (`ecowealth_sneat_qa27`: a plain
> `database/install.sql` plus the demo tree), with the sentences each page rendered. The transcript is
> [`evidence/phase-27/manual-read-20261204.txt`](evidence/phase-27/manual-read-20261204.txt); every
> gate sentence names a paid package or an active buyer and no screen says *register*. The read was done
> by the agent that wrote 27E, so the second-person line on the sign-off sheet is still the owner's.

---

## Section B — The labels and the setting (plan D-27-1)

### QA27-09 — The label, the range and the value

| Why it matters | D-27-1 = A corrected the sentences and left the labels alone; four tests and the P19E smoke check depend on it. |
|---|---|
| Where | `/admin/settings` → Commissions → Team Harvest bonus |
| Evidence | `04-settings-labels.txt`, `01-copy-guard.txt` |

Steps: run `php tests\run.php TeamHarvestConfiguration` and `php tests\run.php SettingsPage`.

Expected: the field label reads **Direct members needed to qualify**; the range is `gte:1|lte:10`; the
default is **3**; `TeamHarvestConfigurationTest:219`, `SettingsPageTest:712/734` and
`TeamHarvestAdminViewTest:837` are green **without an edit**.

### QA27-10 — The hint's paid sentence

| Why it matters | The hint is the one place an operator reads the rule in full. |
|---|---|
| Where | `/admin/settings`, under the gate field |
| Evidence | `04-settings-labels.txt` |

Expected: the hint says *at least this many of their direct members have **paid for a package** — a
registered account does not count* (26H's copy, unchanged by 27B).

### QA27-11 — The depth hint and the depth rule

| Why it matters | 27B edited three views but not the depth semantics. |
|---|---|
| Where | `/admin/settings`, depth field and the generated ladder |
| Evidence | `04-settings-labels.txt` |

Expected: *Levels that pay* still explains that levels above the depth complete but are marked **not
paid** and keep their amounts (`P20B-T10`).

### QA27-12 — The setting's description in the three operator documents

| Why it matters | The operator docs described the gate as a count of member accounts until 27C. |
|---|---|
| Where | `system/README.md`, [`../deploy.md`](../deploy.md), [`../admin-guide.md`](../admin-guide.md) |
| Evidence | `01-copy-guard.txt`, `07-docs-cold-read.txt` |

Expected: all three name direct **active buyers** and a package that has been **paid for**; the value
`3` and the range `1–10` are unchanged.

---

## Section C — The engine is untouched (regression)

### QA27-13 — A registration queues nobody

| Why it matters | The copy must not imply that a signup opens the gate — and the engine must not do it either. |
|---|---|
| Where | `harvest_queue` on the test schema |
| Evidence | `05-engine-regression.txt` (`P26D-T4`) |

Steps: run `php tests\run.php HarvestQueue`.

Expected: a free registration writes no queue row and launches nothing; the activation is the only
trigger.

### QA27-14 — An activation approval queues the buyer and the sponsor, ancestor first

| Why it matters | This is the event the corrected copy names. |
|---|---|
| Where | `harvest_queue` after `ActivationService::complete()` |
| Evidence | `05-engine-regression.txt`, `08-trigger.txt` (`P26C-T16/T18`, `P26C-T19`) |

Steps: run `php tests\run.php HarvestQueue` and `php tests\run.php GeneralHarvestTrigger`.

Expected: the third paid direct's approval queues the buyer and, when their gate also completes, the
sponsor **before** the buyer; the code, e-wallet and manual routes queue at approval.

### QA27-15 — An upgrade queues nobody

| Why it matters | A second package is not an eligibility event. |
|---|---|
| Where | `harvest_queue` after a second approval |
| Evidence | `08-trigger.txt` (`P26C-T10`) |

Expected: no new row, no moved position, no second award.

### QA27-16 — The deletion refusal

| Why it matters | A position is permanent; 27B changed no schema and no guard. |
|---|---|
| Where | `fk_hq_user`, migration `030` |
| Evidence | `05-engine-regression.txt` (`P26G-T6`) |

Expected: the FK is `ON DELETE RESTRICT`; deleting a queued member is refused and the position survives;
suspension is the supported path.

### QA27-17 — The catch-up and the doctor

| Why it matters | The copy pass moved no money; the doctor is the read that proves the stream is healthy. |
|---|---|
| Where | `php bin\team_harvest_catchup.php --doctor` |
| Evidence | `06-gate-commands.txt` |

Expected: exit **0** and a green doctor. On a development copy two warnings are expected and are not
failures: the queue is unseeded and the switch is off.

### QA27-18 — `wallet_reconcile` exit 0

| Why it matters | No award and no wallet movement may appear because of a sentence. |
|---|---|
| Where | `php bin\wallet_reconcile.php` |
| Evidence | `06-gate-commands.txt` |

Expected: exit **0**, the Team Harvest section clean.

---

## Section D — The copy guard (plan §1.3 commit 1)

### QA27-19 — The guard is red on the 26H tree and green now

| Why it matters | A guard written after the copy is a test that could not have failed. |
|---|---|
| Where | `tests/Cases/TeamHarvestCopyTest.php` |
| Evidence | `copy-guard-red-20261203.txt` (the red run), `01-copy-guard.txt` (the green run) |

Steps
1. Read the red transcript: tree `1952fa8` (branch `p27b-guard-red`), `Cases: 4 Passed: 1 Failed: 3`,
   each failure naming a real defect.
2. Run `php tests\run.php TeamHarvestCopy` on this tree.

Expected: the red run is recorded **before** the copy changed; the green run is **4 / 4**.

### QA27-20 — The sweep's list

| Why it matters | The copy must cover every Team surface that named the gate, not the six rows the plan sampled. |
|---|---|
| Where | [`evidence/phase-27/sweep-20261203.txt`](evidence/phase-27/sweep-20261203.txt) |
| Evidence | `sweep-20261203.txt` |

Expected: the label count is on the first line; the four lists are complete; the two `_general_*`
surfaces are listed as out of scope; every Team hit is fixed or explained.

---

## Section E — The release (27E)

### QA27-21 — `APP_PHASE` is 27

| Why it matters | The badge is 27E's, not 27B's: a status line or a badge that claims a release early is a document that is early. |
|---|---|
| Where | `app/config.php`, `HardeningTest`, the four release guards |
| Evidence | `09-release.txt` |

Expected (at 27E): `APP_PHASE = 27`, `HardeningTest` and the four release guards assert it.

**Status (27E, 2026-12-04): pass.** `APP_PHASE` is 27; `HardeningTest`, `BinaryReleaseTest`,
`PackageBinaryReleaseTest` and `GeneralHarvestReleaseTest` assert it, and `TeamHarvestReleaseTest`
(P27E-T1) pins all five.

### QA27-22 — The tag

| Why it matters | The release is a tag on a clean tree. |
|---|---|
| Evidence | `09-release.txt` |

Expected (at 27E): `p27e-release` exists on the last commit and `git status` is clean; `p27a-decisions`,
`p27b-copy`, `p27c-docs` and `p27d-qa` are in its history.

**Status (27E, 2026-12-04): pass.** The tag `p27e-release` is on the release commit and
`git status` is clean; `docs/phase-log.md` and `sign-off-sheet.md` name it.

### QA27-23 — The sign-off row

| Why it matters | The decisions the phase applied must be cited where the release is signed. |
|---|---|
| Where | [`sign-off-sheet.md`](sign-off-sheet.md) |
| Evidence | `sign-off-sheet.md` |

Expected: a **Phase 27** row exists and cites **D-27-1** and **D-27-2**. It is **unsigned** until 27E.

**Status (27E, 2026-12-04): signed.** The row is ticked and cites both decisions.

---

## Sign-off

| | |
|---|---|
| Tester (not the author) | ______________________ |
| Date | ______________________ |
| Schema used | `ecowealth_sneat_test` for the regression; no database for the copy checks |
| Automated checks | QA27-01…20 — see `evidence/phase-27/` |
| Manual/browser checks | QA27-M1 (the eight screens) — read at 27E on `ecowealth_sneat_qa27` (transcript `evidence/phase-27/manual-read-20261204.txt`); a second person still signs it |
| Release checks | QA27-21…23 — executed at 27E; see `evidence/phase-27/09-release.txt` |

A check is signed only when its evidence file exists and the command's exit code was read. A **manual**
check is not a pass until a second person has looked at the screen.
