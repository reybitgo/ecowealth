# Team Harvest — the complete flow

**Scope:** Team Harvest only. General Harvest is separate and is described in
`docs/general-harvest.md`. Both streams share **one** qualified-member queue (`harvest_queue`), **one**
seed and **one** activation event; this document covers the Team side.
**Status:** **released** (27E, 2026-12-04). The engine is the 26H as-built record: the installer
seeds and arms a fresh board, and the first General Harvest enable launches an unarmed one (D-26-2 =
C). §5.2 is the repair and CLI path. The trigger is activation approval (26C), a registration writes
nothing (26D), and a queued member is suspended, never deleted (26G). §10 is the finished state;
§10.1 is the record of the 27B copy fix (closed 2026-12-03), released at 27E with `APP_PHASE = 27`.
**Audience:** owner/operator, admin, QA.
**Related:** `docs/general-harvest.md` (the shared gate and the General board),
`docs/phase-26-general-harvest-launch.md` (the go-live plan that shipped the shared trigger, gate and
seed), `docs/harvest-go-live-analysis.md` (decisions and gap analysis),
`docs/qa/phase-20-team-harvest.md` (the QA contract), `docs/qa/phase-24-document-issues.md` (DOC-01,
DOC-14).

---

## 0. The model in one page

Team Harvest is a **private 3×10 matrix** for each qualified member, filled by that member's
downline who qualify **after** them.

- The only state that matters is **`teammates`**: the number of queued members below you, at any
  depth, whose queue position is **later** than yours.
- Level 1 fills with **3** teammates; level 2 with **9 more** (12 total); level 3 with **27 more**
  (39 total); and so on. Level `L` needs `3^L` teammates and completes at
  `(3^(L+1) − 3) / 2` teammates.
- A level pays **once**, only when its block is **completely full**. A partial block pays nothing.
- The matrix is a **display over the ordered roster**, not a stored tree. The first `n` teammates
  occupy slots 0 … `n−1`; the slot-to-level and placed-under values are derived from `n` and the
  roster order.
- The package purchase is only the **entry gate**. After that, no purchase — yours or your
  teammates' — fills a slot. Buying more does not advance the matrix.
- Team Harvest does **not** have a board, a global `settled_n`, or an arm. Its cut is the shared
  queue seed plus each member's immutable `baseline_n`.

In one line: *package paid → member qualifies → position in the shared queue → every queued
ancestor's `teammates` counter moves +1 → the member's own counter fills its levels → each full
level pays once*.

### 0.1 Why Team is simpler than it looks

- **One integer per member:** `teammates`. No matrix tree, no legs, no spillover, no placement
  engine, no per-slot rows.
- **One formula:** `threshold(L) = (3^(L+1) − 3) / 2`; the slots are `3^L`.
- **One write per qualification:** increment the counter of every queued ancestor whose position is
  smaller, then evaluate exactly those ancestors.
- **One ledger row per level:** `(user_id, level)` is unique. The pure function
  `earnedFor(teammates)` is the specification at a given ladder; the award rows are the cache/audit
  of it.
- **No board and no clock:** `openLiability()` is derived from the counters and the awards. The
  catch-up evaluates all queued members; there is no `settled_n` to advance.
- **No monthly close:** Team is state-based, not cron-based. The matrix does not care about the
  calendar.

The hard part is not the matrix. It is the **shared qualification event**, the **baseline cut**, and
the **idempotent award**. Those are the same for General and Team; this document focuses on the Team
side of them.

---

## 1. Ground state: what "receiving mode" means

"Receiving mode" is a property of the **stream**, not of a member. Team is in receiving mode when the
shared queue is **seeded** and `team_harvest_enabled` is **on**. There is no per-member switch and no
claim button.

### 1.1 The states

| State | Queue marker (`team_harvest_ledger_since`) | Team stream (`team_harvest_enabled`) | A new qualification does | Can a bonus be paid? |
|---|---|---|---|---|
| **Unseeded** | empty | off or on | the Hook is inert — `qualifySponsor()` returns `null` | no |
| **Seeded, off** | set | off | appends a queue row; increments ancestors' counters; writes no award | no, until enabled |
| **Receiving** | set | on | appends, increments, and evaluates the affected ancestors | yes, when a block is full |
| **Broken** | empty | on | evaluation refuses (`unseeded`) | no |

The settings card shows the same four ideas as `unseeded`, `seeded_off`, `seeded_on` and `backlog`.
`backlog` means: the stream is on, but some completed levels above the baseline have no award row yet
— run the catch-up.

### 1.2 The seed is the cut

The shared seed (`bin/harvest_queue_seed.php`) does three things that matter to Team:

1. It reconstructs the queue for the existing tree.
2. It writes each new row's `baseline_n = teammates` at that instant — the member's counter at
   go-live. An existing row keeps the baseline it was written with.
3. It writes `team_harvest_ledger_since`, the go-live instant. While that marker is empty, the Hook
   is inert.

A level whose threshold is **at or below** `baseline_n` was already complete before go-live. It is
recorded as a `baseline` award and **never paid**. That is the only permanent exclusion.

There is **no Team arm**. The seed is the cut, and it is shared with General. General additionally
has an arm; seeding alone does not arm General. If General is armed later than the seed, General's
baseline is later than Team's; see §7.5.

### 1.3 The baseline rows are written by the engine

The seed **reports** the baseline (levels, amount, members) but does not write Team award rows. The
Team award engine writes each `baseline` row the first time it evaluates a member whose
`threshold ≤ baseline_n` and who has no row yet.

Operationally:

- seed → enable → run `bin/team_harvest_catchup.php`.
- The catch-up writes the baseline rows and pays the post-baseline levels that are already complete.
- Until that first evaluation, a pre-go-live level may not yet show **Before go-live** on the member
  card. The catch-up (and its `--doctor`) is the readiness check.

### 1.4 Off is a pause, not a forfeit

With the queue seeded:

- turning the stream **off** writes no award, but qualifications still append rows and still move
  the ancestors' `teammates` counters;
- when the stream is turned **on**, the catch-up evaluates every queued member and writes the
  backlog — every level complete above the baseline is paid, once;
- the only money that cannot be recovered is a level already complete **at or before** the
  member's `baseline_n`.

### 1.5 Fresh install

At `N = 0` there are no queue rows and no baselines. The first qualified member has `teammates = 0`;
their level 1 needs the next **3** qualified downline. The first Team level becomes payable when the
third such teammate qualifies — not at three registrations, and not at three directs. The three teammates
do not have to be direct sponsees; they only have to be in the member's downline and qualify after
them.

---

## 2. Routes to a successful package payment

Team and General share the **same gate**, so the payment routes are identical. They are repeated here
because Team cannot pay anyone who has not passed the gate.

Everything starts with a **successfully paid package**. The proof is an `activations` row that is
`approved`, carries the package, and has `activated_at` set. `member_status = 'active'` alone is not
proof: free `standard` accounts are active with no package.

| Route | How the package is paid | When the member becomes a buyer |
|---|---|---|
| **Registration code** | a prepaid code is validated and consumed at signup | when the code activation is approved |
| **E-wallet** | the wallet is debited at signup/activation | when the debit succeeds and the activation is approved |
| **GCash / Maya / bank (manual)** | the member submits a reference and proof; an admin verifies | only when the admin **approves**, and the activation is completed |
| **Later activation** | a pending or free-standard account pays afterwards (manual, code or e-wallet) | same as the route used |
| **Upgrade / additional package** | payment for another package | already a buyer; no new eligibility event |
| **Rejected / cancelled / expired** | no successful payment | not a buyer |
| **Free standard registration** | no package | `member_status = 'active'` but no package — does not count |

**What counts:** an approved activation with a package; the package may be bought by any of the
routes above. A code counts, a wallet debit counts, a manually approved GCash/Maya/bank payment
counts.

**What does not count:** a submitted proof; a `pending_review` activation; an admin flipping
`member_status` to `active` without an approved activation; a free standard account; an upgrade by
an already-active member (no new queue event); a suspended member buying a new activation (refused).

**Permanence:** Harvest has no refunds or reversals. A paid package stays paid; a later suspension
does not erase the purchase, the position or the awards already credited. A paid direct still counts
toward their sponsor's three even if later suspended. A suspended member cannot buy a **new**
package, but what was already paid stays.

**After the gate, Team ignores purchases.** `PURCHASES_COPY` says both halves: the package is the
entry gate, and once you qualify no purchase — yours or your teammates' — fills a slot. The package
is the entry ticket; repeat purchases fill nothing.

**Copy defect (closed, 27B 2026-12-03):** the card used to read "This bonus does not depend on any
purchase — yours or your teammates'." It was true of the matrix after qualification but not of the
gate — the member's package and the directs' packages are purchases, and the package is required to
enter at all. 27B corrected the constant, the two earnings FAQ answers, the two progress cards, the
dashboard card, the admin member card, the admin queue card, the admin report and the three `X of Y`
count sentences, and added `TeamHarvestCopyTest` so the registration rule cannot return. The record
is §10.1.

---

## 3. Qualification and the shared queue

### 3.1 The gate

A member enters the queue only when **both** are true:

1. **They are an active buyer themselves** — their own package is paid (approved activation).
2. **They have at least 3 directly sponsored active buyers** — three distinct members with
   `sponsor_id` equal to them, `role = 'member'`, each with a paid package.

The three directs are **immediate directs**, not the whole downline. They do not have to be
qualified themselves; they only have to be active buyers. The member's own purchase does not count as
one of the three. Staff and admin accounts never count and are never queued.

Team has **no separate gate**. `team_harvest_qualify_directs` (1–10, default 3) is the **count** in
that shared gate — how many direct active buyers a member needs — read once by
`HarvestQueue::gateCount()`. It is not a second rule: the live trigger, the seed and the rebuild all
call `qualifies()` and `qualificationInstant()`. Do not run one gate for Team and another for
General.

### 3.2 When the gate is checked

On every successful **first activation** — a member becoming an active buyer; an upgrade is not an
eligibility event — after the package is applied:

1. Check the **buyer**. They just became an active buyer; if they now have three active directs, they
   qualify.
2. Check the **buyer's sponsor**. The buyer may be the sponsor's third active direct; if so, the
   sponsor now qualifies.
3. If both qualify in the same event, insert the **ancestor first** (sponsor, then buyer).

This ordering is not cosmetic for Team. When the buyer C is inserted after the sponsor B, C is a
queued downline with a **later** position than B, so `incrementAncestors(C, posC)` moves B's
`teammates` counter by one. If C were inserted first, B would not count C as a teammate at all. The
sponsor must precede the buyer, always.

No other event changes the counts. An upgrade by an existing buyer does not add a direct (they were
already active) and does not create a queue row.

The check is idempotent: `harvest_queue.user_id` is unique. If the member is already queued, the Hook
does nothing.

### 3.3 The qualification instant and the order

`qualified_at` is the moment the gate was met — the **last of the four required purchases** (the
member's own activation and the third direct's activation). It is not the registration date, and not
the date of the first purchase.

Ordering is **qualification order, append-only**:

- the queue is ordered by `qualified_at`;
- exact ties are broken by insertion order (ancestor first);
- positions never renumber;
- a late qualifier goes to the **back**, even if they bought earlier.

`position = harvest_queue.id` (1-based). Team compares positions; it does not need a separate
`seq = id − 1`.

The live path and the seed both use the **activation** timestamps (26C/26E): the later of the member's
first approved purchase and the gate-th direct active buyer's first approved purchase. A member who
paid late but registered early is ordered by the payment, not the registration.

### 3.4 The teammate counter

When a member qualifies at position `P`, the queue increments the `teammates` counter of every
**queued ancestor** whose position is **smaller than `P`**:

- the sponsor chain is walked from the new member upward, at any depth;
- only ancestors already in `harvest_queue` move;
- an ancestor who is not queued does not have a matrix and is not touched;
- an ancestor whose position is **greater** than `P` (they qualified later) is not touched — the new
  member qualified before them, so they are not a teammate of that ancestor.

This is the `counts()` rule from the simulator and from `HarvestQueue::incrementAncestors()`:

```
for each queued ancestor A of the newcomer:
    if A.position < newcomer.position:
        A.teammates += 1
```

The newcomer's own `teammates` starts at 0. Their downline who qualified before them are **not**
teammates, even if they are direct sponsees. Only later positions count.

### 3.5 The gate's three directs are not the matrix's three teammates

This is the distinction members ask about most:

| | Gate (3 direct active buyers) | Team matrix (level 1: 3 teammates) |
|---|---|---|
| Who | immediate `sponsor_id` directs | any downline, at any depth |
| What they need | a paid package; qualification is irrelevant | they must be **in the queue** (qualified) |
| Timing | before the member qualifies | **after** the member's queue position |
| Number | at least 3 to enter | 3 for level 1, 9 more for level 2, 27 more for level 3 … |

A direct active buyer who never qualifies is not a teammate. A direct who qualified **before** the
member is not a teammate. A direct who qualifies **after** the member is. A member at depth 5 can be
teammate #1 while a direct sponsee is not in the matrix at all.

### 3.6 The Hook must be synchronous

Team's counter is order-sensitive: a qualification event must increment the ancestors **in the same
transaction** that appends the queue row. If the event is processed later, after newer members have
already qualified, the append-only queue can no longer place the member in true qualification order,
and the ancestors' counters become wrong in a way that cannot be repaired by moving a row.

Rules:

- the queue append, the ancestor increments and the Team evaluation belong to the **activation's
  transaction**;
- a failed counter or evaluation rolls the activation back, not into a half-written queue;
- a repair job may **append missing** members at the back (`--rebuild --apply`), but it must never
  renumber or move an existing position;
- do not run an out-of-order backfill that appends old qualifications after newer ones and calls that
  "qualification order." That is processing order, and it changes both the matrix and the counters.

---

## 4. The matrix and the commission

### 4.1 The arithmetic

For a member with `n = teammates`:

```
slots(L)     = 3^L
threshold(L) = (3^(L+1) − 3) / 2          # 3, 12, 39, 120 … 88,572
start(L)     = threshold(L) − slots(L)    # 0, 3, 12, 39, 120 …
filled(L)    = clamp(n − start(L), 0, slots(L))
paid(L)      = n >= threshold(L)
```

| Level | Slots | Starts at teammate # | Completes at `n =` | Amount | Cumulative |
|---|---:|---:|---:|---:|---:|
| 1 | 3 | 1 | 3 | ₱1,000 | ₱1,000 |
| 2 | 9 | 4 | 12 | ₱2,000 | ₱3,000 |
| 3 | 27 | 13 | 39 | ₱4,000 | ₱7,000 |
| 4 | 81 | 40 | 120 | ₱6,000 | ₱13,000 |
| 5 | 243 | 121 | 363 | ₱12,000 | ₱25,000 |
| 6 | 729 | 364 | 1,092 | ₱50,000 | ₱75,000 |
| 7 | 2,187 | 1,093 | 3,279 | ₱120,000 | ₱195,000 |
| 8 | 6,561 | 3,280 | 9,840 | ₱200,000 | ₱395,000 |
| 9 | 19,683 | 9,841 | 29,523 | ₱1,200,000 | ₱1,595,000 |
| 10 | 59,049 | 29,524 | 88,572 | ₱3,500,000 | **₱5,095,000** |

The first Team money is at **3 teammates** (not 4 — Team has no shared apex; the member is the root of
their own matrix). Level 10 completes at 88,572, one fewer than General's 88,573, because Team's
level-1 block starts at teammate #1 rather than queue position #2.

`earnedFor(n)` is the pure function over the ladder:

- `earnedFor(2) = 0`
- `earnedFor(3) = 1,000`
- `earnedFor(12) = 3,000`
- `earnedFor(39) = 7,000`
- `earnedFor(88,571) = 1,595,000` (the last teammate is missing)
- `earnedFor(88,572) = 5,095,000`

### 4.2 The matrix is a display, not a stored tree

The member's roster is their **downline in queue order** (descendants with a later position). The first
`n` of them fill the matrix:

- slot `s` is 0-based; slots 0–2 are level 1, 3–11 are level 2, 12–38 are level 3, and so on;
- slot `s` is placed under the member for `s < 3`; otherwise under `roster[floor(s / 3) − 1]`;
- the level of slot `s` is the level whose `start ≤ s < start + slots`.

Nothing in that is stored as a tree. The engine stores the **counter** and the **roster order**; the
card derives the slots. This is the same simplification as General's virtual tree: the matrix is the
formula, not a data structure.

### 4.3 The award rule

For each evaluated member, for `L = 1 … max_levels`:

1. `n < threshold(L)` → stop; deeper levels cannot be complete.
2. `threshold(L) <= baseline_n` → write a `baseline` row if absent; **never pay** (even if the amount
   is zero — this locks the pre-go-live level against a later raise).
3. An award row already exists for `(member, L)` → skip; a level pays once, ever.
4. The amount is zero → skip; a zero level is a switch, not a payable row.
5. Otherwise → insert a `credited` row, credit the withdrawable wallet, link the ledger movement.

The award stores `threshold_n`, `n_at_award`, `amount`, `status`, `credited_at` and (for credited)
`ledger_id`. `UNIQUE (user_id, level)` is the money anchor: there is no way to be paid twice for a
level.

### 4.4 Credited vs baseline

| Status | Meaning | Money |
|---|---|---|
| `baseline` | the level was already complete at the member's `baseline_n` | none, ever; `ledger_id` is `NULL` |
| `credited` | the level completed after the baseline and was evaluated | withdrawable e-wallet credit |

A `credited` award has a matching `ewallet_ledger` row (`ref_type = 'team_harvest'`), so the award and
the wallet credit always agree. A `baseline` award has no ledger row and never will.

### 4.5 Depth and the ladder

- `team_harvest_max_levels` (1–10, default 10) is the payable depth.
- Levels above the depth still complete structurally but are **not paid**; their amounts are kept.
- Raising the depth makes the missing levels payable on the next evaluation.
- Lowering the depth stops future payouts above the new depth; awards already credited stay.
- The counter can exceed 88,572; the ladder pays only ten levels. The matrix display can continue,
  but no level beyond 10 pays.

**Team has no arm and no ladder freeze.** Unlike General, the Team ladder can be edited while the
stream is on, and **D-27-2 = A (signed 2026-12-03) keeps it that way**: no `ladder_hash`, no arm, no
refusal. A change affects levels **not yet awarded**; an awarded level keeps its recorded amount. A
level already complete at the baseline stays baseline even if its amount is raised. The matrix footnote
(27B) tells the member this in their own words. If a freeze is required, it is a new phase with its own
gap table and rollback; it is not part of the current Team design.

### 4.6 What the member receives

- A **withdrawable e-wallet credit** for each completed level, at the ladder amount.
- No request, no claim, no admin approval. The evaluation writes it.
- Withdrawal is the normal payout flow, separate from Team Harvest.
- The wallet statement shows it as a Team Harvest bonus/credit.

### 4.7 What you do not need to build

Team Harvest needs only the **teammates counter** and the **ordered roster**. Everything else is
arithmetic:

- **No stored matrix tree.** The slots, levels and placed-under values are derived from `n` and the
  roster order. There is no per-slot row, no placement engine and no spillover.
- **No separate Team queue and no separate Team gate.** Both streams share `harvest_queue`; the Team
  matrix is a view over the downline of that one queue.
- **No board, no `settled_n`, no arm.** The seed writes `baseline_n` per row; the award engine writes
  the baseline rows and the post-baseline awards. `openLiability()` is derived, not stored.
- **No monthly job.** The matrix does not care about the calendar; the catch-up is for backlog,
  repairs and depth changes, not a month-end close.
- **The pure function is the specification.** `earnedFor(n)` says what a member's matrix owes at `n`
  for the ladder in force. The awards table is the cache/audit; with the ladder held constant since
  the baseline, the two agree, and if they disagree the function wins. After a ladder edit, recorded
  awards keep their historical amounts and the function describes the new ladder for levels not yet
  awarded.

The only Team-specific event work is: **increment every queued ancestor with a smaller position,
and evaluate exactly those ancestors.** Everything else is a read.

---

## 5. Setup: from zero to live

### 5.1 The launch (as built)

1. **Install or upgrade.** Migration 024 creates `harvest_queue`, `team_harvest_levels`,
   `team_harvest_awards` and the four settings. Migrations 029–030 add the `activation` source and the
   `ON DELETE RESTRICT` member FK. The stream ships off.
2. **Configure the ladder and depth** (the reference ladder is preloaded). The ten amounts may not
   total more than ₱25,000,000; an enabled stream cannot hold an all-zero ladder.
3. **Launch the shared queue.** A fresh install runs the launch itself: the installer seeds and arms
   the General board at `N₀ = 0`, stream off. On an existing database the first General Harvest enable
   launches (seed → arm → enable in one transaction); the manual seed is the repair path.
4. **Enable the Team stream** when ready. Team has no arm; the seed is the cut. On a fresh install
   the queue is already seeded; on an existing database it is seeded by the first General enable or
   by the manual seed above. Enable Team after the queue is seeded, so every member's `baseline_n`
   is the seed's and not a later date.
5. **Run the catch-up** to record the baseline rows and pay the post-baseline backlog.
6. **Verify:** the catch-up doctor and the wallet reconcile.

### 5.2 The manual path (repair and CLI)

```bash
# 1. Seed the shared queue (writes baseline_n and the marker; refuses a non-empty queue
#    without --force)
php bin/harvest_queue_seed.php --dry-run
php bin/harvest_queue_seed.php

# 2. If General is also launching, arm it now — both streams are still off, so the
#    two cuts align (see docs/general-harvest.md)
php bin/general_harvest_arm.php --dry-run
php bin/general_harvest_arm.php

# 3. Enable the Team stream
#    Settings → Commissions → Team Harvest → enabled, or set team_harvest_enabled = 1

# 4. Record the baseline and settle any backlog
php bin/team_harvest_catchup.php --doctor
php bin/team_harvest_catchup.php --dry-run
php bin/team_harvest_catchup.php

# 5. Reconcile the money
php bin/wallet_reconcile.php
```

Queue repair (no renumbering, append-only):

```bash
php bin/harvest_queue_seed.php --rebuild          # report drift/violations/missing
php bin/harvest_queue_seed.php --rebuild --apply  # repair counters, append missing
```

`--force` appends only the members that are missing; it does **not** remove an ineligible row. For
the new paid gate, a reset and a fresh seed are required; do not try to patch the old queue.

### 5.3 Preconditions

- the queue is **seeded** (`team_harvest_ledger_since` non-empty);
- the gate is the shared paid gate (`team_harvest_qualify_directs`, default 3, read through
  `HarvestQueue::gateCount()`);
- the ladder is valid (ten rows, non-negative, total within the ceiling);
- the queue is clean (no missing qualified members, no baseline violations);
- the stream is off while seeding; enable it only after the seed is verified.

### 5.4 If the database already has an old queue

The old queue was built under the "any direct member account" rule. It is not valid for the paid
gate:

- some members never bought a package;
- some qualified members are missing;
- the order reflects the old gate-th direct's `created_at`, not activation;
- positions cannot be renumbered without changing every teammate count and every threshold.

Reset Harvest (queue, Team awards, General awards, General board; the ladders are kept, the marker is
cleared), then seed again with the new gate. Plan the reset for a maintenance window.

---

## 6. Receiving: how the member sees and gets the bonus

### 6.1 The member's card

The Team Harvest card shows:

- **position** in the shared queue and the **teammates** count;
- the **baseline_n** and, when relevant, a **Before go-live** note;
- the ten levels with slots, filled, threshold, amount and status:
  - `paid` — a credited award exists;
  - `Before go-live` — a baseline award exists; never paid;
  - `Complete — payment pending` — the block is full above the baseline but no award has been
    written (the stream is off, or the catch-up has not run);
  - `Complete — not paying at this depth` (the admin view says "Complete — beyond the configured
    depth" for the same state);
  - `Complete — no amount configured`;
  - `In progress`;
- the next level, how many teammates remain, and the amount it will pay;
- the **teammate roster**, in qualification order, with slot, level and **Placed under** (the
  private matrix's order, not the sponsor tree).

### 6.2 The matrix table

The member card lists the first `n` teammates, not the whole downline, and not the whole network.
A teammate who qualified before the member is not there. A direct sponsee who is not qualified is
not there. The `EXCLUSIONS_COPY` says it in one sentence:

> Only members who qualify after you count. Direct members who are not qualified do not count.

### 6.3 The wallet

When a level is evaluated and credited, the money appears in the e-wallet as a withdrawable Team
Harvest credit. The statement shows the reference; no claim is needed.

### 6.4 The admin view

- the Team Harvest settings card: stream state, seeded/off/on/backlog, the ladder, the depth, the
  gate;
- the member's Team card: position, teammates, levels, baseline, paid;
- the catch-up doctor: queue, seed, baseline, drift, award totals, open liability, reconcile;
- reports/commissions: Team Harvest credits and open liability.

---

## 7. Operating the stream

### 7.1 Pause and resume

| Action | Effect |
|---|---|
| turn the stream **off** | qualifications still append rows and move counters; no award is written; backlog grows |
| turn the stream **on** | the next catch-up evaluates every queued member and writes the backlog |
| leave the queue **unseeded** | the Hook is inert; no positions, no counters, no awards |

There is no `unarmed` state for Team. If the stream is on but the queue is unseeded, evaluation
refuses with `unseeded`.

### 7.2 Counter drift and repair

`teammates` is a maintained counter. `reconcile()` compares it with a from-scratch recount of the
queue:

- any difference is `counter_drift`, a defect, never a variant;
- a counter below `baseline_n` is a `baseline_violation`; the schema forbids it, and `--rebuild
  --apply` refuses to apply it;
- `harvest_queue_seed.php --rebuild` reports; `--apply` repairs the counters and appends missing
  members, but never renumbers.

### 7.3 Queue integrity and member deletion

Team compares positions, so it tolerates an `id` gap in its own arithmetic. General's arm does not:
a gap blocks `board_vs_closed_form`. Treat any gap as a defect for both streams.

**Never delete a qualified member; suspend them.** Deleting a queue row removes a position, breaks
the ancestor counters and the baseline guarantees, and can break General's board. Suspension removes
access, not the purchase, the position or the awards. Since 26G the database enforces it:
`harvest_queue.fk_hq_user` is `ON DELETE RESTRICT` (migration `030`), so a queued member's `DELETE`
is refused (MySQL 1451), and the reset clears `harvest_queue` before `users`.

### 7.4 Depth and ladder edits

- **Depth:** raising it pays missing levels on the next evaluation; lowering it stops future payouts
  above the new depth and keeps what was already paid.
- **Ladder:** Team has no freeze. Edits affect future awards only; recorded awards keep their amount.
  Pre-go-live levels stay baseline even if the amount is raised. If you need the General-style
  freeze, add it explicitly.

### 7.5 The General cut can differ from the Team cut

Both streams share the queue and the seed, but only General has an arm:

- Team's baseline is per member, set at seed;
- General's baseline is the board at arm.

If you seed and enable Team now, then arm General a month later, the members who qualified in
between are **payable to Team** but **baseline to General**. That is allowed — the streams are
independent — but it must be intentional. Seed and arm together, or document the difference.

### 7.6 Doctor and reconcile

The Team catch-up is the doctor:

```bash
php bin/team_harvest_catchup.php --doctor
```

It reports the seed state, baseline, queue, counter drift, award totals, open liability and the
reconcile verdict. Run it before enabling, after any repair, and after a deploy that touched the
engine.

`reconcile()` checks:

1. credited awards = `team_harvest` wallet credits;
2. every credited award names a live ledger movement;
3. no baseline award carries a ledger id;
4. no `team_harvest` ledger movement is orphaned;
5. award amount = ledger amount to the centavo;
6. no duplicate `(user_id, level)`;
7. no award above level 10; awards above the configured depth are a warning, not a failure;
8. `harvest_queue.teammates` equals a from-scratch recount; no counter below `baseline_n`;
9. the ladder has ten non-negative rows.

Warnings (stream off, unseeded, above depth) do not fail reconciliation. Mismatches do.

### 7.7 Common refusals

| Result | Meaning | What to do |
|---|---|---|
| `off` | Team stream disabled | enable it when ready |
| `unseeded` | queue marker empty | run the seed |
| `not_member` | a recipient is not a member | investigate the queue/award row |
| `counter_drift` | stored `teammates` ≠ recount | run `--rebuild`, then `--apply` |
| `baseline_violation` | counter below its immutable baseline | restore the missing descendant; do not apply |
| `orphan_ledger` | a Team wallet credit has no award | investigate before paying anything else |
| `duplicate` | two awards for one `(user, level)` | impossible by the unique key; damaged table |
| `above_depth` | awards exist above the current depth | warning: they were paid while the depth allowed it |

---

## 8. Worked examples

### 8.1 The first three teammates

A qualifies at position #1. Their first three **later-qualified downline** — any depth, not
necessarily directs — fill level 1:

| n | Event | Award |
|---:|---|---|
| 1 | teammate #1 qualifies | none; level 1 is 1/3 |
| 2 | teammate #2 qualifies | none; 2/3 |
| 3 | teammate #3 qualifies | **level 1 pays ₱1,000** |

Level 2 now needs nine more teammates (`n = 12`). At `n = 12`, level 2 pays ₱2,000 (cumulative
₱3,000). At `n = 39`, level 3 pays ₱4,000 (cumulative ₱7,000).

### 8.2 The gate's directs are not the matrix's teammates

- B has three direct active buyers (C, D, E) and qualifies. C, D, E are **active buyers** but not
  qualified, so none is a teammate. `n` moves only when a downline member **qualifies** after B.
- Suppose C qualifies after B. C becomes teammate #1. D and E still do not count until they qualify.
- Suppose F, a downline member at depth 4, qualifies after B before C does. F is teammate #1; C
  becomes teammate #2 when they qualify. The matrix fills by **qualification order**, not by
  sponsorship or depth.

### 8.3 A teammate who qualified before you

G is B's direct sponsee, but G qualified in January and B qualified in March. G's position is earlier
than B's, so G is **not** in B's Team matrix. B's card says: "G qualified before you did." The
counter does not move. This is the rule members ask about most; the card answers it directly.

### 8.4 The same activation qualifies sponsor and buyer

B is the sponsor; C is B's third active direct. C also has three active directs and qualifies on the
same activation.

1. Insert **B** first (ancestor).
2. Insert **C** second.
3. `incrementAncestors(C, posC)` moves B's counter by one; C becomes B's teammate #1.

If C were inserted first, B's counter would not move, and C would be lost from B's matrix forever.
Ancestor-first is load-bearing.

### 8.5 Launching with history

The queue is seeded when B already has `n = 12` teammates. B's `baseline_n = 12`, so levels 1–2 are
recorded `baseline` (₱1,000 + ₱2,000) and never paid. The next level completes at `n = 39` and pays
₱4,000 — the first post-launch money for B.

The baseline rows are written on the first Team evaluation after the seed (enable + catch-up), not at
seed time.

### 8.6 The full ladder

A member with `n = 88,572` has completed all ten levels:

`1,000 + 2,000 + 4,000 + 6,000 + 12,000 + 50,000 + 120,000 + 200,000 + 1,200,000 + 3,500,000 =
₱5,095,000`.

At `n = 88,571` the last teammate is missing, so level 10 does not pay; the member has
₱1,595,000 (levels 1–9).

### 8.7 A direct who is an active buyer but never qualifies

B's direct C has a package but only one direct of their own. C is an active buyer and counts toward
B's gate, but C is not in the queue and is not a teammate. B's matrix needs **qualified** downline,
not paid ones. The two counts are deliberately different.

---

## 9. Invariants

1. **One queue row per member.** `harvest_queue.user_id` is unique; Team and General share it.
2. **One counter per queued member.** `teammates` equals the number of queued descendants with a
   **greater** position; `baseline_n ≤ teammates`.
3. **One award per level.** `team_harvest_awards` is unique on `(user_id, level)`.
4. **Baseline is never paid.** Every `baseline` row has `ledger_id IS NULL`; no wallet credit exists
   for it.
5. **Credited is fully backed.** Every `credited` award has a ledger row and a matching wallet credit;
   the amounts agree to the centavo.
6. **No orphan ledger.** Every `team_harvest` wallet credit belongs to an award.
7. **Ladder shape.** Ten rows, non-negative, total at or below ₱25,000,000.
8. **Depth.** Only levels `1 … max_levels` are paid; levels above are complete but not paid; a depth
   decrease never reverses a paid award.
9. **Closed form per member.** At full depth, with no zero-amount levels and the ladder unchanged
   since the baseline, `Σ credited = earnedFor(teammates) − earnedFor(baseline_n)`. With a shallower
   depth, both terms use the same depth cap. After a ladder edit, recorded awards keep their
   historical amounts; the function describes the current ladder for future levels.
10. **No global clock.** Team has no `settled_n`; the open liability is derived from the counters, the
    baselines and the awards. The catch-up evaluates all queued members in batches.

---

## 10. The as-built record

The counter, the matrix, the awards, the wallet credit, the catch-up, the doctor and the reconcile
were built in Phase 20. The go-live work (26B–26H) changed **when** a member enters, **how** the cut
is made and **how** a position is protected; this table is the finished state, not a target.

| Area | As built (26B–26H) |
|---|---|
| Trigger | a successful **first activation approval** (`ActivationService::complete()` → `TeamHarvestService::onActivated()`); a registration and an upgrade are not events (26C/26D) |
| Gate | active buyer + `team_harvest_qualify_directs` (1–10, default 3) direct active buyers; staff and free or pending accounts never count (`HarvestQueue::qualifies()`, 26B/26C) |
| `qualified_at` | the later of the member's first approved purchase and the gate-th direct active buyer's first approved purchase (`qualificationInstant()`, 26B/26C) |
| Who qualifies | the buyer and/or the buyer's sponsor, **ancestor first** on a tie (26C) |
| Ordering | qualification order, append-only; positions never renumber |
| Queue | one row per member (`uq_queue_user`); shared with General |
| Seed / launch | 26F: the installer seeds and arms a fresh General board at `N₀ = 0` with both streams off; an unarmed board is launched by its first General enable (seed → arm → enable, one transaction). Team has no arm: its cut is the per-row `baseline_n` written at seed. The manual seed is the repair path |
| Baseline rows | written lazily by the award engine on the first evaluation; run the catch-up after enabling |
| Board / `settled_n` | none for Team; the open liability is derived |
| Ladder | editable while enabled; no freeze. A change affects levels not yet awarded; recorded awards keep their amount |
| Deletion | `harvest_queue.fk_hq_user` is `ON DELETE RESTRICT` (26G, migration `030`); a queued member is suspended, never deleted |
| Admin settings copy | the gate hint reads "…at least this many of their direct members have paid for a package — a registered account does not count" |
| Existing queue | an old-rule queue is reported by `--legacy` / `legacy_gate` and must be reset and reseeded; it is not patchable |
| Member copy | corrected in **27B** (2026-12-03): every gate sentence names the paid package and the approval, the three count sentences read direct **active buyers**, and `TeamHarvestCopyTest` guards the registration phrases; §10.1 is the record |
| Counter / matrix / awards / catch-up / doctor / reconcile | built in Phase 20; unchanged by 26B–26H |

The trigger, the gate and the seed shipped in Phases 26C–26E (2026-12-02), the launch in 26F, the
deletion guard in 26G and the release in 26H. There is no remaining registration-based queue path: a
registration writes no queue row and settles nothing. An installation that still holds a queue built
by the old rule must be reset and reseeded — `php bin/harvest_queue_seed.php --legacy` names every
such row, and the General Harvest arm refuses the queue rather than freezing it. Do not rewrite a
`registration` row by hand.

### 10.1 The member-copy defect, and its fix

**Status (27B, 2026-12-03):** **closed.** D-27-1 = A (the sentences, not the labels) corrected every
gate sentence on the fifteen Team surfaces the step-0 sweep found; `TeamHarvestCopyTest` is the guard,
and it was run red on the 26H tree before the copy changed
(`qa/evidence/phase-27/copy-guard-red-20261203.txt`). The labels `Direct members` and `Direct members
needed to qualify`, the value `3` and the range `1–10` are unchanged; the settings hint keeps the rule
in full.

The engine was as-built from 26B; the member-facing copy described the registration gate until 27B.
The record of the fix:

| Where | Said (26H) | Says now (27B) |
|---|---|---|
| `TeamHarvestService::PURCHASES_COPY` | "This bonus does not depend on any purchase — yours or your teammates'." | the package is the entry gate; once you qualify, no purchase fills a slot |
| `earnings.php` FAQ | "N members register with you as their sponsor. That is all." | N direct members **pay for a package**; an account that has not paid does not count |
| `earnings.php` FAQ | "Does buying anything help? — No. Purchases play no part in this bonus." | buying a package opens the gate; repeat purchases do not fill a level |
| `_team_progress.php` (not queued) | "You are not qualified yet: X of Y direct members." · "When your Nth direct member registers, you enter the queue" | X of Y direct **active buyers**; the Nth direct's **package approval** is the event; the counter under the bar says `X / Y paid`, so the number names its population |
| `_team_progress.php` (queued) | "you qualified … when you registered your Nth direct member" | when that direct's **package was approved** |
| `admin/members/_team_harvest.php` | "they enter the queue when their Nth direct member registers" | when their Nth direct's **package is approved**; the qualified-at sentence names the approval, and the tile separates the direct-member count from the paid count (`2 · 1 paid`) |
| `admin/members/_harvest.php` | "a member enters the queue when they hold N direct member accounts" | as an **active buyer** with N direct **active buyers**; positions never renumber |
| `admin/reports/_team_harvest.php` | "N direct members takes position #1" | N direct **active buyers** |
| `system/README.md`, `docs/deploy.md`, `docs/admin-guide.md` | "direct member accounts needed to enter the queue" | direct **active buyers** — members who have paid for a package |

Everything else in this document is the shipped behaviour. The copy now matches §3.1, and
`TeamHarvestCopyTest` fails if a Team surface says *direct member registers*, *when you registered*,
*direct member accounts*, *purchases play no part* or *members register with you* again.

---

## 11. Glossary

| Term | Meaning |
|---|---|
| **Active buyer** | a member with an approved activation and a package; the Harvest proof of payment |
| **Qualified member** | an active buyer with at least 3 direct active buyers; the only kind of member in the queue |
| **Queue** | the single shared list of qualified members, in qualification order |
| **Position** | 1-based place in the queue (`harvest_queue.id`) |
| **Teammate** | a queued downline member whose position is **later** than yours; any depth |
| **`teammates`** | the count of your teammates; the only state the Team matrix needs |
| **`baseline_n`** | your `teammates` count at the seed; levels at or below it are never paid |
| **Slots** | `3^L`; how many teammates level `L` holds |
| **Threshold** | `(3^(L+1) − 3) / 2`; the `teammates` count at which level `L` is full |
| **Roster** | your downline in queue order; the first `n` occupy the matrix |
| **Baseline row** | an award recorded for a level already complete at `baseline_n`; never paid |
| **Credited** | an award paid after the baseline; withdrawable e-wallet credit |
| **Seed** | reconstruct the queue, write `baseline_n`, write the shared marker |
| **Catch-up** | evaluate all queued members and write the backlog |
| **Doctor** | read-only health report of the stream |
| **Depth** | how many levels are payable (1–10) |