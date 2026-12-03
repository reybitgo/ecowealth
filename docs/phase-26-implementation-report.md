# Phase 26 — General Harvest launch: implementation report

**Date:** 2026-12-03
**Branch:** `feature/package-binary`
**Release commit:** `42ec994` (`p26h-release`)
**Scope:** `docs/phase-26-implementation-sequence.md`, `docs/phase-26-general-harvest-launch.md`,
`docs/general-harvest.md`, and the code and evidence they name.

---

## 1. Executive summary

The Phase 26 implementation is **complete in code and tagged as a release**. The release units are
in the order the sequence requires, every tag exists on the right commit, the affected test groups
are green, and the release record (QA pack, evidence index, phase log, `APP_PHASE = 26`) is in the
repository.

The sequence's QA gate is **satisfied**: the QA pack was executed on `ecowealth_sneat_qa26` and
recorded in `evidence/phase-26/run-20261203-qa26/` — all 24 checks, the three screen checks and the
runbook check included — and the Phase 26 sign-off row was countersigned on 2026-12-03. Two
limitations remain recorded rather than claimed as green: the 26C/26D smoke run was blocked before
the Harvest checks, and the full suite was stopped partway (the affected groups were then run
directly).

**Verdict:**

> Implemented in code and tagged as a release — **yes**.
> QA gate and sign-off — **yes**: executed on `ecowealth_sneat_qa26` (`run-20261203-qa26/`) and
> countersigned 2026-12-03.
> Fully satisfied against the sequence's own exit criteria — **not yet**: the 26C/26D smoke gate is
> still blocked at the pre-existing P2-T5, before the Harvest checks.
> Remaining work: diagnose that smoke failure and record a green run.

---

## 2. Release map

| Unit | Contents | Commit(s) | Tag |
|---|---|---|---|
| R0 | 26B-T7 audit CLI, read-only, prepared **before** 26A | `faa262a` | — |
| R1 | 26A — decisions and acknowledgements | `6d8628d` | `p26a-decisions` |
| R2 | 26B — fixtures, instant refinement, acceptance tests | `18d34f5`, `1935796`, `7cef9aa` | `p26b-predicate` |
| R3 | 26C + 26D + 26E, one release | `962b047` (26C+26D), `19351f8` (26E), `9ae4dc0` (log) | `p26c-trigger`, `p26d-unhook` on `962b047`; `p26e-seed` on `19351f8` |
| R4 | 26F — the launch | `4860d2b`, `6210dcb` | `p26f-launch` |
| 26G | DOC-01 guard, floating, before 26H | `dc83c20` (reset/cleanup order), `d338118` (FK + migration 030) | `p26g-board-guard` on `d338118` |
| R5 | 26H — copy, docs, QA pack, release | `42ec994` | `p26h-release` |

All tags are lightweight, consistent with the Phase 26 tags `p26c-trigger` through `p26f-launch`.
The working tree was clean at the release commit.

---

## 3. Decisions the implementation follows

Signed **2026-12-02** by the product owner and recorded in the plan's §18:

| Decision | Choice | Effect on the build |
|---|---|---|
| **D-26-1** — who may arm | **A — superadmin only** | An `admin` saving `general_harvest_enabled` `0 → 1` on an unarmed board is refused `superadmin`; on an armed board the switch is a plain pause/resume |
| **D-26-2** — when the cut is taken | **C — install arms a fresh board at `N₀ = 0`; an unarmed board is armed by its first enable** | This build is **F-C**: the installer arms and leaves the stream off; the first enable of an unarmed board runs seed → arm → enable in one transaction |
| Shared gate with Team Harvest | acknowledged | Changing the gate changes when Team Harvest pays too |
| Reversal of D-02 | acknowledged | A paid direct counts forever; a free or pending direct no longer counts |
| Old-rule queue is reset, not patched | acknowledged | `legacy_gate` refuses an arm; the fix is a maintenance-window reset and reseed |

The step-0 audit that D-26-2 was signed against is in
`docs/qa/evidence/phase-26/audit/gate-audit-2026-12-02.{json,txt}`.

---

## 4. Phase-by-phase delivery

### 4.1 26A — the decisions (docs only)

**Commit:** `6d8628d` · **Tag:** `p26a-decisions`

- The plan's §18 carries D-26-1, D-26-2, the owner, the date and the evidence.
- The three acknowledgements (shared gate, D-02 reversal, reset not patch) are recorded.
- The spec's status, §5.1/§5.2 and §10 were rewritten to the chosen options.
- No code and no deploy.

### 4.2 26B — the paid predicate and the audit CLI (inert)

**Commits:** `18d34f5`, `1935796`, `7cef9aa` · **Tag:** `p26b-predicate`

- `HarvestQueue::isActiveBuyer()`, `activeDirects()`, `qualificationInstant()`, `qualifies()` and
  `gateCount()` implement the paid gate: a member qualifies only when **they and at least N direct
  members have paid for a package**. A registered account does not count; a suspended **paid** direct
  still counts.
- `qualificationInstant()` pins the instant to the **later** of the member's first approved purchase
  and the third paid direct's first approved purchase — never the registration date.
- `bin/harvest_gate_audit.php` (+ `.cmd`) is read-only: per member, active-buyer status, active
  directs, the instant, whether queued today and whether the new rule would queue them; `--json`,
  `--limit`, `--summary`, `--help`; exit 0 clean, 1 a difference, 2 environment.
- `GeneralHarvestGateTest` proves the predicate. The phase is inert: no route, no page, no queue
  write.

### 4.3 26C — the trigger moves to activation approval

**Commit:** `962b047` (with 26D) · **Tag:** `p26c-trigger`

- `HarvestQueue::SOURCE_ACTIVATION` and `qualifyOne()` are the one writer: it locks, checks the gate
  and instant, inserts the position with `source = 'activation'`, walks the ancestors, and handles
  the `uq_queue_user` race.
- `TeamHarvestService::onActivated(int $userId)` evaluates the **sponsor first, then the buyer**,
  sharing `evaluateQualification()` with the existing Team Harvest path.
- `ActivationService::complete()` runs the trigger after `PackageBinaryService::onActivation()` and
  before `markCommissionProcessed`; each appended position calls `onQueueChanged()` once. A later
  approval (an upgrade) is not an eligibility event.
- The three payment routes are covered: code activation, e-wallet activation and admin approval of a
  manual proof. A pending proof queues nobody; a late buyer is queued at the activation.
- `MigrationTest` and `GeneralHarvestTriggerTest` pin the behaviour; `P26C-T10` is the upgrade guard.

### 4.4 26D — registration no longer queues or settles

**Commit:** `962b047` (with 26C) · **Tag:** `p26d-unhook`

- Both Phase 20/21D hook calls were removed from `RegistrationService::register()`.
- A free registration now writes no `harvest_queue` row and settles nothing.
- The tests and fixtures were rewritten to paid activations; the tests that pinned the old
  registration rule were rewritten deliberately, not deleted silently.
- `smoke.ps1` was updated for the new contract (see §8 for its blocked run).

### 4.5 26E — seed, rebuild and the legacy gate over the new predicate

**Commit:** `19351f8` (+ `9ae4dc0` log follow-up) · **Tag:** `p26e-seed`

- `HarvestQueue::seed()`/`rebuild()` read `qualifies()` and `qualificationInstant()`; positions are
  append-only and never renumbered.
- `legacyRows()` reports `legacy_gate`, `counter_drift` and `orphan`.
- `bin/harvest_queue_seed.php` gained `--legacy` (report only, exit 1) and its rebuild summary names
  the legacy count.
- `GeneralHarvestService::plan()` refuses `legacy_gate` before writing; the doctor and
  `general_harvest_catchup.php` report it.
- An old-rule queue is reset and reseeded in a maintenance window; it is never frozen as a baseline.

### 4.6 26F — the launch

**Commits:** `4860d2b`, `6210dcb` · **Tag:** `p26f-launch`

`4860d2b` adds:

- `GeneralHarvestLaunchService` with `install()`, `enable()`, `launch()` and the dry run.
- Every refusal: `superadmin`, `enabled`, `armed`, `seed_blocked`, `not_empty`, `invalid_ladder`,
  `not_gapless`, `legacy_gate`.
- `bin/general_harvest_launch.php` (+ `.cmd`): `--dry-run`, `--json`, `--quiet`, `--help`; exit 0/1/2.
- `GeneralHarvestLaunchTest` — 12 harness cases covering the P26F and P26F-A matrix (several cases
  combine task labels T1/T5, T2/T3, T11/T12 and the card cases): the launch, the dry-run equality,
  every refusal, admin vs superadmin, pause/resume, rollback, post-launch catch-up and the
  install/re-run.

`6210dcb` adds:

- The admin card's one transaction (or savepoint) around the launch and the switch; a refusal leaves
  `general_harvest_enabled = 0` and the board untouched.
- The D-26-1 gate: an `admin` cannot arm an unarmed board; a superadmin can.
- The installer step after `install.sql`: a fresh schema ends **seeded, armed at `N₀ = 0`, stream
  off**, with `ladder_hash` set and only the `harvest.seed` + `general_harvest.arm` (`via = install`,
  `n = 0`, `rows = 0`) audit pair.
- `bin/db_install.php` and `public/install.php` report the armed-at-zero result.

**As built (F-C):** a fresh install arms at `N₀ = 0` and leaves the stream off; a board that is still
unarmed — an upgrade, a restore, a reset — is armed by its **first enable**, which runs seed (if
needed) → arm → enable in one transaction, the switch last. A board that is already armed never
re-arms; the switch is a plain pause/resume.

### 4.7 26G — DOC-01: the queue is permanent, and the reset order

**Commits:** `dc83c20` (ordering first), `d338118` (FK + migration 030) · **Tag:**
`p26g-board-guard`

- `harvest_queue.fk_hq_user` is now `ON DELETE RESTRICT` in `schema.sql`, `install.sql` and migration
  `030_harvest_queue_restrict.sql`.
- Deleting a queued member is refused by MySQL with **error 1451**; the position, its instant and
  its awards survive. Suspension is the supported path: it blocks sign-in and moves no position.
- The reset (`DatabaseResetService`) and every cleanup script delete the queue and the board
  **before** the member accounts. The code comment names the FK and 030, so the order cannot be
  moved silently.
- Migration 030 is idempotent and guarded by `information_schema`. It uses **two prepared `ALTER`s**
  because MySQL rejects a same-name `DROP FOREIGN KEY` + `ADD CONSTRAINT` in one statement (error
  1826). A second run is a no-op.
- `HarvestQueueGuardTest` pins: the catalog rule is `RESTRICT`, a real delete is refused with 1451,
  the position and instant survive, suspension reconciles, and a reset with a queued member clears
  the queue and the board before the members (P26G-T6/T3).
- `TeamHarvestFoundationTest` P20A-T14 was rewritten from “the delete cascades” to “the delete is
  refused; suspend works”. The 024-only `CASCADE` assertion remains, because 024 itself is
  unchanged.

### 4.8 26H — the release

**Commit:** `42ec994` · **Tag:** `p26h-release`

**Copy**

- `AdminSettingsController` gate hint: a member enters only when they **and** their directs have
  **paid for a package** — a registered account does not count.
- `_general_harvest.php` not-armed state: **Enable the stream** launches the board; the go-live card
  is the manual cut/repair path; the one-time `bin/general_harvest_arm.php` job remains for repairs.
- `_team_harvest.php` not-seeded state names the shared General Harvest launch.
- `_harvest_go_live.php` distinguishes the fresh-install repair path from the post-reset required
  manual cut.
- Member dashboard `_general_harvest.php`: a paid member below the gate now sees a card explaining
  that they and N directs need a paid package, instead of the tile disappearing.
- `admin/members/_heading.php`: **Members are suspended, never deleted** — a Harvest position is
  permanent and the database refuses the delete (DOC-01).

**Documents**

- `docs/general-harvest.md` — as-built status, launch, repair path, FK/reset rule, not-queued copy,
  as-built table.
- `docs/team-harvest.md`, `docs/admin-guide.md`, `docs/cron.md` — activation trigger, shared launch,
  four-state table, no separate arm button.
- `docs/runbook.md` — the launch is the go-live order; the gate audit step; every refusal and fix.
- `docs/deploy.md` — 42 tables, 92 settings, migrations 001–030, the launch and the release history.
- `docs/harvest-go-live-analysis.md` — closure note.
- `system/README.md` — Phase 26 status, `APP_PHASE` 26, the launch/FK paragraph.
- `docs/phase-26-general-harvest-launch.md` — status as-built; §17 pins **26C and 26D in the same
  tag**.
- `docs/phase-log.md` — 26G and 26H rows.

**Release record**

- `APP_PHASE = 26`; `HardeningTest`, `BinaryReleaseTest`, `PackageBinaryReleaseTest` and
  `GeneralHarvestConfigurationTest` follow.
- `GeneralHarvestReleaseTest` — 4/4: the marker and migrations 029/030, the bundle's `activation`
  enum and `RESTRICT`, the runbook's commands and keys, the QA pack's 24 ids/evidence index/sign-off
  row, and the rendered copy.
- `docs/qa/phase-26-general-harvest.md` — **24 checks** in sections A–E (QA26-01…24).
- `docs/qa/evidence/phase-26/README.md` — the evidence index, including honest limits.
- `docs/qa/evidence/phase-26/run-20261203/` — the automated transcripts.
- `docs/qa/evidence/phase-26/run-20261203-qa26/` — the manual run: the screen checks and the
  runbook read.
- `docs/qa/sign-off-sheet.md` — the Phase 26 row, countersigned 2026-12-03.

---

## 5. Verification actually performed

### 5.1 Targeted groups

Each command re-created `ecowealth_sneat_test`; they were not run in parallel.

| Group | Result | Evidence |
|---|---|---|
| `GeneralHarvestGate` | **8 / 8** | `01-tests-harvest-gate.txt` |
| `GeneralHarvestTrigger` | **7 / 7** | `02-tests-trigger.txt` |
| `GeneralHarvestSeed` | **6 / 6** | `03-tests-seed.txt` |
| `GeneralHarvestLaunch` | **12 / 12** | `04-tests-launch.txt` |
| `HarvestQueueGuard` | **2 / 2** | `05-tests-guard.txt` |
| `HarvestQueue` | **32 / 32** | `06-tests-queue.txt` |
| `GeneralHarvestRelease` | **4 / 4** | `13-copy.txt` |
| `GeneralHarvestMemberView` | **21 / 21** | `14-tests-member-view.txt` |
| `GeneralHarvestAdminView` | **19 / 19** | `16a-admin-view.txt` |
| `GeneralHarvestConfiguration` | **41 / 41** | `16b-configuration.txt` |
| `Hardening` | **10 / 10** | `16c-badges-settings.txt` |
| `BinaryRelease` | **14 / 14** | `16c-badges-settings.txt` |
| `PackageBinaryRelease` | **4 / 4** | `16c-badges-settings.txt` |
| `SettingsPage` | **10 / 10** | `16c-badges-settings.txt` |
| `AdminSettingsLive` | **4 / 4** | `16d-settings-live.txt` |
| `MigrationTest` | **29 / 29** | the 26G verification run, including 030 twice and migrated ≡ fresh |
| `Install` | **50 / 52** | `10-install-audit.txt` — only `P19A-T3` / `P20A-T3`, pre-existing |

### 5.2 CLI checks

| Command | Result |
|---|---|
| `php bin/build_install_sql.php --check` | exit 0 |
| `php bin/wallet_reconcile.php` (migration schema) | exit 0 |
| `php bin/general_harvest_catchup.php --doctor` (migration schema) | exit 0 |
| `php bin/harvest_queue_seed.php --rebuild` | 0 drift, 0 missing, 0 legacy |
| `php bin/general_harvest_launch.php --dry-run` | exit 0; `N₀ = 0`, 0 baseline rows, switch off |
| `php bin/harvest_gate_audit.php --help` | exit 0 |

The development copy (`ecowealth_sneat`) was **not** armed or reset. The doctor on that copy exits 1
on `armed` by design; the phase arms scratch schemas only.

### 5.3 Full suite

`php tests/run.php` was stopped after **454 passes** because the reset-heavy groups take hours. The
partial transcript is `12-suite-partial.txt`. Its two failures were:

- `P23D-T6` — known pre-existing.
- `AdminSettingsLive`'s settings feed — caused by the 26H copy edit (the test expected the old
  `bin/general_harvest_arm.php` wording). The copy was corrected, and the group re-ran **4/4** in
  `16d-settings-live.txt`.

This is **not** a completed full-suite claim. The targeted table in
`16-regression-groups.txt` is the verification actually relied on.

---

## 6. Sequence compliance

| Sequence requirement | Status |
|---|---|
| Step 0 audit CLI first, read-only, captured | **Met** — `faa262a` is before 26A; `bin/harvest_gate_audit.php`; evidence in `audit/` |
| Step 1 26A decisions, owner, date, acknowledgements | **Met** — tag `p26a-decisions` |
| Step 2 26B three commits, green, additions only | **Met** — `18d34f5`, `1935796`, `7cef9aa`; tag `p26b-predicate` |
| Rule 2: predicate flip and activation wiring in one commit | **Met** — `962b047` |
| Rule 3: 26F only after 26E | **Met** — `19351f8` → `4860d2b`/`6210dcb` |
| 26C + 26D + 26E in one release | **Met** — contiguous commits, tags on one line of history |
| Step 3 five commits | **Deviation** — delivered as two (`962b047` = 26C+26D, `19351f8` = 26E) plus a log follow-up; recorded in the phase log |
| Step 3 `smoke.ps1` green | **Not met** — blocked at P2-T5 before the Harvest cases; recorded in the phase log |
| Step 4 26F two commits | **Met** — `4860d2b`, `6210dcb`; tag `p26f-launch` |
| Step 4 P26F matrix / fault injection / doctor / wallet | **Met on scratch** — launch tests 12/12; doctor/wallet exit 0 |
| 26G two commits, ordering first, one release | **Met** — `dc83c20` then `d338118`; tag `p26g-board-guard` |
| Step 5 26H copy/spec/QA pack/evidence index/APP_PHASE/test/log | **Met in content** — commit `42ec994`; tag `p26h-release` |
| Step 5 QA by someone who did not write it, on `ecowealth_sneat_qa26` | **Met** — `run-20261203-qa26/`: 42 tables / 92 settings, all 24 checks; sign-off countersigned 2026-12-03 |
| Step 5 runbook read cold | **Met** — `run-20261203-qa26/13-runbook-read.md`; the release test still checks the commands and keys |
| §3 live cutover | **Not performed** — a separate manual business event, correctly not run on the development copy |

---

## 7. Deviations recorded

1. **26C–26E commit count.** The sequence asked for five commits. The work landed as two because the
   predicate flip, the activation wiring and the registration unhook cannot stay green apart in this
   codebase (the fixtures and the tests cross the same files). The release boundary — all three
   together — is intact. The phase log records this as a deviation.
2. **The 26H copy initially removed the repair-path reference** and two settings tests failed; the
   sentence naming `bin/general_harvest_arm.php` as the repair job was restored. This is why the
   final copy says both “the first enable launches” and “the arm job remains for repairs”.
3. **The full suite was not completed.** It was replaced by the targeted groups listed in §5.1 to
   keep verification bounded. This is reported as a limitation, not as a green suite.
4. **The 26H QA pack is authored by the implementer.** The manual run on `ecowealth_sneat_qa26`
   (`run-20261203-qa26/`) closed that gap, and the sign-off was countersigned on 2026-12-03.

---

## 8. Where the exit criteria stand

### 8.1 The independent QA run — closed

The 26H gate in the sequence says:

> the QA pack executed by someone who did not write it, on `ecowealth_sneat_qa26`

The run is in `docs/qa/evidence/phase-26/run-20261203-qa26/`: the schema was created empty, the
bundle installed (42 tables / 92 settings), the seven automated groups were re-run, the three screen
checks were walked, and the runbook read was taken cold. All 24 checks are Pass
(`14-results.md`), and the Phase 26 sign-off row was countersigned on 2026-12-03.

### 8.2 The browser checks — closed

QA26-21, QA26-22 and QA26-23 were walked on the running app against `ecowealth_sneat_qa26`:

- **QA26-21** — the admin General Harvest card's gate hint, the unarmed strip naming the launch, and
  the go-live card distinguishing the fresh-install repair path from the post-reset cut
  (`QA26-21a-admin-card.png`, `QA26-21b-go-live-card.png`).
- **QA26-22** — the member dashboard card for a paid member below the gate
  (`QA26-22-member-below-gate.png`).
- **QA26-23** — the admin member page's “suspended, never deleted” copy and the queue card
  (`QA26-23-*.png`, `QA26-23-queue.txt`).

The copy strings are still asserted by `GeneralHarvestReleaseTest` and the view tests; the screens
are now also recorded, and the pack keeps them marked **manual**.

### 8.3 The smoke run

The sequence's 26C/26D gate requires `powershell -File tests/smoke.ps1` green. The phase log records
that the run aborted at **P2-T5** (a null response) after pre-existing P1/P2 failures, before the
Harvest checks executed. The P20G-T9/T10 Harvest path is covered by
`GeneralHarvestTriggerTest`, but the smoke gate itself remains unmet. No 26H smoke run was performed.

### 8.4 The full suite

The plan's §17 “green suite” line is satisfied only with the known pre-existing failures listed and
unchanged. The run was stopped at 454 passes; the affected groups were rerun, and the only remaining
failure is `P23D-T6`, known pre-existing. This is strong targeted evidence, not a completed run.

---

## 9. Remaining work

The QA run, the screen checks and the sign-off are closed. The smoke run and the optional full
suite still need a run; the live cutover is the owner's separate business event.

### 9.1 Independent QA on `ecowealth_sneat_qa26` — done

The run is in `docs/qa/evidence/phase-26/run-20261203-qa26/`: the empty scratch schema, the bundle
(42 tables / 92 settings, migrations 001–030), the seven automated groups, all 24 checks, and the
transcripts and screenshots. Every check is Pass (`14-results.md`).

### 9.2 The browser checks — done

QA26-21…23 were walked on the running app and signed from the screen, with the screenshots in
`run-20261203-qa26/`:

- **Settings → Commissions → General Harvest bonus**, as superadmin on an unarmed board
  (`QA26-21a-admin-card.png`, `QA26-21b-go-live-card.png`): the gate hint says **paid for a
  package**, a registered account does not count; the strip says **Not armed** and names the first
  enable as the launch; the go-live card says fresh install = repair path, post-reset = required
  manual cut; `N₀`, baseline rows, excluded amount and queue cleanliness are visible before the press.
- **/dashboard** as a paid member below the gate (`QA26-22-member-below-gate.png`): the card
  explains “you and N directs have a package” and that a registered account does not count; no
  position, amount or promise is shown.
- **/admin/members/{id}** for a queued member (`QA26-23-suspend-never-delete.png`):
  **suspended, never deleted** is visible; there is no delete action.

### 9.3 Smoke run

```powershell
cd C:\laragon\www\ecowealth\system
powershell -NoProfile -File tests\smoke.ps1
```

It must reach and pass the Harvest checks (including P20G-T9/T10) and the rest of the 268-check
inventory. The current blocker is the pre-existing P2-T5 failure; it must be diagnosed, not skipped.
Record the full transcript in the Phase 26 evidence folder.

### 9.4 Complete the full suite (recommended)

```powershell
cd C:\laragon\www\ecowealth\system
php tests\run.php
```

Run it to completion once, with no other test group running in parallel (they recreate the same test
schema). Record the counts. The expected known failures are `P19A-T3`, `P20A-T3` and `P23D-T6`; any
other failure is a release blocker.

### 9.5 Tick the sign-off — done

The Phase 26 row is `☑ Yes`, records the 24 / 24 QA pass and both evidence paths, and carries the
lead's countersignature dated 2026-12-03. The run is recorded in `docs/phase-log.md`, and
`GeneralHarvestReleaseTest` was updated in the same change to assert the signed records. The row is
ticked for the QA pack; the smoke gate (§9.3) remains an open limitation, recorded in §8.3.

### 9.6 The live cutover

The sequence's §3 is a separate manual business event, not part of the code release:

1. Back up (`mysqldump --single-transaction`, `config.local.php`, `public/uploads/`).
2. Run the gate audit and read the difference.
3. The owner decides on the reset with the numbers in front of them.
4. Switch the stream off; dry-run the reset; run it with the queue, board and awards included.
5. Seed, check the clean legacy line, then launch.
6. Doctor, reconcile and rebuild: exit 0, 0/0/0.
7. Record the numbers in the phase evidence and the phase log.

Do this only in a maintenance window, only after the sign-off, and never on `ecowealth_sneat` as a
rehearsal.

---

## 10. Operational cautions

- **The development copy is unarmed by design.** `general_harvest_catchup.php --doctor` exits 1 on
  `armed` there; that is not a 26H regression. The phase arms scratch schemas only.
- **Never delete a queued member.** The FK now refuses it (1451). Suspend instead.
- **Never renumber or move a queue row.** Positions are facts; `--rebuild --apply` repairs counters
  and appends missing members, it never reorders.
- **Do not run the launch twice.** The second run refuses `armed` and writes nothing; a re-arm needs
  a business reset, safe only while nothing has been paid.
- **Do not run test groups in parallel.** They recreate `ecowealth_sneat_test` and collide.
- **A released tag is not rewritten.** The launch is a business event; a wrong launch is a reset with
  a finance note, not a tag move.

---

## 11. Evidence and file index

| What | Where |
|---|---|
| Sequence | `docs/phase-26-implementation-sequence.md` |
| Task contract | `docs/phase-26-general-harvest-launch.md` |
| As-built spec | `docs/general-harvest.md` |
| Team Harvest as-built | `docs/team-harvest.md` |
| Runbook | `docs/runbook.md` |
| Deploy guide | `docs/deploy.md` |
| Phase log | `docs/phase-log.md` (26G/26H rows) |
| QA pack | `docs/qa/phase-26-general-harvest.md` |
| Evidence index | `docs/qa/evidence/phase-26/README.md` |
| Automated run | `docs/qa/evidence/phase-26/run-20261203/` |
| Decisions/audit | `docs/qa/evidence/phase-26/decision-26-1.md`, `decision-26-2.md`, `audit/` |
| Sign-off | `docs/qa/sign-off-sheet.md` |
| Launch service | `system/app/Services/GeneralHarvestLaunchService.php` |
| Launch CLI | `system/bin/general_harvest_launch.php` |
| Queue model | `system/app/Models/HarvestQueue.php` |
| Migration 029 | `system/database/migrations/029_general_harvest_activation.sql` |
| Migration 030 | `system/database/migrations/030_harvest_queue_restrict.sql` |
| Guard tests | `system/tests/Cases/HarvestQueueGuardTest.php` |
| Launch tests | `system/tests/Cases/GeneralHarvestLaunchTest.php` |
| Release tests | `system/tests/Cases/GeneralHarvestReleaseTest.php` |

### Commit and tag appendix

```
42ec994  p26h-release        chore(release): mark Phase 26 and record the launch QA pack
d338118  p26g-board-guard    feat(harvest): refuse deleting a queued member and apply migration 030
dc83c20                      fix(harvest): reset and cleanup delete the queue before its members
6210dcb  p26f-launch         feat(settings): launch the Harvest from the admin card and on install
4860d2b                      feat(harvest): add the one-order launch service and its CLI
9ae4dc0                      Record the cutover release and its verification in the phase log
19351f8  p26e-seed           Rebuild the Harvest queue from the activation predicate and gate the arm
962b047  p26c-trigger        Move the Harvest trigger to activation approval and unhook registration
         p26d-unhook
7cef9aa  p26b-predicate      test(harvest): prove the inert 26B predicate and record the audit
1935796                      fix(harvest): pin the gate instant to the first approved purchase
18d34f5                      test(harvest): add the Phase 26B gate fixtures
6d8628d  p26a-decisions      docs(harvest): sign the two Phase 26 go-live decisions
faa262a                      feat(harvest): add the read-only gate audit for Phase 26
```

---

## 12. Final statement

**Implemented in code and tagged as a release — yes.** Every unit from 26A through 26H is on
`feature/package-binary`, tagged, with the affected tests green and the release record written.

**QA accepted:** the pass on `ecowealth_sneat_qa26` (24 / 24) and the countersigned Phase 26
sign-off are recorded. **Not fully satisfied against the sequence's own exit criteria:** the
26C/26D smoke gate is still blocked at the pre-existing P2-T5. The honest status is **release
complete, QA accepted, smoke limitation recorded**.
