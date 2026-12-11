# Royalty and Product Unilevel run — follow-ups

Companion to [`royalty-unilevel-confirmation.md`](royalty-unilevel-confirmation.md). It lists the checks
worth doing next, ranked by value, including ones the pack does not cover. It is a living list: update the
**Status** and **Notes** columns as each item is taken up.

- **Run:** `run-20261210` — Phases 0–8 done; **35 / 35 checks pass**. Follow-ups 7 and 2 done on 2026-12-11.
- **Database:** `ecowealth_sneat`. State after follow-up 2: seven orders — `EW26121100006` cancelled, the rest
  delivered; 26 Unilevel awards (17 credited ₱1,530.00, 4 pending ₱60.00, 4 cancelled ₱60.00, 1 skipped);
  wallet ledger unchanged at 33 rows; wallets `RYC_L` 660.00, `THC_D` 510.00, `THC_A` 1,313.00,
  `THC_R` 5,652.00, B/C 500.00 each, E/F/X 0.00.
- **Why this list exists:** the run proves one configuration and one exact-money order. These items cover
  the branches and failure paths it does not touch.

## Ranked follow-ups

| # | Follow-up | Why it matters | Effort | Status | Notes / evidence |
|---|---|---|---|---|---|
| 1 | **Odd-money order.** Buy 3 × ₱99.99 or a ₱299.99 product; check every level's amount, the award total, wallet cents and statements. | Every amount so far divides exactly (₱3,000 → 300/150/90/60). Per-level rounding can drift, and no check proves the awards never exceed the base. | S | **Done** (2026-12-11) | Coffee ×1 at **₱299.99** (order `EW26121100005`). Raw and stored: L1 10% **29.9990 → 30.00**; L2 5% **14.9995 → 15.00**; L3 3% **8.9997 → 9.00**; L4 2% **5.9998 → 6.00**. Total **60.00** against exact **59.998** (+₱0.002), still far below the base; order `unilevel_total` **60.00**; wallet ledger 4 credits. Wallets L **660.00**, D **510.00**, A **1,313.00**, R **5,652.00**. All four statements show the order and their amount; the admin repeat ledger shows the four rows and **1,530.00** credited. Test order and credits stay; Coffee price/status and the stream settings were restored. Evidence `RYC-FU1_setup.txt`, `RYC-FU1_dry.txt`, `RYC-FU1_release.txt`, `RYC-FU1_order.html`, `RYC-FU1_admin_ledger.html`, `RYC-FU1_statement_*.html`, `RYC-FU1_restored_settings.html`, `RYC-FU1_restored_coffee.html` |
| 2 | **Reversal path.** Cancel a paid, unshipped order with pending awards; then confirm a shipped or delivered order cannot be cancelled. Record that credited money has no in-app reversal. | The plan's stated protection is "held until delivery", but cancel, return and clawback are untested. The release job says cancelling an order cancels its pending awards. | M | **Done** (2026-12-11) | **Pending:** order `EW26121100006` paid via GCash, not shipped; admin cancellation (`customer_request`) succeeded. Its four awards went **pending → cancelled** with no `ledger_id`, `unilevel_total` became **0.00**, and wallets and the 33 ledger rows did not move. **Shipped/delivered:** order `EW26121100007` was shipped; admin cancel was refused ("cannot be cancelled") and the status stayed `shipped`. After delivery the cancel was refused again and the four awards stayed **pending**, so no money moved. **Credited:** order `EW26121100005` with four credited awards also refused cancellation; credits, ledger and wallets unchanged. **Finding:** pending awards do reverse on a paid cancel. Credited awards have **no in-app reversal** — release needs delivery, and cancellation is closed at `shipped`; `unilevel_reversal_enabled` is on but its credited path cannot be reached from the order screen. `shop_cancel_enabled` was on for the test and restored to off. Order 6 stays cancelled; order 7 stays delivered with four pending awards (they will credit if a release run is made). Evidence `RYC-FU2_setup.txt`, `RYC-FU2_A_paid.html`, `RYC-FU2_A_cancelled.html`, `RYC-FU2_B_shipped_cancel.html`, `RYC-FU2_B_delivered_cancel.html`, `RYC-FU2_C_credited_cancel.html`, `RYC-FU2_orders.html`, `RYC-FU2_restored_settings.html`, `RYC-FU2_restored_coffee.html` |
| 3 | **Eligibility switches.** One order with the **Active rule ON**, then one with the binary stream ON. Confirm each switch gates only its own stream. | The whole run uses one configuration: Active rule off, both binary streams off. This is the largest untested logic area. | M | Open | |
| 4 | **P.V. base branch.** Buy a product with P.V. > 0, and a mixed cart with Coffee; check the base snapshot per line. | Coffee has P.V. 0, so only the "else the price" half of *Auto — P.V. when set, else the price* is proven. | S | Open | |
| 5 | **Wallet ledger reconciliation.** Compare `ewallet_ledger` rows, awards, `ledger_id`, balances and the admin statement; look for missing or double entries. | The release credits through the ledger. C3 and C4 check balances and pages, not the ledger rows behind them. | M | Open | |
| 6 | **Restore rehearsal.** Apply §12, then restore `backups/ecowealth_sneat_backup_101220260437p.sql` to a scratch database and compare table counts. | The restore table lists the shop and Coffee, but no one has proven the restore works or that the backup loads. | M | Open | |
| 7 | **Cron hardening.** Fire two release runs at the same moment; call the URL from a non-loopback address without `?key=`. | The job is the only creditor. The code has a lock and a `CRON_KEY` check; neither has been exercised. | M | **Done** (2026-12-11) | Two loopback runs started together: run A released **1 order · 4 awards · ₱60.00**; run B answered **skipped: another run is already in progress**. Awards 11–14 credited to ledger ids **26–29**, one row per award, total **₱60.00**; wallets L +30, D +15, A +9, R +6. A call from **10.58.104.148** without a key got **403 Forbidden** and wrote nothing. A key is now set in the git-ignored `config.local.php` (value not recorded); with the correct key the same LAN URL returned **200** and ran the job (0 candidates, no writes), and without it still returned **403**. Evidence `RYC-F7_runs.txt`, `RYC-F7_run_a.txt`, `RYC-F7_run_b.txt`, `RYC-F7_dry.txt`, `RYC-F7_remote.txt`, `RYC-F7_remote_allowed.txt`, `RYC-F7_setup.txt`, `RYC-F7_restored_settings.html`, `RYC-F7_restored_coffee.html`. Test stock order `EW26121100004` (₱300.00) and its four credits stay on the copy; shop, Coffee and repeat rules were put back |
| 8 | **Month-boundary order.** Pay at 23:59 on the last day of a month; close just after midnight. Confirm the order counts once, in the right month. | The pack forces dates in the middle of months, so timezone and boundary behaviour is untested. | S | Open | |
| 9 | **Rank and depth dynamics.** Promote a member between purchase and close; add a 6th upline level to the 5-deep setting. | Ranks were fixed before the run and the tree has 4 levels against a depth of 5, so neither the snapshot rule nor the depth cap is proven. | M | Open | |
| 10 | **Pack self-audit.** One script that checks every tick has an evidence file and a results row, and every evidence name exists. | The pack is the deliverable and has needed eight corrections. A mechanical check prevents a wrong tick at handover. | S | **Done** (2026-12-10) | One-off audit of the **20 ticked checks** (A1–E4): every one has existing evidence and a results row; no missing or empty files. Every RYC file cited in the results sheet exists. One uncited extra (`RYC-S9_order_unpaid.html`) was an unpaid-order capture with no check behind it; it was deleted as a leftover on 2026-12-10. S1–S9 have no result boxes (setup steps) but do have results rows |

Effort: **S** = under an hour, **M** = one session. If only three are done, do **1**, **2** and **3** — they
carry the most money risk.

## How to update this list

1. Set **Status** to `In progress`, `Done` or `Dropped`.
2. On `Done`, add the date and the evidence path or commit in **Notes**, and add a row to the log below.
3. If a new gap appears during Phases 4–9, add a row with the next free number. Do not renumber.

## Update log

| Date | Change |
|---|---|
| 2026-12-10 | List created after Phase 3 with ten items, all Open. |
| 2026-12-10 | #10 done: the audit found all 20 ticked checks have evidence and a results row; no gaps. |
| 2026-12-11 | #7 done: two simultaneous releases — one paid 4 awards/₱60, the other skipped on the lock; one ledger credit per award. With CRON_KEY set, the LAN URL got 200 with the key and 403 without it. |
| 2026-12-11 | #1 done: a ₱299.99 order rounded each level up by at most ₱0.001; total 60.00 vs exact 59.998, with one wallet credit per award and matching statements. |
| 2026-12-11 | #2 done: cancelling a paid unshipped order cancelled its four pending awards with no money movement; shipped and delivered cancels were refused, and a delivered order with credits had no in-app reversal. |
