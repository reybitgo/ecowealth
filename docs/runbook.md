# EcoWealth runbook

**Audience:** whoever operates the EcoWealth installation — the system administrator, the finance
admin and the developer on call. It is the day-to-day companion to
[`deploy.md`](deploy.md) (first install and upgrades), [`cron.md`](cron.md) (job detail) and
[`live-updates.md`](live-updates.md) (the no-refresh protocol).

**Scope:** the Phase 20 build — shop, orders, payments, fulfilment, registration and codes, the
dual-balance e-wallet, commissions, transfers, payouts, super-login, the reports/audit desk, the
repeat-purchase bonus (credit at payment and legacy release), the monthly Royalty bonus and the Team
Harvest bonus.

---

## 1. The five-minute daily check

| # | Check | Where | Healthy looks like |
|---|---|---|---|
| 1 | Finance health | **Admin → Reports → Finance health** | Green **All clear**, 8 checks, one line per invariant |
| 2 | Reconciliation | `php bin\wallet_reconcile.php` | exit **0**, "All good — wallets, commissions, transfers, payouts, repeat-purchase, royalty and team-harvest awards reconcile" |
| 3 | Orders that need action | **Admin → Dashboard → Orders needing action** | the number you expect for the day; nothing stuck in `payment_review` |
| 4 | Payout hold | **Admin → Dashboard → Held for payout** / **Payouts** | every open request has a reason to wait; none older than a day |
| 5 | Audit desk | **Admin → Audit log** | today's settings changes, exports and S-Login exits are the ones you made |
| 6 | Cron log | `system\storage\logs\*.log` | one line per run for each job; no `[ERROR]` |
| 7 | Repeat-purchase release | `php bin\unilevel_release.php --doctor` | free lock, writable log, `cancelled_due` **0**, `due_now` 0 after the last run; `pending` is 0 on a normal day — a new award is credited at payment, so a pending figure means a legacy row is still waiting |

If check 1 or 2 fails, stop and read §5 before touching money. Nothing in this app repairs a
balance automatically; a mismatch means a write happened outside its service.

---

## 2. Scheduled jobs

Six jobs run unattended; the exact commands, Windows Task Scheduler registration, kill switches
and log formats are in [`cron.md`](cron.md) (see §5 for the Task Scheduler block).

| Job | Schedule | Entry |
|---|---|---|
| Shop expiry (unpaid orders) | every 15 minutes | `bin\shop_expire.php --limit=200` |
| Delivered-order auto-complete | hourly | `bin\order_autocomplete.php` |
| Transfer-limit reset | daily at 00:00 | `bin\reset_transfer_limits.php` |
| Unilevel month close (the Active snapshot) | monthly, 00:15 on the 1st | `bin\unilevel_month_close.php` |
| Unilevel release (credits **legacy** pending repeat-purchase awards) | hourly at :20 | `bin\unilevel_release.php --limit=200` |
| Royalty month close (evaluates and pays the Royalty bonus) | monthly, 00:30 on the 1st | `bin\royalty_month_close.php --max-batches=20` |

All six are idempotent, take an advisory lock, write one monthly log line and have a `--doctor`
mode. A second overlapping run logs `[SKIP ]` and exits 0. The unilevel month close pays no money and
has no kill switch: it must snapshot a month even while the repeat-purchase stream is off. It catches
up on any month it missed, oldest first. The release job **does** have a switch
(`unilevel_release_enabled`): turning it off pauses the credits but keeps every legacy pending award.
A new award is not affected — it was credited when its order was paid, and that paid order cannot be
cancelled (see §4, *Reversing a payout*).

**If a job misses a day:** the expiry and auto-complete jobs catch up on their next run (they act on
stored deadlines); the month close closes every pending month on its next run; every due release is
credited on the next release run (the window is day-granular, so a missed hour loses nothing); the
weekly transfer counter keeps yesterday's usage until the next Monday, and a limit can only get
*stricter* in the meantime, never wider. Run `php bin\reset_transfer_limits.php --week` once to clear
it by hand.

### Run the month close by hand

Use this when cron cannot run (a free host with no scheduler), when the schedule missed a close, or
when a Royalty payment stopped at its batch limit. If the host gives you a shell, the two CLIs are
still the first choice; the button runs the same two jobs.

1. Sign in as an admin and open **Admin → Settings**.
2. Find the **Month close** card after the Royalty bonus card. The two badges (`Stream` and
   `Payouts`) are read-only.
3. Press **Run month close** once. The unilevel close runs first, then the Royalty close.
4. Read the flash. `Nothing was open` means every finished month is already closed.
5. Confirm with `php bin\royalty_month_close.php --doctor` and `php bin\wallet_reconcile.php`.

Both log lines say `trigger=admin`; a scheduled run says `trigger=cli` or `trigger=http`.

If the request times out, reload the page and press again. The Royalty month stays `evaluated`, the
batches already paid stay paid, and the next press resumes the rest — no award can credit twice. Do
not run the Royalty close before the unilevel close. The button and its log format are documented in
[`cron.md`](cron.md) §8.

### The monthly Royalty close drill

Royalty is the other monthly stream: one award per member per **closed calendar month**, paid to the
withdrawable e-wallet. It has its **own** job and its own tables; it never reads or writes the
repeat-purchase ledger, and the two closes are independent. Phase 19F schedules it, adds the doctor
and the operations panel. On the 1st the cron runs it unattended; `docs/cron.md` §7 is the reference.
Run this drill once by hand, then on the first live 1st:

```powershell
cd C:\laragon\www\ecowealth\system

# 1. The unilevel close runs first, so the two logs read in order (00:15).
php bin\unilevel_month_close.php --doctor
php bin\unilevel_month_close.php

# 2. The Royalty doctor must be green before any money moves (00:25-ish).
php bin\royalty_month_close.php --doctor

# 3. See exactly what the close would write and pay. Nothing is written.
php bin\royalty_month_close.php --dry-run --json

# 4. The real run: resume evaluated months, then close every pending month.
php bin\royalty_month_close.php --max-batches=20
exit 0

# 5. The panel says the same thing the job just did.
#    Admin -> Commissions -> Royalty -> Operations:
#      open month (projection only), last final month + amount,
#      pending periods (should be none), awaiting payment (should be none),
#      the two switches, the last close time.

# 6. The books reconcile, and the first scheduled run is a no-op.
php bin\wallet_reconcile.php
php bin\royalty_month_close.php
exit 0        # "nothing to close" — the month is final
```

**Read the result.** The run prints `closed`, the months it touched, the award rows written and the
money paid; the log line in `system/storage/logs/royalty_month_close-YYYY-MM.log` carries the same
numbers (`closed= periods= award= paid= amount= skipped= status= paused=`). A second run exits 0 with
`closed=0`. On the panel, `Awaiting payment` must be **None** and `Pending periods` must be **None**;
anything else means the close did not finish, and the panel names the month and the command to finish
it.

**The review window (optional).** `--evaluate-only` writes the month's awards and pays nothing — the
window `cron.md` §7 mentions. Use it when a month should be checked before money moves: run
`php bin\royalty_month_close.php --period=<P> --evaluate-only`, read the ledger
(**Admin → Commissions → Royalty**, or `php bin\royalty_month_close.php --period=<P> --dry-run --json`
for a preview that writes nothing at all), then pay with
`php bin\royalty_month_close.php --period=<P> --pay-only`. Keep the window to **a day or two**, and
never past the next close: until it is paid the month reads **Awaiting payment** on the operations
panel, its money is not in any wallet, and the doctor warns once an evaluated month is older than
48 hours.

**If a month is left `evaluated`** (a crash, or `--max-batches` reached its ceiling): the batches
already paid are committed and the remaining rows are still `pending`. There is nothing to repair —
run `php bin\royalty_month_close.php --pay-only --period=<P>` (the panel shows the exact command).
The conditional `pending → paid` update and the wallet's own `(user, ref_type, ref_id, type)` anchor
make the resume exact: a row that is already paid is skipped and no award can credit twice.
`php bin\wallet_reconcile.php` reports the remaining liability in its **Royalty** section.

**If the month reads `skipped`:** the stream was off when it closed. That is final — a skipped month
can never be paid later. Turn `royalty_enabled` on **before** the close on the 1st to make that month
the first paid one.

**Never edit a closed award.** A `paid`/`skipped` month is a financial record: there is no reopen, no
`UPDATE royalty_awards`, no recalculation, and no clawback when an order is cancelled afterwards
(D-13). The only legal writes are `pay()`'s `pending → paid` plus `ledger_id`/`credited_at`. If a
month was closed with the wrong ladder or the wrong volume, that is a **finance correction outside
the app** — record it in the period's note in the books and change the setting for the next month;
do not rewrite the closed row. To stop future Royalty, set `royalty_enabled = 0` (earning) and/or
`royalty_pay_enabled = 0` (payment); never drop the two tables once an award row exists.

**Never run a close from a browser tab as the "official" run.** The URL entry exists for local
testing and for a host whose cron only calls URLs; it follows the same lock, the same rules and the
same log, but the CLI is the scheduled path and the one whose exit code your cron mail reports.

### Team Harvest go-live order (once, Phase 20C)

Team Harvest is the **only** stream with no schedule: no month, no close job, no cron entry. Its one
job is the go-live **seed**, and the order is the whole point of it — the activation hook is inert
until the seed writes the baseline instant, so a deploy can never queue or pay anything by accident.
Since Phase 26C/26D the only live trigger is a successful package activation: a free registration
queues nobody, and the buyer and their sponsor are evaluated at approval (spec §3).

> **No terminal?** The same seed is a button in Settings → Commissions → **Harvest go-live**
> (`/admin/settings#harvest-go-live`), superadmin-only. It shows the same dry-run report before the
> press, asks you to type `SEED`, and refuses a stale form. Use it exactly where step 2/3 below call
> the CLI; the CLI stays the repair path (`--rebuild`, `--force`).
>
> **After a reset (simplest path):** sign in as the superadmin, open Settings → Commissions →
> **General Harvest bonus**, turn its switch on and press **Save settings**. With the board unarmed,
> that one save seeds the shared queue, arms the board and enables General Harvest. Then turn the
> **Team Harvest** switch on and save; the queue is already seeded, so that is enough. **Harvest
> go-live** remains the optional manual path (or repair path): seed (`SEED`), arm (`ARM`), then
> switch both streams on. Only a superadmin can make the first General Harvest save or use the
> go-live card.

```powershell
cd C:\laragon\www\ecowealth\system

# 1. Deploy the code (it ships with team_harvest_enabled = 0 and an unseeded queue).
#    backend -> /admin/settings -> Commissions -> Team Harvest bonus must read
#    "Not seeded - no position has been assigned".

# 2. Preview. This writes nothing and is the report the business decides on:
#    the members that would be queued, positions 1..N in qualification order,
#    the baseline instant, and the levels already complete at that instant
#    (their count and their amount - the money the baseline excludes, D-07).
php bin\harvest_queue_seed.php --dry-run

# 3. Reconstruct the queue. One transaction; refused if the queue already has rows.
php bin\harvest_queue_seed.php
exit 0

# 4. Check the counters against a from-scratch recount and the activation gate.
#    Must report 0 drift, 0 missing and 0 legacy.
php bin\harvest_queue_seed.php --rebuild --dry-run
exit 0
php bin\harvest_queue_seed.php --legacy
exit 0

# 5. Only now turn the money on: /admin/settings -> Commissions ->
#    Enable the Team Harvest bonus, then Save settings.
#    No award is written while the switch is off; the queue grows regardless.
```

**Read the result.** Step 2 and step 3 print the same positions; `baseline_n` equals `teammates` on
every row the seed wrote, and `team_harvest_ledger_since` holds the seed's timestamp. Step 4 says
every counter equals a recount and every position matches the activation gate. `php
bin\wallet_reconcile.php` is untouched by the whole sequence: the seed moves no money (levels complete
at the baseline are recorded by the award engine as `baseline` rows and are never credited).

**If `--legacy` names rows** (`exit 1`), the queue was built by the old registration rule: its
positions are registration order and some members never bought. It is not patchable. Reset the
Harvest history and reseed in a maintenance window (spec §5.3); the General Harvest arm refuses the
same queue with `legacy_gate` and writes nothing.

**If the seed is run twice:** it refuses (`exit 1`, "already seeded … holds N position(s)"). That is
not an error — positions are facts and are never renumbered. Use `--dry-run` to look again, or
`--force` to append only the members that are missing (after the existing positions, never before).

**If a member is missing from the queue** because a registration happened while the seed had not run
or a job failed: `php bin\harvest_queue_seed.php --rebuild` names them under `missing:`; `--rebuild
--apply` appends them with `source = 'repair'` and audits `harvest.queue.repair`. A member who holds
the gate is never deleted from the queue and never renumbered.

**If a counter looks wrong** (a level completes that should not, or a level that should complete does
not): `php bin\harvest_queue_seed.php --rebuild` reports `stored N  recount M` per member and writes
nothing; `--rebuild --apply` repairs the counter to the recount, refuses to lower a counter below its
`baseline_n` (that can only mean a descendant left the tree), and audits every before/after. Positions
are never touched by a repair.

**Never edit `harvest_queue` by hand.** There is no supported way to change a position, and a manual
`UPDATE teammates` is exactly what `--rebuild` exists to detect and undo. If the queue is wrong in a
way the repair cannot express, stop and record it: the alternative (re-seeding a live queue) rewrites
history.

### What a member reads at the gate (Phase 27)

Phase 27 is a copy pass: the engine did not change, and no position and no peso moved. What a member
and an administrator read now says what the gate does — a member enters as an **active buyer** with the
configured number of direct **active buyers**, and the event that starts the clock is that direct's
**package approval**, not their registration.

Read it once after deploying:

- **/earnings → Team Harvest**: the FAQ's *How do I qualify?* answer and the progress card name a paid
  package and the approval; the matrix footer names the package as the gate and says a purchase fills
  no slot after it.
- **/dashboard**: the Team Harvest tile says the same thing in the same words.
- **/admin/members** and **/admin/members/{id}**: the queue card and the member card name active buyers
  and the approval instant.
- **/admin/settings → Commissions**: the label `Direct members needed to qualify`, its value and the
  hint are unchanged; the hint still explains the paid gate.

A screen that still says *register* is a **27B** defect: fix the copy, do not edit a position. And the
copy does not make an **old-rule queue** valid — a queue built by the registration rule is 26E's
cutover (`php bin\harvest_queue_seed.php --legacy`, reset, reseed), not a sentence.

### Team Harvest award and reconcile drill (Phase 20D)

The stream pays **at the qualification event**: a registration that completes a level writes the award
row and credits the withdrawable e-wallet in the same transaction. There is no cron entry, no month and
no close (D-08) — the only on-demand job is the catch-up/doctor, and it exists for four moments:

1. **After enabling the switch.** Registrations that happened while it was off queued positions but
   paid nothing; the catch-up settles that backlog once.
2. **After a repair** (`harvest_queue_seed.php --rebuild --apply`): the recount may have completed a
   level the engine has not seen.
3. **After a counter-drift alarm**: pay whatever the corrected counter now supports.
4. **After a deploy that fixed a bug**: the engine is state-based, so re-running it is always safe.

```powershell
cd C:\laragon\www\ecowealth\system

# 0. Is the stream healthy? Read-only: clocks, tables, settings, seed state,
#    baseline, queue, awards, counter drift and the reconcile verdict.
php bin\team_harvest_catchup.php --doctor
exit 0

# 1. What would it pay, level by level? Nothing is evaluated or written.
php bin\team_harvest_catchup.php --dry-run

# 2. Pay the backlog. One transaction per batch (default 500 members). It audits
#    team_harvest.catchup with what it evaluated and what it paid.
php bin\team_harvest_catchup.php
exit 0

# 3. One member only (a disputed award, a support ticket).
php bin\team_harvest_catchup.php --member=42

# 4. The books.
php bin\wallet_reconcile.php
exit 0
```

**Read the result.** The catch-up prints `evaluated`, `paid` (count and amount) and `baseline` (levels
recorded as complete before go-live, never paid). A second run prints `paid: 0` — if it does not, a
level is being paid twice and you stop, dump the database, and report it: `team_harvest_awards` has a
`UNIQUE (user_id, level)` anchor precisely so that cannot happen.

**Exit codes.** `0` clean / nothing to do / another run holds the lock; `1` refused (the queue is not
seeded) or a problem found; `2` the database is unreachable or a table is missing. A `1` from
`--doctor` means one of the nine checks is red — read the failing line, it names the member and both
numbers where it can.

**Rediscovering a backlog after an incident.** Run `--dry-run` first, read the per-level counts, then
the real run, then `--doctor` and `wallet_reconcile.php`. Never enable the switch to "see what happens":
the dry run shows the same number without paying anybody.

**A `baseline` row is not a missing payment.** It is a level that was already complete at the go-live
seed: the amount is recorded so the member can see it, `ledger_id` is `NULL` and it is never credited
(D-07). The decision to pay those levels is a business decision with its own budget (§18 Q1), not a
repair.

**If the reconcile reports `counter_drift`:** the stored `teammates` disagrees with a from-scratch
recount. Run `php bin\harvest_queue_seed.php --rebuild` to see the member, then `--rebuild --apply` to
repair the counter (never the position), then the catch-up. If it reports `baseline_violation` (a
counter below its `baseline_n`), a descendant left the tree — that cannot happen through the
application, so stop and restore the backup rather than lowering the counter.

**Never edit `team_harvest_awards` or its wallet movement.** There is no void, no reopen and no
correction tool in v1 (D-12): a wrong award is a forward-only business decision recorded in the phase
log (§18 Q3). The reconciler *detects* a hand edit — it never repairs one.

### Team Harvest weekly checks

The stream has no schedule, so the weekly pass is the only regular look at it. Do this once a week
(after the reconciliation) and before any payout run:

| # | Check | Where | Healthy looks like |
|---|---|---|---|
| 1 | The books | `php bin\wallet_reconcile.php` | exit **0**, the **Team Harvest** section clean: credited awards equal their wallet credits, no baseline row has a ledger, no award above the ten-level ladder, and `counter drift` is **0** |
| 2 | The doctor | `php bin\team_harvest_catchup.php --doctor` | exit **0**, nine green lines: clock, tables, settings, seed state, baseline, queue, awards, drift, reconcile |
| 3 | The queue | **Admin → Members → Team Harvest queue** | the queued count, the next position (`MAX(id) + 1`) and the deepest team are the numbers you expect for the week; the card names its next action when it is empty |
| 4 | The liability | **Admin → Reports → Team Harvest bonus** | the **open liability**, labelled *not yet paid*, compared with the month's registration revenue; a jump is a conversation, not a bug |
| 5 | The ledger | **Admin → Commissions → Team Harvest** | new rows since last week are *Paid* with a wallet reference; *Before go-live* rows are history, never a missing payment |
| 6 | Growth | **Admin → Reports → Team Harvest bonus** (accounts per qualified) | the queue's growth is explained by registrations; a burst of fresh accounts around one member is the ring pattern §15.3 warns about |

A failed check 1 or 2 is an **incident**: stop, dump the database, and follow the drill above. Never
"fix" a position or an award by hand.

### How to read the Team Harvest ledger

**Admin → Commissions → Team Harvest** lists one row per **level a member completed** — not per payment
attempt and not per month. Read it left to right:

| Column | What it means |
|---|---|
| the instant | when the level was decided (`credited_at`), the moment a qualification completed the block |
| **Member** / **Position** | who earned it and their stored queue position (`#N`, never a derived count) |
| **Level** | which block of the 3×10 matrix completed |
| **Teammates (n)** / **Threshold** | the counter at the decision and the number the level needed; `n` is always ≥ the threshold |
| **Amount** | the ladder amount **snapshotted** when it was paid; a later ladder edit does not rewrite it |
| **Status** | **Paid** = credited to the withdrawable wallet; **Before go-live** = complete at the seed, recorded and never paid |
| **Wallet reference** | the `ewallet_ledger` id of the credit; *Before go-live* rows have none, because nothing moved |

The six tiles above the rows describe the **whole ledger**, not the filtered page: *Credited* counts
`Paid` rows only, *Before go-live* has its own tile, *Open liability* is what the current counters
would still pay, and the ten-level distribution is always ten rows. Every figure is traceable to a
wallet movement — if a *Paid* row's reference does not resolve, stop: the reconciler should already be
red.

### The launch (Phase 26F) — the go-live order

General Harvest is a **shared board**: the money is a closed form over the queue length `N`, not a
per-member counter. Go-live has one **irreversible** event — the **launch**, which seeds the queue if
needed, **arms** it (records `N₀`, the queue length at that instant, and one `baseline` row for every
block already full at all ten levels) and switches the stream on. Those blocks are recorded for ever
and never paid (D-06). The order is **deploy → configure → launch (dry run) → launch**, and the switch
is the **last** write of one transaction (plan §8.1, D-26-2 = C).

A **fresh install is already launched**: the installer seeds and arms at `N₀ = 0` with the stream off,
so nothing is excluded and nothing is payable until someone enables it. A board that is still unarmed
— an upgrade, a restore, a reset — is launched by its **first enable** (the superadmin switch, or the
CLI below).

**The three variants, and which one this build is.** Under **F-A** the first enable always performs
the launch. Under **F-B** the installer performs it and the enable is a plain write. This build is
**F-C** (D-26-2 = C), which does both: the installer arms a fresh board at `N₀ = 0` with the stream
off, and the first enable arms only a board that is still unarmed (an upgrade, a restore, a reset).
The refusals below are the same in all three, and the switch is always the last write.

```powershell
cd C:\laragon\www\ecowealth\system

# 1. Deploy. A fresh install ends seeded, armed at N0 = 0 and switched OFF.
#    An upgraded board is unarmed; the launch below arms it.

# 2. Configure the ladder. Settings -> Commissions -> General Harvest bonus:
#    all TEN amounts and the payable depth, with the switch still off. The arm
#    freezes the ten amounts (D-23), so price them now; a zero level is refused.

# 2b. Read-only difference check: the members the paid gate would queue, and
#     any row the old registration rule left behind. Exit 0 clean, 1 to review.
php bin\harvest_gate_audit.php

# 3. The decision surface. This writes nothing and prints N0, the row count,
#    the excluded amount and the first positions, level by level. The superadmin
#    Harvest go-live card shows the same numbers.
php bin\general_harvest_launch.php --dry-run

# 4. Read it. Then launch: seed (if needed) -> arm -> switch on, one transaction.
php bin\general_harvest_launch.php
exit 0

#    No terminal? The superadmin switch on Settings -> Commissions -> General
#    Harvest performs the same launch on an unarmed board; on an armed board it
#    is a plain pause/resume and never re-arms.

# 5. Prove it.
#    SELECT level, COUNT(*), MIN(seq), MAX(seq) FROM general_harvest_awards GROUP BY level;
#    SELECT * FROM general_harvest_board;
php bin\wallet_reconcile.php
exit 0
php bin\general_harvest_catchup.php --doctor
exit 0
```

**Read the result.** Step 3 and step 4 print the same `N0`, the same row count and the same excluded
amount — that number is `boardTotal(N₀)`, exactly what the network had already earned. The board then
reads `baseline_n = settled_n = N₀` with `armed_at` and `ladder_hash` set, and the stream is on. Every
baseline row has no wallet reference: `wallet_reconcile.php` is untouched, because the launch moves no
money. `settled_n` is a **position** count, not a money count.

**If the launch is refused.** It writes nothing at all — not the switch, not the seed, not a board
field — so the fix is always "read the message, fix the cause, run it again":

| Refusal | Meaning | What to do |
|---|---|---|
| `superadmin` | An `admin` tried to arm an unarmed board | A superadmin signs the first enable (D-26-1 = A). The switch stays visible but disabled for an `admin` on an unarmed board |
| `enabled` | The stream is switched on | Turn it off first; the order is configure → launch |
| `armed` | A baseline already exists | Nothing to do — this is a one-time act. `--dry-run` still prints the numbers; enable/disable is now a plain pause/resume. A re-arm needs a business reset, safe only while nothing has been paid |
| `seed_blocked` | The queue has positions but no seed marker | Run `bin\harvest_queue_seed.php --dry-run`, review the diff (and `--legacy`), then `--force` only after that review. A web launch never seeds over old rows |
| `not_empty` | The install-time launch found a non-empty queue | This is not a fresh install; do not arm it at `N₀ = 0`. Restore the board or use the normal launch |
| `invalid_ladder` | A level is priced at `0.00` | Price **all ten** levels. The arm freezes them (D-23) |
| `not_gapless` | `COUNT(*) <> MAX(id)` on `harvest_queue` | A queue hole is out-of-band corruption; restore the queue from a backup. Never delete or renumber a position |
| `legacy_gate` | The queue was built by the old registration rule | Report it with `bin\harvest_queue_seed.php --legacy`, then reset and reseed in a maintenance window (26E, spec §5.3) |

**If the launch is run twice:** the second run refuses `armed`, exits `1` and writes nothing — not a
row, not a board field, not an audit entry. That is not an error. Do not look for a `--force` on the
launch: there is none, and the baseline never moves.

**If the dry run's `N0` is not what you expected** (a deploy queued members, a seed ran late): stop.
The launch records whatever the queue holds at that instant, and the dry run is the only chance to see
it before it is frozen. Fix the queue first — never launch "and fix it after".

**Never edit `general_harvest_awards` or the board row by hand.** The baseline is the stream's
auditable record of what was owed before it existed; a manual `UPDATE baseline_n` makes every later
settlement a fiction. To abandon the stream entirely, the plan's rollback is `UPDATE
general_harvest_board SET baseline_n = NULL, armed_at = NULL, armed_by = NULL, settled_n = 0,
ladder_hash = NULL` plus `TRUNCATE general_harvest_awards` — no money exists to reverse at this point.

---

### The manual arm (the repair/diagnostic path, Phase 21C)

The launch above is the normal path. The arm job remains for repairs and diagnosis on an unarmed
board: it writes only the baseline, never the switch, so the stream still has to be enabled after it.

```powershell
cd C:\laragon\www\ecowealth\system

# 1. Deploy 21A-21C. The stream ships off (general_harvest_enabled = 0) and the
#    board unarmed: nothing can pay, and no settlement exists yet.

# 2. Confirm Phase 20's queue is live. The arm refuses an empty marker.
#    SELECT value FROM settings WHERE key_name = 'team_harvest_ledger_since';

# 3. Configure the ladder. Settings -> Commissions -> General Harvest bonus:
#    all TEN amounts and the payable depth, with the switch still off. The arm
#    freezes the ten amounts (D-23), so price them now; a zero level is refused.

# 4. The decision surface. This writes nothing and prints N0, the row count, the
#    excluded amount and the first positions, level by level. The superadmin
#    Harvest go-live card shows the same numbers and can arm without a terminal.
php bin\general_harvest_arm.php --dry-run

# 5. Read it. Then record the baseline: one transaction, one audit row.
php bin\general_harvest_arm.php
exit 0

# 6. Prove it.
#    SELECT level, COUNT(*), MIN(seq), MAX(seq) FROM general_harvest_awards GROUP BY level;
#    SELECT * FROM general_harvest_board;
php bin\wallet_reconcile.php
exit 0
```

**Read the result.** Step 4 and step 5 print the same `N0`, the same row count and the same excluded
amount — that number is `boardTotal(N₀)`, exactly what the network had already earned. The board then
reads `baseline_n = settled_n = N₀` with `armed_at` set. Every row is `baseline` with no wallet
reference: `wallet_reconcile.php` is untouched, because the arm moves no money. `settled_n` is a
**position** count, not a money count — it says "every block up to `N₀` has been recorded", and the
settlement (21D) starts at `settled_n + 1`.

**If the arm is refused.** It writes nothing at all, so the fix is always "read the message, fix the
cause, run it again":

| Refusal | Meaning | What to do |
|---|---|---|
| `enabled` | The stream is switched on | Turn it off on the card; the order is configure → arm → enable |
| `armed` | A baseline already exists | Nothing to do — this is a one-time act. `--dry-run` still prints the numbers. A re-arm needs a business reset, which is safe only while nothing has been paid |
| `unseeded` | `team_harvest_ledger_since` is empty or malformed | Run `bin\harvest_queue_seed.php` (Phase 20) first: without a seeded queue `N₀` is a number about nothing |
| `invalid_ladder` | A level is priced at `0.00` | Price **all ten** levels on the card. The arm freezes them: a zero level could never be paid, even if the depth were raised later (D-23) |
| `not_gapless` | `COUNT(*) <> MAX(id)` on `harvest_queue` | A queue hole is out-of-band corruption; restore the queue from a backup. Never delete or renumber a position to "fix" it |

**If the arm is run twice:** the second run refuses `armed`, exits `1` and writes nothing — not a row,
not a board field, not an audit entry. That is not an error. Do not look for a `--force`: there is
none, and the baseline never moves.

**If the dry run's `N0` is not what you expected** (a deploy queued members, a seed ran late): stop.
The arm records whatever the queue holds at that instant, and the dry run is the only chance to see it
before it is frozen. Fix the queue first — never arm "and fix it after".

**Never edit `general_harvest_awards` or the board row by hand.** The baseline is the stream's
auditable record of what was owed before it existed; a manual `UPDATE baseline_n` makes every later
settlement a fiction. To abandon the stream entirely, the plan's rollback is `UPDATE
general_harvest_board SET baseline_n = NULL, armed_at = NULL, armed_by = NULL, settled_n = 0` plus
`TRUNCATE general_harvest_awards` — no money exists to reverse at this point.

---

### General Harvest award and reconcile drill (Phase 21D)

After the launch the stream is already on. This drill settles any backlog that built up while it was
off, and proves the books with the reconciler and the doctor. This is the stream's only money
movement, and every figure is traceable to a wallet movement.

```powershell
cd C:\laragon\www\ecowealth\system

# 7. Turn the stream on. From this second, every queue append settles one position inline.
#    The card on /admin/settings shows "armed, switch on".
setting_set general_harvest_enabled 1   (via /admin/settings, switch on)

# 8. Settle the backlog created between the arm and the switch.
php bin\general_harvest_catchup.php
exit 0

# 9. Prove the books.
php bin\wallet_reconcile.php
exit 0

# 10. Doctor the stream.
php bin\general_harvest_catchup.php --doctor
exit 0
```

**Read the result.** Step 8 writes one award per newly-complete block and one withdrawable wallet
credit per award, in board order. A second run pays nothing — the engine is idempotent
(`settled_n` is exact, and `UNIQUE (seq, level)` anchors each award). Step 9's **General Harvest**
section reports `Σ credited = boardTotal(settled_n) − boardTotal(baseline_n)` and `Σ baseline =
boardTotal(baseline_n)`, with zero mismatches. Step 10's doctor is green when the ladder is priced,
the queue is gapless, every credited award names its wallet movement, and the closed form agrees
with the ledger.

**If the catch-up is refused `disabled`:** the stream is still off — turn it on first (step 7).
**If refused `unarmed`:** the board has no baseline — run the launch first.
**If the doctor is red:** read the failing check. A `per_level_prefix` failure means a row was
deleted or hand-edited — restore from backup, never edit the ledger by hand. A `credit_link`
failure means a wallet movement is missing — the settlement writes award and credit in one
transaction, so this only happens if something outside the engine touched the books.

**Exit codes:** `0` clean, `1` refused or a problem found, `2` database unreachable.

---

## 3. Backups, install, reset and restore

### What to back up

| Item | Why |
|---|---|
| **Database** `ecowealth_sneat` | every order, wallet, ledger row, audit entry |
| `system/app/config.local.php` | DB credentials and local flags (never committed) |
| `system/public/uploads/` | product/package images and payment proofs |
| `docs/` and the repo | the runbook and the phase history |

`backups/` is git-ignored; keep copies **outside** the web root. Never expose a dump through Apache.

### Take one

```powershell
$dump = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe'
New-Item -ItemType Directory -Force backups\$(Get-Date -Format yyyyMMdd) | Out-Null

& $dump -u root --no-tablespaces --single-transaction --routines --triggers `
    --default-character-set=utf8mb4 ecowealth_sneat > backups\$(Get-Date -Format yyyyMMdd)\db.sql
```

- `--single-transaction` gives a consistent InnoDB snapshot without locking the shop.
- `--no-tablespaces` avoids the `PROCESS` privilege error on a restricted MySQL account.
- Verify the file is not 0 bytes and starts with `-- MySQL dump`.

Back up **before every migration** and keep the last seven daily dumps plus one monthly dump.

### Restore drill (executed 2026-11-11)

The Phase 15 gate requires a real restore, not just a dump. The drill that was signed off:

```powershell
# 1. Dump the live dev database.
& $dump -u root --no-tablespaces --single-transaction --routines --triggers `
    --default-character-set=utf8mb4 ecowealth_sneat > backups\phase-15\db-restore-drill-source.sql

# 2. Restore into a scratch schema (never the live one).
& $mysql -u root -e "DROP DATABASE IF EXISTS ecowealth_sneat_restore_test;
                     CREATE DATABASE ecowealth_sneat_restore_test
                       CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content backups\phase-15\db-restore-drill-source.sql -Raw |
    & $mysql -u root ecowealth_sneat_restore_test

# 3. Give the app's MySQL user access to the scratch schema.
& $mysql -u root -e "GRANT ALL PRIVILEGES ON ecowealth_sneat_restore_test.* TO 'ecowealth'@'127.0.0.1';
                     FLUSH PRIVILEGES;"

# 4. Point the app at it without editing config: ECO_DB_NAME is read by config.php.
$env:ECO_DB_NAME = 'ecowealth_sneat_restore_test'
php bin\wallet_reconcile.php          # exit 0
Remove-Item Env:ECO_DB_NAME

# 5. Drop the scratch schema when done.
& $mysql -u root -e "DROP DATABASE IF EXISTS ecowealth_sneat_restore_test;"
```

**Result (2026-11-11):** dump 1,159,406 bytes; restore exit 0; row counts identical to the source
(26 users · 16 orders · 48 ledger rows · 12 commissions · 2 payout requests · 1,781 audit rows ·
45 settings); `wallet_reconcile.php` exit 0; `HealthService` 7/7 checks clean against the restored
copy. The scratch schema was dropped afterwards.

**Recovery point:** a dump taken with `--single-transaction` is consistent to the instant it
started. A full restore on this machine took under ten seconds. Restoring onto a different host
also needs `config.local.php`, the uploads folder and the `system/storage` folders.

### Install a fresh database

Every install path ends at the same state: **36 tables, 77 settings, 2 staff accounts, 7
products, 2 packages, 18 ladder levels, 10 package contents, 10 Team Harvest ladder rows, 0 members,
0 codes**. None of them may be run against a schema that already holds data — `install.sql` is
fresh-install only, and an existing database is upgraded with `database/migrations/NNN_*.sql`
([§5](#5-deploying-an-update)).

**Local (Laragon) through the MySQL client** — fastest and exact:

```powershell
# once: create the schema and user (system/README.md quick start has the SQL)
mysql -u root ecowealth_sneat < database/install.sql

# verify
mysql -u root ecowealth_sneat -e "SHOW TABLES; SELECT COUNT(*) FROM settings;"
```

**Local with operator-chosen staff passwords** (imports the same bundle, verifies it, writes
`storage/install.lock`):

```powershell
php bin/db_install.php --check
php bin/db_install.php --database=ecowealth_sneat --force `
  --admin-email=owner@example.com --admin-password-stdin `
  --superadmin-email=owner+super@example.com --superadmin-password-stdin
```

**Online through phpMyAdmin (no SSH):** create the empty database and user in hPanel, select
the schema in phpMyAdmin, **Import** → `database/install.sql` → **Stop on error** → **Go**, and
read the footer counts.

**Online through the browser installer (no SSH):** upload the app, create
`config.local.php` with `APP_ENV=production` and a 32+ character `INSTALL_KEY`, then open
`https://…/system/install.php`, resolve every red preflight row, fill the site name and both
staff credentials, paste the key, and type `INSTALL`. The success page lists the accounts
(never their passwords), the verification counts and the lock path; delete `public/install.php`
immediately afterwards.

After any install: sign in, change both staff passwords if the static bundle was used (it seeds
`Admin@123` / `Super@123`), run the verification pack in [deploy.md §11.6](deploy.md#116-check-the-database),
and retire the tools ([§7](#7-go-live-checklist-plan-96)). If an import fails midway, do **not**
re-run the bundle: drop the schema, recreate it and import again (or restore the pre-install
dump).

### Reset a development/QA database

A reset returns a **scratch or development** schema to the clean install state and keeps both
staff accounts and the configuration. It is the supported way to clear test members, orders,
wallets and codes; it is **not** a restore, a backup or an uninstall.

```powershell
# 0. It has no undo: take the dump above, or make sure the schema is disposable.
$env:ECO_DB_NAME = 'ecowealth_sneat_qa'

# 1. Look first. --dry-run writes nothing and prints the statement plan.
php bin\db_reset.php --dry-run

# 2. Reset. Type the database name at the prompt.
php bin\db_reset.php

#    Non-interactive form (CI, scripts): --force skips only the prompt.
php bin\db_reset.php --force --confirm=$env:ECO_DB_NAME --codes=5 --code-package=1

# 3. Prove it: the same four reconciliations the reset itself runs.
php bin\wallet_reconcile.php          # exit 0

# 4. Point the app at the schema and sign in as admin (password unchanged).
#    Confirm /admin/members = 0, /admin/orders = 0 and the catalogue is intact.
Remove-Item Env:ECO_DB_NAME
```

#### Through the web console (development/QA)

When there is no terminal, use `http://localhost/ecowealth/system/reset.php`:

1. Sign in as an `admin` or `superadmin` first; a member gets **403** and an S-Login
   (impersonated) tab gets **403**.
2. Check the preview counts and the "what will be cleared" list.
3. Tick the backup acknowledgement, type `RESET`, choose the catalogue/audit/upload/code
   options, and submit. The Reset button is disabled until the phrase and the
   acknowledgement are present; the server re-checks both.
4. Read the report page: step log, verification checklist, warnings, before/after counts and
   the fresh codes (click to copy). Refresh re-renders the report and never runs again;
   **Done** clears it from the session.
5. Take the same post-reset checks as the CLI path (`/admin/members` = 0, `/admin/orders` = 0,
   catalogue intact, `php bin\wallet_reconcile.php` exit 0 when CLI is available). If Harvest
   is in use, follow the report's **Next: re-enable Harvest from the Settings toggles** card:
   sign in as **superadmin**, open **Settings → Commissions → General Harvest bonus**, turn
   its switch on and press **Save settings**. Because the board is unarmed, that single save
   seeds the shared queue, arms the board and enables General Harvest. Then turn the **Team
   Harvest** switch on and save; the queue is already seeded, so that is enough. **Settings →
   Harvest go-live** is the optional manual path: seed the queue (`SEED`), arm the board
   (`ARM`), then enable the streams (`seed → arm → enable`). Only a superadmin can make the
   first General Harvest save or use the go-live card.

Do **not** put this page on a production host. Production returns the branded **404**
unless `DB_RESET_ENABLED` is explicitly `true`; even then only a superadmin may use it and
the confirmation is the database name. Delete `public/reset.php` after the QA round.

What it does, in one transaction: deletes S-Login and remember-me sessions, orders and their
children, carts, addresses, ledger, top-ups, transfers, payouts, commissions, activations,
codes and finally the **members** (staff rows survive); resets both staff rows to the install
defaults; switches both Harvest streams off, clears `team_harvest_ledger_since` and returns
the General Harvest board to unarmed (safe pre-launch state: both Harvest doctors stay green
and neither stream blocks the seed or the arm); optionally deletes and re-seeds the catalogue
(`--reset-catalogue`); optionally clears the audit log (`--clear-audit`); bumps every live
revision; writes `last_reset_at`/`last_reset_by` and one `system.db_reset` audit row. After the commit it resets
the AUTO_INCREMENT counters of empty tables and deletes proof images under
`public/uploads/proofs/` (unless `--keep-uploads`). It then verifies the result and exits `1`
if any check fails.

| Rule | Why |
|---|---|
| **Never run it on production without an approved change window** | `APP_ENV=production` needs `--allow-production`; the web console (IR-6) is off by default |
| **Never run it on a schema you cannot lose** | The only recovery is the dump from §3 |
| **Never patch `users` balances by hand after a failure** | Read the verification detail and restore the backup; the services are the only writers |
| **The confirmation is a database name, not `y`** | It makes the target explicit and cannot be satisfied by an accidental Enter |
| **`--keep-uploads` still deletes the rows** | It only leaves the image files behind (they become orphans) |

If the transaction fails, the report says nothing was deleted — re-run after fixing the
cause. If the reset commits but verification fails, the data is reset: run
`php bin\wallet_reconcile.php`, read the failing check, and restore the pre-reset dump if real
money was involved. Full engine detail: `dmp/plan-ecowealth-install-reset.md` §7; CLI flags:
`php bin\db_reset.php --help`.

---

## 4. Money: what to check and what never to do

### Invariants (plan §6.8)

1. `users.ewallet_balance` = credits − debits in `ewallet_ledger`.
2. `withdrawable_balance ≤ ewallet_balance` and both ≥ 0.
3. Credited commission rows equal the commission ledger total.
4. Every order total equals the sum of its lines.
5. No product holds more stock than it has.
6. Every award points at a real activation and its ledger row; every approved activation is processed.
7. Every completed payout has one ledger debit; a rejected payout has one refund and no hold.
8. Every credited or voided repeat-purchase award has its `ref_type='unilevel'` credit; every
   `ref_type='unilevel_reversal'` debit equals the award's `reversed_amount`; a `pending` or
   `cancelled` award has **no** ledger row.
9. `shop_orders.unilevel_total` equals the sum of that order's **`pending` + `credited`** awards (the
   awarded total, not the released total).

Checks 1–3, 7 and 8 are also the five service reconciliations behind
`bin\wallet_reconcile.php`; the Reports page adds 4–6 in the **Finance health** widget.

### If a mismatch appears

1. **Do not edit `users.ewallet_balance` and do not delete ledger rows.** The ledger is the audit
   trail; deleting it turns one visible problem into an untraceable one.
2. Run `php bin\wallet_reconcile.php --json` and note the affected user ids and amounts.
3. Open **Admin → E-wallet monitor → the member** and match the latest ledger row
   (`balance_after`, `withdrawable_after`) against the wallet.
4. Search **Admin → Audit log** for the member and the period; a correct movement always has an
   audit row or an order/commission/transfer/payout reference.
5. Fix forward: a correction is a new `adjustment` movement (or a `voided` commission plus an
   adjustment), written by an admin through a service — never an `UPDATE users SET …` from SQL.
6. Re-run the reconciliation and the Reports health card; both must be clean before the incident is
   closed. Record what happened in the phase log.

### Repeat-purchase awards — real-time credit and legacy release (Phases 17C–17F + 18 + step 4)

**What it pays.** A paid shop order awards the product's 1–10 ladder to the buyer's sponsor chain:
level 1 is the direct sponsor, level 10 the tenth upline. The buyer earns nothing. Each paid order now
credits the upline's **withdrawable** wallet (`ref_type = 'unilevel'`,
`ref_id = unilevel_awards.id`) in the **payment transaction**: there is no hold and no delivery wait for
a new award. The hourly release job serves only **legacy** `pending` rows written before real-time
credit; those still wait for delivery plus their snapshotted `hold_days`.

The stream is off until **both** `settings.unilevel_enabled = 1` and the product's
`products.unilevel_enabled = 1` was on **when the order was created**: both switches are copied onto the
order line, so a later change never affects an earlier sale. An order paid with either off is stamped
with a zero total and can never be paid later.

The award states are the whole operational picture:

| `status` | Money | Meaning |
|---|---|---|
| `pending` | none | **legacy only**: earned at payment under the old escrow; releases after delivery + its hold |
| `credited` | one `unilevel` credit | the normal state — credited at payment; `credited_at` and `ledger_id` set |
| `cancelled` | none | a **legacy** order was cancelled before release; never paid, **no shortfall** |
| `voided` | one reversal debit | released then reversed by the safety net; `reversed_amount` may be less than `amount` |
| `skipped` | none | the recipient was ineligible; an audit note, never money |

`shop_orders.unilevel_total` is the **awarded** total — `pending + credited`. For a new order the two
are the same figure.

**A paid order with a bonus line cannot be cancelled.** `PaymentService::cancelByAdmin()` refuses it and
the order page shows a locked card. The money is already in the recipients' wallets, and there is no
replacement-order flow. An **unpaid** order can still be cancelled, and a paid order whose lines carry
no bonus switch can be cancelled when **Enable Cancel of Order** is on.

**Weekly checks.**

```sql
-- Paid orders the app paid but the stream never decided (should be empty).
SELECT o.id, o.order_no, o.paid_at FROM shop_orders o
 WHERE o.paid_at >= (SELECT value FROM settings WHERE key_name = 'unilevel_ledger_since')
   AND o.status IN ('paid','packing','ready_to_ship','shipped','delivered','completed')
   AND o.unilevel_processed_at IS NULL
   AND EXISTS (SELECT 1 FROM shop_order_events e WHERE e.order_id = o.id AND e.to_status = 'paid');

-- Award status counts and money by period (a quick finance read: pending is legacy, not yet paid).
SELECT DATE_FORMAT(paid_at, '%Y-%m') AS period, status, COUNT(*) AS n, SUM(amount) AS amount
  FROM unilevel_awards GROUP BY period, status ORDER BY period DESC, status;

-- Unrecovered shortfalls: released money the wallet could not return. Only voided awards count.
SELECT order_id, user_id, amount, reversed_amount, amount - reversed_amount AS shortfall
  FROM unilevel_awards WHERE status = 'voided' AND reversed_amount < amount ORDER BY id DESC;
```

**The legacy pending checks (weekly, and whenever a member asks about an old pending bonus).**

```sql
-- 1. Pending total and count: the liability that is earned and not yet in a wallet.
SELECT COUNT(*) AS pending_awards, COALESCE(SUM(amount), 0) AS pending_total
  FROM unilevel_awards WHERE status = 'pending';

-- 2. The oldest pending award and its age — a large age means an undelivered order.
SELECT MIN(a.created_at) AS oldest_pending,
       DATEDIFF(NOW(), MIN(a.created_at)) AS age_days
  FROM unilevel_awards a WHERE a.status = 'pending';

-- 3. Pending awards on shipped orders (in transit, waiting for delivery — normal but watch the age).
SELECT o.id, o.order_no, o.shipped_at, COUNT(*) AS awards, SUM(a.amount) AS amount
  FROM unilevel_awards a JOIN shop_orders o ON o.id = a.order_id
 WHERE a.status = 'pending' AND o.status = 'shipped'
 GROUP BY o.id, o.order_no, o.shipped_at ORDER BY o.shipped_at ASC;

-- 4. Due but not released: the release job should have credited these. Must be 0 after a clean run.
SELECT a.order_id, COUNT(*) AS awards, SUM(a.amount) AS amount,
       MIN(DATE_ADD(COALESCE(o.delivered_at, o.completed_at), INTERVAL a.hold_days DAY)) AS first_due
  FROM unilevel_awards a JOIN shop_orders o ON o.id = a.order_id
 WHERE a.status = 'pending'
   AND o.cancelled_at IS NULL
   AND o.status IN ('delivered','completed')
   AND COALESCE(o.delivered_at, o.completed_at) IS NOT NULL
   AND DATE_ADD(COALESCE(o.delivered_at, o.completed_at), INTERVAL a.hold_days DAY) <= NOW()
 GROUP BY a.order_id ORDER BY first_due ASC;

-- 5. A cancelled order must never keep a pending award. Must return 0 rows.
SELECT o.id, o.order_no, o.cancelled_at, COUNT(*) AS pending_awards
  FROM unilevel_awards a JOIN shop_orders o ON o.id = a.order_id
 WHERE a.status = 'pending' AND o.cancelled_at IS NOT NULL
 GROUP BY o.id, o.order_no, o.cancelled_at;
```

`php bin\wallet_reconcile.php` reports a **Repeat-purchase** section (pending/cancelled counts and
amounts, credited/released, the `unilevel` and `unilevel_reversal` totals, and the baseline). Exit 0
means the awards, their wallet movements and the order totals agree. Stuck pending is printed as a
warning, not a mismatch.

**The release job and its doctor.** Run the job by hand only to catch up or to diagnose; the hourly
cron does the real work ([`cron.md` §6](cron.md)).

```powershell
php bin\unilevel_release.php --doctor     # clocks, switches, hold, pending, oldest, due, undelivered, stuck, cancelled_due, lock, log
php bin\unilevel_release.php --dry-run    # the orders/awards it would credit; changes nothing
php bin\unilevel_release.php              # release everything due (one transaction per order)
php bin\unilevel_release.php --order=93   # one order, still under the normal due rule
```

In a browser: `http://localhost/ecowealth/system/cron/unilevel_release.php?doctor=1` (loopback is
trusted; any other caller needs `?key=`). The HTTP form works when there is no terminal.

**If a release is wrong.**

1. **Do not hand-edit `unilevel_awards`, `unilevel_periods` or any wallet row.** The award row *is* the
   money ledger; changing a status or a `ledger_id` by SQL breaks the reconcile and the audit trail.
2. `--doctor` first: `cancelled_due` must be `0`; `due_now` should be `0` right after a run; a large
   `undelivered`/`stuck_shipped` figure is a fulfilment problem, not a release bug.
3. `errors>0` in the log (exit 1) means the order's transaction rolled back: the awards are still
   `pending` and the next run retries them. Fix the cause (wallets, database) and let it retry.
4. A credit that looks wrong is a reconcile question: run `php bin\wallet_reconcile.php --json`, then
   read the award's `ledger_id`/`credited_at` against the wallet statement. A missing or duplicated
   movement is a developer incident with a one-off script and its own approval — never a manual
   `UPDATE`.

**Pausing releases.** Set `settings.unilevel_release_enabled = 0`. The job then exits 0, logs a
`WARN` and credits nothing; legacy pending awards keep their due dates, so they release on the first
run after the switch is back on. A new award is not affected: it was credited when its order was paid.
Do not “pause” by turning off the master switch — `unilevel_enabled = 0` stops *new* awards at payment
and still lets the legacy pending ones release.

**Rollback and roll-forward.** The release is safe to pause (`unilevel_release_enabled = 0`) and safe
to resume; there is no lost money either way. A paid order with a bonus line cannot be cancelled, so a
new credit is never reached by a cancellation. A legacy `pending` award is always cancelled with its
order, with no wallet movement. Do not bypass the gates with a direct SQL status change. If a credited
award must be undone, that is a reversal decision for the developer and finance, not an `UPDATE`; the
only tool is `UnilevelService::reverseForOrder()` under its own approval.

**The month clock (weekly, and on the 1st).** The Active rule reads the month that just ended. Confirm
the snapshot exists before you trust a "not Active" complaint:

```sql
-- The months that have a snapshot, newest first (the period card shows the same rows).
SELECT period, members_total, qualified_count, award_total, threshold, closed_at
  FROM unilevel_periods ORDER BY period DESC LIMIT 6;

-- A month with paid activity but no header is the one failure that matters: run the close.
SELECT DISTINCT DATE_FORMAT(paid_at, '%Y-%m') AS period
  FROM shop_orders WHERE paid_at IS NOT NULL
   AND paid_at >= (SELECT value FROM settings WHERE key_name = 'unilevel_ledger_since');
```

```powershell
php bin\unilevel_month_close.php --doctor     # both clocks, the threshold, closed and pending months, lock, log
php bin\unilevel_month_close.php --dry-run    # what the next run would close; writes nothing
```

The job runs at **00:15 on the 1st**; a missed run catches up on every pending month, oldest first. A
closed month is final — there is no reopen, so never hand-edit `unilevel_activity` or
`unilevel_periods`. If the doctor reports a clock drift, fix `DB_TIMEZONE`/the host time before the
close runs: the snapshot decides who is Active, and the engine's live fallback is only as good as the
clock it reads.

If cron cannot run, press **Run month close** on **Admin → Settings**. It runs this job and the Royalty
close in the same order, and a timed-out Royalty payment resumes on the next press (see §2,
*Run the month close by hand*).

> **The month close's `award_total` is the month's EARNED repeat-purchase money: `pending + credited`.**
> A bonus that was still pending at close is included, and a later cancellation does not rewrite the
> closed month (the period is an immutable snapshot). Do not “correct” a closed period when an award is
> cancelled afterwards.

**If it fails.**

1. Read the mismatch kind: `total`, `reversal_total`, `missing_ledger`, `orphan_ledger`, `amount`,
   `reversal_amount`, `order_total`, `pending_on_cancelled`, `pending_ledger` or `unstamped`.
2. Do **not** delete an award or a ledger row, do **not** edit `users.ewallet_balance`, and do **not**
   hand-edit an award's `status`: the ledger is the audit trail. A missing movement is repaired by
   fixing the cause, then asking a developer for a one-off correction script with its own approval.
3. `missing_ledger` / `amount` / `pending_ledger`: a `credited`/`voided` row has no wallet movement, or a
   `pending`/`cancelled` row has one. Re-run the release for that order (`--order=ID`) only when the
   award is still `pending`; otherwise escalate.
4. `pending_on_cancelled`: a cancelled order kept a pending award — the exact bug the cancellation path
   exists to prevent. Pause releases, take a backup, run the reconcile and escalate.
5. `unstamped`: an order was paid through the app but the hook did not run. Do **not** re-run it
   blindly; open the order, confirm the awards are absent, then have a developer call
   `UnilevelService::onOrderPaid()` once and re-run the reconcile.
6. `order_total`: `shop_orders.unilevel_total` disagrees with the `pending + credited` awards. A
   cancellation recomputes it; a manual correction is a developer script, never an
   `UPDATE … SET unilevel_total`.

**Reversing a payout is not a supported operator action.** A **paid** order that includes a product
with the unilevel or royalty switch on is **locked**: `PaymentService::cancelByAdmin()` refuses it and
the order page shows a locked card. There is no replacement-order flow yet, so do not try to work
around the block.

- An **unpaid** order can still be cancelled; it never produced an award.
- A paid order whose lines carry **no** bonus switch can be cancelled when **Settings → Shop →
  Enable Cancel of Order** is on (it ships off). Turn the switch back off afterwards.
- **Legacy** `pending` awards are cancelled with their order, with no wallet debit and no shortfall.
- **Credited** awards are only reached by the developer safety net (`UnilevelService::reverseForOrder()`,
  run outside the order screen). It debits only the withdrawable balance and records the rest as a
  shortfall. There is no setting that turns this on or off.

A negative balance is impossible. A wallet rule never blocks a cancellation; the gates are **Enable
Cancel of Order** (off) and the paid-order bonus lock (permanent).

**Turning it off.** Set `settings.unilevel_enabled = 0` first; new payments are stamped and pay
nothing immediately. Existing `pending` awards still release unless `unilevel_release_enabled` is also
off (see **Pausing releases**). Existing `credited` money stays in the wallets and in
`unilevel_awards` — it is real money and a code rollback must not delete it. The ledger remains
reconcilable because the command reads the tables, not the code path.

**Who writes the clock.** `unilevel_activity` / `unilevel_periods` are written only by
`UnilevelCycle::close()` (17C) and, from 17F, by its scheduled job — never from a page. A member with
no snapshot row is Active. If the close is late or missed, the engine computes the same aggregate
live, so a payment is never blocked by the job; the snapshot is what makes the answer auditable.

### Double-spend and duplicate guards already in place

- Order placement: unique idempotency key + `SELECT … FOR UPDATE` on stock.
- Commissions: unique `(type, source_user_id, user_id, level)` + `commission_processed_at`.
- Repeat-purchase: unique `(order_item_id, user_id, level)` + `shop_orders.unilevel_processed_at` +
  the wallet's `(user, ref_type, ref_id, type)` replay.
- Transfers: one transaction writes the sender debit, recipient credit and fee credit; a refused
  transfer writes nothing.
- Payouts: the amount is held at request time; one open request per member; status guards refuse a
  second approval/completion and refund exactly once on rejection.
- Registration codes: `UPDATE … WHERE status='unused'` with a row-count check.

---

## 5. Deploying an update

Full instructions are in [`deploy.md`](deploy.md). The short version:

1. Back up the database (§3) and the current files.
2. Copy the files; keep `config.local.php` and `uploads/` from the server.
3. Apply migrations in order — the current build is at
   **033_upline_support.sql** (Upline Support; before it `032` was the product royalty switch, the
   two order-line snapshots and the removal of `unilevel_reversal_enabled`; the landing-page
   fields were `031`, the Royalty bonus `023`, the order-cancellation kill switch `022`, the
   repeat-purchase escrow `021` and the Phase 17 build `020`).
   `php bin` has no migration runner; import with the MySQL client, then compare with
   `database\schema.sql` (`php tests\run.php Migration` does that automatically on a scratch
   schema). Never import `database/install.sql` into an existing database: it is fresh-install
   only and its guard stops the import.
4. Visit `/admin/reports` and `/admin/audit`; both must render.
5. Run `php bin\wallet_reconcile.php`; exit 0.
6. Run the smoke test if the machine has PHP and curl:
   `powershell -NoProfile -File tests\smoke.ps1`.

Phase 15 adds no new hosting requirement: the security headers are sent by PHP, the reports and
audit pages read existing tables, and `019` only adds indexes.

---

## 6. Incident playbooks

### The site answers 503

Expected while `maintenance_mode = 1` on **Admin → Settings → General**. Admins and superadmins
bypass it; the front door and cron are unaffected. Turn it off in the same card. If the card is
unreachable, set `maintenance_mode` to `0` in `settings` and clear the browser cache.

### "Database connection failed"

Check MySQL is running, then `system/app/config.local.php` (host, port, user, password, database),
then that the `ecowealth` user still has privileges on the schema. The page never shows credentials
or a stack trace; the detail is in PHP's `error_log`.

### A payment proof is stuck or a manual order cannot be verified

1. **Admin → Orders → filter `payment_review`.**
2. Open the order: the proof pane shows the attempt, amount and reference.
3. Verify only when the amount and reference match the order and the reference is not reused by
   another order; otherwise reject with a reason — that releases the reserved stock and opens the
   correction window.
4. An admin may not verify their own order (self-review guard). A second admin must do it.

### A member says money left the wallet unexpectedly

1. **Admin → E-wallet monitor → the member**: every debit names its `ref_type` and reference.
2. If it is a shop order, open the order; an e-wallet order is paid at checkout by design.
3. If it is a transfer, open **Wallet → Transfers**; the sender, recipient, fee and note are there.
4. If it is a payout, open **Payouts**; the hold happened when the member asked.
5. Only after the trail is understood, correct forward with an adjustment (see §4).

### A Royalty month is missing, stuck or looks wrong

1. **Is the month due?** Only a **completed** month can close; the current month is a labelled preview.
   The operations panel's **Pending periods** names every completed month with no header.
2. **Did the job run?** Read `system/storage/logs/royalty_month_close-YYYY-MM.log`: one line per run
   (`closed= periods= award= paid= amount= skipped= status= paused=`). `[SKIP ] busy` is an
   overlapping run (harmless); `[ERROR]` names the refusal.
3. **Doctor first:** `php bin\royalty_month_close.php --doctor`. Exit **1** is a hard failure (a
   missing table, a clock skew over 2 s, an invalid stored ladder, a paid month with a pending row, a
   malformed baseline) and the failing line names it. A `WARN` line with exit **0** is a paused
   payment switch, a pending month or an evaluated month older than 48 hours.
4. **Evaluated but unpaid:** `php bin\royalty_month_close.php --pay-only --period=YYYY-MM` pays it
   exactly once; the operations panel prints the exact command for the month it names.
5. **Skipped:** the stream was off when that month closed. A skipped month is final and is never paid
   later; turn `royalty_enabled` on **before** a close (see §2's enable-at-a-month-boundary note).
6. **"The amount is wrong":** open the ledger row and compare the stored GS/PS/quota/rates with the
   month's paid orders (`paid_at` inside the month, cancelled orders excluded). Ranks are derived at
   the period-end cutoff and never stored, so a tree change after the close cannot move an award. A
   closed month is never recalculated: if it was closed with the wrong ladder, that is a finance
   correction outside the app — record it, then change the setting for the next month.
7. **A member who was skipped:** read the stored reason on their statement or on
   **Admin → Members → member → Royalty** — `group sales below quota`, `account is not active`,
   `membership is not active` or `zero amount`.
8. **Never edit `royalty_awards`, `royalty_periods` or a `royalty` ledger row by hand.** The wallet
   ledger is the source of truth, the engine is the only writer, and `php bin\wallet_reconcile.php`
   must stay clean.

### A Product binary award never arrives

1. **Is the stream on?** **Admin → Settings → Commissions → Product binary** — "Product binary enabled"
   must read On. Off renders the offer nowhere and pays nothing (D-16).
2. **Health panel:** **Admin → Reports** — **Product binary readiness** must be `pass`; **Product binary
   escrow** names how many pending awards are owed and their age. If escrow shows pending awards, they
   are owed, not lost.
3. **Is the release job running?** Read `system/storage/logs/unilevel_release-YYYY-MM.log`: one line per
   run. `stream=binary` with `errors=0` means binary awards are being credited. `stream=unilevel` only
   means binary is not in this run — the cron default is `--stream=all` (cron.md §6). `errors>0`
   names the failing order; pending awards stay `pending` and retry on the next run.
4. **Doctor:** `php bin\unilevel_release.php --doctor` must be green (lock, log folder, both switches).
5. **Preview:** `php bin\unilevel_release.php --stream=binary --dry-run` lists the due binary awards and
   their recipients; it credits nothing. Run the real run without `--dry-run` when the list is right.
6. **Points drift:** if a member's cached balance disagrees with the ledger, `php bin\binary_audit.php
   --check` names the node; `--fix` repairs the caches without touching awards, volume or wallets.
7. **Never edit `binary_awards`, `binary_nodes` or `binary_volume` by hand.** The ledger is the source
   of truth and `php bin\wallet_reconcile.php` must stay clean.

### A registration code will not redeem

`unused` codes can expire; an expired code is refused with a message and flipped to `expired`.
Check **Admin → Codes** for the code's status and expiry, and whether it was already used (the used
member is recorded). Codes are case-insensitive and single-use.

### A super-login session is stuck

Sessions expire after 8 hours, on IP/user-agent change, on member suspension and on **Exit**. If a
tab is closed without Exit, the console marks it `expired` on the next load or when the sweep runs.
**Admin → S-Login console** shows the state; the audit trail keeps both ends. A raw token is never
stored, so a lost link cannot be re-offered — open a new session.

### Something looks wrong in the audit trail

The audit log is append-only by design; there is no edit or delete path in the app. If an entry is
missing, ask what wrote outside the app (direct SQL, a restored dump, an old script). Preserve the
database dump before investigating further.

---

## 6. Package binary operations (Phase 23F)

The package binary stream pays immediately — an award is `credited` at creation, inside the activation's
transaction, and the release job never sees it. There is no scheduled job, no hold and no escrow. The
operational envelope is three read-only commands plus the support-only reversal CLI:

| Command | What it does | Guard |
|---|---|---|
| `bin/binary_audit.php --check` | reports activation-source drifts, never repairs money | read-only |
| `bin/binary_audit.php --fix` | recomputes node cache columns only | cache-only |
| `bin/package_binary_reverse.php --activation=ID` | dry run by default; `--apply` performs the reversal | idempotent |

### A package activation paid nothing

A member or support says an approved activation of a binary-enabled package placed no points and paid
no pairs.

1. **Is the stream on?** `package_binary_enabled` must be `1` on **Admin → Settings → Commissions**.
   Off pays nothing and stamps zeros (D-13).
2. **Is the package flagged?** `packages.binary_enabled = 1` and `binary_points > 0` on
   **Admin → Packages → the package**. Off or zero points means nothing to place — the activation page
   shows the reason.
3. **Is the member placed?** An unplaced member cannot complete a binary-enabled activation; the page
   blocks it. A direct call with no node stamps zeros and writes no volume.
4. **Did the hook run?** `activations.binary_processed_at IS NULL` means `PackageBinaryService::onActivation()`
   never ran for this activation. Re-approve (the hook fires inside `complete()`); a replayed activation
   returns `replayed` and moves nothing.
5. **Did a pair complete?** `binary_points` may be stamped with `binary_total = 0.00` when every ancestor
   is on the same side — no pair formed yet. The member's team needs activations on the opposite side.
6. **Check the health panel:** **Admin → Reports** — **Package binary readiness**, **Package binary escrow**
   and **Package binary totals** must all be `pass`. `fail` names the drift; `warn` names a 0-point package
   or the master switch being off.
7. **Check the audit:** `php bin\binary_audit.php --check` — exit 0. A drift names the activation and the
   row kind (`package_stamped_no_volume`, `package_total_mismatch`, etc.).

### Reverse a package activation

Support reverses an activation that was approved by mistake. Dry run first, always.

```powershell
cd C:\laragon\www\ecowealth\system

# 1. Preview — writes nothing, changes nothing.
php bin\package_binary_reverse.php --activation=<id>

# 2. Read the preview: awards voided, wallet recovered, shortfall, pair points returned,
#    volume reversed. The shortfall is what the wallet could not return.

# 3. Apply — one transaction, atomic.
php bin\package_binary_reverse.php --activation=<id> --apply

# 4. Prove it: the audit must be clean.
php bin\binary_audit.php --check
exit 0
```

**What the reversal does:** voids each `credited` award, debits `min(amount, withdrawable)` as a
`binary_reversal` movement (best effort; any shortfall is recorded on the award), writes `pair_return`
rows for the consumed pair points, writes `reversal` rows for every `team` volume row, recomputes the
activation's `binary_total`, and audits `package_binary.reverse`.

**Rules:** idempotent — a second run finds the awards already voided and changes nothing. Dry run by
default — `--apply` is required to write. No in-app route exists (D-11); there is no post-approval cancel
in the app.

### The audit reports a package drift

`php bin\binary_audit.php --check` exits 1 and names package drifts.

| Drift kind | What it means | Remedy |
|---|---|---|
| `package_activation_reference` | an activation-sourced award or volume row names a missing activation | restore the activation or delete the orphan row by hand (the audit never repairs awards) |
| `package_stamped_no_volume` | `binary_processed_at` is set but no team volume exists | re-run the activation's hook, or re-approve; never stamp by hand |
| `package_pending_award` | a package award is `pending` | package awards are never pending; reverse or re-stamp the activation |
| `package_own_row` | an activation wrote an `own` volume row | team-only by design; remove the row by hand and re-check |
| `package_self_award` | a package pair award names the activating member | the buyer never earns from their own package; void the award by hand |
| `package_root_award` | a package pair award names the company root | the root is never paid; void the award by hand |
| `package_volume_points` | a team row's points differ from the activation's `binary_points` | the points changed after placement; recompute or reverse and re-approve |
| `package_total_mismatch` | `activations.binary_total` differs from live credited pair awards | reverse and re-approve, or correct the stamp with a one-off script |
| `package_disabled_volume` | team volume from a package that is no longer binary-enabled | legacy volume stays; the switch stops new pairs |

`--fix` repairs **only** node cache columns (`left_points`/`right_points`). It never touches awards,
wallets or volume. If a drift is not a cache drift, it is a data problem: restore from backup or apply a
one-off developer script with its own approval — never `UPDATE binary_awards`, `UPDATE binary_volume` or
`UPDATE activations` by hand.

---

## 7. Go-live checklist (plan §9.6)

- [ ] Production database created and migrated to `023`; `schema.sql` matches. A fresh install
      was verified with the pack in [deploy.md §11.6](deploy.md#116-check-the-database):
      **33 / 73 / 2 / 0 / 7 / 2 / 18 / 10 / 0**.
- [ ] Seeds replaced or removed: **only one admin and one superadmin**, no demo members, codes,
      orders or wallets (the `005_demo_tree.sql` data is demo only). The two demo queries in
      [deploy.md §12](deploy.md#12-secure-and-clean-up) both return `0`.
- [ ] Install/reset tools retired (see [Retire the tools](#retire-the-tools-installphp-resetphp)
      below): `public/install.php` and `public/reset.php` deleted and both URLs 404;
      `database/install.sql` / `bin/db_install.php` removed when they were uploaded;
      `INSTALL_KEY` removed or rotated; `DB_RESET_ENABLED` absent or `false`;
      `storage/install.lock` present for a guided install (absent for a static import) and not
      web-readable.
- [ ] `config.local.php` set; `APP_ENV=production`; `APP_DEBUG` off; PHP error display off (the
      bootstrap also forces it off when `APP_DEBUG` is false).
- [ ] HTTPS enabled; HSTS is sent only over TLS.
- [ ] `public/uploads/` writable, its `.htaccess` present; a PHP probe under `uploads/` returns 403.
- [ ] Security headers verified on `/login` and `/admin` (see §8).
- [ ] Cron scheduled and verified (six jobs, §2); one run appears in the log.
- [ ] A backup has been taken **and restored** (§3).
- [ ] Admin and superadmin passwords changed and neither is a documented default
      (`Admin@123`, `Super@123`); payment accounts, transfer fee/limits, payout methods/fees/USDT
      rate and invoice seller block set on **Settings**.
- [ ] The repo-root `index.php` front door links into `/ecowealth/system/` and shows the product cards.
- [ ] Finance health is **All clear** and `wallet_reconcile.php` exits 0.
- [ ] UAT signed (`docs/qa/phase-15-launch.md` and `docs/qa/phase-16-install-reset.md`).
- [ ] A post-launch database backup was taken after the checklist.
- [ ] Release tag `v1.0-complete` created.

### Retire the tools (`install.php`, `reset.php`)

Both tools are standalone files, not routes: deleting the file is the whole removal. Do it in a
change window after the last install/reset, then confirm the URLs and the config.

```powershell
# 1. Delete the tools (and the bundle/CLI installer if they were uploaded)
Remove-Item public\install.php, public\reset.php -ErrorAction SilentlyContinue
Remove-Item database\install.sql, bin\db_install.php, bin\db_reset.php -ErrorAction SilentlyContinue

# 2. Both URLs must now return 404 (the branded page, never the tool)
curl.exe -s -o NUL -w "install.php %{http_code}`n" https://example.com/ecowealth/system/install.php
curl.exe -s -o NUL -w "reset.php   %{http_code}`n" https://example.com/ecowealth/system/reset.php
```

```bash
rm -f public/install.php public/reset.php database/install.sql bin/db_install.php bin/db_reset.php
curl -s -o /dev/null -w 'install.php %{http_code}\n' https://example.com/ecowealth/system/install.php
curl -s -o /dev/null -w 'reset.php   %{http_code}\n' https://example.com/ecowealth/system/reset.php
```

Then, in `config.local.php`: remove `INSTALL_KEY` (or rotate it) and make sure
`DB_RESET_ENABLED` is absent or `false`. Keep `storage/install.lock` when a guided installer
created it — it is the proof of the install, it sits outside `public/`, and `storage/.htaccess`
denies it. The services (`DatabaseInstaller`, `DatabaseResetService`, `DemoDataService`) and
`public/assets/css/db-tools.css` may stay: they are unreachable without the pages. The full
matrix by environment is in `dmp/plan-ecowealth-install-reset.md` §11.4.

---

## 8. Health and security checks

| Check | Command / page |
|---|---|
| Finance invariants | **Admin → Reports** (Health card) or `php bin\wallet_reconcile.php --json` |
| Response headers | `curl -sI http://localhost/ecowealth/system/login` — `X-Content-Type-Options`, `X-Frame-Options: DENY`, CSP `frame-ancestors 'none'`, `Referrer-Policy`, `Permissions-Policy`, `X-Robots-Tag` |
| Upload hardening | `curl -o NUL -w "%{http_code}" http://localhost/ecowealth/system/uploads/proofs/x.php` → **403** |
| Error pages | `/no-such-page` → 404; a member opening `/admin/reports` → 403; both branded |
| Tool retirement | `/system/install.php` and `/system/reset.php` → **404** on production (deleted, or a 404 from `DB_RESET_ENABLED`) |
| Install lock | `storage/install.lock` exists for a guided install and is not web-readable |
| Money-form throttles | checkout 20 / 10 min · proof 10 / 15 min · transfer 10 / 15 min · payout 10 / 1 h (session-scoped) |
| Rate-limited login | 5 failed attempts / 15 min per session |
| Audit | **Admin → Audit log**, filter by action/subject/actor/date |
| S-Login audit | **Admin → S-Login console**, **Admin → Audit log** (`slogin.*`) |
| Product binary health | **Admin → Reports** (Health card): **Product binary readiness**, **Product binary points**, **Product binary escrow**, **Product binary release job** — each reports `pass`/`warn`/`fail` with a one-line remedy |
| Package binary health | **Admin → Reports** (Health card): **Package binary readiness**, **Package binary escrow**, **Package binary totals** — readiness `pass`/`warn`, escrow `pass`/`fail` (package awards are never `pending`), totals `pass`/`fail` vs `BinaryService::audit()` |
| Binary points drift | `php bin\binary_audit.php --check` — exit 0; `--fix` repairs the caches without touching awards, volume or wallets |
| Binary release job | `php bin\unilevel_release.php --doctor` → green; `--stream=binary --dry-run` previews due awards; `errors=0` in `system/storage/logs/unilevel_release-YYYY-MM.log` |

Cron access, lock and log conventions are shared; see [`cron.md`](cron.md).

---

## 9. Release process

1. Bundle: `php bin\build_install_sql.php --check` — exit 0 (the committed `install.sql` matches
   `schema.sql` + seeds 001–004; rebuild with `php bin\build_install_sql.php` after editing a source).
2. Full suite: `php tests\run.php` — must be green (1,320 cases at the Phase 20 release).
3. Smoke: `powershell -NoProfile -File tests\smoke.ps1` — must be green (263 checks).
4. Reconciliation: `php bin\wallet_reconcile.php` — exit 0.
5. Phase gate checklist in `docs\phase-log.md` signed; QA doc updated.
6. Commit with the phase summary; tag `phase-15` for the build and `v1.0-complete` at launch.
7. Take a post-release backup and keep the previous release's files for one day.

---

## 10. Who to call

| Area | Owner | Notes |
|---|---|---|
| Hosting, DB, cron | _hosting admin_ | Laragon/Hostinger panel, MySQL credentials |
| Money, payouts, reconciliation | _finance admin_ | approve payouts only against a verified request |
| Code, migrations, incidents | _developer on call_ | keep the last dump and the phase log open |

Fill the names in before go-live; the checklist above is only as good as the people it names.

---

## 11. Upline Support operations (Phase 30)

**What it is.** A company-funded stream that pays a pool to an upline's eligible downlines when
that upline earns a credited package referral commission (direct or indirect). The earning upline
keeps 100% of the commission. One pool per level: pool = rate × the triggering commission, split
among the eligible downlines at that level. There is **no compression, no cascade and no backfill**.

### Enable (safe order)

1. Confirm migration `033_upline_support.sql` is applied and `php bin\wallet_reconcile.php` exits 0.
2. Open **Admin → Settings → Commissions** (`/admin/settings`), tick **Upline Support**
   (`upline_support_enabled`) and click **Save settings**. It is off by default.
3. Open **Admin → Packages → edit**, turn **Upline Support enabled** on, keep the default ladder
   (3 levels used, 3 required active directs, 10% / 5% / 2% = 17%) and save. The card appears only
   while the global switch is on.
4. Activate a test package under an active upline with eligible downlines. Expected: a credited
   `upline_support` wallet credit for each eligible downline, skipped rows with reasons for the
   rest, and the commission stamped processed.

### Monitor

- **Admin → Commissions → Upline Support** (`/admin/commissions?ledger=upline_support`): credited
  total, credited rows, skipped rows, recipients, average, pool total and this month; filters;
  CSV export (14 columns).
- **Admin → Reports → Upline Support**: window totals, the 10-level table and CSV. Its totals must
  equal the admin ledger rows for the same date range.
- **Admin → Reports → Finance health**: the **Upline Support stream** row says
  `Upline Support is on · N award row(s) checked` and links to the ledger (16 checks in all).
- **Member surfaces:** `/earnings?ledger=upline_support`, the member dashboard tile, and the
  **Upline Support** label with the up-arrow icon on the wallet statement.

### Reconcile

```powershell
php bin\wallet_reconcile.php
```

Exit 0 must print the **Upline Support** section (`award rows checked: N`) and end with
`All good — … upline-support awards reconcile.` `--json` includes the `upline_support` object
(`ok`, `checked`, `problems`). A mismatch means a write happened outside the service; never edit a
credited award or its ledger row.

### Disable (no clawback)

- **Global:** **Admin → Settings → Commissions**, untick **Upline Support** and save. New
  commissions are stamped processed with `0.00` and pay nothing; old awards and wallet credits stay.
- **Per package:** turn **Upline Support enabled** off on the package. Only that package stops
  paying.
- **No backfill:** turning the switch back on never pays old commissions. Migration 033 stamps old
  commissions once; there is no button, CLI or route to process them on demand. Do not add a hook
  from the support credit path (no cascade).
- **Code rollback:** the schema is additive. Keep the new tables and the `upline_support` enum
  value unless you have a backup.
