# QA27-19 … 20 — the guard's red run and the sweep

| | |
|---|---|
| Slices | S34 (QA27-19 and QA27-20) |
| Run | `run-20261204-qa27` |
| Read on | 2026-12-05 |
| Build under test | `207a97f` |
| Schema | `ecowealth_sneat_qa27` (this slice queries no schema) |
| Working directory | `C:\laragon\www\ecowealth\system` |

Read-only: §5 has both checks as reading checks, and the guide says **do not check out an old branch**.
No branch was checked out. No code, database row, test or document was changed by this slice.

| File read | Lines | sha256 |
|---|---|---|
| `..\copy-guard-red-20261203.txt` | 28 | `9b2c4c8e6e050eef825c20131984f8a423b64a9c7b4e34f130cc0fcb2d7ca545` |
| `..\sweep-20261203.txt` | 211 | `c31f459d4bd08f3f15a85d3ca83a095dd4d6d2c4ccdee7d5d4a10986f46ec957` |

The red transcript was last written by `efb58fb docs(phase-27): keep the captured transcripts plain`;
the sweep by `51c830a docs(phase-27): sweep the Team gate copy and correct the plan`.

## QA27-19 — the guard is red on the 26H tree · S34

### The transcript, read in full

```text
Phase 27 · 27B — the copy guard, run RED on the 26H tree · 2026-12-03

Tree: `1952fa8` (branch `p27b-guard-red`), before any 27B copy change.
Command: `php tests/run.php TeamHarvestCopy` (run from `system/`).
Exit: 1 — the guard fails on the tree it exists to fix.

EcoWealth test suite
PHP 8.3.16 · schema ecowealth_sneat_test · phase 26

BinaryFoundationTest
  (no cases)

TeamHarvestCopyTest
  FAIL  P27B-T13 no Team surface says a registration opens the gate
          app/views/member/earnings.php still says "purchases play no part"
  FAIL  P27B-T13 the constants keep the exclusions, both halves of the footnote and the ladder rule
          did not expect to find "does not depend on any purchase"
  PASS  P27B-T13 the labels, the range and the value are unchanged
  FAIL  P27B-T13 the FAQ and the screens name the paid package and the approval
          P27B-T16: the FAQ says a direct member pays — expected to find "pay for a package"

----------------------------------------------------------------
Cases: 4   Passed: 1   Failed: 3

Failed cases:
  - P27B-T13 no Team surface says a registration opens the gate
  - P27B-T13 the constants keep the exclusions, both halves of the footnote and the ladder rule
  - P27B-T13 the FAQ and the screens name the paid package and the approval
```

### The confirmations §5 asks for

- **[ OK ] Tree `1952fa8`, branch `p27b-guard-red`.** The commit is
  `1952fa8 docs(phase-27): sign the two Team Harvest copy decisions`, the branch `p27b-guard-red`
  still exists, and `git merge-base --is-ancestor 1952fa8 p27e-release` exits 0 — the red run sits
  above the two decisions and below the release, exactly the 26H tree the pass had to fix, "before
  any 27B copy change".
- **[ OK ] `Cases: 4 Passed: 1 Failed: 3`, exit 1.** The header reads
  **Exit: 1 — the guard fails on the tree it exists to fix**, and the footer repeats the three
  failures by name.
- **[ OK ] The three failures name the three old sentences.** The old FAQ sentence
  (`app/views/member/earnings.php still says "purchases play no part"`), the old purchases footnote
  (`did not expect to find "does not depend on any purchase"`) and the missing paid-package sentence
  (`P27B-T16: the FAQ says a direct member pays — expected to find "pay for a package"`).
- **[ OK ] The one pass is the label scope.** `P27B-T13 the labels, the range and the value are
  unchanged` — D-27-1 = A leaves the label, `3` and `1–10` alone, so the guard must not fail them.
- **[ OK ] The suite's header is the 26H tree.** `schema ecowealth_sneat_test · phase 26`, i.e. the
  pre-27 badge, which is what a red run recorded before 27B should say.

### Cross-check against the current tree

The same guard is green now: S02 ran `php tests/run.php TeamHarvestCopy` on this build and recorded
`Cases: 4 Passed: 4 Failed: 0` with `EXIT:0` in `01-copy-guard.txt`. Read-only greps on today's tree
confirm each red failure is repaired:

```
$ grep -rni "purchases play no part" app/views app/Services
(no output)                                        # the old FAQ sentence is gone
$ grep -rn "does not depend on any purchase" app/views app/Services
(no output)                                        # the old footnote is gone
```

`TeamHarvestService::PURCHASES_COPY` now carries the two halves the guard expects — **The package is
the entry gate. Once you qualify, no purchase — yours or your teammates' — fills a slot.** — and the
FAQ's *How do I qualify?* answer now reads **You and N of your direct members pay for a package — an
account that has not paid does not count.** The red transcript is the before, this build is the after.

**QA27-19 — Pass.**

## QA27-20 — the sweep · S34

### The first line

The file's opening line, verbatim:

```text
Phase 27 · Step 0 — the sweep · 2026-12-03 · label count: 9 hits for "Direct members" (5 Team Harvest, 2 General — out of scope, 2 Royalty)
```

That is the label count §5 asks for: **9 hits for "Direct members"**, split **5 Team Harvest, 2
General — out of scope, 2 Royalty**. The file's own header names the tree `10d3a68` (branch
`p27-sweep`, cut from `feature/package-binary`) and records itself as read-only. The commit is
`10d3a68 docs(phase-27): plan the Team Harvest copy pass and its sequence`, and it is an ancestor of
`1952fa8`, so the sweep is the step before the red run in the same chain.

### The four lists

| List | What it counts | The sweep's result |
|---|---|---|
| 1 | Team surfaces that mention the gate | `grep -rn "direct member\|direct active buyer\|qualify_directs" app/views app/Services app/Models` → 34 lines in 15 files: **12 Team copy** (the 13th is a code comment), **6 General — out of scope**, **3 Royalty**, **12 engine** (`Models/`, docblocks and the setting read); plus the 3 surfaces the pattern cannot see (`PURCHASES_COPY` and the two FAQ answers) = **15 Team surfaces** |
| 2 | The four guard phrases, literal | **6 lines in 5 files**; case-insensitive **7 lines in 6 files** (+1: the capitalised FAQ answer). `purchases play no part` has zero literal hits because the FAQ capitalises *Purchases*, and `members register with you` is matched by none of the four phrases — the guard must add both |
| 3 | The labels | **9 lines in 6 files**: 5 Team (the settings field label, `_team_progress.php`'s label and aria-label, the admin tile, the dashboard aria-label), 2 General and 2 Royalty. D-27-1 = B would touch five Team strings, not the three visible labels |
| 4 | The General registration copy | **2 lines in 2 files**, both General Harvest and both **out of scope**: `member/earnings/_general_header.php:62` and `member/earnings/_general_progress.php:42` |

List 2 also runs a widened `register` pass over the seven Team files and the service — 5 lines — and
list 1's classification closes with the 15-surface table, which is the list the pass exists for.

### The two `_general_*` surfaces, out of scope

The sweep records both as General Harvest's, not a Team defect, and says it does not edit them:

- `app/views/member/earnings/_general_header.php:62` — **Three members register with you as their
  sponsor — that is all.**
- `app/views/member/earnings/_general_progress.php:42` — **When your third direct member registers,
  you enter the queue and your blocks start…**

Both lines are still on today's tree, unchanged, at the same lines:

```
$ grep -rn "members register with you\|direct member registers" app/views/member/earnings/_general_*
app/views/member/earnings/_general_header.php:62:  ... Three members register with you as their sponsor — that is all. ...
app/views/member/earnings/_general_progress.php:42: ... When your third direct member registers, ...
EXIT:0
```

They belong to the General copy pass and are recorded as open for that stream. S29's register scan
reaches the same conclusion from the screens: neither sentence is rendered on any of the eight Team
Harvest screens.

### Every Team hit, fixed or explained

The 15 Team surfaces of list 1, checked against today's tree:

| # | Surface | Now | State |
|---|---|---|---|
| 1 | `TeamHarvestService.php:106` | **The package is the entry gate. Once you qualify, no purchase — yours or your teammates' — fills a slot.** | fixed |
| 2 | `member/earnings.php:505` | **You and N of your direct members pay for a package — an account that has not paid does not count.** | fixed |
| 3 | `member/earnings.php:513` | **Buying a package is what opens your gate. Repeat purchases do not fill a level.** | fixed |
| 4 | `member/earnings/_team_progress.php:92` | **You are not qualified yet: N of 3 direct active buyers.** | fixed |
| 5 | `member/earnings/_team_progress.php:93` | **You qualify when you and 3 of your direct members have a paid package.** | fixed |
| 6 | `member/earnings/_team_progress.php:112` | **… when your third direct member's package was approved.** | fixed |
| 7 | `member/dashboard/_team_harvest.php:96` | the same count sentence, **direct active buyers** | fixed |
| 8 | `member/dashboard/_team_harvest.php:97` | the same **have a paid package** sentence | fixed |
| 9 | `admin/members/_team_harvest.php:111` | **Not qualified: N of 3 direct active buyers.** | fixed |
| 10 | `admin/members/_team_harvest.php:113` | **They enter the queue when their third direct member's package is approved…** | fixed |
| 11 | `admin/members/_team_harvest.php:138` | **· when their third direct member's package was approved** | fixed |
| 12 | `admin/members/_harvest.php:52` | **A member enters the queue as an active buyer with 3 direct active buyers.** | fixed |
| 13 | `admin/members/_harvest.php:80` | **The first member to reach 3 direct active buyers takes position #1.** | fixed |
| 14 | `admin/reports/_team_harvest.php:138` | **3 direct active buyers takes position #1.** | fixed |
| 15 | `admin/settings/_harvest_go_live.php:122` | **Gate at the seed — 3 direct member(s)** | explained: label scope, D-27-1 = A leaves it |

The other groups the sweep classified are explained, not findings:

- **Engine — 12 lines in `Models/`** (`HarvestQueue.php:181, 287, 329, 339, 781, 991, 1521, 1742`,
  `RoyaltyRank.php:15, 203`, `TeamHarvestLevel.php:349, 353`): docblocks and the setting read, not
  copy.
- **Royalty — 3 lines** (`admin/settings/_commissions_royalty.php:35`,
  `member/dashboard/_royalty.php:60`, `member/earnings/_royalty_rank.php:67`): another stream, correct
  as written.
- **The Team code comment** at `member/earnings/_team_progress.php:44`: not a surface.
- **General Harvest — 6 lines** plus list 4's two: the General copy pass, out of scope.

The five Team label strings of list 3 are still in place, as D-27-1 = A decides: the settings label
`AdminSettingsController.php:521`, the admin tile `admin/members/_team_harvest.php:120`, the earnings
label `member/earnings/_team_progress.php:97`, and the two aria-labels
(`member/earnings/_team_progress.php:106`, `member/dashboard/_team_harvest.php:107` — the earnings one
grew the words *with a paid package* in the same pass). A read-only `grep -rn "Direct members"`
returns the same nine hits the sweep counted, 5 Team / 2 General / 2 Royalty.

**QA27-20 — Pass.**

## No write

Reading wrote nothing. HEAD was `207a97f` before the slice, the working tree was clean, and the only
files this slice adds are its own evidence file and the slice-plan update — no branch was checked out,
no code, no test, no schema, no qa27 row, no money and no position was touched. The qa27 state is the
state S33 left it in.
