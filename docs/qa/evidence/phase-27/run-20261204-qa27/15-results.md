# Independent QA run — run-20261204-qa27 — results

The 24-row check table and its summary are filled in at S36 (§7). This file opens with the §6
housekeeping note, which is the evidence cell S35 names.

## S35 — put the application back (§6)

Run on 2026-12-05 at 10:04, branch `p27-sweep`, HEAD `f4c1944`, tree clean before the slice.

### 1. The private window

The private window that carried `superadmin` from S16 through S29 belonged to an earlier session. It
is not attached to this session's browser panel — `preview_status` reports no tabs — so this slice did
not close it and no QA tab was reopened. What §6 exists to guarantee is that the application stops
answering on qa27, and steps 2–4 verify that on the app itself. **Note for the lead:** if that window
is still on the desktop, it holds a session on a schema the app no longer points at; closing it is a
click on the tester's own browser, not something this run can do.

### 2. No qa27 line in `app/config.local.php`

`app/config.local.php.qa-backup` (the S16 copy, sha256 `2bb8da3a…`) was put back in place:

```text
$ cd system
$ diff app/config.local.php.qa-backup app/config.local.php      # before the restore
25a26,28
> 
> /* ---------- QA 27 scratch schema (temporary, S16) ---------- */
> defined('DB_NAME') || define('DB_NAME', 'ecowealth_sneat_qa27');
$ cp app/config.local.php.qa-backup app/config.local.php
$ diff app/config.local.php.qa-backup app/config.local.php && echo IDENTICAL
IDENTICAL
$ grep -n qa27 app/config.local.php || echo "NO MATCH (grep exit 1)"
NO MATCH (grep exit 1)
$ php -r "require 'app/config.php'; echo 'DB_NAME=', DB_NAME, PHP_EOL, 'APP_PHASE=', APP_PHASE, PHP_EOL;"
DB_NAME=ecowealth_sneat
APP_PHASE=27
```

The pre-restore diff was exactly the three S16 lines and nothing else, so the restore is byte for byte
the development copy: `DB_NAME` resolves to `ecowealth_sneat` again and `APP_PHASE` is still `27`.

### 3. The backup is gone

```text
$ rm app/config.local.php.qa-backup
$ ls app/config.local.php.qa-backup || echo "backup gone"
backup gone
```

`app/config.local.php*` now matches one file. The `.gitignore` line that covered the backup is left in
place — it is inert — and no credential-bearing copy of the local config remains in the working tree.

### 4. The normal app, opened once

```text
$ curl -s -o /dev/null -w "status=%{http_code} url=%{url_effective}\n" http://localhost/ecowealth/system/login
status=200 url=http://localhost/ecowealth/system/login
```

Opened once in this session's Local browser as a fresh, signed-out tab: `http://localhost/ecowealth/system/login`,
title **Sign in | EcoWealth**, the standard sign-in card (Email or Username, Password, Remember me, the
demo-account hint and **Create an account**). Nothing was typed or submitted, so the load wrote no
session, no audit row and no database row. With `DB_NAME` back to `ecowealth_sneat`, which holds its 42
tables, the app is on the development copy; the login page is exactly the screen a signed-out visitor
gets, and it is not qa27.

### 5. qa27 left in place for the lead

Read only, at 10:04:

```text
ecowealth_sneat_qa27   42 tables · 7 users (2 staff + the 5 demo members)
team_harvest_enabled   1        general_harvest_enabled  0
team_harvest_ledger_since      2026-12-04 13:10:20
harvest_queue          1 row    team_harvest_awards      0 rows
audit_log              6 rows
```

The scratch schema is untouched: maria's position #1 is still queued, the baseline, the gate, the
depth and both switches are as the run left them, and the audit log still ends at S23's two rows. It is
not dropped — §6.5 leaves it to the lead.
