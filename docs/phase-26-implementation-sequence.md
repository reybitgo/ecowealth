# EcoWealth — Phase 26: the implementation sequence

**Status:** proposed — the recommended **order** in which to implement
[`phase-26-general-harvest-launch.md`](phase-26-general-harvest-launch.md).
**Date:** 2026-12-02.
**Scope:** this document changes no scope and adds or removes no task. The phase plan remains the
task contract (task IDs, done-when lines, gates, rollbacks); this file fixes the **order of the
work**, the **commit boundaries** and the **release boundaries**, and records the five places where
following the phase plan's §0.2 table literally would put a wrong row or a wrong baseline on a
live board.
**Audience:** the developer, and whoever signs the go-live.
**Related:** [`phase-26-general-harvest-launch.md`](phase-26-general-harvest-launch.md) (the plan),
[`general-harvest.md`](general-harvest.md) (the spec),
[`harvest-go-live-analysis.md`](harvest-go-live-analysis.md),
[`runbook.md`](runbook.md), [`phase-log.md`](phase-log.md).

---

## 0. In one page

### 0.1 The release units

| Unit | Contents | Deploy? | Changes who is queued? | Writes money? | Writes positions? |
|---|---|---|---|---|---|
| **R0** | 26B-T7, the audit CLI, on the `p26b-predicate` branch | no | no | no | no |
| **R1** | 26A — the two decisions and the three acknowledgements (docs) | no | no | no | no |
| **R2** | 26B — the predicate and the audit CLI, inert | yes | no | no | no |
| **R3** | **26C + 26D + 26E in one release** | yes | **yes** (the reversal of D-02) | no | yes (`source = 'activation'`) |
| **R4** | 26F — the launch, per D-26-2 | yes | no | the cut (no wallet movement) | yes (`baseline` rows) |
| **R5** | 26H — copy, screens, docs, QA pack, `APP_PHASE = 26` | yes | no | no | no |
| **26G** | The delete guard — floats, see §1.6 | yes | no | no | no |

R0 is the only unit that never merges on its own; R3 is the only unit that changes the gate.

### 0.2 The dependency graph

```
26B-T7 audit CLI (branch, read-only)
  │  the numbers 26A signs against
  ▼
26A decisions (docs, no deploy)
  ├──────────────────────────────────────────► 26G delete guard
  │                                             (independent; may ship first)
  ▼
26B predicate (inert, deployable)
  ▼
26C + 26D + 26E   — one release
  ▼
26F launch (after D-26-2)
  ▼
26H copy · QA · release
```

### 0.3 The three rules the sequence enforces

1. **Nothing deploys before 26A is signed.** R0 is a branch and writes nothing; R1 is
   documentation. The first deploy is R2, and it is inert.
2. **The predicate flip and the activation wiring are one commit.** A flip without the wiring
   leaves the registration hook as the only trigger, writing positions with registration instants
   that `isQueued()` then blocks forever.
3. **The launch is the last money event, and never before the seed is the new rule.** 26F is after
   26E, always.

---

## 1. Step by step

Commands below are run from `system/`.

### 1.1 Step 0 — the audit CLI (branch, no merge)

**Why first.** D-26-2 (A, B or C) turns on whether the installation already has `N₀ > 0`, and 26A's
third acknowledgement needs the difference between today's queue and the spec's. Both numbers come
from `bin/harvest_gate_audit.php`. The phase plan already allows this — 26A's gate says 26B "may
only *prepare* (read, measure, write the report CLI in a branch)" — it just files the task under 26B.

**Commits:** one. `bin/harvest_gate_audit.php` (+ `.cmd`), read-only, `--json`, `--limit`,
`--summary`, `--help`; exit 0 clean, 1 a difference, 2 environment.

**Done when:** the CLI runs against a development copy and prints, per member, active-buyer status,
active-direct count, the instant, whether queued today, and whether the new rule would queue them.

**Exit gate:** `php bin/harvest_gate_audit.php --json` is stable and sorted; `--help` exits 0; an
unreachable database exits 2. Output captured in `docs/qa/evidence/phase-26/audit/`.

### 1.2 Step 1 — 26A (docs only)

**Commits:** one. §18 of the plan filled with D-26-1, D-26-2, owner, date; the spec's status line,
§5.1/§5.2 and §10 rewritten to the chosen options; the reversals and the reset acknowledged; a 26A
row in `docs/phase-log.md` (decisions only, no code).

Attach the step-0 output as the evidence for D-26-2. Option **C** is the recommendation: it arms a
fresh install at `N₀ = 0` and arms an already-unarmed board at the first enable, so no installation
type is ever left `on + unarmed`.

**Exit gate:** both decisions named, owned and dated; the three acknowledgements recorded; the spec's
status line true. Tag `p26a-decisions`.

### 1.3 Step 2 — 26B (inert, deployable)

Three commits, in this order:

| # | Commit | Why here |
|---|---|---|
| 1 | Fixture helpers + `isActiveBuyer`, `activeDirects` | 26B's own acceptance tests (T10–T15) cannot be written without them; put them here, not in 26C |
| 2 | `qualificationInstant`, `qualifies`, `gateCount` | The instant needs the direct list; the composed predicate needs the instant |
| 3 | The CLI's live wiring, `GeneralHarvestGateTest`, the analysis doc | Last, so the tests run against the finished predicate |

**Exit gate:** `php tests/run.php` green; `php bin/harvest_gate_audit.php` exit 0/1;
`php bin/build_install_sql.php --check` exit 0; `php bin/wallet_reconcile.php` exit 0;
`git diff` shows additions only. Tag `p26b-predicate`.

### 1.4 Step 3 — the cutover release (26C + 26D + 26E)

Five commits, in this order. The suite is green after every one **except** the third, whose
expectations change on purpose.

| # | Phase | Commit | Green because |
|---|---|---|---|
| 1 | 26C | Fixtures and helpers only: `test_active_buyer`, `test_directs`, `test_paid_late`, `test_suspended_buyer`, `test_old_gate_queue`, plus every existing Harvest/Team/Registration test rewired to **paid** activations | A paid direct is still a `role = 'member'` row, so the **old** gate still counts it — the fixtures pass under both rules |
| 2 | 26C | Migration `029_general_harvest_activation.sql` (`'activation'` appended to `harvest_queue.source`, last, in place), `SOURCE_ACTIVATION`, `qualifyOne`, `qualifyMember` | New code, unused by any live path |
| 3 | 26C | **The flip and the wiring, in one commit**: `qualifySponsor` → `qualifyOne`, `TeamHarvestService::onActivated`, `ActivationService::complete()` (after `PackageBinaryService::onActivation`, before `markCommissionProcessed`), `onQueueChanged()` once per appended position, the D-02 reversals rewritten, P26C-T14…T25 added | This is the reversal; tests that pin "a pending/suspended direct counts" are rewritten here, not silently deleted |
| 4 | 26D | Remove the two calls from `RegistrationService::register()` (≈ lines 231/239), update `smoke.ps1`, `README.md`, `docs/team-harvest.md` | 26C's hook already runs inside `complete()`, before the registration hook, so the old call is inert |
| 5 | 26E | `HarvestQueue::seed()`/`rebuild()` over `qualifies()` + `qualificationInstant()`, `legacyRows()`, `bin/harvest_queue_seed.php --legacy`, `plan()`'s `legacy_gate`, `catchup --doctor`, runbook §5.2/§5.3 | Nothing new is read until a seed or an arm runs |

Commit 3 is the one to review hardest: it moves the trigger. Confirm `activateWithCode()` and
`activateWithWallet()` call `complete()` before the registration hook, so a code/e-wallet signup that
qualifies is queued once, by the activation.

**Exit gate:** `php tests/run.php` green; `php bin/build_install_sql.php --check` exit 0;
`php bin/wallet_reconcile.php` exit 0; `php bin/harvest_queue_seed.php --rebuild` reports
**0 drift, 0 missing, 0 legacy** on a fixture seeded by the new rule;
`php bin/general_harvest_catchup.php --doctor` exit 0; `powershell -File tests/smoke.ps1` green;
the registration fixture produces zero `harvest_queue` rows and the activation fixture one per
qualifier. Tags `p26c-trigger`, `p26d-unhook`, `p26e-seed` on one release.

**The window this closes.** If 26C/D deploys in one release and 26E in the next, an installation
that is still unarmed can run the old seed in between. Then 26F arms it, and the arm freezes
registration-order positions and a registration-instant baseline as history — money the owner never
agreed to. Shipping all three together, or freezing go-live until 26E is deployed, is the only safe
choice.

### 1.5 Step 4 — 26F (the launch)

**Depends on:** R3 deployed, 26E live, D-26-2 read from R1.

Two commits:

1. `GeneralHarvestLaunchService` + `launch()`/`install()`/`enable()`, every refusal, the dry run,
   and `bin/general_harvest_launch.php`. All three variants share this.
2. The variant wiring: F-A/F-C's toggle transaction in `AdminSettingsController::save()` (with
   D-26-1's gate and the card's numbers read from the dry run), and — for F-B/F-C — the
   `DatabaseInstaller` step after `install.sql`.

**Exit gate:** P26F-T1…T14 green on a scratch schema; fault injection at each step leaves
`enabled = 0`, zero `baseline` rows and no `general_harvest.arm` audit; the card's `N₀`/rows/excluded
equal the dry run; `catchup --doctor` and `wallet_reconcile` exit 0 before and after. Tag
`p26f-launch`.

### 1.6 Step 5 — 26H, and where 26G goes

**26H:** copy (`AdminSettingsController` line 524, `_general_harvest.php` line 164,
`_harvest_go_live.php`, the member card), the spec as an as-built record, the QA pack, the evidence
index, `APP_PHASE = 26`, `GeneralHarvestReleaseTest`, the phase log. The copy depends on which
26F variant shipped, so it cannot be written before R4.

**26G** has no dependency on 26A–26F: it is a foreign key and a reset order. It fixes DOC-01 on
today's board, so it may ship **first** — or anywhere up to R5, as long as it lands **before** any
reset that deletes members, which includes the cutover's own step 5. Its two commits must be in one
release: the reset ordering and every cleanup script first, then
`030_harvest_queue_restrict.sql`. The other order breaks `bin/db_reset.php` the moment the FK exists.

**Exit gate for 26H:** the checks of the plan's §12 green; the QA pack executed by someone who did
not write it, on `ecowealth_sneat_qa26`; the runbook read cold. Tag `p26h-release`.

---

## 2. The five corrections to the plan's §0.2 table

| # | The plan's table implies | The sequence does | Why |
|---|---|---|---|
| 1 | 26A, then 26B | 26B's **audit CLI** first, on a branch | 26A needs the counts to choose D-26-2 (A vs B) — and to record "who would queue under the new rule but is not queued" |
| 2 | Fixtures in 26C | The new helpers in **26B**, the rewiring of existing tests in 26C | 26B-T10…T15 cannot be written without `test_active_buyer` |
| 3 | 26C as one step | Fixtures → migration → **flip + wiring in one commit** | §5.1's "the overlap is safe" holds only while *both* hooks use the new predicate; a flip first writes rows the activation hook then cannot correct |
| 4 | 26C+D, then 26E | 26C + 26D + **26E in one release** | an old-rule seed in the gap, followed by an arm, freezes the wrong baseline |
| 5 | 26G after 26D | 26G independent, possibly **first** | nothing in it reads the queue predicate, it fixes a live defect, and it protects the cutover's reset |

---

## 3. The live cutover, after R4

The code sequence ends at R5. A running installation is a separate, manual event, in a maintenance
window, and only after `p26f-launch` is deployed:

1. `mysqldump --single-transaction`, `config.local.php`, `public/uploads/`.
2. `php bin/harvest_gate_audit.php` — the difference, before anything moves.
3. The owner decides on the reset, with the numbers in front of them.
4. `general_harvest_enabled = 0`.
5. `php bin/db_reset.php --dry-run`, then the reset with the queue, board and awards included — or
   the runbook's truncate + board `NULL` if the reset is too broad for a live shop.
6. `php bin/harvest_queue_seed.php --dry-run`, then the seed; the report must show a **clean legacy
   line**.
7. The launch: through the card under F-A/F-C, or `bin/general_harvest_launch.php` under F-B/F-C.
8. `php bin/general_harvest_catchup.php --doctor`, `php bin/wallet_reconcile.php`,
   `php bin/harvest_queue_seed.php --rebuild` — exit 0, 0/0/0.
9. The numbers recorded in `docs/qa/evidence/phase-26/` and in the phase log.

**The one signature before step 7:** everything complete at the arm is `baseline` and is never paid.
If the business wants those members paid, the launch must happen where `N₀ = 0` — which is what
D-26-2 exists to decide.

---

## 4. Never

| Never | Because |
|---|---|
| Deploy 26D without 26C | no positions are ever written again |
| Flip `qualifySponsor` to the new predicate before `complete()` calls it | registration writes instants the activation hook can no longer correct |
| Arm a board before 26E is deployed | an old-rule queue becomes a frozen baseline |
| Seed with 26C deployed and 26E not | the seed and the live path disagree about the same member |
| Edit the spec's §5.1 to match the old code | it reverses D-02 by accident instead of by decision |
| Renumber, move or rewrite a `harvest_queue` row | every threshold after it moves |
| Arm, reset or re-seed a production board outside a window, without a backup | the cut permanently excludes money |
| Roll a released tag back | a released tag is not rewritten; a wrong launch is a business reset with a finance note |
