# Phase 27 manual QA — slice plan and run log

Companion to [`phase-27-manual-qa-beginner.md`](phase-27-manual-qa-beginner.md). That guide is a
single 75–90 minute run. This file splits the same work into **37 slices** so it can be done one at a
time, in order, with a record of where the run stopped.

The beginner guide is authoritative. If this file and the guide disagree, follow the guide and fix this
file.

| | |
|---|---|
| Run folder | `docs/qa/evidence/phase-27/run-20261204-qa27/` |
| Run date | 2026-12-04 |
| Build under test | `928b833` — tag `p27e-release` at `c8d031d`, an ancestor of HEAD, tree clean |
| Harness schema | `ecowealth_sneat_test` (Part 2 only) |
| Screen schema | `ecowealth_sneat_qa27` (Part 3 onward) |
| Working directory | `C:\laragon\www\ecowealth\system` |

**Status:** ☑ done · ⧗ in progress · ☐ not started · ✗ failed / blocked

Paths in the *Evidence* column are relative to the run folder.

**How to use it.** Mark a slice ⧗ when you start it, ☑ with its evidence file when it passes, and ✗
with a one-line cause if it does not. Stop at the slice boundary — the next slice is always safe to
leave for later, except where the ordering notes below say otherwise.

---

## Rules that the slice boundaries depend on

1. **`ECO_DB_NAME` must be empty** before every test group in Part 2. Check it: `echo $ECO_DB_NAME`.
   If it points at qa27, the harness recreates qa27 and destroys the demo state.
2. **Part 2 before Part 3.** The copy tests must run before the `DB_NAME` override exists. Once
   `app/config.local.php` names qa27, any test group header that says `ecowealth_sneat_qa27` is a
   finding.
3. **One test group at a time.** They drop and recreate the same `ecowealth_sneat_test` schema.
4. **Screens in this order.** The empty states (screens 4a, 5a, 6a) must be read before david's
   activation in slice 23, or they are gone for good.
5. **Exactly one write on qa27:** the Team Harvest bonus switch in slice 17. Nothing else.
6. **Never a second write, never a hand-inserted queue row, never an edited test or copy.** A mismatch
   is a finding, not a repair.

---

## Part 1 — environment (1 slice)

| # | Guide | What you do | Expected | Evidence | Status |
|---|---|---|---|---|---|
| S01 | §1 | `php -v`, `mysql --version`, `git rev-parse --short HEAD`, `git tag -l p27e-release`, `git status --short`; then create the run folder | PHP and MySQL answer; tag present; clean tree | `00-environment.txt` | ☑ |

## Part 2 — the automated checks, 126 cases (9 slices)

Run from `system/`, one group per slice, one slice at a time.

| # | Guide | Command | Expected | Evidence | Status |
|---|---|---|---|---|---|
| S02 | §2 #1 | `php tests/run.php TeamHarvestCopy` | 4 / 0 | `01-copy-guard.txt` | ☑ 4 / 0 |
| S03 | §2 #2 | `php tests/run.php TeamHarvestMemberView` | 19 / 0 | `02-member-cards.txt` | ☑ 19 / 0 |
| S04 | §2 #3 | `php tests/run.php TeamHarvestAdminView` | 23 / 0 | `03-admin-cards.txt` | ☑ 23 / 0 |
| S05 | §2 #4 | `php tests/run.php TeamHarvestConfiguration` | 25 / 0 | `04-settings-labels.txt` | ☑ 25 / 0 |
| S06 | §2 #5 | `php tests/run.php SettingsPage` | 10 / 0 | `04-settings-labels.txt` (append) | ☑ 10 / 0 |
| S07 | §2 #6 | `php tests/run.php HarvestQueue` | 32 / 0 | `05-engine-regression.txt` | ☑ 32 / 0 |
| S08 | §2 #7 | `php tests/run.php HarvestQueueGuard` | 2 / 0 | `05-engine-regression.txt` (append) | ☑ 2 / 0 |
| S09 | §2 #8 | `php tests/run.php GeneralHarvestTrigger` | 7 / 0 | `06-trigger.txt` | ☑ 7 / 0 |
| S10 | §2 #9 | `php tests/run.php TeamHarvestRelease` | 4 / 0 | `11-release.txt` | ☑ 4 / 0 |

Covers: S02 QA27-01/05/19 · S03 QA27-01…05 · S04 QA27-06…08 · S05 QA27-09…11 ·
S06 QA27-09/10 · S07 QA27-13/14 · S08 QA27-16 · S09 QA27-14/15 · S10 QA27-21…23.

A group is a pass only with `Failed: 0` **and** exit code 0. Capture the exit from `php`, not from
`tee`.

## Part 3 — the qa27 scratch schema (6 slices)

| # | Guide | What you do | Expected | Evidence | Status |
|---|---|---|---|---|---|
| S11 | §3.1 | `DROP`/`CREATE` `ecowealth_sneat_qa27`; grant it to `'ecowealth'@'127.0.0.1'` | the command contains `qa27` **twice** | `07-qa27-install.txt` | ☑ `qa27` ×2 · `EXIT:0` |
| S12 | §3.2 | `mysql -u root ecowealth_sneat_qa27 < database/install.sql`, then the three count queries | 42 tables · 92 settings · enabled 0 / max_levels 10 / qualify_directs 3 | `07-qa27-install.txt` | ☑ 42 · 92 · 0/10/3 · `EXIT:0` |
| S13 | §3.3 | `db_reset.php --force --confirm=ecowealth_sneat_qa27 --demo` | five members, four
with a package; four approved activations; `harvest_queue` = 0 | `08-demo-reset.txt` | ☑ 5 · 4 · 4 · 0 · `EXIT:0` |
| S14 | §3.4 | `team_harvest_catchup.php --doctor` and `wallet_reconcile.php` | both exit 0; **green**; the two off/unseeded warnings | `09-gate-commands.txt` | ☑ both `EXIT:0` · green · 2 warnings |
| S15 | §3.5 | `harvest_queue_seed.php` | members 0 · inserted 0 · a baseline · **the activation hook is now live** | `10-queue-seed.txt` | ☑ 0 · 0 · baseline 13:10:20 · `EXIT:0` |
| S16 | §3.6 | Back up `app/config.local.php`, add the `DB_NAME` line, incognito window, sign in `superadmin` / `Super@123`, open Members | exactly five names: juan, maria, peter, sarah, david | (screen, no file) | ☑ 1–5 of 5 |

S15 is not optional: without it david's activation queues nobody. Do not use `db_install.php` — the
development lock is present.

## Part 4 — QA27-M1, the eight screens (13 slices)

One screenshot per slice from `Win`+`Shift`+`S`, saved into the run folder. A screen is not a pass
until it has been looked at and the shot is saved.

| # | Guide | Screen | Must be true | Screenshot | Status |
|---|---|---|---|---|---|
| S17 | §4 step 1 | 7 · `/admin/settings` | label **Direct members needed to qualify** · value 3 · range 1–10 · hint names the paid package · depth **Levels that pay** 10 · strip **Seeded and switched off.** · ten ladder rows. Then the one allowed write: tick the bonus, **Save settings** in this card only → strip **Seeded, switch on — nothing is waiting.** | `QA27-M1-7-settings.png` | ☑ 3 · 10 · off→on |
| S18 | §4 step 2 | 1 · david `/earnings?ledger=team_harvest` | **Not qualified yet** · **0 of 3 direct active buyers** · **0 / 3 paid** · both FAQ answers name the paid package · no matrix, position, amount or date | `QA27-M1-1-earnings-notqueued.png` | ☑ 0 of 3 · no matrix |
| S19 | §4 step 3 | 3a · david dashboard | tile visible (stream is on) · same badge and sentence as S18 | `QA27-M1-3a-dashboard-notqueued.png` | ☑ tile · **Not qualified yet** · 0 of 3 |
| S20 | §4 step 4 | 4a · admin members, empty queue | **A member enters the queue as an active buyer with 3 direct active buyers.** · **Nobody holds the gate yet…** · badge **Seeded** | `QA27-M1-4a-queue-empty.png` | ☑ |
| S21 | §4 step 5 | 5a · admin david | **Not qualified** · **No queue position, no matrix.** · **0 of 3 direct active buyers** · **Direct members** tile **0 · 0 paid** · no matrix or award table | `QA27-M1-5a-member-notqualified.png` | ☑ |
| S22 | §4 step 6 | 6a · admin reports | **Nobody holds the gate yet…** empty-state sentence | `QA27-M1-6a-report-empty.png` | ☑ |
| S23 | §4 step 7 | pivot | david activates with `DEMO-PKGA-2A7K` · then the queue query shows **maria**, `source=activation` | `QA27-M1-7-activation.png` | ☑ |
| S24 | §4 step 8 | 2 · maria `/earnings?ledger=team_harvest` | **Harvest position #1** · qualified sentence names the approval · footer names the package gate · two exclusions · footnote does not say *does not depend on any purchase* | `QA27-M1-2-earnings-queued.png` | ☑ #1 · package gate · 2 exclusions |
| S25 | §4 step 9 | 3b · maria dashboard | **Harvest position #1** · **0 qualified teammates** · **Level 1 is 0 of 3 slots full…** | `QA27-M1-3b-dashboard-queued.png` | ☑ #1 · 0 of 0 · Level 1 0 of 3 |
| S26 | §4 step 10 | 4b · admin members, populated | maria **#1** · date · 0 teammates · 0 levels · ₱0.00 · `activation` · **Queued 1** · **Next position #2** | `QA27-M1-4b-queue-populated.png` | ☑ #1 · Queued 1 · next #2 |
| S27 | §4 step 11 | 5b · admin maria | **Position #1** · qualified-at names the approval · four tiles · **3 directs · levels that pay: 10** | `QA27-M1-5b-member-queued.png` | ☑ |
| S28 | §4 step 12 | 6b/6c · report + ledger | report lists maria #1 · ledger heading **Team Harvest ledger** · **Seeded** and **Paying** · no **The queue is not seeded.** · six counters · ten ladder rows | `QA27-M1-6b-report-populated.png`, `QA27-M1-6c-ledger.png` | ☑ maria #1 · Seeded/Paying · 6 · 10 |
| S29 | §4 step 13 | 8 · the register scan | no positive "qualifies by registering" claim anywhere; only the negatives | `QA27-M1-8-register-scan.md` | ☑ |

## Part 5 — release and documentation reads (5 slices)

Read-only, browser closed.

| # | Guide | What you do | Expected | Evidence | Status |
|---|---|---|---|---|---|
| S30 | §5 QA27-21 | `php -r "require 'app/config.php'; echo APP_PHASE;"` | `27` | `12-release-read.md` | ☑ 27 · `EXIT:0` |
| S31 | §5 QA27-22 | `git tag -l p27e-release`, `git log --oneline -1 p27e-release`, `git status --short` | tag present · subject names the 27E release · only documentation entries | `12-release-read.md` | ☑ `p27e-release` · `c8d031d` · tree clean |
| S32 | §5 QA27-23 | Read the Phase 27 row in `docs/qa/sign-off-sheet.md` | ☑ Yes · cites D-27-1 and D-27-2 · names `p27e-release` and the green totals. **Read only — do not edit.** | `12-release-read.md` | ☑ Yes · D-27-1/2 · `p27e-release` · 22 facts, 0 missing |
| S33 | §5 QA27-12 | Two `Select-String` sweeps over `README.md`, `docs/deploy.md`, `docs/admin-guide.md`; then the runbook section | first pattern ≥1 hit in each file · second pattern **no** hits · runbook has **What a member reads at the gate (Phase 27)** | `13-docs-cold-read.txt` | ☑ 9 hits · 0 hits · :210/:229 |
| S34 | §5 QA27-19/20 | Read `copy-guard-red-20261203.txt` and `sweep-20261203.txt` | tree `1952fa8`, 4/1/3 · sweep's first line carries **9 hits for "Direct members"…** · four lists · two `_general_*` out of scope | `14-guard-and-sweep.md` | ☑ `1952fa8` · 4/1/3 · 9 hits · four lists · 2 General out of scope |

## Part 6 — put the application back (1 slice)

| # | Guide | What you do | Expected | Evidence | Status |
|---|---|---|---|---|---|
| S35 | §6 | Close the private window · confirm no `qa27` in `app/config.local.php` · remove the `.qa-backup` · open the normal app once | no match for qa27 · backup gone · development copy loads · qa27 left in place for the lead | (note in `15-results.md`) | ☑ no `qa27` · backup gone · dev copy loads · qa27 kept |

## Part 7 — the record (2 slices)

| # | Guide | What you do | Expected | Evidence | Status |
|---|---|---|---|---|---|
| S36 | §7 | Copy the 24-row table into the run folder and fill it | Pass / Fail / Blocked per check, with cause and evidence for every non-pass | `15-results.md` | ☑ 24 / 24 Pass · 0 failed · 0 blocked |
| S37 | §8 | **Only if the lead asks:** append the run block to the evidence index | one `## Independent QA run — run-20261204-qa27` section | `README.md` (evidence index) | ☐ optional |

---

## Where this run has got to

**Done:** S01, S02, S03, S04, S05, S06, S07, S08, S09, S10 — **Part 2 complete** at 126 of 126 — plus
S11, S12, S13, S14, S15 and S16. The qa27 scratch schema is imported from `database/install.sql` (42 tables,
92 settings, the stream off, ten levels, the gate at 3) and carries the demo tree: five members, four
with a package, four approved activations, an empty queue. Both gate commands are green on it: the
doctor's nine checks pass and the wallet reconcile is clean in all nine sections. The queue is now
seeded: the baseline is `2026-12-04 13:10:20`, no position exists yet (nobody holds the gate) and the
activation hook is live, so david's activation in S23 is what queues maria. Both streams are still off.
**Part 3 is now complete:** `app/config.local.php` carries the temporary qa27 `DB_NAME` line and a
private window is signed in as `superadmin`; **Members** reads 1–5 of 5 (juan, maria, peter, sarah,
david), so the app is on the scratch schema and not the development copy.
**Part 4 is complete:** S17 read `/admin/settings` before the write — the label **Direct members needed
to qualify** at 3 (range 1–10), the depth **Levels that pay** at 10, the **Seeded and switched off.**
strip and ten ladder rows — then made the one allowed write on this schema, the Team Harvest switch,
and the strip now reads **Seeded, switch on — nothing is waiting.** with 0 positions. Team Harvest is on;
General Harvest is still off.
**Seven screens are read:** S18 shows david still at the gate — **Not qualified yet**, **0 of 3 direct
active buyers**, **0 / 3 paid**, both FAQ answers naming the paid package, and no matrix, position,
amount or date anywhere on the card. S19 shows david's dashboard now carries the Team Harvest tile,
because the stream is on: the same badge **Not qualified yet** and the same package-approval sentence as
S18, with a zeroed read-out under it. S20 reads the admin **Members** directory as `superadmin`: the
**Team Harvest queue** card still names the gate in words — **A member enters the queue as an active
buyer with 3 direct active buyers.** — and carries the **Seeded · Dec 4, 2026 1:10 PM** badge over the
empty state **Nobody holds the gate yet. The first member to reach 3 direct active buyers takes position
#1.**, with the directory at 1–5 of 5 and the queue still at 0 rows. S21 reads david's own admin member
card: the **Team Harvest** panel carries the badge **Not qualified** over **No queue position, no
matrix.**, the bold sentence **Not qualified: 0 of 3 direct active buyers.** and the same *third direct
member's package is approved* sentence as S18, and its two tiles read **Direct members 0 · 0 paid** and
**Queue position —** — no matrix table and no award table. S22 reads the admin **Reports** desk at the
empty gate: the **Team Harvest bonus** card's queue line is **Seeded · Dec 4, 2026 1:10 PM · 0
positions · next #1 · deepest 0 teammates** over the only body it has — **Nobody holds the gate yet.
The first member to reach 3 direct active buyers takes position #1.** — with no queue table, and **The
ladder in this window** lists the ten levels all at 0 paid.
**S23 is the pivot:** david activated with `DEMO-PKGA-2A7K` — the page answered **Welcome aboard! Your
membership is active with Package A.**, the card reads **Active associate**, **Package A**, **Dec 5,
2026 8:42 AM**, and activation `#5` (Code, ₱4,498.00, Approved) sits in the history. The guide's queue
query then returned one row: **maria**, id 1, `2026-12-05 08:42:03`, `source=activation`. The empty
states are gone; maria holds the gate.
**S24 reads maria's card at the same gate:** the badge **Harvest position #1**, the bold sentence
**You qualified for position #1 when your third direct member's package was approved.**, the matrix
card's footer **The package is the entry gate. Once you qualify, no purchase — yours or your
teammates' — fills a slot.**, and the two exclusions once — **Only members who qualify after you
count. Direct members who are not qualified do not count.** The tab never says *does not depend on any
purchase*; that footnote is General Harvest's card, not this one.
**S25 reads maria's dashboard at the same gate:** the **Team Harvest** tile is visible with the badge
**Harvest position #1** and the **View your matrix** link; its sentence is **0 qualified teammates
count toward your matrix. Level 1 is 0 of 3 slots full and pays ₱1,000.00 when the block completes at 3
teammates.**; the read-outs are Earned ₱0.00, Levels paid 0, Teammates 0 and Next level Level 1; the
bar reads **0.0%** and the footer keeps the private 3×10 matrix note. Those are the same badge,
position, zero teammate count and Level 1 **0 of 3 slots / ₱1,000.00** figures S24's earnings card
states. The General Harvest tile beside it still reads **Position #1** / **Not paying yet**, because
that stream is off.
**S26 reads the queue card populated:** the local Chromium still carried `superadmin`'s session (the
top-right avatar reads **S**), so `/admin/members` opened at a 1440×1000 viewport with **Showing 1–5 of
5**. The **Team Harvest queue** card keeps its words — **A member enters the queue as an active buyer
with 3 direct active buyers. Positions are fixed for ever; a member's team fills with qualified members
who join after them.** — and its badge **Seeded · Dec 4, 2026 1:10 PM**, and it now shows four tiles
over a one-row table: **QUEUED 1**, **NEXT POSITION #2**, **DEEPEST TEAM 0 teammates** and **OPEN
LIABILITY · NOT YET PAID ₱0.00**, with the line **0 levels paid (₱0.00) · 0 recorded before go-live
(₱0.00 — never paid) · 0 levels across 0 members would be evaluated as complete now.** The table's row
is **#1 · @maria · Dec 5, 2026 · 0 · 0 · 0 · ₱0.00 · activation** under the columns POSITION, MEMBER,
QUALIFIED AT, TEAMMATES, AT GO-LIVE, LEVELS PAID, PAID and SOURCE, and its footer reads **Read-only. A
position is never renumbered; a level pays once, ever. Showing the first 1 of 1 position.** with
**Open liability is derived, never stored: it moves with every qualification.** below it. The directory
underneath still lists the five demo members with maria's **HARVEST** cell at **#1**, and david now
reads **Active associate** with Package A.
**S27 reads maria's admin member card:** `/admin/members/4` as `superadmin` carries the badge **Position
#1**, the qualified sentence **Qualified Dec 5, 2026 8:42 AM · when their third direct member's package
was approved**, the line **3 directs · levels that pay: 10**, and the four tiles **TEAMMATES 0**,
**LEVELS PAID 0**, **PAID ₱0.00** and **BEFORE GO-LIVE 0 · ₱0.00** over the ten-level matrix. The same
page also renders a **General Harvest display finding**: its ten-row ladder prints `Warning: Undefined
array key "percent"` at `app/views/admin/members/_general_harvest.php:227` once per row, because the
service supplies `progress` and the view reads `percent`. Recorded for the lead and fixed separately
after the slice in `f86e375`; S28 onward runs on that HEAD.
**S28 reads the populated report and the ledger:** `/admin/reports#report-team-harvest` as `superadmin`
shows the **Team Harvest bonus** card's queue line **Seeded · Dec 4, 2026 1:10 PM · 1 position · next #2 ·
deepest 0 teammates** over a one-row table — **#1**, **@maria**, **Dec 5, 2026**, 0 teammates, 0 levels
paid, **₱0.00** — so the empty gate of S22 is gone. `/admin/commissions?ledger=team_harvest` carries the
heading **Team Harvest ledger**, the badges **Seeded · Dec 4, 2026 1:10 PM** and **Paying**, no **The
queue is not seeded.** warning, six counters and the ten-row level distribution. No qa27 write: the
audit log still ends at S23's two rows, the queue stays at one position and the award ledger at 0 rows.
**S29 is the register scan:** the eight screens were reopened through the app on qa27 — david's and
maria's earnings cards, both dashboards, the populated queue card, david's and maria's admin cards, the
populated report, the ledger and the settings card — and every *register / registration / sign up*
occurrence was read in its sentence. No screen says a member qualifies by registering: the gate is
named only with the paid package. The only register-meets-gate sentences are the two negatives — the
settings hint **a registered account does not count. Staff accounts never count.** and the FAQ **an
account that has not paid does not count** — and the rest are labels (the **Register** nav link, the
**Registration codes** report, **Free standard registration**, **Automatic on registration** for the
Member rank, **Registered business name**) or the referral widget's **every signup through this link is
recorded in your Team chain**, which is the unilevel chain, not a qualification. The written record is
`QA27-M1-8-register-scan.md`; the scan read only — queue 1, awards 0, audit log still 6 rows.
**Part 5 has started:** S30 read the phase badge — `php -r "require 'app/config.php'; echo APP_PHASE;"`
printed **27** with `EXIT:0` at `09:36:30`, and the constant is defined once at `app/config.php:39`
(`defined('APP_PHASE') || define('APP_PHASE', 27);`). `11-release.txt`'s `P27E-T1` already asserts the
same value in the config and in every phase-badge guard, under a `phase 27` header. The tree was
`23f0115` and `git status --short` was empty before and after the read; no code, database or document
was written. The transcript is the first section of `12-release-read.md`.
**S31 reads the tag:** `git tag -l p27e-release` answers `p27e-release` and
`git log --oneline -1 p27e-release` answers `c8d031d docs(phase-27): record the release, its QA row and
the tag` (committed 2026-12-04 09:51:58 +0800, body opening **27E releases the copy pass:**); the four
earlier phase tags are all ancestors of it. `git status --short` printed nothing — **zero** entries, so
nothing is uncommitted and nothing under `system/` is modified, which is the guide's rule satisfied
with nothing to classify. HEAD is `0bd6e29`, the run's own S30 evidence commit, so the tag is not on
HEAD; that is the build deviation `00-environment.txt` records, and the two non-`docs(qa)` commits in
the range (`a96aac9`'s test and `smoke.ps1` edits, S27's `f86e375` General Harvest fix) are both
committed, which is why the tree is clean. No code, database or document other than this evidence
trail was written; the transcript is the second section of `12-release-read.md`.
**S32 reads the sign-off row:** `docs/qa/sign-off-sheet.md:1889` is the one `| Phase 27 |` row in §21's
table and its decision cell is **☑ Yes ☐ No**. The note cites **D-27-1 = A** (the sentences, not the
labels) and **D-27-2 = A** (no ladder freeze), both signed 2026-12-03, names all five phase tags with
`p27e-release` among them plus `APP_PHASE` 27, and carries the seven green totals the guide lists —
copy guard **4 / 4**, member view **19 / 19**, admin view **23 / 23**, settings page **10 / 10**, queue
**32 / 32**, deletion guard **2 / 2**, `TeamHarvestRelease` **4 / 4** — with the bundle check,
`wallet_reconcile` and the doctor at exit 0, closing **Countersigned 2026-12-04 (lead).** §27 above it
agrees: **sections A–E, 23 checks, released at 27E (2026-12-04)**, six group rows all **☑ Pass**,
**23 / 0 / 0** automated, **0** defects, **☑ Approved** at 27E. Twenty-two pattern reads ran against the
section (lines 1750–1810) and the row, all 22 `[ OK ]`, and the sheet's sha256 (`cdb090c3…`) was
identical before and after — read only, as the slice asks. HEAD was `80aab9e`, the tree clean at both
ends. One placement note for the lead, not a finding: the row sits after Phase 24's and before
Phase 26's in §21's table.
**S33 reads the operator documents cold:** the first sweep, `Select-String -Pattern "active buyers"`
over `README.md`, `docs/deploy.md` and `docs/admin-guide.md`, returned nine hits — three in
`system/README.md` (1455, 1481, 1570), one in `docs/deploy.md` (1519) and five in `docs/admin-guide.md`
(734, 770, 877, 892, 1126) — so every file names the paid gate, and the three description rows
(`README.md:1481`, `deploy.md:1519`, `admin-guide.md:770`) all say **members who have paid for a
package** with `3` and the range `1–10` unchanged and the staff exclusion intact. The second sweep, for
**direct member accounts needed**, printed nothing at all, so the pre-27C wording is gone from all three
files. `docs/runbook.md:210` carries the section §5 asks for — **### What a member reads at the gate
(Phase 27)** — naming the four screens to read after deploying (`/earnings`, `/dashboard`,
`/admin/members` and `/admin/members/{id}`, `/admin/settings → Commissions`), the rule that a screen
still saying *register* is a 27B defect, and at :229 that the copy does not make an **old-rule queue**
valid because a queue built by the registration rule is **26E's** cutover. One expectation nit for the
lead, not a finding: the guide says the empty second sweep exits 1, but Windows PowerShell 5.1's
`Select-String` writes nothing and exits 0; the pass condition — no output — is what holds, and the
zero-match result is the check that matters. Read only: the tree was clean at `f146500` before and
after the sweeps; the transcript is `13-docs-cold-read.txt`.
**S34 reads the guard's red run and the sweep:** QA27-19 is `copy-guard-red-20261203.txt` (28 lines,
sha256 `9b2c4c8…`): the guard run **RED on the 26H tree**, tree `1952fa8` on branch `p27b-guard-red`
before any 27B copy change, `php tests/run.php TeamHarvestCopy` from `system/`, **Exit: 1**, `Cases: 4
Passed: 1 Failed: 3`, the three failures naming the old FAQ sentence (`earnings.php still says
"purchases play no part"`), the old purchases footnote (`did not expect to find "does not depend on any
purchase"`) and the missing paid-package sentence (`P27B-T16 … expected to find "pay for a package"`),
with the one pass on the labels, the range and the value. The commit is `1952fa8 docs(phase-27): sign
the two Team Harvest copy decisions`, the branch still exists, and it is an ancestor of
`p27e-release` — the sweep's `10d3a68` is an ancestor of it in turn. QA27-20 is
`sweep-20261203.txt` (211 lines, sha256 `c31f459…`): its **first line** carries the label count — **9
hits for "Direct members" (5 Team Harvest, 2 General — out of scope, 2 Royalty)** — over tree `10d3a68`
on branch `p27-sweep`, and it holds **four lists**: list 1, the 34 lines in 15 files (12 Team copy, 1
code comment, 6 General, 3 Royalty, 12 engine) plus the 3 surfaces the pattern misses, for 15 Team
surfaces; list 2, the four guard phrases — 6 literal hits in 5 files, 7 case-insensitive in 6, with
the capitalised *Purchases* and **members register with you** both invisible to it; list 3, the labels,
the same nine hits split 5 / 2 / 2 and the note that D-27-1 = B would cost five Team strings; list 4,
the two `_general_*` lines. The two General surfaces — `_general_header.php:62` and
`_general_progress.php:42` — are recorded as **out of scope** and are still on today's tree unchanged.
Every Team hit is either fixed (14 of the 15) or explained (the go-live gate display, label scope);
the engine's 12 lines are docblocks, Royalty's 3 are another stream and the 6 General lines plus list
4's two are the General copy pass. `grep -rni "purchases play no part"` and the same read for **does
not depend on any purchase** now return nothing, and S02's green 4 / 0 is the after. Read only: no
branch checked out, HEAD `207a97f`, tree clean before and after.
**S35 puts the application back:** `app/config.local.php` was restored from the `.qa-backup` — the
diff taken first was exactly S16's three lines (`25a26,28`: the blank line, the `QA 27 scratch schema
(temporary, S16)` comment and the `DB_NAME` define) and after the copy `diff` printed nothing, so the
file is byte for byte the backup. `grep -n qa27 app/config.local.php` printed nothing and
`php -r "require 'app/config.php'; echo DB_NAME;"` answers `ecowealth_sneat` with `APP_PHASE` still
`27`, so the override is gone. The backup was removed and `ls` no longer finds it. The normal app was
then opened once on `/ecowealth/system/login`: **200**, title **Sign in | EcoWealth**, the signed-out
card with nothing typed or submitted, so the app is back on the development copy (42 tables) and no
qa27 row was read or written. The one step this slice could not do is close the private window: it
belonged to an earlier session and `preview_status` reports no tabs here, so it was not closed and no
QA tab was reopened — a note for the lead, not a finding, and the app-facing half of §6 is done.
`ecowealth_sneat_qa27` is left in place for review and untouched: 42 tables, 7 users (2 staff + the
five demo members), `team_harvest_enabled 1` / `general_harvest_enabled 0`, baseline
`2026-12-04 13:10:20`, `harvest_queue` 1 row, `team_harvest_awards` 0 rows, `audit_log` 6 rows.
Evidence is `15-results.md`.
**S36 records the run:** `15-results.md` now carries §7's table — the guide's 24 rows and four columns
copied verbatim — with every row **Pass**, so the sheet reads **24 / 24 passed, 0 failed, 0 blocked**
and the "cause and evidence for every non-pass" rule has nothing to describe. The summary block is
filled: `928b833` under test with the tag `p27e-release` = `c8d031d` and the docs-only trail to
`e40f554`; Copy 4/4 · Member 19/19 · Admin 23/23 · Config 25/25 · Settings 10/10 · Queue 32/32 ·
Guard 2/2 · Trigger 7/7 · Release 4/4 (126 of 126, every group `Failed: 0` and `EXIT:0`); `QA27-M1`
8 of 8 screens; the folder `run-20261204-qa27`. Each row cites the transcript or screenshot that
proves it, and the notes after the table carry what a clean sheet should still say: S27's General
Harvest `Undefined array key "percent"` warning (outside the twenty-four, fixed in `f86e375`), the
build deviation, the private window S35 could not close, the single qa27 write against 0 dropped rows,
and the sign-off sheet left to the lead. Nothing was re-run to fill the table and the schema, the
config and the sign-off sheet were untouched.
**Next:** S37 only if the lead asks (§8 — append the `## Independent QA run — run-20261204-qa27`
block to the evidence index); no other slice is outstanding. The run's twenty-four checks are all Pass.

| Slice | Result | Evidence |
|---|---|---|
| S01 | PHP 8.3.16 · MySQL 8.4.3 · HEAD `928b833` · tag `p27e-release` · tree clean | `00-environment.txt` |
| S02 | `Cases: 4 Passed: 4 Failed: 0` · `EXIT:0` | `01-copy-guard.txt` |
| S03 | `Cases: 19 Passed: 19 Failed: 0` · `EXIT:0` · 5m37s | `02-member-cards.txt` |
| S04 | `Cases: 23 Passed: 23 Failed: 0` · `EXIT:0` · 3m01s | `03-admin-cards.txt` |
| S05 | `Cases: 25 Passed: 25 Failed: 0` · `EXIT:0` · 17s | `04-settings-labels.txt` |
| S06 | `Cases: 10 Passed: 10 Failed: 0` · `EXIT:0` · 13s | `04-settings-labels.txt` |
| S07 | `Cases: 32 Passed: 32 Failed: 0` · `EXIT:0` · 4m17s | `05-engine-regression.txt` |
| S08 | `Cases: 2 Passed: 2 Failed: 0` · `EXIT:0` · 20s | `05-engine-regression.txt` |
| S09 | `Cases: 7 Passed: 7 Failed: 0` · `EXIT:0` · 26s | `06-trigger.txt` |
| S10 | `Cases: 4 Passed: 4 Failed: 0` · `EXIT:0` · 11s | `11-release.txt` |
| S11 | `qa27` ×2 in the DROP/CREATE · both lines `EXIT:0` · `utf8mb4_unicode_ci` · grant present · 0 tables | `07-qa27-install.txt` |
| S12 | `install.sql` `EXIT:0` · 42 tables · 92 settings · `enabled 0` / `max_levels 10` / `qualify_directs 3` | `07-qa27-install.txt` |
| S13 | `Reset complete and verified.` · `EXIT:0` · 5 members (4 with package #1, david pending/NULL) · 4 approved activations · `harvest_queue` 0 | `08-demo-reset.txt` |
| S14 | doctor green, nine checks `[ OK ]` · reconcile clean, nine sections · both `EXIT:0` · the two off/unseeded warnings | `09-gate-commands.txt` |
| S15 | `members: 0` · `inserted: 0` · baseline `2026-12-04 13:10:20` · `team_harvest_enabled 0` / `general_harvest_enabled 0` · queue 0 · "The activation hook is now live" · `EXIT:0` | `10-queue-seed.txt` |
| S16 | config backup taken, qa27 `DB_NAME` override added · `DB_NAME` resolves to `ecowealth_sneat_qa27` · private window, `superadmin` signed in · Members **1–5 of 5**: david, sarah, peter, maria, juan | (screen read, no file) |
| S17 | label **Direct members needed to qualify** 3 (1–10) · depth 10 · **Seeded and switched off.** · ten ladder rows · the one write: switch on → **Seeded, switch on — nothing is waiting.** · audit `settings.update` `team_harvest_enabled` 0→1, amounts and depth unchanged | `QA27-M1-7-settings.png` |
| S18 | david (pending, no package) · badge **Not qualified yet** · **You are not qualified yet: 0 of 3 direct active buyers.** · **0 / 3 paid** · the *third direct member's package is approved* sentence · FAQ **How do I qualify?** and **Does buying anything help?** both name the paid package · no matrix table, no position, no ₱ amount, no date | `QA27-M1-1-earnings-notqueued.png` |
| S19 | david's dashboard · Team Harvest tile present with the stream on · badge **Not qualified yet** · **You are not qualified yet: 0 of 3 direct active buyers.** · the same *third direct member's package is approved* sentence as S18 · Earned ₱0.00, Levels paid 0, Teammates 0, Next level — · **How the bonus works** link · General Harvest tile still **Not queued yet** (that stream is off) | `QA27-M1-3a-dashboard-notqueued.png` |
| S20 | admin members · **Team Harvest queue** card says **A member enters the queue as an active buyer with 3 direct active buyers.** · badge **Seeded · Dec 4, 2026 1:10 PM** · empty state **Nobody holds the gate yet. The first member to reach 3 direct active buyers takes position #1.** · no table or counters · directory **1–5 of 5**, david still pending · queue 0 rows, audit log unchanged | `QA27-M1-4a-queue-empty.png` |
| S21 | admin david `/admin/members/7` · **Team Harvest** panel · badge **Not qualified** · **No queue position, no matrix.** · **Not qualified: 0 of 3 direct active buyers.** · the *third direct member's package is approved* sentence · **Direct members** tile **0 · 0 paid** · **Queue position —** · no matrix or award table · membership still **Pending activation**, package **None**, 0 directs · queue 0 rows, audit log unchanged | `QA27-M1-5a-member-notqualified.png` |
| S22 | admin reports `/admin/reports` · **Team Harvest bonus** card · queue line **Seeded · Dec 4, 2026 1:10 PM · 0 positions · next #1 · deepest 0 teammates** · empty state **Nobody holds the gate yet. The first member to reach 3 direct active buyers takes position #1.** · no queue table · ten ladder rows, 0 paid awards each · General Harvest card unchanged · queue 0 rows, audit log unchanged | `QA27-M1-6a-report-empty.png` |
| S23 | david signed in and activated with `DEMO-PKGA-2A7K` · **Welcome aboard! Your membership is active with Package A.** · **Active associate**, Package A, **Dec 5, 2026 8:42 AM** · activation `#5` Code ₱4,498.00 Approved · queue query one row: `maria 1 2026-12-05 08:42:03 activation` · audit `code.redeem` + `member.activate` | `QA27-M1-7-activation.png` |
| S24 | maria signed in · `/earnings?ledger=team_harvest` · badge **Harvest position #1** · **You qualified for position #1 when your third direct member's package was approved.** · **Harvest position** tile **#1** / **Qualified Dec 5, 2026** · matrix card footer **The package is the entry gate. Once you qualify, no purchase — yours or your teammates' — fills a slot.** · exclusions **Only members who qualify after you count. Direct members who are not qualified do not count.** once · no *does not depend on any purchase* · queue 1 row, awards 0, audit log unchanged | `QA27-M1-2-earnings-queued.png` |
| S25 | maria's dashboard · badge **Harvest position #1** · **View your matrix** · **0 qualified teammates count toward your matrix.** · **Level 1 is 0 of 3 slots full and pays ₱1,000.00 when the block completes at 3 teammates.** · Earned ₱0.00 / Levels paid 0 / Teammates 0 / Next level Level 1 · Level 1 progress **0.0%** · General Harvest tile still **Position #1** / **Not paying yet** · queue 1 row, awards 0, audit log unchanged | `QA27-M1-3b-dashboard-queued.png` |
| S26 | admin members · **Team Harvest queue** · **A member enters the queue as an active buyer with 3 direct active buyers.** · badge **Seeded · Dec 4, 2026 1:10 PM** · tiles **QUEUED 1** / **NEXT POSITION #2** / **DEEPEST TEAM 0 teammates** / **OPEN LIABILITY · NOT YET PAID ₱0.00** · row **#1 @maria Dec 5, 2026 0 0 0 ₱0.00 activation** · **Showing the first 1 of 1 position.** · directory maria HARVEST **#1**, david **Active associate** · queue 1 row, awards 0, audit log unchanged | `QA27-M1-4b-queue-populated.png` |
| S27 | admin maria `/admin/members/4` · **Position #1** · **Qualified Dec 5, 2026 8:42 AM · when their third direct member's package was approved** · **3 directs · levels that pay: 10** · tiles **TEAMMATES 0** / **LEVELS PAID 0** / **PAID ₱0.00** / **BEFORE GO-LIVE 0 · ₱0.00** · ten-row ladder all **0%** (**In progress**), Level 1 ₱1,000.00 … Level 10 ₱3,500,000.00 · awards empty state **No level has completed yet** · membership **Active associate**, Package A, sponsor **@juan** · **finding:** the same page's General Harvest ladder prints `Undefined array key "percent"` ×10 (`_general_harvest.php:227`) · **fixed separately** in `f86e375` (view reads `progress`; P21E-T9 asserts a full level at **100%**) | `QA27-M1-5b-member-queued.png` |
| S28 | admin reports `/admin/reports#report-team-harvest` · **Team Harvest bonus** · **₱0.00 credited across 0 awards and 0 recipients** · counters Awards 0 / Recipients 0 / Before go-live ₱0.00 (0 recorded) / This month ₱0.00 / All time ₱0.00 / Open liability ₱0.00 · queue line **Seeded · Dec 4, 2026 1:10 PM · 1 position · next #2 · deepest 0 teammates** · one row **#1 @maria Dec 5, 2026 0 0 ₱0.00** · ten ladder rows, all **Yes** under Pays · then `/admin/commissions?ledger=team_harvest` · heading **Team Harvest ledger** · badges **Seeded · Dec 4, 2026 1:10 PM** and **Paying** · no **The queue is not seeded.** · six counters (Credited ₱0.00 · 0 paid levels, This month ₱0.00, Awards 0, Recipients 0, Before go-live ₱0.00 · 0 levels, Open liability ₱0.00 · 0 levels across 0 members) · ten-row **Level distribution**, every level **Pays** · awards empty state **No level has completed yet** · queue 1 row, awards 0, audit log unchanged | `QA27-M1-6b-report-populated.png`, `QA27-M1-6c-ledger.png` |
| S29 | the register scan · ten live screen states (the 4a and 6a empty states from S20/S22) · no positive "qualifies by registering" claim · only the two negatives — settings hint **a registered account does not count**, FAQ **an account that has not paid does not count** · other hits are labels (nav **Register**, **Registration codes**, **Free standard registration**, **Automatic on registration**, **Registered business name**) and the referral widget's **every signup … recorded in your Team chain** · General Harvest's *third direct member registers* sentence out of scope and not rendered on these screens · queue 1, awards 0, audit log unchanged | `QA27-M1-8-register-scan.md` |
| S30 | `php -r "require 'app/config.php'; echo APP_PHASE;"` → **27** · `EXIT:0` · constant at `app/config.php:39` · `TeamHarvestRelease` 4/4 `P27E-T1` in `11-release.txt` · tree `23f0115`, no change | `12-release-read.md` |
| S31 | `git tag -l p27e-release` → `p27e-release` · `git log --oneline -1` → `c8d031d docs(phase-27): record the release, its QA row and the tag` (body opens **27E releases the copy pass:**) · `p27a`–`p27d` ancestors · `git status --short` empty, zero entries, nothing under `system/` · HEAD `0bd6e29`, the recorded build deviation | `12-release-read.md` |
| S32 | `docs/qa/sign-off-sheet.md:1889` · **Phase 27 ☑ Yes** · **D-27-1 = A** / **D-27-2 = A** (signed 2026-12-03) · five tags, `p27e-release` among them · seven green totals **4/4 · 19/19 · 23/23 · 10/10 · 32/32 · 2/2 · 4/4** · **Countersigned 2026-12-04 (lead)** · §27 page **23 / 0 / 0**, six **☑ Pass** groups, **☑ Approved** at 27E · 22 fact checks, 0 missing · sha256 unchanged | `12-release-read.md` |
| S33 | `Select-String` **active buyers** → 9 hits, at least one in each file: `README.md` 3 (1455, 1481, 1570), `docs/deploy.md` 1 (1519), `docs/admin-guide.md` 5 (734, 770, 877, 892, 1126) · all three gate rows say **members who have paid for a package**, `3` and `1–10` unchanged · **direct member accounts needed** → 0 hits, no output · `docs/runbook.md:210` **What a member reads at the gate (Phase 27)**, :229 an old-rule queue is **26E's** cutover · tree `f146500`, clean before and after | `13-docs-cold-read.txt` |
| S34 | QA27-19 transcript: tree `1952fa8` (branch `p27b-guard-red`, ancestor of `p27e-release`) · `Cases: 4 Passed: 1 Failed: 3`, `Exit: 1` · three failures name the old FAQ sentence, the old footnote and the missing paid-package sentence · the one pass is the label/range/value scope · QA27-20 first line **9 hits for "Direct members" (5 Team, 2 General — out of scope, 2 Royalty)** · four lists · the two `_general_*` lines out of scope and unchanged · 15 Team surfaces: 14 fixed, 1 explained (label scope) · the new-guard greps return nothing · no branch checked out, `207a97f` | `14-guard-and-sweep.md` |
| S35 | `app/config.local.php` restored from the backup (byte for byte) · `grep qa27` no output · `DB_NAME` **ecowealth_sneat**, `APP_PHASE` 27 · backup removed · `/ecowealth/system/login` **200**, title **Sign in \| EcoWealth**, nothing submitted · private window not attached to this session, so not closed (lead's note) · qa27 kept and untouched: 42 tables, 7 users, `team_harvest_enabled 1` / general 0, baseline `2026-12-04 13:10:20`, queue 1 row, awards 0, audit 6 | `15-results.md` |
| S36 | `15-results.md` carries §7's 24-row table with every row **Pass** — **24 / 24 passed, 0 failed, 0 blocked** — and the filled summary: `928b833` / `p27e-release` `c8d031d`, docs-only trail to `e40f554`, 126 / 126 automated (4/4 · 19/19 · 23/23 · 25/25 · 10/10 · 32/32 · 2/2 · 7/7 · 4/4), `QA27-M1` 8 / 8 screens, evidence `run-20261204-qa27` · notes carry S27's General Harvest `percent` finding (outside the 24, fixed `f86e375`), the build deviation, the private window, the one qa27 write and the untouched sign-off row | `15-results.md` |

Totals so far: **126 of 126 automated cases**, 0 failed. Part 2 is done; Part 3 is complete at 6 of 6
slices, Part 4 is complete at 13 of 13, Part 5 is complete at 5 of 5 (S30, S31, S32, S33, S34), Part 6
is complete at 1 of 1 (S35) and Part 7 is done at 1 of 2 (S36 — **24 / 24 Pass**, 0 failed, 0 blocked).
Only S37 remains, and it stays optional until the lead asks.

## Notes from the run so far

- **Timing.** The harness is slow on this machine: about 18s per case, 5m37s for the 19-case group.
  Part 2 is roughly 38 minutes of test time, and `HarvestQueue` (32 cases) is the longest at ~4
  minutes. The rate varies: `TeamHarvestAdminView` ran 23 cases in 3m01s (~8s per case),
  `TeamHarvestConfiguration` ran 25 cases in 17s, `SettingsPage` ran 10 in 13s, and `HarvestQueue` ran
  32 in 4m17s. Run the groups in the background and poll, rather than capping them at a few
  minutes — a short wall clock kills a healthy run and leaves a partial transcript.
- **Build deviation.** HEAD is three commits past `p27e-release`: the beginner guide itself (expected)
  plus two docs/test commits. The non-documentation files changed since the tag are three
  `system/tests/Cases/*ReleaseTest.php` files and `system/tests/smoke.ps1`; none is one of the nine
  Part 2 groups. Recorded in `00-environment.txt` for the lead.
- **`mysql` is not on `PATH` in Git Bash** here; the client is
  `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe`. Laragon → Terminal avoids the issue.
- **Evidence format.** Test transcripts carry `START`/`END` timestamps and `EXIT:` captured from
  `php`; the S03 transcript is the complete run, not the partial attempt killed by a short timeout.
- **S05 session warnings.** The S05 transcript opens with two `session_start()` warnings from
  `app/auth.php:44`: PHP's session save path was a temp directory that had already been removed. The
  run still completed 25 of 25 with `EXIT:0`; the warnings are machine noise, not a finding, and are
  left in the transcript unedited. `ECO_DB_NAME` was empty before the group.
- **Sign-off row.** `docs/qa/sign-off-sheet.md` already shows Phase 27 ☑ Yes, countersigned
  2026-12-04. S32 confirms it as a reader; this run does not change it.
- **S11 precondition.** `ECO_DB_NAME` was empty and `app/config.local.php` carried no `qa27` line (no
  `DB_NAME` override) when the schema was created, so the Part 2 harness rule still holds and the
  scratch schema was not recreated under a running test group. Through S12–S15 `ECO_DB_NAME` stays
  empty between commands: it is set inline for the reset, doctor, reconcile and seed and cleared on the
  same line. The second watch starts at S16: once `app/config.local.php` names qa27, any test group
  header that says `ecowealth_sneat_qa27` is a finding, not a pass.
- **S13 demo reset.** `db_reset.php` printed `Reset complete and verified.` with every verification line
  `OK` and no `FAIL`; the three `SKIP` lines are the reset's own keeps (catalogue, audit log, code
  generation). The `demo` step wrote 11 rows and the three §3.3 queries then read the five members (juan,
  maria, peter and sarah active with package #1; david pending with `NULL`), the four approved activations
  (juan, maria, peter, sarah) and `harvest_queue` = 0. Both database names in the command were
  `ecowealth_sneat_qa27`; `ECO_DB_NAME` was empty before the run and empty after it, so the Part 2
  harness rule still holds. The reset also printed the demo code `DEMO-PKGA-2A7K` that S23 uses.
- **S12 import.** The bundle prints its own installer report before the count queries answer: 42 tables,
  92 settings, 2 staff rows, 0 members, 7 products, 2 packages, 18 levels, 10 contents, 10 Team Harvest
  levels, 10 General Harvest levels, 1 General board row, 0 codes, and `install_completed_at`
  `2026-12-04 13:01:30`. The three queries then read 42 tables, 92 settings and `enabled 0` /
  `max_levels 10` / `qualify_directs 3`, exactly as §3.2 expects. `ECO_DB_NAME` was empty and
  `app/config.local.php` still carried no `qa27` line at the import, so the Part 2 harness rule holds.
- **S14 gate commands.** `team_harvest_catchup.php --doctor` printed all nine checks `[ OK ]`, the two
  expected warnings (unseeded, stream off), **The doctor is green.** and `EXIT:0`. `wallet_reconcile.php`
  printed every section `OK` (wallets, commissions, transfers, payouts, repeat-purchase, royalty, Team
  Harvest, General Harvest, product binary), the Team Harvest `queued positions: 0` with `[unseeded]`
  and `[stream_off]`, the closing `All good` line and `EXIT:0`. Both commands read only: the queue
  stayed at 0 positions, the award ledger at 0 rows and no baseline was written, so §3.5 still has the
  unseeded state it needs. `ECO_DB_NAME` was empty before and after each command and
  `app/config.local.php` still carries no `qa27` line.
- **S16 config override.** `app/config.local.php` was copied to `app/config.local.php.qa-backup` and
  given the temporary `defined('DB_NAME') || define('DB_NAME', 'ecowealth_sneat_qa27');` line at the
  end; the diff against the backup is those three added lines and nothing else. `php -r "require
  'app/config.php'; echo DB_NAME;"` reads `ecowealth_sneat_qa27` (`APP_PHASE` stays `27`) and
  `/ecowealth/system/login` answers 200. A private window signed in as `superadmin` / `Super@123`, and
  **Members** reads **Showing 1–5 of 5** — david (pending activation), sarah, peter, maria and juan —
  which is the demo tree, not the development copy, so the app is on qa27. §3.6 asks for the screen
  read only, so no screenshot was taken. The override stays in place through Parts 4 and 5 and is
  restored in S35; `ECO_DB_NAME` remains empty and no Part 2 group runs again on this run, so the
  harness rule is not at risk. `.gitignore` now also covers `config.local.php.qa-backup`, so the
  credential-bearing backup cannot be staged by accident; the backup itself is deleted in S35.
- **S15 queue seed.** `harvest_queue_seed.php` printed `members: 0`, `inserted: 0` and the baseline
  `2026-12-04 13:10:20` (`team_harvest_ledger_since`), with `EXIT:0` and the closing line **The
  activation hook is now live (team_harvest_ledger_since is set).** A read-back confirmed both switches
  are still off (`general_harvest_enabled 0`, `team_harvest_enabled 0`), the baseline setting written,
  and `harvest_queue` still at 0 rows (max id 0): no position was created because nobody holds the gate.
  That is the state S16 and the empty screens need, and the seed is what makes david's activation in S23
  queue maria. `ECO_DB_NAME` was set inline for the seed and empty before and after it, and
  `app/config.local.php` still carries no `qa27` line, so the Part 2 harness rule holds.
- **S17 settings read and the one write.** The Team Harvest card read exactly as §4 step 1 expects: the
  label **Direct members needed to qualify** with value 3 and the input bounded 1–10 (step 1); its hint
  naming the paid package (**…have paid for a package — a registered account does not count. Staff
  accounts never count.**) and the `--rebuild` note; the depth **Levels that pay** at 10 with the
  levels-above-the-depth hint; the strip **Seeded and switched off.** with **0 positions recorded since
  2026-12-04 13:10:20**; and ten ladder rows, both as amount inputs and in the **Saved ladder** table
  (₱1,000.00 … ₱3,500,000.00, ₱5,095,000.00 cumulative). `QA27-M1-7-settings.png` holds the pre-write
  screen. The Desktop preview panel captures at 263×600 (every emulated viewport is scaled into it), so
  the PNG is a 1440×2400 headless-Chrome render of the same authenticated page — the HTML the signed-in
  `superadmin` session served, with the app's own CSS and chrome — rather than a panel capture, so the
  labels and the ten rows stay legible; it is the pre-write state, taken before the switch was touched.
  The one allowed write then ticked **Enable the Team Harvest bonus** and pressed **Save settings** in
  that card only: the page answered **Team Harvest bonus: 1 setting and the Team Harvest ladder saved.**,
  the strip changed to **Seeded, switch on — nothing is waiting.** with **0 positions recorded since
  2026-12-04 13:10:20 and every completed level has been evaluated.**, and the page's own live-refresh
  banner (**These settings changed in another tab.**) appeared as its background refresh noticed the
  change — not an error. The audit log holds exactly one `settings.update`
  (`team_harvest_enabled` `0`→`1`, section `commissions-team-harvest`) and one
  `team_harvest.ladder.update` whose before/after levels, depth and gate are identical; no other setting
  moved. `harvest_queue` stays 0 rows, `team_harvest_ledger_since` is unchanged, and the five demo
  members are untouched. General Harvest is still off.
- **S18 david's earnings, not queued.** Laragon had been stopped between slices and was started again
  before this one; qa27 came back unchanged (`enabled 1`, gate 3, depth 10, baseline
  `2026-12-04 13:10:20`, `harvest_queue` 0, david pending with `NULL`), so S18 read the state S17 left.
  Signed in as `david` / `Demo@1234` in the private window and opened
  `/earnings?ledger=team_harvest`: the badge reads **Not qualified yet**, the bold sentence **You are not
  qualified yet: 0 of 3 direct active buyers.**, followed by **When your third direct member's package is
  approved, you enter the queue and your matrix starts filling with members who qualify after you.**, and
  the counter under the bar reads **Direct members — 0 / 3 paid**. Both FAQ answers name the paid package:
  **You and 3 of your direct members pay for a package — an account that has not paid does not count.**
  and **Buying a package is what opens your gate. Repeat purchases do not fill a level.** There is no
  matrix table, no position badge, no peso amount and no date on the card; the footnote reads **The Team
  Harvest bonus depends only on who qualified, and when. Nothing on this card is a promise of a date…**.
  `QA27-M1-1-earnings-notqueued.png` is a 1440×1000 render of the same authenticated page, for the same
  reason as S17's capture. Reading wrote nothing: the audit log still ends at S17's two rows,
  `harvest_queue` stays 0 and david is still pending with no package.
- **S19 david's dashboard, tile now visible.** Laragon answered `/ecowealth/system/login` with 200 and
  the qa27 read-back was the state S17 and S18 left: `team_harvest_enabled 1`, `general_harvest_enabled 0`,
  gate 3, depth 10, baseline `2026-12-04 13:10:20`, `harvest_queue` 0, david pending with `NULL`. Signed in
  as `david` / `Demo@1234` in a fresh headless-Chrome session (its own cookie jar, not the private
  window) and opened `/dashboard`. The Team Harvest tile is present — with the stream off, not queued and
  no awards it would have been hidden — and it reads exactly as S18's card: badge **Not qualified yet**,
  the bold sentence **You are not qualified yet: 0 of 3 direct active buyers.**, then **You qualify when
  you and 3 of your direct members have a paid package. When your third direct member's package is
  approved, you enter the queue and your matrix starts filling with members who qualify after you.** The
  read-out under it is zeroed (Earned ₱0.00, Levels paid 0, Teammates 0, Next level —), the link says
  **How the bonus works**, and the footer names the private 3×10 matrix. The General Harvest tile beside
  it still reads **Not queued yet** because that stream is off. `QA27-M1-3a-dashboard-notqueued.png` is a
  1440×1967 full-page headless-Chrome render of the same authenticated page, for the same reason as S17's
  and S18's captures. Reading wrote nothing: `harvest_queue` stays 0, both switches are unchanged and
  david is still pending with no package.
- **S20 admin members, empty queue.** Laragon answered `/ecowealth/system/login` with 200 and the qa27
  read-back was the state S17–S19 left: `team_harvest_enabled 1`, `general_harvest_enabled 0`, gate 3,
  depth 10, baseline `2026-12-04 13:10:20`, `harvest_queue` 0 rows. The local Chromium still carried
  david's session from S18/S19, so it was signed out and signed back in as `superadmin` / `Super@123`,
  then `/admin/members` was opened at a 1440×1000 viewport. The **Team Harvest queue** card reads **A
  member enters the queue as an active buyer with 3 direct active buyers.**, followed by **Positions are
  fixed for ever; a member's team fills with qualified members who join after them.**; the badge reads
  **Seeded · Dec 4, 2026 1:10 PM**; and the card's only body is the info state **Nobody holds the gate
  yet. The first member to reach 3 direct active buyers takes position #1.** — no counters, no table.
  The directory underneath lists the five demo members (**Showing 1–5 of 5**) with david still **Pending
  activation**, so the screen is qa27's tree and not the development copy. `QA27-M1-4a-queue-empty.png`
  is a 1425×1760 full-page capture of that authenticated page from the local Chromium at a 1440-wide
  viewport (1425 is the scrollbar's 15 px); the small **Freebuff** pill in its top-left corner is the
  host app's badge, not part of the app. Reading wrote nothing: the audit log still ends at S17's two
  rows (`settings.update` and `team_harvest.ladder.update`, both `2026-12-04 13:27:32`), `harvest_queue`
  stays 0 rows, both switches are unchanged and david is still pending with no package.
- **S21 david's admin member card, not qualified.** Laragon answered `/ecowealth/system/login` with 200
  and the qa27 read-back was the state S17–S20 left: `team_harvest_enabled 1`, `general_harvest_enabled
  0`, gate 3, depth 10, baseline `2026-12-04 13:10:20`, `harvest_queue` 0 rows, david pending with
  `NULL` and no direct members at all (`sponsor_id` 7 matches nobody). The local Chromium was still
  signed in as `superadmin` / `Super@123`, so `/admin/members` answered straight away with **Showing
  1–5 of 5** and **View @david** opened `/admin/members/7`. The **Team Harvest** panel reads exactly as
  §4 step 5 expects: the badge **Not qualified**, **No queue position, no matrix.**, the bold sentence
  **Not qualified: 0 of 3 direct active buyers.**, then **They enter the queue when their third direct
  member's package is approved; from that instant their matrix fills with members who qualify after
  them.** — the same package-approval sentence as the member screens. The two tiles read **DIRECT
  MEMBERS 0 · 0 paid** and **QUEUE POSITION —**; the panel has no matrix table and no award table, only
  the read-only footnote. The membership card above it still reads **Pending activation**, package
  **None**, sponsor **@maria**, and the directory's **Team Harvest** cell for david is **—**, so the
  screen is qa27's tree and not the development copy. `QA27-M1-5a-member-notqualified.png` is a
  1425×4098 full-page capture of that authenticated page from the local Chromium at a 1440-wide
  viewport (1425 is the scrollbar's 15 px); the small **Freebuff** pill in its top-left corner is the
  host app's badge, not part of the app. Reading wrote nothing: the audit log still ends at S17's two
  rows (`settings.update` and `team_harvest.ladder.update`, both `2026-12-04 13:27:32`), `harvest_queue`
  stays 0 rows, both switches are unchanged and david is still pending with no package.
- **S22 the admin report, empty gate.** Laragon answered `/ecowealth/system/login` with 200 and the
  qa27 read-back was the state S17–S21 left: `team_harvest_enabled 1`, `general_harvest_enabled 0`,
  gate 3, depth 10, baseline `2026-12-04 13:10:20`, `harvest_queue` 0 rows, david pending with `NULL`.
  The browser was still signed in as `superadmin` / `Super@123`, so `/admin/reports` opened on the
  **Team Harvest** tab at a 1440-wide viewport. The **Team Harvest bonus** card reads **Level money
  decided in Nov 6, 2026 – Dec 5, 2026 — no purchases, no rank, no month.** over its zero summary
  (₱0.00 credited across 0 awards and 0 recipients, ₱0.00 before go-live, ₱0.00 open liability), and
  the queue line reads **Seeded · Dec 4, 2026 1:10 PM · 0 positions · next #1 · deepest 0 teammates**
  over the empty-state sentence **Nobody holds the gate yet. The first member to reach 3 direct active
  buyers takes position #1.** — the only body under that line, exactly as §4 step 6 expects, with no
  queue table. **The ladder in this window** lists the ten levels (₱1,000.00 … ₱3,500,000.00), each
  with 0 paid awards, ₱0.00 paid, 0 before go-live and **Yes** under **Pays**; the footer explains the
  before-go-live column and the **Export CSV → Team Harvest bonus** path, and the **General Harvest
  bonus** card follows it unchanged. `QA27-M1-6a-report-empty.png` is a 1440×1200 headless-Chrome
  render of the same authenticated page: the Desktop preview panel captures at 263 px wide, so a panel
  shot would not keep the sentence and the ten rows legible, for the same reason as S17's–S19's
  captures. The headless session signed in with the same `superadmin` / `Super@123` credentials and
  rendered `/admin/reports` at a 1440 px viewport with the card fully in frame. Reading wrote nothing:
  the audit log still ends at S17's two rows (`settings.update` and `team_harvest.ladder.update`, both
  `2026-12-04 13:27:32`), `harvest_queue` stays 0 rows, both switches, the gate, the depth and the
  baseline are unchanged, and david is still pending with no package.
- **S23 the pivot: david activated, maria queued.** Laragon answered `/ecowealth/system/login` with 200
  and the qa27 read-back was the state S17–S22 left: `team_harvest_enabled 1`, `general_harvest_enabled
  0`, gate 3, depth 10, baseline `2026-12-04 13:10:20`, `harvest_queue` 0 rows, david pending with
  `NULL`. The local Chromium still carried `superadmin`'s session, so david was read in a fresh
  incognito tab (its own cookie jar) signed in as `david` / `Demo@1234`; `/ecowealth/system/membership`
  showed **Pending**, package **None** and the **Registration code** form. Entering `DEMO-PKGA-2A7K`
  and pressing **Activate with code** answered **Welcome aboard! Your membership is active with Package
  A.**; the badge changed to **Active associate**, the card to **PACKAGE Package A** / **ACTIVATED Dec
  5, 2026 8:42 AM**, and **Activation history** gained request `#5` — Package A, **Code**, ₱4,498.00,
  **Approved**, Dec 5, 2026 8:42 AM. One write went through the app, with no hand edits: activation row
  5 for david (user 7) is `code` / `approved` / `4498.00`, reg_code_id 1, commission and binary marked
  processed; the audit log gained `code.redeem` (reg_code 1) and `member.activate` (user 7), both
  `2026-12-05 08:42:03`. The guide's queue query then returned exactly one row:
  `maria 1 2026-12-05 08:42:03 activation` — maria (user 4) holds position #1 with
  `source=activation`, so david's activation was her third paid direct, as §4 step 7 expects.
  `QA27-M1-7-activation.png` is a 1440×1000 full-page capture of that authenticated page from the local
  Chromium at a 1440-wide viewport; the small **Freebuff** pill in its top-left corner is the host
  app's badge, not part of the app. Both switches, the gate, the depth and the baseline are unchanged;
  General Harvest is still off.
- **S24 maria's earnings, queued.** Laragon answered `/ecowealth/system/login` with 200 and the qa27
  read-back was the state S23 left: `team_harvest_enabled 1`, `general_harvest_enabled 0`, gate 3,
  baseline `2026-12-04 13:10:20`, one `harvest_queue` row (maria, user 4, qualified
  `2026-12-05 08:42:03`, `directs_at_qualification 3`, `source=activation`) and `team_harvest_awards`
  at 0 rows. A fresh headless-Chrome session (its own cookie jar) signed in as `maria` / `Demo@1234`
  and opened `/earnings?ledger=team_harvest` at a 1440-wide viewport. The screen reads exactly as §4
  step 8 expects: the card header carries the badge **Harvest position #1** over
  **Your Team Harvest bonus**; the bold sentence is **You qualified for position #1 when your third
  direct member's package was approved.**, followed by **Qualified Dec 5, 2026 · your matrix counts
  every member below you who qualified after you.**; the five counters read **Earned ₱0.00 · No level
  paid yet**, **Harvest position #1 · Qualified Dec 5, 2026**, **Teammates 0**, **Next level Level 1 ·
  0 of 3 slots · ₱1,000.00 when the block is full** and **Before go-live ₱0.00 · Nothing was recorded
  before go-live**, with the note **You are position #1. Your first level needs 3 qualified teammates;
  you have 0.** The matrix card shows the whole ten-level table (Level 1 at 0 of 3 up to Level 10 at
  0 of 59,049, ₱1,000.00 … ₱3,500,000.00, every level **In progress** at 0.0%), states the two
  exclusions once — **Only members who qualify after you count. Direct members who are not qualified do
  not count.** — and puts the purchases footnote in its footer: **The package is the entry gate. Once
  you qualify, no purchase — yours or your teammates' — fills a slot.** The roster is the queued
  member's empty state **No teammates yet. Your first one is the next member below you who qualifies
  after you did.**, and the six FAQ answers keep S18's copy. The tab never says *does not depend on any
  purchase*: that footnote belongs to General Harvest's card, which this tab does not render.
  `QA27-M1-2-earnings-queued.png` is a 1440×2876 full-page headless-Chrome render of that
  authenticated page. Reading wrote nothing: the audit log still ends at S23's two rows (`code.redeem`
  and `member.activate`, both `2026-12-05 08:42:03`), `harvest_queue` stays at one row,
  `team_harvest_awards` stays at 0 rows, and both switches, the gate and the baseline are unchanged.
- **S25 maria's dashboard, queued.** Laragon answered `/ecowealth/system/login` with 200 and the qa27
  read-back was the state S24 left: `team_harvest_enabled 1`, `general_harvest_enabled 0`, gate 3,
  depth 10, baseline `2026-12-04 13:10:20`, one `harvest_queue` row (maria, #1, qualified
  `2026-12-05 08:42:03`, `directs_at_qualification 3`, `source=activation`) and `team_harvest_awards`
  at 0 rows. A fresh headless-Chrome session (its own cookie jar) signed in as `maria` / `Demo@1234`
  and opened `/dashboard` at a 1440-wide viewport. The **Team Harvest** tile reads exactly as §4 step 9
  expects: the badge **Harvest position #1** beside the title with the **View your matrix** link; the
  sentence **0 qualified teammates count toward your matrix. Level 1 is 0 of 3 slots full and pays
  ₱1,000.00 when the block completes at 3 teammates.**; the four read-outs Earned ₱0.00, Levels paid 0,
  Teammates 0 and Next level Level 1; the progress bar labelled **Level 1 progress** at **0.0%**; and
  the footer **A private 3×10 matrix, paid level by level the moment a block is full. The Team Harvest
  bonus depends only on who qualified, and when.** The badge, the position, the zero teammate count and
  the Level 1 **0 of 3 slots / ₱1,000.00** figures are the same ones S24's earnings card states, so the
  dashboard and the earnings card name the same event in the same words. The General Harvest tile
  beside it still reads **Position #1** with **Not paying yet** and its switch-off warning, because
  that stream is off, and its body says the progress is recorded. `QA27-M1-3b-dashboard-queued.png` is
  a 1440×2023 full-page headless-Chrome render of that authenticated page (the Desktop preview panel
  captures at 263 px wide, so a panel shot would not keep the sentence and the read-outs legible, for
  the same reason as S17's–S24's captures). Reading wrote nothing: the audit log still ends at S23's
  two rows (`code.redeem` and `member.activate`, both `2026-12-05 08:42:03`), `harvest_queue` stays at
  one row, `team_harvest_awards` stays at 0 rows, and both switches, the gate, the depth and the
  baseline are unchanged.
- **S26 the queue card, populated.** Laragon answered `/ecowealth/system/login` with 200 and the qa27
  read-back was the state S25 left: `team_harvest_enabled 1`, `general_harvest_enabled 0`, gate 3,
  depth 10, baseline `2026-12-04 13:10:20`, one `harvest_queue` row (maria, user 4, qualified
  `2026-12-05 08:42:03`, `directs_at_qualification 3`, `teammates 0`, `baseline_n 0`,
  `source=activation`) and `team_harvest_awards` at 0 rows. The local Chromium still carried
  `superadmin`'s session — the top-right avatar reads **S** and the sidebar carries the admin sections
  — so `/admin/members` opened straight away at a 1440×1000 viewport with **Showing 1–5 of 5**. The
  **Team Harvest queue** card reads exactly as §4 step 10 expects: the copy **A member enters the queue
  as an active buyer with 3 direct active buyers. Positions are fixed for ever; a member's team fills
  with qualified members who join after them.**, the badge **Seeded · Dec 4, 2026 1:10 PM** beside the
  **Open the ledger** link, and the four tiles **QUEUED 1**, **NEXT POSITION #2**, **DEEPEST TEAM 0
  teammates** and **OPEN LIABILITY · NOT YET PAID ₱0.00**. Under them the summary line reads **0 levels
  paid (₱0.00) · 0 recorded before go-live (₱0.00 — never paid) · 0 levels across 0 members would be
  evaluated as complete now.**, and the queue table — POSITION, MEMBER, QUALIFIED AT, TEAMMATES, AT
  GO-LIVE, LEVELS PAID, PAID, SOURCE — holds one row: **#1**, **@maria**, **Dec 5, 2026**, 0, 0, 0,
  **₱0.00**, **activation**. Its footer is **Read-only. A position is never renumbered; a level pays
  once, ever. Showing the first 1 of 1 position.**, with **Open liability is derived, never stored: it
  moves with every qualification.** below the card. The directory underneath still lists the five demo
  members, maria's **HARVEST** cell now reads **#1**, and david reads **Active associate** with Package
  A, so the screen is qa27's tree and not the development copy. The General Harvest board beside it is
  still **Not armed.**, because that stream is off. `QA27-M1-4b-queue-populated.png` is a 1425×1927
  full-page capture of that authenticated page from the local Chromium at a 1440-wide viewport (1425 is
  the scrollbar's 15 px); the small **Freebuff** pill in its top-left corner is the host app's badge,
  not part of the app. Reading wrote nothing: the audit log still ends at S23's two rows
  (`code.redeem` and `member.activate`, both `2026-12-05 08:42:03`), `harvest_queue` stays at one row,
  `team_harvest_awards` stays at 0 rows, and both switches, the gate, the depth and the baseline are
  unchanged.
- **S27 maria's admin member card, queued — plus a General Harvest display defect.** Laragon answered
  `/ecowealth/system/login` with 200 and the qa27 read-back was the state S26 left: `team_harvest_enabled
  1`, `general_harvest_enabled 0`, gate 3, depth 10, baseline `2026-12-04 13:10:20`, one `harvest_queue`
  row (maria, user 4, qualified `2026-12-05 08:42:03`, `directs_at_qualification 3`, `teammates 0`,
  `baseline_n 0`, `source=activation`) and `team_harvest_awards` at 0 rows. The local Chromium still
  carried `superadmin`'s session (the top-right avatar reads **S** and the sidebar carries the admin
  sections), so `/admin/members/4` opened straight away at a 1440×1000 viewport. The **Team Harvest**
  panel reads exactly as §4 step 11 expects: the badge **Position #1**; the qualified line **Qualified
  Dec 5, 2026 8:42 AM · when their third direct member's package was approved**; the right-hand line
  **3 directs · levels that pay: 10**; and the four tiles **TEAMMATES 0**, **LEVELS PAID 0**, **PAID
  ₱0.00** and **BEFORE GO-LIVE 0 · ₱0.00**, over **This member qualified after go-live, so no level of
  theirs was complete before the plan started paying.** and **Next level Level 1 — 0 of 3 slots, 3
  teammates remaining, ₱1,000.00 when the block is full (3 teammates)**. The ten-row ladder reads
  Level 1 **0 / 3 · 3 needed · 0% · ₱1,000.00 · In progress** through Level 10 **0 / 59,049 · 88,572
  needed · 0% · ₱3,500,000.00 · In progress**, and the award table carries the empty state **No level has
  completed yet · The first one needs 3 qualified teammates.**, so the panel states the same position,
  gate date and zero figures as S24–S26. The membership card above it still reads **Active associate**,
  Package A and sponsor **@juan**, so the screen is qa27's tree and not the development copy.
  `QA27-M1-5b-member-queued.png` is a 1425×6198 full-page capture of that authenticated page from the
  local Chromium at a 1440-wide viewport (1425 is the scrollbar's 15 px); the small **Freebuff** pill in
  its top-left corner is the host app's badge, not part of the app. **Finding, outside this slice's four
  checks:** the **General Harvest** panel on the same page renders `Warning: Undefined array key
  "percent"` ten times — once in every ladder row — at
  `app/views/admin/members/_general_harvest.php:227`. `GeneralHarvestService::statusFor()` builds each
  level row with `progress`; only the `next` array carries `percent` (line 770). The warning text is
  visible in the saved shot and the cell still falls back to **0%** through `(float) null`, so this is a
  real display defect on the admin member card, not machine noise. It is General Harvest's surface, not
  one of the eight Team Harvest screens, so §4 step 11's four checks still pass; it is recorded here for
  the lead, and the code was left untouched during S27. **Post-S27 follow-up:** the finding was fixed
  outside the slice in `f86e375` — `app/views/admin/members/_general_harvest.php:227` now reads
  `$level['progress']`, and `GeneralHarvestAdminViewTest` P21E-T9 asserts that a paid, full level renders
  **100%**. The focused case passes 1 / 1 on `ecowealth_sneat_test` (with `DB_NAME` pre-defined through
  `auto_prepend_file`, because the qa27 override is still active), and reloading `/admin/members/4` on
  qa27 leaves **0** occurrences of `Undefined array key` with the ten-row ladder clean. The S27
  screenshot stays as the as-found evidence; S28 onward runs on `f86e375`. No qa27 write:
  `harvest_queue` stays at one row, `team_harvest_awards` at 0 rows, the audit log still ends at S23's
  two rows (`code.redeem` and `member.activate`, both `2026-12-05 08:42:03`), and both switches, the
  gate, the depth and the baseline are unchanged.
- **S28 the populated report and the ledger.** Laragon answered `/ecowealth/system/login` with 200 and
  the qa27 read-back was the state S27 left: `team_harvest_enabled 1`, `general_harvest_enabled 0`, gate
  3, depth 10, baseline `2026-12-04 13:10:20`, one `harvest_queue` row (maria, user 4, qualified
  `2026-12-05 08:42:03`, `teammates 0`, `source=activation`) and `team_harvest_awards` at 0 rows. The
  local Chromium still carried `superadmin`'s session, so `/admin/reports#report-team-harvest` opened at
  a 1440-wide viewport. The **Team Harvest bonus** card reads **₱0.00 credited in this window across 0
  awards and 0 recipients**, with the six counters **Awards 0**, **Recipients 0**, **Before go-live
  ₱0.00 · 0 recorded, never paid**, **This month ₱0.00**, **All time ₱0.00** and **Open liability ₱0.00 ·
  0 levels · not yet paid**. The queue line reads **Seeded · Dec 4, 2026 1:10 PM · 1 position · next #2 ·
  deepest 0 teammates**, the empty-state sentence **Nobody holds the gate yet…** is gone, and the queue
  table (POSITION, MEMBER, QUALIFIED AT, TEAMMATES, LEVELS PAID, PAID) holds one row: **#1**, **@maria**,
  **Dec 5, 2026**, 0, 0, **₱0.00** — the same position, qualified date and zero figures S24–S27 state.
  **The ladder in this window** lists the ten levels from Level 1 (3 needed, ₱1,000.00) to Level 10
  (88,572 needed, ₱3,500,000.00), each with 0 paid awards, ₱0.00 paid, 0 before go-live and **Yes**
  under **Pays**. `QA27-M1-6b-report-populated.png` is a 1152×1024 headless-Chrome render of the card at
  a 1440-wide viewport: the Desktop preview panel captures at 263×600, so a panel shot would not keep
  the queue row and the ten ladder rows legible, for the same reason as S17–S25's captures.
  `/admin/commissions?ledger=team_harvest` then reads exactly as §4 step 12 expects: the heading **Team
  Harvest ledger**; the badges **Seeded · Dec 4, 2026 1:10 PM** and **Paying** (beside **0 rows**); the
  warning **The queue is not seeded.** absent; the six counters **Credited ₱0.00 · 0 paid levels in the
  wallets**, **This month ₱0.00**, **Awards 0**, **Recipients 0**, **Before go-live ₱0.00 · 0 levels
  recorded, never paid** and **Open liability ₱0.00 · 0 levels across 0 members — not yet paid**; and
  **Level distribution** with its ten rows, Level 1 (3 teammates, block 3, ₱1,000.00) through Level 10
  (88,572 teammates, block 59,049, ₱3,500,000.00), every one **Pays**. The award table under the ledger
  heading is the empty state **No level has completed yet. A member's first level needs 3 qualified
  teammates.**, since no level has paid. `QA27-M1-6c-ledger.png` is a 1152×1221 headless-Chrome render of
  the stats, the level distribution and the ledger heading together. Reading wrote nothing: the audit
  log still holds 6 rows and ends at S23's two (`code.redeem` and `member.activate`, both `2026-12-05
  08:42:03`), `harvest_queue` stays at one row, `team_harvest_awards` at 0 rows, and both switches, the
  gate, the depth and the baseline are unchanged.
- **S29 the register scan.** Laragon answered `/ecowealth/system/login` with 200 and the qa27 read-back
  was the state S28 left: `team_harvest_enabled 1`, `general_harvest_enabled 0`, gate 3, depth 10,
  baseline `2026-12-04 13:10:20`, one `harvest_queue` row (maria, #1, `source=activation`) and
  `team_harvest_awards` at 0 rows. The ten screen states were fetched through the app — `superadmin`
  on `/admin/settings`, `/admin/members`, `/admin/members/7`, `/admin/members/4`, `/admin/reports` and
  `/admin/commissions?ledger=team_harvest`; `david` and `maria` on `/earnings?ledger=team_harvest` and
  `/dashboard` — every one answered 200, and each page was reduced to readable text before the scan.
  No sentence on any screen says a member qualifies for the bonus by registering: the gate is always
  named with the paid package (**You qualify when you and 3 of your direct members have a paid
  package.**; **You qualified for position #1 when your third direct member's package was approved.**;
  **A member enters the queue as an active buyer with 3 direct active buyers.**). The only two
  register-meets-gate sentences are negatives — the settings hint **a registered account does not
  count. Staff accounts never count.** and the FAQ **an account that has not paid does not count** —
  plus david's General Harvest tile, **A registered account does not count: each direct member must
  have paid for a package.** The remaining hits are labels: the sidebar's **Register** link to
  `/ecowealth/system/register`, the report's **Registration codes** / **Registration-code revenue** /
  **Payout register**, the settings page's **Registered business name**, **Free standard registration**
  (a shopping-only account with no package and no code), **Referral bonuses and registration**, the rank
  ladder's **Member — Automatic on registration** (rank, not the Harvest gate), and the admin cards'
  **Member · sign-in enabled** / **Last sign-in**. The one sentence that mentions signups — both
  dashboards' **every signup through this link is recorded in your Team chain** — describes the
  unilevel referral chain and makes no Harvest claim. Source cross-check: the seventeen Team Harvest
  view files carry zero matches for register / registration / sign-up, and `TeamHarvestService`'s four
  matches are code comments about the registration hook. **Outside the scan, for the lead:** General
  Harvest's progress card still says *When your third direct member registers, you enter the queue and
  your blocks start* (`app/views/member/earnings/_general_progress.php:42`); it is the General Harvest
  tab, which none of the eight screens renders, the sweep already treats the `_general_*` surfaces as
  out of scope, and the copy was left untouched. The scan wrote nothing: the audit log still holds 6
  rows ending at S23's two (`code.redeem` and `member.activate`, both `2026-12-05 08:42:03`),
  `harvest_queue` stays at one row, `team_harvest_awards` at 0 rows, and both switches, the gate, the
  depth and the baseline are unchanged. Evidence: `QA27-M1-8-register-scan.md`.
- **S30 the phase badge.** `php -r "require 'app/config.php'; echo APP_PHASE;"` printed `27` and exited
  `0` at `09:36:30` on 2026-12-05, with the tree at `23f0115` and `git status --short` empty before and
  after the read. The constant is defined once, `app/config.php:39`
  (`defined('APP_PHASE') || define('APP_PHASE', 27);`), and Part 2 already covered the five guards:
  `11-release.txt` shows `TeamHarvestRelease` 4 / 4 with `P27E-T1 APP_PHASE is 27 in config and in
  every phase-badge guard` under a `phase 27` header. The browser was closed and the qa27 schema was
  not queried. Nothing was written — no code, no database, no document — and the transcript is the
  first section of `12-release-read.md`.
- **S31 the tag.** The three §5 commands answered at `09:40:40`–`09:40:42` on 2026-12-05 with the tree
  at `0bd6e29`: `git tag -l p27e-release` printed `p27e-release`; `git log --oneline -1 p27e-release`
  printed `c8d031d docs(phase-27): record the release, its QA row and the tag`; and `git status
  --short` printed nothing, all three `EXIT:0`. The tag resolves to
  `c8d031dc49e3a07a1bfd3cb17318a73eb66c0dd6`, committed `2026-12-04 09:51:58 +0800`; its body opens
  **27E releases the copy pass:**, so the subject names the release by phase and the body names 27E.
  The four earlier phase tags (`p27a-decisions`, `p27b-copy`, `p27c-docs`, `p27d-qa`) are all
  ancestors of `p27e-release`, read with `git merge-base --is-ancestor`, and the tagged commit is nine
  documentation files — eight under `docs/` plus `system/README.md` — so it touches no application
  code. The tree is clean with zero entries (`--untracked-files=all` included), so nothing is
  uncommitted and nothing under `system/` is out of place; the guide's rule for QA27-22 is met with
  nothing to classify. HEAD is not the tag: it is `0bd6e29`, S30's own evidence commit, and the range
  from the tag to HEAD is the run's trail — the build deviation `00-environment.txt` already records —
  in which only `a96aac9` (three `tests/Cases/*ReleaseTest.php` edits and `smoke.ps1`) and S27's
  `f86e375` (the `_general_harvest.php` `progress` fix) are not `docs(qa): …`, and both are committed.
  The phase badge and the build under test are unchanged from S30.
- **S32 the sign-off row.** Read at `09:46:04`–`09:46:11` on 2026-12-05 with the tree at `80aab9e` and
  `git status --short` empty before and after. `docs/qa/sign-off-sheet.md:1889` is the only
  `| Phase 27 |` row in §21's table: the phase cell **Phase 27**, the decision cell **☑ Yes ☐ No**, and
  a note that cites **D-27-1 = A** (the sentences, not the labels) and **D-27-2 = A** (no ladder
  freeze), both signed 2026-12-03, names the five phase tags with `p27e-release` among them and
  `APP_PHASE` 27, records the QA27-M1 read at 27E on `ecowealth_sneat_qa27`
  (`manual-read-20261204.txt`), and lists the seven green totals — copy guard **4 / 4**, member view
  **19 / 19**, admin view **23 / 23**, settings page **10 / 10**, queue **32 / 32**, deletion guard
  **2 / 2**, `TeamHarvestRelease` **4 / 4** — plus the bundle check, `wallet_reconcile` and the doctor
  at exit 0, closing **Countersigned 2026-12-04 (lead).** §27 above it agrees (sections A–E, 23
  checks, released at 27E; six **☑ Pass** group rows; **23 / 0 / 0** passed / failed / blocked;
  0 defects; **☑ Approved** at 27E). The read was a 22-pattern check of the section (lines
  1750–1810) and the row (line 1889, 1,411 bytes): 22 `[ OK ]`, 0 missing. Read only held — the
  sheet's sha256 was `cdb090c3…` before and after and `git status --short -- docs/qa/sign-off-sheet.md`
  printed nothing, so no byte of the sheet, no code, no database row and no other document was
  written. **Placement note for the lead, not a finding:** the row sits after Phase 24's and before
  Phase 26's in §21's table, a quirk of the append; its content is unaffected and QA27-23 asks only
  that the row be there with these facts. No code, database or document
  other than this evidence trail was written; the read left the tree as it found it.
- **S35 put the application back.** `cp app/config.local.php.qa-backup app/config.local.php` restored
  the development copy; the diff taken first was exactly S16's addition (`25a26,28` — the blank line,
  the `QA 27 scratch schema (temporary, S16)` comment and
  `defined('DB_NAME') || define('DB_NAME', 'ecowealth_sneat_qa27');`), and after the copy `diff`
  printed nothing, so the file is byte for byte the backup (`2bb8da3a…`). `grep -n qa27
  app/config.local.php` printed nothing, `DB_NAME` resolves to `ecowealth_sneat` and `APP_PHASE` is
  `27`; the backup was removed and `ls` no longer finds it. The normal app opened once on
  `/ecowealth/system/login` — HTTP **200**, title **Sign in | EcoWealth**, the signed-out card, nothing
  typed or submitted — so the app is on the development copy (42 tables) and not qa27. The private
  window is the one step the slice could not do: it belonged to an earlier session and
  `preview_status` reports no tabs, so it was not closed and no QA tab was reopened; that is a note for
  the lead, not a finding. qa27 is left in place and untouched for review — 42 tables, 7 users (2 staff
  + 5 demo), `team_harvest_enabled 1` / `general_harvest_enabled 0`, baseline `2026-12-04 13:10:20`,
  `harvest_queue` 1 row, `team_harvest_awards` 0 rows, `audit_log` 6 rows. Nothing but the evidence and
  this plan was written; the note is `15-results.md`.
- **S36 records the run.** `15-results.md` was rewritten around §7: the guide's 24-row table with its
  four columns copied intact and every row answered **Pass**, so the sheet is **24 / 24 passed, 0
  failed, 0 blocked** and the "cause and evidence for every non-pass" rule has nothing to describe;
  each row cites the transcript or screenshot that proves it. The summary block is filled — `928b833`
  under test, tag `p27e-release` = `c8d031d`, docs-only trail to `e40f554`; Copy 4/4 · Member 19/19 ·
  Admin 23/23 · Config 25/25 · Settings 10/10 · Queue 32/32 · Guard 2/2 · Trigger 7/7 · Release 4/4;
  `QA27-M1` 8/8 screens; `run-20261204-qa27` — and the notes after the table keep what a clean sheet
  should still say: S27's General Harvest `Undefined array key "percent"` warning (outside the
  twenty-four, fixed in `f86e375`), the build deviation the tag's tree explains, the private window
  S35 could not close, the single qa27 write (S17's switch) with 0 rows dropped, and the sign-off
  sheet left to the lead. Nothing was re-run to fill the table; the schema, the config, the sign-off
  sheet and every transcript were untouched, and only `15-results.md` and this plan changed.
