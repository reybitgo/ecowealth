# Independent QA run — run-20261204-qa27 — results

Phase 27 (Team Harvest copy pass, released at 27E), manual QA on the scratch schema
`ecowealth_sneat_qa27`. Slice plan: [`../../../phase-27-manual-qa-slices.md`](../../../phase-27-manual-qa-slices.md);
authoritative guide: [`../../../phase-27-manual-qa-beginner.md`](../../../phase-27-manual-qa-beginner.md).

All twenty-four checks below are **Pass**. There are no **Fail** and no **Blocked** rows, so the
"cause and evidence for every non-pass" rule has nothing to describe; the notes after the table carry
what a reader of a clean sheet should still know (one finding outside the twenty-four, the build
deviation, and the private window S35 could not close).

## Results by check

| Check | What it proves | How you ran it | Result | Evidence |
|---|---|---|---|---|
| QA27-01 | The matrix footnote names the package gate and says no purchase fills a slot | `TeamHarvestCopy`, `TeamHarvestMemberView`, screen 2 | Pass | `01-copy-guard.txt` (4 / 0), `02-member-cards.txt` (19 / 0), `QA27-M1-2-earnings-queued.png` |
| QA27-02 | The progress card names a paid package and the approval | `TeamHarvestMemberView`, screen 1 | Pass | `02-member-cards.txt`, `QA27-M1-1-earnings-notqueued.png` |
| QA27-03 | The queued card names the package approval, not registration | `TeamHarvestMemberView`, screen 2 | Pass | `02-member-cards.txt`, `QA27-M1-2-earnings-queued.png` |
| QA27-04 | The dashboard tile agrees with the earnings card | `TeamHarvestMemberView`, screen 3 | Pass | `02-member-cards.txt`, `QA27-M1-3a-dashboard-notqueued.png`, `QA27-M1-3b-dashboard-queued.png` |
| QA27-05 | The FAQ's two answers name the paid package | `TeamHarvestMemberView`, screen 1 | Pass | `02-member-cards.txt`, `QA27-M1-1-earnings-notqueued.png` |
| QA27-06 | The admin member card names the approval and keeps its two counts distinct | `TeamHarvestAdminView`, screen 5 | Pass | `03-admin-cards.txt` (23 / 0), `QA27-M1-5a-member-notqualified.png`, `QA27-M1-5b-member-queued.png` |
| QA27-07 | The queue card names active buyers, empty and populated | `TeamHarvestAdminView`, screen 4 | Pass | `03-admin-cards.txt`, `QA27-M1-4a-queue-empty.png`, `QA27-M1-4b-queue-populated.png` |
| QA27-08 | The admin report agrees with the queue card | `TeamHarvestAdminView`, screen 6 | Pass | `03-admin-cards.txt`, `QA27-M1-6a-report-empty.png`, `QA27-M1-6b-report-populated.png` |
| QA27-09 | The label, range and value are unchanged | `TeamHarvestConfiguration`, `SettingsPage`, screen 7 | Pass | `04-settings-labels.txt` (25 / 0 and 10 / 0), `QA27-M1-7-settings.png` |
| QA27-10 | The settings hint names the paid package | `TeamHarvestConfiguration`, screen 7 | Pass | `04-settings-labels.txt`, `QA27-M1-7-settings.png` |
| QA27-11 | The depth hint and the depth rule are unchanged | `TeamHarvestConfiguration`, screen 7 | Pass | `04-settings-labels.txt`, `QA27-M1-7-settings.png` |
| QA27-12 | The three operator documents name active buyers | `TeamHarvestRelease`, `Select-String` read | Pass | `11-release.txt` (4 / 0), `13-docs-cold-read.txt` (9 hits, 0 hits for the old wording) |
| QA27-13 | A registration queues nobody | `HarvestQueue` | Pass | `05-engine-regression.txt` (32 / 0) |
| QA27-14 | An activation approval queues the buyer and the sponsor, ancestor first | `HarvestQueue`, `GeneralHarvestTrigger`, screen 4 | Pass | `05-engine-regression.txt`, `06-trigger.txt` (7 / 0), `QA27-M1-4b-queue-populated.png` (maria #1, `activation`) |
| QA27-15 | An upgrade queues nobody | `GeneralHarvestTrigger` | Pass | `06-trigger.txt` |
| QA27-16 | A queued member cannot be deleted; suspension is the path | `HarvestQueueGuard` | Pass | `05-engine-regression.txt` (2 / 0) |
| QA27-17 | The doctor is green; the two off/unseeded warnings are expected | `team_harvest_catchup --doctor` | Pass | `09-gate-commands.txt` (nine `[ OK ]`, `EXIT:0`, two expected warnings) |
| QA27-18 | `wallet_reconcile` exits 0 and the Team section is clean | `wallet_reconcile` | Pass | `09-gate-commands.txt` (nine sections `OK`, `EXIT:0`) |
| QA27-19 | The guard is red on the 26H tree and green now | `TeamHarvestCopy` + red transcript | Pass | `14-guard-and-sweep.md` (red: `1952fa8`, 4 / 1 / 3), `01-copy-guard.txt` (green 4 / 0) |
| QA27-20 | The sweep covers every Team surface; General is out of scope | sweep transcript | Pass | `14-guard-and-sweep.md` (9 hits split 5 / 2 / 2, four lists, two `_general_*` out of scope) |
| QA27-21 | `APP_PHASE` is 27 and the five guards assert it | `TeamHarvestRelease`, `php -r` | Pass | `11-release.txt` (`P27E-T1`, 4 / 0), `12-release-read.md` (printed `27`) |
| QA27-22 | `p27e-release` exists on the record commit; the tree is docs-only | `git tag`, `git status` | Pass | `12-release-read.md` (`p27e-release` = `c8d031d`, tree clean, build deviation recorded) |
| QA27-23 | The sign-off row is signed and cites D-27-1 and D-27-2 | sign-off read | Pass | `12-release-read.md` (☑ Yes, D-27-1 = A / D-27-2 = A, 22 facts, 0 missing) |
| QA27-M1 | The eight screens say the same words as the cards | browser, qa27 | Pass | `QA27-M1-1-earnings-notqueued.png`, `-2-earnings-queued.png`, `-3a-dashboard-notqueued.png`, `-3b-dashboard-queued.png`, `-4a-queue-empty.png`, `-4b-queue-populated.png`, `-5a-member-notqualified.png`, `-5b-member-queued.png`, `-6a-report-empty.png`, `-6b-report-populated.png`, `-6c-ledger.png`, `-7-settings.png`, `-7-activation.png`, `QA27-M1-8-register-scan.md` |

## Summary

```text
Tester (not the phase author): independent QA pass, agent-run on the owner's machine
Date: 2026-12-04 (Parts 1–4) and 2026-12-05 (Parts 5–7)
Schema: ecowealth_sneat_qa27
Commit under test: 928b833 (tag p27e-release = c8d031d), docs-only trail to e40f554
Automated groups:  Copy 4/4  Member 19/19  Admin 23/23  Config 25/25  Settings 10/10
                   Queue 32/32  Guard 2/2  Trigger 7/7  Release 4/4
Screen checks:     QA27-M1 8/8 screens
Totals:            24 / 24 passed   0 failed   0 blocked
Evidence folder:   docs/qa/evidence/phase-27/run-20261204-qa27/
```

126 of 126 automated cases passed, every group with `Failed: 0` and exit code 0.

## Notes a clean sheet should still carry

- **One finding, outside the twenty-four.** S27's read of `/admin/members/4` found the *General
  Harvest* ladder printing `Warning: Undefined array key "percent"` ten times at
  `app/views/admin/members/_general_harvest.php:227` (the service supplies `progress`, the view read
  `percent`). It is the General Harvest tab, not one of the eight screens and not Team Harvest copy, so
  it changes no row above; it was recorded for the lead and fixed separately in `f86e375`, and S28
  onwards ran on that HEAD. `P21E-T9` now asserts a full level at 100%.
- **Build deviation.** HEAD at S01 was `928b833`, three commits past `p27e-release` (`c8d031d`): the
  beginner guide itself plus two documentation/test commits. The non-documentation files changed since
  the tag are three `tests/Cases/*ReleaseTest.php` files and `tests/smoke.ps1`, none of them one of the
  nine Part 2 groups. `00-environment.txt` records this; the tag is a strict ancestor of every HEAD the
  run used.
- **The private window (S35).** The window that carried `superadmin` from S16 to S29 belonged to an
  earlier session and was not attached to the session that ran §6, so S35 could not close it from the
  run's browser tools; the app-facing half of §6 is done (no qa27 override, backup gone, the normal app
  loads signed out). One click on the tester's own browser closes it if it is still open.
- **`ecowealth_sneat_qa27` is left in place** for the lead's review and was not dropped: 42 tables,
  7 users (2 staff + the 5 demo members), `team_harvest_enabled 1` / `general_harvest_enabled 0`,
  baseline `2026-12-04 13:10:20`, `harvest_queue` 1 row (maria #1, `activation`), `team_harvest_awards`
  0 rows, `audit_log` 6 rows ending at S23's `code.redeem` and `member.activate`.
- **Exactly one write on qa27.** S17's Team Harvest switch (`0`→`1`) is the only change the run made to
  the scratch schema; everything else was read. The queue's single position came from david's own
  approval in S23 through the app, not from a hand-inserted row.
- **Machine noise, not findings.** S05's transcript opens with two `session_start()` warnings from
  `app/auth.php:44` (a temp save path already removed); the group still ran 25 / 25 `EXIT:0`. On
  Windows PowerShell 5.1 the guide's zero-hit `Select-String` exits 0 rather than 1; the pass condition
  is no output, and S33 got none.
- **The sign-off row was read, not edited.** `docs/qa/sign-off-sheet.md:1889` already shows Phase 27
  ☑ Yes, countersigned 2026-12-04; its sha256 was unchanged by S32. Editing it stays with the lead.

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

Opened once in the session's Local browser as a fresh, signed-out tab:
`http://localhost/ecowealth/system/login`, title **Sign in | EcoWealth**, the standard sign-in card
(Email or Username, Password, Remember me, the demo-account hint and **Create an account**). Nothing
was typed or submitted, so the load wrote no session, no audit row and no database row. With `DB_NAME`
back to `ecowealth_sneat`, which holds its 42 tables, the app is on the development copy; the login
page is exactly the screen a signed-out visitor gets, and it is not qa27.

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
