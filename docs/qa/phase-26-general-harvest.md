# Phase 26 — General Harvest launch: the QA walkthrough

**Phase:** 26 (26A decisions → 26H release). **Date:** 2026-12-03.
**Scope:** the paid gate, the activation trigger, the qualification instant, the launch, the deletion
guard and the copy that explains them.
**Audience:** a tester who did **not** write the phase. Every check names the spec section and an
evidence file under [`evidence/phase-26/`](evidence/phase-26/).

> **Read this first.** These checks use the **test schema** (`ecowealth_sneat_test`) and the scratch
> schemas (`ecowealth_sneat_tool_a_test`, `ecowealth_sneat_tool_b_test`). Never point them at
> `ecowealth_sneat` (the development copy) or a live shop. A check that says **manual** needs a
> running app and a browser; the automated pass that produced the evidence could not execute it.

**How to run the automated checks**

```powershell
cd C:\laragon\www\ecowealth\system

php tests\run.php GeneralHarvestGate     # QA26-01, 07, 09, 11
php tests\run.php GeneralHarvestTrigger  # QA26-02…06, 08, 10
php tests\run.php GeneralHarvestSeed     # QA26-20
php tests\run.php GeneralHarvestLaunch   # QA26-12…16
php tests\run.php HarvestQueueGuard      # QA26-17…19
php tests\run.php HarvestQueue           # the queue contract and the legacy detector
```

Each command is self-contained: it creates its own fixture, runs in a rolled-back transaction and
prints one PASS/FAIL line per case. Capture the output into the evidence file named by the check.

---

## Section A — The gate and the trigger (spec §2, §3.1–§3.2)

### QA26-01 — A registration queues nobody

1. On the test schema, start from an empty member tree with the reference gate (3), the queue
   **seeded** and the streams off.
2. Register a sponsor and three directs through `RegistrationService::register()` (the web form's own
   path), with no package.
3. Read `harvest_queue` before and after.

**Expected:** the count is unchanged; a free registration writes no position and no award.
**Evidence:** `run-20261203/02-tests-trigger.txt` (P26D-T4/T5), `run-20261203/06-tests-queue.txt`.
**Spec:** §3.2, §10 (registration hook removed).

### QA26-02 — A code activation queues the buyer and the sponsor

1. Build a paid sponsor with two paid directs, then register a third direct.
2. Approve the third direct's **code** activation through `ActivationService::complete()`.

**Expected:** the third direct is queued; the sponsor is queued too (the third paid direct completed
their gate); the sponsor's position is **before** the buyer's when both qualify on the same event.
**Evidence:** `run-20261203/02-tests-trigger.txt` (P26C-T14, ancestor-first).
**Spec:** §3.2, §3.6.

### QA26-03 — An e-wallet activation queues at approval

1. Register a member with three paid directs, then pay the member's own package with the e-wallet
   route.
2. Approve/complete the activation and read the queue.

**Expected:** the member's position is written once, with `source = 'activation'`; the wallet debit is
unchanged by the queue write.
**Evidence:** `run-20261203/02-tests-trigger.txt` (the three payment routes, P26C-T1…T5).
**Spec:** §2.1, §3.2.

### QA26-04 — A manually approved GCash/Maya/bank proof queues at approval

1. Register a member with three paid directs and submit a manual proof.
2. As an admin, **approve** the proof (not before).

**Expected:** nothing is queued while the proof is pending; approving it completes the activation and
writes exactly one position.
**Evidence:** `run-20261203/02-tests-trigger.txt`.
**Spec:** §2.1, §2.2.

### QA26-05 — A late activation queues at the later payment

1. Register a free account, then pay its package later (code, e-wallet or manual).
2. Complete the activation.

**Expected:** the member is queued at the activation, not at registration; a late qualifier goes to
the **back** of the queue.
**Evidence:** `run-20261203/02-tests-trigger.txt`, `run-20261203/06-tests-queue.txt`.
**Spec:** §3.3, §3.4.

### QA26-06 — An upgrade is not an eligibility event

1. Take an already-paid, already-queued member.
2. Approve a second package (an upgrade).

**Expected:** no new queue row, no moved position, no second award; `package_id` moves but the
qualification instant does not.
**Evidence:** `run-20261203/02-tests-trigger.txt` (P26C-T10, the upgrade guard).
**Spec:** §3.2, §3.3.

---

## Section B — The predicate and the instant (spec §3.1–§3.4)

### QA26-07 — The buyer must be an active buyer themselves

1. Create a member with three paid directs but **no package** of their own.
2. Read `qualifies()` and the queue.

**Expected:** not queued. The member's own purchase is not one of the three directs either.
**Evidence:** `run-20261203/01-tests-harvest-gate.txt` (P26B-T10…T12).
**Spec:** §3.1.

### QA26-08 — The third paid direct is the trigger

1. Give a paid member two paid directs and one **free** direct.
2. Pay the free direct's package.

**Expected:** the member's gate is met only when the third **paid** direct activates; a free or
pending direct does not count.
**Evidence:** `run-20261203/01-tests-harvest-gate.txt`, `run-20261203/02-tests-trigger.txt`.
**Spec:** §3.1, §3.4.

### QA26-09 — `qualified_at` is the later of the two purchases

1. Create a member whose own purchase is January and whose third paid direct purchases in March.
2. Read `qualified_at` on the live path and from `HarvestQueue::qualificationInstant()`.

**Expected:** both read `2026-03…` (the later purchase), never the registration date.
**Evidence:** `run-20261203/01-tests-harvest-gate.txt` (P26B-T13/T14), `run-20261203/06-tests-queue.txt`.
**Spec:** §3.3.

### QA26-10 — Ancestor first on a tie

1. Arrange a sponsor and a buyer who qualify on the same activation instant.
2. Seed and then run the live path.

**Expected:** the sponsor's position is earlier than the buyer's in both the seed and the live queue.
**Evidence:** `run-20261203/03-tests-seed.txt` (P26E-T11), `run-20261203/02-tests-trigger.txt`.
**Spec:** §3.2, §3.3.

### QA26-11 — A suspended paid direct still counts

1. Pay a direct's package, then suspend the direct.
2. Trigger the sponsor's third paid direct.

**Expected:** the suspended direct still counts (the purchase is permanent); a suspended **unpaid**
direct does not. This is the deliberate reversal of D-02.
**Evidence:** `run-20261203/01-tests-harvest-gate.txt` (P26B-T11), `run-20261203/06-tests-queue.txt`.
**Spec:** §3.1, §3.4.

---

## Section C — The launch (spec §5.1, plan §8)

### QA26-12 — A fresh install is armed at `N₀ = 0` and switched off

1. On the `tool_b` scratch schema, run `DatabaseInstaller` with the install bundle.
2. Read `general_harvest_board` and `general_harvest_enabled`.

**Expected:** `baseline_n = 0`, `settled_n = 0`, `armed_at` and `ladder_hash` set, `baseline` rows
zero, the stream `'0'`, the seed marker set, and the `harvest.seed` + `general_harvest.arm`
(`via = install`) audit pair.
**Evidence:** `run-20261203/04-tests-launch.txt` (P26F-T11), `run-20261203/10-install-audit.txt`.
**Spec:** §5.1 step 2.

### QA26-13 — A launch on an unarmed board is one transaction

1. On a scratch schema with a clean, seeded queue, run
   `php bin\general_harvest_launch.php --dry-run`, then the real command.
2. Read the dry run and the board.

**Expected:** the dry run prints `N₀`, the baseline row count and the excluded amount; the real run
on the same scratch board prints the same numbers; the board is armed at `N₀`, the stream is on, and no
wallet or `credited` row exists. The switch is the last write. In this pass the dry run ran on the
migration schema (unarmed, empty queue: `N₀ = 0`) and the real launch was exercised by the harness on a
scratch schema; the development board was not touched.
**Evidence:** `run-20261203/04-tests-launch.txt` (P26F-T1/T8), `run-20261203/07-launch-dry-run.txt`.
**Spec:** §5.1 steps 3–4.

### QA26-14 — The launch refuses and writes nothing

1. On separate scratch boards, try: an old-rule queue (`legacy_gate`), a zero-priced level
   (`invalid_ladder`), a non-empty unseeded queue (`seed_blocked`) and an already-armed board
   (`armed`).
2. After each refusal, read the switch, the board and `general_harvest_awards`.

**Expected:** exit 1, the message names the fix, and `enabled = 0`, the board is unchanged and no
`general_harvest.arm` audit row exists.
**Evidence:** `run-20261203/04-tests-launch.txt` (P26F-T3…T6).
**Spec:** §5.1, plan §8.1 rule 3.

### QA26-15 — Pause and resume never re-arm

1. Launch, then turn the stream off and on again.
2. Read `baseline_n`, `settled_n` and the award count.

**Expected:** no second baseline, no moved `N₀`, no double award; `settled_n` is kept.
**Evidence:** `run-20261203/04-tests-launch.txt` (P26F-T10).
**Spec:** §1.4, §5.1 step 4.

### QA26-16 — The launch moves no money

1. Before and after the launch, run `php bin\wallet_reconcile.php` and compare
   `general_harvest_awards` and `ewallet_ledger`.

**Expected:** exit 0 both times; no `credited` award, no `general_harvest` ledger row, no wallet
movement. `baseline` rows exist with `ledger_id IS NULL`.
**Evidence:** `run-20261203/04-tests-launch.txt` (P26F-T7), `run-20261203/08-wallet-reconcile.txt`.
**Spec:** §5.1, plan §8.1 rule 5.

---

## Section D — The deletion guard and the reset (spec §7.3, plan §9)

### QA26-17 — A queued member cannot be deleted

1. On the test schema, queue a paid member at position 1.
2. `DELETE FROM users WHERE id = <that member>`.

**Expected:** MySQL refuses with **error 1451** (`fk_hq_user`, `ON DELETE RESTRICT`); the position,
its instant and any award/ledger row survive. The old DOC-01 repro now fails at the foreign key.
**Evidence:** `run-20261203/05-tests-guard.txt` (P26G-T6).
**Spec:** §7.3.

### QA26-18 — Suspend is the supported path

1. Suspend the same member from `/admin/members/{id}` (or `Member::setStatus()`).
2. Read the queue and the doctor.

**Expected:** the account cannot sign in; the position and its counters are untouched; the doctor's
`queue_gapless` and reconcile checks stay green.
**Evidence:** `run-20261203/05-tests-guard.txt`, `run-20261203/09-doctor.txt`.
**Spec:** §7.3.

### QA26-19 — A reset with queued members completes

1. On a scratch schema, queue a member and arm the board at `N₀ = 1`.
2. Run `php bin\db_reset.php --dry-run`, then the reset (queue/board/awards included).

**Expected:** the reset clears `harvest_queue` and the awards **before** `users`, arms nothing, keeps
the ladder, and `verify()` asserts the queue is empty. No foreign-key error.
**Evidence:** `run-20261203/05-tests-guard.txt` (P26G-T3).
**Spec:** §5.3, §7.3.

### QA26-20 — An old-rule queue is reported, never armed

1. Build a queue with a `registration` source or a registration-era instant.
2. Run `php bin\harvest_queue_seed.php --legacy`, `--rebuild` and the launch.

**Expected:** `--legacy` exits 1 and names the row; `--rebuild` reports it; the launch refuses
`legacy_gate` and writes nothing. The fix is reset + reseed, never patch.
**Evidence:** `run-20261203/03-tests-seed.txt` (P26E-T13), `run-20261203/06-tests-queue.txt`.
**Spec:** §5.3.

---

## Section E — Screens and copy (spec §6.1, plan §10.1)

### QA26-21 — The admin card names the paid gate and the launch

Open **Settings → Commissions → General Harvest bonus** as a superadmin on an unarmed board.

**Expected:** the gate hint says a member enters when they **and** their directs have **paid for a
package**; a registered account does not count. The state strip says **Not armed** and names the
first enable as the launch, with the go-live card as the repair path. The switch shows `N₀`, the
baseline rows, the excluded amount and whether the queue is clean before the press.
**Evidence:** manual (not executed in the automated pass); the copy is asserted by
`run-20261203/13-copy.txt`. **Spec:** §5.1, §6.3.

### QA26-22 — The member card explains the gate before queueing

Open **/dashboard** as a paid member with fewer than three paid directs.

**Expected:** the General Harvest tile is visible and says: *You are paid for blocks only while you
and 3 direct members have a package*; a registered account does not count. No position, no amount
and no promise is shown.
**Evidence:** manual (not executed in the automated pass); copy asserted by
`run-20261203/13-copy.txt`. **Spec:** §6.1.

### QA26-23 — The admin member page says suspend, never delete

Open **/admin/members/{id}** for a queued member.

**Expected:** the page offers **Suspend member** and states that members are suspended, never deleted
because a Harvest position is permanent (DOC-01). There is no delete action anywhere.
**Evidence:** manual (not executed in the automated pass); copy asserted by
`run-20261203/13-copy.txt`. **Spec:** §7.3.

### QA26-24 — The runbook's commands exist

1. Read `docs/runbook.md` → *the launch* cold.
2. For every command and path it names, confirm the file exists (`bin\general_harvest_launch.php`,
   `bin\general_harvest_catchup.php`, `bin\wallet_reconcile.php`,
   `bin\harvest_queue_seed.php`); for every settings key, confirm it is seeded.

**Expected:** every command exists, every refusal in the table is raised by the code, and no page or
job describes a registration hook.
**Evidence:** `run-20261203/11-build-install-check.txt`, `run-20261203/16-regression-groups.txt`.
**Spec:** §5.2, §10.

---

## Sign-off

| | |
|---|---|
| Tester (not the author) | ______________________ |
| Date | ______________________ |
| Schema used | `ecowealth_sneat_qa26` or `ecowealth_sneat_test` |
| Automated checks | QA26-01…20, 24 — see `run-20261203/` |
| Manual/browser checks | QA26-21…23 — **not executed in this pass**; a second person must run them |

A check is signed only when its evidence file exists and the command's exit code was read. A
**manual** check is not a pass until a second person has looked at the screen.
