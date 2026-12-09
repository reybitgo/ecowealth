# EcoWealth go-live quick start (shared hosting)

This guide takes a beginner from the local build to a live site that accepts
registrations. It assumes this launch setup:

- Packages only. No products and no shop.
- Direct referral, indirect referral, Team Harvest and General Harvest are the
  only commissions.
- Registration works by registration code, or by a sponsor who pays from their
  e-wallet.
- No cron jobs yet.

Follow the steps in order. The full reference is [`deploy.md`](deploy.md); this
page is the short path.

---

## 1. What you need

| Item | Value |
|---|---|
| Hosting | Shared hosting with PHP 8.1+ (8.3 is best) and MySQL 8 or MariaDB |
| PHP extensions | `pdo_mysql`, `fileinfo`, `mbstring` |
| Web server | Apache or LiteSpeed with `.htaccess` and `mod_rewrite` |
| Domain | A domain or subdomain with HTTPS |
| Local copy | A working site at `http://localhost/ecowealth/system` |

The app needs no Node.js, Composer, SSH or background service.

---

## 2. Back up the local database

1. Open `http://localhost/phpmyadmin`.
2. Select your local database (usually `ecowealth_sneat`).
3. Choose **Export → Quick → SQL → Go** and save the file.

Keep this file. The reset in step 3 deletes members and business rows.

Also download `system/public/uploads/` if it holds images you want to keep.

---

## 3. Reset the local database

The reset keeps your settings, both staff accounts and the current catalogue.
It deletes every member and every business row.

```bash
cd system
php bin/db_reset.php --dry-run     # preview only, writes nothing
php bin/db_reset.php --clear-audit
```

Type the database name when the tool asks for it.

What the reset keeps:

- every setting (commission switches, payment accounts, harvest ladders)
- the `admin` and `superadmin` accounts and their passwords
- the catalogue you have now (a fresh install starts with 8 landing products,
  4 inactive starter rows and 2 packages)

What the reset deletes:

- all members, wallets, orders, carts, commissions, codes and audit rows

The General Harvest board is left **unarmed**, so you can still change its ten
amounts. Do that in step 4.

---

## 4. Configure the compensation plan

Sign in as `admin` and open `System → Settings`
(`/admin/settings`). Each card has its own **Save settings** button.

### 4.1 Packages

Open **Packages** (`/admin/packages`). For each package set:

- name, price and product value
- direct referral bonus (level 1)
- levels 2–10 amounts
- status **active**

The registration code and the e-wallet payment both use the package price.

### 4.2 Commissions

Open **Settings → Commissions** (`#settings-commissions`).

| Field | Value |
|---|---|
| Direct referral bonus | **On** |
| Indirect referral (unilevel) | **On** |
| Require an active sponsor | **On** |
| Unilevel depth (levels) | Your plan, 2–10 |
| Free standard registration | **Off** |

Free standard registration **off** is the key switch. It removes the free and
"activate later" modes. A visitor can then join only with a registration code,
and a signed-in sponsor can also pay from an e-wallet.

### 4.3 Commissions that stay off

On the Commissions menu, turn these off:

- **Repeat-purchase bonus** (no products)
- **Royalty bonus**
- **Product binary**
- **Package binary** (no binary in this plan; with both off, the registration
  form hides the binary placement block)

### 4.4 Team Harvest

Open **Commissions → Team Harvest bonus**
(`#settings-commissions-team-harvest`).

1. Set **Direct members needed to qualify** and **Levels that pay**.
2. Fill the ten level amounts from your plan.
3. Leave the switch **off** for now. You turn it on online, after the queue is
   seeded.

### 4.5 General Harvest

Open **Commissions → General Harvest bonus**
(`#settings-commissions-general-harvest`).

1. Set the payable depth.
2. Fill the ten level amounts from your plan.

**Set the ten amounts now.** After the board is armed the amounts are frozen.
A business reset is the only way to change them later.

Do **not** press **Arm the board** yet.

### 4.6 Shop and business details

| Card | Value |
|---|---|
| Shop (`#settings-shop`) | **The shop is open for orders: off** |
| Products (`/admin/products`) | The 8 cards on the landing page: image, name, product line, pack size and text |
| General (`#settings-general`) | Site name and tagline |
| Accounts (`#settings-accounts`) | Your real receiving accounts |
| Payouts (`#settings-payouts`) | Your real payout methods |
| Transfers (`#settings-transfers`) | Optional; needed only for member-to-member sends |

With the shop off, **Shop**, **Cart** and **My orders** disappear from the
member menu. Admin **Orders** stays, but no order can be placed.

---

## 5. Export the reset database

1. In phpMyAdmin, select `ecowealth_sneat`.
2. Choose **Export → Quick → SQL → Go**.
3. Save the file as `ecowealth-golive.sql`.
4. If the export contains `CREATE DATABASE` or `USE`, remove those lines before
   you import. The online database has a different name.

---

## 6. Upload the files

Upload the contents of the project folder, not the whole repository.

```
index.php                  landing page (reads the product catalogue)
assets/                    landing page files
simulator.html             only if you keep its link in index.php
.htaccess

system/
  .htaccess
  app/                     all files and subfolders
  public/                  all files and subfolders
  storage/                 with .htaccess, empty logs/ and locks/
  bin/                     Harvest and cron scripts
```

Keep these hidden files:

- `.htaccess`
- `system/.htaccess`
- `system/app/.htaccess`
- `system/public/.htaccess`
- `system/public/uploads/.htaccess`
- `system/storage/.htaccess`

Do not upload:

| Item | Reason |
|---|---|
| `system/app/config.local.php` | Local database password; create a new one in step 8 |
| `public/reset.php` | A local reset tool; never goes live |
| `system/tests/`, `docs/`, `dmp/`, `backups/` | Development support |
| `system/storage/install.lock` and `*.log` | Local run files |
| Local `public/uploads/` images and proofs | Test data |
| `.git/`, `.github/`, `.vscode/`, `.freebuff/` | Development support |
| `system/database/database-export.sql` | Local dump |

Upload the empty upload folders too: `public/uploads/products/`,
`public/uploads/packages/` and `public/uploads/proofs/`.

For layout A the site sits at `https://example.com/ecowealth/system`.

---

## 7. Create and import the online database

1. In the hosting panel, open **Databases → MySQL Databases**.
2. Create a database and a user. Write down the host, name, user and password.
3. Open **phpMyAdmin** and select the new empty database.
4. Choose **Import**, pick `ecowealth-golive.sql`, select **Stop on error**, and
   press **Go**.
5. If the file is too large, export it as `.sql.gz` and import that.

Check the result in **SQL**:

```sql
SELECT (SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE()) AS tables,
       (SELECT COUNT(*) FROM settings)     AS settings,
       (SELECT COUNT(*) FROM users WHERE role = 'member') AS members,
       (SELECT COUNT(*) FROM reg_codes)    AS codes;
```

You should see **42 tables**, **0 members** and **0 codes**.

---

## 8. Create `config.local.php`

Create `system/app/config.local.php` on the server:

```php
<?php

declare(strict_types=1);

define('APP_ENV', 'production');
define('APP_URL', 'https://example.com');

define('DB_HOST', 'localhost');
define('DB_NAME', 'u123456_ecowealth');
define('DB_USER', 'u123456_ecowealth');
define('DB_PASS', 'paste-the-database-password');

/* Optional */
// define('APP_TIMEZONE', 'Asia/Manila');
// define('DB_TIMEZONE', '+08:00');
```

- `APP_URL` is the origin only. Do not add `/ecowealth/system`.
- Do not set `APP_DEBUG`.
- Do not set `DB_RESET_ENABLED`.
- Do not define `APP_BASE_URL`.

---

## 9. Set PHP, permissions and HTTPS

1. Set PHP to **8.3** and enable `pdo_mysql`, `fileinfo` and `mbstring`.
2. Set `upload_max_filesize = 10M`, `post_max_size = 12M` and
   `max_execution_time = 60`.
3. Set these folders to **755**:
   - `system/storage/`
   - `system/storage/logs/`
   - `system/storage/locks/`
   - `system/public/uploads/`
   - `system/public/uploads/products/`
   - `system/public/uploads/packages/`
   - `system/public/uploads/proofs/`
4. Install the free SSL certificate and force HTTPS.

---

## 10. Sign in and change the passwords

1. Open `https://example.com/ecowealth/system`.
2. Sign in as `superadmin`.
3. Open **Profile → Change password** and set a new password.
4. Sign out. Sign in as `admin` and change that password too.

The online staff accounts keep the local passwords until you change them. Do
this before you give out any code.

---

## 11. Seed and arm Harvest, then switch the streams on

Sign in as **superadmin**. Open **Settings → Commissions → Harvest go-live**
(`#harvest-go-live`).

Press in this exact order:

1. **Seed the queue**. Type `SEED`.
2. **Arm the board**. Type `ARM`.
3. Open the **General Harvest bonus** card and turn its switch **on**.
4. Open the **Team Harvest bonus** card and turn its switch **on**.

Rules to remember:

- Both actions record a baseline. Anything already complete at that moment is
  never paid.
- Only a superadmin can seed or arm.
- The General Harvest stream must not be switched on before the board is armed.
- After arming, the ten General Harvest amounts are frozen.

With no members, the queue starts at 0 positions. That is correct. Positions
grow as members qualify.

---

## 12. Create the first registration codes

1. Open **Admin → Codes** (`/admin/codes`).
2. Press **Generate**.
3. Choose the package, the quantity, the price per code and an expiry date.
4. Save. The codes use the `ABCD-EFGH-JKLM` format.

Give each buyer one code and their sponsor's username or referral code.

A code joins the buyer under the sponsor they type. If the field is left blank,
the buyer joins under the primary admin account.

---

## 13. Test the live registration

Use a private browser window.

### Code registration

1. Open `https://example.com/ecowealth/system/register`.
2. Confirm the only mode offered is **Registration code**.
3. Enter a sponsor, a new username, email and password, then the code.
4. Submit.

The member is active at once and receives the code's package. Check:

- **Admin → Members**: the new member is active with the package.
- **Admin → Commissions**: the direct and indirect awards exist or show why a
  level was skipped.
- **Admin → Codes**: the code now shows `used`.

### E-wallet registration

1. Sign in as a member with money in the e-wallet.
2. Open **Register** from the sidebar.
3. Choose **E-wallet**, pick the package and pay.

The sponsor needs e-wallet money first. An admin can credit it in
**Admin → E-wallet monitor → a member → top up**. Registration spends
non-withdrawable money first, so a top-up works.

The test member stays in the database. Use a real first member, or reset the
database before launch if you must remove it.

---

## 14. Clean up before you announce the site

- [ ] Delete `public/install.php` if you uploaded it.
- [ ] Confirm `public/reset.php` is not on the server.
- [ ] Delete `database/install.sql` if you uploaded it.
- [ ] Confirm `config.local.php` is not readable over the web.
- [ ] Confirm `system/storage/` and `system/public/uploads/` are not listable.
- [ ] Confirm no demo user exists:
      `SELECT COUNT(*) FROM users WHERE username IN ('juan','maria','peter','sarah','david');`
      must return `0`.
- [ ] Export a fresh database backup and save it offline.
- [ ] Keep `APP_ENV=production`.

---

## 15. What does not run without cron

Nothing blocks registration. These jobs stay idle until you add cron:

| Job | Effect now |
|---|---|
| Shop expiry and order auto-complete | No orders can be placed, so nothing to do |
| Transfer limit reset | Only matters when members use **Send funds** |
| Month closes (repeat-purchase, Royalty) | Both streams are off |
| Harvest catch-up | Run by hand if the settings card shows an unsettled backlog |

When you add cron, follow [`cron.md`](cron.md).

---

## 16. Quick checks after go-live

- [ ] `https://example.com/ecowealth/system` shows the login page.
- [ ] CSS and JavaScript load.
- [ ] `superadmin` and `admin` sign in with the new passwords.
- [ ] Settings → Commissions shows Direct and Indirect on, free registration off.
- [ ] Harvest go-live shows **Seeded** and **Armed**.
- [ ] Team Harvest and General Harvest switches are on.
- [ ] One code registration works and creates an active member.
- [ ] The member menu has no **Shop**, **Cart** or **My orders**.
- [ ] The database backup is saved offline.
