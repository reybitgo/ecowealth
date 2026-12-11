# Royalty & Product Unilevel — run 2026-12-10

Build: Phase 27. Months: M1 = 2026-10, M2 = 2026-11. Database: `ecowealth_sneat` @ 127.0.0.1.

Screens were captured over HTTP with a signed-in administrator session
(`admin / Admin@123`). The evidence is the served HTML page, not a PNG screenshot:
open a `.html` file in a browser to see what the page rendered.

## Phase 0 — setup gates (S1–S2, not scored)

| Gate | Status | Evidence | Note |
|---|---|---|---|
| S1 — local copy, admin sign-in, admin menu | **Pass** | `RYC-S1_dashboard.html`, `RYC-S1-S2_state.txt` | Sign-in OK. Menu: Products, Members, Orders, Commissions, E-wallet monitor, Settings |
| S1 — backup before the run | **Pass** | `backups/ecowealth_sneat_backup_101220260437p.sql` | phpMyAdmin dump, 1,263,989 bytes, 42 tables, 10 Dec 2026 08:36 |
| S2 — settings recorded | **Pass** | `RYC-S2_settings.html` | Values below; both earning streams off |
| S2 — members and wallets | **Pass** | `RYC-S2_members.html`, `RYC-S2_wallets.html` | 7 members; R 4,800.00; A/B/C 500.00; D/E/F 0.00; ranks Member 7 · Leader 0 · Supervisor 0 · Manager 0 · Director 0 — **0 ranked (Supervisor+)** |
| S2 — ledgers empty | **Pass** | `RYC-S2_royalty_ledger.html`, `RYC-S2_repeat_ledger.html` | "No Royalty periods yet" + open-month preview; repeat ledger shows no awards |

Phase 0 is **complete**. The backup exists.

**Correction (2026-12-10):** the first pass wrote **3 ranked (Supervisor+)** for the
rank strip. The captured page (`RYC-S2_members.html`) shows **Member 7**, all paying
ranks **0**, and **0 ranked (Supervisor+)**. Every member row carries the **Member**
badge. The thresholds are 10/10/10/10 and the sponsor tree is three levels deep, so
no one can hold a paying rank yet. The corrected figures are above.

## Phase 1 — setup for the run (S3–S8, not scored)

| Step | Status | Evidence | Note |
|---|---|---|---|
| S3 — Royalty ladder | **Pass** | `RYC-S3_settings.html`, `RYC-S3_ladder.txt` | Receipt **Royalty bonus: 9 settings saved.** Both switches on; thresholds 1/1/1/1; quotas 1,000 / 3,000 / 5,000; rates 3/5, 5/10, 10/15 unchanged |
| S4 — stream mix | **Pass** | `RYC-S4-S5_settings.html` | Direct and Indirect off; Team Harvest, General Harvest, Product binary and Package binary off; Royalty still on |
| S5 — repeat-purchase rules | **Pass** | `RYC-S4-S5_settings.html` | Enabled on; Active rule off; depth 5; hold 0; release on; minimum left at 500.50 |
| S6 — Coffee ladder | **Pass** | `RYC-S6_product.html` | Levels 10 / 5 / 3 / 2, total 20.000%, ₱30 / ₱15 / ₱9 / ₱6 per unit, base ₱300.00 (price), levels 5–10 blank |
| S7 — two new members | **Pass** | `RYC-S7_register_L.html`, `RYC-S7_register_X.html` | `RYC_L` under `THC_D` and `RYC_X` under `RYC_L`, both active on Package A, wallets ₱0.00; 9 active members; no order |
| S8 — the nine ranks | **Pass** | `RYC-S8_ranks.html` | Director 1 (`THC_R`), Manager 1 (`THC_A`), Supervisor 1 (`THC_D`), Leader 3 (`THC_B`, `THC_C`, `RYC_L`), Member 3 (`THC_E`, `THC_F`, `RYC_X`); strip **3 ranked (Supervisor+)** |

Registration codes: `J2JK-N9L8-ATSA` used by `RYC_L`; `KE6D-ZBC4-JUPH` used by `RYC_X`.

The pack used to expect the package ledger to hold 13 rows from an earlier Team
Harvest run. This copy never had that run: the ledger held 0 rows before S7 and
0 after it. S2 now records the count and S7 requires the same count; the run
adds no package row while Direct and Indirect are off.

## Phase 2 — the first order and the plan on screen (S9, A1–A4, B1–B3)

Before S9 the run needed two setup changes this copy did not have: the
**shop was closed** and **Coffee was inactive**. The run opened the shop
(`Shop: 1 setting saved.`) and set Coffee active (`Product updated.`).
Restore both in §12.

| Step | Status | Evidence | Note |
|---|---|---|---|
| S9 — first order | **Pass** | `RYC-S9_order1.html`, `RYC-S9_cart.html`, `RYC-S9_order_member.html` | Order `EW26121000001` **Paid**, GCash, ₱3,000.00, ref `RYC-M1-001`. The order page shows four Product Unilevel rows **Pending release** (L 300 / D 150 / A 90 / R 60). `RYC_X` wallet **₱0.00**. `RYC-S9_order_member.html` is the buyer's own view; it shows **₱600.00 reserved** and no per-member rows. An earlier capture of the order while it was still **Pending** supported no check and was deleted as a leftover |
| A1 — the whole ladder on one card | **Pass** | `RYC-A1_card.html` | Five ranks; quotas on Supervisor, Manager, Director only; rates 3/5, 5/10, 10/15; own purchase 8/15/25; saved ladder matches. The paragraph still says "a Leader is 10 direct members" — copy, not the ladder |
| A2 — one save, one receipt, one audit row | **Pass** | `RYC-A2_receipt.html`, `RYC-A2_audit.html` | Receipt **Royalty bonus: 1 setting saved.**; input and ladder read **5,001.00**; audit row `royalty_director_quota` 5000 → 5001, actor `admin`; restored to 5,000 with its own receipt and audit row |
| A3 — impossible ladders refused | **Pass** | `RYC-A3_quota.html`, `RYC-A3_rates.html` | Both refusals word for word. Manager quota stayed **3,000.00**; Director rates stayed **10 / 15** |
| A4 — two separate switches | **Pass** | `RYC-A4_switches.html` | Both ON, each with its own hint; one says a skipped month, the other a paused payment |
| B1 — the paid order's arithmetic | **Pass** | `RYC-B1_order.html` | Coffee × 10 · ₱300.00 · ₱3,000.00; subtotal ₱3,000.00; shipping ₱0.00; total ₱3,000.00; buyer `RYC_X`. Timeline: Pending → Payment review → Paid, each with a date and Member or Admin as the actor |
| B2 — the open month on three surfaces | **Pass** | `RYC-B2_member.html`, `RYC-B2_dashboard.html`, `RYC-B2_admin.html` | All three show group sales **₱3,000.00** of **₱5,000.00**, **60%**, projection **₱0.00** with the ₱2,000.00 shortfall |
| B3 — no Royalty money before a close | **Pass** | `RYC-B3_ledger.html`, `RYC-B3_wallets.html` | "No Royalty periods yet"; 0 periods and 0 awards in the DB; wallets R **4,800.00**, A **500.00**, D **0.00** |

## Phase 3 — the side stream confirms the order (C1–C4)

| Step | Status | Evidence | Note |
|---|---|---|---|
| C1 — the product page states the ladder | **Pass** | `RYC-C1_product.html`, `RYC-C1_shop.html` | Ladder on; base **₱300.00 (price)**; levels **10 / 5 / 3 / 2 %** (₱30 / ₱15 / ₱9 / ₱6 per unit); levels 5–10 zero; total **20.000%** (₱60.00). Member panel: **Up to 20%**, **4 of 10 levels pay** |
| C2 — four awards, not four credits | **Pass** | `RYC-C2_order.html`, `RYC-C2_buyer.html` | Four rows: L1 `RYC_L` 300, L2 `THC_D` 150, L3 `THC_A` 90, L4 `THC_R` 60, each **Pending release — after delivery + 0 days**; footer **Awarded ₱600.00 · Released ₱0.00 · Pending ₱600.00**. Buyer statement has no row |
| C3 — delivery plus the release job | **Pass** | `RYC-C3_ship.html`, `RYC-C3_release_dry.txt`, `RYC-C3_release.txt`, `RYC-C3_order.html` | Fulfilment went Packing → Ready to ship → **Shipped** (J&T Express, QATEST123) → **Delivered**. Dry run: 1 order, 4 awards, ₱600.00, nothing written. Real run: **1 order(s) · 4 award(s) · ₱600.00**; rows **Credited**; footer **Released ₱600.00 · Pending ₱0.00**. Second run: **0 orders · 0 awards · ₱0.00** |
| C4 — statement and admin ledger agree | **Pass** | `RYC-C4_member.html`, `RYC-C4_member_THC_D.html`, `RYC-C4_member_THC_A.html`, `RYC-C4_member_THC_R.html`, `RYC-C4_admin.html` | Each member sees one row for buyer `@RYC_X`, Coffee, base ₱3,000.00, the level and 300 / 150 / 90 / 60, status **Credited**, **Pending release ₱0.00**. Admin tab lists the same four rows with the order number and a **₱600.00** total |

Wallets after the release: `RYC_L` **300.00**, `THC_D` **150.00**, `THC_A` **590.00**
(500.00 + 90.00), `THC_R` **4,860.00** (4,800.00 + 60.00), `RYC_X` stays **0.00**.

## Phase 4 — the forced month closes (D1–D5)

| Step | Status | Evidence | Note |
|---|---|---|---|
| D1 — the close refuses current, future and pre-baseline | **Pass** | `RYC-D1_current.txt`, `RYC-D1_future.txt`, `RYC-D1_baseline.txt` | Each URL refuses in the pack's words and writes nothing; ledger 0 periods, wallets unchanged. The baseline file was re-read after D2, so it names the forced baseline **2026-10**; the first pass refused **2026-09** against **2026-12** |
| D2 — force month 1 | **Pass** | `RYC-D2_force.txt`, `RYC-D2_order_dated.html`, `RYC-D2_members.html` | Tool read **1 order** (`EW26121000001`, status delivered) and **4 award rows**; wrote in one transaction. Order **Oct 15, 2026 12:00 PM**; nine members **Oct 1, 2026 9:00 AM**; both ledger baselines **2026-10-01**; ledger still empty; wallets unchanged |
| D3 — dry-run close writes nothing | **Pass** | `RYC-D3_dry.txt`, `RYC-D3_ledger.html` | Line reads **awards 3 · paid 2 · skipped 1 · ₱240.00**, `paid_total ₱0.00`; 0 periods and 0 awards after it |
| D4 — the real close pays two awards | **Pass** | `RYC-D4_receipt.txt`, `RYC-D4_ledger.html`, `RYC-D4_wallets.html` | Receipt: **3 written · 1 skipped**, **2 award(s) · ₱240.00**. Period row: `2026-10`, **paid**, 3 / 2 / 1 / 240.00 / 240.00. Awards: `THC_R` skipped (group sales below quota), `THC_A` 150.00 paid, `THC_D` 90.00 paid. Wallets +150 / +90 / +0 |
| D5 — a closed month is never rewritten | **Pass** | `RYC-D5_rerun.txt`, `RYC-D5_ledger.html` | Second close and `evaluate-only=1` both read **already final (Paid)** and **2 award(s) · ₱240.00**; still 1 period, 3 awards, same wallets, no new Royalty audit row |

Wallets after D4: `THC_A` **740.00** (500.00 opening + 90.00 Unilevel + 150.00 Royalty), `THC_D`
**240.00** (0.00 + 150.00 + 90.00), `THC_R` **4,860.00** (4,800.00 + 60.00; the Director was skipped).

Pack corrections made after this phase: D2 lists the order as **delivered** because C3 ships first; the
admin profile says **joined Oct 1, 2026 9:00 AM**; the D3 dry run reads `paid_total ₱0.00`; D4's wallet
figures now show the ₱150 / ₱90 deltas on top of the Phase 3 credits; D1 notes the baseline re-read.

## Phase 5 — the month-1 rows and month 2 (E1–E4)

| Step | Status | Evidence | Note |
|---|---|---|---|
| E1 — the three month-1 rows | **Pass** | `RYC-E1_rows.html` | `THC_R` Director · 3,000 group · 0 personal · 5,000 quota · 10%/15% · **0 Skipped**, *group sales below quota*, *would have been ₱300.00*. `THC_A` Manager · 3,000 · 0 · 3,000 · 5%/10% · **150 Paid**. `THC_D` Supervisor · 3,000 · 0 · 1,000 · 3%/5% · **90 Paid**. Header: **₱240.00 paid · 2 paid awards · Skipped 1**; closed row **₱240.00 paid · 3 awards** |
| E2 — the wallet credits | **Pass** | `RYC-E2_wallet_a.html`, `RYC-E2_wallet_d.html`, `RYC-E2_monitor.html` | One movement each: **+₱150.00 Royalty bonus — 2026-10 — Manager** and **+₱90.00 Royalty bonus — 2026-10 — Supervisor**, both dated Dec 10, 2026. Monitor shows balances **740.00** and **240.00** |
| E3 — month 2 orders and release | **Pass** | `RYC-E3_preview_x.html`, `RYC-E3_preview_a.html`, `RYC-E3_orders.html`, `RYC-E3_release.txt` (+ `RYC-E3_order_x.html`, `RYC-E3_order_a.html`) | Previews: **Up to ₱600.00** and **Up to ₱420.00 … released after the return window (delivery)**. Order #2 ₱3,000 (4 awards), #3 ₱2,100 (R 210 credited, admin 105 **Skipped — company account is not paid**). Both paid, shipped, delivered. Release: **2 order(s) · 5 award(s) · ₱810.00**; X card 4 credited rows, A card ₱210 released |
| E4 — the open-month projection | **Pass** | `RYC-E4_r.html`, `RYC-E4_a.html`, `RYC-E4_d.html` | R 5,100 / 0 / 5,000 → **₱510.00**; A 5,100 / 2,100 / 3,000 → **₱465.00**; D 3,000 / 0 / 1,000 → **₱90.00**. Each card says **If this month closed now** and **Nothing is paid until the month closes** |

Wallets after E3: `RYC_L` **600.00**, `THC_D` **390.00**, `THC_A` **830.00**, `THC_R` **5,130.00**,
`RYC_X` **0.00**. The Unilevel credits alone are 600 / 300 / 180 / 330; the balances also carry the
openings and the month-1 Royalty.

**Audit note.** Order #2 was placed by the first E3 attempt. That attempt then stopped because the script
expected a status name of `pending_payment`, while the order reads `pending`; no proof was sent. The
resumed run found order #2, reused it and sent the proof, so the run has no duplicate order. Order #3 was
placed once.

Pack corrections made after this phase: E1 names the real header tiles (**2 paid awards**, **Skipped 1**);
E2 says the monitor is a balance list and the movements are on each wallet page; E3 shows the Unilevel
credits and the wallet balances separately; E4 names the card's **If this month closed now** label.

## Phase 6 — month 2 closes (E5–E7)

| Step | Status | Evidence | Note |
|---|---|---|---|
| E5 — force month 2 and preview | **Pass** | `RYC-E5_force.txt`, `RYC-E5_dry.txt` | Tool read **2 orders** (#2 ₱3,000, #3 ₱2,100, both delivered) and **6 award rows**; dates **Nov 15, 2026** and members **Nov 1, 2026**; baseline **2026-11-01**; M1 still the only closed month; wallets unchanged. Dry close: **3 / 3 / 0 / ₱1,065.00**, `paid_total ₱0.00` |
| E6 — evaluate, pause, resume | **Pass** | `RYC-E6_evaluated.html`, `RYC-E6_paused.html`, `RYC-E6_paid.html`, `RYC-E6_member.html` (+ receipts `RYC-E6_evaluated.txt`, `_paused.txt`, `_paid.txt`) | Evaluate-only: **closed 0 · 3 written · 0 skipped · paid ₱0.00**; ledger **Evaluated**, three rows **Awaiting payment**; wallets unchanged. Payment paused through the card (**1 setting saved**); paused run paid **0** and said **payments are off**; R's card showed **Payment is paused right now**. Resume: **closed 1 · 3 award(s) · ₱1,065.00**; period **paid**; wallets `THC_R` **5,640.00**, `THC_A` **1,295.00**, `THC_D` **480.00** |
| E7 — statements and the table | **Pass** | `RYC-E7_r.html`, `RYC-E7_a.html`, `RYC-E7_d.html`, `RYC-E7_table.html` | All-time **510 / 615 / 180**, this period **510 / 465 / 90**, awaiting **0 / 0 / 0**, Not paid **1 / 0 / 0**, last paid **510 / 465 / 90 (Nov 2026)**. Closed table: **2 months**, November Paid **3 / 3 / 0 / 1,065.00**, October Paid **3 / 2 / 1 / 240.00**. `RYC-E7_r.html` shows the old **Next rank: Member** label, from before the top-rank fix |

Pack correction made after this phase: the E5 dry-run line now reads `paid_total ₱0.00`, the same
behaviour D3 documents.

## Phase 7 — ranks, filters and exports (F1–F5, G1–G4)

| Step | Status | Evidence | Note |
|---|---|---|---|
| F1 — the directory and the distribution | **Pass** | `RYC-F1_directory.html` | **9 members**; Director 1 · Manager 1 · Supervisor 1 · Leader 3 · Member 3; **3 ranked (Supervisor+)**; every badge matches |
| F2 — the Director's admin panel | **Pass** | `RYC-F2_panel.html` | Badge **Director**; **December 2026 · month to date**; **3 directs · 5 in the team at Leader or above · 2 at Supervisor or above · 1 at Manager or above**; **Next rank — Top rank reached**; **₱510.00** all-time, last paid **₱510.00 · Nov 2026**; open month **₱0.00 of ₱5,000.00**, 0%; history October **Not paid** ₱0.00 (below quota) and November **Paid** ₱510.00 |
| F3 — the Director's member card | **Pass** | `RYC-F3_card.html` | Director; **You have reached the highest rank**; quota **₱5,000.00**; **₱510.00** all-time and this period; **Not paid 1**; last paid **For November 2026** |
| F4 — the Leader's card | **Pass** | `RYC-F4_leader.html` | **Leader**; no quota or projection; **not a royalty rank**; first paying rank **Supervisor**; **0 of 1 so far**, **Leaders in your team 0**; **₱0.00** |
| F5 — the Member's card | **Pass** | `RYC-F5_member.html` | **Member**; no quota or projection; **Reach 1 direct member to become a Leader** · **0 of 1 so far**; **Royalty starts at Supervisor**; **₱0.00** |
| G1 — ledger filters | **Pass** | `RYC-G1_filters.html`, `RYC-G1_table.html` | Default **3 rows / 1,065.00**; October **3 / 240.00**; November **3 / 1,065.00**; October Paid **2 / 240.00**; Skipped **1 / 0.00**; Manager **1 / 150.00** (Oct) and **1 / 465.00** (Nov); search `THC_D` **1 / 90.00**; December preview **0 rows**. Closed table: October and November, 3 / 3 awards, 2 / 3 paid, 1 / 0 skipped |
| G2 — ledger CSV and audit | **Pass** | `RYC-G2_ledger.csv`, `RYC-G2_audit.html` | 3 data rows: `THC_R` skipped 0.00 with reason, **no Paid at and no Ledger id**; `THC_A` 150.00 paid; `THC_D` 90.00 paid. Audit list shows **royalty.export** by **Sneat Administrator**; stored entry: period **2026-10**, rows **3** |
| G3 — report card and ranks | **Pass** | `RYC-G3_report.html`, `RYC-G3_ranks.html` | Royalty paid **₱1,305.00**; paid sales **₱8,100.00**; share **16.1%**; recipients **3**; paid awards **5**; skipped **1**; average **₱261.00**; closed months **2**; ranks **510 / 615 / 180** |
| G4 — report and member exports | **Pass** | `RYC-G4_report.csv`, `RYC-G4_member.csv` (+ `RYC-G4_member_X.csv`) | Report: **5 data rows** (2 period, 3 rank); period rows sum **1,305.00**; ranks 510 / 615 / 180. `THC_A`: two rows only, 465.00 and 150.00, no other member. `RYC_X`: header only |

Deviations and pack corrections:

- F2's tiles first read **5 Leaders · 2 Supervisors · 1 Managers**, which looked wrong beside the
  directory's exact 3 / 1 / 1. The tiles keep the **rank or above** count the ladder uses: a downline
  Director also satisfies the Manager requirement, so exact counts would misstate the rule. The view now
  says **at Leader / Supervisor / Manager or above**, and `RYC-F2_panel.html` was re-saved after the
  change.
- F2's **Next rank** first read **— 0 of 0**: `RoyaltyService::statusFor` passed a null step as a 0-of-0
  row. It now returns no next step at the top rank, so the panel says **Top rank reached**; the pack and
  `RYC-F2_panel.html` were updated. The Director's member card (F3) had shown **Next rank: Member** from
  the same row and now says **Highest rank reached**; `RYC-F3_card.html` was re-saved. Phase 6's
  `RYC-E7_r.html` still shows the old label from before this fix. History stays **Not paid** (not
  "Skipped").
- G2's audit list shows action, subject, actor and time; the period and row count are in the entry's meta.
  The export was repeated during the check attempts, so four `royalty.export` rows exist for today, all
  identical. The newest matches the saved CSV.
- G4's report CSV has no total row; the two period rows sum to 1,305.00. `RYC-G3_ranks.html` is the same
  served report page as `RYC-G3_report.html`; the rank table is inside it.

## Phase 8 — integrity under change and clean-up (H1–H3)

| Step | Status | Evidence | Note |
|---|---|---|---|
| H1 — a post-close quota change | **Pass** | `RYC-H1_before.html`, `RYC-H1_after.html`, `RYC-H1_audit.html`, `RYC-H1_card.html` | Director quota **5,000 → 6,000**: receipt **1 setting saved**, stored **6,000.00**; M2 row still quota **5,000.00**, award **510.00**; header **1,065.00**; R card **510.00**; periods, awards, wallets and ledger unchanged; restored **5,000.00**. Audit shows both `settings.update` rows |
| H2 — Royalty earning off | **Pass** | `RYC-H2_off.html`, `RYC-H2_member.html` | Switch **off**; hint names the **skipped period**; ledger still **1,065.00**, earning badge **Off**; R card warns **Royalty is currently off**, both months and **510.00** stay. Switch back **on**; no stored row moved |
| H3 — payments paused | **Pass** | `RYC-H3_paused.html`, `RYC-H3_restored.html` | **Pay Royalty awards** off: header still **Paid**, all three M2 rows **Paid**, total **1,065.00**, pause badge shown; R **510.00**; no status or total changed. Resume clears the badge; nothing re-opened |

### Clean-up and final state

- The Royalty ladder is back to S2: **10/10/10/10**, **₱500k / ₱1M / ₱5M**, **3/5 · 5/10 · 10/15**. Both Royalty switches are **OFF / OFF** — the state this copy recorded in S2 (`RYC-S2_settings.html`); the pack's "usually ON / ON" note does not apply here.
- Direct and Indirect referral are back **ON**; Team Harvest and General Harvest back **ON**; Product and Package binary were already **OFF**.
- Repeat-purchase is back to S2: **off**, Active rule **on**, depth **10**, hold **7**, release **on**.
- The shop is **OFF**. Coffee is **Inactive** with its ladder switch **off** and all ten levels **0%** — its pre-run state (the S1 dump has no level rows; S2 had no Coffee row to record).
- The nine members, three orders, two paid months and wallets are left as the fixture: **₱1,305.00** paid, wallets R **5,640.00**, A **1,295.00**, D **480.00**, L **600.00**, B/C **500.00**, E/F/X **0.00**.
- Final pages: `RYC-CLEANUP_settings.html`, `RYC-CLEANUP_coffee.html`. The copy is kept; join dates and order dates are the forced ones, so the next run starts from a fresh dump.

## Recorded pre-run settings

| Setting | Value |
|---|---|
| Royalty: Enable the Royalty bonus | off |
| Royalty: Pay Royalty awards | off |
| Leader: direct members | 10 |
| Supervisor: downline Leaders | 10 |
| Manager: downline Supervisors | 10 |
| Director: downline Managers | 10 |
| Supervisor / Manager / Director quota | 500,000 / 1,000,000 / 5,000,000 |
| Supervisor / Manager / Director group % | 3.000 / 5.000 / 10.000 |
| Supervisor / Manager / Director personal % | 5.000 / 10.000 / 15.000 |
| Repeat-purchase bonus enabled | off |
| Require the monthly Active rule | on |
| Upline depth | 10 |
| Release delay after delivery | 7 |
| Release repeat-purchase bonuses | on |
| `royalty_ledger_since` | 2026-11-15 08:18:55 (first payable month 2026-12) |
| `unilevel_ledger_since` | 2026-11-12 16:27:16 |
| Royalty periods / awards / unilevel awards / shop orders | 0 / 0 / 0 / 0 |

## Evidence files

- `RYC-S1_dashboard.html` — admin dashboard, signed in
- `RYC-S2_settings.html` — Settings page, both commission cards
- `RYC-S2_members.html` — member directory (7 members now) and the rank distribution
- `RYC-S2_wallets.html` — E-wallet monitor
- `RYC-S2_royalty_ledger.html` — Royalty ledger, no closed month
- `RYC-S2_repeat_ledger.html` — Repeat-purchase ledger, no awards
- `RYC-S1-S2_state.txt` — the script's fact list (statuses and field values)
