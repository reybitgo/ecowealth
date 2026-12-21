# General Harvest — the complete flow

**Scope:** General Harvest only. Team Harvest shares the same queue of qualified members, but its
pools, counters and awards are separate; the Team side is in `docs/team-harvest.md`.
**Status:** **as-built record** (26H, 2026-12-03). The two go-live decisions are signed (26A,
2026-12-02): **D-26-1 = A** (only a superadmin arms) and **D-26-2 = C** (the installer arms a fresh
board at `N₀ = 0`; an unarmed board is armed by its first enable, seed → arm → enable in one
transaction). The trigger, the gate, the launch and the guard shipped in 26B–26G (2026-12-02/03): a
successful activation approval is the only qualification event, the seed and rebuild use the same
predicate, an old-rule queue is refused by `legacy_gate`, and `harvest_queue`'s foreign key refuses a
queued member's deletion (26G, DOC-01). §5.1–§5.2 are the launch and its repair path; §10 is the
as-built table.
**Audience:** owner/operator, admin, QA.
**Related:** `docs/team-harvest.md` (the Team companion), `docs/harvest-go-live-analysis.md`
(the decisions and the gap analysis), `docs/qa/phase-21-general-harvest.md` (the QA contract),
`docs/qa/phase-24-document-issues.md` (DOC-01, DOC-14).

---

## 0. The model in one page

General Harvest is **one shared, global board**.

- Every member who qualifies gets **one permanent position** in a single queue, in the order they
  qualified.
- The queue is the **breadth-first order of a virtual 3-ary tree** rooted at position #1. Position
  #1's level-1 block is its three "children" in that order (positions #2–#4), its level-2 block is
  its nine "grandchildren" (positions #5–#13), and so on.
- A level-`L` block pays **only when all `3^L` positions in it are filled**. A partial block pays
  nothing.
- The position's holder is paid **once per level**, for every level, forever. It does not matter who
  fills the positions, which sponsor they have, or whether they are in the holder's team.
- The tree is **positional, not the sponsor tree**. A node's "children" are simply the next
  qualified members in the queue, whoever they are. General Harvest is not a matrix and has no legs,
  spillover or placement.
- The only thing that determines when a member is paid is **where their position sits** and **how
  many qualified members have joined after them**.

In one line: *package paid → member qualifies → position in the global queue → the position's
blocks fill as later members qualify → each completed block pays once*.

---

## 1. Ground state: what "receiving mode" means

"Receiving mode" is a property of the **board**, not of a member. There is no per-member switch, no
invite, no claim button. The board is in receiving mode when it is **armed** and the stream is
**enabled**. From that moment, every qualified member has a node and the board pays by position.

### 1.1 The three states

| State | Stream (`general_harvest_enabled`) | Board | Queue / marker | A new activation does | Can a bonus be paid? |
|---|---|---|---|---|---|
| **Unlaunched** | off | unarmed | empty; marker unset | nothing — the Harvest hook is inert | no |
| **Launched, paused** | off | armed at `N₀` | marker set; positions append | appends a position; no settlement | no, until enabled |
| **Receiving** | on | armed | marker set; positions append | appends a position and settles it | yes, when a block completes |
| **Broken** | on | unarmed | anything | settlement refuses (`unarmed`) | no |

A fresh install ships in the **unlaunched** state on purpose: no queue, no baseline, no arm, no
awards. A reset returns the board to that state.

### 1.2 What "launched" writes

Launch is one event: **seed + arm**. It runs at install on a fresh board (`N₀ = 0`, stream off) or at
the first enable of a board that is still unarmed; the two are the same service and the same order.

- **Seed** sets the queue marker (`team_harvest_ledger_since`). While the marker is empty,
  `qualifySponsor()` returns `null` and nobody can enter the queue.
- **Arm** freezes the ladder (`ladder_hash`), records `baseline_n = N₀` (the number of qualified
  members at that instant) and `settled_n = N₀`, and writes the **baseline rows** for every block
  that is already complete at `N₀`.

On a fresh database `N₀ = 0`: no baseline rows, and every future completion is payable.

On an existing database `N₀ > 0`: the blocks already complete are recorded as `baseline` — proof that
they happened, but **never paid**. That is the line between history and the stream. It is also the
only thing that can permanently exclude money.

### 1.3 The receiving state, concretely

At `N = 0` the board is armed but empty. Then:

| Queue length | What happens |
|---|---|
| `N = 1` | the first qualified member takes position #1 (`seq = 0`). No money yet — their level-1 block (positions #2–#4) is empty. |
| `N = 2` | position #2. The first member's block is 1/3 full. No money. |
| `N = 3` | position #3. The first member's block is 2/3 full. No money. |
| `N = 4` | position #4 completes the first member's level-1 block. **The first bonus is paid.** |
| `N = 7` | the second member's level-1 block (positions #5–#7) completes; they are paid. |
| `N = 13` | the fourth member's level-1 block completes, and the first member's level-2 block (positions #5–#13) completes. |

`N` counts **qualified members**, not packages sold. An active buyer with only two active directs is
not in the queue and does not advance `N`.

### 1.4 Off is a pause, not a forfeit

With the board armed:

- turning the stream **off** stops settlement; positions keep appending;
- the difference `N − settled_n` is the **backlog**;
- turning the stream **on** and running the catch-up job settles the backlog — every block completed
  after `N₀` is paid, in order, once.

So the operator can arm at launch and enable later without losing post-baseline money. The only
permanent exclusion is a block that was already complete **at or before `N₀`**, because that is what
the baseline records.

### 1.5 What is never in the ground state

- No "pending" or "unclaimed" bonus. An award either exists (`credited` or `baseline`) or does not
  exist yet.
- No monthly close and no cron. General Harvest is state-based: a queue append settles it, and the
  catch-up job exists for backlog, repair and depth changes.
- No refund or reversal path. Once paid, a package stays paid for Harvest purposes.

---

## 2. Routes to a successful package payment

Everything in Harvest starts with a **successfully paid package**. "Paid" has one proof: an
`activations` row that is `approved` and carries the package, with `activated_at` set. A
`member_status = 'active'` alone is **not** proof — free `standard` registrations are active with no
package, and pending members may have no package at all.

The purchase routes:

| Route | How the package is paid | When the member becomes a buyer | What the Harvest hook sees |
|---|---|---|---|
| **Registration code** | a prepaid code is validated and consumed at signup | when the code activation is approved | an approved activation with a package |
| **E-wallet** | the wallet is debited at signup/activation | when the debit succeeds and the activation is approved | an approved activation with a package |
| **GCash / Maya / bank (manual)** | the member submits a reference and proof; an admin verifies the payment | only when the admin **approves**, and the activation is completed | an approved activation with a package |
| **Later activation** (registered pending or free standard, pays afterwards) | same manual flow, or a code/e-wallet activation after signup | same as the route used | an approved activation with a package |
| **Upgrade / additional package** | payment for another package | already a buyer; no new eligibility event | no new queue row |
| **Rejected / cancelled / expired** | no successful payment | not a buyer | nothing |
| **Free standard registration** | no package | `member_status = 'active'` but no package | does not count |

### 2.1 The three real paths, end to end

```
package chosen
   │
   ├─ registration code ──────► code validated & consumed ─┐
   │                                                       │
   ├─ e-wallet ───────────────► wallet debited ────────────┤
   │                                                       │
   └─ GCash / Maya / bank ────► proof + reference ──► admin approves ─┐
                                                                      │
                                                                      ▼
                                                        activation = approved
                                                                      │
                                                                      ▼
                                     member active + package_id + activated_at
                                                                      │
                                                                      ▼
                                               Harvest hook (exactly once)
```

The hook belongs on the **single completion path** (`ActivationService::complete()`), not on each
form. Code and e-wallet activations that are created already-approved must still go through that
path; otherwise they would be paid but never queued.

### 2.2 What counts and what does not

**Counts:**
- a code that activates a package;
- a successful e-wallet debit for a package;
- a manual GCash/Maya/bank payment after admin approval and completion;
- a package bought later by an account that registered pending or free standard.

**Does not count:**
- a submitted proof or a `pending_review` activation;
- an admin flipping `member_status` to `active` without an approved activation;
- a free standard account (active, no package);
- an upgrade by an already-active member — it is a purchase, but it is not a new qualifying event;
- a suspended member trying to complete a **new** activation (the activation is refused).

**Permanence:** Harvest has no refunds or reversals. Once the package is paid, the member is an
active buyer for Harvest forever; a later suspension does not erase the purchase, the position, or
the awards already credited. A paid direct therefore still counts toward their sponsor's three even
if they are later suspended. (A suspended member cannot buy a *new* package, but what was already
paid stays paid.)

---

## 3. Qualification and queuing

### 3.1 The gate

A member enters the General Harvest queue only when **both** are true:

1. **They are an active buyer themselves** — their own package is paid (approved activation).
2. **They have at least 3 directly sponsored active buyers** — three distinct members with
   `sponsor_id` equal to them, `role = 'member'`, each with a paid package.

The three directs are **immediate directs**, not the whole downline. They do **not** have to be
qualified themselves; they only have to be active buyers. The member's own purchase does not count
as one of the three.

Staff and admin accounts never count and are never queued (`role = 'member'` is required). The
company/admin is already the structural root: a blank sponsor resolves to `Member::primaryAdmin()`,
so unattached registrations join under the company account. That does **not** put the admin in the
queue.

### 3.2 When the gate is checked

On **every successful first activation** — a member becoming an active buyer; an upgrade by an
already-active member is not an eligibility event — after the package is applied:

1. Check the **buyer**. They just became an active buyer; if they now have three active directs, they
   qualify.
2. Check the **buyer's sponsor**. The buyer may be the sponsor's third active direct; if so, the
   sponsor now qualifies.
3. If both qualify in the same event, insert the **ancestor first** (sponsor, then buyer). This is the
   only tie-break, and it keeps a sponsor's position ahead of the downline member who completed their
   gate.

No other event changes the counts. An upgrade by an existing buyer does not add a direct (they were
already active) and does not create a queue row.

The check is idempotent: `harvest_queue.user_id` is unique. If the member is already queued, the hook
does nothing.

### 3.3 The qualification instant

`qualified_at` is the moment the gate was met — the **last of the four required purchases** (the
member's own activation and the third direct's activation). It is not the registration date, and not
the date of the first purchase.

Ordering is **qualification order, append-only**:

- the queue is ordered by `qualified_at`;
- exact ties are broken by insertion order (ancestor first);
- positions never renumber;
- a late qualifier goes to the **back**, even if they bought earlier.

`seq = harvest_queue.id − 1`: position #1 is `seq 0`, position #2 is `seq 1`, and so on.

### 3.4 Examples

| Event | Result |
|---|---|
| A buys in January, gets their third active direct in December | A qualifies in December and enters at the back |
| B buys in June, qualifies in July | B is ahead of A, even though A bought first |
| C is B's third active direct; C activates | B qualifies. If C also qualifies on the same activation, B is inserted first, then C |
| M has a package but only two active directs | M is not queued; the third direct's activation triggers M |
| M has three active directs but no package | M is not queued; M's own activation triggers M |
| A paid direct is later suspended | still counts as one of the sponsor's three (the purchase is permanent) |
| A member upgrades to a second package | no new queue row, no new direct count |

### 3.5 The shared queue

General Harvest and Team Harvest read the same `harvest_queue`; a member has one position for both.
Team Harvest uses the sponsor-tree downline and the teammate counter; General Harvest uses only the
global order. Nothing in General Harvest depends on the sponsor tree, the binary tree, or team
membership. This document covers General only.

### 3.6 The hook must be synchronous

The queue append, the ancestor increments, the General settlement and the Team evaluation belong to
the **activation's transaction**. Both streams are order-sensitive:

- General's position is the global order; a later append cannot be moved without changing every
  threshold after it;
- Team's counter is the count of later-qualified downline; if a qualification is processed after
  newer members, the ancestor increments are wrong in a way no row move can repair;
- ancestor-first matters to both: if the sponsor and the buyer qualify on the same activation, the
  sponsor must precede the buyer or the sponsor will not count the buyer as a teammate.

A **money failure** (a wallet credit, an award insert, a unique key) rolls the activation back, not
into a half-written queue. A **structural anomaly** (not gapless, counter drift, queue shrink) is
recorded, writes no money and blocks further settlement until it is repaired; it must not be
swallowed into a successful-looking payout. A repair job may **append missing** members at the back,
but it must never renumber or move an existing position. Do not run an out-of-order backfill that
appends old qualifications after newer ones and call that "qualification order" — that is processing
order.

---

## 4. The board and the commission

### 4.1 The virtual tree

The queue is laid out as a **breadth-first 3-ary tree**:

- position #1 is the root (`seq 0`);
- its three children are positions #2–#4;
- their nine children (the root's grandchildren) are positions #5–#13;
- the next 27 are positions #14–#40;
- and so on.

For a node at `seq` and a level `L`:

```
slots(L)        = 3^L
blockStart(seq) = 3^L · seq + (3^L − 1) / 2      (0-based)
blockFrom       = blockStart + 1                 (1-based queue position)
blockTo         = blockStart + 3^L               (1-based queue position)
threshold(seq, L) = blockTo
```

The level-`L` block is the node's **descendants at depth `L`** in that virtual tree — a contiguous
run of `3^L` positions. For the root:

| Level | Block positions | Filled at `N =` |
|---|---|---|
| 1 | 2–4 | 4 |
| 2 | 5–13 | 13 |
| 3 | 14–40 | 40 |
| 4 | 41–121 | 121 |
| 5 | 122–364 | 364 |
| 6 | 365–1,093 | 1,093 |
| 7 | 1,094–3,280 | 3,280 |
| 8 | 3,281–9,841 | 9,841 |
| 9 | 9,842–29,524 | 29,524 |
| 10 | 29,525–88,573 | 88,573 |

The apex's ten thresholds are the reference staircase: **4, 13, 40, 121, 364, 1,093, 3,280, 9,841,
29,524, 88,573**. The first money is paid at `N = 4`, never at `N = 3`, because the root needs all
three children.

For any other node, the same formula shifts the staircase:

- `threshold(1, 1) = 7` (the second node's children are positions #5–#7);
- `threshold(2, 1) = 10`;
- `threshold(3, 1) = 13`;
- `threshold(1, 2) = 22`;
- `earnedBy(1, 40) = 6,000` (levels 1–2 only);
- `earnedBy(13, 40) = 0` (that node's level 1 needs `N = 43`).

Two closed forms drive everything:

```
paid(L, N)   = max(0, floor((N − (3^L − 1)/2) / 3^L))   # completed level-L blocks at N
qFor(L, N)   = paid(L, N) − 1                           # highest seq whose level-L block is full
```

`paid(L, N)` is the number of nodes that have **completed** level `L` by queue length `N`. It is also
the number of award rows level `L` should have. `qFor` is the settle loop's upper bound.

### 4.2 The reference ladder

The ten amounts are settings, preloaded with the reference ladder:

| Level | Amount | Cumulative |
|---|---:|---:|
| 1 | ₱2,000 | ₱2,000 |
| 2 | ₱4,000 | ₱6,000 |
| 3 | ₱8,000 | ₱14,000 |
| 4 | ₱12,000 | ₱26,000 |
| 5 | ₱25,000 | ₱51,000 |
| 6 | ₱100,000 | ₱151,000 |
| 7 | ₱250,000 | ₱401,000 |
| 8 | ₱480,000 | ₱881,000 |
| 9 | ₱2,500,000 | ₱3,381,000 |
| 10 | ₱5,000,000 | **₱8,381,000** |

The full ladder for one node is **₱8,381,000**, reached at `N = 88,573`. At that queue length the
whole board's cumulative liability is **₱190,208,000** (the closed form over all completed blocks).

The ladder is **frozen at arm**. Amounts cannot be edited while the board is armed; the arm records
`ladder_hash`, and a ladder that no longer matches is a reconcile failure.

### 4.3 Depth

`general_harvest_max_levels` (1–10, default 10) is the **payable depth**.

- Levels `1 … depth` are settled.
- Levels above the depth are still structurally tracked (the blocks exist and complete) but are **not
  paid**.
- Lowering the depth stops future payouts above the new depth; awards already credited stay.
- Raising the depth makes the missing levels payable on the next catch-up/replay.
- The baseline rows at arm cover the pre-launch prefix at all ten levels, regardless of depth.

### 4.4 When a block pays

A block pays at the **instant the queue length reaches its `threshold`**. Settlement is
state-based:

- **Inline:** appending a position calls `onQueueChanged()`, which settles each newly appended
  position inside the same transaction (one settlement call per position, so two positions inserted
  by the same activation settle two).
- **Catch-up:** if positions accumulated while the stream was off (or a batch is needed), the
  catch-up job settles from `settled_n` to `N` in batches.
- **Replay:** if there are no new positions but rows are missing (a depth increase, a repair), the
  settle pass writes the missing rows at the current `settled_n`.

Each completed block writes **one award row** for `(seq, level)`, unique by that pair. There is no
way to be paid twice for the same block, and no way to be paid before it is full.

`settled_n` is monotonic. The board row is the mutex: two settlements cannot overlap. A batch is one
transaction; a failure rolls it back and the next run retries the same positions.

### 4.5 Award statuses

| Status | Meaning | Money |
|---|---|---|
| `baseline` | the block was already complete at `N₀` | none, ever; `ledger_id` is `NULL` |
| `credited` | the block completed after `N₀` and was settled | withdrawable e-wallet credit |

A `credited` award has a matching `ewallet_ledger` row (`ref_type = 'general_harvest'`), so the award
and the wallet credit always agree. A `baseline` award has no ledger row and never will.

Awards carry the amount from the **frozen** ladder. They are not recomputed from the current settings.

### 4.6 What the member receives

- A **withdrawable e-wallet credit** for each completed level, at the ladder amount.
- No request, no claim, no admin approval. The settlement writes it.
- Withdrawal is the normal payout flow, separate from General Harvest.
- The wallet statement shows it as a General Harvest bonus/credit.

### 4.7 What you do not need to build

General Harvest needs only three things: the **queue position** `p`, the **global queue length**
`N`, and the **ladder**. Everything else is arithmetic:

- **No stored matrix tree.** The "children", "grandchildren", blocks and placed-under values are
  formulas over positions. `blockStart(seq, L) = 3^L·seq + (3^L−1)/2` is the whole structure.
- **No slots table, no placement engine, no spillover rows.** A block is `3^L` consecutive positions;
  the award is written when `N` reaches its threshold.
- **No award rows until a block is full.** The matrix card derives fill from `p` and `N`; the awards
  table records only money decisions.
- **The pure function is the specification.** `earnedBy(p, N)` (and `boardTotal(N)`) says what the
  board owes. The awards table is a cache/audit of that function; if the two disagree, the function
  wins. That is what the reconcile closed form checks.
- **No second queue.** Team Harvest is the same queue viewed through the `teammates` counter. A
  General queue and a Team queue would duplicate positions and drift.

The genuinely hard parts are the **activation event**, the **cut** (`N₀`/baseline/arm), idempotency
and queue integrity. Put the engineering effort there, not into a matrix data structure.

### 4.8 One queue, two views

| | General Harvest | Team Harvest |
|---|---|---|
| State | position `p`, global `N` | teammate count `n` |
| Filled by | the next qualified members in the **global** queue | the member's downline who qualified **after** them |
| Can a stranger fill a block? | yes — position is everything | no — only a downline member |
| Matrix stored as | formula over `p` and `N` | formula over `n` and the roster order |

The queue row is the only shared fact. General reads its position; Team reads how many later
positions are below it. Neither stream needs its own queue, its own gate or its own ordering.

---

## 5. Setup: from zero to live

### 5.1 The launch (D-26-2 = C, signed 2026-12-02)

The launch is **seed + arm**, and it happens where it can be taken without freezing history nobody
agreed to: at **install** on a fresh board, or at the **first enable** on a board that is still
unarmed.

1. **Install or upgrade.** Migrations create the tables, the settings and the reference ladder. The
   stream is off; the queue is unseeded.
2. **A fresh install arms at `N₀ = 0`.** The installer seeds and arms in the same step: the marker is
   set, `ladder_hash` recorded, `baseline_n = 0`, `settled_n = 0`, and no baseline row. The stream
   stays **off**, so nothing is excluded and nothing is payable until a human enables it. An
   **upgrade** does not arm an existing board.
3. **Configure the ladder and depth** before the board is armed. The reference ladder is preloaded;
   change it only if the business wants different amounts. The ten amounts may not total more than
   ₱25,000,000; every level up to the payable depth must be above zero.
4. **Enable the stream** when the operator is ready — the money switch. On an **already armed** board
   this is a plain write, and enabling later settles the backlog rather than losing it. On a board
   that is **still unarmed** (an upgrade, a restore, a reset) the same save runs **seed (if needed) →
   arm → enable in one transaction**: `N₀` is the qualified count at the click, one `baseline` row is
   written for every block already complete, and nothing before `N₀` is ever paid. The switch is the
   **last** write; a refusal leaves `enabled = 0` and the board unarmed.
5. **Verify:** run the catch-up doctor and the wallet reconcile.

The launch is deliberately a **money decision**: the installer's arm excludes nothing (`N₀ = 0`) and
keeps the stream off, and an existing board's cut is taken by a superadmin's press (D-26-1 = A). No
installation type is ever left `on + unarmed`.

### 5.2 The manual path (the repair and CLI route)

**When to use it.** The launch in §5.1 is the normal path: the installer performs it on a fresh board,
and the first enable performs it on an unarmed board (D-26-2 = C). This seed → arm → switch path
remains for repair and diagnosis and for the CLI. It is the same order with the same refusals.

```bash
# 1. Seed the queue (writes the marker; refuses if the queue is not empty).
#    The seed reads the activation gate: an active buyer with 3 direct active
#    buyers, qualified at the later of the two first approved purchases.
php bin/harvest_queue_seed.php --dry-run
php bin/harvest_queue_seed.php
php bin/harvest_queue_seed.php --legacy      # exit 1 if the old rule built it

# 2. Arm the board (freezes the ladder, records N0, writes baseline rows)
php bin/general_harvest_arm.php --dry-run
php bin/general_harvest_arm.php

# 3. Or use the admin card: Settings → Harvest go-live (superadmin)
#    The card shows seed/arm state and refuses the same preconditions.

# 4. Enable the stream — only after the arm above
#    Settings → General Harvest → enabled, or set general_harvest_enabled = 1

# 5. Doctor and settle any backlog
php bin/general_harvest_catchup.php --doctor
php bin/general_harvest_catchup.php --dry-run
php bin/general_harvest_catchup.php

# 6. Reconcile the money
php bin/wallet_reconcile.php
```

Arm preconditions (the arm refuses otherwise):

- the stream is **off**;
- the board is **not armed**;
- the queue is **seeded** (marker set);
- the ladder is valid (all payable levels priced, total within the ceiling);
- the queue is **gapless** (`COUNT(*) = MAX(id)`);
- the queue has **no legacy row** (`legacyRows()`: an old-rule instant, a drifted counter or an
  orphan), reported by `php bin/harvest_queue_seed.php --legacy` and by the doctor;
- the depth is within 1–10.

On a fresh install, step 1–2 is a no-op in money terms: `N₀ = 0`, no baseline rows. That is why the
fresh-install launch can be automated safely. Under D-26-2 = C those steps move into the install (fresh
board) or into the enable (an unarmed board); the order and the preconditions do not change, and this
manual path stays as the repair and CLI fallback.

### 5.3 If the database already has an old queue

The queue built under the old "any direct member account" rule is **not valid** for the new gate. It
must be reset and rebuilt, not patched:

- the old positions reflect registration order, not qualification order;
- some members in it never bought a package;
- some qualified members are missing;
- the sequence cannot be renumbered without changing everyone's thresholds.

Reset clears the queue, the awards and the board, unarms it, and clears the marker. Then launch
again with the new gate. Plan the reset for a maintenance window; it is destructive to Harvest
history. 26A accepted this reset when it signed D-26-2 = C (2026-12-02): `credited` money stays in the
wallets, every `baseline` row does not survive, and the audit's missing/extra/instant counts are read
before anything moves.

The code side of 26E (2026-12-02) makes this enforceable: `--legacy`, `--rebuild` and the arm report
the rows an old-rule seed would have written (`legacy_gate`, `counter_drift`, `orphan`), and
`GeneralHarvestService::plan()` refuses `legacy_gate` before it writes a baseline row. The doctor's
`legacy_gate` check is red until the queue is reset and reseeded.

---

## 6. Receiving: how the member sees and gets the bonus

### 6.1 The member's card

The General Harvest card on the member's dashboard/earnings page shows:

- before the member is queued, a plain statement of the gate: *you are paid for blocks only while you
  and three direct members have a package*, with a registered account explicitly not counting (26H);
- their **position** (`#1`, `#2`, …) once they are queued;
- the ten levels, each with its block range, how many positions are filled, and its status (paid /
  next / not yet);
- the **next completion** — how many more qualified members are needed for the next level;
- the total paid so far and the open amount still ahead;
- a baseline note when the board was launched with existing history.

### 6.2 The wallet

When a block is settled, the credit appears in the e-wallet. It is **withdrawable**, and
the statement shows the General Harvest reference. The member does not need to claim it.

### 6.3 The admin's view

- the board card (N, settled, baseline, backlog, open liability, armed state);
- the member page (position, levels, paid);
- reports/commissions (General Harvest credits);
- the doctor and reconcile output.

---

## 7. Operating the board

### 7.1 Pause and resume

| Action | Effect |
|---|---|
| turn the stream **off** | positions keep appending; no settlement; backlog grows; no forfeiture |
| turn the stream **on** | the next settlement pays the next backlog position; the catch-up pays the whole backlog from `settled_n` to `N` |
| leave the board **unarmed** | no settlement at all; arm before enabling |

Enabling the stream does **not** automatically settle an old backlog by itself — run the catch-up
job (or let successive appends settle one backlog position each). On a live stream the inline hook
handles each new position; the catch-up is the deliberate backlog/repair tool.

### 7.2 Depth and ladder changes

- **Ladder:** refused while armed. If the business must re-price after launch, that is a new board
  (reset and relaunch), not an edit. Never edit amounts under a live board.
- **Depth:** can be changed while armed. Lowering it stops future payouts above the new depth;
  already-credited awards stay. Raising it makes the missing levels payable on the next catch-up.

### 7.3 Queue integrity

The board needs a **gapless** queue. A hole, a deletion, or a shrink is a defect:

- `settle` refuses with `not gapless` or `queue shrank`;
- the doctor and reconcile fail;
- do not enable the stream or run a catch-up until it is repaired.

**Member deletion is the dangerous operation.** Deleting a qualified member can remove a position,
which breaks the board and every threshold after it. The policy is: **never delete a qualified
member; suspend them instead.** Suspension removes access, not the position or the purchase. This is
the QA24 DOC-01 failure (`baseline_n = 0`, `settled_n = 8`, `N = 0` after a delete).

**The database now enforces the policy (26G).** `harvest_queue.fk_hq_user` is `ON DELETE RESTRICT`
(migration `030`): a `DELETE` of a member who holds a position is refused with MySQL error 1451, so
the position and every threshold after it survive. The reset and every cleanup script clear
`harvest_queue` before `users`; `bin/db_reset.php` and a reset with queued members still complete.
The supported path is still **suspend**, and the admin member page says so.

### 7.4 Doctor and reconcile

The **doctor** (`--doctor`) is read-only and prints: N, `settled_n`, backlog, per-level missing rows,
paid, baseline, open liability, armed state, gapless, and the reconcile verdict. An unarmed board
fails the check only while the stream is on; with the stream off it is the safe unlaunched state
and the doctor adds a warning instead. Run it:

- before enabling the stream;
- after any alarm or repair;
- after a deploy that touched the engine.

The **reconcile** checks the money invariants: credited awards vs wallet credits, credited awards vs
the closed form, baseline rows vs `boardTotal(N₀)`, baseline rows with no ledger id, and the ladder
hash. Any mismatch is a stop sign.

### 7.5 Common refusals

| Result | Meaning | What to do |
|---|---|---|
| `off` | stream disabled | enable it when ready |
| `unarmed` | board not armed | run the arm |
| `unseeded` | marker empty | run the seed |
| `not gapless` | queue has a hole | repair the queue before settling |
| `queue shrank` | a position disappeared | restore it; do not settle |
| `ledger ahead` | awards exceed the closed form | investigate; do not pay |
| `armed` (ladder) | tried to edit amounts under a live board | stop; re-price only via a new board |
| `ladder changed` | settings no longer match `ladder_hash` | restore the armed amounts |

---

## 8. Worked examples

### 8.1 The first four members

All four are qualified. `A` is position #1 (`seq 0`), `B` #2, `C` #3, `D` #4.

| N | Positions now filled | Awards written | Paid |
|---:|---|---|---|
| 1 | #1 A | none | — |
| 2 | #2 B | none | — |
| 3 | #3 C | none | — |
| 4 | #4 D | A level 1 (positions 2–4) | A: ₱2,000 |
| 7 | #5–#7 | B level 1 (positions 5–7) | B: ₱2,000 |
| 10 | #8–#10 | C level 1 (positions 8–10) | C: ₱2,000 |
| 13 | #11–#13 | D level 1 (11–13) **and** A level 2 (5–13) | D: ₱2,000; A: ₱4,000 |

At `N = 13` the board has paid `4 × ₱2,000 + 1 × ₱4,000 = ₱12,000`.

### 8.2 The backlog is not lost

The stream is off from launch at `N₀ = 0`. The queue reaches 13. Nothing has been paid.

Turn the stream on and run the catch-up: it settles positions 1–13 and writes the five awards above —
`₱12,000`, `settled_n = 13`. A second run writes nothing (`replayed`, 0). This is why "off" is a
pause: the positions and the completions are still there.

### 8.3 Launching with history

The board is launched when 13 qualified members already exist (`N₀ = 13`). Arm writes baseline rows
for the five blocks already complete:

- level 1: `seq 0, 1, 2, 3` (₱2,000 each);
- level 2: `seq 0` (₱4,000).

Total baseline: **₱12,000**, never paid. `settled_n = 13`. The next completion is `A`'s level 3 at
`N = 40`, which pays ₱8,000 — the first post-launch money.

### 8.4 The full ladder

`A` at position #1 reaches all ten levels at `N = 88,573`:

`2,000 + 4,000 + 8,000 + 12,000 + 25,000 + 100,000 + 250,000 + 480,000 + 2,500,000 + 5,000,000 =
₱8,381,000`.

At that queue length the whole board's cumulative liability is ₱190,208,000. The board is designed to
run for years, not weeks.

### 8.5 A node that is not the apex

`B` is position #2 (`seq 1`):

- level 1 block: positions 5–7, completes at `N = 7`;
- level 2 block: positions 14–22, completes at `N = 22`;
- level 1 needs `N = 43` for a node at `seq 13`, which is why `earnedBy(13, 40) = 0`.

The staircase shifts by `3^L` per position; it does not reset.

---

## 9. Invariants

These are the checks that define a healthy board:

1. **One row per member.** `harvest_queue.user_id` is unique.
2. **Gapless, append-only.** `seq = id − 1`; no holes, no renumbering.
3. **One award per block.** `general_harvest_awards` is unique on `(seq, level)`.
4. **Baseline is never paid.** Every `baseline` row has `ledger_id IS NULL`; no wallet credit exists
   for it.
5. **Credited is fully backed.** Every `credited` award has a ledger row and a matching wallet
   credit.
6. **Monotonic settlement.** `baseline_n ≤ settled_n ≤ N`.
7. **Ladder frozen.** `ladder_hash` matches the armed amounts.
8. **Closed form.** With full depth, `Σ credited = boardTotal(settled_n) − boardTotal(N₀)`. With a
   shallower depth, the levels above the depth are tracked but not paid.
9. **Baseline closed form.** `Σ baseline = boardTotal(N₀)`.
10. **No money without a completed block.** A partial block pays nothing; a block pays once.

---

## 10. The as-built record

The board engine, awards, wallet credit, catch-up, doctor and reconcile are built. The go-live work
changed **when** a member enters, **how** the board is launched and **how** a position is protected;
this table is the finished state, not a target.

| Area | As built (26B–26H) |
|---|---|
| Trigger | a successful **first activation approval** (`ActivationService::complete()` → `TeamHarvestService::onActivated()`); an upgrade is not an event |
| Gate | active buyer + 3 direct active buyers (`team_harvest_qualify_directs`, 1–10); staff and free accounts never count |
| `qualified_at` | the later of the member's first approved purchase and the third direct active buyer's first approved purchase |
| Ordering | qualification order, append-only; ancestor first on a tie; positions never renumber |
| Launch | **D-26-2 = C:** the installer seeds and arms a fresh board at `N₀ = 0` with the stream off; an unarmed board is armed by its first enable (seed → arm → enable, one transaction, superadmin); the manual seed/arm/CLI path is the repair route |
| Registration hook | removed (26D): a registration writes no queue row and settles nothing |
| Deletion | `harvest_queue.fk_hq_user` is `ON DELETE RESTRICT` (26G, migration 030); a queued member is suspended, never deleted |
| Admin | staff excluded by role; already the default sponsor |
| Settings copy | "direct active buyers ... have paid for a package" (26H) |
| Board math / awards / wallet / catch-up / reconcile | unchanged by 26B–26H |
| Existing queue | an old-rule queue is reported by `legacy_gate` and must be reset and reseeded; it is not patchable |

The two go-live decisions are signed (26A, 2026-12-02): **D-26-1 = A** (only a superadmin arms) and
**D-26-2 = C** (§5.1). 26B–26F implemented them and 26G added the deletion guard; 26H is the release
record. There is no remaining registration-based queue path in the code.

---

## 11. Glossary

| Term | Meaning |
|---|---|
| **Active buyer** | a member with an approved activation and a package; the Harvest proof of payment |
| **Qualified member** | an active buyer with at least 3 direct active buyers; the only kind of member in the queue |
| **Queue** | the single global list of qualified members, in qualification order |
| **Position** | 1-based place in the queue (`harvest_queue.id`) |
| **seq** | 0-based position (`id − 1`); the board's node number |
| **Node** | one qualified member's position on the board |
| **Block** | the `3^L` positions a node needs filled to be paid level `L` |
| **Threshold** | the queue length `N` at which a block is full |
| **N** | current number of qualified members (queue length) |
| **N₀ / baseline_n** | the queue length at arm; everything at or before it is baseline |
| **settled_n** | the queue length the engine has settled up to |
| **Backlog** | `N − settled_n`; positions appended but not yet settled |
| **Baseline row** | an award recorded at arm for a block already complete; never paid |
| **Credited** | an award paid after launch; withdrawable e-wallet credit |
| **Arm** | freeze the ladder, record `N₀`, write baseline rows, enable settlement |
| **Seed** | set the queue marker so qualification can begin |
| **Catch-up** | settle the backlog in batches |
| **Doctor** | read-only health report of the board |
| **Depth** | how many levels are payable (1–10) |
