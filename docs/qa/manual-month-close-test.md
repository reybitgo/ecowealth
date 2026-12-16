# EcoWealth — Manual month-close test in development

**What this is.** A step-by-step test of the **Month close** button on **Admin → Settings**. It sets up a paid
order in a finished month, presses the button, and tells you what to check for the repeat-purchase credit,
the Royalty payout, the audit row and the two job logs.

**Who it is for.** A developer who wants to test Phase 29 in the local development copy without waiting for
cron or the 1st of the month.

**Verified:** 2026-12-15 on branch `p27-sweep`, with the finished month `2026-11`, on the disposable schema
`ecowealth_sneat_tool_a_test`.

**Helper:** [`tools/month-close-fixture.php`](tools/month-close-fixture.php) builds the fixture.

**Related:** [`../cron.md`](../cron.md) §8 (how the button works), [`../admin-guide.md`](../admin-guide.md)
*The Month close card*, [`../plan-realtime-unilevel-royalty.md`](../plan-realtime-unilevel-royalty.md),
[`../runbook.md`](../runbook.md) *Run the month close by hand*.

> ### Read this first
>
> - **The button is not a test mode.** It closes real months, pays real money and writes real audit rows.
> - **Use a disposable schema.** Do not run this test on `ecowealth_sneat` and never delete a closed month
>   header to make room for a test. Sections 1 and 3 use the pre-provisioned scratch schema
>   `ecowealth_sneat_tool_a_test`.
> - **Repeat-purchase is real-time since Phase 29.** The payment credits the sponsor chain at once. The
>   button's unilevel close does **not** create a new repeat-purchase credit; it writes the month's Active
>   snapshot and its award total.
> - **Royalty is monthly.** The button evaluates the finished month and pays its awards to the withdrawable
>   wallets.
> - **The button only closes finished months.** It closes every month from the ledger baseline through
>   last month that is still open. It never closes the current month.

---

## 1. Why the normal dev schema cannot show a close today

On 2026-12-15 the development schema `ecowealth_sneat` already has both finished months closed:

| Period | Unilevel close | Royalty close |
|---|---|---|
| `2026-10` | open (not in `unilevel_periods`) | `paid` |
| `2026-11` | `closed` (members 12, qualified 0, award total 810.00) | `paid` (3 awards, total 1,065.00) |
| `2026-12` | current month — never closed by the button | current month — never evaluated |

The ledger baseline in that schema is `2026-11-01`. Pressing **Run month close** there today returns:

```text
Nothing was open: every finished month is already closed. Nothing was changed.
```

That is correct behavior, not a failure. To test a close, the finished month must be **open**. Use a fresh
scratch schema, as below.

---

## 2. What the fixture sets up

The helper rebuilds `ecowealth_sneat_tool_a_test` from `system/database/schema.sql` and the settings and
account seeds. Then it creates:

| Item | Value |
|---|---|
| Finished open month | The previous calendar month. For a run in December 2026: `2026-11` |
| Current month | `2026-12` (never closed) |
| Ledger baselines | `unilevel_ledger_since` and `royalty_ledger_since` = `2026-11-01 00:00:00` |
| Admin login | `admin` / `Admin@123` |
| Members | `mc_sup` (Supervisor), `mc_lead` (Leader), `mc_buyer` (Member). All active, password `Demo@1234` |
| Sponsor chain | `mc_buyer` → `mc_lead` → `mc_sup` |
| Product | `MCDOC-01` *Month close test product*, price ₱1,000.00, unilevel base = price, **both switches on** |
| Repeat-purchase ladder | Level 1 = 10%, level 2 = 5% |
| Paid order | `MCDOC-0001`, status `paid`, `paid_at` = the finished month's 20th at 12:00 |
| Order line | 1 × ₱1,000.00, `unilevel_enabled = 1`, `royalty_enabled = 1`, `base_total = 1000.00` |
| Unilevel settings | Stream on, max levels 2, Active threshold ₱500.50, Active-upline rule on |
| Royalty settings | Stream on, payouts on, Leader needs 1 direct, Supervisor needs 1 downline Leader, Supervisor quota ₱500.00, Supervisor rates 3% group / 5% personal |

To make the royalty ladder easy to reach, only the two rank thresholds above are lowered. The seeded rates
and quotas stay the same except the Supervisor quota, which is set to ₱500.00 so a ₱1,000.00 order meets it.

### The money the fixture expects

| Recipient | Source | Calculation | Amount | When |
|---|---|---|---|---|
| `mc_lead` | Repeat-purchase, level 1 | 10% of ₱1,000.00 | **₱100.00** | At the payment hook, **before** the button |
| `mc_sup` | Repeat-purchase, level 2 | 5% of ₱1,000.00 | **₱50.00** | At the payment hook, **before** the button |
| `mc_sup` | Royalty, Supervisor | 3% × ₱1,000 group + 5% × ₱0 personal | **₱30.00** | At the button |

`mc_sup` is a Supervisor because `mc_lead` is a direct member (so `mc_sup` is a Leader) and `mc_lead` is
itself a Leader (it has one direct member, `mc_buyer`). `mc_sup` therefore has one downline Leader.
`mc_sup`'s group volume is the ₱1,000.00 royalty-enabled order in its downline; its personal volume is
₱0.00.

Before the button, the wallets are:

| Member | Withdrawable before the button | Withdrawable after the button |
|---|---|---|
| `mc_lead` | ₱100.00 | ₱100.00 |
| `mc_sup` | ₱50.00 | **₱80.00** |
| `mc_buyer` | ₱0.00 | ₱0.00 |

---

## 3. Step 1 — Build the fixture

Run this from the repository root:

```bash
php docs/qa/tools/month-close-fixture.php --confirm=REBUILD
```

The helper:

- **drops and rebuilds** the target schema; the name must end in `_test`;
- refuses any other name and refuses a run without `--confirm=REBUILD`;
- defaults to `ecowealth_sneat_tool_a_test`; another disposable schema can be passed with
  `--db=name_test`;
- uses the project's normal database configuration, so it needs no extra credentials;
- calls the real `UnilevelService::onOrderPaid()` hook, so the repeat-purchase credit exists before the
  button is pressed.

Expected output (abridged):

```text
Scratch schema rebuilt: ecowealth_sneat_tool_a_test
Finished open month:    2026-11 (current month 2026-12)
Admin:                  admin / Admin@123
Members:                mc_sup, mc_lead, mc_buyer — password Demo@1234
Product / order:        MCDOC-01 / MCDOC-0001, paid 2026-11-20 12:00:00

Before the button:
  Repeat-purchase credit (already in the wallets):
    mc_lead  level 1  10% of 1000.00 = ₱100.00
    mc_sup   level 2   5% of 1000.00 =  ₱50.00
    order unilevel_total = ₱150.00 · two credited awards · two unilevel ledger rows
  Royalty: not evaluated yet; one Supervisor award of ₱30.00 is expected at the close.
```

The month follows the calendar: for a run in a later month, the helper uses that month's previous month.

---

## 4. Step 2 — Run the app against the scratch schema

The Laragon URL (`http://localhost/ecowealth/system`) uses `ecowealth_sneat`, not the scratch schema. Start a
separate server with the environment variable `ECO_DB_NAME` pointing at the scratch schema.

**PowerShell:**

```powershell
cd C:\laragon\www\ecowealth
$env:ECO_DB_NAME = 'ecowealth_sneat_tool_a_test'
php -S 127.0.0.1:8099 -t system/public system/public/router.php
```

**Git Bash:**

```bash
cd /c/laragon/www/ecowealth
ECO_DB_NAME=ecowealth_sneat_tool_a_test php -S 127.0.0.1:8099 -t system/public system/public/router.php
```

Keep that terminal open. Open **http://127.0.0.1:8099/login** and sign in as `admin` / `Admin@123`. Stop the
server with `Ctrl+C` when the test is finished.

The app's own `system/public/router.php` maps `/login`, `/register`, `/logout` and every other path exactly
as Apache does. Logs and locks still go to `system/storage/` unless the server is started with a different
`STORAGE_PATH` (step 3 shows how to clear or isolate them).

---

## 5. Step 3 — Check the card before you press

1. Go to **Admin → Settings**.
2. Open the **Commissions** tab group and find the **Month close** card. It sits after the Royalty bonus card
   and before Team Harvest. Direct link:
   `http://127.0.0.1:8099/admin/settings#settings-month-close`.
3. Confirm the two read-only badges:
   - **Stream:** `On — may earn`
   - **Payouts:** `On — may pay`
4. Look at both **Last run** lines. In a fresh scratch schema with no log file for this month they say
   `No run recorded this month.` But the fixture rebuilds only the database; it does not clear logs. The
   card reads the last line of the current month's log files in `system/storage/logs/`:
   `unilevel_month_close-YYYY-MM.log` and `royalty_month_close-YYYY-MM.log`, where `YYYY-MM` is the month
   **you run the test**, not the finished month. If those files already hold lines from an earlier run on
   this machine (for example `[INFO ] dry-run trigger=http ...`), the card shows those old dry-run lines
   instead. That is normal. It does not mean the scratch schema has a close.

   **To clear the shared logs:** delete or move aside the two current-month log files before you open the
   card, from the repository root:

   **Git Bash:**

   ```bash
   rm -f system/storage/logs/unilevel_month_close-$(date +%Y-%m).log \
         system/storage/logs/royalty_month_close-$(date +%Y-%m).log
   ```

   **PowerShell:**

   ```powershell
   $ym = Get-Date -Format 'yyyy-MM'
   Remove-Item -ErrorAction SilentlyContinue `
     "system/storage/logs/unilevel_month_close-$ym.log", `
     "system/storage/logs/royalty_month_close-$ym.log"
   ```

   This removes only the log files. Do not remove `system/storage/locks/` or its lock files. No database
   rows change.

   **To isolate the test instead:** give the test server its own `STORAGE_PATH`, so it reads and writes
   logs and locks in a scratch folder and never sees the shared logs. `system/app/config.php` keeps a
   `STORAGE_PATH` constant that is already defined, so start the server with a small prepend file that
   defines it:

   **Git Bash:**

   ```bash
   printf '%s\n' '<?php' \
     "define('STORAGE_PATH', sys_get_temp_dir() . '/ecowealth-mc-storage');" \
     > /tmp/ecowealth-mc-storage.php
   ECO_DB_NAME=ecowealth_sneat_tool_a_test \
     php -d auto_prepend_file="$(cygpath -m /tmp/ecowealth-mc-storage.php)" \
         -S 127.0.0.1:8099 -t system/public system/public/router.php
   ```

   **PowerShell:**

   ```powershell
   '<?php define("STORAGE_PATH", sys_get_temp_dir() . "/ecowealth-mc-storage");' |
     Set-Content -Encoding ascii "$env:TEMP\ecowealth-mc-storage.php"
   $env:ECO_DB_NAME = 'ecowealth_sneat_tool_a_test'
   php -d auto_prepend_file="$env:TEMP\ecowealth-mc-storage.php" `
     -S 127.0.0.1:8099 -t system/public system/public/router.php
   ```

   The scratch folder is created on first write. With this server both **Last run** lines say
   `No run recorded this month.` until you press the button. After the test, delete
   `/tmp/ecowealth-mc-storage` (Git Bash) or `$env:TEMP\ecowealth-mc-storage` (PowerShell), and delete
   the prepend file. The flag applies only to that server; other terminals and CLI commands still use
   `system/storage/`.

Optional pre-button check: sign in as `mc_lead` / `Demo@1234` in a second browser session (or use the SQL in
section 8.1). Its wallet already shows **₱100.00** from the repeat-purchase bonus. `mc_sup` shows **₱50.00**.
There is no Royalty row yet.

---

## 6. Step 4 — Press Run month close once

Press **Run month close** exactly once.

The page returns with a green flash:

```text
Month close finished: 1 unilevel month(s) and 1 Royalty month(s) closed, ₱30.00 paid to 1 Royalty award(s).
```

The **Last run** lines on the card now show the last log line of each job (the durations vary):

```text
trigger=admin closed=1 period=2026-11 members=5 qualified=1 award_total=150.00 duration=42ms
trigger=admin closed=1 periods=2026-11 paid=1 amount=30.00 paused=0 duration=430ms
```

The first line is the unilevel close. The second is the Royalty close. The file name of the log uses the
month **you pressed the button** (for example `unilevel_month_close-2026-12.log`), not the closed month.

---

## 7. Step 5 — Press it a second time

Press **Run month close** once more. The flash is now blue:

```text
Nothing was open: every finished month is already closed. Nothing was changed.
```

What must **not** change:

- no new row in `unilevel_periods`, `unilevel_activity`, `royalty_periods`, `royalty_awards`;
- no new row in `ewallet_ledger` for `unilevel` or `royalty`;
- no wallet balance change;
- both log files add an `[INFO ] trigger=admin closed=0 ...` line;
- one more `month_close.run` audit row is written with `ok: true` and all counts zero.

---

## 8. What to check

Use the scratch schema for every query:

```bash
# Git Bash
ECO_DB_NAME=ecowealth_sneat_tool_a_test php -r 'require "system/app/bootstrap.php"; /* queries below */'
```

Or run the SQL in phpMyAdmin / the MySQL client with `ecowealth_sneat_tool_a_test` selected. Examples below
use `2026-11`; replace it with the helper's finished month if you run this later.

### 8.1 Repeat-purchase credit

**This credit is real-time. The button does not create it.** Check it after the fixture runs and again after
the button to confirm nothing was paid twice.

```sql
SELECT id, order_id, order_item_id, buyer_id, user_id, level, base_amount, base_source,
       rate_pct, amount, hold_days, status, ledger_id, credited_at, paid_at
  FROM unilevel_awards
 ORDER BY id;
```

Expected: **two** rows, both `status = credited`, both `hold_days = 0`:

| id | user | level | base_amount | rate_pct | amount | status | ledger_id | paid_at |
|---|---|---|---|---|---|---|---|---|
| 1 | `mc_sup` (3) | 2 | 1000.00 | 5.000 | **50.00** | credited | 1 | `2026-11-20 12:00:00` |
| 2 | `mc_lead` (4) | 1 | 1000.00 | 10.000 | **100.00** | credited | 2 | `2026-11-20 12:00:00` |

```sql
SELECT id, user_id, type, amount, balance_after, withdrawable_after,
       ref_type, ref_id, note, created_at
  FROM ewallet_ledger
 WHERE ref_type = 'unilevel'
 ORDER BY id;
```

Expected: two `credit` rows. `ref_id` is the award id. Notes:

- `mc_sup`, ₱50.00: `Repeat-purchase bonus — Month close test product (level 2) — order MCDOC-0001`
- `mc_lead`, ₱100.00: `Repeat-purchase bonus — Month close test product (level 1) — order MCDOC-0001`

The unique key `(user_id, ref_type, ref_id, type)` on `ewallet_ledger` stops a second credit for the same
award.

```sql
SELECT order_no, status, paid_at, unilevel_processed_at, unilevel_total
  FROM shop_orders
 WHERE order_no = 'MCDOC-0001';
```

Expected: `status = paid`, `paid_at = 2026-11-20 12:00:00`, `unilevel_processed_at` is set, and
`unilevel_total = 150.00`.

**What the button added for the repeat-purchase stream:**

```sql
SELECT period, closed_at, closed_by, threshold, members_total, qualified_count, award_total
  FROM unilevel_periods
 WHERE period = '2026-11';

SELECT period, user_id, personal_purchases, qualified
  FROM unilevel_activity
 WHERE period = '2026-11'
 ORDER BY user_id;
```

Expected `unilevel_periods` row:

| Column | Value |
|---|---|
| `period` | `2026-11` |
| `closed_by` | `1` (`admin`) |
| `threshold` | `500.50` |
| `members_total` | `5` — every account gets a row: 2 staff + 3 members |
| `qualified_count` | `1` — only `mc_buyer` |
| `award_total` | `150.00` — the month's earned repeat-purchase money (both credited awards) |

Expected `unilevel_activity`:

| User | `personal_purchases` | `qualified` |
|---|---|---|
| admin (1), superadmin (2), `mc_sup` (3), `mc_lead` (4) | 0.00 | 0 |
| `mc_buyer` (5) | **1000.00** | **1** |

Member screens to check:

- Sign in as `mc_sup` → **E-wallet**: shows the ₱50.00 repeat-purchase credit. After the close it also shows
  the ₱30.00 Royalty credit (section 8.2).
- **Earnings → Repeat-purchase** for `mc_sup` shows *Month close test product · Level 2 · order
  MCDOC-0001 · ₱50.00*, status **Credited**. `mc_lead` shows Level 1 · ₱100.00.

> The fixture backdates the order to the finished month and runs the real payment hook today. So
> `credited_at` and the wallet entry date show the day you ran the fixture, while `paid_at` and the close's
> month are the finished month. That is expected for this dev fixture; the close reads `paid_at`.

### 8.2 Royalty payout

This payout **is** created by the button.

```sql
SELECT period, status, enabled, evaluated_at, evaluated_by, paid_at, paid_by, as_of,
       members_count, leaders_count, supervisors_count, managers_count, directors_count,
       award_count, paid_count, skipped_count, award_total, paid_total, note
  FROM royalty_periods
 WHERE period = '2026-11';
```

Expected period header:

| Column | Value |
|---|---|
| `status` | `paid` |
| `enabled` | `1` |
| `evaluated_by`, `paid_by` | `1` (admin) |
| `as_of` | `2026-12-01 00:00:00` (month end cutoff) |
| `members_count` / `leaders_count` / `supervisors_count` | `3` / `1` / `1` |
| `managers_count` / `directors_count` | `0` / `0` |
| `award_count` / `paid_count` / `skipped_count` | `1` / `1` / `0` |
| `award_total` / `paid_total` | `30.00` / `30.00` |
| `note` | `NULL` |

(Only `role = member` accounts count in the Royalty rank counts: the admin and superadmin are excluded.)

```sql
SELECT id, period, user_id, rank_level, directs, downline_rank_count, team_size,
       group_volume, personal_volume, quota, group_pct, personal_pct,
       amount, status, reason, ledger_id, credited_at
  FROM royalty_awards
 WHERE period = '2026-11';
```

Expected: **one** row for `mc_sup` (user 3):

| Column | Value |
|---|---|
| `rank_level` | `2` (Supervisor) |
| `directs` / `downline_rank_count` / `team_size` | `1` / `1` / `2` |
| `group_volume` | `1000.00` |
| `personal_volume` | `0.00` |
| `quota` | `500.00` |
| `group_pct` / `personal_pct` | `3.000` / `5.000` |
| `amount` | **30.00** = 3% × 1000.00 + 5% × 0.00 |
| `status` | `paid` |
| `reason` | `NULL` |
| `ledger_id` | set (for example `3`) |
| `credited_at` | set |

```sql
SELECT id, user_id, type, amount, balance_after, withdrawable_after,
       ref_type, ref_id, note, created_at
  FROM ewallet_ledger
 WHERE ref_type = 'royalty'
 ORDER BY id;
```

Expected: one `credit` row:

| Column | Value |
|---|---|
| `user_id` | `mc_sup` (3) |
| `amount` | `30.00` |
| `withdrawable_after` | `80.00` (₱50.00 repeat-purchase + ₱30.00 Royalty) |
| `ref_type` / `ref_id` | `royalty` / `royalty_awards.id` |
| `note` | `Royalty bonus — 2026-11 — Supervisor` |

Member screens:

- Sign in as `mc_sup` / `Demo@1234`.
- **E-wallet**: **Total balance** ₱80.00, **Withdrawable** ₱80.00. Statement rows include
  `Royalty bonus — 2026-11 — Supervisor` ₱30.00 and
  `Repeat-purchase bonus — Month close test product (level 2) — order MCDOC-0001` ₱50.00.
- **Earnings → Royalty**: November 2026 shows **Paid ₱30.00**, rank **Supervisor**.

Admin screens:

- **Admin → Commissions → Royalty** (`/admin/commissions?ledger=royalty`), Period = the finished month:
  status **Paid**, one row for `mc_sup` (Supervisor) with group sales ₱1,000.00, personal ₱0.00, quota
  ₱500.00, rates 3.000 / 5.000, amount ₱30.00, and a paid ledger link. The operations card says
  **Up to date**.

### 8.3 Audit row and logs

The controller writes one `month_close.run` row per press.

```sql
SELECT id, actor_id, actor_role, action, subject_type, subject_id, meta_json, ip, created_at
  FROM audit_log
 WHERE action = 'month_close.run'
 ORDER BY id DESC;
```

The first press row (before the second press) must look like this (durations vary):

```json
{
  "ok": true,
  "skipped": null,
  "trigger": "web",
  "duration_ms": 574,
  "royalty_paid": 1,
  "royalty_amount": 30,
  "royalty_closed": 1,
  "royalty_periods": ["2026-11"],
  "unilevel_closed": 1,
  "unilevel_periods": ["2026-11"]
}
```

Other columns: `actor_id = 1`, `actor_role = admin`, `subject_type = settings`, `subject_id = NULL`,
`ip = 127.0.0.1`. The JSON column may show the keys in a different order; match by key name, not order.
`royalty_amount` is a JSON number (`30`), not a string.

The second press writes a second `month_close.run` row with `ok: true`, `skipped: null`,
`trigger: web`, `royalty_paid: 0`, `royalty_amount: 0`, `royalty_closed: 0`, `royalty_periods: []`,
`unilevel_closed: 0`, `unilevel_periods: []`.

A failed press writes `ok: false`, `trigger: web` and an `error` string (up to 500 characters); the page
shows the danger flash *The month close failed. The month it stopped on stays open; see the job log and
press the button again.*

**On the audit screen:** go to **Admin → Audit** and choose Action `month_close.run`. The row shows actor
`@admin` with the `admin` badge, action `month_close.run`, subject `settings`. The **Details** column shows
a short summary built from the payload:

- a full close: `OK · Closed 2026-11 (unilevel) · 2026-11 (Royalty) · Royalty paid ₱30.00 (1 award)`;
- a second press: `OK · No month closed · Royalty paid ₱0.00 (0 awards)`;
- a failed press: `Failed — <the error>`;
- an older row with no `ok` key is treated as OK.

The full payload is still stored unchanged in `meta_json`.

The two jobs also write their own audit rows on a close:

- `royalty.period.evaluate` — the evaluated period and ladder snapshot;
- `royalty.period.pay` — one or more payment batch rows (a final row has `final: true`).

Both carry `actor_id = 1`; their `actor_role` is `NULL` in the current code. They are the engines' own trail,
not a replacement for `month_close.run`.

**Job log files:**

```text
system/storage/logs/unilevel_month_close-YYYY-MM.log
system/storage/logs/royalty_month_close-YYYY-MM.log
```

`YYYY-MM` is the calendar month of the **press**, not the closed period. Example lines from the recorded run
(pressed on 2026-12-15 for `2026-11`):

```text
unilevel_month_close-2026-12.log
[2026-12-15 14:30:01 +08:00] [OK   ] trigger=admin closed=1 period=2026-11 members=5 qualified=1 award_total=150.00 duration=42ms

royalty_month_close-2026-12.log
[2026-12-15 14:30:02 +08:00] [OK   ] trigger=admin closed=1 periods=2026-11 paid=1 amount=30.00 paused=0 duration=430ms
```

The second press adds:

```text
[INFO ] trigger=admin closed=0 period=- members=0 qualified=0 award_total=0.00 duration=9ms
[INFO ] trigger=admin closed=0 periods=- paid=0 amount=0.00 paused=0 duration=23ms
```

Scheduled runs write `trigger=cli` or `trigger=http`; `trigger=admin` is how the log answers "who closed this
month?" for the button.

### 8.4 Final health checks

With the scratch schema selected:

```bash
ECO_DB_NAME=ecowealth_sneat_tool_a_test php system/bin/wallet_reconcile.php --json
ECO_DB_NAME=ecowealth_sneat_tool_a_test php system/bin/royalty_month_close.php --doctor
ECO_DB_NAME=ecowealth_sneat_tool_a_test php system/bin/unilevel_month_close.php --doctor
```

Expected:

- `wallet_reconcile.php --json`: `"ok": true`, `"mismatches": []`, `"violations": []`,
  `"unilevel"` shows 2 credited rows and credited total `150`,
  `"royalty"` shows 1 paid period, 1 paid row, paid total `30`, no mismatches.
- Both doctors exit 0. Royalty doctor: `last final 2026-11 — Paid`, `pending none`, `wallet Royalty
  reconcile clean · 1 paid row(s) · ₱30.00`, `The doctor is green.` Unilevel doctor: `last closed 2026-11`,
  `pending none`.

On PowerShell, prefix each command in the same terminal with `$env:ECO_DB_NAME = 'ecowealth_sneat_tool_a_test'`
first, or run `$env:ECO_DB_NAME = 'ecowealth_sneat_tool_a_test'; php system/bin/...`.

---

## 9. Clean-up

1. Stop the temporary server with `Ctrl+C`.
2. Close that terminal, or remove `ECO_DB_NAME` so a later command does not use the scratch schema by
   accident.
3. Leave `ecowealth_sneat_tool_a_test` for the next run, or drop it in phpMyAdmin/MySQL. Re-running the
   helper rebuilds it.
4. Never drop or edit a month header in `ecowealth_sneat`. A closed month is final.

---

## 10. Troubleshooting

| What you see | Likely cause | What to do |
|---|---|---|
| First press says `Nothing was open` | You pressed on `ecowealth_sneat` (its finished months are already closed), or the fixture month was already closed | Check the URL/DB; use `http://127.0.0.1:8099` and verify `ECO_DB_NAME=ecowealth_sneat_tool_a_test`; rerun the helper |
| Flash says `Another month close is already running...` | A lock is held by another close | Wait, then press again; nothing changed |
| Royalty month is `skipped` | `royalty_enabled` was off at evaluation | Turn the stream on in the Royalty bonus card, rebuild the fixture, press again |
| Royalty period stays `evaluated` with no payout | `royalty_pay_enabled` is off, or the batch limit was reached | Check the **Payouts** badge; turn payouts on and press again, or press again to resume batches |
| No `royalty_awards` row | No member reached a paying rank, or the quota was not met | Check `royalty_leader_directs` / `royalty_supervisor_leaders` and the Supervisors' volume; in this fixture `mc_sup` must be a Supervisor and `mc_buyer`'s ₱1,000 must be royalty-enabled |
| Repeat-purchase ledger row missing | The line's saved `unilevel_enabled` is 0, the payment hook was not run, or the upline was not eligible | Rebuild with the helper; check `unilevel_awards.status` and its `reason` |
| No new repeat-purchase credit after the button | Expected: repeat-purchase credits at payment, not at the close | Check the ledger before the press; do not wait for the button for a new credit |
| `wallet_reconcile` shows a mismatch | Wrong schema, stale fixture, or a failed partial write | Run it with `ECO_DB_NAME` set to the scratch schema; rebuild the fixture and repeat |

---

## 11. Recorded run

Recorded on **2026-12-15** on the scratch schema `ecowealth_sneat_tool_a_test`, finished month `2026-11`.
The fixture was built with the helper, the app was served with the built-in server on `127.0.0.1:8099`, and
the button was pressed through `POST /admin/settings/month-close` with the session CSRF token.

| Check | Observed |
|---|---|
| First flash | `Month close finished: 1 unilevel month(s) and 1 Royalty month(s) closed, ₱30.00 paid to 1 Royalty award(s).` |
| Second flash | `Nothing was open: every finished month is already closed. Nothing was changed.` |
| Unilevel period | `2026-11`, closed_by 1, threshold 500.50, members 5, qualified 1, award_total 150.00 |
| Unilevel awards (before the button) | level 1 to `mc_lead` ₱100.00; level 2 to `mc_sup` ₱50.00; both credited, hold 0, ledger ids 2 and 1 |
| Royalty period | `2026-11`, paid, enabled 1, as_of `2026-12-01 00:00:00`, award_count 1, paid_count 1, award_total 30.00, paid_total 30.00 |
| Royalty award | `mc_sup`, rank 2 Supervisor, GS 1000.00, PS 0.00, quota 500.00, rates 3.000 / 5.000, amount 30.00, paid, ledger id 3 |
| Wallets after the button | `mc_sup` 80.00, `mc_lead` 100.00, `mc_buyer` 0.00 |
| Royalty ledger note | `Royalty bonus — 2026-11 — Supervisor` |
| First `month_close.run` meta | `ok: true`, `trigger: web`, unilevel closed 1 (`2026-11`), royalty closed 1 (`2026-11`), `royalty_paid: 1`, `royalty_amount: 30` |
| Second `month_close.run` meta | `ok: true`, all counts 0, both period lists empty |
| Audit page | Row shown for `month_close.run`; Details column showed `OK · Closed 2026-11 (unilevel) · 2026-11 (Royalty) · Royalty paid ₱30.00 (1 award)` |
| Log lines | `trigger=admin closed=1 period=2026-11 members=5 qualified=1 award_total=150.00 ...` and `trigger=admin closed=1 periods=2026-11 paid=1 amount=30.00 paused=0 ...` |
| `wallet_reconcile` | `ok: true`, 0 mismatches, 0 violations; unilevel 150 credited, royalty 30 paid |
| Doctors | Royalty doctor green, last final `2026-11`; unilevel doctor last closed `2026-11` |
