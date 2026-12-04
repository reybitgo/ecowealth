# Phase 27 — a beginner's manual QA run (Team Harvest copy pass)

**Who this is for:** someone who did **not** write Phase 27 and has never used EcoWealth.
**What it proves:** the 27E acceptance gate — the 23 numbered checks in
[`phase-27-team-harvest.md`](phase-27-team-harvest.md), plus the eight-screen manual read **QA27-M1**,
with the copy and view checks on the test harness's throwaway schema and the screens on
`ecowealth_sneat_qa27`.
**Time needed:** about 75–90 minutes.
**You will not:** change code, edit the copy, touch `ecowealth_sneat`, or edit the official sign-off.

> **Why a second guide?** The phase pack assumes you know the app, the CLI and the test harness. This
> one assumes you know none of them. It uses the same check ids, so your results drop straight into the
> official record. Phase 27 is a **copy pass**: it changes what a member and an administrator read, not
> the engine, the schema or the money. The engine groups here are a regression: they prove the words and
> the behaviour still agree.

---

## 0. Ground rules — read before you type anything

- Work **only** on `ecowealth_sneat_qa27`. It is a throwaway schema, not the development copy.
- Never type `ecowealth_sneat` on its own in a drop, reset or import command. **Copy and paste** the
  commands; do not retype the database name.
- Never delete a member. If a screen offers a Delete action, that is a **finding**, not a step.
- Do not edit code, tests, copy or data. Write down what you saw and hand it to the lead.
- Run one command at a time. Do not run test groups in parallel: they recreate the same test schema.
- Use a **private/incognito** browser window. The development copy shares the same `localhost` cookie,
  and a stale session is confusing.
- The run has **one** deliberate settings write: switching the Team Harvest bonus on, on qa27 only.
  It is a copy check on a disposable schema; no level is full, so it cannot pay. The guide says exactly
  where and why.
- If a step does not match the screen, **stop** and record the exact step and message. Do not improvise.
- **Do not tick the official Phase 27 row** in the project's `docs/qa/sign-off-sheet.md`. The lead
  countersigns it.

**Words used below**

| Word | Means |
|---|---|
| schema | a MySQL database |
| copy pass | changing the words on a screen, not the rule behind them |
| active buyer | a member who has **paid for a package**; a registered account alone does not count |
| direct | a member whose sponsor is the member above them |
| the gate | the member and **N direct active buyers**; N is 3 by default |
| queue | the Team Harvest waiting list; a member's place in it is a position |
| seeded | the queue has a recorded baseline, so positions can exist |
| matrix | a member's private 3×10 tree of qualified teammates |
| 27E | the release phase; the tag is `p27e-release` |

---

## 1. What you need

- A Windows PC with **Laragon** installed and running (Apache and MySQL green).
- The project at `C:\laragon\www\ecowealth`.
- Chrome or Edge.
- **Laragon → Terminal** (it puts PHP and MySQL on `PATH`). If you prefer Git Bash, the database
  and test commands show the POSIX form where it differs; use `cp`, `rm`, `mkdir -p` and `grep` for
  the file steps.
- A text editor (Notepad is fine) for your notes.
- Windows Snipping Tool (`Win`+`Shift`+`S`) for screenshots.

Open the terminal and check the tools:

```powershell
cd C:\laragon\www\ecowealth\system
php -v
mysql --version
```

If either command says "not recognized", see [Troubleshooting](#9-troubleshooting). Do not continue
until both answer.

Record the build you are testing:

```powershell
git rev-parse --short HEAD
git tag -l p27e-release
git status --short
```

Expect the tag `p27e-release`, and `0f7fc0a` or a later commit your lead names. The Phase 27 QA guide
itself appears as a new documentation file — that is expected. Stop and ask the lead only if a file
under `system/` (application source, tests or config) is modified. Save the output as
`00-environment.txt` in the folder you create next.

Make the evidence folder (replace the date with today's):

```powershell
New-Item -ItemType Directory -Force ..\docs\qa\evidence\phase-27\run-20261204-qa27
```

Every file you create below goes in that folder. The examples use `run-20261204-qa27`; replace
`20261204` with today's date (`yyyyMMdd`) in every path you copy.

---

## 2. The automated checks — 126 cases

Run these **before** the qa27 setup. They are self-contained: each group creates its own fixture and
runs on the harness's throwaway schema, `ecowealth_sneat_test`. They do **not** use qa27 and do not
need a browser.

> **Do not set `ECO_DB_NAME` for this section.** The test runner reads it. If it points at qa27, the
> harness would recreate qa27 and wipe the demo state. Check it is empty first:
> `echo $env:ECO_DB_NAME` (PowerShell) or `echo $ECO_DB_NAME` (Git Bash).

Run from `system/`, one at a time:

| # | Command | Expected | Covers | Evidence file |
|---|---|---|---|---|
| 1 | `php tests\run.php TeamHarvestCopy` | 4 passed / 0 failed | QA27-01, 05, 19 | `01-copy-guard.txt` |
| 2 | `php tests\run.php TeamHarvestMemberView` | 19 / 0 | QA27-01 … 05 | `02-member-cards.txt` |
| 3 | `php tests\run.php TeamHarvestAdminView` | 23 / 0 | QA27-06 … 08 | `03-admin-cards.txt` |
| 4 | `php tests\run.php TeamHarvestConfiguration` | 25 / 0 | QA27-09 … 11 | `04-settings-labels.txt` |
| 5 | `php tests\run.php SettingsPage` | 10 / 0 | QA27-09, 10 | `04-settings-labels.txt` (append) |
| 6 | `php tests\run.php HarvestQueue` | 32 / 0 | QA27-13, 14 | `05-engine-regression.txt` |
| 7 | `php tests\run.php HarvestQueueGuard` | 2 / 0 | QA27-16 | `05-engine-regression.txt` (append) |
| 8 | `php tests\run.php GeneralHarvestTrigger` | 7 / 0 | QA27-14, 15 | `06-trigger.txt` |
| 9 | `php tests\run.php TeamHarvestRelease` | 4 / 0 | QA27-21 … 23 | `11-release.txt` |

**Capture example (PowerShell):**

```powershell
$evidence = "..\docs\qa\evidence\phase-27\run-20261204-qa27"
php tests\run.php TeamHarvestCopy 2>&1 | Tee-Object -FilePath "$evidence\01-copy-guard.txt"
"EXIT:$LASTEXITCODE" | Tee-Object -Append -FilePath "$evidence\01-copy-guard.txt"
```

Repeat with the other commands and their file names. For the two groups that share a file, append:

```powershell
php tests\run.php SettingsPage 2>&1 | Tee-Object -Append -FilePath "$evidence\04-settings-labels.txt"
```

In Git Bash:

```bash
mkdir -p ../docs/qa/evidence/phase-27/run-20261204-qa27
php tests/run.php TeamHarvestCopy 2>&1 | tee ../docs/qa/evidence/phase-27/run-20261204-qa27/01-copy-guard.txt
echo "EXIT:${PIPESTATUS[0]}" | tee -a ../docs/qa/evidence/phase-27/run-20261204-qa27/01-copy-guard.txt
```

**What a pass looks like**

```text
----------------------------------------------------------------
Cases: 4   Passed: 4   Failed: 0
All good.
EXIT:0
```

If `Failed` is not `0`, or the exit code is not `0`:
- save the output as it is;
- write down the group, the failing case id and the first error line;
- stop and tell the lead. Do not rerun in a loop and do not edit a test.

**The phase's own totals:** 4 + 19 + 23 + 25 + 10 + 32 + 2 + 7 + 4 = **126 cases**.

**Notes**

- The copy groups are the point of Phase 27: they render the member and admin fragments from a fixture
  and assert the gate sentence, the FAQ, the queue copy, the settings hint and the labels.
- `HarvestQueue`, `HarvestQueueGuard` and `GeneralHarvestTrigger` are the regression: they prove the
  event the copy now names — a package approval — is still the event that queues a member. Phase 27
  changed no engine code.
- `TeamHarvestRelease` proves `APP_PHASE = 27`, the five phase guards, the docs and the QA pack's
  structure. It is not a substitute for your own screen read.

---

## 3. The scratch schema for the eight screens

The copy tests above need no application database. The **manual read (QA27-M1)** does: it renders the
pages a member and an admin actually open. This part builds that scratch copy.

### 3.1 Create an empty schema and let the app user use it

Before pressing Enter, check the command: it must contain **`qa27` twice**.

```powershell
mysql -u root -e "DROP DATABASE IF EXISTS ecowealth_sneat_qa27; CREATE DATABASE ecowealth_sneat_qa27 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -e "GRANT ALL PRIVILEGES ON ecowealth_sneat_qa27.* TO 'ecowealth'@'127.0.0.1'; FLUSH PRIVILEGES;"
```

- `DROP` is safe **only** because the name is `ecowealth_sneat_qa27`. If the name in your command is
  not exactly that, clear the line and paste it again.
- The app connects as the `ecowealth` user, and MySQL grants are per schema. Without the second line
  the import succeeds but the web app shows "Access denied".
- If MySQL asks for the root password, type the Laragon MySQL root password.

### 3.2 Import the current bundle

The SQL bundle is the documented "Path A" install. It seeds the 42 tables, the 92 settings, the two
staff accounts and the catalogue.

**PowerShell** (`cmd /c` is needed because PowerShell does not support `<` redirection):

```powershell
cmd /c "mysql -u root ecowealth_sneat_qa27 < database\install.sql"
```

**Git Bash:**

```bash
mysql -u root ecowealth_sneat_qa27 < database/install.sql
```

The import prints nothing when it works; the exit code must be `0`.

> **Do not use `php bin\db_install.php` for this run.** The development tree already has
> `storage/install.lock`, and the guided installer refuses **every** target while that file exists.
> The SQL import is the documented alternative and leaves the development lock alone. Do not delete
> or rename the lock.

Confirm the bundle:

```powershell
mysql -u root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='ecowealth_sneat_qa27';"
```

Expect **42**.

```powershell
mysql -u root -N -e "SELECT COUNT(*) FROM ecowealth_sneat_qa27.settings;"
```

Expect **92**.

```powershell
mysql -u root -N -e "SELECT key_name, value FROM ecowealth_sneat_qa27.settings WHERE key_name IN ('team_harvest_enabled','team_harvest_qualify_directs','team_harvest_max_levels') ORDER BY key_name;"
```

Expect `team_harvest_enabled 0`, `team_harvest_max_levels 10`, `team_harvest_qualify_directs 3`
(MySQL may print them in key order: enabled, max_levels, qualify_directs).

Copy all results into `07-qa27-install.txt`.

> **Why the stream is off.** The bundle ships `team_harvest_enabled = 0`. That is deliberate: Phase 27
> is a copy pass, and the engine must not pay because a sentence changed. You will switch it on later
> on this throwaway schema only, so the dashboard tile renders for a member who is not queued.

### 3.3 Add the demo people

The demo tree gives you exactly the state the screen checks need:

```
admin (company root)
  └── juan     paid Package A
        └── maria    paid Package A   ← two paid directs (peter, sarah) + one pending (david)
              ├── peter   paid Package A
              ├── sarah   paid Package A
              └── david   pending, no package
```

Maria is one paid direct short of the gate. Activating david later gives her the third paid direct and
puts her in the queue at position #1. The demo tree also writes the four paid members' approved
**activation** rows: juan, maria, peter and sarah count as buyers. A registered account alone does not,
so david's code is what tips maria over the line.

Run the reset **against qa27**. The reset keeps the settings and the ladder, clears the business rows,
then seeds the demo tree.

**PowerShell** (one line; the `Remove-Item` always runs):

```powershell
$env:ECO_DB_NAME='ecowealth_sneat_qa27'; php bin\db_reset.php --force --confirm=ecowealth_sneat_qa27 --demo; Remove-Item Env:ECO_DB_NAME
```

**Git Bash:**

```bash
ECO_DB_NAME=ecowealth_sneat_qa27 php bin/db_reset.php --force --confirm=ecowealth_sneat_qa27 --demo
```

- Check both database names are `ecowealth_sneat_qa27`.
- Expect exit code `0` and a verification report with no failed checks.
- If it refuses, read the first error and stop. Do not add flags.

> **Never leave `ECO_DB_NAME` set.** The test runner reads it, and if it is left pointing at qa27 the
> test groups would recreate the wrong schema. The one-line form clears it. Check with
> `echo $env:ECO_DB_NAME` (PowerShell) or `echo $ECO_DB_NAME` (Git Bash): it must be empty before any
> test group.

Confirm the demo:

```powershell
mysql -u root -N -e "SELECT username, member_status, package_id FROM ecowealth_sneat_qa27.users WHERE role='member' ORDER BY id;"
```

Expect five rows: `juan`, `maria`, `peter` and `sarah` active with a package id; `david` pending with
`NULL`.

Confirm the four paid members have their purchase records (the gate reads these, not the package
column alone):

```powershell
mysql -u root -N -e "SELECT u.username FROM ecowealth_sneat_qa27.activations a JOIN ecowealth_sneat_qa27.users u ON u.id = a.user_id WHERE a.status = 'approved' ORDER BY u.username;"
```

Expect `juan`, `maria`, `peter`, `sarah` (david has none yet).

```powershell
mysql -u root -N -e "SELECT COUNT(*) FROM ecowealth_sneat_qa27.harvest_queue;"
```

Expect **0** — nobody holds the gate yet.

Save the output as `08-demo-reset.txt`.

### 3.4 The doctor and the wallet reconcile — before seeding

These two commands read qa27 and write nothing. Run them now, while the queue is still unseeded, so the
doctor's two expected warnings match the phase pack.

```powershell
$env:ECO_DB_NAME='ecowealth_sneat_qa27'; php bin\team_harvest_catchup.php --doctor; Remove-Item Env:ECO_DB_NAME
```

Expect exit `0` and **The doctor is green.** The two warnings are expected and are not failures:
- `The queue is not seeded: run bin/harvest_queue_seed.php before enabling the stream.`
- `The stream is switched off (team_harvest_enabled = 0); the queue still records positions.`

```powershell
$env:ECO_DB_NAME='ecowealth_sneat_qa27'; php bin\wallet_reconcile.php; Remove-Item Env:ECO_DB_NAME
```

Expect exit `0`, a Team Harvest section with `queued positions: 0`, the same two warnings, and
`OK — every credited award has its wallet movement...`. Save both as `09-gate-commands.txt`.

If either exits non-zero, record the exact output — that is a finding, not something to fix.

### 3.5 Seed the queue (required for the queued screens)

A reset deliberately leaves the activation hook **inert**: `team_harvest_ledger_since` is empty, so
qualifying writes nothing even when a member reaches the gate. Seed the queue once, after the reset and
before the screens. This records the baseline and touches no money.

**PowerShell** (one line; the `Remove-Item` always runs):

```powershell
$env:ECO_DB_NAME='ecowealth_sneat_qa27'; php bin\harvest_queue_seed.php; Remove-Item Env:ECO_DB_NAME
```

**Git Bash:**

```bash
ECO_DB_NAME=ecowealth_sneat_qa27 php bin/harvest_queue_seed.php
```

Expect exit `0`; `members: 0` (nobody holds the gate yet), `inserted: 0`, a `baseline:` timestamp, both
streams off, and the last line **The activation hook is now live (team_harvest_ledger_since is set).**
Save as `10-queue-seed.txt`.

Do **not** skip this step: without it, david's activation queues nobody and the queued screens cannot be
read. Do not insert a queue row by hand.

### 3.6 Point the browser at the scratch schema

The application normally reads `DB_NAME` from `app/config.php`, which defaults to `ecowealth_sneat`.
You will override it **temporarily** for this run.

1. Back up the local config:

   ```powershell
   Copy-Item app\config.local.php app\config.local.php.qa-backup
   ```

2. Open `app\config.local.php` in a text editor and add this line at the end (if your file ends with a
   closing `?>`, put the line just before it):

   ```php
   defined('DB_NAME') || define('DB_NAME', 'ecowealth_sneat_qa27');
   ```

3. Save the file. It is git-ignored; never commit it.

4. Open a **private/incognito** window at:

   ```text
   http://localhost/ecowealth/system/login
   ```

5. Sign in as `superadmin` / `Super@123` — the bundle's published QA defaults.

6. Open **Members**. Expect exactly the five demo names: `juan`, `maria`, `peter`, `sarah`, `david`.
   If you see a different list, the app is still reading the development database: stop and fix the
   `DB_NAME` line (restart Laragon once, then re-check). The app must be reading qa27 before you
   continue.

> The app is now pointed at the scratch schema. The **only** setting you may change is the Team Harvest
> switch, and only because a screen check needs the dashboard tile to render. Do not touch the General
> Harvest card, the ladder amounts, the depth or any other switch.

---

## 4. QA27-M1 — the eight screens

The official checklist numbers the screens 1–8. Read them in **this** order, so the empty states are
seen before david's activation changes them. The number in each heading is the official one.

| Order | Official screen | What it is |
|---|---|---|
| 1 | 7 | Settings: the label, the hint, the depth; then switch the bonus on |
| 2 | 1 | David's earnings, not queued |
| 3 | 3a | David's dashboard, not queued |
| 4 | 4a | Admin members, empty queue |
| 5 | 5a | Admin david, not qualified |
| 6 | 6a | Admin reports, empty queue |
| 7 | — | Pivot: activate david |
| 8 | 2 | Maria's earnings, queued |
| 9 | 3b | Maria's dashboard, queued |
| 10 | 4b | Admin members, populated queue |
| 11 | 5b | Admin maria, queued |
| 12 | 6b/6c | Admin reports populated and the ledger |
| 13 | 8 | The register scan |

A screen check is not a pass until you have looked at the screen and saved a screenshot. Take the
screenshot with `Win`+`Shift`+`S` and paste it into the evidence folder with the name given.

### Step 1 — screen 7: `/admin/settings`

1. As `superadmin`, open:

   ```text
   http://localhost/ecowealth/system/admin/settings#settings-commissions-team-harvest
   ```

   (Menu: **Settings** → scroll to **Commissions**; the Team Harvest card is the one with the label
   below.)

2. Confirm, without saving yet:
   - the field label is exactly **Direct members needed to qualify**;
   - the value is **3**; the input allows **1** to **10** (whole numbers);
   - the hint says **A member enters the queue only when they and at least this many of their direct
     members have paid for a package — a registered account does not count. Staff accounts never count.**
     It also says changing it never moves an existing position, and a lowering needs
     `bin/harvest_queue_seed.php --rebuild`.
   - the depth field is **Levels that pay**, value **10**, and its hint says levels above the depth
     still complete, are marked **not paid**, and keep their amounts.
   - the status strip says **Seeded and switched off.** (the queue was seeded in Part 3.5 and the
     stream is still off).
   - the ladder table lists ten levels, each with its slots, threshold, amount and cumulative.
3. Screenshot: `QA27-M1-7-settings.png`.

4. Now make the **one allowed write** on this schema: tick **Enable the Team Harvest bonus** and press
   the **Save settings** button in **this card** only. The status strip should change to
   **Seeded, switch on — nothing is waiting.** (or **… levels are waiting** only if a level is
   complete; none should be). This write changes one switch on a throwaway schema; no level is full, so
   it cannot pay. Do **not** change the two numbers or the ten amounts.
5. If the save refuses, read the first error and stop; do not add flags or edit the database.

> The depth field's screen check is a **read**. The automated `TeamHarvestConfiguration` group
> (`P20B-T10`) is what proves the depth rule with a depth below 10; do not lower it on this run.

### Step 2 — screen 1: `/earnings` as a member without a package

1. Sign out of superadmin.
2. Sign in as `david` / `Demo@1234` (pending, no package).
3. Open:

   ```text
   http://localhost/ecowealth/system/earnings?ledger=team_harvest
   ```

4. Confirm, without changing anything:
   - the badge is **Not qualified yet**;
   - the bold sentence is **You are not qualified yet: 0 of 3 direct active buyers.**
   - the next sentence says **When your third direct member's package is approved, you enter the queue**
     and that the matrix fills with members who qualify after you;
   - the counter under the bar reads **0 / 3 paid**;
   - the FAQ **How do I qualify?** says **You and 3 of your direct members pay for a package — an account
     that has not paid does not count.**
   - the FAQ **Does buying anything help?** says **Buying a package is what opens your gate. Repeat
     purchases do not fill a level.**
   - there is **no** matrix card, no position badge, no peso amount, no date and no promise.

5. Screenshot: `QA27-M1-1-earnings-notqueued.png`.

### Step 3 — screen 3a: david's dashboard, not queued

1. Still as david, open `http://localhost/ecowealth/system/dashboard`.
2. The Team Harvest tile must be visible. If it is missing, the stream is still off: return to Step 1
   and switch it on. The tile is hidden when the stream is off, the member is not queued and has no
   awards.
3. Confirm the badge **Not qualified yet**, the sentence **You are not qualified yet: 0 of 3 direct
   active buyers.**, and the same **package is approved** sentence as the earnings card.
4. Screenshot: `QA27-M1-3a-dashboard-notqueued.png`.

### Step 4 — screen 4a: the admin queue card, empty

1. Sign out david. Sign in as `superadmin` / `Super@123`.
2. Open `http://localhost/ecowealth/system/admin/members`.
3. Confirm the **Team Harvest queue** card:
   - **A member enters the queue as an active buyer with 3 direct active buyers.**
   - **Nobody holds the gate yet. The first member to reach 3 direct active buyers takes position #1.**
   - the badge reads **Seeded**.
4. Screenshot: `QA27-M1-4a-queue-empty.png`.

### Step 5 — screen 5a: david's admin member card, not qualified

1. Open `http://localhost/ecowealth/system/admin/members` and click `david` (or use the id from the
   member list).
2. Confirm the **Team Harvest** panel:
   - the badge **Not qualified** and **No queue position, no matrix.**;
   - **Not qualified: 0 of 3 direct active buyers.**
   - **They enter the queue when their third direct member's package is approved; from that instant
     their matrix fills with members who qualify after them.**
   - the tile labelled **Direct members** reads **0 · 0 paid** — the tile counts accounts and names how
     many have paid, while the sentence counts paid buyers against the gate. The automated
     `TeamHarvestAdminView` (`P20E-T10`) renders the **2 · 1 paid** / **1 of 3** fixture; this screen
     shows the same card with david's zeroes.
   - there is no matrix or award table.
3. Screenshot: `QA27-M1-5a-member-notqualified.png`.

### Step 6 — screen 6a: the admin report, empty

1. Open `http://localhost/ecowealth/system/admin/reports`.
2. Find the **Team Harvest bonus** card and confirm its empty-state sentence:
   **Nobody holds the gate yet. The first member to reach 3 direct active buyers takes position #1.**
3. Screenshot: `QA27-M1-6a-report-empty.png`.

### Step 7 — the pivot: activate david

David's activation is maria's third paid direct, so maria qualifies and is queued. This is the event the
copy names.

1. Sign out superadmin. Sign in as `david` / `Demo@1234`.
2. Open `http://localhost/ecowealth/system/membership`.
3. Under **Registration code**, enter `DEMO-PKGA-2A7K` and press **Activate with code**.
4. Expect a success message; david becomes active with Package A. Screenshot:
   `QA27-M1-7-activation.png`.
5. Prove maria qualified (do not insert anything by hand):

   ```powershell
   mysql -u root -N -e "SELECT u.username, q.id, q.qualified_at, q.source FROM ecowealth_sneat_qa27.harvest_queue q JOIN ecowealth_sneat_qa27.users u ON u.id = q.user_id ORDER BY q.id;"
   ```

   Expect one row for `maria`, with `source = activation`. If there is no row, first check that Part 3.5
   ran (its last line says the activation hook is live). If it did, record QA27-M1 as **Blocked** with
   the exact output and tell the lead; do not insert a queue row.

### Step 8 — screen 2: `/earnings` as the queued member

1. Sign out david. Sign in as `maria` / `Demo@1234`.
2. Open `http://localhost/ecowealth/system/earnings?ledger=team_harvest`.
3. Confirm:
   - the badge is **Harvest position #1**;
   - the bold sentence is **You qualified for position #1 when your third direct member's package was
     approved.**
   - the matrix card's footer says **The package is the entry gate. Once you qualify, no purchase —
     yours or your teammates' — fills a slot.**
   - the matrix card's two exclusions say **Only members who qualify after you count. Direct members who
     are not qualified do not count.**
   - the footnote does **not** say *does not depend on any purchase*.
4. Screenshot the card and its footer: `QA27-M1-2-earnings-queued.png`.

### Step 9 — screen 3b: maria's dashboard, queued

1. Still as maria, open `http://localhost/ecowealth/system/dashboard`.
2. Confirm **Harvest position #1**, **0 qualified teammates count toward your matrix.** and the
   **Level 1 is 0 of 3 slots full and pays … when the block completes at 3 teammates.** sentence.
3. Screenshot: `QA27-M1-3b-dashboard-queued.png`.

The two dashboard tiles must use the same words as the earnings card for the same event.

### Step 10 — screen 4b: the admin queue card, populated

1. Sign out maria. Sign in as `superadmin`.
2. Open `http://localhost/ecowealth/system/admin/members`.
3. Confirm the queue table shows **maria** at **#1**, her qualified date, `0` teammates, `0` levels
   paid, `₱0.00` paid and source **activation**; the tiles read **Queued 1**, **Next position #2**,
   **Deepest team 0**, **Open liability … not yet paid**.
4. Screenshot: `QA27-M1-4b-queue-populated.png`.

### Step 11 — screen 5b: maria's admin member card, queued

1. Open `maria`'s member page.
2. Confirm:
   - the badge **Position #1**;
   - the qualified-at sentence names **when their third direct member's package was approved**;
   - the **Teammates**, **Levels paid**, **Paid** and **Before go-live** tiles are present, and the
     line **3 directs · levels that pay: 10** is present.
3. Screenshot: `QA27-M1-5b-member-queued.png`.

### Step 12 — screen 6b/6c: the populated report and the ledger

1. Open `http://localhost/ecowealth/system/admin/reports`.
2. The **Team Harvest bonus** card's queue table lists **maria #1** with her qualified date, teammates,
   levels paid and paid total.
3. Screenshot: `QA27-M1-6b-report-populated.png`.
4. Open `http://localhost/ecowealth/system/admin/commissions?ledger=team_harvest`:
   - the heading says **Team Harvest ledger**;
   - the badges say **Seeded** and **Paying**;
   - the warning **The queue is not seeded.** is **absent**;
   - the six counters render and the ladder table lists ten levels.
5. Screenshot: `QA27-M1-6c-ledger.png`.

### Step 13 — screen 8: the “register” scan

1. On every screen above, look for a sentence that says a member qualifies by **registering**.
2. There must be none. The one allowed use is the **negative** in the settings hint:
   **a registered account does not count**. The FAQ says **an account that has not paid does not
   count**, which is also a negative.
3. Write down the screens you checked and any positive claim you found. Save as
   `QA27-M1-8-register-scan.md`.

A screenshot of a positive claim is a **finding**; do not edit the copy.

### Record the manual result

| QA27-M1 | ☐ Pass ☐ Fail ☐ Blocked |
|---|---|

A pass needs all eight screens read, the screenshots saved, and no positive “register” claim.

---

## 5. QA27-21 … 23 — the release checks

These are read-only. Do them after the screens, with the browser closed.

### QA27-21 — `APP_PHASE` is 27

```powershell
php -r "require 'app/config.php'; echo APP_PHASE;"
```

Expect `27`. `TeamHarvestRelease` (4 / 4) already asserts the constant and the five phase-badge guards;
its output is in `11-release.txt` from Part 2.

### QA27-22 — the tag

```powershell
git tag -l p27e-release
git log --oneline -1 p27e-release
git status --short
```

Expect the tag `p27e-release`, a commit subject that names the 27E release, and a working tree whose
only entries are **documentation** files (this guide, the QA README, your evidence folder). Anything
under `system/` is a finding: stop and tell the lead.

### QA27-23 — the sign-off row

Open `..\docs\qa\sign-off-sheet.md`, find **Phase 27 — Team Harvest copy pass**, and confirm:

- the row is **☑ Yes**;
- it cites **D-27-1** and **D-27-2**;
- it names `p27e-release` and the green totals (copy guard 4/4, member view 19/19, admin view 23/23,
  settings page 10/10, queue 32/32, deletion guard 2/2, release 4/4).

Do **not** edit the row. Save your note in `12-release-read.md`.

### QA27-12 — the operator documents

Read the gate description in the three operator documents:

```powershell
Select-String -Path README.md, ..\docs\deploy.md, ..\docs\admin-guide.md -Pattern "active buyers"
Select-String -Path README.md, ..\docs\deploy.md, ..\docs\admin-guide.md -Pattern "direct member accounts needed"
```

- The first command must print at least one hit in **each** file.
- The second must print **nothing** (exit 1 is the expected result).

Also confirm `..\docs\runbook.md` has the section **What a member reads at the gate (Phase 27)** and that
it says an old-rule queue is 26E's cutover. Save as `13-docs-cold-read.txt`.

### QA27-19 and QA27-20 — the guard's red run and the sweep

These are **reading** checks; do not check out an old branch.

1. Open `..\docs\qa\evidence\phase-27\copy-guard-red-20261203.txt`. Confirm:
   - tree `1952fa8`, branch `p27b-guard-red`;
   - `Cases: 4 Passed: 1 Failed: 3`;
   - the three failures name the old FAQ sentence, the old purchases footnote and the missing paid-package
     sentence.
2. Open `..\docs\qa\evidence\phase-27\sweep-20261203.txt`. Confirm:
   - the **first line** carries the label count: **9 hits for “Direct members” (5 Team Harvest, 2
     General — out of scope, 2 Royalty)**;
   - the four lists are present;
   - the two `_general_*` surfaces are recorded as **out of scope**;
   - every Team hit is either fixed or explained.

Write both notes into `14-guard-and-sweep.md`.

---

## 6. Put the application back

1. Close the private browser window.
2. Confirm the override is gone:

   ```powershell
   Select-String -Path app\config.local.php -Pattern qa27
   ```

   (Git Bash: `grep -n qa27 app/config.local.php`.) Expect **no output**. If it prints the line, restore
   it again:

   ```powershell
   Copy-Item app\config.local.php.qa-backup app\config.local.php -Force
   ```

3. Remove the backup now that the run is over:

   ```powershell
   Remove-Item app\config.local.php.qa-backup
   ```

4. Open the normal app and confirm you are back on the development copy. Do not change anything there.
5. Leave `ecowealth_sneat_qa27` in place until the lead has reviewed the evidence. Do not drop it
   before handover.

---

## 7. Record the results

Copy this table into `15-results.md` and fill it in. Use **Pass**, **Fail** or **Blocked**. A fail needs
a one-line cause and the evidence file; a blocked check needs the reason.

| Check | What it proves | How you ran it | Result | Evidence |
|---|---|---|---|---|
| QA27-01 | The matrix footnote names the package gate and says no purchase fills a slot | `TeamHarvestCopy`, `TeamHarvestMemberView`, screen 2 | | |
| QA27-02 | The progress card names a paid package and the approval | `TeamHarvestMemberView`, screen 1 | | |
| QA27-03 | The queued card names the package approval, not registration | `TeamHarvestMemberView`, screen 2 | | |
| QA27-04 | The dashboard tile agrees with the earnings card | `TeamHarvestMemberView`, screen 3 | | |
| QA27-05 | The FAQ's two answers name the paid package | `TeamHarvestMemberView`, screen 1 | | |
| QA27-06 | The admin member card names the approval and keeps its two counts distinct | `TeamHarvestAdminView`, screen 5 | | |
| QA27-07 | The queue card names active buyers, empty and populated | `TeamHarvestAdminView`, screen 4 | | |
| QA27-08 | The admin report agrees with the queue card | `TeamHarvestAdminView`, screen 6 | | |
| QA27-09 | The label, range and value are unchanged | `TeamHarvestConfiguration`, `SettingsPage`, screen 7 | | |
| QA27-10 | The settings hint names the paid package | `TeamHarvestConfiguration`, screen 7 | | |
| QA27-11 | The depth hint and the depth rule are unchanged | `TeamHarvestConfiguration`, screen 7 | | |
| QA27-12 | The three operator documents name active buyers | `TeamHarvestRelease`, `Select-String` read | | |
| QA27-13 | A registration queues nobody | `HarvestQueue` | | |
| QA27-14 | An activation approval queues the buyer and the sponsor, ancestor first | `HarvestQueue`, `GeneralHarvestTrigger`, screen 4 | | |
| QA27-15 | An upgrade queues nobody | `GeneralHarvestTrigger` | | |
| QA27-16 | A queued member cannot be deleted; suspension is the path | `HarvestQueueGuard` | | |
| QA27-17 | The doctor is green; the two off/unseeded warnings are expected | `team_harvest_catchup --doctor` | | |
| QA27-18 | `wallet_reconcile` exits 0 and the Team section is clean | `wallet_reconcile` | | |
| QA27-19 | The guard is red on the 26H tree and green now | `TeamHarvestCopy` + red transcript | | |
| QA27-20 | The sweep covers every Team surface; General is out of scope | sweep transcript | | |
| QA27-21 | `APP_PHASE` is 27 and the five guards assert it | `TeamHarvestRelease`, `php -r` | | |
| QA27-22 | `p27e-release` exists on the record commit; the tree is docs-only | `git tag`, `git status` | | |
| QA27-23 | The sign-off row is signed and cites D-27-1 and D-27-2 | sign-off read | | |
| QA27-M1 | The eight screens say the same words as the cards | browser, qa27 | | |

**Summary**

```text
Tester (not the phase author):
Date:
Schema: ecowealth_sneat_qa27
Commit under test:
Automated groups:  Copy __/4  Member __/19  Admin __/23  Config __/25  Settings __/10
                   Queue __/32  Guard __/2  Trigger __/7  Release __/4
Screen checks:     QA27-M1 __/8 screens
Totals:            __ / 24 passed   __ failed   __ blocked
Evidence folder:   docs/qa/evidence/phase-27/run-________-qa27/
```

**Do not tick the official Phase 27 row in the project's `docs/qa/sign-off-sheet.md` unless the lead asks.**
Give the lead this file, the evidence folder, any failures and the exact commands you ran. The lead
countersigns the row and updates the phase log and the implementation report.

---

## 8. Optional: add your run to the evidence index

If the lead asks you to, append this block to
`..\docs\qa\evidence\phase-27\README.md`, replacing the date and the file list with yours:

```markdown
## Independent QA run — run-20261204-qa27

| File | What it is |
|---|---|
| `run-20261204-qa27/00-environment.txt` | PHP and MySQL versions, the commit and the clean tree |
| `run-20261204-qa27/01-copy-guard.txt` | `TeamHarvestCopy` 4 / 4 |
| `run-20261204-qa27/02-member-cards.txt` | `TeamHarvestMemberView` 19 / 19 |
| `run-20261204-qa27/03-admin-cards.txt` | `TeamHarvestAdminView` 23 / 23 |
| `run-20261204-qa27/04-settings-labels.txt` | `TeamHarvestConfiguration` 25 / 25 and `SettingsPage` 10 / 10 |
| `run-20261204-qa27/05-engine-regression.txt` | `HarvestQueue` 32 / 32 and `HarvestQueueGuard` 2 / 2 |
| `run-20261204-qa27/06-trigger.txt` | `GeneralHarvestTrigger` 7 / 7 |
| `run-20261204-qa27/07-qa27-install.txt` | 42 tables · 92 settings · the three Team Harvest settings |
| `run-20261204-qa27/08-demo-reset.txt` | the demo tree and the empty queue |
| `run-20261204-qa27/09-gate-commands.txt` | the doctor and the reconcile, both exit 0 |
| `run-20261204-qa27/10-queue-seed.txt` | the baseline and the live activation hook |
| `run-20261204-qa27/11-release.txt` | `TeamHarvestRelease` 4 / 4 |
| `run-20261204-qa27/12-release-read.md` | `APP_PHASE`, the tag and the signed row |
| `run-20261204-qa27/13-docs-cold-read.txt` | the three operator documents |
| `run-20261204-qa27/14-guard-and-sweep.md` | the red run and the sweep |
| `run-20261204-qa27/QA27-M1-*.png` | the eight screens |
| `run-20261204-qa27/15-results.md` | the 24 results |

Tester: ______________________ · Date: __________ · Schema: `ecowealth_sneat_qa27`
```

---

## 9. Troubleshooting

| Symptom | What to do |
|---|---|
| `php` is not recognized | Use **Laragon → Terminal**; it adds PHP to `PATH`. Do not install anything. |
| `mysql` is not recognized | Use **Laragon → Terminal**, or call the client by its full path. On this machine it is `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe`; the version folder may differ on yours. |
| `Access denied for user 'ecowealth'` | The grant in Part 3.1 did not run or used a different host. Re-run it exactly. |
| A test group fails with `Access denied` on a `*_test` schema | The harness schema grant is missing on this machine. Stop and ask the lead; do not grant it yourself. |
| The SQL import stops with a guard error | The schema was not empty. Drop **qa27** and recreate it (Part 3.1), then import again. Never import into the development schema. |
| `db_install.php` says "already locked" | Expected. Do not delete `storage/install.lock`; use the SQL import in Part 3.2. |
| The browser still shows development data | The `DB_NAME` line is missing or misspelled. Check `app\config.local.php`, save, and restart Laragon once. |
| The dashboard tile is missing for david | The Team Harvest stream is still off and david has no position or awards, so the tile is hidden **by design**. Do Step 1 of Part 4 and switch it on; then reload the dashboard. |
| An empty state is already gone | David was activated too early. Run the demo reset in Part 3.3, seed the queue (3.5), and redo Part 4 in the order of the table: settings → david's earnings/dashboard → empty queue/report → activate david → maria's screens. |
| Maria is not queued after david's code | Check Part 3.5 ran: `team_harvest_ledger_since` must hold a timestamp and the seed must print that the activation hook is live. If it did not run, run 3.5 and repeat the demo reset and activation (david's code is now used). If it did run, record **Blocked** with the exact output; never insert a queue row by hand. |
| The settings save refuses | Read the first error. The switch cannot be enabled with every level at zero; the bundle seeds a ladder, so check the ten amounts are unchanged. Do not add flags or edit the database. |
| A test group says the schema is in use, or several groups collide | Another group is running. Wait for it to finish, then rerun the one you need. Never run two at once. |
| `db_reset` refuses | Check that both database names are `ecowealth_sneat_qa27`. Read the first error; do not add flags. `APP_ENV` is development, so `--allow-production` is not the fix. |
| `ECO_DB_NAME` is still set | Clear it (`Remove-Item Env:ECO_DB_NAME` or `unset ECO_DB_NAME`) before running any test group. It would point the harness at qa27. |
| A test group header says `schema ecowealth_sneat_qa27` | The config override was still active. Restore `app/config.local.php` (Part 6), run the demo reset in Part 3.3 again, and rerun the group. Tell the lead that qa27 was recreated. |
| `git status` shows a file under `system/` | A source, test or config file changed during the run. Stop and tell the lead; do not revert it yourself. |
| A known pre-existing test fails | The full suite has six known failures (`P23D-T6`, `P19A-T3`, `P20A-T3`, `P17A-T6`, and two `MemberDashboardLiveTest` cases). None is in the nine groups above; if one appears, save the output and tell the lead. |

---

## 10. What this run does not cover

- **The full suite** (`php tests/run.php`, 1956 cases) and **`tests/smoke.ps1`** are separate gates. The
  smoke script is stale (253 passed / 15 failed at 27E) and is **not** part of this run. Do not run it
  unless the lead asks.
- **The 27E HTTP read** (`manual-read-20261204.txt`) was made by the agent that wrote 27E. Your run is
  the second-person check the sign-off still needs; it does not replace or edit that transcript.
- **The live cutover** is a business event. It never runs on qa27 and is not part of this test.
- **The official sign-off sheet, phase log and implementation report** are the **lead's** to update.
  Your job is to produce the evidence and the 24 results.
