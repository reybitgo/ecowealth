# Deploy Upline Support to Hostinger

This guide deploys the Upline Support feature (Phase 30) to the live Hostinger site. It is based on:

- Deployed database snapshot: `backups/u938213108_ecw2_db (1).sql` (live database `u938213108_ecw2_db`).
- Deployed system files snapshot: `backups/system-pre-upline-support.zip`.
- Current source tree: `system/` after the Phase 30 QA and smoke work (2026-12-20).

The change adds 11 new files, changes 36 files and adds one database migration, `033_upline_support.sql`. The new feature ships **off**. A normal deployment moves no money and adds no cron job.

---

## 1. Before you start

1. Back up the live database. In Hostinger, open **Databases → phpMyAdmin**, select `u938213108_ecw2_db`, choose **Export → Quick → SQL**, and save the dump.
2. Download the live `system` folder, or keep `backups/system-pre-upline-support.zip` as the code rollback copy.
3. Check that `app/config.local.php` and `public/uploads/` are on the server. Do not overwrite them.
4. Set `<app>` to the live folder that holds `app/`, `public/`, `database/` and `bin/`.

The backup ZIP stores `<app>` as the top-level folder `system/`. For example, if the ZIP was extracted in `public_html/`, then `<app>` is `public_html/system`. If the site uses Layout A from `docs/deploy.md`, `<app>` is `public_html/ecowealth/system`.

Use the paths in this guide relative to `<app>`. Do not upload a second `system/` folder inside `<app>`, or the files will land in `<app>/system/...` and will not run.

Optional: set `maintenance_mode = 1` in **Admin → Settings → General** during the change window. Admins can still sign in. Set it back to `0` after the checks in section 6.

### Current live database state

The backup dump shows:

- 42 tables.
- 90 settings.
- 2 packages (IDs 203 and 204).
- 13 commissions.
- 11 `ewallet_ledger` rows.
- Migrations `031_product_landing_fields.sql` and `032_bonus_toggles_realtime.sql` are already applied.
- No Upline Support columns, tables, setting or enum value exist yet.

Do **not** run migrations `001`–`032`. Do **not** import `database/install.sql` into the live database. That bundle is fresh-install only.

---

## 2. Run migration 033 first

**File to run:** `system/database/migrations/033_upline_support.sql` on database `u938213108_ecw2_db`.

Run the migration before you upload the new PHP files. The migration is additive. The old code ignores the new columns, tables, setting and enum value. This order prevents new pages from querying columns before they exist.

### How to run it in phpMyAdmin

1. Open Hostinger **Databases → phpMyAdmin**.
2. Select database `u938213108_ecw2_db`.
3. Open **Import**.
4. Choose the local file `<project>/system/database/migrations/033_upline_support.sql`.
5. Keep **Stop on error** enabled and click **Go**.
6. Confirm that phpMyAdmin reports success.

You can also paste the file contents into the **SQL** tab and click **Go**.

If the host gives you SSH, run:

```bash
mysql -u <db_user> -p u938213108_ecw2_db < /path/to/system/database/migrations/033_upline_support.sql
```

### What the migration changes

- `packages`: adds `upline_support_enabled` (default `0`), `upline_support_levels` (default `3`) and `upline_support_min_directs` (default `3`).
- Creates `package_upline_support_levels`: the 1–10 ladder for each package.
- Creates `upline_support_awards`: the award ledger.
- `commissions`: adds `upline_support_processed_at` and `upline_support_total` (default `0.00`).
- Stamps every existing commission once as processed with `0.00`. This prevents backfill. Old commissions never pay Upline Support.
- `ewallet_ledger.ref_type`: appends `'upline_support'` as the last enum value.
- `settings`: inserts `upline_support_enabled = '0'`.
- Seeds the default ladder `10 / 5 / 2 / 0 / 0 / 0 / 0 / 0 / 0 / 0` for each existing package that has no ladder rows.

The migration moves no money. Both the global switch and every package switch stay off.

The migration is idempotent. A second run does not repeat the one-time commission stamp and does not overwrite an edited ladder. It is safe to run again if needed.

### Expected database result

These results were checked on a scratch copy of the backup dump. Run the migration twice there without errors.

| Check | Expected result for the backup snapshot |
|---|---:|
| Tables in the database | 44 |
| Settings rows | 91 |
| `settings.upline_support_enabled` | `0` |
| `packages` rows with default switches and values | 2 of 2 |
| `package_upline_support_levels` rows | 20 |
| Non-zero ladder rows | 6 (three per package) |
| Ladder for packages 203 and 204 | Level 1 = `10.000`, level 2 = `5.000`, level 3 = `2.000`, levels 4–10 = `0.000` |
| `upline_support_awards` rows | 0 |
| `commissions` rows | 13 |
| Commissions stamped with `upline_support_processed_at` and total `0.00` | 13 |
| `ewallet_ledger` rows | 11 (unchanged) |
| `ewallet_ledger.ref_type` enum | Ends with `'upline_support'` |

If live traffic created more rows after the backup date, the row counts can be higher. The switch and ladder defaults must still match.

Run these queries in phpMyAdmin after the import:

```sql
SELECT COUNT(*) AS tables_count
FROM information_schema.tables
WHERE table_schema = DATABASE();                         -- 44 on the backup snapshot

SHOW TABLES LIKE 'package_upline_support_levels';        -- 1 row
SHOW TABLES LIKE 'upline_support_awards';                -- 1 row
SHOW COLUMNS FROM packages LIKE 'upline_support_%';      -- 3 columns

SELECT COUNT(*) AS packages,
       SUM(upline_support_enabled = 0) AS packages_off
FROM packages;                                            -- 2, 2 on the backup snapshot

SELECT COUNT(*) AS ladder_rows,
       SUM(percent <> 0) AS nonzero_rows
FROM package_upline_support_levels;                       -- 20, 6 on the backup snapshot

SELECT package_id, level, percent
FROM package_upline_support_levels
ORDER BY package_id, level;                               -- 203 and 204: 10, 5, 2, then 0

SELECT COUNT(*) AS awards_rows
FROM upline_support_awards;                               -- 0

SELECT key_name, value
FROM settings
WHERE key_name = 'upline_support_enabled';                -- value 0

SELECT COUNT(*) AS commissions,
       SUM(upline_support_processed_at IS NOT NULL
           AND upline_support_total = 0.00) AS stamped_zero
FROM commissions;                                         -- 13, 13 on the backup snapshot

SELECT COUNT(*) AS ledger_rows
FROM ewallet_ledger;                                      -- 11 on the backup snapshot; unchanged

SHOW COLUMNS FROM ewallet_ledger LIKE 'ref_type';         -- enum ends with 'upline_support'
```

---

## 3. Files to upload

Upload the files below into `<app>/`. Overwrite existing files when asked. The list matches the difference between `backups/system-pre-upline-support.zip` and the current `system/` tree.

The app needs the PHP files under `app/` and `bin/wallet_reconcile.php` at runtime. The `README.md`, simulation script, install-bundle sources and database source files are not used by the live upgrade. Upload them too if you keep the server tree equal to the backup layout. Skip them only if the server uses a runtime-only tree.

Do not upload `app/config.local.php`, `public/uploads/`, `storage/` logs or locks, `tests/`, or local backup files.

### 3.1 New files to upload (11)

```text
app/Models/UplineSupportAward.php
app/Services/UplineSupportService.php
app/views/admin/commissions/_upline_support.php
app/views/admin/commissions/_upline_support_rows.php
app/views/admin/members/_upline_support.php
app/views/admin/packages/_upline_support.php
app/views/admin/reports/_upline_support.php
app/views/member/dashboard/_upline_support.php
app/views/member/earnings/_upline_support.php
bin/upline_support_sim.php
database/migrations/033_upline_support.sql
```

Notes:

- `app/Models/UplineSupportAward.php` and `app/Services/UplineSupportService.php` hold the award model and the engine.
- The seven view files add the admin ledger, member statement, package card, report, member dashboard tile, admin member panel and live fragments.
- `bin/upline_support_sim.php` is the simulation tool. The live app does not call it.
- `database/migrations/033_upline_support.sql` is the migration from section 2. Uploading it to the server is optional because the app does not call it.

### 3.2 Changed files to upload (36)

```text
README.md
app/Controllers/AdminCommissionController.php
app/Controllers/AdminDashboardController.php
app/Controllers/AdminMemberController.php
app/Controllers/AdminPackageController.php
app/Controllers/AdminReportController.php
app/Controllers/AdminSettingsController.php
app/Controllers/DashboardController.php
app/Controllers/EarningsController.php
app/Models/Commission.php
app/Models/Package.php
app/Models/Report.php
app/Services/CommissionService.php
app/Services/DatabaseInstaller.php
app/Services/DatabaseResetService.php
app/Services/HealthService.php
app/Services/ReportService.php
app/Services/WalletService.php
app/helpers.php
app/views/admin/commissions/index.php
app/views/admin/dashboard/_commerce.php
app/views/admin/members/show.php
app/views/admin/packages/form.php
app/views/admin/reports/_nav.php
app/views/admin/reports/index.php
app/views/admin/settings/_commissions.php
app/views/member/dashboard.php
app/views/member/earnings.php
bin/build_install_sql.php
bin/wallet_reconcile.php
database/install.sql
database/install/footer.sql
database/install/header.sql
database/schema.sql
database/seeds/001_settings.sql
database/seeds/004_packages.sql
```

Notes:

- The controller, model, service, helper and view changes add the Upline Support switches, package card, engine trigger, statements, reports, dashboard cards, health row and wallet label.
- `bin/wallet_reconcile.php` adds the Upline Support reconciliation section.
- `bin/build_install_sql.php`, `database/install.sql`, `database/install/header.sql`, `database/install/footer.sql`, `database/schema.sql`, `database/seeds/001_settings.sql` and `database/seeds/004_packages.sql` update the fresh-install bundle. Never import `database/install.sql` into the live database.
- `README.md` is documentation only.

### 3.3 Upload method

1. Open Hostinger **Files → File Manager** or connect with FTP.
2. Open `<app>/`.
3. Upload the files and keep the folder structure under `app/`, `bin/` and `database/`.
4. If you upload a ZIP, build it so its root contains `app/`, `bin/`, `database/` and `README.md` directly, then extract it inside `<app>/`. Do not extract a second `system/` folder inside `<app>/`.
5. Check that `app/config.local.php` is still the server copy and was not replaced.
6. Clear the Hostinger/LiteSpeed cache. Clear PHP OPcache too if the plan provides it.

### 3.4 Other difference in the current tree (not part of Upline Support)

The current tree also has `public/cron/test_cron.php`. The old backup has `public/cron/_test_cron.php` with the same content under the old name. This is a temporary cron test endpoint from the live Hostinger setup. Upline Support does not use it.

- Delete `public/cron/_test_cron.php` from the server.
- Upload `public/cron/test_cron.php` only if you still need to test cron. Delete it after the test.
- Do not include this file in the Upline Support count.

---

## 4. Deployment checks

After the upload, confirm the following in the browser:

1. Sign in as an admin.
2. Open **Admin → Settings → Commissions** (`/admin/settings`). The **Upline Support** switch is present and **unticked**.
3. Open **Admin → Commissions → Upline Support** (`/admin/commissions?ledger=upline_support`). The page opens with no awards.
4. Open **Admin → Reports** and **Admin → Audit**. Both pages render without errors.
5. Open **Admin → Reports → Finance health**. The **Upline Support stream** row is present and reports the stream off and clean.
6. Open the admin dashboard. The **Upline Support (30 d)** card shows `0.00`.
7. Open a member account and check `/earnings?ledger=upline_support`. The page opens without errors.
8. Check Hostinger **Advanced → Error Log** for new PHP errors.

If the host gives you SSH, run:

```bash
php <app>/bin/wallet_reconcile.php
```

It must exit `0` and print the Upline Support section. On a host without SSH, use the Finance health page and the checks above.

Set `maintenance_mode` back to `0` when the checks pass.

Keep both switches off until you are ready to use the feature. To enable the stream, set the package ladder and package switch, then follow `docs/runbook.md` §11 and `docs/admin-guide.md` §28. No new cron job is needed.

---

## 5. Rollback and disable

- **Keep the feature off:** leave `upline_support_enabled` at `0`. Existing commissions stay stamped with `0.00`; no awards or wallet credits are written.
- **Turn it off after enabling:** untick **Upline Support** in **Admin → Settings → Commissions** and save. To stop one package only, turn off **Upline Support enabled** on that package. Existing awards and wallet credits stay.
- **Roll back the code:** upload the old files from `backups/system-pre-upline-support.zip` or your pre-deploy copy. The schema is additive. Old code ignores the new tables and columns and never writes `upline_support`.
- **Keep the schema:** do not drop `package_upline_support_levels`, `upline_support_awards`, the new columns or the enum value on the live database without a full backup.
- **No backfill:** turning the switch on later never pays old commissions. Migration 033 already stamped them as processed with `0.00`.

---

## 6. Summary checklist

- [ ] Took a fresh live database backup and kept a copy of the live files.
- [ ] Confirmed database `u938213108_ecw2_db` has no Upline Support tables or columns before the run.
- [ ] Ran only `033_upline_support.sql` on `u938213108_ecw2_db`.
- [ ] Confirmed 44 tables, 91 settings, 20 ladder rows, 13 existing commissions stamped `0.00`, and `upline_support_enabled = '0'`.
- [ ] Uploaded the 11 new files and 36 changed files to `<app>/`.
- [ ] Kept the server `app/config.local.php` and `public/uploads/` unchanged.
- [ ] Deleted `public/cron/_test_cron.php`; handled `public/cron/test_cron.php` as needed.
- [ ] Cleared the host cache and PHP OPcache.
- [ ] Confirmed the admin settings switch, admin ledger, reports, health row and member statement page load.
- [ ] Ran `wallet_reconcile.php` if SSH is available; it exited `0`.
- [ ] Checked the Hostinger error log for new errors.
- [ ] Set `maintenance_mode` back to `0`.
