# EcoWealth — Phase 26 implementation plan: the General Harvest gate, the activation trigger and the launch

**Status:** plan — **26A signed 2026-12-02** (D-26-1 = A, D-26-2 = C; §18). **26B complete** (the predicate and the audit CLI, inert; tag `p26b-predicate`). **26C–26E complete** (the cutover release: activation trigger, registration unhook, seed/rebuild over the predicate and the legacy gate; tags `p26c-trigger`, `p26d-unhook`, `p26e-seed`). **26F complete** (the launch: install arms a fresh board at `N₀ = 0` off, the first enable arms an unarmed board seed → arm → switch in one transaction, and `bin/general_harvest_launch.php`; tag `p26f-launch`). **26G complete** (DOC-01: migration `030` makes the queue's member FK `ON DELETE RESTRICT`; the reset and every cleanup delete the queue before the members, and a queued member is suspended, never deleted; tag `p26g-board-guard`). **26H complete** (the release: copy, as-built docs, QA pack, evidence, `APP_PHASE = 26`; tag `p26h-release`).
The first release after 26A is R2 (26B, inert); the release order is
[`phase-26-implementation-sequence.md`](phase-26-implementation-sequence.md).
**Date:** 2026-12-02.
**Audience:** the product owner (26A), the developer (26B–26G), QA (26H) and whoever signs the
go-live.
**Scope:** implement [`general-harvest.md`](general-harvest.md) — the entry gate, the trigger, the
qualification instant, the ordering, the launch and the copy — **and** the proposed *seed → arm →
enable in one transaction* (§8 below), which is conditional on 26A.
**Out of scope:** the Team Harvest **pool** mechanics (only its entry gate changes, because the gate
is shared — §1a of the spec), Royalty, the product/package binary streams, the wallet, the monthly
closes and any new page. No position is ever renumbered, here or later.
**Related:** [`general-harvest.md`](general-harvest.md) (the specification),
[`harvest-go-live-analysis.md`](harvest-go-live-analysis.md) (why seeding and arming exist),
[`runbook.md`](runbook.md) §"General Harvest go-live order" and §"award and reconcile drill",
[`team-harvest.md`](team-harvest.md) (the shared gate), [`qa/phase-21-general-harvest.md`](qa/phase-21-general-harvest.md)
(the P21 contract this plan amends), [`qa/phase-24-document-issues.md`](qa/phase-24-document-issues.md)
(DOC-01, the member-deletion failure), [`qa/phase-25-product-commissions.md`](qa/phase-25-product-commissions.md)
(the last numbered phase).

---

## 0. The plan in one page

### 0.1 Two tracks

| Track | What it is | Decided by | Starts at |
|---|---|---|---|
| **A — the specification** | The `harvest_queue` gate changes from *any direct member account that registered* to *an active buyer with three direct active buyers*; the trigger moves from registration completion to activation approval; `qualified_at` becomes the last required activation; the sponsor is inserted before the buyer; the seed and rebuild reconstruct with the same rules | already agreed (spec §1a, 2026-12-01) — the implementation only needs 26A-3 acknowledged | 26B |
| **B — the launch** | "Enabling" means **seed → arm → enable in one transaction**, so the board is never `on + unarmed` and never armed by accident | **D-26-2** (26A) | 26F, never before 26E |

### 0.2 The phases

| Phase | Name | Depends on | Writes money? | Writes positions? | Gate tag |
|---|---|---|---|---|---|
| **26A** | The two product decisions | — | no | no | `p26a-decisions` |
| **26B** | The predicate (active buyer, active directs, the instant) | 26A | no | no | `p26b-predicate` |
| **26C** | The trigger: activation approval, buyer + sponsor, ancestor first | 26B | no | **yes** (`source = 'activation'`) | `p26c-trigger` |
| **26D** | Remove the registration hook; settlement follows the new append | 26C | no | yes (writes stop) | `p26d-unhook` |
| **26E** | Seed, rebuild and the legacy-gate detector | 26C, 26D | no | yes (repair only) | `p26e-seed` |
| **26F** | The launch — seed → arm → enable, or install-time launch | 26D, 26E, **D-26-2** | **yes** (the cut) | yes (baseline rows) | `p26f-launch` |
| **26G** | The board can never lose a member (DOC-01) | 26D | no | no | `p26g-board-guard` |
| **26H** | Copy, screens, docs, QA pack, phase log, release | all | no | no | `p26h-release` |

### 0.3 The three hard rules

1. **26A first.** D-26-1 and D-26-2 are named, owned and dated before 26B starts. A phase that
   "needs" the answer to a decision stops and returns to 26A; it never guesses.
2. **26C and 26D ship together** (one tag, one deploy), because a deploy that removes the old hook
   without the new one stops every future position, and a deploy that adds the new one without the old
   is harmless but confusing. 26C alone is inert (see 26C §"why the overlap is safe"), so the pair may
   be one commit or two commits in one release — never two releases.
3. **26F is last, and after 26E.** Arming before the queue is clean bakes the wrong baseline into a
   board that cannot be un-armed without a reset.

---

## 1. Today's code, measured

Every row below was read from the current build (2026-12-02), not from the plan.

### 1.1 The gap table

| # | Spec (`general-harvest.md`) | Code today | Gap |
|---|---|---|---|
| 1 | **Trigger**: successful activation approval (§2.1) | `RegistrationService::register()` — `TeamHarvestService::onQualified($sponsorId)` (≈ line 231) and `GeneralHarvestService::onQueueChanged()` (≈ line 239), both inside the registration transaction | The trigger is registration completion |
| 2 | **Gate**: active buyer + 3 direct active buyers (§3.1) | `HarvestQueue::qualifySponsor()` (line 574) checks `role = 'member'`, `isQueued()`, and `count(directRows()) >= TeamHarvestLevel::qualifyDirects()` | No package/activation test anywhere on the queue |
| 3 | **The buyer may qualify themselves** (§3.2 step 1) | The hook only ever checks the **sponsor** | Absent |
| 4 | **Directs** are active buyers | `directRows()` (line 1287): `WHERE sponsor_id = ? AND role = 'member' ORDER BY created_at, id` | Counts free standard and pending accounts |
| 5 | **`qualified_at`** = the last required activation (§3.3) | `$qualifiedAt = $directs[$gate - 1]['created_at']` | Records a registration date |
| 6 | **Ordering**: qualification order, append-only, **ancestor first** (§3.3) | One qualification per event; no ordering rule to apply | Absent (nothing wrong, nothing right) |
| 7 | **Settlement** follows the append (§4.4) | `onQueueChanged()` → `settle(1)`, called from registration | Called once per registration, not per appended position |
| 8 | **Launch** is one event, seed + arm (§1.2, §5.1) | Manual: `bin/harvest_queue_seed.php`, then `bin/general_harvest_arm.php`, then the switch. Card: superadmin-only `POST /admin/settings/harvest` | No automated launch, no single transaction |
| 9 | **Member deletion never breaks the board** (§7.3, DOC-01) | `harvest_queue.user_id` FK is `ON DELETE CASCADE` (`024_team_harvest.sql` line 66) | A deleted member silently deletes their position |
| 10 | **Old-rule queue must be reset** (§5.3) | Nothing detects it | An arm can freeze the wrong history as baseline |
| 11 | Copy says "direct **active buyers**" (§10) | `AdminSettingsController` line 524 and the card copy say "direct **member accounts** have registered"; `_general_harvest.php` line 164 says "run `bin/general_harvest_arm.php` before enabling" | Wrong or stale wording in three places |
| 12 | `harvest_queue.source` (§13.2) | ENUM `('registration','seed','repair')` | No value for "queued by an activation" |

### 1.2 The trigger, exactly

`RegistrationService::register()` runs, inside **one** transaction: the new `users` row, the binary
placement, `activateWithCode()` / `activateWithWallet()` (immediate activation, in the same request),
then Phase 20's `TeamHarvestService::onQualified($sponsor)` — §1.1 of the code comment — then Phase
21D's `(new GeneralHarvestService($this->pdo))->onQueueChanged()`, then the audit and the live touches.

Consequences that the spec changes:

- a member who registers **free** and later pays is never seen by the hook;
- a member's sponsor is checked **once**, at the moment the member registers — so a sponsor whose
  third direct pays a month after registering is never checked again;
- the row's `qualified_at` and its position order are registration facts.

**One path already does the right thing:** code and e-wallet registrations complete the activation
inside the same request (`activateWithCode`/`activateWithWallet`), so an activation hook on
`ActivationService::complete()` fires for them too. 26C only needs to confirm that those two helpers
call `complete()` (26C-T1) and nobody writes `activations.status = 'approved'` around it.

### 1.3 The gate, exactly

`HarvestQueue::qualifySponsor()`:

1. `null` when `!seeded()` (§14.3 Rule 2) — kept;
2. `SELECT id, role FROM users ... FOR UPDATE` on the **sponsor**, refuse when `role <> 'member'`
   (Rule 4) — kept;
3. `null` when already queued (Rule 8) — kept;
4. `count(directRows($sponsor)) < TeamHarvestLevel::qualifyDirects()` → `null`;
5. `$qualifiedAt = $directs[$gate - 1]['created_at']`;
6. `insert(..., SOURCE_REGISTRATION)` + `incrementAncestors()`;
7. `uq_queue_user` loser returns `null`; any other failure propagates.

It never reads `package_id`, `activated_at`, `member_status` or `activations`. **The sponsor's own
buyer status is not checked either** — a member with three direct *accounts* is queued today, paying or
not.

### 1.4 The instant and the ordering

`qualified_at` is a registration timestamp. Positions are `id` (auto-increment, append-only, D-03) and
`teammates`/`baseline_n` are counters (20C). The queue prints in `id` order, which today equals
registration order. After 26C the append happens at the activation, so `id` order = activation order,
which is the qualification order — no renumbering is needed, and none is allowed.

### 1.5 The launch

Today: `general_harvest_enabled = '0'`, `general_harvest_board` unarmed and unseeded on every install
(`install.sql`, migration 025). The operator runs the seed, then the arm (CLI or the superadmin card,
typed `SEED`/`ARM` + a queue fingerprint), then flips the switch on the Commissions card. The arm
refuses `enabled`, `armed`, `unseeded`, `invalid_ladder`, `not_gapless`, and holds
`GET_LOCK('general_harvest_arm')`. The switch's save validates the ladder when it is turned on
(`GeneralHarvestLevel::validate(..., enabled)`), so an unpriced level cannot be switched on.

The two cards are deliberately different: `POST /admin/settings` is `admin`, the go-live card is
`superadmin`. The arm is the irreversible money cut, and the switch is the money switch.

### 1.6 What is already built — do not rebuild

| Built | Where | Phase |
|---|---|---|
| The 3-ary staircase, `paid()`, `threshold()`, `boardTotal()` | `GeneralHarvestLevel` | 21A |
| The board singleton, `N`, gapless check | `GeneralHarvestBoard` | 21A |
| `arm()` (dry run, lock, baseline rows, board, audit, `ladder_hash`) | `GeneralHarvestService` | 21C |
| `settle()`, `settleAll()`, `onQueueChanged()`, `statusFor()`, `openLiability()`, `reconcile()`, `doctor()` | `GeneralHarvestService` | 21D |
| `bin/general_harvest_arm.php`, `bin/general_harvest_catchup.php`, the card, the member card, the admin ledger and report, the CSVs | 21B–21F | done |
| The Settings → **Harvest go-live** card with typed phrase + fingerprint | `AdminSettingsController::harvest()` | 20C/21C |
| `HarvestQueue` seed, rebuild, ancestors, counters, `verify()` | `HarvestQueue`, `bin/harvest_queue_seed.php` | 20C |
| Every wallet/ledger reconcile that reads Harvest money | `bin/wallet_reconcile.php` | 20D/21D |

The work below **uses** these; it never duplicates one.

### 1.7 What the current docs already assert, so tests must change

The shared gate change **reverses** the documented D-02 ("a pending, inactive or suspended direct
counts exactly like an active one") and the tests that pin it — at least `HarvestQueueTest`'s
"suspended and pending directs count" case. This is a **deliberate reversal**, recorded at 26A, not a
regression: the spec's §2.2 ("a paid direct still counts … even if later suspended") keeps the *count*
of an already-paid direct, but a free or pending direct does not count at all. Every test that
contradicts the spec is listed in 26C-T12 and rewritten, never deleted silently.

---

## 2. Phase 26A — the two product decisions (documentation only)

**Goal.** Two decisions, named, owned and dated, so that 26F has an answer and 26C does not have to
pretend the gate is a technical choice.

**Ships:** documentation only. No code, no schema, no route, no view, no test.

### 2.1 D-26-1 — who may arm the board

Arming is irreversible: it records `N₀` and one `baseline` row per already-complete block, and those
rows are **never paid** (spec §4.5, D-06). Only a business reset can un-arm. Today it is
superadmin-only, from a card that shows the numbers and takes a typed phrase.

| Option | Who | Consequence |
|---|---|---|
| **A (recommended)** | **Superadmin only.** The toggle stays visible to every `admin`, but saving `general_harvest_enabled = 0 → 1` on an **unarmed** board requires `is_superadmin()` | Preserves today's split: an `admin` configures the ladder and the depth; only a superadmin performs the cut. The card disables the toggle for an admin and links the go-live card, with the reason |
| **B** | Any `admin`, with a typed phrase (`LAUNCH`) and the launch numbers shown before the press | Convenient, weaker control: a settings editor can permanently exclude money |
| **C** | Any `admin`, no phrase | Rejected: an accidental tick permanently records (and excludes) the network's history |

**Decide:** name, date, signature. Record it in §18.

**Signed 2026-12-02: option A**, product owner (`reybitgo`) — §18.

### 2.2 D-26-2 — what the cut excludes, and when the launch happens

The spec's §5.1 arms at install (`N₀ = 0`, nothing excluded) and leaves the **enable** as the human
money decision. The proposal arms when the operator **enables** — the cut then excludes every block
completed before the click. Both are coherent; they pay different members.

| Option | When the arm happens | `N₀` | What is excluded | Best for |
|---|---|---|---|---|
| **A** | On the toggle's `0 → 1`, in the same transaction (seed → arm → enable) | every qualified member at the click | every block completed before the click — recorded, never paid | an **existing** installation whose operator is present exactly then, and which may never have launched |
| **B** (spec §5.1) | At install/upgrade, stream stays **off** | `0` | nothing, ever; the first enable pays every block completed while off, via the catch-up | a **fresh** install, where `N₀ = 0` is trivial |
| **C (recommended when both are true)** | Install arms (`N₀ = 0`); **if** the board is still unarmed (an upgrade, a restore, a reset), the first enable arms in the same transaction | `0` at install; the click's `N` otherwise | nothing on a fresh install; the pre-click blocks on an upgraded one | both, without ever leaving `on + unarmed` |

Under **A** and **C**, the answer to "can seed and arm run when General Harvest is enabled?" is **yes,
in this order, in one transaction**, and the switch is the *last* write. Under **B** it is **no** — the
enable stays a plain write and the launch is an install step.

**Decide:** name, date, signature, and the paragraph that replaces §5.1/§5.2 of the spec. Record it in §18.

**Signed 2026-12-02: option C**, product owner (`reybitgo`) — §18 and §18.1; the spec's §5.1/§5.2
were rewritten the same day.

### 2.3 Acknowledged at 26A, not decided (spec §1a)

- The gate is **shared** with Team Harvest. Changing it changes when Team Harvest pays too. The spec
  already says so; 26A records the owner's acknowledgement so 26C is not a surprise.
- The gate's change **reverses D-02** and the tests that pin it (§1.7). Recorded, listed, rewritten.
- The old-rule queue is **not patchable** and must be reset and rebuilt (spec §5.3). 26A records the
  acceptance of a maintenance window and a destructive reset of Harvest history.

### 2.4 What 26A writes

| File | Change |
|---|---|
| this plan | §18 filled: D-26-1 and D-26-2 with option, owner, date |
| [`general-harvest.md`](general-harvest.md) | the header status line, §5.1/§5.2 and §10 updated to the chosen option; "not yet committed" removed for the chosen target |
| `docs/phase-log.md` | a 26A row: decisions only, no code |

**Gate.** Both decisions named and signed; the three acknowledgements recorded; the spec's status line
true. Until then, 26B may only *prepare* (read, measure, write the report CLI in a branch), and nothing
may merge.

---

## 3. The target flow

### 3.1 The flow after 26D

```
activity                          Harvest
────────────────────────────────  ────────────────────────────────────────────────
install / upgrade                 board unarmed, stream off, queue unseeded
                                  └─ 26F: launch (seed + arm) — option B/C, or not at all
operator enables the stream       settings.general_harvest_enabled = 1
                                  └─ 26F: if still unarmed, launch here (option A/C)

registration (free/pending)       nothing — no queue row, no settlement
activation approved               ActivationService::complete()
  users.package_id, activated_at  ─┐
  status = approved               │
                                  ├─ 1. CommissionService (existing)
                                  ├─ 2. PackageBinaryService (existing)
                                  ├─ 3. Harvest: sponsor, then buyer
                                  │     sponsor qualifies?  (active buyer + 3 active directs)
                                  │     buyer qualifies?    (active buyer + 3 active directs)
                                  │     ancestor first, append-only, one row each
                                  │     each appended position settles inline (stream on + armed)
                                  ├─ 4. markCommissionProcessed
                                  └─ 5. audit + live touches
```

### 3.2 Rules R1–R10 (the implementation's acceptance statements)

| Rule | Statement |
|---|---|
| **R1** | One queue row per member, ever (`uq_queue_user`), appended, never renumbered. |
| **R2** | The gate is `role = 'member'` **and** paid (`activated_at` + an approved activation) **and** ≥ `TeamHarvestLevel::qualifyDirects()` permanently-paid direct active buyers. |
| **R3** | Only a **successful activation approval** evaluates the gate: the buyer and the buyer's sponsor, ancestors first on a tie. A registration, an upgrade, a suspension, a rejection or a cancellation queues nobody. |
| **R4** | `qualified_at` is the **later** of the member's own activation and the third active direct's activation. A late qualifier appends at the back. |
| **R5** | A paid direct is permanent: a later suspension never removes it from the count and never removes a position. |
| **R6** | Staff, the company account and the admin are never queued, never counted, and never paid. |
| **R7** | The append and its settlement are one transaction: a money failure rolls the whole activation back; a structural anomaly is recorded, writes no money and blocks settlement until the doctor is green. |
| **R8** | The seed and the rebuild reconstruct with **exactly** R2 and R4 (same predicate, same instant), or the live path and a reconstructed row can disagree. |
| **R9** | The launch is one event: seed + arm, `N₀` recorded, the ladder frozen, everything complete before it recorded as `baseline` and never paid. |
| **R10** | A queue row can never be deleted with its member: the database refuses (26G). A qualified member is suspended, never deleted. |

### 3.3 What a member and an operator see

- **Member**: the card's position and levels (built, unchanged). New: the card says *why* they are not
  queued ("you need three direct active buyers" / "your package must be paid") — the spec's §6.1, a
  copy change only, 26H.
- **Operator**: the settings card, the go-live card and the ledger (built). New: the launch numbers in
  front of the enable (26F), the legacy-gate refusal (26E), and the copy that names active buyers
  (26H).

---

## 4. Phase 26B — the predicate (no behaviour change)

**Goal.** One canonical definition of "active buyer", "active direct" and "the qualification instant",
used by every later reader, with no hook wired yet. This is where the *measurement* of the change
lives, so 26A can be decided on numbers, not intuition.

**Depends on:** 26A (the decisions may be open; the predicate is read-only and inert).

**Ships:** no behaviour change — new functions only, all unused by any live path.

### 4.1 Tasks

| ID | Task | Done when |
|---|---|---|
| **P26B-T1** | Add `HarvestQueue::isActiveBuyer(int $userId): bool` — `role = 'member'`, `users.activated_at IS NOT NULL`, and an **approved** activation exists that carries a package | The method exists, is used by nothing yet, and its SQL is pinned in one place |
| **P26B-T2** | Reconcile the two proofs: run a one-off query proving `activated_at IS NOT NULL AND package_id IS NOT NULL AND EXISTS(approved activation)` is true for the same set as today's evidence, on a copy of the development data | The query's result is recorded in the phase evidence; any disagreement is resolved in favour of the approved-activation proof (spec §2) |
| **P26B-T3** | Prove a suspension keeps the proof: read the suspend path and add a test that a suspended, previously-paid member still answers `isActiveBuyer() = true` | Test green; if suspension clears `package_id`, the plan adds a `harvest_buyers` proof column or an `activations` join — say which in the phase log |
| **P26B-T4** | Add `HarvestQueue::activeDirects(int $userId): array` — `sponsor_id = ?`, `role = 'member'`, permanent proof, `ORDER BY activated_at, id`; the *count* and the list | Method exists; `directRows()` stays untouched for compatibility |
| **P26B-T5** | Add `HarvestQueue::qualificationInstant(int $userId): ?string` — the later of `users.activated_at` and the gate-th active direct's `activated_at`; `null` when they do not qualify | Method exists; pure read |
| **P26B-T6** | Add `HarvestQueue::qualifies(int $userId): bool` and `gateCount(): int` (the latter reads `TeamHarvestLevel::qualifyDirects()`) | Method exists; the gate is read in one place |
| **P26B-T7** | Add `bin/harvest_gate_audit.php` (new, **read-only**) — per member: is an active buyer, count of active directs, the instant, whether queued, and whether the **new** rule would queue them; flags `--json`, `--limit`, `--summary`, `--help`; exit 0 clean, 1 a difference, 2 environment | The CLI prints the difference between today's queue and the spec's, with counts, and writes nothing |
| **P26B-T8** | Document the audit's output in [`harvest-go-live-analysis.md`](harvest-go-live-analysis.md) and in 26A's evidence | The decision can be made from the printed counts |
| **P26B-T9** | Do **not** touch `qualifySponsor()`, `directRows()`, the seed or the rebuild in this phase | `git diff` shows additions only |

### 4.2 Acceptance tests

| ID | Assertion |
|---|---|
| P26B-T10 | A free `standard` account is not an active buyer; a pending one is not; an approved code/e-wallet/manual activation is |
| P26B-T11 | A suspended, previously-paid member is still an active buyer and still counts as a direct |
| P26B-T12 | A staff direct and the company account count for nothing |
| P26B-T13 | Three active directs qualify; two do not; three plus one does not queue a fourth row |
| P26B-T14 | `qualificationInstant()` is the **later** of the two activations, in both orders |
| P26B-T15 | An upgrade by an already-active member changes no count, no instant and no row |
| P26B-T16 | `bin/harvest_gate_audit.php --json` is stable, sorted and complete; `--help` exits 0; an unreachable database exits 2 |
| P26B-T17 | The phase adds no route, no view and no schema (`MigrationTest` unchanged) |

### 4.3 Gate

- `php tests/run.php` — every pre-existing case green; the new P26B cases green.
- `php bin/harvest_gate_audit.php` — exit 0 or 1 on the development copy, output captured in
  `docs/qa/evidence/phase-26/`.
- `php bin/build_install_sql.php --check` — exit 0 (no bundle change).
- `php bin/wallet_reconcile.php` — exit 0.

### 4.4 Rollback

Delete the new methods and the CLI. Nothing reads them.

---

## 5. Phase 26C — the trigger: activation approval

**Goal.** Move the qualification event to `ActivationService::complete()`: the buyer and their sponsor
are evaluated, ancestor first, with the spec's `qualified_at`, and each appended position settles
inline. The registration path still calls its hook until 26D — and is inert under the new gate, so the
overlap is safe.

**Depends on:** 26B.

**Ships:** new queue rows with `source = 'activation'`; no money change; no launch change.

### 5.1 Why the overlap with registration is safe

Under 26C the new predicate is used **by both** hooks (`qualifySponsor()` is re-expressed over
`activeDirects()`). At the moment `RegistrationService` runs its old call:

- a member registered free, pending or paid-in-the-same-request; if the activation was completed in the
  request, the **activation hook has already queued** whoever qualifies — the old call then sees
  "already queued" and does nothing;
- if the activation was not completed, the new member is not an active buyer, so it is **not** counted
  in the sponsor's directs — the old call cannot qualify the sponsor, because the *spec's* gate needs
  an active buyer who is not there yet.

So after 26C the registration hook queues nobody that the activation hook has not already queued, and
26D removes dead code.

### 5.2 Tasks

| ID | Task | Done when |
|---|---|---|
| **P26C-T1** | Prove every activation approval funnels through `ActivationService::complete()` — code, e-wallet (`activateWithCode`/`activateWithWallet`), manual GCash/Maya/bank (admin approval), later activation. Any path that writes `status = 'approved'` around `complete()` is either fixed or documented | A test activates by each of the four routes and asserts exactly **one** queue row appears, at approval, not at registration |
| **P26C-T2** | Migration `029_general_harvest_activation.sql` (new): append `'activation'` to `harvest_queue.source` (last, in place); **no** other change | `MigrationTest` green; an old row keeps its value; a new value is accepted; an unknown value is still refused |
| **P26C-T3** | `HarvestQueue::SOURCE_ACTIVATION = 'activation'`, added to `SOURCES` | The constant is used by the new insert only |
| **P26C-T4** | `qualifyOne(int $userId): ?int` — one member: seeded, role, not queued, `qualifies()`, instant, insert (`source = 'activation'`), ancestors, `uq_queue_user` loser returns `null` | One implementation; both callers below use it |
| **P26C-T5** | `qualifySponsor(int $sponsorId)` delegates to `qualifyOne()`; **signature and returns unchanged** (Team Harvest and the tests call it) | `TeamHarvestEngineTest`, `HarvestQueueTest` compile and pass |
| **P26C-T6** | `qualifyMember(int $userId)` — the buyer's own qualification, same body | Same |
| **P26C-T7** | `TeamHarvestService::onActivated(int $userId): array` — resolves the buyer's sponsor, runs `qualifyOne($sponsor)` **first**, then `qualifyOne($userId)`, returns both results and the appended positions | With two qualifiers in one event, the sponsor's position is lower than the buyer's |
| **P26C-T8** | `GeneralHarvestService::onQueueChanged()` — one call per appended position, inside the same transaction (spec §4.4) | `settled_n == N` at the end of the activation's transaction when the stream is on and the board armed; the second call is a no-op |
| **P26C-T9** | Wire `ActivationService::complete()`: after `PackageBinaryService::onActivation()`, before `markCommissionProcessed` — `(new TeamHarvestService($this->pdo))->onActivated($userId)`, then `onQueueChanged()` per appended position | The lock order is documented as activation → member → commissions → binary → harvest(sponsor) and holds in every path |
| **P26C-T10** | No new row for an upgrade, a rejection, a cancellation, a suspension, or a second activation of an active member | Each of the five is a test |
| **P26C-T11** | The fixture layer: `system/tests/fixtures/harvest_money.php` and the queue tests gain a helper that creates **paid activations** (`test_active_buyer($sponsor, $package)`), because a registered account no longer queues anybody | Every Harvest test fixture uses the helper; no fixture fakes a queue row |
| **P26C-T12** | The deliberate reversals: `HarvestQueueTest` "suspended and pending directs count" (D-02) is rewritten to "a paid direct still counts; a suspended *unpaid* direct does not"; any Team Harvest test that asserts registration-only qualification is rewritten. Each rewrite is listed in the phase log as a reversal of D-02, not a fix | The list is exhaustive (`grep` for the old gate's assertions) and every entry has the spec's citation |
| **P26C-T13** | `README.md` §"The registration hook" is rewritten for activation qualification | The README describes the code |

### 5.3 The tests that must be new

| ID | Assertion |
|---|---|
| P26C-T14 | A free registration queues nobody, however many directs the sponsor holds |
| P26C-T15 | A member with three active directs who **themselves** buy is queued at their own activation |
| P26C-T16 | A sponsor whose **third** direct buys is queued at that direct's approval, not at registration |
| P26C-T17 | `qualified_at` = the later activation, in both orders (the buyer paid first / the third direct paid first) |
| P26C-T18 | Both qualify on one event → sponsor first, buyer second, contiguous positions; the sponsor's matrix counts the buyer |
| P26C-T19 | A manual GCash approval queues at approval; a proof submission queues nobody |
| P26C-T20 | A suspended member's **new** activation is refused and queues nobody; their existing purchase still counts for their sponsor |
| P26C-T21 | Two concurrent activations under one sponsor: one row, no deadlock, no double increment (a real `GET_LOCK`-free concurrency test in the harness, as `P20C-T2` does) |
| P26C-T22 | A structural anomaly during settlement (`not gapless`) is recorded and writes no award; the activation commits; the doctor is red until repaired (spec §3.6) |
| P26C-T23 | A money failure (wallet credit) rolls the activation back entirely: no `approved`, no queue row, no award |
| P26C-T24 | `source = 'activation'` on a live row; `seed`/`repair` unchanged; a legacy `registration` row is never rewritten by this phase |
| P26C-T25 | No money moves anywhere in the phase's fixtures (`wallet_reconcile` exit 0; no `general_harvest_awards` row) |

### 5.4 Gate

- `php tests/run.php` — green (the known pre-existing failures listed, none of them new).
- `php bin/build_install_sql.php --check` — exit 0 with migration 029 in the bundle.
- `php bin/wallet_reconcile.php` — exit 0.
- `php bin/harvest_gate_audit.php` — the row it reports as "queued by the new rule but not yet" goes
  to zero after the fixtures run, and every queued row has a **paid** activation behind it.
- The reversal list (P26C-T12) reviewed by the spec's owner.

### 5.5 Rollback

Revert the service, the queue and `complete()`; drop the `'activation'` ENUM value only if no row uses
it (leave it if any does — an unused ENUM value is harmless, a rewritten row is not). Rows written by
this phase keep their positions; they are facts.

### 5.6 Risks specific to 26C

| Risk | Mitigation |
|---|---|
| **Deadlock** between two concurrent activations | The lock order is activation → member → commissions → binary → harvest(sponsor); a cycle needs A sponsoring B and B sponsoring A, which exists only as corrupt data; P26C-T21 and P20C-T24 cover it |
| **A deploy with `complete()` wired but 26D not landed** | Harmless: the old hook is inert under the new predicate (5.1) |
| **A test suite that still uses registered directs as fixtures** | 26C-T11 rewrites the fixture layer first; the suite is green before the wiring |
| **A member queued by both hooks** | `uq_queue_user` and the `isQueued()` check make the second a no-op; asserted by P26C-T15/T16 |

---

## 6. Phase 26D — remove the registration hook; settle where the append happens

**Goal.** Delete the two dead calls from `RegistrationService` and make the activation the only place a
position is created and settled.

**Depends on:** 26C, in the **same release**.

### 6.1 Tasks

| ID | Task | Done when |
|---|---|---|
| **P26D-T1** | Remove `(new TeamHarvestService($this->pdo))->onQualified((int) $sponsor['id'])` and `(new GeneralHarvestService($this->pdo))->onQueueChanged()` from `RegistrationService::register()` | Registration writes no Harvest row, no award and no wallet movement |
| **P26D-T2** | Confirmed: `onQueueChanged()` runs only in `ActivationService::complete()` (via 26C-T9), once per appended position | `grep onQueueChanged` finds one call site per append, no registration |
| **P26D-T3** | The registration's comment block, `README.md` §"the registration hook" and `docs/team-harvest.md`'s hook table are rewritten | No document claims registration queues |
| **P26D-T4** | `RegistrationService`'s own tests: a code/e-wallet signup queues exactly one position per qualifier **through the activation**, and a free signup queues none | The tests assert the new path, not the old |
| **P26D-T5** | `smoke.ps1`: the P20/P21/P24 registration checks that assume "a registration queues the sponsor" are rewritten | `powershell -File tests/smoke.ps1` green on the running app |
| **P26D-T6** | `HarvestQueueTest` T9/T10/T11/T12/T13/T14/T15 (the seed and repair cases) confirm they do not depend on the registration path | Green |
| **P26D-T7** | `php bin/wallet_reconcile.php` and the Phase 20/21 catch-up and doctor exit 0 after a fixture run | Evidence captured |

### 6.2 Gate

- One release contains 26C and 26D. A deploy that contains 26D alone is refused by the release
  checklist (§17).
- `php tests/run.php` green; `php bin/wallet_reconcile.php` exit 0; `smoke.ps1` green.
- The registration fixture produces zero `harvest_queue` rows; the activation fixture produces one per
  qualifier.

### 6.3 Rollback

Revert both calls. The new hook (26C) remains and keeps working; the registration hook would be inert
(5.1), so a rollback of 26D alone is safe.

### 6.4 Risk

The only way this phase loses positions is a deploy that lands 26D without 26C. The release checklist
pins "26C and 26D in the same tag" and a test asserts the activation hook exists before the
registration call is removed.

---

## 7. Phase 26E — seed, rebuild and the legacy-gate detector

**Goal.** The seed and the rebuild reconstruct with the **same** predicate and instant as the live path
(R8), and the arm refuses a queue that was built under the old rule instead of freezing it as history.

**Depends on:** 26C, 26D.

### 7.1 Tasks

| ID | Task | Done when |
|---|---|---|
| **P26E-T1** | `HarvestQueue::seed()` builds candidates from `qualifies()` and `qualificationInstant()`, ordered by `(qualified_at, id)` | A seeded queue and a live queue from the same fixture hold the **same** positions, member by member |
| **P26E-T2** | `directs_at_qualification` = the gate on a reconstructed row (unchanged) and the observed count on a live row | Unchanged behaviour, re-tested |
| **P26E-T3** | `rebuild()`'s "missing" candidates use `qualifies()`; `--apply` appends them at the back with `source = 'repair'` | A member who qualifies under the new rule but is absent is appended; nobody is moved |
| **P26E-T4** | `HarvestQueue::legacyRows(int $limit): array` — rows whose `qualified_at` is **not** `max(activated_at, gate-th active direct's activated_at)`, read-only, with a reason (`legacy_gate`, `counter_drift`, `orphan`) | Reports exactly the rows an old-rule seed would have written, and no others after a clean rebuild |
| **P26E-T5** | `GeneralHarvestService::plan()` adds the refusal `legacy_gate` — the arm refuses a legacy queue with the count and the reset instructions; `--dry-run` still prints the numbers | A board cannot be armed over a queue built by the old rule |
| **P26E-T6** | `bin/harvest_queue_seed.php` gains `--legacy` (report only, exit 1 when any row is legacy); `--rebuild` reports `legacy` in its summary; no renumbering, ever | Output captured in the evidence |
| **P26E-T7** | `bin/general_harvest_catchup.php --doctor` reports the legacy gate line | Green only on a queue built by the new rule |
| **P26E-T8** | The seed's dry run prints **what the arm would exclude** at the current `N₀` (it already prints the baseline levels; confirm it survives the predicate change) | The operator sees both numbers before either job |
| **P26E-T9** | `docs/runbook.md` and `general-harvest.md` §5.2/§5.3 are updated for the new gate and the reset | The runbook's commands are the ones the code takes |

### 7.2 Acceptance tests

| ID | Assertion |
|---|---|
| P26E-T10 | Seed and live path queue the same members in the same order on a mixed fixture (some paid at registration, some later, some suspended, some free) |
| P26E-T11 | Ties: a sponsor and a buyer qualifying at the same instant are seeded in the ancestor-first order the live path would produce |
| P26E-T12 | A live row is never rewritten, renumbered or re-instantiated by a seed or a rebuild (`--rebuild`, `--rebuild --apply`, `--force`) |
| P26E-T13 | A queue seeded under the old rule is reported as `legacy_gate` by `--legacy`, `--rebuild` and the arm; the arm writes nothing |
| P26E-T14 | After a reset + a new seed, the arm accepts, `N₀` is the new count and no baseline row exists for a pre-launch block (against a scratch schema) |
| P26E-T15 | A counter drift is still repaired by `--rebuild --apply` without moving a position |

### 7.3 Gate

- `php tests/run.php` green; `php bin/harvest_queue_seed.php --rebuild` reports **0 drift, 0 missing,
  0 legacy** on a fresh fixture seeded by the new rule.
- `php bin/wallet_reconcile.php` exit 0.
- The subprocess tests of `bin/harvest_queue_seed.php` (P20C-T27) still pass with the new flags.

### 7.4 Rollback

Revert the seed and the arm refusal. A queue built by the new seed stays valid (it is a superset of
the facts the old code wrote); do not revert the rows.

---

## 8. Phase 26F — the launch

**Goal.** Make "enabling" impossible to do half-way:

- **F-A** (D-26-2 = A): the `0 → 1` save runs **seed → arm → enable in one transaction**, so the
  board is never `on + unarmed`;
- **F-B** (D-26-2 = B): the install/upgrade runs the launch with `N₀ = 0` and the stream off, and the
  enable stays a plain write;
- **F-C** (D-26-2 = C, recommended): both — the install arms a fresh board, and the toggle arms only
  when a board is still unarmed (an upgrade, a restore, a reset).

**Depends on:** 26D, 26E, and **D-26-1** (who) with **D-26-2** (when).

**Ships:** the only phase that writes the baseline — money decisions, no money movement.

### 8.1 The one shared service

A new `app/Services/GeneralHarvestLaunchService.php` (name follows `DatabaseResetService`):

```
launch(?array $actor, string $trigger, bool $dryRun = false): array
    returns { ok, refused, reason, seeded, armed, n, rows, excluded, enabled }

install(): array        // N0 = 0, refuses if N0 <> 0, never writes the switch
enable(?array $actor): array   // the toggle's step: seed (if needed) → arm → (caller writes enabled)
```

Implementation rules:

1. **One transaction.** The caller opens it (`save()` or `install()`); every service call joins it
   (`inTransaction()`), exactly as `arm()` and `seed()` already do.
2. **Order.** Seed (if unseeded) → `arm()` → the caller writes `general_harvest_enabled = 1` **last** →
   audit → commit. Never enable before the arm.
3. **Refusals are the arm's, plus one.** `enabled`, `armed`, `unseeded-after-seed`, `invalid_ladder`,
   `not_gapless`, `legacy_gate` (26E), `seed_blocked` (a non-empty unseeded queue that a web seed
   refuses), and — for F-A/F-C — `not_empty` when `N₀ > 0` and the chosen policy excludes old history
   without a confirmation (D-26-2 decides whether that is a refusal or the normal case).
4. **Audit.** The arm writes `general_harvest.arm` with `trigger = 'web'` and a new
   `meta.via = 'settings-toggle' | 'install' | 'cli-launch'`; the settings write audits
   `settings.update` in the same transaction, so the log tells the operator exactly what happened and
   in what order.
5. **No money.** The launch writes no `credited` row and no wallet movement; `wallet_reconcile.php`
   is untouched by it.
6. **Locks.** `seed()` and `arm()` keep their own advisory locks. The launch takes **both** (seed
   first, then arm) in one order in every path, so two operators cannot interleave a seed and an arm.

### 8.2 F-A — the toggle (D-26-2 = A)

| ID | Task | Done when |
|---|---|---|
| **P26F-A-T1** | `AdminSettingsController::save()` opens one transaction for `commissions-general-harvest` before `applySection()`, which then joins it; a failure rolls back the switch, the depth, the ladder **and** the launch | A refused launch leaves `general_harvest_enabled = 0` and no board change |
| **P26F-A-T2** | The launch runs **only** on a `0 → 1` transition with the board **unarmed**; a save while armed is a plain switch write (pause/resume), and never re-arms | Pause → enable is a no-op for the board (P26F-A-T10) |
| **P26F-A-T3** | `is_superadmin()` is required for the transition when D-26-1 = A; the toggle renders disabled for an `admin` on an unarmed board with the reason and a link to the go-live card | An `admin`'s post is refused with `superadmin` and writes nothing |
| **P26F-A-T4** | The card shows the launch numbers **before** the press: `N₀`, the baseline rows that would be written, the excluded amount, and whether the queue is clean. The values come from `GeneralHarvestService::arm(true)` and `HarvestQueue::legacyRows()` — computed in `settingsContext()`, never written | The screen's numbers equal the dry run's (a test asserts the equality) |
| **P26F-A-T5** | If D-26-1 = B, the save requires the typed phrase `LAUNCH` when the transition will arm, plus the queue fingerprint (the go-live card's existing mechanism, reused) | A stale or untyped form is refused before any service runs |
| **P26F-A-T6** | `refused` messages name the fix (`seed_blocked` → the operator must run the CLI’s `--force` after reviewing it; `legacy_gate` → the reset; `not_gapless` → restore) | Each refusal is a test |
| **P26F-A-T7** | The copy around the switch says what one press does: "Turning this on records the go-live baseline (`N₀ = …`), excludes `…` of already-complete levels and starts paying from the next completed block." | Copy reviewed against the actual dry run |
| **P26F-A-T8** | A script that only flips the switch (no phrase/fingerprint when required, or a non-superadmin) is refused, never partially applied | A POST with only `general_harvest_enabled=1` is refused when D-26-1 = B; when D-26-1 = A it is refused for an `admin` and accepted for a superadmin |
| **P26F-A-T9** | The audit trail: `settings.update` (**before/after** the switch) and `general_harvest.arm` (`via = settings-toggle`, `armed_by`, `n`, `rows`, `excluded`) in **one** transaction | Both rows exist or neither, and the timestamps agree |

### 8.3 F-B — the install (D-26-2 = B or C)

| ID | Task | Done when |
|---|---|---|
| **P26F-B-T1** | `DatabaseInstaller` runs `GeneralHarvestLaunchService::install()` **after** `install.sql` has been imported and **before** it reports success — a PHP step, not SQL, because `ladder_hash` and the audit actor are PHP | A fresh install ends armed with `baseline_n = 0`, `settled_n = 0`, `armed_at` set, `ladder_hash` set, `general_harvest_enabled = '0'` |
| **P26F-B-T2** | `install()` refuses (exit 1, install fails cleanly) when the queue is not empty, the ladder is invalid, or the board is already armed — an install never arms over a queue | A re-run install is a no-op, never a second arm |
| **P26F-B-T3** | `bin/db_install.php` and the browser installer (`system/install.php`) both land armed and off; the success page says "armed and switched off" with the next step | Both paths verified on scratch schemas |
| **P26F-B-T4** | An **upgrade** does not arm an existing board (the migration path is not a fresh install) | `MigrationTest` and an upgrade test |
| **P26F-B-T5** | The seed is still required before the arm on a fresh install (`N₀ = 0` needs the marker); `install()` runs `HarvestQueue::seed()` first and refuses `unseeded` | The marker is set on a fresh install |
| **P26F-B-T6** | The go-live card's seed/arm presses become informational on a fresh install ("already seeded and armed") and remain the repair path on an upgraded one | Copy and behaviour tested |

### 8.4 Tests (both variants)

| ID | Assertion |
|---|---|
| P26F-T1 | Enabling an unarmed, seeded, clean board performs seed + arm + enable **or** is refused before any write — never a partial state |
| P26F-T2 | After the phase, no path leaves `enabled = 1` with `armed_at IS NULL` (a transaction test that forces a failure at each step) |
| P26F-T3 | A failed launch leaves `enabled = 0`, an unarmed board, no baseline row and no audit `general_harvest.arm`; the exception message names the refusal |
| P26F-T4 | `legacy_gate` (26E) refuses the launch; the message names the reset |
| P26F-T5 | `invalid_ladder` refuses the launch; a zero level cannot be frozen |
| P26F-T6 | `seed_blocked` (non-empty unseeded queue) refuses the launch and names the CLI |
| P26F-T7 | The launch writes no `credited` award, no wallet movement and no `ewallet_ledger` row (spec §8) — `wallet_reconcile.php` exit 0 |
| P26F-T8 | The screen's `N₀`/rows/excluded equal the dry run's, byte for byte |
| P26F-T9 | An `admin` cannot arm (D-26-1 = A); a superadmin can; the audit names the actor and `via` |
| P26F-T10 | Pause/resume: enable → off → on writes no baseline twice, moves no `N₀`, and keeps `settled_n` |
| P26F-T11 | Install (F-B/C): armed, off, `N₀ = 0`, zero baseline rows, no money; a re-run writes nothing |
| P26F-T12 | Upgrade (F-B/C): an existing unarmed board is untouched by the install step |
| P26F-T13 | Concurrency: two simultaneous enables run once, the loser returns "already armed" and writes nothing |
| P26F-T14 | The catch-up after the launch settles the backlog from `N₀` (F-B) or from the click (F-A) and writes exactly the open liability |

### 8.5 Gate

- All of P26F-T1…T14 green, on a scratch schema (`ecowealth_sneat_qa26`).
- `php bin/general_harvest_catchup.php --doctor` exit 0 after the launch on an empty queue.
- `php bin/wallet_reconcile.php` exit 0 before and after.
- `php tests/run.php` green; `smoke.ps1` green.
- The launch's transaction is proven by a fault-injection test (each step's failure leaves `enabled = 0`).
- A second person runs §11 on a scratch schema.

### 8.6 Rollback

`UPDATE general_harvest_board SET baseline_n = NULL, armed_at = NULL, armed_by = NULL, settled_n = 0,
ladder_hash = NULL` plus `TRUNCATE general_harvest_awards` — **only while nothing has been paid**. Once
a `credited` award exists, the board is a financial record: there is no rollback, and a wrong launch is
a business reset with a backup and a finance note. The plan says so in the runbook (§11.6).

---

## 9. Phase 26G — the board can never lose a member (DOC-01)

**Goal.** Make the spec's §7.3 policy a database rule, not a warning: a queued member can be
**suspended**, never deleted.

**Depends on:** 26D (no behaviour dependency, may run in parallel with 26F).

### 9.1 The hazard, measured

- `harvest_queue.user_id` is `FOREIGN KEY … ON DELETE CASCADE` (`024_team_harvest.sql` line 66), so
  deleting a member silently deletes their position and every threshold after it moves. QA24 reproduced
  exactly this: `wallet_reconcile.php` exited 1 on `board_bounds` and `ledger_vs_closed_form` after a
  member cleanup.
- `DatabaseResetService` deletes every `role = 'member'` row (line 1130); the reset must therefore
  clear `harvest_queue` (and the board/awards) **before** the users, in its own transaction.

### 9.2 Tasks

| ID | Task | Done when |
|---|---|---|
| **P26G-T1** | Locate every path that deletes a `users` row: the reset service, any admin action, any QA/cleanup script. (Today there is no `delete` action in `AdminMemberController`; a grep for `DELETE FROM users` finds the reset only.) | The list is in the phase log |
| **P26G-T2** | Migration `030_harvest_queue_restrict.sql` (new): drop `fk_hq_user`, re-create it `ON DELETE RESTRICT` (same name) | `SELECT` on a queued member cannot be deleted: MySQL refuses (1451) |
| **P26G-T3** | `DatabaseResetService` clears `general_harvest_awards`, the board row, `harvest_queue` **before** `users`, and its `verify()` asserts the queue is empty | `DbResetTest` green; a reset with queued members completes |
| **P26G-T4** | Every cleanup/QA script that deletes members deletes the queue rows first (and reports it); one that cannot is refused by the FK, which is the point | The scripts' tests pass, or the scripts are updated |
| **P26G-T5** | The admin member page offers **suspend** where it offered delete (or says why there is no delete); the runbook's §7.3 policy is the copy | Copy reviewed |
| **P26G-T6** | A test reproduces DOC-01: a paid member with a position is `DELETE`d → the database refuses, the position survives, `wallet_reconcile.php` stays exit 0; the same member is suspended and everything still reconciles | Test green; the old repro now fails at the FK |
| **P26G-T7** | `bin/wallet_reconcile.php`'s `board_bounds` message names the FK as the cause when a deletion is refused | Copy |

### 9.3 Gate

- `php tests/run.php` green, including `MigrationTest` (FK changed) and `DbResetTest`.
- `php bin/db_reset.php --dry-run` and the real reset on a scratch schema with queued members.
- The DOC-01 repro test (P26G-T6) green.
- `php bin/wallet_reconcile.php` exit 0 after a reset and after a refused deletion.

### 9.4 Rollback

Re-create the FK `ON DELETE CASCADE` — **do not** do this on a live board, because it re-opens the
failure. If it must be rolled back, first record why in the phase log.

---

## 10. Phase 26H — copy, screens, docs, QA pack, phase log and release

**Goal.** Make the product say what the code does, prove it with evidence, and release it.

### 10.1 Copy and screens

| ID | Where | Change |
|---|---|---|
| **P26H-T1** | `AdminSettingsController` line 524 (the gate hint) | "A member enters the queue when they **and** at least this many of their direct members have **paid for a package** — a registered account does not count. Changing it never moves a position; after a lowering, run `bin/harvest_queue_seed.php --rebuild`." |
| **P26H-T2** | `_general_harvest.php` line 164 / `_team_harvest.php` line 127 | The not-armed state names the new flow: "Enable the stream to launch the board" (F-A/F-C) or "the installer launched the board; enable the stream" (F-B), and links `#harvest-go-live` only when a manual cut is still possible |
| **P26H-T3** | `_general_harvest.php` state strip | The four states keep their meaning; the "Not armed" body names the launch, not only `bin/general_harvest_arm.php` |
| **P26H-T4** | `_harvest_go_live.php` | The card is the repair/CLI path on a fresh install (F-B) and the required path for a reset; its copy says which |
| **P26H-T5** | The member card (`member/dashboard/_general_harvest.php`) | The not-yet-queued state explains the gate: "You are paid for blocks only while you and three direct members have a package" — copy only, no query change |
| **P26H-T6** | `README.md` §"General Harvest", `docs/team-harvest.md`, `docs/admin-guide.md`, `docs/deploy.md`, `docs/cron.md` | The gate, the trigger, the launch and the reset instructions match the code; no page describes a registration hook |

### 10.2 The specification

| ID | File | Change |
|---|---|---|
| **P26H-T7** | [`general-harvest.md`](general-harvest.md) | status line, §1.2 (launch), §3 (trigger and gate), §5.1–5.3 (launch, decision), §6.1 (member copy), §10 (the gap table becomes "done") — rewritten as the *as-built* record, with the 26A decision quoted |
| **P26H-T8** | [`harvest-go-live-analysis.md`](harvest-go-live-analysis.md) | §1's findings close: the two jobs' automation is what §8 implements; the report CLI's numbers are the decision's evidence |
| **P26H-T9** | [`runbook.md`](runbook.md) | §"General Harvest go-live" and §"award and reconcile drill" rewritten for the new order; a new §"the launch" with F-A/F-B/F-C and the refusals; §11 in this plan |

### 10.3 The QA pack

| ID | Deliverable |
|---|---|
| **P26H-T10** | `docs/qa/phase-26-general-harvest.md` (new) — a beginner's walkthrough with checks `QA26-01 … QA26-NN`: registration queues nobody; each of the four payment routes queues at approval; the buyer's own qualification; the sponsor's third direct; `qualified_at`; ancestor-first; the legacy gate; the launch on a scratch copy; the pause; the deletion refusal; the member and admin screens. Every check cites the spec section and the evidence file |
| **P26H-T11** | `docs/qa/evidence/phase-26/` — the audit CLI's output, the scratch-schema run (`run-YYYYMMDD/`), the launch transcript, the refusal transcripts, the deletion refusal, the reconcile and the doctor |
| **P26H-T12** | `docs/qa/sign-off-sheet.md` — the Phase 26 row, with the decision references (D-26-1, D-26-2) and the reversals list |

### 10.4 The release

| ID | Task |
|---|---|
| **P26H-T13** | `system/app/config.php`: `APP_PHASE = 26`; `HardeningTest` asserts it; the phase-badge tests of the last two phases follow |
| **P26H-T14** | `system/tests/Cases/GeneralHarvestReleaseTest.php` (new) — the tag exists, `APP_PHASE` is 26, the bundle carries migrations 029/030, the docs cold-read (every key, route and command in the runbook exists), the QA pack's sections and the evidence index |
| **P26H-T15** | `docs/phase-log.md` — 26A…26H rows with the test IDs, the gates, the deviations, the reversals and the rollback notes |
| **P26H-T16** | The full suite, the smoke run, the four CLIs (`build_install_sql --check`, `wallet_reconcile`, `general_harvest_catchup --doctor`, `harvest_queue_seed --rebuild`), and the tag `p26h-release` |
| **P26H-T17** | The release checklist pins "26C and 26D in the same tag" (§17) |

### 10.5 Gate

- Every check of §12 green; the QA pack executed by someone who did not write it, on a scratch
  schema.
- The as-built spec read cold: every command, key and screen it names exists.
- The tag's release notes name the two decisions and the resets.

---

## 11. Cutover for an installation that is already running

A live board built under the old gate **cannot be patched** (spec §5.3): its positions are
registration facts, some of its members never paid, and some qualified members are missing from it.
26E refuses to arm over it, which is the safety net. The cutover is:

1. **Back up.** `mysqldump --single-transaction` ([`runbook.md`](runbook.md) §3), and copy
   `config.local.php` and `public/uploads/`.
2. **Read the difference.** `php bin/harvest_gate_audit.php` (26B) — members who would be queued under
   the new rule and are not; members queued who would not be; the active-direct counts.
3. **Decide with the owner.** A reset deletes the queue, the board and every `general_harvest_award`
   — including `baseline` rows — and **never** a `credited` one; `credited` money stays in the
   wallets. If money has been paid, the reset is a finance decision and is recorded in the books
   (spec §7; the reset's own note). If nothing has been paid, the reset is the clean start.
4. **Maintenance window.** Turn the stream off (`general_harvest_enabled = 0`) first.
5. **Reset.** `php bin/db_reset.php --dry-run`, then the reset with the queue/board/awards included
   (or the documented SQL truncate + board NULL from the runbook, if the reset is too broad for a live
   shop).
6. **Seed.** `php bin/harvest_queue_seed.php --dry-run` → `php bin/harvest_queue_seed.php`; the report
   must show the new gate's positions and a **clean** legacy line.
7. **Launch.** Under F-A/F-C, enable through the card (26F); under F-B, run
   `php bin/general_harvest_launch.php --dry-run` then the real launch (the install step is only for a
   fresh install). Read `N₀`, the baseline rows and the excluded amount **before** the press.
8. **Prove.** `php bin/general_harvest_catchup.php --doctor` exit 0; `php bin/wallet_reconcile.php`
   exit 0; `php bin/harvest_queue_seed.php --rebuild` reports 0 drift, 0 missing, 0 legacy.
9. **Record.** The cutover's numbers in `docs/qa/evidence/phase-26/` and in the phase log.

**The one permanent exclusion.** Everything complete at the arm is `baseline` and is **never paid**.
The operator signs that sentence before step 7. If the business wants those members paid, the launch
must happen where `N₀ = 0` (F-B) — which is why D-26-2 exists.

---

## 12. The consolidated test plan

| Group | IDs | What it proves |
|---|---|---|
| Predicate | P26B-T10…T17 | active buyer, permanent directs, the instant, the audit CLI |
| Trigger | P26C-T14…T25 | activation-only, buyer + sponsor, ancestor first, idempotency, concurrency, no money |
| Removal | P26D-T4, T5 | registration writes nothing; smoke updated |
| Seed and legacy | P26E-T10…T15 | same predicate, same instant, ties, no renumbering, `legacy_gate` |
| Launch | P26F-T1…T14 | one transaction, no `on + unarmed`, refusals, no money, install, pause, concurrency |
| Board guard | P26G-T6 | deletion refused; suspend works; DOC-01 cannot recur |
| Release | P26H-T14 | the tag, the bundle, the docs, the pack |

Existing tests that change, and why (each entry in the phase log):

| Test | Today | After |
|---|---|---|
| `HarvestQueueTest` "suspended and pending directs count" | pending/suspended count | a **paid** direct counts forever; a suspended *unpaid* direct does not — the deliberate reversal of D-02 |
| `HarvestQueueTest` T1–T8 (hook fixtures) | register an account | pay an activation |
| `HarvestQueueTest` T9–T15 (seed/rebuild) | `(created_at, id)` ordering | `(qualified_at, id)`, same positions on a paid fixture |
| `HarvestQueueTest` T23 (the hook rolls back) | with the registration | with the activation |
| `TeamHarvestEngineTest` "a staff account is never queued" | green | green (unchanged) |
| `TeamHarvestService` cases | qualification on registration | on activation; the same gate |
| `RegistrationService` cases | queued after registration | nothing after registration |
| `AdminSettingsLiveTest` (go-live card, toggle) | card copy | new copy; a superadmin-only transition; the numbers |
| `GeneralHarvestConfigurationTest` | enabled with an unpriced level refused | unchanged; plus the launch path |
| `SettingsPageTest`, `MigrationTest`, `GeneralHarvestFoundationTest` (defaults: off, unarmed, unseeded on a fresh install) | green | green **unless** F-B: then "armed and off", and the defaults test changes |
| `GeneralHarvestCatchupTest`, `HarvestGoLiveTest`, `GeneralHarvestEngineTest` | green | green; the new refusals are extra cases |
| `smoke.ps1` P20/P21/P24 registration-and-queue checks | registration queues | activation queues |

---

## 13. Risks

| Risk | Phase | Effect | Mitigation |
|---|---|---|---|
| **Arm at enable excludes money the owner wanted paid** | 26F-A | Pre-click blocks are never paid | D-26-2 decided before 26F; the numbers shown before the press; the sign-off sentence |
| **Arming over the old queue** | 26E/26F | Thresholds after the change are wrong, money paid from a fiction | `legacy_gate` refusal; the reset cutover (§11); `--rebuild` reports 0 legacy |
| **A deploy with 26D but not 26C** | 26D | No positions ever again | One release; the release checklist; a test that the activation hook exists |
| **Deadlock on the activation's locks** | 26C | A failed activation; a rollback | The documented lock order; cycles are impossible in a tree; a concurrency test |
| **Shared gate change surprises Team Harvest** | 26C | Team Harvest stops paying registration-only qualifications | 26A acknowledgement; the copy and the docs; QA26 checks |
| **Old tests "fail" and are quietly edited** | 26C | A reversal hidden as a fix | The explicit reversal list (P26C-T12) and the phase log |
| **A member deleted while queued** | 26G | Board broken (DOC-01) | The FK `RESTRICT`; the reset order; the reconcile check |
| **`on + unarmed` after a partial launch** | 26F | Settlement refuses `unarmed`, the queue grows, nobody is paid | One transaction; fault-injection tests; the doctor's `armed` line |
| **A password-protected staging DB gets a real arm** | all | Real money decisions on test data | Scratch schemas only (`ecowealth_sneat_qa26`); the QA pack's rule |
| **Copy still says "registered"** | 26H | Operators configure the wrong gate | The copy tasks are part of the release gate |
| **The docs' old §5.2 remains** | 26A/26H | The runbook tells the operator to arm after enabling | 26A rewrites the spec; 26H rewrites the runbook; the cold read in P26H-T14 |

---

## 14. Rollback (summary)

| Phase | Rollback | Money at risk |
|---|---|---|
| 26A | none needed (docs) | none |
| 26B | delete the new methods and the CLI | none |
| 26C | revert code; leave the ENUM value and the rows | none |
| 26D | revert the two calls; 26C keeps working | none |
| 26E | revert; never rewrite rows | none |
| 26F | un-arm **only while nothing is credited** (board NULL + truncate awards, the runbook's SQL); after a credit, no rollback — a business reset with a backup | the launch's baseline, never paid |
| 26G | re-create `CASCADE` **not** on a live board | the DOC-01 failure returns |
| 26H | revert docs; a released tag is not rewritten | none |

---

## 15. Documentation updates, in one list

| File | Phase | Change |
|---|---|---|
| `docs/general-harvest.md` | 26A, 26H | the decisions, the launch, the gate, §10 "done" |
| `docs/harvest-go-live-analysis.md` | 26A, 26B, 26H | the automation's answer, the audit CLI's numbers |
| `docs/runbook.md` | 26E, 26F, 26H | the order, the launch, the reset, §7.3 |
| `docs/team-harvest.md` | 26C, 26H | the shared gate |
| `docs/admin-guide.md`, `docs/deploy.md`, `docs/cron.md` | 26H | copy and flow |
| `docs/qa/phase-26-general-harvest.md` | 26H | new |
| `docs/qa/evidence/phase-26/` | 26B–26H | new |
| `docs/qa/sign-off-sheet.md`, `docs/qa/README.md` | 26H | the Phase 26 row |
| `docs/phase-log.md` | 26A–26H | the rows |
| `system/README.md` | 26C, 26D, 26H | the trigger, the gate, the launch |
| this plan | 26A–26H | the phase statuses and §18 |

---

## 16. File inventory

### New

| File | Phase |
|---|---|
| `system/bin/harvest_gate_audit.php` (+ `.cmd`) | 26B |
| `system/bin/general_harvest_launch.php` (+ `.cmd`) | 26F |
| `system/app/Services/GeneralHarvestLaunchService.php` | 26F |
| `system/database/migrations/029_general_harvest_activation.sql` | 26C |
| `system/database/migrations/030_harvest_queue_restrict.sql` | 26G |
| `system/tests/Cases/GeneralHarvestGateTest.php` | 26B |
| `system/tests/Cases/GeneralHarvestTriggerTest.php` | 26C |
| `system/tests/Cases/GeneralHarvestLaunchTest.php` | 26F |
| `system/tests/Cases/HarvestQueueGuardTest.php` | 26G |
| `system/tests/Cases/GeneralHarvestReleaseTest.php` | 26H |
| `docs/qa/phase-26-general-harvest.md` | 26H |

### Modified

| File | Phase |
|---|---|
| `system/app/Models/HarvestQueue.php` | 26B, 26C, 26E |
| `system/app/Services/TeamHarvestService.php` | 26C |
| `system/app/Services/ActivationService.php` | 26C |
| `system/app/Services/RegistrationService.php` | 26D |
| `system/app/Services/GeneralHarvestService.php` | 26C, 26E |
| `system/app/Services/DatabaseInstaller.php` | 26F |
| `system/app/Services/DatabaseResetService.php` | 26G |
| `system/app/Controllers/AdminSettingsController.php` | 26F, 26H |
| `system/app/views/admin/settings/*` | 26F, 26H |
| `system/app/views/member/dashboard/_general_harvest.php` | 26H |
| `system/bin/harvest_queue_seed.php` | 26E |
| `system/bin/general_harvest_catchup.php` | 26E |
| `system/database/install.sql` (via `build_install_sql.php`) | 26C, 26G |
| `system/app/config.php` (`APP_PHASE`) | 26H |
| `system/tests/fixtures/harvest_money.php`, the queue tests, `smoke.ps1` | 26C, 26D, 26H |

---

## 17. Definition of done

- [ ] 26A's two decisions are signed, and the spec and the runbook are rewritten as chosen.
- [ ] The gate is active buyers, on **both** the live path and the seed, with the `P26B` predicate.
- [ ] The trigger is activation approval only; the buyer **and** the sponsor are evaluated; ancestor
      first; `qualified_at` is the later activation.
- [ ] 26C and 26D are in **one** release; registration writes no Harvest row.
- [ ] The arm refuses `legacy_gate`; an old-rule queue cannot be armed.
- [ ] The launch (per D-26-2) cannot leave `on + unarmed`; a failure leaves `enabled = 0`.
- [ ] The delete of a queued member is refused by the database; suspend works; DOC-01 cannot recur.
- [ ] `php tests/run.php` green (the known pre-existing failures listed and unchanged); `build_install_sql
      --check` exit 0; `wallet_reconcile` exit 0; `general_harvest_catchup --doctor` exit 0;
      `harvest_queue_seed --rebuild` 0 drift / 0 missing / 0 legacy; `smoke.ps1` green.
- [x] The QA pack (§10.3) executed by someone who did not write it, on a scratch schema.
- [x] `docs/phase-log.md`, the sign-off sheet and the spec agree; `APP_PHASE = 26`; the tag exists.
- [ ] Nothing in the release changes a position, rewrites a `credited` award, or pays a `baseline` one.

**Release checklist pin (P26H-T17):** **26C and 26D ship in the same tag**, and 26E ships with them
(sequence §1.4). A deploy that lands 26D without 26C leaves no path that ever writes a position; the
26H release tag `p26h-release` therefore includes `p26c-trigger`, `p26d-unhook` and `p26e-seed` in its
history, and the QA gate re-runs `GeneralHarvestTrigger` and `HarvestQueue` together before the tag.

---

## 18. Decisions and their record

Signed **2026-12-02** by the product owner. The three acknowledgements are recorded on the same date:
they are consequences of the signed options, not separate choices, and 26C–26E may rely on them.

| Decision | Option | Owner | Date | Evidence |
|---|---|---|---|---|
| **D-26-1** — who may arm | **A — superadmin only.** The toggle stays visible to every `admin`; saving `general_harvest_enabled = 0 → 1` on an **unarmed** board requires `is_superadmin()`. On an armed board the switch is a plain pause/resume, never a re-arm | product owner (`reybitgo`) | 2026-12-02 | `docs/qa/evidence/phase-26/decision-26-1.md` |
| **D-26-2** — when the cut is taken | **C — install arms a fresh board at `N₀ = 0`; a board that is still unarmed (an upgrade, a restore, a reset) is armed by its first enable, seed → arm → enable in one transaction** | product owner (`reybitgo`) | 2026-12-02 | `docs/qa/evidence/phase-26/decision-26-2.md`; the step-0 audit `docs/qa/evidence/phase-26/audit/gate-audit-2026-12-02.{json,txt}` |
| Acknowledged: shared gate with Team Harvest | **acknowledged** — changing the gate changes when Team Harvest pays too | product owner (`reybitgo`) | 2026-12-02 | spec §1a; 26C/26H tests and copy |
| Acknowledged: the reversal of D-02 and its tests | **acknowledged** — a paid direct still counts forever, but a free or pending direct no longer counts; the tests that pin D-02 are listed in §12 and rewritten in 26C, never deleted silently | product owner (`reybitgo`) | 2026-12-02 | §1.7, §12, P26C-T12 |
| Acknowledged: the old-rule queue is reset, not patched | **acknowledged** — a maintenance window and a destructive reset of Harvest history (queue, awards, board; `credited` money stays in the wallets) | product owner (`reybitgo`) | 2026-12-02 | spec §5.3, §11, P26E-T4/T5 |

### 18.1 The rule D-26-2 signs

This is the paragraph that replaces the spec's §5.1/§5.2, and the contract 26F implements: **the launch
is seed + arm.** A fresh install seeds and arms at `N₀ = 0` with the stream off, so nothing is excluded
and nothing is payable until a human enables it. A board that is still unarmed — an upgrade, a restore,
a reset — is armed by its **first enable**, which runs **seed (if needed) → arm → enable in one
transaction**, the switch being the last write. The cut is therefore taken at install on a fresh board
and at the click on an existing one; nothing before `N₀` is ever paid, and no installation is ever left
`on + unarmed`.

---

## Appendix A — fixtures the phases need

| Fixture | Used by | Shape |
|---|---|---|
| `test_active_buyer($sponsor, $package)` | 26B–26F | creates the member, the approved activation and the package; returns the user row |
| `test_directs($root, $count, $paid)` | 26B, 26C | `$count` direct members, `$paid` of them active buyers |
| `test_paid_late($member)` | 26C | registers free, pays later; used for the `qualified_at` and back-of-queue tests |
| `test_suspended_buyer($member)` | 26B, 26C | a suspended member who paid earlier |
| `test_old_gate_queue($members)` | 26E | a queue written with the old rule (`source = 'registration'`, a `created_at` instant), used for `legacy_gate` |
| `test_scratch_schema()` | 26F, 26G | a throwaway schema, an install bundle, and a `DatabaseInstaller` run |

The fixtures live in `system/tests/fixtures/` and never touch a development copy.

## Appendix B — terms (short)

| Term | Meaning |
|---|---|
| **Active buyer** | A member with an approved activation that carries a package and `activated_at` set (spec §2). Permanent. |
| **Active direct** | A direct member who became an active buyer. Suspension does not remove them. |
| **The gate** | Active buyer **and** ≥ `team_harvest_qualify_directs` active directs. |
| **Qualification instant** | The later of the member's activation and their third active direct's activation. |
| **The cut** | The arm: `N₀` plus one `baseline` row per complete block, never paid. |
| **The launch** | Seed + arm, once. |
| **Legacy gate** | A queue written under the old rule; not armable. |
| **The board** | `general_harvest_board`, the singleton whose `baseline_n` is the cut. |
