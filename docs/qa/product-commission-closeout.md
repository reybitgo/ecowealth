# Product commission — F1 / F2 / F3 closeout

**Date:** 7 December 2026 (Asia/Manila)
**Branch:** `p27-sweep` at `77567a6`, pushed to `origin/p27-sweep`
**Runbook:** [`product-commission-remediation.md`](product-commission-remediation.md)
**Evidence:** [`evidence/product-commission/f3-close-drill.txt`](evidence/product-commission/f3-close-drill.txt)

> **Policy-faithful sequel (7 December 2026):** [`product-path-closeout-runbook.md`](product-path-closeout-runbook.md) §5 repeats the close on the reference 10/10/10/10 ladder and pays **₱40,000.00** on a ₱500,000 completed-month fixture; the transcript is [`evidence/product-commission/f3-policy-simulation.txt`](evidence/product-commission/f3-policy-simulation.txt). This page stays the historical record of the lowered-ladder drill; the product path remains **OPEN** until F2/F3 are signed.
>
> **Practical-catalogue sequel (8 December 2026):** §5.2 below repeats the forced close with the practical product settings so the per-product P.V. ladder and binary decisions are observable. The same profile was then applied to the live catalogue as the F2 decision (§3.1).

This page records what was executed for the three work items in the runbook's §3, what was proven on
this machine, and the two things that cannot be proven here: a production deployment (no host access)
and the commercial catalogue decisions (business owner).

| ID | Item | State after this pass |
|---|---|---|
| **F1** | Product-binary lifetime-volume cache | **Code closed and shipped to the branch.** Repair verified on every local schema that carries product-binary volume. Production deploy still needs host access. |
| **F2** | Real catalogue products (P.V., ladders, switches) | **Closed 8 December 2026** with the practical profile: Coffee and Immune earn, the other launch products are explicitly non-earning, and QA rows are hidden. See §3.1. |
| **F3** | Royalty policy, completed-month close, monthly job | **Mechanically proven** (doctor, suite, ₱40.00 lowered-ladder close, ₱40,000.00 policy-faithful simulation). Awaiting the owner's approval of the values in §3.3 and the schedule in §3.4. |

---

## 1. F1 — code, repair and what "deploy" still means

### 1.1 Shipped

| What | Where |
|---|---|
| Absolute recompute of `left_credited` / `right_credited` on the product-order path (`syncCreditedCaches()`, called from `onOrderPaid()` before `stamp()`) | commit `95b1faf` |
| Product-stream regressions `F1-T1` / `F1-T2` (left side accumulates; a consumed pair leaves the lifetime totals intact) | `tests/Cases/BinaryServiceTest.php` |
| Statement budget for `P22D-T71` raised 30 → 31 to cover the extra statement | same file |
| Full suite | **1,958 / 1,958, exit 0** on 7 December 2026 (`5d424bc`) and 8 December 2026 (`8da0769`) |

The branch is pushed (`5f63b33..77567a6`). No production host was touched from this machine.

### 1.2 Repair run — every local schema checked

`bin/binary_audit.php --check` was run against every `ecowealth*` schema on this MySQL server. Only
one carries product-binary volume:

| Schema | Volume rows | Nodes | Orders with points | Audit |
|---|---:|---:|---:|---|
| `ecowealth_sneat` (dev) | 17 | 6 | 3 | **clean — 0 drift, 0 warning** |
| `ecowealth_sneat_qa24h` | 0 | 0 | 0 | n/a |
| `ecowealth_sneat_qa26` / `_qa27` / `_test` | 0 | 6 | 0 | n/a |
| `ecowealth_sneat_tool_a_test` | 0 | 0 | 0 | fixture residue: `root_count` |
| `ecowealth_sneat_tool_b_test` | 0 | 0 | 3 | fixture residue: `stamped_no_volume` ×3, `root_count` |
| `ecowealth_sneat_install_*` / `_migration_test` | no `binary_volume` table | — | — | n/a |

The dev repair was executed as the runbook prescribes:

```text
php bin/binary_audit.php --fix     → fixed: 0 node(s); drift: 0 remaining; exit 0
php bin/binary_audit.php --check   → drift count 0; warning count 0; exit 0
php bin/wallet_reconcile.php       → all nine sections OK; exit 0
```

It repaired nothing because the six drifts recorded in runbook §2.2 were already repaired during the
F1 verification pass; the command confirms the cache is still consistent. The two `tool_*` schemas
are old QA fixtures with **no** volume rows — their `stamped_no_volume` / `root_count` findings are
fixture residue, not product-binary drift, and `--fix` (which only re-syncs the two credited caches)
would not change them. They are not environments to repair.

### 1.3 The production deploy (not possible from this machine)

`docs/deploy.md` §14 is the update procedure for the Hostinger site. There are no host, SSH or panel
credentials in this workspace, so the deploy itself was **not** performed. The same tree was exercised
through the running app on localhost instead — see §4 — which proves the surface but not the host. The
sequence, once access exists, is exactly the runbook's:

```bash
# 1. deploy the branch (code first — the repair only holds if the next order writes the cache)
# 2. on each environment that already has product-binary volume:
php bin/binary_audit.php --check      # record the drift count before
php bin/binary_audit.php --fix        # cache-only; never touches volume, awards or wallets
php bin/binary_audit.php --check      # must exit 0
php bin/wallet_reconcile.php          # must exit 0
# 3. optional but recommended on a real environment: place one paid order on a configured product
#    and re-run --check (runbook §5.4)
```

Take the database backup the runbook requires before step 2. `--fix` changes only
`binary_nodes.left_credited` / `right_credited` and `updated_at`.

---

## 2. F3 — what was proven mechanically

### 2.1 Doctor (read-only, dev)

`php bin/royalty_month_close.php --doctor` — **green**, exit 0:

```text
clocks         agree (0s)
tables         royalty_periods, royalty_awards present
settings       16/16 present; ladder valid
ledger since   2026-11-15 08:18:55 → first payable 2026-12
enabled        royalty_enabled=1 · royalty_pay_enabled=1
pending        none (nothing to close — the ledger baseline (2026-12) is after last month (2026-11))
counts         5 member(s) · 0 award row(s) · 0 period(s)
wallet         Royalty reconcile clean · 0 paid row(s) · ₱0.00
```

### 2.2 Automated proof of the close

`php tests/run.php RoyaltyCloseJob` — **8 / 8, exit 0** (dry run, evaluate, pay, catch-up, current and
future refusal, lock, log).

### 2.3 Manual close on a completed month (`ecowealth_sneat_tool_a_test`)

Executed exactly as runbook §6.4.B on a disposable schema rebuilt from `schema.sql` + the settings
seed. Full transcript: [`evidence/product-commission/f3-close-drill.txt`](evidence/product-commission/f3-close-drill.txt).

| Step | Expected | Actual |
|---|---|---|
| Dry run `--period=2026-11 --dry-run --json` | 1 award, ₱40.00, ranks member 1 / leader 1 / supervisor 1, nothing written | exactly that; `royalty_periods` and `royalty_awards` stayed 0 |
| `--evaluate-only` | 1 award written, ₱0.00 paid, wallet 0.00 | period `2026-11` evaluated, award ₱40.00 `pending`, no ledger row |
| `--pay-only` | 1 award · ₱40.00 | period `paid`, award `paid`, one `royalty` ledger row (ref_id = award id), wallet ₱40.00 |
| `--pay-only` again | refused, exit 1, nothing written | `--pay-only needs an evaluated month; 2026-11 is paid.` |
| Plain close again | already final, exit 0, nothing written | `already final (Paid) — a closed month is never rewritten.` |
| `wallet_reconcile.php` | exit 0 | **all nine sections OK** |

The arithmetic matches the documented one: group 500 × 3% + personal 500 × 5% = 15 + 25 = **₱40.00**.

**The development database was not closed.** `ecowealth_sneat` still has `royalty_periods = 0`,
`royalty_awards = 0`, and the fixture rows live only in `ecowealth_sneat_tool_a_test`.

### 2.4 F3 policy values the owner is approving

These are the live values on `ecowealth_sneat` today (`Admin → Settings → Commissions → Royalty bonus`):

| Setting | Value | Setting | Value |
|---|---|---|---|
| `royalty_enabled` | 1 | `royalty_pay_enabled` | 1 |
| `royalty_ledger_since` | 2026-11-15 08:18:55 → first payable **2026-12** | | |
| `royalty_leader_directs` | 10 | `royalty_supervisor_leaders` | 10 |
| `royalty_manager_supervisors` | 10 | `royalty_director_managers` | 10 |
| Supervisor quota | 500,000 | rates | 3% group · 5% personal |
| Manager quota | 1,000,000 | rates | 5% group · 10% personal |
| Director quota | 5,000,000 | rates | 10% group · 15% personal |

Confirm each of these. `royalty_ledger_since` is deliberately **not** an admin input — the settings page
has no field for it, and three tests (`SettingsPageTest`, `AdminSettingsLiveTest`, `RoyaltyConfigurationTest`)
assert that it never becomes one. The install and migration 023 seed it to the install instant, so the
first payable month is the month after install and nothing before it can pay. The production check is
therefore not "set it" but "install, then confirm with `--doctor` that the baseline is the install date
and not a backdate".

### 2.5 The monthly job

The close runs on the 1st at 00:30 Asia/Manila, after the 00:15 unilevel close.

```cron
30 0 1 * * /usr/bin/php /path/system/bin/royalty_month_close.php --max-batches=20
```

Windows equivalent (`docs/cron.md` §5):

```powershell
schtasks /Create /F /SC MONTHLY /D 1 /ST 00:30 /TN "EcoWealth - royalty month close" ^
  /TR "\"C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe\" \"C:\laragon\www\ecowealth\system\bin\royalty_month_close.php\" --max-batches=20"
```

After go-live, `php bin/royalty_month_close.php --doctor` is the one-command check, and the run appends
to `system/storage/logs/royalty_month_close-YYYY-MM.log`.

### 2.6 F3 sign-off

| Decision | Approve |
|---|---|
| Rank thresholds (10 / 10 / 10 / 10) | ☐ |
| Quotas (₱500,000 · ₱1,000,000 · ₱5,000,000) | ☐ |
| Group / personal rates (3·5 · 5·10 · 10·15) | ☐ |
| Post-install `--doctor` baseline is the install date (no backdate) | ☐ |
| Monthly job at 00:30 on the 1st (Asia/Manila) | ☐ |
| No closed production month exists yet | ☐ |

Approved by: ______________________  Date: ____________  Role: ______________________

---

## 3. F2 — what the business must decide

> **Historical snapshot (7 December 2026).** The catalogue below is the state before F2 closed; see §3.1 for the applied profile.

| id | Product | Price | P.V. | Repeat ladder | Product binary | Ladder total |
|---:|---|---:|---:|---|---|---:|
| 1 | Coffee | 300.00 | 0.00 | off | off | 0% |
| 2 | Immune Booster | 500.00 | 0.00 | off | off | 0% |
| 3 | Spirulina | 400.00 | 0.00 | off | off | 0% |
| 4 | Serpentina | 400.00 | 0.00 | off | off | 0% |
| 5 | Kojic Soap | 120.00 | 0.00 | off | off | 0% |
| 6 | Stone Buster | 600.00 | 0.00 | off | off | 0% |
| 50 | Colonics Session | 1,500.00 | 0.00 | off | off | 0% |
| 262 | QA Sample Product | 149.00 | 0.00 | off | off | 0% |
| 943 | EcoWealth Coffee | 300.00 | 0.00 | off | off | 0% |
| 944 | EcoWealth Immune Spice | 450.00 | 0.00 | off | off | 0% |
| 2398 | QA Repeat Product *(QA fixture)* | 300.00 | 250.00 | on | on | 29% |

For **each** product the business wants to earn, three answers are needed:

1. **P.V.** — the point value per unit (0 means the product never places binary points and cannot use a
   P.V. bonus base).
2. **Repeat-purchase** — on/off, the bonus base (`Auto` / `P.V.` / `Retail price`), and the ten level
   rates (levels 1–10, each 0–100, total ≤ 100%, at least one positive level).
3. **Product binary** — on/off (requires P.V. > 0).

The QA ladder (5/5/5/3/3/2/2/2/1/1 = 29%) must **not** be copied to the catalogue; it is a fixture.
`QA Repeat Product` stays an isolated QA row.

Once the values exist, runbook §5.3's validation queries must return no rows for
`binary_enabled = 1 AND pv <= 0` and for all-zero or over-100% ladders, and one paid order on a real
product must produce the expected repeat and binary rows with `binary_audit --check` still at exit 0.

**This could not be resolved by code or QA.** Until the values were supplied, F2 stayed open and the
product-commission path was not signed.

### 3.1 Applied 8 December 2026 — F2 closed

The owner directed the practical settings to be used. The profile was applied to `ecowealth_sneat`
through the product models (validation and audit included), and the three validation queries above
returned no rows.

| SKU | P.V. | Base | Ladder | Binary | Status |
|---|---:|---|---|---:|---|
| `EW-COFFEE` | 200.00 | `pv` | 10/5/4/3/2/2/1/1/1/1 (30%) | on | active |
| `EW-IMMUNE` | 400.00 | `pv` | 8/4/4/3/2/1/1/0/0/0 (23%) | off | active |
| `EW-SPIRULINA` | 0.00 | `auto` | off | off | active — does not earn |
| `EW-SERPENTINA`, `EW-KOJIC`, `EW-STONE`, `EW-COLONICS` | 0.00 | `auto` | off | off | active — does not earn |
| `QA-SAMPLE-01`, `QA8-COFFEE`, `QA8-SPICE`, `QA-REPEAT-01` | 0.00 | `auto` | off | off | inactive — not launch |

Version `f2-practical-2026-12-08`. The apply transcript is
[`evidence/product-commission/f2-practical-profile.txt`](evidence/product-commission/f2-practical-profile.txt);
before/after CSVs are in `evidence/product-commission/f2-20261208/`. The changed products wrote
`product.unilevel.update` / `product.binary.update` audit rows.

F2 is closed for this build. The product path stays **OPEN** for PP-12 (deploy) and PP-13 (first live
close); the catalogue decision is no longer the blocker.

---

## 4. Localhost deploy simulation (Laragon, 7 December 2026)

The production host was not touched, so the same behaviour was exercised through the running app on
`http://localhost/ecowealth/system/` — the same working tree that carries `77567a6` and the same
`ecowealth_sneat` schema the CLI checks above ran against.

| Check | Result |
|---|---|
| App serves | `/` → 302 to sign-in; `/login` → 200, title *Sign in \| EcoWealth* |
| Administrator sign-in | `admin` signs in; dashboard renders with the flash *Welcome back, admin* |
| Dashboard reflects the data | 3 paid orders · ₱2,400.00; commissions ₱2,440.00 / 10 awards; product binary **10,000 pts placed**, ₱0.00 paid (the four pending awards); repeat bonus ₱0.00 (nine pending, hold not elapsed); royalty ₱0.00 (no closed month) |
| Product edit — a real catalogue product (`#1 Coffee`) | *Pricing & stock* shows the P.V. field; *Unilevel repeat-purchase bonus Levels 1–10* renders **10** ladder inputs; *Product binary points* renders with the live presets |
| Product edit — the configured QA fixture (`#2398`) | P.V. **250.00**, ladder 5/5/5/3/3/2/2/2/1/1 = **29%**, both switches checked; the card computes **250 points per unit** and **Self bonus ₱12.50/unit** from the stored P.V. |
| Global *Repeat-purchase bonus* card | 7 controls: `unilevel_enabled` on, `unilevel_requires_active_upline` on, threshold 500.50, hold 7, release on, reversal on, depth 10 |
| Global *Product binary* card | 9 controls: `binary_enabled` on, self 5.000%, pair 1,000 pts, pair 10.000%, daily cap 20, hold 7, requires-active on, release on, reversal on |
| *Royalty bonus* card | renders all **15** editable controls with the values in §2.4; no `royalty_ledger_since` field, by design |
| No data was changed by the page checks | `#1 Coffee` still P.V. 0.00 / both switches off; `#2398` unchanged; the three product orders and the audit stay as they were |

What this does **not** replace: a real deployment. It proves the shipped tree renders and persists the
configuration correctly, not that the Hostinger host is reachable, that its `config.local.php` is right,
or that its cron account can write `storage/`.

---

## 5. Product-income release simulation (7 December 2026)

The three paid product orders were **delivered** and the real release job was run, so the held awards
moved from `pending` to credited wallet money. This is a drill on `ecowealth_sneat`: the orders carry
an 8-day-old `delivered_at` so the 7-day hold is satisfied, and the fulfilment events
(pack → ready → ship) were skipped deliberately.

```text
php bin/unilevel_release.php --dry-run   → 3 orders · 9 unilevel awards · 4 binary awards
php bin/unilevel_release.php             → exit 0 · 3 orders · 9 + 4 awards · ₱500.00 · 0 errors
```

| Stream | Awards | Amount | Ledger rows |
|---|---:|---:|---:|
| Repeat-purchase (unilevel) | 9 | ₱300.00 | 9 · ₱300.00 |
| Product binary | 4 | ₱200.00 | 4 · ₱200.00 |

Wallets before → after: DEMO_Sponsor ₱1,682 → **₱1,782**, DEMO_A ₱650 → **₱750**, DEMO_B ₱600 →
**₱700**, DEMO_C ₱100 → **₱300**. `wallet_reconcile` exits 0 across all nine sections and
`binary_audit --check` still reports **0 drift**.

Seen from the members' own screens (S-Login):

- **DEMO_B** — E-wallet total ₱700.00; *Earnings → Repeat-purchase* reads **Total credited ₱100.00 ·
  3 awards · in your wallet**, pending ₱0.00, Level 1 total ₱100.00.
- **DEMO_C** — E-wallet total ₱300.00; *Earnings → Product binary* reads **Total credited ₱200.00 ·
  4 awards · in your wallet**, split Self ₱100.00 (3 orders) and Pairs ₱100.00 (1 pair, 1,000 pts a side).
- DEMO_C's own repeat-purchase stays ₱0.00, correctly: the buyer's uplines earn that stream.

The orders remain `delivered` and the awards remain credited on `ecowealth_sneat`; this is the
demonstration state, not a scratch schema.

### 5.1 Royalty on a team purchase (scratch)

Royalty still cannot be closed on `ecowealth_sneat` (no completed month, no qualifying rank), so it
was run on the disposable schema with the purchase made by the **downline** member — the Supervisor's
group volume therefore comes from a team purchase, personal volume is 0:

```text
QA_RTY_SUP · rank Supervisor · group 500.00 · personal 0.00 · quota 500.00
           3% × 500 + 5% × 0 = ₱15.00
```

Dry run predicted ₱15.00, `--evaluate-only` wrote it pending, `--pay-only` credited ₱15.00 to the
wallet with one `royalty` ledger row, the replay was refused (exit 1), and `wallet_reconcile` stayed
clean. Transcript: [`evidence/product-commission/royalty-team-purchase.txt`](evidence/product-commission/royalty-team-purchase.txt).

### 5.2 Practical catalogue → forced monthly close (8 December 2026)

At the time of this run F2 had no business values, so it deliberately used the **practical** product
settings to make the per-product P.V. ladder and binary switches observable, then forced the real
monthly trigger on a completed month. It did **not** sign income live. The same profile was
subsequently applied to the live catalogue as the F2 decision (§3.1).

| Product | Price | P.V. | Base | Ladder (L1–L10) | Total | Binary |
|---|---:|---:|---|---|---:|---|
| `EW-COFFEE` | 300.00 | 200.00 | `pv` | 10/5/4/3/2/2/1/1/1/1 | 30% | on |
| `EW-IMMUNE` | 500.00 | 400.00 | `pv` | 8/4/4/3/2/1/1/0/0/0 | 23% | off |
| `EW-SPIRULINA` | 400.00 | 0.00 | `auto` | off | 0% | off |

Four October orders (before the Royalty baseline) produced:

| Order | Product | Base / points | Unilevel | Binary |
|---|---|---:|---:|---:|
| `PPD-0001` | 2 × IMMUNE | ₱800 base | ₱184.00 across 7 levels | ₱0 (binary off) |
| `PPD-0002` | 5 × COFFEE | ₱1,000 base / 1,000 pts | ₱100.00 | ₱50.00 self |
| `PPD-0003` | 5 × COFFEE | ₱1,000 base / 1,000 pts | ₱100.00 | ₱50.00 self + ₱100.00 pair at the top |
| `PPD-0004` | 3 × SPIRULINA | — | ₱0 (ladder off) | ₱0 (binary off) |

The real release job credited **9 unilevel awards · ₱384.00** and **3 binary awards · ₱200.00**;
`wallet_reconcile` exited 0 and `binary_audit --check` reported **0 drift**.

The November order (1,000 × IMMUNE, ₱500,000, binary off) gave the top a Supervisor rank with
group = personal = ₱500,000. With the **reference** Royalty ladder unchanged, the real monthly
trigger was run exactly as cron does — no `--period`:

```text
php bin/royalty_month_close.php
closed: 1 · period 2026-11 · 1 award written · 0 skipped · paid ₱40,000.00
```

`3% × 500,000 + 5% × 500,000 = ₱40,000.00`; the top wallet ended at **₱40,308.00** (including
₱308.00 of unilevel/binary credits). The period is `paid`, the award is `paid`, and the ledger note
is `Royalty bonus — 2026-11 — Supervisor`. Replay was refused (exit 1), the current month was
refused, `2026-10` was refused as before the baseline (so the October volume stayed unpaid), and
`wallet_reconcile` plus `--doctor` stayed green.

This proves the trigger and the computation on a forced completed month; it still does not prove
the production schedule. F2 remains open and PP-13 is still the first real close on the target host.
The schema `ecowealth_sneat_qa_product_path` was rebuilt for this run (the §5.1 policy transcript
remains the record of the earlier close). Reproduce it with `ECO_DB_NAME=ecowealth_sneat_qa_product_path`
and [`run/practical-product-royalty-demo.php`](evidence/product-commission/run/practical-product-royalty-demo.php);
full transcript: [`f3-practical-products-forced-close.txt`](evidence/product-commission/f3-practical-products-forced-close.txt).

---

## 6. Remaining sequence

1. ~~Business supplies the §3 values; an admin configures them.~~ **Done 8 December 2026:** the practical profile is applied (§3.1). The order/release drills were exercised on scratch with the same profile; a target-host order drill remains part of PP-12.
2. Someone with host access deploys the branch and runs the §1.3 repair once per environment.
3. The owner signs §2.6 after the install-time baseline is confirmed with `--doctor` and the cron is in place.
4. Only then is the product-commission path signed in `docs/qa/sign-off-sheet.md`.
