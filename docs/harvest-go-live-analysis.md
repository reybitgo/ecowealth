# EcoWealth — Harvest go-live: why seeding and arming exist, and whether they can be automated

**Status:** analysis and agreed product rule, **closed by 26B–26H (2026-12-03)**. The decisions in §1a
are implemented; §1's findings are answered below and in `docs/general-harvest.md` §10.
**Date:** 2026-12-01. **Revised:** 2026-12-03 (the closure note at the end of §1).
**Audience:** the product owner, the developer and whoever signs off the Harvest go-live.
**Related:** [`qa/phase-20-team-harvest.md`](qa/phase-20-team-harvest.md),
[`qa/phase-21-general-harvest.md`](qa/phase-21-general-harvest.md),
[`qa/phase-24-document-issues.md`](qa/phase-24-document-issues.md),
[`runbook.md`](runbook.md), [`deploy.md`](deploy.md).

---

## 1. Executive summary

- The two bonuses do **not** fire on a package purchase. They fire on the creation of a member
  account, and "direct" means *any* account with `role = 'member'`, whatever its status or package.
  If the intended rule is "a successful package purchase", that is a design change that must be
  decided **before** a board is armed.
- The seed (`bin/harvest_queue_seed.php`) and the arm (`bin/general_harvest_arm.php`) are not
  schema bootstrap. They write the **go-live cut**: the line between history (recorded, never paid)
  and money payable from that instant. Skipping them either pays history retroactively or pays
  nothing at all.
- Both jobs are manual today because the cut is a business decision, and because `install.sql`
  deliberately ships unarmed/unseeded. On a **fresh install** that decision is trivial — nothing
  existed yet, so `N₀ = 0` — and automating it there is safe and recommended.
- On a **reset** the cut is not trivial (the database may be prepared for a restore/import), so the
  launch should be an explicit opt-in, not a default.
- The mismatch that threatens future ledger audits is **not** the manual step. It is state changes
  that bypass both jobs — above all, deleting members while the board is armed. QA24 already
  reproduced that: `wallet_reconcile.php` exited 1 on `board_bounds` and `ledger_vs_closed_form`
  after a member cleanup.
- Recommendation: automate seed + arm at fresh install (`N₀ = 0` only), keep reset pre-launch by
  default with an opt-in flag, add one orchestrated go-live command, and fix the member-deletion
  path so it can never leave the board inconsistent.

**Closed (26H, 2026-12-03).** Every finding above is implemented. D-26-1 = A and D-26-2 = C were
signed in 26A; 26B added the audit CLI whose numbers are the decision's evidence
(`bin/harvest_gate_audit.php`); 26C–26E moved qualification to activation approval and made the seed,
rebuild and arm read the same predicate; 26F added `GeneralHarvestLaunchService` and
`bin/general_harvest_launch.php` (the installer arms a fresh board at `N₀ = 0`, the first enable arms
an unarmed board, and the switch is the last write); 26G made the queue's FK `ON DELETE RESTRICT`, so
a queued member can be suspended but never deleted. The gate is the paid-package one agreed in §1a;
no page or job describes a registration hook.

---

## 1a. Agreed product rule (clarified 2026-12-01)

The gate is identical for both bonuses; only the pool differs.

| | Rule |
|---|---|
| **Entry gate** | The member is themself an **active buyer**, and has at least **3 directly sponsored active buyers**. |
| **Active buyer** | A member who has **successfully paid for a package**, by any channel: registration code, e-wallet, or a manually approved gcash/maya/bank payment. The proof is an **approved activation** (`activations.status = 'approved'`); `users.activated_at` is stamped at that approval. `member_status = 'active'` alone is **not** the test — a free `standard` registration is also `active` and has no package. The fact is **permanent**: there is no refund or reversal in Harvest, and a later suspension does not remove it from any count. |
| **Qualification instant** | The later of the member's own activation and the third direct's activation. |
| **Team Harvest pool** | The member's queued sponsor-tree descendants at any depth, **chronologically bounded**: only a descendant whose position is later than the member's fills a slot (the "qualified after me" rule). Qualification order governs, not hierarchy. |
| **General Harvest pool** | Every qualified member, system-wide, in qualification order (`seq = harvest_queue.id − 1`). |
| **Position order** | The **qualification instant** — the moment both conditions first hold (the later of the member's purchase and the third direct's purchase) — then member id. Purchase is a prerequisite, not a priority: an early buyer who qualifies late enters at the back. Positions are never renumbered. |

Two consequences the current code does not implement:

- Qualification must be evaluated **on activation approval** — for the newly active member as well
  as for their sponsor. A member who buys after registering, and a sponsor whose third direct buys
  later, must both be caught. The registration hook alone can see neither event.
- The seed and rebuild must reconstruct with the same predicate and the same ordering timestamp
  (`max(self activated_at, gate-th direct activated_at)`), or a reconstructed queue disagrees with
  the live path.

Resolved readings (2026-12-01):

- **No lapses.** A successful payment is permanent. Suspension afterwards changes neither the
  member's nor a direct's eligibility.
- **Chronology over hierarchy.** In the review's example, `B` qualifies at #1 and `A` at #2; `B`
  does **not** fill `A`'s Team Harvest matrix, because `B` qualified first. The queue is egalitarian
  in time, and an upline gets no priority over a downline that paid earlier.

This rule contradicts the documented D-02 ("a pending, inactive or suspended direct counts exactly
like an active one") and the tests that assert it. Adopting it is a deliberate reversal of that
decision, not a bug fix.

### 1b. The single event: activation approval

Every eligibility change in Harvest comes from one event: **a package payment is approved**. There
are no refunds, so nothing ever removes an active buyer, and a free or pending registration is not a
Harvest event at all.

On approval, inside the activation transaction, after `users.package_id`,
`member_status = 'active'` and `activated_at` are written:

1. **The buyer may qualify themselves.** They just became an active buyer; if they already hold
   ≥ 3 direct active buyers, they enter the queue now.
2. **The sponsor may qualify.** The buyer just became an active direct; if the sponsor is an active
   buyer and now holds ≥ 3 active directs, the sponsor enters now.
3. **Insert ancestors first.** When both qualify on the same event, insert the sponsor before the
   buyer. Otherwise the buyer's position would be earlier, and the "qualified after me" rule would
   permanently exclude them from the sponsor's matrix.
4. **Counters and Team Harvest.** Each new position increments every queued ancestor's `teammates`
   and evaluates the new member plus those ancestors for levels that just completed.
5. **General Harvest.** Settle each new position on the shared board (two new positions → two
   settlements).

The existing registration hook becomes a no-op for free/pending signups, and is redundant for
code/e-wallet signups because their activation runs in the same request. The activation hook is the
only trigger that matters. A package **upgrade** changes neither the buyer's nor the sponsor's
active-direct count, so it creates no second queue row (the unique key already prevents it).

### 1c. Can the admin be the anchor?

The admin account is **already** the structural anchor: `SponsorService::defaultSponsor()` resolves a
blank sponsor to `Member::primaryAdmin()`, and staff are excluded from the queue
(`qualifySponsor()` requires `role = 'member'`) and from commission eligibility (no
package/membership). An explicit "no commission for the anchor" guard is cheap belt-and-braces, but
use `primaryAdmin()` or a setting, not a hard-coded `user_id = 1`.

Making the admin a **queue node** — the General Harvest `seq = 0` anchor — is a different thing, and
it does not remove the need for a baseline:

- It shifts every member's `seq` by one. The ladder's thresholds (`threshold(0, L)` = 4, 13, 40 …)
  were defined with `seq 0` as the first qualified member; an unpaid admin at 0 makes the first
  paying member `seq 1`, whose staircase is 7, 22, 67 … . That re-prices the whole board.
- It gives the admin a `teammates` counter that every queued descendant increments, for a node that
  can never be paid.
- On a fresh database it is still a launch decision — `N₀ = 1` instead of `0` — and on an existing
  database it backfills nothing: members who qualified before the anchor are still missing, and
  blocks completed before it are still history that must be excluded.

The anchor can *name* the launch instant ("the anchor was created"), but the marker and the baseline
still have to be written at that instant. That is the automated launch in §7–§8 with a friendlier
name — not an alternative to it.

---

## 2. What the code actually does today

### 2.1 The trigger is registration, not purchase

`app/Services/RegistrationService.php` runs both hooks inside the registration transaction, after
the `users` row exists and after the optional code/e-wallet activation:

```php
(new TeamHarvestService($this->pdo))->onQualified((int) $sponsor['id']);   // line 231
(new GeneralHarvestService($this->pdo))->onQueueChanged();                 // line 239
```

There is no Harvest call on package purchase, activation, upgrade or shop order anywhere in
`system/app/`. A `standard` registration (active, no package) and a `pending` registration both
count, because `HarvestQueue::directs()` is:

```sql
SELECT COUNT(*) FROM users WHERE sponsor_id = ? AND role = 'member'
```

`member_status` and `package_id` are deliberately not read (the plan's D-02). The settings card's own
hint says so: *"A member enters the queue the moment this many direct member accounts have
registered."* (`AdminSettingsController::TEAM_HARVEST_FIELDS`).

The demo tree illustrates the consequence: `juan → maria → peter, sarah, david`, and `david` is
still pending. If the queue were seeded with that tree, `maria` would hold position #1 even though
one of her three directs has not paid.

This section describes the **current** behaviour. Section 1a is the agreed replacement: the member
must be an active buyer, the three directs must be active buyers, and the trigger must move to
activation approval.

### 2.2 Two bonuses, one queue, two different requirements

| | Team Harvest | General Harvest |
|---|---|---|
| Requirement | **3 direct member accounts** (setting `team_harvest_qualify_directs`, 1–10) | None of its own — it inherits the queue |
| Structure | Private 3×10 matrix built from the member's queued teammates | One shared board; node `seq = harvest_queue.id − 1` |
| Trigger to *enter* | A registration that makes the sponsor hold the gate | Same event (the queue row is the General Harvest node) |
| Trigger to *pay* | A level's block fills; stream must be enabled | A block on the shared board completes; stream enabled **and** board armed |
| History guard | `harvest_queue.baseline_n`; completed levels are written `status = 'baseline'`, never credited | `general_harvest_board.baseline_n` (`N₀`); completed blocks are written `status = 'baseline'`, never credited |

So "eligible to be put into the pipeline" describes Team Harvest's gate. General Harvest adds no
second gate; it is the shared board over the same pipeline.

Under the agreed rule (§1a) the two requirements stay identical — the member plus three direct
active buyers — and only the pool differs, which is exactly what this shared-queue architecture
already supports. The change is the predicate and the trigger, not a queue split.

### 2.3 The three state artifacts (and who writes them)

| Artifact | Meaning | Written by |
|---|---|---|
| `harvest_queue.id` | The position. Append-only, never renumbered, gaps are a defect. | `HarvestQueue::qualifySponsor()` (live), `seed()` (reconstruction), `rebuild(apply:true)` (append only) |
| `settings.team_harvest_ledger_since` | **Seed marker**, not a start date. Empty ⇒ unseeded, and the live hook is inert. | `HarvestQueue::seed()` only. The settings form cannot write it. |
| `general_harvest_board` | Singleton: `baseline_n` (`N₀`), `armed_at`, `armed_by`, `settled_n`, `ladder_hash`. | `GeneralHarvestService::arm()`; `DatabaseResetService` returns it to unarmed. |

Two derived rules follow from these:

- `seq = position − 1`, so a missing queue row does not merely delay a member — it shifts every
  later node's `seq` and therefore which board blocks they own.
- `settled_n` is a **position count**, not a money count. It starts at `N₀` and advances as the
  board settles.

### 2.4 The measurement: `bin/harvest_gate_audit.php` (read-only)

26B puts the spec's rule in one place — `HarvestQueue::isActiveBuyer()`, `activeDirects()`,
`qualificationInstant()` and `qualifies()` — and ships the audit that prints what the rule would do
before any live path reads it. The audit is a read: no queue row, counter, award, wallet movement or
lock a live path waits on.

Per member it prints: active buyer (yes/no), direct active buyers, the qualification instant, whether
a position is held, and whether the new rule would queue them. Then it prints the **difference**:

| Verdict | Meaning |
|---|---|
| `missing` | would qualify under the rule and holds no position |
| `extra` | holds a position and would not qualify (not a buyer, or below the gate, or not a member) |
| `instant` | holds a position and qualifies, but `qualified_at` is not the qualification instant |

Exit codes: `0` no difference, `1` a difference, `2` environment (an unreachable database or missing
tables). Two runs against the same data are byte-identical and sorted by member id.

Recorded evidence (`docs/qa/evidence/phase-26/audit/`):

| Copy | Accounts | Active buyers | Would qualify | Queued | Difference | Exit |
|---|---|---|---|---|---|---|
| Development (`ecowealth_sneat`), 26A | 3 | 0 | 0 | 0 | 0 / 0 / 0 | 0 |
| Fixture copy (`ecowealth_sneat_test`), 26A | 19 | 11 | 2 | 2 | 1 missing / 1 extra / 1 instant | 1 |
| Development, 26B | 3 | 0 | 0 | 0 | 0 / 0 / 0 | 0 |
| Fixture copy, 26B (seeded baseline) | 7 | 0 | 0 | 0 | 0 / 0 / 0 | 0 |

The 26A difference is why D-26-2 = C rather than A or B: a fixture queue can be off in all three
ways, and only a fresh board (`N₀ = 0`) or a reset-then-arm makes it true. The 26B reconciliation of
the two buyer proofs (`predicate-reconcile-2026-12-02.json`) found the four paid demo rows carry
`package_id` and `activated_at` with **no** approved activation: the column proof alone would count
them as buyers, the activation proof does not. Spec §2 settles it in favour of the approved
activation, which is what the predicate and the audit read. `member_status` is never consulted — the
suspend path writes only `member_status` and `is_active` — so a suspended buyer still counts.

The qualification instant is the **first** approved purchase, not `users.activated_at` alone.
`ActivationService::complete()` rewrites that column on every completion, so an upgrade would
otherwise move the instant; an upgrade is not an eligibility event (P26B-T15). `activeDirects()`
orders by the same first purchase, so the gate-th direct is the third buyer by purchase, not by a
later upgrade.

Run the audit before a decision, after 26E and at go-live. It is not a repair tool: positions are
never renumbered or moved by 26B.

---

## 3. Why the seed exists

`HarvestQueue::seed()` reconstructs positions for members who already hold the gate, sets every
row's `teammates`, sets `baseline_n = teammates` on the rows it creates, writes the marker, and
writes one `harvest.seed` audit row — all in one transaction.

Without it, on a database that already has members:

1. **Every already-qualified member is missing from the queue for ever.** Positions cannot be
   rebuilt without renumbering, which the design forbids, so the only future repair is appending
   them behind everyone who registered after deployment.
2. **General Harvest's arithmetic is wrong.** Because `seq = id − 1`, a missing row means every
   later node holds the wrong seq, and the shared board's blocks are assigned to the wrong people.
3. **The hook would run ahead of history.** `qualifySponsor()` returns `null` while the marker is
   empty. That interlock exists so a deploy cannot append *new* qualifiers before the pre-existing
   network has been reconstructed.
4. **There is no no-retroactive-pay line.** `baseline_n` is what lets Team Harvest write levels
   already complete at go-live as `baseline` (recorded, `ledger_id NULL`, enforced by a CHECK) and
   never credit them. Without the baseline the engine refuses (`unseeded`); with a late baseline it
   quietly classifies real earnings as history.

The seed is idempotent: a second real run is refused, `--force` appends only missing members, and
`--rebuild --apply` repairs counters and appends gate holders without renumbering.

---

## 4. Why the arm exists

`GeneralHarvestService::arm()` is the General Harvest equivalent of `baseline_n`:

- It reads `N₀` — the queue length, requiring `COUNT(*) = MAX(id)`.
- It writes one `baseline` row per already-completed block, for **all ten levels**
  (`seq = 0 … qFor(L, N₀)`), each with `ledger_id NULL`.
- It sets `baseline_n = N₀`, `armed_at`, `armed_by`, `settled_n = N₀`, `ladder_hash`, and writes
  one `general_harvest.arm` audit row.
- It freezes the ten amounts (D-23): `GeneralHarvestLevel` refuses a ladder save while the board is
  armed.

The refusals, in order (`GeneralHarvestService::plan()`, lines 1693–1736): stream enabled, already
armed, unseeded queue, any level priced at zero, non-gapless queue. There is no `--force`.

Without an arm, `settle()` returns `['state' => 'unarmed']` and **nothing ever pays**. With a late
arm, every block completed since deployment becomes `baseline` and is never paid. This is the
central operational risk of keeping the arm manual on a fresh network: a quiet, permanent
underpayment that looks correct in the ledger because it was recorded as `baseline`.

At `N₀ = 0` the arm writes **zero** baseline rows (`paid(L, 0) = 0` for every level), stores the
reference ladder's hash, and settles nothing. That state is trivially auditable: `boardTotal(0) = 0`,
no `general_harvest_awards` rows, and the next position (#1) is payable.

---

## 5. Why both jobs are manual today

The design intent is documented in the phase packs and the runbook: configure → seed → arm → enable.

1. **The cut is money.** On an existing network the dry run prints the *excluded* amount — what the
   network had already earned and will never be paid. No installer can make that call.
2. **The bundle must ship inert.** `install.sql` is the restore artifact. It deliberately seeds an
   unarmed board and an empty marker; `DatabaseInstaller` asserts exactly that
   (`app/Services/DatabaseInstaller.php:1062-1089`), and `InstallTest`, `DbResetTest`, QA20A-08,
   QA20C-08 and QA21A-08 pin it. Auto-arming inside the bundle would make every restore launch a
   network before anyone inspected it.
3. **The reset is also the restore preparation.** `DatabaseResetService` empties the queue and the
   awards, returns the board to unarmed and clears the marker (`:1102-1124`, `:1214-1216`). A reset
   followed by an import must stay unlaunched until the imported tree has been inspected.
4. **The seed has decision flags an installer cannot choose for the operator:** `--by-id` for
   imported/backdated trees, `--force` to append into a non-empty queue, `--rebuild --apply` to
   repair counters.
5. **The ordering is enforced, not incidental.** Arming while enabled is refused; arming unseeded is
   refused; the web seed refuses a non-empty queue (only the CLI may append with `--force`).

There is already a UI path: superadmin **Settings → Harvest go-live**
(`POST /admin/settings/harvest`, actions `seed` and `arm`, `AdminSettingsController:1010-1127`), with
stale-form fingerprints. It does not remove the decision, but a terminal is not required on shared
hosting.

---

## 6. The real mismatch classes (what actually threatens the ledger audit)

The manual step is not what breaks reconciliation. These do:

| Class | How it happens | Evidence |
|---|---|---|
| **Member deletion while armed** | `users` delete cascades `harvest_queue` and `general_harvest_awards`, but `general_harvest_board` is a singleton and stays armed. `settled_n` then exceeds `N`, and the credited total no longer equals `boardTotal(settled_n) − boardTotal(baseline_n)`. | QA24-18 / DOC-01: board `baseline_n = 0, settled_n = 8, N = 0`; reconcile exited 1 on `ledger_vs_closed_form` and `board_bounds`. |
| **Marker left set after a cleanup** | Deleting the queue by hand without clearing `team_harvest_ledger_since` leaves the copy marked as live. | DOC-14. Resolved by running the business reset. |
| **Restore onto an unlaunched database** | Queue rows exist but the marker is empty ⇒ the hook is silently inert and the queue stops growing. No money mismatch, but positions stop being assigned. | `qualifySponsor()` returns `null` when `seeded()` is false. |
| **Partial / late seed** | Members appended by a later `--force` sit behind everyone; not a ledger mismatch, but a permanent fairness defect. | `seed()` appends only; `rebuild()` never renumbers. |
| **Ladder edited after the arm** | A stored amount no longer matches what the arm froze. | Migration `028` adds `general_harvest_board.ladder_hash`; `adoptLadder` exists only for boards armed before the digest. |

`GeneralHarvestService::reconcile()` already checks all the General Harvest invariants (ledger vs
wallet, ledger vs closed form, baseline vs `boardTotal(N₀)`, `baseline` rows without `ledger_id`,
credit links, orphan credits, per-level prefixes, board bounds). Both Harvest reconcilers also run in
`DatabaseResetService::verify()` (`:1782-1790`). The gap is not detection; it is that a member delete
is allowed to create the inconsistency in the first place.

---

## 7. Can install/reset automate seed + arm?

| Scenario | Safe? | Recommended behaviour |
|---|---|---|
| **Fresh install, no members** (`db_install.php`, default) | **Yes** | Seed, then arm, with `trigger = install`. Marker = install instant, `N₀ = 0`, `settled_n = 0`, zero baseline rows, ladder hash of the reference ladder. Every position from #1 is payable. |
| **Install with `--with-demo`** (5 members) | **No** | Under the agreed gate `maria` holds only two active buyers (`peter`, `sarah`; `david` has no package), so nothing would queue — but the database has members, so the cut is no longer trivial. Leave `unlaunched` and print the go-live command. |
| **Business reset** | **Only opt-in** | Default stays `unlaunched` (documented contract and tests). Add `--harvest-go-live`; refuse it together with `--demo`. |
| **Migration of an existing database** | **Never** | The cut is the excluded money. Migration `025`/`028` must leave the board unarmed; a human runs the previewed go-live. |

Why fresh install is different: the queue is empty and `N₀ = 0`, so the "business decision" is a
tautology. The dry run would print zero excluded money and zero baseline rows. Automating it removes
the only case where waiting costs real money.

---

## 8. Implementation plan

### Step 0 — Adopt the agreed gate (blocking)

Section 1a is the specification. Implement it as one change before any arm:

- **Predicate.** One shared helper, `HarvestQueue::isActiveBuyer(int $userId)`, defined as "has an
  approved activation" (the authoritative row), with `users.activated_at` / `package_id` as the
  denormalised fast path. `HarvestQueue::verify()` reconciles the two so a hand-set package cannot
  count without the payment record. The fact is permanent: `member_status` is never consulted, so a
  suspended buyer still counts.
- **Counts.** `directs()`, `directRows()`, `candidatesFrom()` and `qualifySponsor()` use the helper
  for **both** the member and each direct. `forest()` must also load each member's activation
  instant, so the gate-th direct is chosen by `activated_at`, not `created_at`.
- **Trigger.** Call the Harvest hook from `ActivationService` immediately after the approval
  `UPDATE` (inside the activation transaction), for the newly active member **and** their sponsor.
  Keep the registration hook: code/e-wallet activations happen inline at registration, and
  `qualifySponsor()` is idempotent. Section 1b gives the exact order; the ancestor-first rule in
  step 3 is the one that must not be missed.
- **Timestamp.** `qualified_at` = `max(member activated_at, gate-th direct activated_at)`; the seed
  orders by the same value.
- **Matrix.** Keep the chronological rule in `countTeammates()` / `recountFrom()`: only queued
  descendants with a position **later** than the member's count toward `n`. "Whole queued downline"
  is bounded by that rule; an earlier position never fills the upline's matrix.
- **Copy.** The settings hint (`AdminSettingsController::TEAM_HARVEST_FIELDS`) still says "the moment
  this many direct member accounts have registered"; it, the seed/rebuild reports and the admin
  copy must say "direct active buyers". `directs_at_qualification` keeps its column and meaning,
  but now counts active buyers.
- **Data.** A queue built under the old predicate is invalid and cannot be repaired by appending
  rows. If nothing has been paid and the board is unarmed, a business reset (or truncating the queue
  and awards) followed by a fresh seed is the clean path. If money has been paid, it stands; reset
  and re-baseline after the gate is in force.

This is the largest item in the plan: it reverses D-02, touches the activation path, and rewrites
every Harvest fixture — the existing tests create free directs and expect them to count.

Steps 1–6 below are independent of this change.

### Step 1 — One orchestrated go-live primitive

- Add `bin/harvest_go_live.php` and a matching service method used by the existing Settings card.
- Order: preflight (`HarvestQueue::seed(true)` dry run + `GeneralHarvestService::assertArmable()`),
  print both decisions (gate holders, positions, `N₀`, per-level baseline rows, excluded amount),
  then seed, then arm.
- Flags: `--dry-run`, `--seed-only`, `--by-id`, `--force`, `--json`.
- Keep the two existing transactions; do not merge them. A ladder refusal after a correct seed must
  leave the valid intermediate state `seeded` (marker set, board unarmed, `settle()` returns
  `unarmed`), not roll the seed back.
- Write one parent `harvest.go_live` audit row carrying both audit ids and the trigger
  (`cli` / `web` / `install` / `reset`).

### Step 2 — `db_install.php` launches a fresh install

- After `DatabaseInstaller` succeeds, **and only when `members_rows = 0` and the queue is empty**,
  run Step 1 with trigger `install`.
- Print one line: `harvest: launched — N₀ = 0, ladder frozen (hash …), marker <instant>`.
- Skip with `--with-demo` and print the go-live command.
- `DatabaseInstaller`'s board check currently asserts "unarmed". It must accept the legitimate
  `armed at N₀ = 0` state, or the installer should report the launched state separately after its
  own verification. `--check` must remain shape-only and must never launch anything.
- Do not change `install.sql`: the bundle stays inert so restores and migrations do not auto-launch.

### Step 3 — `db_reset.php` opt-in launch

- Default unchanged: queue and awards empty, board unarmed, marker cleared.
- Add `--harvest-go-live`: after the reset verifies, run Step 1 with trigger `reset`. Refuse the
  combination with `--demo`.
- Record the launch instant and both audit rows so the reset-then-launch sequence reads as one event.

### Step 4 — Make member deletion safe

Choose one policy and enforce it in the member-delete path (never by hand-editing the board):

- **Block:** refuse to delete a member who holds a queue position while the board is armed, with a
  message that names the business reset.
- **Unarm with audit:** if the deletion would break board bounds, return the board to unarmed, clear
  the marker, keep every credited award and wallet movement, and write one
  `general_harvest.board.reset` row with before/after.

Blocking is safest for audit; unarming is more usable. Either way, a delete must never be able to
leave `wallet_reconcile.php` exiting 1.

### Step 5 — One visible state, reused everywhere

Expose exactly one status, derived from the existing reconcilers:

| State | Condition |
|---|---|
| `unlaunched` | marker empty, board unarmed, queue empty |
| `seeded` | marker set, board unarmed |
| `launched` | marker set, board armed |
| `inconsistent` | armed without marker, `baseline_n > N`, `settled_n > N`, queue non-empty without marker, baseline total ≠ `boardTotal(N₀)` |

Surface it in Settings → Harvest go-live, the `db_install` / `db_reset` report, and
`bin/wallet_reconcile.php`. Do not add a second source of truth: `GeneralHarvestService::reconcile()`
and `HarvestQueue::verify()` remain the authorities.

### Step 6 — Tests and documentation

| Area | Change |
|---|---|
| `InstallTest` | Fresh install → `launched`, `baseline_n = 0`, zero awards, reconcile clean; `--with-demo` → `unlaunched` |
| `DbResetTest` | Default stays `unlaunched`; `--harvest-go-live` → launched at zero; reset + demo + launch refused |
| New `HarvestGoLiveTest` | Ordering, refusal propagation, `seeded` intermediate, audit rows and triggers |
| `MigrationTest` | `024 → 025 → 028` never arms and never seeds |
| Delete path | A member delete cannot leave `board_bounds` broken |
| Docs | `runbook.md` (go-live order and rollback), `deploy.md` (settings/seed/arm rows), `README.md`, and new checks appended to the phase-20/21 QA packs (never rewritten) |

### Acceptance criteria

- `php bin/db_install.php` on an empty schema ends `launched`, `N₀ = 0`, zero `baseline` rows, and
  `wallet_reconcile.php` exits 0.
- `php bin/db_install.php --with-demo` ends `unlaunched` and prints the launch command.
- `php bin/db_reset.php --force --confirm=…` stays `unlaunched`; with `--harvest-go-live` it ends
  `launched` at zero.
- A migrated production-shaped database is untouched by install/migration and needs the explicit
  go-live command.
- Deleting a member can no longer make reconciliation fail on `board_bounds`.
- The full PHP suite and the smoke suite pass, with counts updated in the phase packs.

---

## 9. Agreed rule and remaining open items

Settled on 2026-12-01:

1. The member themself must be an active buyer to enter the queue.
2. "Active" means the package was successfully paid for. For gcash/maya that is the admin's approval
   of the proof; for codes and e-wallet it is the inline approval. Any purchase channel counts.
3. **No refunds or reversals.** A successful payment is permanent. A later suspension does not
   remove the member or the direct from any Harvest count.
4. Team Harvest's pool is the queued sponsor-tree downline at any depth, bounded by the chronological
   rule: only positions **later** than the member's fill the matrix. The review's example is the
   intended outcome — `B` qualifies at #1, `A` at #2, and `B` does not fill `A`'s matrix.
5. **Predicate authority:** an approved `activations` row (with `users.activated_at` as its copy) is
   the source of truth. `member_status = 'active'` is not used — a free `standard` registration is
   also active and has no package.
6. Fresh-install launch at `N₀ = 0`, reset with `--harvest-go-live`, and the member-delete policy
   stay as proposed in §7–§8; they need a go-ahead, not a design decision.

**Ordering — settled (2026-12-01).** Qualification order governs: the position is assigned when both
conditions first hold, never by purchase date. In the `A`/`B` example, `B` is #1 and `A` enters at #2
in December; an early buyer who qualifies late does not jump ahead. This is the append-only model —
no reordering, no board rebuild and no award reversal.

Nothing semantic remains open. The next step is the go-ahead on §7–§8 (fresh-install auto-launch,
reset opt-in, member-delete policy) and then Step 0.

---

## 10. Non-goals

- No money is repaired by this plan. Every credited award and wallet movement stands.
- No position is ever renumbered.
- No change to `install.sql` or to the bundle's inert defaults.
- No change to the ladder ceilings, the block arithmetic or the settlement engine.

---

## 11. Reference index

| Topic | Where |
|---|---|
| The live hooks | `system/app/Services/RegistrationService.php:231`, `:239` |
| Activation approval (sets `package_id`, `member_status`, `activated_at`) | `system/app/Services/ActivationService.php` (the approval `UPDATE`, then the commission/binary hooks) |
| Activation schema (`status`, `reviewed_at`) | `system/database/schema.sql` → `activations` |
| Queue, gate, recount, seed, rebuild | `system/app/Models/HarvestQueue.php` |
| Gate audit (read-only, `--json`/`--summary`/`--limit`) | `system/bin/harvest_gate_audit.php`; evidence in `docs/qa/evidence/phase-26/audit/` |
| Seed job | `system/bin/harvest_queue_seed.php`, `HarvestQueue::seed()` |
| Arm, refusals, plan, settle | `system/app/Services/GeneralHarvestService.php` |
| Board arithmetic (`paid`, `qFor`, `boardTotal`) | `system/app/Models/GeneralHarvestLevel.php` |
| Reset behaviour and verification | `system/app/Services/DatabaseResetService.php:1102-1124`, `:1214-1216`, `:1782-1790` |
| Install's "board must ship unarmed" check | `system/app/Services/DatabaseInstaller.php:1062-1089` |
| Settings / go-live card | `system/app/Controllers/AdminSettingsController.php:886-1127` |
| Team Harvest schema and seed defaults | `system/database/migrations/024_team_harvest.sql` |
| General Harvest schema, board singleton | `system/database/migrations/025_general_harvest.sql` |
| Ladder fingerprint | `system/database/migrations/028_general_harvest_ladder_hash.sql` |
| Observed board inconsistency | `docs/qa/phase-24-document-issues.md` (DOC-01, DOC-14) |
| Manual gates | `docs/qa/phase-20-team-harvest.md` (sections C–D), `docs/qa/phase-21-general-harvest.md` (sections C–D) |
