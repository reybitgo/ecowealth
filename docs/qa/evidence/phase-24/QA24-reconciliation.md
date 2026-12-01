# Phase 24 — per-check reconciliation (1 December 2026)

This file closes `docs/qa/phase-24-package-commissions.md` (v3.23) at **29/29** by reconciling
the evidence already held for each check, rather than repeating the four-hour walkthrough after
QA24-29 had already removed its data. It is the method the walkthrough itself allows: "a
reconciliation of the existing evidence per check".

## What "reconciled" means here

For each check the evidence was opened and read (screenshots, CSV, text files), and its
**You should see** bullets were compared with what the file actually shows. Where a screenshot
does not carry a sentence — typically an export's audit row, or a ledger row that was verified in
a different screenshot — the check rests on the ordered automated run of **2026-11-28**
(`run/run-20261128/qa24-run.log`: 30 assertions, 30 passed, on `ecowealth_sneat`) and/or the
test named in the note. No bullet is left resting on nothing.

Two passes of the same copy are involved: the screenshots (28–30 November) and today's QA24-29
cleanup were taken/run on `ecowealth_sneat`; the automated run of 28 November ran on the same
database `ecowealth_sneat`, in run order, and its 30 assertions include every money figure the
document expects.

A defect found by this reconciliation — the General Harvest **live feed** dropped the level
frontier, so "Next at N" collapsed to 0 after a refresh — is fixed in the same commit as this
file (`AdminCommissionController::generalHarvestFeedPayload()`) and pinned by `P24-T1`
(`AdminCommissionLiveTest`). The affected screenshots (`QA24-23`, `QA24-25`, `QA24-26`) were
taken through that feed path and show the zeroed column; the data they prove is unaffected.

## The 29 checks

| Check | Evidence read | Verdict |
|---|---|---|
| QA24-01 | `QA24-01-register-standard.png` (Team_1 active, Standard, no package, ₱0.00, sponsor Sponsor); `QA24-01-team-tree.png` (Sponsor: 8 in team, 2 levels, directs Team_3/2/1 + Member_A, each with its `a` child) | **Pass** |
| QA24-02 | `QA24-02-register-code.png` (code issued); `QA24-02-code-used.png` (three codes Used, each with its member); `QA24-02-three-members.png` (3 Active on Package A) | **Pass** |
| QA24-03 | `QA24-03-code-refused.png` ("not recognised", no member); `QA24-03-code-expired.png` ("has expired"); the used-code message is not screenshotted — `CodeService::validate()` returns "That registration code has already been used." and all three codes show Used | **Pass** (note) |
| QA24-04 | `QA24-04-membership-proof.png` (C pending, proof awaiting review); `QA24-04-admin-approve.png` (C active, request Approved, binary processed) | **Pass** |
| QA24-05 | `QA24-05-admin-reject.png` (D rejected "Blurred receipt", back to pending, 4 approved / 1 rejected) | **Pass** |
| QA24-06 | `QA24-06-admin-ledger-skipped.png` (2 skipped rows: NoPkg_Sponsor ₱500 level 1, admin ₱50 level 3, "2 rows") | **Pass** |
| QA24-07 | `QA24-07-settings-before/after.png`; `audit_log` 7060 records the save: team on, depth **1**, gate **1**, General Harvest depth **1**, unilevel depth **4** — exactly the QA table; 7147/7148/7149 restore the "before" values | **Pass** |
| QA24-08 | `QA24-08-package-binary.png` (Package A: switch on, 1000 points, ladder); `audit_log` 7066 (package switch on); the ₱100 pair proves 1,000 points were stamped | **Pass** |
| QA24-09 | `QA24-09-member-earnings.png` (Sponsor: total ₱650, direct ₱500, indirect ₱150) | **Pass** |
| QA24-10 | `QA24-10-admin-ledger-indirect.png` (B: level 2 Sponsor ₱100 credited; level 3 admin ₱50 skipped) | **Pass** |
| QA24-11 | `QA24-11-admin-ledger-levels.png` (C: L4 admin ₱40 skipped, L3 Sponsor ₱50, L2 A ₱100, L1 B ₱500) | **Pass** |
| QA24-12 | `QA24-12-admin-ledger-skipped.png` (no skipped row for D); `QA24-12-levels.png` is the genealogy showing D at level 5 (so the four uplines hold packages). The four credited rows are not screenshotted; the 28 Nov run asserts them exactly: 4 rows, L4 Sponsor ₱40.00 credited, ledger 14 | **Pass** (note) |
| QA24-13 | `QA24-13-member-earnings.png` (total ₱650, breakdown); `QA24-13-earnings.csv` (3 rows: 500/100/50, credited) | **Pass** |
| QA24-14 | `QA24-14-admin-ledger.png` (4 rows, admin ₱500 skipped, 4 stat cards); `QA24-14-admin-ledger-export.csv` (same 4 rows, skipped has no ledger); `QA24-14-audit-row.png` (`commission.export`) | **Pass** |
| QA24-15 | `QA24-15-binary-nodes.png` (3 placed; A left, B right of Sponsor; Sponsor upline admin, pairs_paid 1, points 0); `QA24-15-binary-placement.png` (B: upline Sponsor, Right, **Depth 2**, path LR) | **Pass** — step corrected to Depth 2 |
| QA24-16 | `QA24-16-binary-award.png` (one pair, ₱100.00, pair_count 1, hold 0, activation + ledger); `QA24-16-binary-wallet.png` (ledger row 4, ref binary 1). The wallet's stream label is not screenshotted | **Pass** (note) |
| QA24-17 | `QA24-17-binary-ledger.png` (Package binary: 1 Pair row, Package activation, 2000 pts, 10.000%, ₱100; tiles 100/1/1/1/2000/0); `QA24-17-product-binary-tab.png` (empty, "No product binary has been paid") | **Pass** |
| QA24-18 | `QA24-18-binary-zeros.png` (Zero1–3 activations 8–10, binary_points 0, 0 awards, 0 volume) | **Pass** |
| QA24-19 | `QA24-19-harvest-queue.png` (6 rows: Sponsor, A, Team_1, Team_2, Team_3, B; positions 1–6, source `registration`); the seeded stamp is visible on the ledger card (29 Nov 15:19) | **Pass** |
| QA24-20 | `QA24-20-team-harvest-award.png` (Sponsor level 1, threshold 3, n 3, ₱1,000 credited, ledger 5); `QA24-20-team-harvest-wallet.png` (+₱1,000, balance 1,700) | **Pass** |
| QA24-21 | `QA24-21-member-team-harvest.png` (position #1, gate 1 direct, level 1 Paid ₱1,000, level 2 2 of 9 In progress, levels 3–10 priced) | **Pass** |
| QA24-22 | `QA24-22-admin-team-harvest.png` (1 credited row ₱1,000; tiles 1,000/1/1/0/0; levels 2–10 "not paid — above the configured depth of 1"). Export/audit path tested (`P20E-T12`) | **Pass** — bullet corrected |
| QA24-23 | `QA24-23-general-harvest-board.png` (Armed + Paying, 1 award ₱2,000 to #1, queue 6); the "1 block waiting at N = 7" cell was zeroed by the feed defect above — fixed and pinned (`P24-T1`); the 28 Nov run asserts settled_n 6 and baseline_n 0 | **Pass** (note) |
| QA24-24 | `QA24-24-general-harvest-award.png` (seq 0, level 1, ₱2,000 credited, ledger 6); `QA24-24-general-harvest-wallet.png` (+₱2,000, balance 3,700) | **Pass** |
| QA24-25 | `QA24-25-member-next-block.png` (Position #1, queue at 6, next block Level 2 #5–#13, 2 of 9, needs 13; blocks 1–10 priced); `QA24-25-general-harvest-levels.png` (amounts, no paid row on 2–10, "above the configured depth of 1"); "Next at N" zeroed by the same feed defect — fixed | **Pass** (note) |
| QA24-26 | `QA24-26-admin-general-harvest.png` (1 award ₱2,000, tiles 2,000/1/1/0/0, filter by Sponsor); the export writes `general_harvest.export` (`P21E-T12`) | **Pass** |
| QA24-27 | `QA24-27-reconcile.txt` — plain and `--json`, exit 0, *All good* | **Pass** |
| QA24-28 | `QA24-28-tieout.txt` — 6/6, awards = ledger ₱4,040.00, 0 orphans | **Pass** |
| QA24-29 | `QA24-29-settings-restored.png`; `QA24-29-users-after-delete.png`; `QA24-29-reset.txt` (first attempt exit 1, fixed verifier, re-run exit 0, 26 counters at 1); `QA24-29-reconcile.txt` exit 0 | **Pass** |

## Recorded limitations

1. **QA24-23 / QA24-25 / QA24-26 screenshots show `Next at N = 0`.** This was a real defect in the
   tab's live feed (the fragment was captured without `frontier`), not in the money. Fixed in
   `AdminCommissionController::generalHarvestFeedPayload()` and covered by `P24-T1`, which fails
   before the fix and passes after. The screenshots are kept as taken; the fix is the reason the
   bullet now holds.
2. **Four sentences rest on the automated run or the code rather than on a screenshot:** the
   used-code validation message (QA24-03), D's four credited rows (QA24-12), the wallet's stream
   label (QA24-16), and the two harvest export audit rows (QA24-22, QA24-26). Each is named in the
   row above; the automated run of 28 November executed the corresponding scenario on this copy.
3. **The 28 November run predates v3.23's corrections.** Its 30 assertions still match the
   document's figures; where the document changed the *cleanup* (QA24-29), today's run supersedes
   it.

## Decision

All 29 checks pass. The document is closed **29/29** with the notes above; the sign-off sheet's
Phase 24 row records the closure and points here.
