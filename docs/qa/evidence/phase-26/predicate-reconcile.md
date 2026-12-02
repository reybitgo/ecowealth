# Phase 26B — the predicate: reconciliation and suspension proof

**Date:** 2026-12-02.
**Phase:** 26B (inert; no live path reads the predicate until 26C).
**Tasks:** P26B-T2 (reconcile the two buyer proofs), P26B-T3 (suspension keeps the proof).
**Method:** read-only. The audit CLI and the reconciliation query write nothing.

---

## 1. P26B-T2 — the two buyer proofs

The spec's buyer (spec §2) has two representations:

- **column proof** — `users.activated_at IS NOT NULL AND users.package_id IS NOT NULL`;
- **activation proof** — an `activations` row with `status = 'approved'` and `package_id` set.

`HarvestQueue::ACTIVE_BUYER` requires the role, the columns **and** the approved
activation. The reconciliation query compared the two on the available copies.

Raw output: [`audit/predicate-reconcile-2026-12-02.json`](audit/predicate-reconcile-2026-12-02.json).

| Copy | Members | Column proof | Activation proof | Both | Disagree |
|---|---|---|---|---|---|
| `ecowealth_sneat` (development) | 0 | 0 | 0 | 0 | 0 |
| `ecowealth_sneat_test` (seeded fixture baseline) | 5 | 4 | 0 | 0 | 4 |

**The disagreement is the demo tree.** `juan`, `maria`, `peter` and `sarah` carry a
`package_id` and an `activated_at` from the demo seed, but the seed writes **no**
`activations` row for them. The column proof alone would call four never-paid demo
accounts buyers; the activation proof calls none of them a buyer.

**Resolution:** in favour of the approved activation, as spec §2 requires. A package
column without the payment record is not a purchase. No column is added and no row is
edited: the predicate already reads the activation, and the audit already reports the
difference (`0 buyers` on that copy, which is the true number).

The 26A fixture copy (`ecowealth_sneat_test` before this phase's suite rebuild) had 11
buyers because its QA fixtures did carry approved activations; that snapshot is preserved
in [`audit/gate-audit-2026-12-02.json`](audit/gate-audit-2026-12-02.json).

---

## 2. P26B-T3 — suspension keeps the proof

The suspend/restore path is `AdminMemberController::status()` → `Member::setStatus()`. The
write is:

```sql
UPDATE users SET member_status = ?, is_active = ? WHERE id = ?
```

It never touches `package_id` or `activated_at`. A member suspended after paying therefore
keeps both columns **and** the approved activation.

**Decision:** no `harvest_buyers` proof column and no extra `activations` join is needed —
the join is already in `ACTIVE_BUYER`, and suspension writes only status flags.

**Proof:** `GeneralHarvestGateTest` case `P26B-T11 a suspended buyer keeps the proof and
still counts` suspends a paid buyer, re-reads the row, and asserts
`isActiveBuyer() = true` and that the buyer is still in the sponsor's `activeDirects()`.

---

## 3. The instant, pinned to the first purchase

`ActivationService::complete()` writes `activated_at = NOW()` on **every** completion,
including a second (upgrade) activation. Using that column alone as the member's own
instant would let an upgrade move `qualified_at`, which P26B-T15 forbids.

`qualificationInstant()` and `activeDirects()` therefore read the **first** approved
purchase: `MIN(activations.reviewed_at)` over the member's approved activations that carry
a package, falling back to `users.activated_at` only when no approval timestamp exists.
All approval routes (`markApproved()`) stamp `reviewed_at`.

**Proof:** `P26B-T15 an upgrade changes no count, no instant and no row` models a second
approved activation, verifies the fixture moved `users.activated_at`, and asserts the
instant, the direct count and the queue are unchanged — including the sponsor's view of the
member as a direct at the first purchase.

---

## 4. Evidence index

| File | What it is |
|---|---|
| [`audit/predicate-reconcile-2026-12-02.json`](audit/predicate-reconcile-2026-12-02.json) | the reconciliation query's raw output (P26B-T2) |
| [`audit/gate-audit-p26b-2026-12-02.txt`](audit/gate-audit-p26b-2026-12-02.txt) | the audit on the development copy, exit 0 |
| [`audit/gate-audit-p26b-2026-12-02.json`](audit/gate-audit-p26b-2026-12-02.json) | the same run, JSON |
| [`audit/gate-audit-p26b-fixture-2026-12-02.txt`](audit/gate-audit-p26b-fixture-2026-12-02.txt) | the audit on the fixture baseline, exit 0 |
| [`audit/gate-audit-p26b-fixture-2026-12-02.json`](audit/gate-audit-p26b-fixture-2026-12-02.json) | the same run, JSON |
| [`audit/gate-audit-2026-12-02.txt`](audit/gate-audit-2026-12-02.txt) | the 26A snapshot that chose D-26-2 = C |

The exit gate (full suite, `build_install_sql.php --check`, `wallet_reconcile.php`) is
recorded in `docs/phase-log.md` under Phase 26B.
