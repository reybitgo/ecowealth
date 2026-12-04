# EcoWealth — Phase 27 implementation plan: the Team Harvest copy, the QA pack and the release

**Status:** plan — **27A signed 2026-12-03** (D-27-1 = A, D-27-2 = A; §13). **27B landed** (the
constant, the guard, the five screens, `system/README.md`; tag `p27b-copy`); **27C and 27D landed**
(the docs, the QA pack and the evidence index; tags `p27c-docs`, `p27d-qa`). **27E (the release) landed 2026-12-04**:
`APP_PHASE` is 27, the five guards assert it and the spec's status line reads released; tag
`p27e-release`. The sequence is proposed; the report is written **after** 27E.
**Date:** 2026-12-03.
**Audience:** the product owner (27A), the developer (27B–27C), QA (27D) and whoever signs the
release (27E).
**Scope:** implement the open copy defect of [`team-harvest.md`](team-harvest.md) §10.1 — the member
and admin surfaces that still say a **registration** opens the Team gate — plus the tests that pin the
copy, the QA pack and the release.
**Out of scope:** the engine. The trigger, the gate, the qualification instant, ancestor-first ordering,
the deletion guard and the shared queue shipped in 26B–26H and are **not** touched here. Also out of
scope: the Team pool mechanics (there are none to change), the General member cards (`_general_*`, which
are a separate copy pass), the ladder freeze, and the phase-20 and phase-24 QA packs (records of their
phases, not live documentation).
**Related:** [`team-harvest.md`](team-harvest.md) (the as-built specification; §10.1 is the defect),
[`phase-26-general-harvest-launch.md`](phase-26-general-harvest-launch.md) (the plan this one mirrors),
[`phase-26-implementation-sequence.md`](phase-26-implementation-sequence.md),
[`phase-27-implementation-sequence.md`](phase-27-implementation-sequence.md) (the order and the commit
boundaries), [`phase-26-implementation-report.md`](phase-26-implementation-report.md),
[`general-harvest.md`](general-harvest.md) (the shared gate),
[`qa/phase-26-general-harvest.md`](qa/phase-26-general-harvest.md) (the pack to mirror),
[`qa/phase-20-team-harvest.md`](qa/phase-20-team-harvest.md) (the Phase 20 contract),
[`runbook.md`](runbook.md).

---

## 0. The plan in one page

### 0.1 What phase 27 is, and what it is not

Phase 26 changed **behaviour** and proved it. Phase 27 changes **sentences** and proves they match the
behaviour. The engine is done; the product still contradicts it.

| Question | Answer |
|---|---|
| Is there a predicate, a trigger, an unhook, a seed or a launch in phase 27? | **No.** They shipped in 26B–26F, under those letters. There is nothing to re-implement, and this plan does not invent phases that have no work |
| Does phase 27 change the gate, the instant or the ordering? | **No.** `HarvestQueue::qualifies()` and `qualificationInstant()` are the specification; a second rule in the copy would be a second rule in the product |
| Does phase 27 write a migration? | **No** — unless D-27-2 chooses B (a Team ladder freeze), the only option here that would add schema |
| Does phase 27 move money? | **No.** Neither the copy nor its tests write an award or a wallet movement |
| Does phase 27 write a queue row? | **No.** A registration still writes nothing (26D), and the copy must not imply otherwise |
| What does phase 27 ship? | The corrected member and admin copy, the test expectations that pin it, a copy guard so the defect cannot come back, the QA pack, `APP_PHASE = 27` and the release record |

**The letters are re-used for different work.** Phase 27's `27A`–`27E` are a decision, the copy pass, the
docs, the QA pack and the release. None of them is phase 26's `26A`–`26H`, and nothing in this plan takes
26's letters to mean 26's work.

### 0.2 Why the Team stream still needs a phase

Because the engine is right and the product says the opposite. Measured on the 26H tree:

- `TeamHarvestService::PURCHASES_COPY` (`system/app/Services/TeamHarvestService.php:106`) tells the
  member that *the bonus does not depend on any purchase — yours or your teammates'*;
- the earnings FAQ (`system/app/views/member/earnings.php:504`) answers *how do I qualify?* with
  *N members register with you as their sponsor. That is all.*;
- the earnings FAQ (`:510`) answers *does buying anything help?* with *No. Purchases play no part in
  this bonus.*;
- the progress card (`system/app/views/member/earnings/_team_progress.php:92`) says *when your Nth
  direct member registers, you enter the queue*;
- the admin member card (`system/app/views/admin/members/_team_harvest.php:110`) says *they enter the
  queue when their Nth direct member registers*;
- the admin queue card (`system/app/views/admin/members/_harvest.php:39`) says *a member enters the
  queue when they hold N direct member accounts*.

Under the shipped gate each of those is false: the package is the entry ticket, and the event is the
**activation approval**. A member who reads the card will not buy a package to open their own gate, and
will not tell their three directs to — which is exactly the failure the specification's §2 and §3.1 were
written to prevent.

### 0.3 The phases

| Phase | Name | Depends on | Writes money or positions? | Tag |
|---|---|---|---|---|
| **27A** | The two decisions and the acknowledgement (docs only) | — | no | `p27a-decisions` |
| **27B** | The copy pass: `PURCHASES_COPY`, the five screens, `system/README.md`, the tests, the copy guard | 27A | no | `p27b-copy` |
| **27C** | The docs: the spec status, the runbook, the phase log, `docs/deploy.md`, `docs/admin-guide.md`, the QA README | 27B | no | `p27c-docs` |
| **27D** | The QA pack and the evidence index | 27B | no | `p27d-qa` |
| **27E** | The release: `APP_PHASE = 27`, the release tests, the sign-off row | 27B–27D | no | `p27e-release` |

### 0.4 The three hard rules

1. **27A first.** The copy voice (D-27-1) and the ladder decision (D-27-2) are named, owned and dated
   before a string changes. A phase that "needs" the answer stops and returns to 27A; it never guesses.
2. **A string and its test ship in one commit.** A string without its test leaves the suite red; a test
   without its string leaves the product wrong. The constants, the five screens, `system/README.md` and the
   test expectations are **one release unit**.
3. **Nothing in phase 27 touches the engine.** No migration, no trigger, no seed, no arm, no settle call,
   no queue write. `php bin/wallet_reconcile.php` exits 0 before and after, and
   `php bin/team_harvest_catchup.php --doctor` is green before and after. `git diff` proves it: additions
   to strings and tests only.

### 0.5 There is no cutover in phase 27

The 26 plan had a cutover (§11) because a queue built by the old rule had to be reset. Phase 27 has
none: copy is not data, and the engine's facts are already correct. An installation that still holds an
**old-rule queue** is 26E's cutover, not this phase's — `php bin/harvest_queue_seed.php --legacy` names
it and the General Harvest arm refuses it. Phase 27 must not imply that the copy makes an old queue valid.

---

## 1. Today's code, measured

Every row below was read from the 26H tree on 2026-12-03, not from this plan. File paths are relative to
the repository root; the commands in §5 run from `system/`.

### 1.1 The engine — no gap

These rows are green on purpose. They are the evidence that phase 27 has no engine work, and the tests in
§7 must keep them green.

| # | Spec (`team-harvest.md`) | Code today | Gap |
|---|---|---|---|
| 1 | **Trigger**: a successful first activation approval (§3.2) | `ActivationService::complete()` → `TeamHarvestService::onActivated()` | none (26C) |
| 2 | **Gate**: active buyer + N direct active buyers (§3.1) | `HarvestQueue::qualifies()`, `gateCount()` | none (26B/26C) |
| 3 | **`qualified_at`**: the later of the two approved purchases (§3.3) | `HarvestQueue::qualificationInstant()` | none (26B) |
| 4 | **Ancestor first** on a tie (§3.2 step 3) | `TeamHarvestService::onActivated()`: sponsor, then buyer | none (26C) |
| 5 | **Qualification order, append-only** (§3.3) | `harvest_queue.qualified_at` and `id`; `qualifyOne()` writes once | none (26D/26E) |
| 6 | **Suspend, never delete** (§7.3) | `harvest_queue.fk_hq_user` is `ON DELETE RESTRICT` (migration `030`) | none (26G) |
| 7 | **No Team arm; the seed is the cut** (§1.2, §4.5) | `HarvestQueue::seed()` writes `baseline_n`; there is no arm | none (26E) |
| 8 | **Baseline never paid; credited once** (§4.3–§4.5) | `team_harvest_awards` unique on `(user_id, level)`; a `baseline` row has no ledger id | none (20) |
| 9 | **Catch-up, doctor, reconcile** (§7.6) | `bin/team_harvest_catchup.php --doctor`; `TeamHarvestService::reconcile()` | none (20) |

**One policy is already recorded and needs no decision here:** the settings **hint**
(`system/app/Controllers/AdminSettingsController.php:524`) was rewritten in 26H and now says *a member
enters the queue only when they and at least this many of their direct members have paid for a package — a
registered account does not count.* That is the paid gate, in the operator's words, in the one place an
operator reads it.

### 1.2 The copy — the measured gap

Every row is a sentence a member or an administrator can read today that the shipped gate makes false.

| # | Where | Says today | The shipped rule |
|---|---|---|---|
| 1 | `system/app/Services/TeamHarvestService.php:106` (`PURCHASES_COPY`) | "This bonus does not depend on any purchase — yours or your teammates'." | the package is the **entry gate**; repeat purchases fill no slot (§2) |
| 2 | `system/app/views/member/earnings.php:504` (FAQ "How do I qualify?") | "N members register with you as their sponsor. That is all." | N direct members **pay for a package**; registering counts for nothing (§3.1) |
| 3 | `system/app/views/member/earnings.php:513` (FAQ "Does buying anything help?") | "No. Purchases play no part in this bonus." | buying is what opens the gate; repeat buying fills no level (§2, §3.1) |
| 4 | `system/app/views/member/earnings/_team_progress.php:92` | "When your Nth direct member registers, you enter the queue…" | when that direct's **package is approved** (§3.2) |
| 5 | `system/app/views/member/earnings/_team_progress.php:110` | "You qualified for position #N when you registered your Nth direct member." | when that direct's **activation was approved** (§3.2) |
| 6 | `system/app/views/member/dashboard/_team_harvest.php:96` | "When your Nth direct member registers, you enter the queue…" | when that direct's **package is approved** (§3.2) |
| 7 | `system/app/views/admin/members/_team_harvest.php:110` | "They enter the queue when their Nth direct member registers; from that instant…" | when that direct's **package is approved** (§3.2) |
| 8 | `system/app/views/admin/members/_harvest.php:52` | "A member enters the queue when they hold N direct member accounts. Positions are fixed for ever…" | an active buyer + N direct **active buyers**; positions never renumber (§3.1, §3.3) |
| 9 | `system/app/views/admin/members/_harvest.php:80` | "The first member to reach N direct members takes position #1." | N direct **active buyers** (§3.1) |
| 10 | `system/app/views/admin/reports/_team_harvest.php:138` | "N direct members takes position #1." | N direct **active buyers** (§3.1) |
| 10a | `member/earnings/_team_progress.php:91`, `member/dashboard/_team_harvest.php:95`, `admin/members/_team_harvest.php:108` | "You are not qualified yet: X of Y direct members." | the count is `HarvestQueue::directs()` — direct **member accounts**, not active buyers; a member with three registered directs and no package reads 3 of 3 and is still not queued (§3.1) |
| 10b | `system/app/views/admin/members/_team_harvest.php:135` | "… on their Nth direct member" | the instant is the later **package approval**, not the moment the Nth account existed (§3.2) |
| 10c | `system/app/views/admin/settings/_harvest_go_live.php:122` | "Gate at the seed — N direct member(s)" | the gate's unit is a **direct active buyer**; a label, so D-27-1's A leaves it and B renames it (§3.1) |
| 11 | `system/README.md:1481` (settings table) | "Direct **member** accounts needed to enter the queue (1–10)" | direct **active buyers** — members who have paid for a package |
| 12 | `docs/deploy.md:1519` (settings table) | "Direct **member** accounts needed to enter the queue, 1–10." | same correction |
| 13 | `docs/admin-guide.md:769` | "a member enters the queue at this many direct **member** accounts" | "at this many direct **active buyers**" |

Rows 1–10 and 10a–10c are product copy; 11–13 are the operator documentation of the same setting. The **value** `3`
and the **range** `1–10` are correct in every row and do not change: `team_harvest_qualify_directs` still
answers *how many*, and phase 27 corrects only *of what*.

**The labels stay as they are.** `"Direct members"` (the progress label, `_team_progress.php:95`; the
admin tile, `admin/members/_team_harvest.php:117`) and `"Direct members needed to qualify"` (the settings
field, `AdminSettingsController.php:521`) are noun phrases, not rules. The **hint** under the setting already
carries the rule in full, so correcting the sentences is enough and D-27-1 option A is the minimum-change
answer. The labels are option B and are costed in §2.1.

**The Step-0 sweep corrected this table (2026-12-03).** The four `grep` lists are
[`docs/qa/evidence/phase-27/sweep-20261203.txt`](qa/evidence/phase-27/sweep-20261203.txt). Its rows account for
15 user-facing Team surfaces — the ten above, row 10a's three count sentences, and rows 10b and 10c — and it
corrected two line numbers (row 3 `:510`→`:513`, row 8 `:39`→`:52`). It also found the guard's phrase set too
narrow: `No. **Purchases** play no part` is capitalised (`earnings.php:513`) and `members register with you`
(`:504`) is in none of the four phrases, so 27B's guard must match both. Row 10a is a **data read**, not only
a sentence; 27A must cost it before 27B is planned.

### 1.3 The tests that pin the copy

| Test | Line | Pins | Moves in 27B? |
|---|---|---|---|
| `system/tests/Cases/TeamHarvestMemberViewTest.php` | 924 | `e(PURCHASES_COPY)` on the matrix card | **yes** — the string changes |
| `system/tests/Cases/TeamHarvestMemberViewTest.php` | 576 | "You are not qualified yet: 2 of 3 direct members." (row 10a) | **yes**, if 27A corrects the count |
| `system/tests/Cases/TeamHarvestAdminViewTest.php` | 836 | the same sentence on the admin card (row 10a) | **yes**, if 27A corrects the count |
| `system/tests/Cases/TeamHarvestMemberViewTest.php` | 888, 896, 906 | `EXCLUSIONS_COPY`, said once | **no** — it is already correct |
| `system/tests/Cases/TeamHarvestAdminViewTest.php` | 837 | the admin card contains "Direct members" | no if D-27-1 = A; yes if B |
| `system/tests/Cases/TeamHarvestConfigurationTest.php` | 219 | the settings page contains "Direct members needed to qualify" | no if A; yes if B |
| `system/tests/Cases/SettingsPageTest.php` | 712, 734 | the label and its rule string | no if A; yes if B |
| `system/tests/smoke.ps1` | 3859 | the P19E tab body matches "Direct members" | no if A; yes if B |

Under either option `PURCHASES_COPY` changes, so `TeamHarvestMemberViewTest:924` must change. If 27A also
corrects the count (row 10a), `:576` and `TeamHarvestAdminViewTest:836` move with it, and 27B costs three
changed assertions rather than one.

### 1.4 What is already right, and must not change

- `TeamHarvestService::EXCLUSIONS_COPY` (`:98`) — "Only members who qualify after you count. Direct
  members who are not qualified do not count." It is true under the paid gate, it is said once on the matrix
  card, and three tests pin it (`TeamHarvestMemberViewTest` 888, 896, 906).
- `ALL_OR_NOTHING_COPY`, `BASELINE_COPY`, the six level labels, the matrix table headers and the roster.
- The settings **hint** (`AdminSettingsController.php:524`), the depth hint (`:535`) and the switch hint.
- The engine, the schema, the queue, the awards and the wallet.
- `APP_PHASE = 26` until 27E. A copy pass does not move the phase badge.

---

## 2. Phase 27A — the two decisions (documentation only)

**Goal.** Two decisions, named, owned and dated, so 27B knows which sentences change and 27E knows what
"done" means. No code, no schema, no route, no view, no test.

**Ships:** documentation only.

### 2.1 D-27-1 — what the member reads at the gate

The gate is paid. The member card must say so, and the FAQ must answer the two questions it answers today
(*how do I qualify?*, *does buying anything help?*) truthfully.

| Option | What changes | Cost | Result |
|---|---|---|---|
| **A (recommended)** | the **sentences**: `PURCHASES_COPY`, the two FAQ answers, the not-queued and queued sentences on the two progress cards, the two admin member sentences, the two admin queue sentences, the admin report sentence, and the three setting-description lines | one constant, five views, one README line, two docs, one test (`TeamHarvestMemberViewTest:924`) and a new copy guard | the label, the range and the four settings tests stay untouched; the phase is copy only |
| **B** | A **plus the labels**: `"Direct members"` → `"Direct active buyers"`, and `"Direct members needed to qualify"` → `"Direct active buyers needed to qualify"` | A plus `TeamHarvestAdminViewTest:837`, `TeamHarvestConfigurationTest:219`, `SettingsPageTest:712/734`, `smoke.ps1:3859`, and two phase-record QA packs whose steps name the label | clearer at a glance, but it re-opens four tests and two QA packs for a shorthand the hint already explains |
| **C** | only `PURCHASES_COPY` | one line | rejected: the FAQ still says "N members register" and "purchases play no part", which is the sentence a new member reads first |

**Recommend A.** The rule lives in the hint, which 26H already rewrote; the label is a noun phrase and
its two words are not a promise. A is the smallest change that removes every false sentence, and it keeps
the suite's four label tests and the P19E smoke check green by construction.

**Widened by the step-0 sweep (signed as part of D-27-1).** A's sentence list also carries the three count
sentences (§1.2 row 10a) and the admin card's qualified-at sentence (row 10b). *X of Y* reads
`HarvestQueue::directs()` — direct member accounts — while the gate counts active buyers; a member with
three registered directs and no package reads `3 of 3` and is still not queued, so the count's population
is part of the sentence. A therefore costs **three** changed assertions, not one
(`TeamHarvestMemberViewTest:576, 924`; `TeamHarvestAdminViewTest:836`). The go-live display (row 10c) is a
label; A leaves it.

**Decide:** name, date, signature, and the list of strings the option covers. Record it in §13.

### 2.2 D-27-2 — does the Team ladder get a freeze?

`team-harvest.md` §4.5 records the as-built rule: the Team ladder can be edited while the stream is on, an
edit affects levels not yet awarded, and a recorded award keeps its amount. General's board is the opposite:
its ladder is frozen at arm (`ladder_hash`, a reconcile failure if it changes). The asymmetry is deliberate,
not an omission, but it is the one place where a member's expectation of "the amounts cannot change after
go-live" is not enforced for Team.

| Option | Change | Result |
|---|---|---|
| **A (recommended)** | none — keep the ladder editable, and say so in the member's own words on the matrix footnote | no schema, no refusal, no new test; the footnote in 27B explains what happens to a level not yet awarded |
| **B** | add a freeze: a `ladder_hash` for Team, a refusal when the ten amounts differ from the seeded ladder, and a race with the award engine | a new column or a new singleton, a new refusal path, new tests and a new reconcile check — an engine phase, not a copy phase |

**Recommend A**, and record the reason: a freeze is new behaviour, it belongs to its own plan with its own
gap table and rollback, and phase 27 is a copy phase. If the business wants the freeze, it is a separate
phase after 27E, not a paragraph in this one.

**Decide:** name, date, signature. Record it in §13.

### 2.3 The acknowledgements (27A — recorded 2026-12-03)

All four are acknowledged by the product owner on 2026-12-03. They are consequences of D-27-1 and
D-27-2, not separate choices; 27B–27E may rely on them.

- **The gate is shared.** The copy pass changes what the member and the admin read, not when they pay. Team
  and General still share one queue and one gate; 26A acknowledged the shared gate, and this phase only
  makes the words match it.
- **The copy does not make an old queue valid.** An installation that still holds a queue built by the old
  registration rule needs 26E's cutover — `php bin/harvest_queue_seed.php --legacy`, a reset and a reseed. A
  corrected sentence does not change a position, and 27B must not write copy that says it does.
- **A released phase is not rewritten.** The phase-20 and phase-24 QA packs name the old gate's copy and are
  records of their phases. 27B does not edit them; the phase log records that 27B superseded the copy, and a
  QA pack that is re-run as a 27 regression reads the label from the build.
- **The General member cards are out of scope.** `_general_header.php:62` and `_general_progress.php:42`
  carry the General stream's registration copy. They are a General copy pass; 27B does not touch them, and
  the phase log records them as open for the General stream, not as a Team defect.

### 2.4 What 27A writes

| File | Change |
|---|---|
| this plan | §13 filled: D-27-1 and D-27-2 with option, owner and date; §2.3 acknowledged |
| [`team-harvest.md`](team-harvest.md) | §4.5 gains the D-27-2 answer (the freeze, or the reason there is none); §10.1's status line names 27A |
| `docs/phase-log.md` | a 27A row: decisions only, no code |

**Gate.** Both decisions named and signed; the four acknowledgements recorded; nothing in 27B changed. Until
then, 27B may only *prepare* (read the strings, write the copy guard's skeleton in a branch), and nothing
merges.

---

## 3. Phase 27B — the copy pass

**Goal.** Make every Team surface say what the engine does: a member enters the gate by **paying for a
package**, and by having **N direct members who have also paid**; the qualification instant is the later
**approval**, not the registration.

**Depends on:** 27A.

**Ships:** one constant, five views, one README line, three operator-doc lines, the test expectations and a
copy guard. No engine, no schema, no route.

### 3.1 The wording rules

Every corrected sentence obeys these four rules, so the phase reviews as one voice:

1. **A registration never opens the gate.** The sentence says *pay for a package* or *is approved*, never
   *registers* and never *signs up*.
2. **The three directs are paid.** They are *direct members who have paid*, or *direct active buyers* — never
   *direct accounts* and never *direct members* on its own in a rule sentence.
3. **Qualifying does not buy a slot.** The matrix footnote says what is true after the gate: *once you qualify,
   no purchase — yours or your teammates' — fills a slot.*
4. **No date, no promise.** A level pays when its block is full. No sentence names a month, a cycle or a
   schedule.

### 3.2 Tasks

| ID | Where | Task | Done when |
|---|---|---|---|
| **P27B-T1** | `TeamHarvestService.php:106` | `PURCHASES_COPY` states both halves: the package is the gate, and it fills no slot after the gate | the constant names *package* and *slot*; `TeamHarvestMemberViewTest:924` updated in the same commit |
| **P27B-T2** | `member/earnings.php:504` | the *How do I qualify?* answer: N direct members **pay for a package**, and that is what opens the gate | the answer names a paid package and says a registration does not count |
| **P27B-T3** | `member/earnings.php:513` | the *Does buying anything help?* answer: buying **is** the gate, and repeat purchases fill no level | the answer says what buying does and what it does not do |
| **P27B-T4** | `member/earnings/_team_progress.php:92` | the not-queued sentence: *when your Nth direct member's **package is approved**, you enter the queue* | a member who reads it knows what to ask their directs for |
| **P27B-T5** | `member/earnings/_team_progress.php:110` | the queued sentence: *you qualified … when that direct's **activation was approved*** | the date on the card and the sentence agree about the event |
| **P27B-T6** | `member/dashboard/_team_harvest.php:96` | the same sentence as T4 on the dashboard card | the two cards use the same words for the same event |
| **P27B-T7** | `admin/members/_team_harvest.php:110` | the admin card: *they enter the queue when their Nth direct's **package is approved*** | an administrator reading it can answer a member's question without the runbook |
| **P27B-T8** | `admin/members/_harvest.php:52` | the admin queue card: *a member enters the queue as an **active buyer** with N direct **active buyers***; *positions never renumber* | the paragraph matches §3.1 and §3.3 |
| **P27B-T9** | `admin/members/_harvest.php:80` | *the first member to reach N direct **active buyers** takes position #1* | the empty-queue sentence names a paid direct |
| **P27B-T10** | `admin/reports/_team_harvest.php:138` | the same correction as T9 | the report and the card agree |
| **P27B-T11** | `system/README.md:1481`, `docs/deploy.md:1519`, `docs/admin-guide.md:769` | the setting's description: *direct **active buyers** — members who have paid for a package*; the value `3` and the range `1–10` unchanged | the three lines agree, and the label `Direct members needed to qualify` is unchanged |
| **P27B-T12** | `system/tests/Cases/TeamHarvestMemberViewTest.php:924` | the copy assertion follows `PURCHASES_COPY` | the case is green with the new string and would fail with the old one |
| **P27B-T13** | `system/tests/Cases/TeamHarvestCopyTest.php` (new) | the copy guard: no Team fragment for the gate contains *direct member registers*, *when you registered your*, *direct member accounts* or *purchases play no part*; the four constants are non-empty and the labels are unchanged | the test is green on the corrected tree and red on the 26H tree (run it there once, and record the run) |
| **P27B-T14** | the tree | the sweep: `grep -rn` for the four phrases and the word *register* near *direct member* in the Team views and service; the result is listed in the phase log, and the General `_general_*` surfaces are recorded as out of scope, not as missed | the list is exhaustive and every Team hit is either fixed or explained |

### 3.3 Acceptance tests

| ID | Assertion |
|---|---|
| P27B-T15 | `PURCHASES_COPY` contains *package* and *slot*, and does not contain *does not depend on any purchase* |
| P27B-T16 | The earnings FAQ says a direct member **pays for a package**; the word *register* does not appear in either answer about the gate |
| P27B-T17 | The two progress cards say **package is approved** and **activation was approved**; the dashboard and the earnings card say the same words |
| P27B-T18 | The admin member card, the admin queue card's two sentences and the admin report name **active buyers**, not *member accounts* |
| P27B-T19 | `system/README.md:1481`, `docs/deploy.md:1519` and `docs/admin-guide.md:769` name *active buyers* and *paid for a package* |
| P27B-T20 | The label `Direct members needed to qualify` and the value `3` are unchanged; `SettingsPageTest`, `TeamHarvestConfigurationTest`, `TeamHarvestAdminViewTest` and the P19E smoke check are green without an edit |
| P27B-T21 | `EXCLUSIONS_COPY` is byte-identical to 26H, and the three tests that pin it are green |
| P27B-T22 | `php bin/wallet_reconcile.php` exit 0 and `php bin/team_harvest_catchup.php --doctor` exit 0: the copy changed nothing |
| P27B-T23 | `git diff --stat` lists only the files in §11 — no migration, no schema, no queue write, no `APP_PHASE` |
| P27B-T24 | A member's earnings page and an admin's member page read in a browser: every gate sentence names a package, and no card says *register* |

### 3.4 Gate

- `php tests/run.php TeamHarvestCopy` — green on the corrected tree; recorded red on the 26H tree.
- `php tests/run.php TeamHarvestMemberView` — green with the new `PURCHASES_COPY`.
- `php tests/run.php TeamHarvestAdminView`, `TeamHarvestConfiguration`, `SettingsPage` — green **without**
  an edit (D-27-1 = A).
- `powershell -File tests/smoke.ps1` — green; the P19E tab still reads `Direct members` and the rule string.
- `php bin/build_install_sql.php --check` — exit 0 (the bundle is untouched).
- `php bin/wallet_reconcile.php` — exit 0; `php bin/team_harvest_catchup.php --doctor` — exit 0.
- `grep -rn` sweep (P27B-T14) — every Team hit fixed or explained in the phase log.

### 3.5 Rollback

Revert the strings and the test. The copy guard is an addition and is removed with the strings; the engine
never depended on a sentence. Nothing writes money, so a rollback of 27B cannot lose a position.

### 3.6 Risks specific to 27B

| Risk | Effect | Mitigation |
|---|---|---|
| `PURCHASES_COPY` changed, its test missed | `TeamHarvestMemberViewTest:924` red; a release blocked on a sentence | one commit holds the string and the assertion (rule 2) |
| The copy says a package is needed **to be paid** rather than **to enter** | a member believes a later purchase re-opens their gate, and supports a dispute | wording rule 1 and P27B-T18: the sentence names the **entry**; the matrix footnote (rule 3) separates the two |
| The copy suggests an old-rule queue is now valid | an operator skips 26E's reset and arms over a fiction | §2.3 and the runbook note; P27B does not edit the cutover text |
| The label is changed as well as the sentences | four tests and two phase-record QA packs re-open | D-27-1 = A; P27B-T20 asserts the label unchanged |
| `EXCLUSIONS_COPY` is "tidied" at the same time | the three "said once" tests break, and the card says the rule twice | P27B-T21; the constant is out of scope |
| The copy guard's `register` check is too broad | a false positive on *qualified* or *registered* inside `EXCLUSIONS_COPY` | T13 matches exact phrases, not the bare word |
| A doc edit reaches the phase-20 or phase-24 QA pack | a phase record is rewritten | §2.3; those packs are out of scope |

---

## 4. Phase 27C — the docs

**Goal.** Make the documentation match the corrected copy, and record that the phase changed no engine.

**Depends on:** 27B.

| ID | Where | Change |
|---|---|---|
| **P27C-T1** | [`team-harvest.md`](team-harvest.md) | the status line becomes **released** (27E); §10.1's table is closed and its entry becomes the record of the fix, with the date and the phase; §4.5 carries D-27-2 |
| **P27C-T2** | [`runbook.md`](runbook.md) | §"Team Harvest" gains the copy note: what a member and an admin should read at the gate, and the sentence that the old-rule queue is 26E's cutover, not a copy problem |
| **P27C-T3** | [`docs/deploy.md`](deploy.md), [`docs/admin-guide.md`](admin-guide.md) | the settings rows and the gate section name **active buyers** and a paid package (the lines 27B edits in the code tree, with the operator's section) |
| **P27C-T4** | `docs/qa/README.md` | the Phase 27 row, and the pack's status |
| **P27C-T5** | `docs/phase-log.md` | 27A–27E rows: decisions, the copy, the docs, the QA run, the release; the tests that changed and why |
| **P27C-T6** | `system/README.md` §"Team Harvest" | the gate line and the copy line agree with the constant |
| **P27C-T7** | this plan | each phase's status, the tags, §13 |

**Gate.** A cold read of `team-harvest.md` §3.1, §3.2, §6.1 and §10.1 against the views names no
`register` in a gate sentence; the runbook's commands are the ones the code takes; the phase log's rows match
the tags.

**Rollback.** Revert the docs; a released status is not rewritten after 27E without a phase-log note.

---

## 5. Phase 27D — the QA pack and the evidence

**Goal.** Prove the copy on a tree someone else built, without money and without an engine change.

**Depends on:** 27B (not on 27C: the pack may be written before the docs are final).

**Ships:** [`docs/qa/phase-27-team-harvest.md`](qa/phase-27-team-harvest.md) (new) and
`docs/qa/evidence/phase-27/`.

### 5.1 The pack's sections

| Section | Checks |
|---|---|
| **A — the copy, card by card** | `QA27-01` the matrix card; `QA27-02` the member progress card, not queued; `QA27-03` the member progress card, queued; `QA27-04` the dashboard card; `QA27-05` the earnings FAQ's two answers; `QA27-06` the admin member card; `QA27-07` the admin queue card, empty and populated; `QA27-08` the admin report |
| **B — the labels and the setting** | `QA27-09` the label `Direct members needed to qualify` and the range `1–10`; `QA27-10` the hint's paid sentence; `QA27-11` the depth hint; `QA27-12` the setting's description in `system/README.md` |
| **C — the engine is untouched (regression)** | `QA27-13` a registration writes no queue row and launches nothing; `QA27-14` an activation approval queues the buyer and the sponsor, ancestor first; `QA27-15` an upgrade queues nobody; `QA27-16` the deletion refusal; `QA27-17` the catch-up and the doctor; `QA27-18` `wallet_reconcile` exit 0 |
| **D — the copy guard** | `QA27-19` the guard is red on the 26H tree and green now (both runs recorded); `QA27-20` the sweep's list |
| **E — the release** | `QA27-21` `APP_PHASE`; `QA27-22` the tag; `QA27-23` the sign-off row |

### 5.2 The rules of the pack

- It runs on a **scratch schema** (`ecowealth_sneat_qa27`), never on the development copy and never on a live
  shop. The copy checks need no database at all: the fragments are rendered from a fixture.
- Every check names its **spec section** (`team-harvest.md` §2, §3.1, §3.2, §6.1, §10.1) and an **evidence
  file** under `docs/qa/evidence/phase-27/`.
- A check that says **manual** needs a running app and a browser; the automated pass records it as not run,
  never as passed.
- The pack is executed by someone who **did not write** 27B.

### 5.3 Gate

- Every automated check green; the manual list recorded as manual, not as green.
- The guard's red run on the 26H tree is in the evidence (a copy test that cannot fail proves nothing).
- `docs/qa/sign-off-sheet.md` gains the Phase 27 row with the decision references (D-27-1, D-27-2).

### 5.4 Rollback

Delete the pack. It proves a tree; it never changes one. A pack that names a wrong expectation is a defect
in the pack, corrected in 27D, not in 27B.

---

## 6. Phase 27E — the release

**Goal.** Mark the build as phase 27 and release the copy pass.

**Depends on:** 27B, 27C, 27D.

| ID | Task | Done when |
|---|---|---|
| **P27E-T1** | `system/app/config.php`: `APP_PHASE` **26 → 27**, with the comment naming Phase 27 | `php -r "require 'app/config.php'; echo APP_PHASE;"` prints 27 |
| **P27E-T2** | `system/tests/Cases/HardeningTest.php:179, 188` asserts 27 | the case is green |
| **P27E-T3** | the release guards that assert the current phase: `BinaryReleaseTest`, `PackageBinaryReleaseTest`, `GeneralHarvestReleaseTest` move their `APP_PHASE` assertion to 27 | green; each guard's comment names 27E |
| **P27E-T4** | `system/tests/Cases/TeamHarvestReleaseTest.php` (new): the tag exists, `APP_PHASE` is 27, the docs cold-read (every command, key and screen the runbook names exists), the QA pack's sections, the copy guard's presence and its red run, the four labels' tests | green |
| **P27E-T5** | `docs/qa/README.md`, `docs/qa/sign-off-sheet.md`, `docs/phase-log.md`: the Phase 27 rows and the tags | the rows cite the phase and the test IDs |
| **P27E-T6** | the tags: `p27a-decisions`, `p27b-copy`, `p27c-docs`, `p27d-qa`, `p27e-release` | the release exists on the last commit and the working tree is clean |
| **P27E-T7** | the release notes: the copy strings before and after, the tests that moved, the two decisions, and the sentence that says phase 27 changed no engine | published with the release |

**Gate.** The full suite green; `smoke.ps1` green; `build_install_sql --check` exit 0;
`wallet_reconcile` exit 0; `team_harvest_catchup --doctor` exit 0; the tag's release notes name the two
decisions; `git diff p26h-release..p27e-release --stat` lists only strings, tests and docs.

**Rollback.** A phase badge is not rolled back: a wrong `APP_PHASE` on a released tag is corrected in the
next phase with its own note. If the release must be undone, the copy stays (it is right) and the badge is
the only revert.

---

## 7. The consolidated test plan

| Group | IDs | What it proves |
|---|---|---|
| The copy | P27B-T15…T19, T24 | every Team gate sentence names a paid package; no sentence names a registration |
| The labels and the guard | P27B-T20, T21, T23 | the label and the range are unchanged; the exclusions sentence is unchanged; the diff is copy only |
| The guard | P27B-T13 | the defect cannot return, and the guard is red on the tree it fixes |
| The engine (regression) | P27B-T22 | the copy pass moved no money and no position |
| The pack | P27D §5.1 | every card, every label, the engine's regression, the guard's red run |
| The release | P27E-T1…T4 | the badge, the guards and the pack are the build's |

**The tests that change, and why** (each one is listed in the phase log):

| Test | Today | After |
|---|---|---|
| `TeamHarvestMemberViewTest:924` | asserts `e(PURCHASES_COPY)` is on the matrix card | the same assertion against the corrected `PURCHASES_COPY`; the case fails on 26H and passes after |
| `TeamHarvestCopyTest` | does not exist | the guard: no Team gate fragment contains the four registration phrases; the labels are unchanged |
| `TeamHarvestReleaseTest` | does not exist | the release: `APP_PHASE`, the tag, the cold read, the pack |
| `HardeningTest`, `BinaryReleaseTest`, `PackageBinaryReleaseTest`, `GeneralHarvestReleaseTest` | assert `APP_PHASE = 26` | assert 27 |
| `TeamHarvestAdminViewTest:837`, `TeamHarvestConfigurationTest:219`, `SettingsPageTest:712/734`, `smoke.ps1:3859` | assert the labels | **unchanged** (D-27-1 = A) |
| `TeamHarvestMemberViewTest` 888, 896, 906 | assert `EXCLUSIONS_COPY` | **unchanged** |

---

## 8. Risks

| Risk | Phase | Effect | Mitigation |
|---|---|---|---|
| A string changes without its test | 27B | a red suite blocks the release on a sentence | rule 2: one commit |
| The copy implies the package is needed **to be paid** | 27B | a member supports a dispute about a repeat purchase | the sentences name the **entry**; the footnote separates the two |
| The copy implies an old queue is valid | 27B | an operator skips 26E's reset | §2.3; the runbook; the phase log |
| The labels are changed as well | 27B | four tests and two QA packs re-open | D-27-1 = A; P27B-T20 |
| The "said once" exclusions are tidied | 27B | the card says the rule twice, and three tests break | P27B-T21; out of scope |
| The copy guard is too broad | 27B | a false positive on `EXCLUSIONS_COPY` | exact phrases, not the bare word |
| The General member cards are "fixed" too | 27B | the phase grows into a General copy pass the pack does not cover | §2.3; the phase log records them as open for General |
| The phase-record QA packs are rewritten | 27B | a phase's record is changed after the fact | §2.3; out of scope |
| The release test asserts the badge twice | 27E | a guard fails on a duplicate | P27E-T3 lists the four guards and the new one |
| A copy-only phase is assumed to be free of risk | all | a sentence is a promise, and a member acts on it | the pack's manual read; the copy guard |
| The ladder freeze is added inside 27B | 27B | an engine change in a copy phase, with no gap table and no rollback | D-27-2 = A; a freeze is its own phase |
| A released tag is rewritten | 27E | the release record is not a record | a badge is corrected in the next phase |

---

## 9. Rollback (summary)

| Phase | Rollback | Money at risk |
|---|---|---|
| 27A | none needed (docs) | none |
| 27B | revert the strings and the test; delete the guard | none |
| 27C | revert the docs | none |
| 27D | delete the pack | none |
| 27E | the badge is corrected in the next phase; a released tag is not rewritten | none |

---

## 10. Documentation updates, in one list

| File | Phase | Change |
|---|---|---|
| `system/app/Services/TeamHarvestService.php` | 27B | `PURCHASES_COPY` |
| `system/app/views/member/earnings.php` | 27B | the two FAQ answers |
| `system/app/views/member/earnings/_team_progress.php` | 27B | the two gate sentences |
| `system/app/views/member/dashboard/_team_harvest.php` | 27B | the not-queued sentence |
| `system/app/views/admin/members/_team_harvest.php` | 27B | the queue sentence |
| `system/app/views/admin/members/_harvest.php` | 27B | the queue card's two sentences |
| `system/app/views/admin/reports/_team_harvest.php` | 27B | the empty-queue sentence |
| `system/README.md` | 27B, 27C | the setting's description; the gate line |
| [`docs/deploy.md`](deploy.md), [`docs/admin-guide.md`](admin-guide.md) | 27B/27C | the setting's description (code tree) and the operator's sections |
| [`team-harvest.md`](team-harvest.md) | 27A, 27C, 27E | §4.5, §10.1, the status |
| [`runbook.md`](runbook.md) | 27C | the gate note and the cutover note |
| [`docs/qa/README.md`](qa/README.md), [`docs/qa/sign-off-sheet.md`](qa/sign-off-sheet.md) | 27D, 27E | the Phase 27 rows |
| `docs/phase-log.md` | 27A–27E | the rows |
| this plan | 27A–27E | the statuses and §13 |
| `system/app/config.php`, `HardeningTest`, the four release guards | 27E | the badge |

---

## 11. File inventory

### New

| File | Phase |
|---|---|
| `system/tests/Cases/TeamHarvestCopyTest.php` | 27B |
| `docs/qa/phase-27-team-harvest.md` | 27D |
| `docs/qa/evidence/phase-27/` | 27D |
| `system/tests/Cases/TeamHarvestReleaseTest.php` | 27E |

### Modified

| File | Phase |
|---|---|
| `system/app/Services/TeamHarvestService.php` | 27B |
| `system/app/views/member/earnings.php` | 27B |
| `system/app/views/member/earnings/_team_progress.php` | 27B |
| `system/app/views/member/dashboard/_team_harvest.php` | 27B |
| `system/app/views/admin/members/_team_harvest.php` | 27B |
| `system/app/views/admin/members/_harvest.php` | 27B |
| `system/app/views/admin/reports/_team_harvest.php` | 27B |
| `system/README.md` | 27B, 27C |
| `system/tests/Cases/TeamHarvestMemberViewTest.php` | 27B |
| `system/tests/Cases/GeneralHarvestFoundationTest.php` | 27E (the one file outside 27's own plan: 26G added migration 030 and left `P21A-T16` reading 029; 27E corrects the expectation, no schema change) |
| `system/tests/smoke.ps1` | 27B (only if a string the smoke reads changes) |
| [`docs/deploy.md`](deploy.md), [`docs/admin-guide.md`](admin-guide.md) | 27B/27C |
| [`team-harvest.md`](team-harvest.md) | 27A, 27C, 27E |
| [`runbook.md`](runbook.md) | 27C |
| [`docs/qa/README.md`](qa/README.md), [`docs/qa/sign-off-sheet.md`](qa/sign-off-sheet.md) | 27D/27E |
| `docs/phase-log.md` | 27A–27E |
| this plan | 27A–27E |
| `system/app/config.php`, `system/tests/Cases/HardeningTest.php` | 27E |
| `system/tests/Cases/BinaryReleaseTest.php`, `PackageBinaryReleaseTest.php`, `GeneralHarvestReleaseTest.php` | 27E |

### Not touched (and why)

| File | Why |
|---|---|
| `system/app/Models/HarvestQueue.php`, `Services/ActivationService.php`, `Services/DatabaseInstaller.php` | the engine shipped in 26B–26F |
| `system/database/migrations/*` | no schema change (D-27-2 = A) |
| `system/app/views/member/earnings/_general_*.php` | the General copy pass |
| `docs/qa/phase-20-team-harvest.md`, `docs/qa/phase-24-*.md` | phase records |
| `TeamHarvestService::EXCLUSIONS_COPY` | already correct, and pinned |

---

## 12. Definition of done

- [ ] 27A's two decisions are signed and recorded, and the four acknowledgements are stated.
- [ ] No member or admin Team surface says a registration, an account or a signup opens the gate — the sweep
      is exhaustive and its list is in the phase log.
- [ ] `PURCHASES_COPY` says the package is the entry gate and that a purchase fills no slot after it.
- [ ] The two earnings FAQ answers, the two progress cards, the dashboard card and the admin member card say
      **package approved** or **activation approved**.
- [ ] The admin queue card and the admin report name **active buyers**; `system/README.md`, `docs/deploy.md`
      and `docs/admin-guide.md` agree with them.
- [ ] The label `Direct members needed to qualify`, the value `3` and the range `1–10` are unchanged, and
      `TeamHarvestAdminViewTest`, `TeamHarvestConfigurationTest`, `SettingsPageTest` and the P19E smoke check
      pass without an edit.
- [ ] `EXCLUSIONS_COPY` and its three tests are unchanged.
- [ ] `TeamHarvestCopyTest` is green now and was red on the 26H tree (both runs in the evidence).
- [ ] `php tests/run.php` green; `smoke.ps1` green; `build_install_sql --check` exit 0;
      `wallet_reconcile` exit 0; `team_harvest_catchup --doctor` exit 0;
      `harvest_queue_seed --rebuild` reports 0 drift, 0 missing, 0 legacy.
- [ ] The QA pack (§5.1) is executed by someone who did not write 27B, on a scratch schema; the manual checks
      are recorded as manual, never as green.
- [ ] `APP_PHASE = 27`, the five guards assert it, the release test exists, the tag exists, the phase log and
      the sign-off sheet carry the rows.
- [ ] No migration, no schema change, no queue write and no money movement in the release;
      `git diff p26h-release..p27e-release --stat` lists strings, tests and docs only.

---

## 13. Decisions and their record

**Signed:** **2026-12-03** by the product owner (`reybitgo`). Both decisions are taken and the four
acknowledgements are recorded on the same date; 27B may now change the strings. The evidence for D-27-1 is
the step-0 sweep, attached at [`qa/evidence/phase-27/sweep-20261203.txt`](qa/evidence/phase-27/sweep-20261203.txt):
15 Team surfaces, 5 Team label strings, and the two General `_general_*` surfaces recorded as out of scope.

| Decision | Option | Owner | Date | Evidence |
|---|---|---|---|---|
| **D-27-1** — what the member reads at the gate: the sentences (A), the labels too (B), or `PURCHASES_COPY` only (C) | **A — the sentences.** `PURCHASES_COPY`, the two FAQ answers, the two progress cards' sentences, the admin member card, the admin queue card's two sentences, the admin report, the three count sentences and the admin qualified-at sentence. The labels `Direct members` and `Direct members needed to qualify`, the value `3` and the range `1–10` are unchanged | product owner (`reybitgo`) | 2026-12-03 | step-0 sweep `docs/qa/evidence/phase-27/sweep-20261203.txt`; §1.2 rows 1–13 and 10a–10c; §2.1's widened-cost note |
| **D-27-2** — does the Team ladder get a freeze (B), or stay editable with the footnote (A)? | **A — no freeze.** The ladder stays editable; a change affects levels not yet awarded and a recorded award keeps its amount. The matrix footnote in 27B says so. A freeze is a new phase, not a paragraph in this one | product owner (`reybitgo`) | 2026-12-03 | §2.2; `team-harvest.md` §4.5 |
| Acknowledged: the gate is shared with General | **acknowledged** — phase 27 changes what is read, not when anyone pays; Team and General keep one gate and one queue | product owner (`reybitgo`) | 2026-12-03 | §2.3; `general-harvest.md` |
| Acknowledged: the copy does not make an old-rule queue valid | **acknowledged** — an old-rule queue is 26E's cutover (`harvest_queue_seed.php --legacy`), not a sentence; 27B writes no copy that says otherwise | product owner (`reybitgo`) | 2026-12-03 | §2.3; §0.5 |
| Acknowledged: a released phase is not rewritten | **acknowledged** — the phase-20 and phase-24 QA packs stay as records; the phase log records the supersession | product owner (`reybitgo`) | 2026-12-03 | §2.3; §4 |
| Acknowledged: the General member cards are out of scope | **acknowledged** — `_general_header.php:62` and `_general_progress.php:42` belong to the General copy pass and are recorded as open there | product owner (`reybitgo`) | 2026-12-03 | §2.3; the sweep's list 4 |

---

## Appendix A — the strings, before and after

The exact words are 27B's to land and 27D's to review. This appendix fixes the **meaning** of each; a
sentence that means this is right even if the words differ. `→` reads *today* → *after*.

| # | Where | Today | After (meaning) |
|---|---|---|---|
| 1 | `PURCHASES_COPY` | This bonus does not depend on any purchase — yours or your teammates'. | The package is the entry gate; once you qualify, no purchase — yours or your teammates' — fills a slot. |
| 2 | `earnings.php` FAQ, how do I qualify? | N members register with you as their sponsor. That is all. | N direct members pay for a package; a registered account does not count. |
| 3 | `earnings.php` FAQ, does buying anything help? | No. Purchases play no part in this bonus. | Buying a package is what opens your gate; repeat purchases do not fill a level. |
| 4 | `_team_progress.php`, not queued | When your Nth direct member registers, you enter the queue… | When your Nth direct member's package is approved, you enter the queue… |
| 5 | `_team_progress.php`, queued | You qualified for position #N when you registered your Nth direct member. | You qualified for position #N when that direct's activation was approved. |
| 6 | `dashboard/_team_harvest.php` | When your Nth direct member registers, you enter the queue… | When your Nth direct member's package is approved, you enter the queue… |
| 7 | `admin/members/_team_harvest.php` | They enter the queue when their Nth direct member registers… | They enter the queue when their Nth direct's package is approved… |
| 8 | `admin/members/_harvest.php:39` | A member enters the queue when they hold N direct member accounts. | A member enters the queue as an active buyer with N direct active buyers. |
| 9 | `admin/members/_harvest.php:80` | The first member to reach N direct members takes position #1. | The first member to reach N direct active buyers takes position #1. |
| 10 | `admin/reports/_team_harvest.php:138` | N direct members takes position #1. | N direct active buyers takes position #1. |
| 11 | `system/README.md:1481` | Direct member accounts needed to enter the queue (1–10). | Direct active buyers — members who have paid for a package — needed to enter the queue (1–10). |
| 12 | `docs/deploy.md:1519` | Direct member accounts needed to enter the queue, 1–10. | Direct active buyers needed to enter the queue, 1–10. |
| 13 | `docs/admin-guide.md:769` | A member enters the queue at this many direct member accounts. | A member enters the queue at this many direct active buyers. |

**Unchanged on purpose:** the label `Direct members needed to qualify`, the two `Direct members` labels, the
value `3`, the range `1–10`, `EXCLUSIONS_COPY`, `ALL_OR_NOTHING_COPY`, `BASELINE_COPY`, the level labels,
the matrix headers and the roster.

## Appendix B — terms (short)

| Term | Meaning |
|---|---|
| **Active buyer** | a member with an approved activation that carries a package and `activated_at` set; permanent (spec §2) |
| **The gate** | active buyer **and** ≥ `team_harvest_qualify_directs` direct active buyers |
| **The event** | a successful first activation approval, never a registration and never an upgrade |
| **The instant** | the later of the member's activation and their gate-th direct's activation |
| **The copy defect** | the member and admin sentences that still describe the pre-26 registration gate (§10.1) |
| **The copy pass** | phase 27B: the strings, their tests and the guard |
| **The copy guard** | the test that fails if a Team gate sentence says *register* again |
| **The old-rule queue** | a queue written before 26C; reported by `--legacy` and reset by 26E, not by phase 27 |
