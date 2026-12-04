# EcoWealth — Phase 27: the implementation sequence

**Status:** proposed — the recommended **order** in which to implement
[`phase-27-team-harvest-launch.md`](phase-27-team-harvest-launch.md).
**Date:** 2026-12-03.
**Scope:** this document changes no scope and adds or removes no task. The phase plan remains the task
contract (task IDs, done-when lines, gates, rollbacks); this file fixes the **order of the work**, the
**commit boundaries** and the **release boundaries**, and records the six places where following the plan's
§0.3 table or §3.2 task order literally would put a red merge, a card that argues with itself, or a
sweep that cannot find what it is looking for.
**Audience:** the developer, and whoever signs the release.
**Related:** [`phase-27-team-harvest-launch.md`](phase-27-team-harvest-launch.md) (the plan),
[`team-harvest.md`](team-harvest.md) (the specification),
[`phase-26-implementation-sequence.md`](phase-26-implementation-sequence.md) (the sequence this one
mirrors), [`runbook.md`](runbook.md), [`phase-log.md`](phase-log.md).

---

## 0. In one page

### 0.1 The release units

| Unit | Contents | Deploy? | Changes who is queued? | Writes money? | Writes a position? |
|---|---|---|---|---|---|
| **R0** | The sweep: the `grep` list and the phrase set, on a branch | no | no | no | no |
| **R1** | 27A — the two decisions and the four acknowledgements (docs) | no | no | no | no |
| **R2** | 27B — the constant, the guard, the five screens, `system/README.md` | **yes** | no | no | no |
| **R3** | 27C — the docs (spec, runbook, operator docs, phase log, QA README) | yes | no | no | no |
| **R4** | 27D — the QA pack and the evidence index | yes | no | no | no |
| **R5** | 27E — `APP_PHASE = 27`, the five guards, the sign-off | yes | no | no | no |

R0 is the only unit that never merges. R2 is the only unit that changes a string a member reads.

### 0.2 The dependency graph

```
the sweep (branch, read-only, no merge)
  │  the exact phrases and the label count 27A decides from
  ▼
27A decisions (docs, no deploy)
  ▼
27B the copy pass  ───────────────────────────────
  │                                              │
  ├──► 27C the docs (spec, runbook, operator)   │  27C and 27D are independent:
  │                                              │  both read only the copy,
  └──► 27D the QA pack (reads the build) ────────┤  and neither writes money.
                                                 ▼
                                            27E the release
                                            (APP_PHASE, the five guards)
```

### 0.3 The three rules the sequence enforces

1. **Nothing deploys before 27A is signed.** R0 is a branch and merges nothing; R1 is documentation.
   The first deploy is R2.
2. **The guard, the constant and their tests are one commit.** A guard alone is red; a constant without
   `TeamHarvestMemberViewTest:924` leaves the suite red on a string; a test alone pins a sentence that is
   not there.
3. **The badge is last, and its docs and pack are in the release before it.** `APP_PHASE` moves in one
   commit with the five guards, after 27C and 27D, because the release test's cold read reads 27C and the
   pack reads 27D.

---

## 1. Step by step

Commands below are run from `system/`.

### 1.1 Step 0 — the sweep (branch, no merge)

**Why first.** 27A's D-27-1 decides between *the sentences* (A), *the sentences and the labels* (B) and
*`PURCHASES_COPY` only* (C). That decision needs two numbers the plan does not have: how many Team surfaces
name the gate at all, and how many of them say the gate in a **label** rather than in a sentence. The plan's
§1.2 table has six rows; it is a sample, not the list. A copy written before the sweep can miss a surface
and leave a member reading the old rule while the release says it is fixed.

**One branch, no commit to the release:**

```bash
git switch -c p27-sweep

# 1. Every Team surface that mentions the gate.
grep -rn "direct member\|direct active buyer\|qualify_directs" app/views app/Services app/Models

# 2. The four phrases the guard will match, with their hits.
grep -rn "direct member registers\|when you registered your\|direct member accounts\|purchases play no part" \
     app/views app/Services

# 3. The labels, counted separately.
grep -rn "Direct members" app/views app/Controllers

# 4. The General surfaces, listed and set aside (out of scope, §2.3 of the plan).
grep -rn "members register with you\|direct member registers" app/views/member/earnings/_general_*
```

**Output:** `docs/qa/evidence/phase-27/sweep-20261203.txt` with the four lists, the counts, and the
`_general_*` surfaces named as out of scope. Commit the evidence on the branch; **do not merge** it, and do
not fold it into R2.

**Exit gate:** every Team surface that names the gate is in list 1; the label count is on the first line;
the `_general_*` files are listed and marked out of scope. If list 1 and the plan's §1.2 table disagree, the
list is right and the plan's table is corrected, with the correction noted in the phase log.

### 1.2 Step 1 — 27A (docs only)

**Commits:** one. §13 of the plan filled with D-27-1, D-27-2, the owner and the date; §2.3's four
acknowledgements recorded; [`team-harvest.md`](team-harvest.md) §4.5 carrying D-27-2 and §10.1's status
line naming 27A; a 27A row in `docs/phase-log.md` (decisions only, no code).

Attach the step-0 sweep as the evidence for D-27-1. Option **A** is the recommendation: correct the
sentences, keep the labels, `Direct members needed to qualify` and the value `3`, so the four label tests and
the P19E smoke check stay green without an edit — they are the reason the sequence can ship the copy in one
release and not re-open the settings card for a noun phrase.

**Exit gate:** both decisions named, owned and dated; the four acknowledgements recorded; the plan's status
line true; the sweep attached. Tag `p27a-decisions`.

### 1.3 Step 2 — 27B (the copy pass)

Three commits, in this order. The suite is green after every **merged** commit; the first is red on purpose and
does **not** merge.

| # | Commit | Why here |
|---|---|---|
| 1 | `TeamHarvestCopyTest.php`, on a branch **against the 26H tree**: the four phrases, the label check, run **red**, the output saved | a guard whose red run is the claim that the defect exists needs that red run recorded **before** the tree changes. A guard written after the copy is a test that could not have failed |
| 2 | **The constant and its test**: `PURCHASES_COPY` (P27B-T1), the two FAQ answers (T2, T3), `TeamHarvestMemberViewTest:924` (T12) and the guard (T13) = **one commit** | the constant and the test that pins it are one unit; the guard lands with the constant, so it cannot be red on a merged tree. This is the commit that changes what a member reads |
| 3 | **The screens and the README**: the two progress cards (T4, T5, T6), the admin member card (T7), the admin queue card's two sentences (T8, T9), the admin report (T10), `system/README.md:1481` (T11) = **one commit** | none of these has a test of its own; they land **after** the constant, because the matrix footer reads `PURCHASES_COPY`. A view that says the new rule while the footer still says the old is a card that argues with itself |

Commit 2 is the one to review hardest. Confirm that:

- `earnings.php`'s *how do I qualify?* answer and the constant name the same event — a **paid package** —
  and that neither says *register*;
- `PURCHASES_COPY` says both halves: the package is the gate, and a purchase fills no slot **after** it, so
  the sentence cannot be read as *buying is pointless*;
- the guard matches the **exact phrases**, not the word *register*, so it cannot false-positive on
  `EXCLUSIONS_COPY`'s *qualified*.

The plan's T14 (the sweep) is commit 1's evidence, not a commit: the sequence moves it to Step 0, where 27A
can use it.

**Exit gate:** `php tests/run.php TeamHarvestCopy` green, and its **red run on the 26H tree** in the
evidence; `php tests/run.php TeamHarvestMemberView` green; `TeamHarvestAdminView`, `TeamHarvestConfiguration`
and `SettingsPage` green **without an edit**; `powershell -File tests/smoke.ps1` green, the P19E tab still
reading `Direct members` and the rule string; `php bin/build_install_sql.php --check` exit 0;
`php bin/wallet_reconcile.php` exit 0; `php bin/team_harvest_catchup.php --doctor` exit 0; `git diff` shows
strings, one changed assertion and one new test only. Tag `p27b-copy`.

### 1.4 Step 3 — 27C and 27D, in one window

**Two units, one release or two, in either order.** Both read only R2 and neither writes money, so the order
between them is a review convenience, not a safety rule. **27D first** is the recommendation:

- the pack's checks read the **build**, not the runbook; a pack written after 27C's runbook would copy the
  docs' words instead of the code's, and would pass a wrong sentence that the build still contains;
- 27C's cold read is the one check that reads the runbook **and** the code, so it is the last thing to write in
  the unit, once the pack has already proven the code.

**27C's own order:** the three operator-doc lines (`system/README.md`, [`docs/deploy.md`](deploy.md),
[`docs/admin-guide.md`](admin-guide.md)) first, then the runbook's gate note, then
[`team-harvest.md`](team-harvest.md) §10.1's closure, then the phase log and the QA README. The spec's status
line ("released") is **27E's**, not 27C's: a status line that claims a release before `APP_PHASE` moves is a
document that is early.

**Exit gate for 27C:** a cold read of `team-harvest.md` §3.1, §3.2, §6.1 and §10.1 against the build names
no `register` in a gate sentence; the runbook's commands are the ones the code takes; the phase log's rows match
the tags. Tag `p27c-docs`.

**Exit gate for 27D:** every automated check green; the manual checks recorded as manual, never as green; the
guard's red run in the evidence; the sign-off row with D-27-1 and D-27-2. Tag `p27d-qa`.

### 1.5 Step 4 — 27E (the release)

**Depends on:** R3 and R4 deployed, and D-27-1/D-27-2 read from R1.

One code commit, then one record commit:

1. **The badge and every guard, in one commit:** `APP_PHASE` **26 → 27**
   (`app/config.php`), `HardeningTest:179, 188`, `BinaryReleaseTest`, `PackageBinaryReleaseTest` and
   `GeneralHarvestReleaseTest` (P27E-T1…T3), and the new `TeamHarvestReleaseTest` (T4). A badge moved alone
   makes four guards red; a guard moved alone asserts a phase the constant does not report.
2. **The record:** `docs/qa/README.md`, `docs/qa/sign-off-sheet.md`, `docs/phase-log.md`, the spec's status
   line, the tags (T5, T6) and the release notes (T7). These do not run, so a separate commit is safe.

**Exit gate:** the full suite green; `smoke.ps1` green; `build_install_sql --check` exit 0;
`wallet_reconcile` exit 0; `team_harvest_catchup --doctor` exit 0; `harvest_queue_seed --rebuild` reports
**0 drift, 0 missing, 0 legacy**; the release notes name the two decisions and say the phase changed no engine;
`git diff p26h-release..p27e-release --stat` lists the files of the plan's §11 and nothing else. Tag
`p27e-release`.

---

## 2. The six corrections to the plan

| # | The plan implies | The sequence does | Why |
|---|---|---|---|
| 1 | the sweep (P27B-T14) **after** the copy | the sweep is **Step 0**, on a branch, before 27A | D-27-1 (labels or not) needs the label count and the exact phrase list; a copy written before the sweep can miss a surface, and the plan's §1.2 table is the sweep's sample, not its input |
| 2 | the guard (T13) is a task among the strings | the guard is written on a branch and **run red on the 26H tree**, then landed with the constant and the test in commit 2 | a guard cannot merge red; a red run that is not recorded proves nothing, and a guard written after the copy is a test that could not have failed |
| 3 | T1 (constant), then T12 (assertion), separately | T1, T2, T3, T12 and T13 in **one commit** | the constant and the test that pins it are one unit; a constant without its test leaves a red suite on a string nobody reviewed |
| 4 | the screens (T4–T10) and `system/README.md` (T11) interleaved with the constant | the screens and the README are a **later commit**, after the constant | the matrix footer reads `PURCHASES_COPY`: a view that says the new rule while the footer says the old is a card that argues with itself |
| 5 | 27C listed first, as though 27D followed it | **27D may precede 27C**, and both follow 27B | the pack reads the build, not the runbook; a pack written after the runbook would copy the docs' words instead of the code's |
| 6 | P27E-T1, T2 and T3 are three tasks | **one commit** holds `APP_PHASE`, `HardeningTest`, the four release guards and the new release test | a badge moved alone makes four guards red; a guard moved alone asserts a phase the constant does not report |

---

## 3. The manual read, after R2

Phase 27 has **no cutover**. There is no board to arm, no queue to reset and no money to exclude; an
installation that still holds an **old-rule queue** is 26E's event, not this phase's
(`php bin/harvest_queue_seed.php --legacy` names it, and the General Harvest arm refuses it). The one non-code
step is a person reading the pages the phase changed.

**Before the read:** a scratch database (`ecowealth_sneat_qa27`), the fixture with a member who has three paid
directs and no package, a second member who has paid and is queued, and an admin. Start the app on
**127.0.0.1**, never on `0.0.0.0`.

**The read, as the member and as the admin:**

1. `/earnings` as the member without a package: the FAQ's *how do I qualify?* answer and the progress card's
   gate sentence.
2. `/earnings` as the member who is queued: the qualification sentence, and the matrix card's footer.
3. The dashboard card, both states.
4. `/admin/members` as the admin: the queue card, empty and populated, and the member's Team card.
5. `admin/commissions?ledger=team_harvest`: the report.
6. `/admin/settings`, Commissions: the label, its rule string and the hint — unchanged, and still explaining
   the gate.

**The checklist, one line per screen:** every gate sentence names a **paid package** or an **active buyer**; no
gate sentence says *register* or *registered*; the footer and `PURCHASES_COPY` agree; the label reads `Direct
members needed to qualify` and the hint still names the package.

**The signature:** the reader records what they saw in `docs/qa/evidence/phase-27/manual-read-20261203.txt`. A
screen that contradicts the card is a **27B defect**, fixed there — never a 27D pass, and never a reason to
edit the copy during the QA run.

**No backup, no reset, no arming.** Phase 27 writes no money and no position: a `mysqldump`, a reset or an
`APP_PHASE` move is not part of this read.

---

## 4. Never

| Never | Because |
|---|---|
| Move `APP_PHASE` before 27C and 27D | the release test's cold read would pass on stale docs, and the pack would not exist |
| Change a label without D-27-1 = B | the four label tests and the P19E smoke check re-open for a shorthand the hint already explains |
| Touch `EXCLUSIONS_COPY` | three tests pin it "said once", and the card would say the rule twice |
| Edit a phase-20 or phase-24 QA pack | a phase record is not rewritten; the phase log records what superseded it |
| Touch `_general_*` | the General copy pass is a separate stream; a Team phase that edits them grows a pack it does not run |
| Add a migration in 27B | copy is not schema; D-27-2 = A, and a freeze is its own phase |
| Say the copy makes an old-rule queue valid | the reset is 26E's cutover, not a sentence |
| Merge a red guard | a test that fails on the tree it lands on blocks everything after it |
| Roll a released tag back | a released tag is not rewritten; a wrong badge is corrected in the next phase with a note |
| Rewrite a `credited` award or a paid position while "fixing the copy" | phase 27 writes no money; a sentence cannot repair a ledger |

---

## 4. As built (2026-12-04)

This section records what the repository actually did, checked against `git log` after 27E. The
sequence's §1 remains the plan; this is the record, and the phase log carries the detail.

| Unit | The sequence said | The repository did | Why it is safe |
|---|---|---|---|
| R0 | one branch, no merge | `p27-sweep`, sweep commit `51c830a`, evidence `sweep-20261203.txt`; nothing merged (`main` is 224 commits behind) | read-only |
| R1 | one commit | `1952fa8`, tag `p27a-decisions` | docs only |
| R2 | three commits: the red guard on a branch, the constant + its test + the guard, the screens | the red guard on `p27b-guard-red` (`a14e059`, not an ancestor of the release); `2f41687` (constant, the two FAQ answers, the guard); `9e38669` (five screens, `system/README.md`, three assertions), tag `p27b-copy`; then the follow-ups `70d2a85` (the count sentences), `efb58fb`, `11ec079`, `8c1833d` and `c0c2979` (the member counter's label and the evidence) | every string landed with the assertion that pins it — rule 2 was kept at the string/assertion level; the count sentences were a 27B follow-up the phase log records |
| R3/R4 | 27C and 27D, in either order; 27D first recommended | 27C `ad861ad` (tag `p27c-docs`), then 27D `664442b` (tag `p27d-qa`), then the 27D repairs | the sequence allows either order; the pack still reads the build |
| R5 | one code commit, then one record commit, then the tag | `e69ef95` (the badge, four guards, the release test), `c8d031d` (the record), tag `p27e-release` | the badge moved with every guard |
| — | `git diff p26h-release..p27e-release --stat` lists only strings, tests and docs | the 26H tag sits at `42ec994`, 13 Phase 26 commits before the 27 base, so the range carries those too. The 27 range (`c3d9676..p27e-release`, 44 files) is strings, tests and docs — no migration, schema, seed or route | the tag was not moved: a released tag is not rewritten |
| — | the plan's §11 lists every file | `GeneralHarvestFoundationTest.php` is the one file outside it: 26G added migration 030 and moved `MigrationTest:1340`, not `P21A-T16` | recorded in the plan's §11 as a 27E deviation |

**The gates, as measured at 27E.** `APP_PHASE` prints 27; `Hardening` 10/10, `BinaryRelease` 14/14,
`GeneralHarvestRelease` 4/4, `GeneralHarvestConfiguration` 41/41, `GeneralHarvestFoundation` 15/15,
`Parity` 16/16, `TeamHarvestRelease` 4/4, `TeamHarvestCopy` 4/4, `TeamHarvestMemberView` 19/19,
`TeamHarvestAdminView` 23/23, `TeamHarvestConfiguration` 25/25, `SettingsPage` 10/10, `ReportView`
11/11; the four CLIs exit 0. The full suite and `smoke.ps1` were run on a scratch install
(`ecowealth_sneat_qa27`, Apache + MySQL), and QA27-M1 (the browser read) was executed on the same
scratch copy — see the phase log's 27E follow-up row for the results and the one script defect the
smoke run found.
