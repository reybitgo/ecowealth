# Phase 26 — a beginner's manual QA run (General Harvest)

**Who this is for:** someone who did **not** write Phase 26 and has never used EcoWealth.
**What it proves:** the 26H acceptance gate — the 24 checks in
[`phase-26-general-harvest.md`](phase-26-general-harvest.md), with the three screen checks run on
`ecowealth_sneat_qa26` and the automated groups on the harness's own throwaway schema.
**Time needed:** about 90 minutes.
**You will not:** change code, touch `ecowealth_sneat`, or perform the live cutover.

> **Why a second guide?** The phase pack assumes you know the app, the CLI and the test harness. This
> one assumes you know none of them. It uses the same 24 check ids, so your results drop straight
> into the official sign-off.

---

## 0. Ground rules — read before you type anything

- Work **only** on `ecowealth_sneat_qa26`. It is a throwaway schema, not the development copy.
- Never type `ecowealth_sneat` on its own in a drop or reset command. **Copy and paste** the
  commands; do not retype the database name.
- Never delete a member. If a screen offers a Delete action, that is a **finding**, not a step.
- Do not fix code, tests or data. Write down what you saw and hand it to the lead.
- Run one command at a time. Do not run test groups in parallel: they recreate the same test schema.
- Use a **private/incognito** browser window. The development copy shares the same `localhost`
  cookie, and a stale session is confusing.
- If a step does not match the screen, **stop** and record the exact step and message. Do not improvise.

**Words used below**

| Word | Means |
|---|---|
| schema | a MySQL database |
| seed | fill a database with sample data |
| the queue | the Harvest waiting list; a member's place in it is a position |
| armed | a go-live baseline (`N₀`) has been recorded |
| unarmed | no baseline; the board cannot pay |
| the gate | a paid member plus **3 paid direct members** |
| direct | a member whose sponsor is the member above them |

---

## 1. What you need

- A Windows PC with **Laragon** installed and running (Apache and MySQL green).
- The project at `C:\laragon\www\ecowealth`.
- Chrome or Edge.
- **Laragon → Terminal** (it puts PHP and MySQL on `PATH`). If you prefer Git Bash, the database
  and test commands show the POSIX form where it differs; use `cp`, `rm`, `mkdir -p` and `grep` for
  the file steps.
- A text editor (Notepad is fine) for your notes.

Open the terminal and check the tools:

```powershell
cd C:\laragon\www\ecowealth\system
php -v
mysql --version
```

If either command says "not recognized", see [Troubleshooting](#11-troubleshooting). Do not continue
until both answer. Keep the output; you will save it as `00-environment.txt` in the evidence folder
you create below.

Record the build you are testing:

```powershell
git rev-parse --short HEAD
git status --short
```

Expect `42ec994` (or a later commit your lead names). The QA guide itself and the QA `README.md`
appear as new/modified documentation — that is expected. Stop and ask the lead only if a file under
`system/` (application source, tests or config) is modified.

Make the evidence folder (replace the date with today's):

```powershell
New-Item -ItemType Directory -Force ..\docs\qa\evidence\phase-26\run-20261204-qa26
```

Every file you create below goes in that folder. The examples use `run-20261204-qa26`; replace
`20261204` with today's date (`yyyyMMdd`) in every path you copy.

---

## 2. Create the scratch database

### 2.1 Create an empty schema

Before pressing Enter, check the command: it must contain **`qa26` twice**.

```powershell
mysql -u root -e "DROP DATABASE IF EXISTS ecowealth_sneat_qa26; CREATE DATABASE ecowealth_sneat_qa26 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

- `DROP` is safe **only** because the name is `ecowealth_sneat_qa26`. If the name in your command
  is not exactly that, clear the line and paste it again.
- If MySQL asks for the root password, type the Laragon MySQL root password.

### 2.2 Let the application's database user use it

The app connects as the `ecowealth` user, and MySQL grants are per schema. Without this step the
import succeeds but the web app shows "Access denied".

```powershell
mysql -u root -e "GRANT ALL PRIVILEGES ON ecowealth_sneat_qa26.* TO 'ecowealth'@'127.0.0.1'; FLUSH PRIVILEGES;"
```

### 2.3 Import the current bundle

The SQL bundle is the documented "Path A" install. It seeds the 42 tables, the 92 settings, the two
staff accounts and the catalogue.

**PowerShell** (`cmd /c` is needed because PowerShell does not support `<` redirection):

```powershell
cmd /c "mysql -u root ecowealth_sneat_qa26 < database\install.sql"
```

**Git Bash:**

```bash
mysql -u root ecowealth_sneat_qa26 < database/install.sql
```

The import prints nothing when it works; the exit code must be `0`.

> **Do not use `php bin\db_install.php` for this run.** The development tree already has
> `storage/install.lock`, and the guided installer refuses **every** target while that file exists.
> The SQL import is the documented alternative and leaves the development lock alone. Do not delete
> or rename the lock.

### 2.4 Confirm what the bundle contains

```powershell
mysql -u root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='ecowealth_sneat_qa26';"
```

Expect **42**.

```powershell
mysql -u root -N -e "SELECT COUNT(*) FROM ecowealth_sneat_qa26.settings;"
```

Expect **92**.

```powershell
mysql -u root -N -e "SELECT baseline_n, armed_at, settled_n FROM ecowealth_sneat_qa26.general_harvest_board;"
```

Expect `NULL  NULL  0`, or an empty result — both mean **unarmed**.

```powershell
mysql -u root -N -e "SELECT value FROM ecowealth_sneat_qa26.settings WHERE key_name='general_harvest_enabled';"
```

Expect **0**.

Copy all four results into `01-qa26-install.txt`.

> **Note for QA26-12.** The bundle was imported by hand, so this schema is deliberately **unarmed**.
> QA26-12 ("a fresh install is armed at `N₀ = 0` and switched off") is proved by the
> `GeneralHarvestLaunch` group, not by this screen. Do not sign QA26-12 from this schema.

---

## 3. Add the demo people and return the board to unarmed

The demo tree gives you exactly the state the screen checks need:

```
admin (company root)
  └── juan     paid Package A
        └── maria    paid Package A   ← two paid directs (peter, sarah) + one pending (david)
              ├── peter   paid Package A
              ├── sarah   paid Package A
              └── david   pending, no package
```

Maria is one paid direct short of the gate — perfect for QA26-22. Activating david later gives her
the third paid direct and puts her in the queue for QA26-23. The demo tree also writes the four paid
members' approved **activation** rows: juan, maria, peter and sarah count as buyers. A registered
account alone does not, so david's code is what tips maria over the line.

Run the reset **against qa26**. The reset keeps the settings and the ladder, clears the board to
unarmed, deletes the business rows, then seeds the demo tree.

**PowerShell** (one line; the `Remove-Item` always runs):

```powershell
$env:ECO_DB_NAME='ecowealth_sneat_qa26'; php bin\db_reset.php --force --confirm=ecowealth_sneat_qa26 --demo; Remove-Item Env:ECO_DB_NAME
```

**Git Bash:**

```bash
ECO_DB_NAME=ecowealth_sneat_qa26 php bin/db_reset.php --force --confirm=ecowealth_sneat_qa26 --demo
```

- Check both database names are `ecowealth_sneat_qa26`.
- Expect exit code `0` and a verification report with no failed checks.
- If it refuses, read the first error and stop. Do not add flags.

> **Never leave `ECO_DB_NAME` set.** The test runner reads it, and if it is left pointing at qa26 the
> test groups would recreate the wrong schema. The one-line form clears it. Check with
> `echo $env:ECO_DB_NAME` (PowerShell) or `echo $ECO_DB_NAME` (Git Bash): it must be empty before
> Part 7.

Confirm the demo and the unarmed board:

```powershell
mysql -u root -N -e "SELECT username, member_status, package_id FROM ecowealth_sneat_qa26.users WHERE role='member' ORDER BY id;"
```

Expect five rows: `juan`, `maria`, `peter` and `sarah` active with a package id; `david` pending with
`NULL`.

Confirm the four paid members have their purchase records (the gate reads these, not the package
column alone):

```powershell
mysql -u root -N -e "SELECT u.username FROM ecowealth_sneat_qa26.activations a JOIN ecowealth_sneat_qa26.users u ON u.id = a.user_id WHERE a.status = 'approved' ORDER BY u.username;"
```

Expect `juan`, `maria`, `peter`, `sarah` (david has none yet).

```powershell
mysql -u root -N -e "SELECT baseline_n, armed_at, settled_n, ladder_hash FROM ecowealth_sneat_qa26.general_harvest_board;"
```

Expect `NULL  NULL  0  NULL` — **unarmed**.

```powershell
mysql -u root -N -e "SELECT COUNT(*) FROM ecowealth_sneat_qa26.harvest_queue;"
```

Expect **0**.

Save the output as `02-demo-reset.txt`.

### 3.1 Dry-run the launch (writes nothing)

```powershell
$env:ECO_DB_NAME='ecowealth_sneat_qa26'; php bin\general_harvest_launch.php --dry-run; Remove-Item Env:ECO_DB_NAME
```

Expect exit `0`; the summary should say `N0 = 0`, `0` baseline rows, excluded `₱0.00`, and the
switch off. Save as `03-launch-dry-run.txt`.

Do **not** run the real launch. QA26-13's real launch is proved by the test group; this dry run is
the safe local evidence.

### 3.2 Reconcile the wallets (writes nothing)

```powershell
$env:ECO_DB_NAME='ecowealth_sneat_qa26'; php bin\wallet_reconcile.php; Remove-Item Env:ECO_DB_NAME
```

Expect exit `0`. Save as `04-wallet-reconcile.txt`.

If it exits non-zero, record the exact output — that is a finding, not something to fix.

### 3.3 Seed the queue (required for QA26-23)

A reset deliberately leaves the activation hook **inert**: `team_harvest_ledger_since` is empty, so
`HarvestQueue::qualifyOne()` writes nothing even when a member qualifies. Seed the queue once, after
the reset and before the screen checks. This is safe: it records the baseline and touches no money.

**PowerShell** (one line; the `Remove-Item` always runs):

```powershell
$env:ECO_DB_NAME='ecowealth_sneat_qa26'; php bin\harvest_queue_seed.php; Remove-Item Env:ECO_DB_NAME
```

**Git Bash:**

```bash
ECO_DB_NAME=ecowealth_sneat_qa26 php bin/harvest_queue_seed.php
```

Expect exit `0`; `members: 0` (nobody holds the gate yet), `inserted: 0`, a `baseline:` timestamp,
both streams off, and the last line **The activation hook is now live (team_harvest_ledger_since is
set).** Save as `04a-queue-seed.txt`.

Do **not** skip this step: without it, david's activation queues nobody and QA26-23 cannot pass. Do
not run the real launch instead.

---

## 4. Point the browser at the scratch schema

The application normally reads `DB_NAME` from `app/config.php`, which defaults to
`ecowealth_sneat`. You will override it **temporarily** for this run.

1. Back up the local config:

   ```powershell
   Copy-Item app\config.local.php app\config.local.php.qa-backup
   ```

2. Open `app\config.local.php` in a text editor and add this line at the end (if your file ends
   with a closing `?>`, put the line just before it):

   ```php
   defined('DB_NAME') || define('DB_NAME', 'ecowealth_sneat_qa26');
   ```

3. Save the file. It is git-ignored; never commit it.

4. Open a **private/incognito** window at:

   ```
   http://localhost/ecowealth/system/login
   ```

5. Sign in as `superadmin` / `Super@123` — the bundle's published QA defaults.

6. Open **Members**. Expect exactly the five demo names: `juan`, `maria`, `peter`, `sarah`, `david`.
   If you see a different list, the app is still reading the development database: stop and fix the
   `DB_NAME` line (restart Laragon once, then re-check). The app must be reading qa26 before you
   continue.

> The app is now pointed at the scratch schema. Do not change any setting except the ones this test
> tells you to look at. **Do not press Save on the General Harvest card.**

---

## 5. The three screen checks

These are the checks the automated pass could not do. A screen check is not a pass until you have
looked at the screen and saved a screenshot.

### QA26-21 — the admin card on an unarmed board

1. Sign in as `superadmin`.
2. Open:

   ```
   http://localhost/ecowealth/system/admin/settings#settings-commissions-general-harvest
   ```

   (Menu: **Settings** → scroll to **Commissions** → **General Harvest bonus**.)

3. Without saving anything, verify and write down:
   - The status strip title is exactly **Not armed — no baseline has been recorded.**
   - The strip says **Enable the stream** launches the board; the **Harvest go-live** card is the
     manual cut/repair path; the one-time `bin/general_harvest_arm.php` job is for repairs on an
     unarmed board.
   - The switch help says turning it on records `N₀ = 0`, excludes `₱0.00`, has `0` baseline rows,
     and the queue is **clean**.
   - Under **Direct members needed to qualify**, the hint says a member enters only when they and at
     least that many direct members have **paid for a package** — *a registered account does not
     count*.
   - The **Harvest go-live** card says a **fresh install** is the repair path; **after a reset** it
     is the required manual cut.

4. Screenshot the card. If it is taller than the screen, take two:
   `QA26-21a-admin-card.png` and `QA26-21b-go-live-card.png`.

5. **Do not flip the switch.** If you do, record it, run the demo reset in Part 3 again, and restart
   this check from step 1.

| QA26-21 | ☑ Pass ☐ Fail ☐ Blocked |
|---|---|

### QA26-22 — the member card for a paid member below the gate

1. Sign out of superadmin.
2. Sign in as `maria` / `Demo@1234`.
3. Open `http://localhost/ecowealth/system/dashboard`.
4. Find the **General Harvest bonus** card and confirm:
   - the badge is **Not queued yet**;
   - the bold sentence is **You are paid for blocks only while you and 3 direct members have a
     package.**
   - the next sentence is **A registered account does not count: each direct member must have paid
     for a package.**
   - the helper says the position appears when she and 3 direct members hold a paid package, and that
     nothing is owed before it does;
   - there is **no** position badge, **no** peso amount, **no** date and **no** promise.
5. Screenshot: `QA26-22-member-below-gate.png`.

Why maria: she has peter and sarah paid, and david still pending — **two** paid directs, one short.
Do not activate david before this screenshot.

| QA26-22 | ☑ Pass ☐ Fail ☐ Blocked |
|---|---|

### QA26-23 — "suspended, never deleted" for a queued member

1. Activate david with the demo code. This is maria's third paid direct, so maria qualifies and is
   queued:
   - Sign out maria. Sign in as `david` / `Demo@1234`.
   - Open `http://localhost/ecowealth/system/membership`.
   - Under **Registration code**, enter `DEMO-PKGA-2A7K` and press **Activate with code**.
   - Expect a success message; david becomes active with Package A.

2. Prove maria qualified (do not insert anything by hand):

   ```powershell
   mysql -u root -N -e "SELECT u.username, q.id, q.qualified_at, q.source FROM ecowealth_sneat_qa26.harvest_queue q JOIN ecowealth_sneat_qa26.users u ON u.id = q.user_id ORDER BY q.id;"
   ```

   Expect one row for `maria`, with `source = activation`. If there is no row, first check that
   Part 3.3 ran (its last line says the activation hook is live). If it did, record QA26-23 as
   **Blocked** with the exact output and tell the lead; do not insert a queue row.

3. Sign out david. Sign in as `admin` / `Admin@123`.

4. Open **Members**, search `maria`, and click her row (`/admin/members/{id}`).

5. Confirm:
   - the identity bar says **Members are suspended, never deleted: a Harvest position is permanent,
     and the database refuses to delete an account while it holds one (DOC-01).**
   - the account action is **Suspend member** (she is active);
   - there is **no Delete** button, link or menu item on the page or in the member list.

6. Screenshot: `QA26-23-suspend-never-delete.png`.

Do **not** actually suspend her.

| QA26-23 | ☑ Pass ☐ Fail ☐ Blocked |
|---|---|

---

## 6. The automated groups — the other 21 checks

> **Stop — restore the app config first.** The test harness reads `DB_NAME`. While the qa26 override
> is in `app/config.local.php`, the harness would target **qa26** and recreate it, wiping the demo
> state you just checked. Close the private browser window, then run these two commands and check the
> third prints nothing:
>
> ```powershell
> Copy-Item app\config.local.php.qa-backup app\config.local.php -Force
> Select-String -Path app\config.local.php -Pattern qa26
> ```
>
> (Git Bash: `grep -n qa26 app/config.local.php`; expect no output.)
>
> Keep `app\config.local.php.qa-backup` until Part 8: it is your way back if a screen check needs a
> rerun.
>
> Only then run the groups. If you already ran a group with the override active, stop and tell the
> lead: qa26 may have been recreated.

These commands run the project's test harness. They use their own throwaway schemas
(`ecowealth_sneat_test` and the scratch `*_test` schemas) and recreate them; they do **not** use
qa26. Run them **one at a time**, with nothing else running. Before the first one, also confirm
`ECO_DB_NAME` is empty (Part 3).

For each row: run the command, wait for the final `Cases: … Passed: … Failed: 0` and `All good.`,
then save the full output.

| # | Command | Expected | Covers | Evidence file |
|---|---|---|---|---|
| 1 | `php tests\run.php GeneralHarvestGate` | 8 passed / 0 failed | QA26-01, 07, 09, 11 | `05-tests-gate.txt` |
| 2 | `php tests\run.php GeneralHarvestTrigger` | 7 / 0 | QA26-02 … 06, 08, 10 | `06-tests-trigger.txt` |
| 3 | `php tests\run.php GeneralHarvestSeed` | 6 / 0 | QA26-10, 20 | `07-tests-seed.txt` |
| 4 | `php tests\run.php GeneralHarvestLaunch` | 12 / 0 | QA26-12 … 16 | `08-tests-launch.txt` |
| 5 | `php tests\run.php HarvestQueueGuard` | 2 / 0 | QA26-17 … 19 | `09-tests-guard.txt` |
| 6 | `php tests\run.php HarvestQueue` | 32 / 0 | the queue contract; QA26-01, 05, 09, 11, 20 | `10-tests-queue.txt` |
| 7 | `php tests\run.php GeneralHarvestRelease` | 4 / 0 | the copy and the QA pack structure | `11-tests-release.txt` |

**Capture example (PowerShell):**

```powershell
$evidence = "..\docs\qa\evidence\phase-26\run-20261204-qa26"
php tests\run.php GeneralHarvestGate 2>&1 | Tee-Object -FilePath "$evidence\05-tests-gate.txt"
"EXIT:$LASTEXITCODE" | Tee-Object -Append -FilePath "$evidence\05-tests-gate.txt"
```

Repeat with the other commands and their file names. In Git Bash:

```bash
php tests/run.php GeneralHarvestGate 2>&1 | tee ../docs/qa/evidence/phase-26/run-20261204-qa26/05-tests-gate.txt
echo "EXIT:${PIPESTATUS[0]}" | tee -a ../docs/qa/evidence/phase-26/run-20261204-qa26/05-tests-gate.txt
```

**What a pass looks like**

```text
----------------------------------------------------------------
Cases: 8   Passed: 8   Failed: 0
All good.
EXIT:0
```

If `Failed` is not `0`, or the exit code is not `0`:
- save the output as it is;
- write down the group, the failing case id and the first error line;
- stop and tell the lead. Do not rerun in a loop and do not edit a test.

**Notes**

- QA26-12 is the installer's fresh-install arm; the `GeneralHarvestLaunch` group proves it. Your
  hand-imported qa26 schema is deliberately unarmed and is not evidence for QA26-12.
- QA26-13's real launch and QA26-14's refusals are in the same group; the dry run in Part 3.1 is
  extra local evidence.
- The seven groups are safe to run while the browser is open on qa26; they use a different schema.

---

## 7. QA26-24 — the runbook read cold and the bundle check

1. Confirm the committed bundle is current:

   ```powershell
   php bin\build_install_sql.php --check
   ```

   Expect exit `0`; it normally prints nothing (a short confirmation line is also fine). Save as
   `12-build-check.txt`.

2. Confirm the commands the runbook names exist:

   ```powershell
   ls bin/general_harvest_launch.php bin/general_harvest_catchup.php bin/harvest_queue_seed.php bin/wallet_reconcile.php bin/general_harvest_arm.php
   ```

   All five must be listed.

3. Open `docs/runbook.md`, find **The launch (Phase 26F) — the go-live order**, and read it once
   **without asking the author**.
   - Tick: every command and path it names exists.
   - Tick: no page or job says a free registration queues someone.
   - Write down anything that does not match the file you just read.

4. Save your notes as `13-runbook-read.md`.

| QA26-24 | ☐ Pass ☐ Fail ☐ Blocked |
|---|---|

---

## 8. Confirm the application is back

1. Confirm the private browser window is closed.
2. Confirm the override is gone:

   ```powershell
   Select-String -Path app\config.local.php -Pattern qa26
   ```

   (Git Bash: `grep -n qa26 app/config.local.php`.)

   Expect **no output**. If it prints the line, restore it again:

   ```powershell
   Copy-Item app\config.local.php.qa-backup app\config.local.php -Force
   ```

3. Remove the backup now that the run is over:

   ```powershell
   Remove-Item app\config.local.php.qa-backup
   ```

4. Open the normal app and confirm you are back on the development copy. Do not change anything
   there.

5. Leave `ecowealth_sneat_qa26` in place until the lead has reviewed the evidence. Do not drop it
   before handover.

---

## 9. Record the results

Copy this table into `14-results.md` and fill it in. Use **Pass**, **Fail** or **Blocked**. A fail
needs a one-line cause and the evidence file; a blocked check needs the reason.

| Check | What it proves | How you ran it | Result | Evidence |
|---|---|---|---|---|
| QA26-01 | A free registration queues nobody | `GeneralHarvestTrigger`, `HarvestQueue` | | |
| QA26-02 | A code activation queues the buyer and the sponsor | `GeneralHarvestTrigger` | | |
| QA26-03 | An e-wallet activation queues at approval | `GeneralHarvestTrigger` | | |
| QA26-04 | A manual proof queues only when approved | `GeneralHarvestTrigger` | | |
| QA26-05 | A late activation queues at the later payment | `GeneralHarvestTrigger`, `HarvestQueue` | | |
| QA26-06 | An upgrade is not an eligibility event | `GeneralHarvestTrigger` | | |
| QA26-07 | The buyer must be an active buyer | `GeneralHarvestGate` | | |
| QA26-08 | The third paid direct is the trigger | `GeneralHarvestGate`, `GeneralHarvestTrigger` | | |
| QA26-09 | `qualified_at` is the later purchase | `GeneralHarvestGate`, `HarvestQueue` | | |
| QA26-10 | The ancestor is placed first on a tie | `GeneralHarvestSeed`, `GeneralHarvestTrigger` | | |
| QA26-11 | A suspended **paid** direct still counts | `GeneralHarvestGate`, `HarvestQueue` | | |
| QA26-12 | A fresh install is armed at `N₀ = 0`, switch off | `GeneralHarvestLaunch` | | |
| QA26-13 | The launch is one transaction; dry run equals it | `GeneralHarvestLaunch`, `03-launch-dry-run.txt` | | |
| QA26-14 | The launch refuses and writes nothing | `GeneralHarvestLaunch` | | |
| QA26-15 | Pause/resume never re-arms | `GeneralHarvestLaunch` | | |
| QA26-16 | The launch moves no money | `GeneralHarvestLaunch`, `04-wallet-reconcile.txt` | | |
| QA26-17 | A queued member cannot be deleted (1451) | `HarvestQueueGuard` | | |
| QA26-18 | Suspend is the supported path | `HarvestQueueGuard` (the Suspend button is also seen in QA26-23) | | |
| QA26-19 | A reset with queued members completes | `HarvestQueueGuard` | | |
| QA26-20 | An old-rule queue is reported, never armed | `GeneralHarvestSeed`, `HarvestQueue` | | |
| QA26-21 | The admin card names the paid gate and the launch | browser, unarmed board | | |
| QA26-22 | The member card explains the gate | browser, paid member below gate | | |
| QA26-23 | The member page says suspend, never delete | browser, queued member | | |
| QA26-24 | The runbook's commands exist; the bundle is current | `build_install_sql --check`, cold read | | |

**Summary**

```text
Tester (not the phase author):
Date:
Schema: ecowealth_sneat_qa26
Commit under test:
Automated groups:  Gate __/8  Trigger __/7  Seed __/6  Launch __/12  Guard __/2  Queue __/32  Release __/4
Screen checks:     QA26-21 __  QA26-22 __  QA26-23 __
Runbook check:     QA26-24 __
Totals:            __ / 24 passed   __ failed   __ blocked
Evidence folder:   docs/qa/evidence/phase-26/run-________-qa26/
```

**Do not tick the official Phase 26 row in `docs/qa/sign-off-sheet.md` unless the lead asks.**
Give the lead this file, the evidence folder, any failures and the exact commands you ran. The lead
countersigns the row and updates the phase log and the implementation report.

> **Note for the lead.** `GeneralHarvestReleaseTest` asserts that
> `docs/qa/evidence/phase-26/README.md` still contains `not executed` and that the Phase 26 sign-off
> row exists. If you rewrite the evidence index to say the manual checks were executed, update that
> test in the same change, or the release gate will fail.

---

## 10. Optional: add your run to the evidence index

If the lead asks you to, append this block to
`docs/qa/evidence/phase-26/README.md`, replacing the date and the file list with yours:

```markdown
## Independent QA run — run-20261204-qa26

| File | What it is |
|---|---|
| `run-20261204-qa26/00-environment.txt` | PHP and MySQL versions, the commit and the clean tree |
| `run-20261204-qa26/01-qa26-install.txt` | the 42 tables / 92 settings / unarmed board |
| `run-20261204-qa26/02-demo-reset.txt` | the demo tree and the unarmed board after the reset |
| `run-20261204-qa26/03-launch-dry-run.txt` | the dry run: `N₀ = 0`, no money, switch off |
| `run-20261204-qa26/04-wallet-reconcile.txt` | reconciliation exit 0 |
| `run-20261204-qa26/05-tests-gate.txt` … `11-tests-release.txt` | the seven automated groups |
| `run-20261204-qa26/12-build-check.txt` | `build_install_sql --check` |
| `run-20261204-qa26/13-runbook-read.md` | the cold runbook read |
| `run-20261204-qa26/QA26-21*.png` | the admin card, unarmed |
| `run-20261204-qa26/QA26-22*.png` | the member card, below the gate |
| `run-20261204-qa26/QA26-23*.png` | suspend, never delete |
| `run-20261204-qa26/14-results.md` | the 24 results |

Tester: ______________________ · Date: __________ · Schema: `ecowealth_sneat_qa26`
```

---

## 11. Troubleshooting

| Symptom | What to do |
|---|---|
| `php` is not recognized | Use **Laragon → Terminal**; it adds PHP to `PATH`. Do not install anything. |
| `mysql` is not recognized | Use **Laragon → Terminal**, or call the client by its full path. On this machine it is `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe`; the version folder may differ on yours. |
| `Access denied for user 'ecowealth'` | The grant in Part 2.2 did not run or used a different host. Re-run it exactly. |
| A test group fails with `Access denied` on a `*_test` schema | The harness schema grant is missing on this machine. Stop and ask the lead; do not grant it yourself. |
| The SQL import stops with a guard error | The schema was not empty. Drop **qa26** and recreate it (Part 2.1), then import again. Never import into the development schema. |
| `db_install.php` says "already locked" | Expected. Do not delete `storage/install.lock`; use the SQL import in Part 2.3. |
| The browser still shows development data | The `DB_NAME` line is missing or misspelled. Check `app\config.local.php`, save, and restart Laragon once. |
| QA26-21 shows **Armed and switched off** | The board has a baseline. Run the demo reset in Part 3 again, then reload the card. Do not flip anything. |
| QA26-22 shows a position instead of **Not queued yet** | David was activated before the screenshot. Run the demo reset in Part 3, then redo Part 5 in order (21 → 22 → activate david → 23). |
| No queue row after david's code | Check Part 3.3 ran: `team_harvest_ledger_since` must hold a timestamp and the seed must print that the activation hook is live. If it did not run, run 3.3 and repeat the demo reset and activation (david's code is now used). If it did run, record **Blocked** with the exact output; never insert a queue row by hand. |
| A test group says the schema is in use, or several groups collide | Another group is running. Wait for it to finish, then rerun the one you need. Never run two at once. |
| `db_reset` refuses | Check that both database names are `ecowealth_sneat_qa26`. Read the first error; do not add flags. `APP_ENV` is development, so `--allow-production` is not the fix. |
| `ECO_DB_NAME` is still set | Clear it (`Remove-Item Env:ECO_DB_NAME` or `unset ECO_DB_NAME`) before running any test group. It would point the harness at qa26. |
| A test group header says `schema ecowealth_sneat_qa26` | The config override was still active. Restore `app/config.local.php` (Part 6), run the demo reset in Part 3 again, and rerun the group. Tell the lead that qa26 was recreated. |
| A known pre-existing test fails | The report names `P19A-T3`, `P20A-T3` and `P23D-T6`. None is in the seven groups above; if one appears, save the output and tell the lead. |

---

## 12. What this run does not cover

- `tests/smoke.ps1` and the full `php tests/run.php` are **separate gates**. This guide does not ask
  you to run them. If the lead asks, use the implementation report's §9.3 and §9.4.
- The live cutover (backup, gate audit, reset, seed, launch, doctor, reconcile) is a **business
  event**. It never runs on qa26 and is not part of this test.
- The official sign-off sheet, the phase log and the implementation report are the **lead's** to
  update. Your job is to produce the evidence and the 24 results.
