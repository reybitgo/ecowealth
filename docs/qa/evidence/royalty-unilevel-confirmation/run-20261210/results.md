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
