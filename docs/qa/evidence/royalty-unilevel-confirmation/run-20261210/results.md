# Royalty & Product Unilevel — run 2026-12-10

Build: Phase 27. Months: M1 = 2026-10, M2 = 2026-11. Database: `ecowealth_sneat` @ 127.0.0.1.

Screens were captured over HTTP with a signed-in administrator session
(`admin / Admin@123`). The evidence is the served HTML page, not a PNG screenshot:
open a `.html` file in a browser to see what the page rendered.

## Phase 0 — setup gates (S1–S2, not scored)

| Gate | Status | Evidence | Note |
|---|---|---|---|
| S1 — local copy, admin sign-in, admin menu | **Pass** | `RYC-S1_dashboard.html`, `RYC-S1-S2_state.txt` | Sign-in OK. Menu: Products, Members, Orders, Commissions, E-wallet monitor, Settings |
| S1 — backup before the run | **Open** | — | No dump exists. The agent cannot run the database client; this is the operator's step |
| S2 — settings recorded | **Pass** | `RYC-S2_settings.html` | Values below; both earning streams off |
| S2 — members and wallets | **Pass** | `RYC-S2_members.html`, `RYC-S2_wallets.html` | 7 members; R 4,800.00; A/B/C 500.00; D/E/F 0.00; ranks Member 7 · Leader 0 · Supervisor 0 · Manager 0 · Director 0 — **0 ranked (Supervisor+)** |
| S2 — ledgers empty | **Pass** | `RYC-S2_royalty_ledger.html`, `RYC-S2_repeat_ledger.html` | "No Royalty periods yet" + open-month preview; repeat ledger shows no awards |

Phase 0 is **not complete** until the backup exists.

**Correction (2026-12-10):** the first pass wrote **3 ranked (Supervisor+)** for the
rank strip. The captured page (`RYC-S2_members.html`) shows **Member 7**, all paying
ranks **0**, and **0 ranked (Supervisor+)**. Every member row carries the **Member**
badge. The thresholds are 10/10/10/10 and the sponsor tree is three levels deep, so
no one can hold a paying rank yet. The corrected figures are above.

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
