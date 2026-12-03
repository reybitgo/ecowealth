# QA26-24 — the runbook read cold, and the bundle check

**Date:** 2026-12-03 · **Reader:** the QA tester (did not write Phase 26) · **Build:** `4aa828f`
**Section:** `docs/runbook.md` → **The launch (Phase 26F) — the go-live order** (line 314), read once
cold, without asking the author. The manual-arm section that follows it was read too, because the
launch section names it as the repair path.

## 1. The committed bundle is current

```text
$ php bin/build_install_sql.php --check
(no output)
EXIT:0
```

The committed `system/database/install.sql` matches its sources. Transcript: `12-build-check.txt`.

## 2. The five commands the guide names

```text
$ ls bin/general_harvest_launch.php bin/general_harvest_catchup.php bin/harvest_queue_seed.php \
     bin/wallet_reconcile.php bin/general_harvest_arm.php
system/bin/general_harvest_arm.php
system/bin/general_harvest_catchup.php
system/bin/general_harvest_launch.php
system/bin/harvest_queue_seed.php
system/bin/wallet_reconcile.php
```

All five exist.

## 3. Every command the section names exists

| Named in the launch section | Exists | How it was confirmed |
|---|---|---|
| `cd C:\laragon\www\ecowealth\system` | yes | path present on this machine |
| `php bin\harvest_gate_audit.php` | yes | `system/bin/harvest_gate_audit.php` |
| `php bin\general_harvest_launch.php --dry-run` | yes | script present; `--dry-run` declared in `getopt('', ['dry-run','json','quiet','help'])` (line 66) |
| `php bin\general_harvest_launch.php` | yes | same script, write path |
| `php bin\wallet_reconcile.php` | yes | `system/bin/wallet_reconcile.php` |
| `php bin\general_harvest_catchup.php --doctor` | yes | `--doctor` documented at line 31 of the script |
| `bin\harvest_queue_seed.php --dry-run` (refusal row `seed_blocked`) | yes | `--dry-run` in the script's parser |
| `bin\harvest_queue_seed.php --legacy` (refusal row `legacy_gate`) | yes | `--legacy` in the script's parser |
| `bin\harvest_queue_seed.php --force` (refusal row `seed_blocked`) | yes | `--force` in the script's parser |
| `setting_set general_harvest_enabled 1` (drill step 7) | yes | a settings action, not a binary |
| the superadmin switch, `Settings → Commissions → General Harvest` | yes | `#settings-commissions-general-harvest` in `app/views/admin/settings/index.php:397` and `_tabs.php:61`; partial `_general_harvest.php` |
| the **Harvest go-live** card (`/admin/settings`) | yes | `app/views/admin/settings/_harvest_go_live.php` |
| `Admin → Members → Team Harvest queue`, `Admin → Commissions → Team Harvest`, `Admin → Reports → Team Harvest bonus` | yes | menu entries named in the runbook's own checks; the Team Harvest queue page is exercised by QA26-23 |

## 4. Every path and object it names exists

- **Paths:** `system/` (the `cd`), and the views behind the two settings cards above. The launch
  section's rollback and proof SQL name only database objects, checked below.
- **Tables:** `general_harvest_awards`, `general_harvest_board` and `harvest_queue` all exist in
  `ecowealth_sneat_qa26` (42-table bundle).
- **Columns:** `general_harvest_awards` has `level`, `seq`, `id` (the section's
  `SELECT level, COUNT(*), MIN(seq), MAX(seq) … GROUP BY level` resolves);
  `general_harvest_board` has `id`, `baseline_n`, `armed_at`, `armed_by`, `ladder_hash`,
  `settled_n`, `updated_at` — every column in the section's rollback `UPDATE` and in
  `SELECT * FROM general_harvest_board` resolves.
- **Refusal reasons:** all eight in the table exist in the code — `superadmin`
  (`GeneralHarvestException.php:173`), `enabled` (:46), `armed` (:60), `seed_blocked` (:191),
  `not_empty` (:209), `invalid_ladder` (:112), `not_gapless` (:94), `legacy_gate` (:158).
- **The gapless claim** (`COUNT(*) <> MAX(id)` on `harvest_queue`) names a table that exists and a
  column that is its primary key.
- **`boardTotal(N₀)`** and `N₀`/`settled_n` are the names the tested screens use (`N₀` was fixed in
  `074595e`); no path is implied.

## 5. No page or job says a free registration queues someone

The section's only statement on the point (runbook line 142) is the opposite:

> Since Phase 26C/26D the only live trigger is a successful package activation: a free registration
> queues nobody, and the buyer and their sponsor are evaluated at approval (spec §3).

The other registration mentions in the file agree: line 185–186 describe `--legacy` as the **old**
registration rule (positions are registration order and some members never bought) and call it a
defect to report, not a rule; line 194 says a registration while the seed had not run left the queue
unseeded, which is why the seed must run first; line 212 says the award is written at a
**qualification event** (a level completed by paid members), not at registration. The three screen
checks (QA26-21/22/23) saw the same wording on the rendered pages.

## 6. Anything that does not match the file just read

Nothing. The section is self-consistent with the build:

- the guide expects `42ec994` or later — HEAD is `4aa828f`, which has `42ec994` as an ancestor;
- the section's heading is **Phase 26F**, the same phase as this pack;
- every command, flag, path, table, column and refusal reason it names is present.

## QA26-24 result

| QA26-24 | ☑ Pass ☐ Fail ☐ Blocked |
|---|---|

Evidence: `12-build-check.txt` (bundle check) and this file (the cold read).
