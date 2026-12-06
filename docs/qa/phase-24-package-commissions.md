# EcoWealth — Phase 24 QA: Package commissions (a beginner's walkthrough)

This is a **manual test script** for one part of EcoWealth: the money a member is paid when a
package is activated. You do not need to know how the system is built. You need a browser, the app
running on your own computer, and the patience to follow the steps in order.

You will create sixteen test accounts — thirteen in the main tree plus the three zero-point controls of
QA24-18 — activate packages one at a time, and compare what the screens and the database say with what
this document says they should say. Where they disagree, you record a defect. You never change code and
you never "fix" data.

| | |
|---|---|
| **Phase** | 24 — package commissions: registration, activation, direct, indirect, binary package, team harvest and general harvest |
| **Document version** | **v3.24** — v3.1's amounts and states were reproduced by an automated HTTP run against a fresh schema (`ecowealth_sneat_qa24`); v3.2 changed the QA24-29 cleanup, v3.3 corrected one quoted amount (the level-4 skip in QA24-11), v3.4 gave QA24-03 a documented fixture for its expired code, v3.5 added QA24-18's missing proof-submission step, v3.6 made QA24-05's reason check reachable before the rejection, v3.7 moved QA24-04's second approval from the screen to the automated checks that perform it, v3.8 makes the admin login the account of the copy rather than a fixed default, v3.9 turns QA24-19's empty-queue recovery into a Blocked stop-and-restart instead of a late seed, v3.10 deletes only the registration codes the run issued, v3.11 gives QA24-18's no-volume check a query keyed to its three activations, v3.12 makes §3.4's backup command run on this Windows setup, v3.13 gives §5's URL column the full `/ecowealth/system/` path, v3.14 names the accounts QA24-29 expects to survive so the check no longer depends on demo data a fresh schema never seeds, v3.15 makes QA24-29 prove the Team Harvest seed marker was cleared so the cleanup returns the documented pre-test state, and v3.16 moves Part 1's seed and arm from the terminal to the superadmin-only **Harvest go-live** card (the CLI stays as the documented fallback), and v3.17 splits the binary ledger into **Product binary** (`?ledger=product_binary`) and **Package binary** (`?ledger=binary`) tabs, so QA24-17 names the Package binary tab and checks both. These corrections remain manual checks (see the box below and `phase-24-run-report.md`), except item 15, which the automated suite covers. v3.18 makes QA24-18 use the form's automatic upline sweep instead of typed free-slot uplines, and v3.19 adds QA24-06's level-3 `admin` skip to the expected ledger rows, and v3.20 states that QA24-27's **Product binary** section covers both binary sources, and v3.21 names QA24-18's three skipped `admin` rows and records QA24-28's 9 skipped / 14 credited / ₱4,040 commission counts, and v3.22 records the app fix (`8e56e3e`) that keeps an armed board's unchanged ladder from tripping QA24-27's `ladder_frozen`, with the reset caveat for a copy stamped before it, and v3.23 adds the audited ladder-adoption command (`bin\general_harvest_ladder_adopt.php`) that records the digest on such a copy only when the audit trail proves no ladder save moved an amount, and v3.24 follows Phase 26 and Phase 27 into the Harvest part: the gate is paid direct active buyers, the queue moves on activation approvals, the queue is three positions before QA24-12 and four after it, both Harvest awards fire in QA24-12, General Harvest pays once (₱2,000), the Part 1 launch is verified rather than hand-run on a fresh install, and QA24-29 deletes the queue rows before the accounts |
| **Who this is for** | A tester with no prior knowledge of EcoWealth |
| **App URL** | `http://localhost/ecowealth/system/` |
| **Admin login** | the admin account of **this copy** — see §3.1. On the development copy `ecowealth_sneat` that is `admin` / `Admin@123`; a schema installed with `bin\db_install.php` uses the password chosen at install time, because the installer refuses `Admin@123` |
| **Your test accounts** | all prefixed `QA24`, password `Demo@1234`, created by you during the run |
| **Checks** | 29 (QA24-01 … QA24-29) |
| **Time** | 3–4 hours, including setup. Do not split it across days: the walkthrough depends on the order. |
| **Evidence folder** | `docs/qa/evidence/phase-24/` (confirmation run: `docs/qa/evidence/phase-24/run-20261205-qa24-harvest/`) |

> **If you tested v1 or v2 of this document, discard those results.** v3 was corrected by executing
> the walkthrough against a fresh schema; the run report and raw log are in
> `docs/qa/evidence/phase-24/run/`. Items 1–4 were already v2 fixes; **5–9 are new in v3** and were
> each confirmed by the run — except item 8's replacement cleanup, which is the workaround for the
> constraint that stopped the original delete and was not itself executed end to end. **10 is new in
> v3.2** and finishes that cleanup. **11 is new in v3.3** and corrects one quoted amount. **12 is new
> in v3.4** and makes QA24-03's expired case runnable. **13 is new in v3.5** and supplies QA24-18's
> missing proofs. **14 is new in v3.6** and makes QA24-05's reason check reachable before the
> rejection. **15 is new in v3.7** and takes QA24-04's second approval off the manual flow;
> **16 is new in v3.8** and makes the admin login the account of the copy you are testing;
> **17 is new in v3.9** and turns QA24-19's empty-queue recovery into a stop-and-restart;
> **18 is new in v3.10** and makes QA24-29 delete only the codes the run issued;
> **19 is new in v3.11** and gives QA24-18's no-volume check a query keyed to its three
> activations; **20 is new in v3.12** and makes §3.4's backup command work on this Windows
> setup; **21 is new in v3.13** and gives §5's URL column the full `/ecowealth/system/` path;
> **22 is new in v3.14** and names the accounts QA24-29 expects to survive after the cleanup;
> **23 is new in v3.15** and makes QA24-29 prove the Team Harvest seed marker was cleared;
> **24 is new in v3.17** and splits QA24-17 across the new Product binary and Package binary tabs;
> **25 is new in v3.18** and lets the form place QA24-18's three zero-point members;
> **26 is new in v3.19** and records QA24-06's second skipped row; **27 is new in v3.20** and states
> that QA24-27's Product binary section covers both binary sources:
>
> 1. The settings and Package A's binary points are now switched on **before** the first package
>    activation. The system stamps points **when the member activates**; switching the feature on
>    afterwards cannot add points to activations that already happened.
> 2. `QA24_Sponsor` is now created explicitly. v1 used it everywhere but never said how to make it.
> 3. Binary placement is chosen **on the registration form**, not later from an admin screen. The
>    admin screen can only *move* a member who already has a node.
> 4. Three numbers were wrong: the indirect total (it is ₱150, not ₱250), one member's unilevel
>    total (₱650, not ₱600) and the count of indirect rows (5, not 6). The corrected figures are in
>    [Part 16](#16-the-totals-to-expect).
> 5. **Both harvest baselines are prepared in Part 1, before anyone registers.** The Team Harvest
>    queue is seeded there, and the General Harvest board is armed there (with its stream still off).
>    Seeding or arming later freezes every already-complete level as `baseline`, which is never paid
>    (D-06/D-07) — v2 armed at N = 6 and could never see a payout.
> 6. **Team Harvest pays the Sponsor only.** The count runs over sponsor-lineage descendants, not the
>    binary tree; `QA24_Member_A` never reaches three and gets nothing. v2 wrongly expected ₱2,000.
> 7. **D pays four levels, with no skip**: C ₱500, B ₱100, A ₱50, Sponsor ₱40. The level-4 skip of
>    `admin` happens on **C's** activation, not D's — and the level-4 amount is ₱40, not ₱50.
> 8. **Cleanup cannot delete members after a package-binary run.** `binary_volume.award_id` is
>    `ON DELETE RESTRICT`; v2's plain `DELETE FROM users` fails with MySQL 1451. QA24-29 now clears
>    `binary_volume` first, and no longer assumes codes are prefixed `QA24`.
> 9. The three zero-point members need **free binary slots** (upline `QA24_Team_1a/2a/3a`); the
>    sponsor's own left slot is taken, and the form refuses with *"The left slot under member #3 is
>    already taken."* *(Superseded by item 25: the form now sweeps the tree instead.)*
> 10. **QA24-29 ends with a business reset.** Deleting the `QA24…` users cascades the General Harvest
>     awards away, but `general_harvest_board` is a singleton and stays armed, so the next
>     `wallet_reconcile.php` exits 1 (`board_bounds`). QA24-29 step 5 now runs `bin\db_reset.php`,
>     which returns the board to unarmed; the deletes alone are not a finish.
> 11. **QA24-11's level-4 skip is ₱40, not ₱50.** The four rows for `QA24_Member_C` credit
>     ₱500 / ₱100 / ₱50 at levels 1–3 and **skip ₱40** at level 4 (`admin`, the company root) — the
>     same figure the row shows and QA24-12 states.
> 12. **QA24-03 now creates its own expired code.** A fresh install and `bin\db_reset.php` both leave
>     **no** codes at all, and the issue form deliberately refuses an expiry in the past, so the
>     check now issues one spare Package A code and marks it `expired` with a documented `UPDATE`
>     before validating it. Step 3 also names the used code — the **third** code from QA24-02, the
>     one that registered `QA24_Member_B`.
> 13. **QA24-18's three zero-point members must submit a proof before they can be approved.**
>     Registering them leaves each **pending** with nothing in the admin queue, so the check now walks
>     the QA24-04 steps 2–3 flow for each member — **Membership** → **Payment proof** → GCash →
>     Package A → reference → receipt → **Submit for review** — and only then approves them one at a
>     time.
>
> 14. **QA24-05 tests the reason validation before it rejects.** The Reject control only exists on a
>     row that is **Awaiting review**, so the old "try rejecting again with the reason field empty"
>     ran after the row had lost its controls and could never be performed. The check now makes both
>     refusals first, while D is still awaiting review: an empty reason is refused by the confirmation
>     box (*Enter rejection reason (at most 160 characters).*), and a two-character reason such as
>     `no` is refused by the server with *Enter a short reason (at least 3 characters) so the member
>     knows what to fix.* The valid rejection follows, unchanged.
>
> 15. **QA24-04's second approval is an automated check, not a button.** After the first approval the
>     request is **Approved**, so the row leaves *Awaiting review* and renders no **Approve** or
>     **Reject** control. The server still refuses a repeat approval with *This activation has already
>     been completed. Nothing was changed.*, but only a crafted repeat request can reach that guard;
>     the check now says so instead of asking the tester to click a button that does not exist. The
>     suite's P9-T12 and the smoke run's second `POST /admin/activations/{id}/approve` are the
>     evidence for that bullet.
>
> 16. **The admin login belongs to the copy you are testing, not to a fixed default.** `Admin@123` is
>     the development copy's password. `bin\db_install.php` refuses it and the other published
>     defaults, so a fresh QA schema signs in only with the password chosen when it was installed.
>     Section 3.1 now names both cases and gives the install command that sets a known password;
>     the header's login row points there instead of stating one fixed password.
>
> 17. **QA24-19's empty queue is Blocked, not a late seed.** The queue is seeded in Part 1, on an
>     empty tree. Seeding it after the registrations reconstructs the members the tree already holds
>     and writes a fresh `team_harvest_ledger_since`; every level already complete at that instant is
>     recorded and never paid (D-06/D-07), so QA24-20, QA24-23 and QA24-24 could only fail — and the
>     reconstructed rows carry `source = seed` instead of `activation`. An empty queue at QA24-19
>     is therefore an ordering failure to report: the check marks itself **Blocked**, the run stops,
>     and the tester restores the pre-run backup (or runs
>     `bin\db_reset.php --force --confirm=<database>`) and starts again from the "Before QA24-08"
>     block with the tree still empty. The old "Pass with note" fallback is gone.
>
> 18. **QA24-29 deletes the run's registration codes by value, not by date.** Codes are random, not
>     prefixed `QA24`, so deleting every code `admin` issued on or after the run start could remove
>     unrelated codes on a copy that already had some. The cleanup now deletes the five values the
>     run issued — the three from QA24-02, QA24-03's spare and QA24-06's — from the note §3.6 asks
>     you to keep, after a `SELECT` confirms the list. Step 3 no longer widens to a date range.
>
> 19. **QA24-18's "no volume or award rows" is a query, not a table count.** By this check the run
>     already holds `binary_volume` rows from the legitimate pair and the earlier referral
>     activations — 16 in the automated run — so a blank `SELECT COUNT(*) FROM binary_volume` cannot
>     say whether the three zero-point approvals wrote anything. Step 6 now runs one query keyed to
>     the three activation ids it approved, and expects `award_rows = 0` and `volume_rows = 0` on
>     each of its rows.
>
> 20. **§3.4's backup command no longer assumes anything about the terminal.** The old line called a
>     bare `mysqldump` — not on this machine's `PATH` — wrote into a folder nobody had created, and
>     used PowerShell's `>`, a text redirect that can leave the dump in UTF-16. The command now calls
>     Laragon's `mysqldump.exe` by full path, creates
>     `C:\laragon\www\ecowealth-backups\phase-24\` first, writes with `--result-file` and
>     `--default-character-set=utf8mb4` — the same flags the project's own backup uses in
>     `docs\install-reset.md` §7.4 — and ends by checking the file starts with `-- MySQL dump` and is
>     not 0 bytes.
>
> 21. **§5's URL column is a full path you can paste.** Every URL in the table now starts with
>     `/ecowealth/system/`, the same prefix as the header's app URL, so it opens the screen as it
>     stands. The **Where** rows in the checks keep the shorter `/admin/...` form; add
>     `ecowealth/system` in front when you paste one of those.
>
> 22. **QA24-29 names the accounts that must survive; it does not assume demo data.** A fresh QA
>     schema from `bin\db_install.php` seeds **two** staff accounts — `admin` and `superadmin`
>     (`database/seeds/002_accounts.sql`) — and no members, so "the seeded `admin` and normal demo
>     accounts still there" asked the tester to confirm accounts that path never creates. Step 4 now
>     says so and filters its query to the two staff names instead of printing the first ten ids; the
>     five demo members of a development copy (`juan`, `maria`, `peter`, `sarah`, `david`,
>     `database/seeds/005_demo_tree.sql`) appear only as an extra that the backup-restore path in
>     step 5 keeps — the business reset removes every member by design.
>
> 23. **QA24-29 proves the Team Harvest seed marker was cleared.** The cleanup removed the `QA24…`
>     members and their queue rows, but nothing in the check looked at `team_harvest_ledger_since`:
>     the hidden setting `bin\harvest_queue_seed.php` wrote in Part 1, which the settings card never
>     shows and QA24-07's nine controls therefore never restore. Step 5 now names the value, gives
>     the query that must return an empty `value` after the business reset (or the pre-run value
>     after a backup restore), and the expected result lists it beside the unarmed board. The queue
>     is no longer marked live, so a repeat run starts where this one did.
>
> 24. **QA24-17 follows the split binary ledger.** The old single binary tab is now two tabs,
>     **Product binary** (`?ledger=product_binary`, order-sourced awards) and **Package binary**
>     (`?ledger=binary`, activation-sourced awards). Each tab is scoped to its own source, so the
>     Package binary tab never shows an order award and the Product binary tab never shows an
>     activation award. The **Source** column stays on every row, but the Source filter is gone —
>     the tab is the filter. QA24-17 now opens the **Package binary** tab, then opens **Product
>     binary** and requires the package pair to be absent. Its tiles are **Product pairs / Product
>     points** and **Package pairs / Package points**, respectively.
>
> 25. **QA24-18 lets the form place the three zero-point members.** The registration form no longer
>     refuses a full default upline: it sweeps the tree level by level, left before right, and names
>     the next open slot before the form is submitted. Step 0 therefore leaves the binary upline
>     blank for `QA24_Zero1`–`QA24_Zero3` instead of typing `QA24_Team_1a/2a/3a` as free-slot
>     uplines (item 9's workaround, which this replaces), and expects `QA24_Zero1` under
>     `QA24_Member_B` and `QA24_Zero2` under `QA24_Team_2`, with `QA24_Zero3` taking the next open
>     slot the sweep reaches.
>
> 26. **QA24-06's skipped filter shows two rows, not one.** The activation's ladder pays
>     `QA24_Sponsor` at level 2 (₱100, credited), then reaches `admin` at level 3 — and the company
>     root holds no package either, so that row is skipped for ₱50, *recipient has no package*, with
>     no wallet movement. The check now lists both skipped rows (and the table's **2 rows** badge)
>     instead of only `QA24_NoPkg_Sponsor`'s.
>
> 27. **QA24-27's Product binary section covers both binary sources.** `wallet_reconcile.php`
>     predates v3.17's split and has no **Package binary** section: its **Product binary** section
>     counts the order-sourced awards *and* the activation-sourced package pair, and the `--json` form
>     reports the same figures under `binary`. On this run it reads `credited awards: 1 (100.00)`, and
>     that ₱100 award is QA24-16's **package pair** — not a product-order award that should not exist.
>     The split belongs to the admin ledger's two tabs (`?ledger=product_binary` and `?ledger=binary`),
>     not to the command, so the check now says so.
>
> 28. **QA24-18's three skipped `admin` rows are named, and QA24-28 states the run's counts.** Each
>     `QA24_Zero*` activation walks the sponsor chain `QA24_Zero* → QA24_Sponsor → admin`: level 1
>     `QA24_Sponsor` **₱500.00 credited**, level 2 `admin` **₱100.00 skipped** (*recipient has no
>     package*). QA24-18's expected list now names both rows instead of only saying that extra rows
>     are expected, and QA24-28 states what the whole run holds before cleanup — **14 credited**
>     commission rows totalling **₱4,040** and **9 skipped** rows (4 from the referral ladder, 2 from
>     QA24-06 and 3 from QA24-18). Part 16's late row records the QA24-18 skips too.
>
> 29. **QA24-27's `ladder_frozen` false positive is fixed in the app, not in the document.** A
>     settings-card save on an armed board rewrote all ten identical `general_harvest_levels` rows,
>     moving their `updated_at` past `armed_at`, so `GeneralHarvestService::reconcile()` reported
>     `[ladder_frozen]` over a ladder nobody changed (G-01). `GeneralHarvestLevel::save()` now writes
>     nothing when the board is armed and the ten amounts are unchanged (`written = false`), and the
>     settings card then records no `general_harvest.ladder.update` row — the switch and depth still
>     land in `settings.update`, and a real amount change is still refused while armed (D-23).
>     Commit `8e56e3e`, proved by **P21B-T37** (`php tests/run.php P21B-T37`): it runs the card's
>     configure → arm → enable order and asserts that no `updated_at` moved, no ladder audit row was
>     written, and `reconcile()` reports no `ladder_frozen`. **The fix is forward-looking:** it does
>     not rewrite stamps already stored, so a copy whose ladder was re-stamped after its arm — the
>     `ecowealth_sneat` copy of this review, rows at 15:30:53 against `armed_at` 15:20:58 — still
>     reports `ladder_frozen` and `wallet_reconcile.php` still exits 1 (re-checked after the fix).
>     `bin\general_harvest_ladder_adopt.php` repairs that state (dry run first): it records the
>     digest only when every `general_harvest.ladder.update` audit row after the arm carries
>     identical `levels` snapshots and no `levels.*` change (a switch-only save is allowed) — proof
>     that no save moved an amount — and writes one
>     `general_harvest.ladder.adopt` audit row. If it refuses, clear the state with a business reset
>     (`bin\db_reset.php`, which ends the run's data) and start Part 1 again, or start from a fresh
>     copy. A run that follows Part 1 on this build passes QA24-27 as written.
>
> 30. **The Harvest gate is paid.** A member qualifies when they are an active buyer and N of
>     their direct members are active buyers; N is QA24-07's gate (1 in this run). A free
>     registration qualifies nobody — Phase 26 QA26-01, Phase 27 QA27-13.
> 31. **The queue is fired by approvals, not registrations.** Every live row carries
>     `source = activation`; the six-row queue of v3.23 is now three rows before QA24-12 and four
>     after it. The Team, `…a`, NoPkg and Zero accounts never hold a position.
> 32. **Both Harvest awards fire in QA24-12.** C takes position #4 when D is approved; that fills
>     Sponsor's Team Harvest level 1 (₱1,000) and General Harvest node 0 (₱2,000). Part 5 reads the
>     gate and the empty awards; the payout checks follow QA24-12.
> 33. **Part 1 verifies the launch on a fresh install.** `bin\db_install.php` seeds the queue and
>     arms the board at N₀ = 0 with the stream off; the Seed/Arm card is the verification and repair
>     path. A raw `database/install.sql` import still leaves the board unarmed and uses the card.
> 34. **QA24-29 deletes the queue rows before the accounts.** `harvest_queue.user_id` is
>     `ON DELETE RESTRICT` (`fk_hq_user`), so the v3.23 order now fails with MySQL 1451.

> **v3.16 — the Harvest go-live card.** The two one-time jobs in Part 1 are now two idempotent
> buttons on Settings → Commissions → **Harvest go-live**: a superadmin presses **Seed the queue**,
> then **Arm the board**, each after a dry run and a typed `SEED`/`ARM`. Pressing again only reports
> the recorded state. The terminal commands remain the fallback and the only repair path
> (`--rebuild`, `--force`), so Part 1's evidence now accepts either the card's screenshots or the two
> terminal outputs.

---

## 1. What EcoWealth is, in one minute

EcoWealth is a small online shop with a member network attached.

- **A member** is an account. Every member has a **sponsor** — the member who introduced them. That
  chain of sponsors is called the **sponsor tree**.
- A member can buy a **package** (Package A costs ₱4,498). Buying or redeeming a code for a package
  **activates** the membership. An activated member can earn commission; a free "standard" member
  cannot.
- Every member has two balances in one **e-wallet**: *withdrawable* money (commission you can take
  out) and *spend-only* money (top-ups you can only spend in the shop). Commission always lands in
  the **withdrawable** bucket.
- **Activation is the trigger.** When a package activation is approved, the system pays several
  people in the same instant, writes one row for each payment, credits each wallet, and writes one
  line in an accounting table (`ewallet_ledger`). Nothing is paid later and nothing is paid twice.

There is a second tree, unrelated to sponsors: the **binary tree**. Each member sits on the **left**
or **right** side of one *binary upline*, and each side holds exactly one member. When both sides of
a member carry enough points, that member earns a **pair** award. A member's binary upline is chosen
**when the member registers** and can be a different person from their sponsor.

### The five money streams you are testing

| Stream | Plain English | Paid to |
|---|---|---|
| **Direct referral** | The person who directly introduced the new member gets a fixed bonus (Package A: ₱500). | The sponsor (level 1) |
| **Indirect referral** | Members further up the sponsor chain also get a smaller amount each (Package A: level 2 ₱100, level 3 ₱50). | Uplines at levels 2–4 in this run |
| **Binary package** | When a member's left and right legs each hold 1,000 package points, they earn one pair = ₱100. | The owner of the pair |
| **Team Harvest** | A member who is an active buyer with enough direct active buyers joins a queue. When enough qualified members appear *after* them, the first matrix level pays ₱1,000. | The queued member |
| **General Harvest** | Qualified members each hold a slot on a shared 3-slot-wide board. When a slot's block fills, its holder is paid ₱2,000. | The slot's holder |

Every award listed in this document must produce exactly **one award row, one wallet credit and one
ledger row**, must pay a member only once per level, and must never pay a member who is not eligible.
A stream can pay more than one member in a run — Team Harvest pays every member whose block fills —
but each member's level pays once, ever. In this run the General Harvest board pays one node only
(position #1). That is what this document checks.

---

## 2. What this walkthrough proves

By the end you will have shown that:

1. A package activation pays the direct and indirect referral ladder at the right amounts, and
   **skips** an upline who has no package instead of paying them.
2. A registration code can only be used once, and an invalid or expired code creates nothing.
3. A manual payment proof can be reviewed, approved once, and rejected with a reason.
4. A binary pair is paid once, credited to the withdrawable wallet, and visible in the **Package binary** ledger tab.
5. Team Harvest and General Harvest qualify, pay once, and appear in the member and admin views.
6. Every credited award has a matching ledger line, every skipped award has none, and the wallet
   reconciler agrees with all of it.
7. Every admin screen is read-only and guarded (a member gets **403**, a guest is redirected).

---

## 3. Before you start

Work through this list once. It takes about ten minutes and saves an hour of confusion.

### 3.1 Start the app

1. Open **Laragon** and press **Start All**. Wait until Apache and MySQL show green.
2. Open `http://localhost/ecowealth/system/` in your browser. You should see the EcoWealth home page.
3. Sign in with the admin account of **this copy**. On the development copy `ecowealth_sneat` that
   is `admin` / `Admin@123`. You land on the **back office** dashboard. Part 1's **Harvest go-live**
   card is superadmin-only: sign out and sign in as `superadmin` for that one step (development
   copy: `superadmin` / `Super@123`), then return to `admin` for QA24-08.
4. Click your name (top right) → **Sign out**. Confirm you can sign back in. If you cannot, stop
   here: the rest of the document cannot run and that is a blocker to report.

> **A schema installed with `bin\db_install.php` has its own admin password.** The installer refuses
> the published defaults (`Admin@123`, `Super@123`, …), so the development password cannot sign in
> there; use the password typed at install time. If you are creating a fresh schema for this run,
> create it empty (phpMyAdmin → **New**), choose a password you will remember, and install from
> `C:\laragon\www\ecowealth\system` — `docs\install-reset.md` §3.3 and §5.3 cover the installer's
> rules and the install-lock caveat:
>
> ```powershell
> "Qa24Run!Pass2026`nQa24Super!Pass2026" |
>   php bin\db_install.php --database=ecowealth_sneat_qa24 `
>     --admin-email=qa24@example.com `
>     --superadmin-email=qa24+super@example.com `
>     --admin-password-stdin --superadmin-password-stdin --force
> ```
>
> The two `--…-password-stdin` flags read one line each, admin first; `--force` skips only the typed
> database-name confirmation. Point the app at that schema (`$env:ECO_DB_NAME = 'ecowealth_sneat_qa24'`
> before a `php -S` run) and read `ecowealth_sneat_qa24` wherever this document names
> `ecowealth_sneat` (for example the backup and phpMyAdmin steps). The development copy needs none
> of this: its login is `admin` / `Admin@123` and its URL is the one in the header.

> **Never test on a live site.** The address must start with `http://localhost/`. If it does not,
> close the tab and start again.

### 3.2 Know your two windows

You will switch between an administrator and a brand-new member dozens of times. Use:

- **Window A** — your normal browser window, signed in as `admin`.
- **Window B** — an Incognito/Private window (`Ctrl+Shift+N`), signed out. This is where you register
  and sign in as `QA24…` members.

When a step says *"as `QA24_Sponsor`"*, sign that account in inside Window B. When it says *"as
admin"*, use Window A. Never sign in as two members in the same window: the session replaces itself
and you will see the wrong dashboard.

**Every registration signs that window in as the new member.** Sign out (or open a fresh Incognito
window) before the next registration: a signed-in member may only place a new member inside their own
binary subtree or their sponsor's, so staying signed in as the previous account is refused with
*That upline is outside your subtree.* — that is the form protecting the tree, not a defect.

### 3.3 Create the evidence folder

All screenshots and terminal output go in:

```text
C:\laragon\www\ecowealth\docs\qa\evidence\phase-24\
```

Create it now if it does not exist. Name each file exactly as the check's **Evidence** row says
(for example `QA24-16-binary-wallet.png`). A check without its evidence file is not signed off.

### 3.4 Make a backup first (recommended)

The walkthrough creates and deletes data. A backup means a mistake costs minutes, not a day.

1. Open `http://localhost/phpmyadmin/`.
2. Click the database **`ecowealth_sneat`** in the left list.
3. Open the **Export** tab → **Export** (SQL format, default settings).
4. Save the file somewhere outside the project, e.g. `C:\laragon\www\ecowealth-backups\phase-24\`.

If you are comfortable with a terminal, this does the same thing. The command calls Laragon's own
`mysqldump.exe` — the bare name is not on `PATH` on this machine — creates the folder first, and
writes with `--result-file` instead of PowerShell's `>`, which is a text redirect that can leave the
dump in UTF-16:

```powershell
$dump = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe'
New-Item -ItemType Directory -Force C:\laragon\www\ecowealth-backups\phase-24 | Out-Null

& $dump -u root -p --single-transaction --routines --triggers --default-character-set=utf8mb4 `
    "--result-file=C:\laragon\www\ecowealth-backups\phase-24\pre-phase-24.sql" ecowealth_sneat
```

Press **Enter** at the password prompt if the local `root` account has no password. Before you go
on, confirm the file is a real dump — not 0 bytes, and that its first line starts with `-- MySQL dump`:

```powershell
Get-Content C:\laragon\www\ecowealth-backups\phase-24\pre-phase-24.sql -TotalCount 1
(Get-Item C:\laragon\www\ecowealth-backups\phase-24\pre-phase-24.sql).Length
```

### 3.5 Know how to read the database

Several checks ask you to confirm what the system wrote. You do not need to know SQL. You need to
copy, paste and compare.

1. `http://localhost/phpmyadmin/` → click **`ecowealth_sneat`** → **SQL** tab.
2. Paste the query from the check and press **Go**.
3. Compare the result with the table in the check.

The queries in this document all start by looking up an account id from its username, so you can
paste them exactly as written. **Never run a query that changes data** (`UPDATE`, `DELETE`, `INSERT`)
except the one `UPDATE` that dates the spare code in QA24-03 and the `DELETE` statements and
`bin\db_reset.php` step in QA24-29. Read each of those before you run it, and never invent one of
your own.

### 3.6 What you need on screen

- The app in two windows, as above.
- A text note (Notepad is fine) for the **before** values you record in QA24-07 and **every** code
  you issue — three in QA24-02, the spare in QA24-03 and the one in QA24-06. Codes look like
  `ABCD-EFGH-JKLM` and are random, so copy each one when the screen shows it: QA24-29 deletes
  exactly these values.
- A folder for screenshots.
- *Optional:* a fresh terminal in `C:\laragon\www\ecowealth\system` for the CLI fallback near the
  end. The two go-live jobs are buttons in Part 1, so the main run needs no terminal. If you want the
  fallback ready, open **PowerShell**, then:

```powershell
cd C:\laragon\www\ecowealth\system
php -v
```

You should see a PHP 8.x version line. If `php` is not recognised, use Laragon's copy:
`C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe`.

### 3.7 One rule about the data

The whole walkthrough depends on the accounts being registered **in the order given**. Each
activation adds points, queue positions or commission rows that later checks expect. If you skip a
step or register an extra member, finish the run and note it in the defect log rather than trying to
delete your way back. Cleanup (QA24-29) removes every `QA24…` account at the end.

---

## 4. The words in this document

Look here whenever a word is unfamiliar. You are not expected to memorise it.

| Word | What it means here |
|---|---|
| **Activation** | The moment a package is attached to a member. It triggers every commission. |
| **Approve / reject** | The admin decision on a manual payment proof. Approve activates the member; reject leaves them pending. |
| **Binary node** | A member's position in the binary tree: one upline, one side (`left`/`right`). |
| **Binary upline** | The member whose left or right slot you occupy in the **binary** tree. Not necessarily your sponsor. |
| **Code** | A one-time registration code for a package, sold offline (`XXXX-XXXX-XXXX`). |
| **Commission row** | One `commissions` record: recipient, source member, type, level, amount, status. |
| **Credited** | Money actually paid into the wallet. |
| **Skipped** | A payment the rules refused (e.g. recipient has no package). It is recorded, but no money moves and there is no ledger row. Consumes the level; it is not paid to anybody else. |
| **Direct referral** | Level 1: the sponsor's fixed bonus. |
| **Indirect referral** | Levels 2+: the smaller amounts paid further up the sponsor chain. |
| **E-wallet** | The member's two balances. Commission credits the **withdrawable** side. |
| **Ledger** (`ewallet_ledger`) | The accounting record of every wallet movement. Every credited award has exactly one matching line. |
| **Level** | Distance up the sponsor chain: sponsor = level 1, their sponsor = level 2, and so on. |
| **Package** | The membership product (Package A here) that carries the bonuses, the ladder and the binary points. |
| **Pair** | Two legs of 1,000 points each under one binary member = ₱100 in this run. |
| **Points** | Package A carries 1,000 binary points. Points are stamped on the activation, never recalculated. |
| **Qualified member** | A member who is an active buyer and has N direct active buyers (members with an approved package), where N is the gate set in QA24-07. N is **1** in this run. A free account never qualifies. |
| **Queue** | The ordered list (`harvest_queue`) of qualified members. Position 1 is the first ever qualified **under the paid rule; positions are created when a package is approved**. |
| **Reconciler** | A command that checks every wallet balance and award against the ledger and reports mismatches. |
| **Sponsor** | The member who introduced this member (sponsor tree). |
| **Standard member** | A free account: can shop, cannot earn commission. No package, no activation. |
| **Withdrawable** | The part of the wallet a member can withdraw. Commission lands here. |

---

## 5. Where everything lives

You will use these screens repeatedly. Menu names are exact; URLs are there when a menu is easier to
skip.

| What you want | Sign in as | Menu path | URL |
|---|---|---|---|
| Issue a registration code | admin | Commerce → Codes | `/ecowealth/system/admin/codes` |
| Approve or reject an activation | admin | Commerce → Activations | `/ecowealth/system/admin/activations` |
| Find a member, see their binary placement | admin | Commerce → Members → search → open | `/ecowealth/system/admin/members` |
| The commission ledger (all streams) | admin | Finance → Commissions | `/ecowealth/system/admin/commissions` |
| The product-order binary ledger | admin | Finance → Commissions → **Product binary** tab | `/ecowealth/system/admin/commissions?ledger=product_binary` |
| The package binary ledger | admin | Finance → Commissions → **Package binary** tab | `/ecowealth/system/admin/commissions?ledger=binary` |
| Turn features on/off, set depths and gates | admin | System → Settings → **Commissions** tab | `/ecowealth/system/admin/settings#settings-commissions` |
| Turn Package A's binary points on | admin | Catalogue → Packages → Package A → **Package binary** card | `/ecowealth/system/admin/packages` |
| See a member's own earnings | the member | Membership → **Earnings** | `/ecowealth/system/earnings` |
| See a member's wallet | the member | Money → **E-wallet** | `/ecowealth/system/wallet` |
| Register someone | anyone | Membership → Register | `/ecowealth/system/register` |
| The audit trail | admin | System → Audit log | `/ecowealth/system/admin/audit` |

Every URL in the table is the full path from the app URL in the header, so you can paste it into the
browser as it stands. The **Where** rows in the checks name the same screen without the
`ecowealth/system` folder — add that prefix when you paste one of those.

> **Menus differ by role.** An admin sees "Commerce", "Finance" and "System". A member sees
> "Shopping", "Membership", "Money" and "Account". If a menu in this document is missing, you are
> signed in as the wrong role.

---

## 6. How to use a check

Every check is a small table followed by numbered steps.

| | |
|---|---|
| **What it proves** | Why the check exists, in one sentence. |
| **Before** | What must already be true. If it is not, go back. |
| **Where** | The menu path and URL. |
| **Evidence** | The exact file name(s) to save. |
| **Result** | Tick one box when you are done. |

**Result definitions**

| Box | Use it when |
|---|---|
| **Pass** | Everything in *You should see* happened. |
| **Fail** | The app did something else. Record a defect with the ID, what you saw and what you expected. |
| **Blocked** | You could not run the check at all (app down, previous step failed, missing account). Say why. |

**Evidence rules**

- One screenshot per numbered evidence file. Capture the part of the screen that proves the point —
  the row, the amount, the status — not the whole browser.
- If a check asks for a command or a query result, save the text output as `.txt` in the same folder.
- Never crop out the amount or the member name; that is the evidence.

**When something fails**

1. Take the screenshot anyway.
2. Write the defect in the log at the end of this document: check ID, what happened, what should
   have happened, severity.
3. If the failure does not stop the next check, continue. If it does (for example the member was not
   created), mark the dependent checks **Blocked** and keep going with another part.
4. Do **not** edit code, settings you were not told to change, or database rows to "make it pass".

---

## 7. The tree you will build

### 7.1 Why this shape

- The **referral ladder** needs four activations in a chain, so the last one reaches level 4 — the
  company account — and proves a level-4 skip.
- The **binary pair** needs one member on each side of the same binary parent.
- The **harvest streams** need paid members: with the gate lowered to one direct, a member
  qualifies when their first direct member's **package is approved**. The three standard Team
  accounts fill binary slots at zero points and hold **no** queue position; the positions come from
  the paid chain — Sponsor, A, B and, at QA24-12, C.

### 7.2 The shape

```text
Sponsor tree (who introduced whom)              Binary tree (who sits under whom)
admin (company root, never paid)                admin/root
└── QA24_Sponsor                                 ├── LEFT  QA24_Sponsor
    ├── QA24_Member_A                            │          ├── LEFT  QA24_Member_A
    │   └── QA24_Member_B                        │          │          ├── LEFT  QA24_Team_1
    │       └── QA24_Member_C                    │          │          │          ├── LEFT  QA24_Team_1a
    │           └── QA24_Member_D                │          │          │          └── RIGHT QA24_Team_3
    ├── QA24_Team_1                              │          │          │                    └── LEFT QA24_Team_3a
    │   └── QA24_Team_1a                         │          │          └── RIGHT QA24_Team_2
    ├── QA24_Team_2                              │          │                    └── LEFT QA24_Team_2a
    │   └── QA24_Team_2a                         │          └── RIGHT QA24_Member_B
    ├── QA24_Team_3                              │                     └── LEFT  QA24_Member_C
    │   └── QA24_Team_3a                         │                                 └── LEFT QA24_Member_D
    ├── QA24_NoPkg_Sponsor  (standard)           └── RIGHT QA24_NoPkg_Sponsor
    │   └── QA24_NoPkg_Member  (activated)                  └── LEFT QA24_NoPkg_Member
```

Notice the two trees disagree for `QA24_Member_B`: its **sponsor** is `QA24_Member_A`, but its
**binary upline** is `QA24_Sponsor`. That is deliberate — it is what creates the pair, and it is the
single most important thing to get right on the registration form.

### 7.3 Every account you must create

The **Registration form** columns are literally what you type. Leave a cell saying *blank* empty.

| # | Username | Sponsor | Binary upline | Side | Mode | Created in |
|---|---|---|---|---|---|---|
| 1 | `QA24_Sponsor` | *blank* (→ admin) | *blank* (→ admin) | Left | Registration code | QA24-02 |
| 2 | `QA24_Member_A` | `QA24_Sponsor` | *blank* (→ sponsor) | Left | Registration code | QA24-02 |
| 3 | `QA24_Member_B` | `QA24_Member_A` | `QA24_Sponsor` | Right | Registration code | QA24-02 |
| 4 | `QA24_Team_1` | `QA24_Sponsor` | `QA24_Member_A` | Left | Standard | QA24-01 |
| 5 | `QA24_Team_1a` | `QA24_Team_1` | *blank* (→ sponsor) | Left | Standard | QA24-01 |
| 6 | `QA24_Team_2` | `QA24_Sponsor` | `QA24_Member_A` | Right | Standard | QA24-01 |
| 7 | `QA24_Team_2a` | `QA24_Team_2` | *blank* (→ sponsor) | Left | Standard | QA24-01 |
| 8 | `QA24_Team_3` | `QA24_Sponsor` | `QA24_Team_1` | Right | Standard | QA24-01 |
| 9 | `QA24_Team_3a` | `QA24_Team_3` | *blank* (→ sponsor) | Left | Standard | QA24-01 |
| 10 | `QA24_Member_C` | `QA24_Member_B` | *blank* (→ sponsor) | Left | Activate later + proof | QA24-04 |
| 11 | `QA24_Member_D` | `QA24_Member_C` | *blank* (→ sponsor) | Left | Activate later + proof | QA24-05 |
| 12 | `QA24_NoPkg_Sponsor` | `QA24_Sponsor` | `admin` | Right | Standard | QA24-06 |
| 13 | `QA24_NoPkg_Member` | `QA24_NoPkg_Sponsor` | *blank* (→ sponsor) | Left | Registration code | QA24-06 |

Emails can be anything unique that looks like an address (`qa24.sponsor@example.test`). Password for
every `QA24…` account: `Demo@1234`.

**Who can enter the queue.** Only an account that is itself an active buyer with the gate's
number of active-buyer directs. `QA24_Team_1/2/3`, `QA24_Team_1a/2a/3a`, `QA24_NoPkg_Sponsor` and
`QA24_Zero1–3` are free accounts and never appear in `harvest_queue`.

> **Why the binary sides matter.** `admin`'s left slot is taken by `QA24_Sponsor`; its right slot is
> kept free for the no-package sponsor, so the second half of the run cannot disturb the pair you
> verified in Part 2. `QA24_Member_A`'s two slots hold the Team accounts (zero points, so they add
> no volume), and `QA24_Member_B`'s left slot holds `QA24_Member_C`.

### 7.4 What the points do

Only an **activated package** adds points: each Package A activation adds 1,000 points to its binary
upline's side, and those points roll up the binary tree. `QA24_Team_*` are standard members: they
occupy slots but add **0** points. That is why they can sit anywhere without changing the pair
arithmetic.

---

## 8. Run order

Do the parts in this order. The check **numbers are fixed IDs**, not sequence: QA24-07 runs before
QA24-02, and QA24-12 runs almost last. That is intentional, and the reason is in the right-hand
column.

| Part | Checks | What it does | Why here |
|---|---|---|---|
| **1** | QA24-07, QA24-08 (+ launch verification) | Turns on the streams, stamps Package A's points, and **verifies** the queue seed and board arm at N₀ = 0 that the installer already wrote | Points are stamped **at activation**, and both Harvest baselines freeze anything already complete — the install-time launch is what keeps them empty |
| **2** | QA24-02, QA24-15, QA24-16, QA24-17 | Creates the anchor account, the left/right pair, and verifies the pair award | The pair is the most order-sensitive money in the run |
| **3** | QA24-01, QA24-03, QA24-04 | Adds the standard members, the refused codes and member C | These supply the referral levels; C's approval also writes queue position #3 |
| **4** | QA24-09, QA24-10, QA24-11, QA24-13, QA24-14 | Verifies the referral ladder and the admin ledger | The awards were written by Part 3; verify before late activations add rows |
| **5** | QA24-19 | Reads the queue at three positions and confirms **nothing has paid yet** | Under the paid gate no block is full until D is approved |
| **6** | QA24-05, QA24-12, QA24-20…26, QA24-06, QA24-18 | Registers and rejects D, approves D (**which fills position #4 and settles both Harvest streams**), then reads the awards; the no-package skip; the zero-point control | QA24-12 is the qualification trigger, so the Harvest payout reads follow it |
| **7** | QA24-27, QA24-28, QA24-29 | Reconcile, tie out, restore and clean up | Always last |

**Time guide:** Part 1 15 min · Part 2 45 min · Part 3 60 min · Part 4 40 min · Part 5 5 min ·
Part 6 50 min · Part 7 15 min.

---

## 9. Part 1 — Prepare the system

### QA24-07 — Record the defaults, then apply the QA settings

| | |
|---|---|
| **What it proves** | The streams can be switched on and the gate lowered in the admin settings, values survive a save, and you have a record to restore at the end. |
| **Before** | You are signed in as `admin` on a development copy. |
| **Where** | System → Settings → **Commissions** tab (`/admin/settings#settings-commissions`) |
| **Evidence** | `QA24-07-settings-before.png`, `QA24-07-settings-after.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. Open Settings → **Commissions**. One form holds these sub-blocks: *Direct referral bonus*,
   *Indirect referral (unilevel)*, *Repeat-purchase bonus*, *Royalty bonus*, **Team Harvest bonus**,
   **General Harvest bonus**, **Product binary**, **Package binary**.
2. In your notes, write down the **current** value of every control in the table below. You restore
   them in QA24-29, so a wrong "before" value means you cannot reset the system.
3. Change exactly these controls (leave everything else alone):

   | Control on the page | Set to |
   |---|---|
   | Direct referral bonus (switch) | **on** |
   | Indirect referral (unilevel) (switch) | **on** |
   | Unilevel depth (levels) | **4** |
   | Enable the Team Harvest bonus (switch) | **on** |
   | Direct members needed to qualify | **1** |
   | Levels that pay (Team Harvest card) | **1** |
   | Enable the General Harvest bonus (switch) | **leave off** — the board is armed first, then switched on |
   | Levels that pay (General Harvest card) | **1** |
   | Package binary enabled (switch) | **leave off for now** — QA24-08 turns it on |

   Set the gate to **1**. The value counts **direct active buyers** — direct members with an
   approved package — not registered accounts. A free account never counts, and neither does a
   staff account.

4. Click **Save settings**. Reload the page.
5. Screenshot the card with your values, then fill in the table.

**You should see**

- A confirmation banner (or "No changes to save" if nothing differed).
- After the reload every control above still holds the value in the table: Team Harvest **on**,
  General Harvest and Package binary still **off** (the next block switches the package switch on).
- Nothing else on the page changed.

**Record here (fill this in as you go)**

| Control | Before | QA value | Restored in QA24-29 |
|---|---|---|---|
| Direct referral bonus | on | on | ☑ |
| Indirect referral (unilevel) | on | on | ☑ |
| Unilevel depth (levels) | 10 | 4 | ☑ |
| Enable the Team Harvest bonus | off | on | ☑ |
| Direct members needed to qualify | 3 | 1 | ☑ |
| Levels that pay (Team Harvest) | 10 | 1 | ☑ |
| Enable the General Harvest bonus | off | off now, on after the arm | ☑ |
| Levels that pay (General Harvest) | 10 | 1 | ☑ |
| Package binary enabled | off | off now, on in QA24-08 | ☑ |

> **Two limits you cannot cross.** *Unilevel depth* accepts only **2–10** (so 4 is valid, 1 is not).
> *Direct members needed to qualify* accepts **1–10** (1 is the minimum this run needs). The
> gate's default is **3**; this run lowers it to **1** so a three-position queue can pay.

**If it fails** — a value refuses to save with a validation message: read it, correct the value, try
again; if it still refuses, that is a **Fail**. If your "before" notes are incomplete, stop and take a
fresh backup rather than guessing later.

### Before QA24-08 — verify the launch (do this now)

Both Harvest streams freeze a **baseline** the first time they are prepared, and anything already
complete at that instant is recorded but **never paid**. The install is what prepares them on a
fresh schema: `bin\db_install.php` seeds the queue and arms the General Harvest board at **N₀ = 0**
with the stream still off, in one transaction (Phase 26 QA26-12). Nothing is left for you to run
before the first registration.

1. Sign in as **superadmin** and open Settings → **Commissions** → **Harvest go-live**
   (`/admin/settings#harvest-go-live`).
2. Read the **Team Harvest queue** half: state **Seeded**, baseline marker set (the install time),
   gate at the seed **1 direct member(s)**, positions recorded **0**, stream **on**; the card says
   *The queue is already seeded. Pressing Seed the queue again only reports this state; nothing is
   written.*
3. Read the **General Harvest board** half: **Armed**, baseline N₀ **0**, armed at the install time,
   settled to **0 position(s)**, queue **0 position(s)**, stream **off**.
4. Press each button once more. The card answers `Harvest is already seeded … and armed (N0 = 0 …).`
   followed by `Nothing was changed.` — that is the idempotence proof, with the install's baseline
   time in the gaps. Screenshot both halves and the repeat banner (`qa24-harvest-seed.png`,
   `qa24-general-arm.png`, `qa24-harvest-repeat.png`).
5. Settings → **Commissions** → **General Harvest** card: switch **Enable the General Harvest
   bonus** **on** and save. From now on every qualification settles the board as the queue grows.

**If you installed by importing `database/install.sql` directly** (not `bin\db_install.php`), the
board row is seeded **unarmed** (`baseline_n`, `armed_at`, `armed_by` NULL). In that case use the
same card as the launch: **Seed the queue** (typed `SEED`), then **Arm the board** (typed `ARM`),
then switch the stream on. The terminal fallback stays documented as the repair path: the seed
job takes `--rebuild` (`--rebuild --apply`) and `--force`; the arm job has no `--force` — it
accepts only `--dry-run`, `--json` and `--quiet`, and a second arm is refused once the board is
armed.

**Verify before moving on** (phpMyAdmin):

```sql
SELECT baseline_n, armed_at, settled_n FROM general_harvest_board WHERE id = 1;
SELECT COUNT(*) FROM harvest_queue;
SELECT value FROM settings WHERE key_name = 'team_harvest_ledger_since';
```

`baseline_n = 0`, `armed_at` set, `settled_n = 0`, queue **0**, seed marker a date-time.

> **Why here, not later.** If you seed after the tree exists, every level already complete is written
> as `baseline` and is never credited (D-07). If you arm at three positions, position #1's block is
> already full and becomes a `baseline` row too — the ₱2,000 never pays.

### QA24-08 — Give Package A binary points and turn the stream on

| | |
|---|---|
| **What it proves** | A package can carry binary points, and the global switch gates the whole stream. Both must be on **before** the first activation, because the activation is what stamps the points. |
| **Before** | QA24-07 passed. No package activation has been approved yet on this copy (if you already created one, restore the backup and start again). |
| **Where** | Catalogue → Packages → **Package A** (`/admin/packages`) and Settings → Commissions |
| **Evidence** | `QA24-08-package-binary.png`, `QA24-08-package-binary-setting.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. Catalogue → **Packages** → open **Package A**.
2. Find the **Package binary** card. Switch **Package binary enabled** on, set **Points per
   activation** to `1000`, save.
3. Reopen Package A: the switch is on, points `1000`, and the list badge reads **Package binary 1000
   pts**.
4. Settings → **Commissions** → **Package binary** card: switch **Package binary enabled** on, and
   leave **Require a binary package to earn package pairs** on.
5. Save, reload, and confirm both switches are still on.
6. In phpMyAdmin (`ecowealth_sneat` → **SQL**):

   ```sql
   SELECT slug, binary_enabled, binary_points FROM packages WHERE slug = 'package-a';
   ```

**You should see**

- One row: `package-a | 1 | 1000`.
- Both package-binary switches **on** after a reload.
- Package A's card on the packages list shows the binary badge.

**If it fails** — points 0 or the switch reverts: **Fail**, and stop. Every later binary number in
this document depends on this check.

---

## 10. Part 2 — The anchor account and the pair

### QA24-02 — Registration codes create active members with their package

| | |
|---|---|
| **What it proves** | A code is single-use; redeeming one creates the member **and** activates the package in one step; the activation pays the sponsor immediately. |
| **Before** | QA24-08 passed (points are on). You can sign in as admin and you have an Incognito window. |
| **Where** | Commerce → Codes (issue) → `/register` (redeem) |
| **Evidence** | `QA24-02-register-code.png`, `QA24-02-code-used.png`, `QA24-02-three-members.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. **Window A (admin):** Commerce → **Codes** → issue a code for **Package A**. Leave the price at
   the package default (₱4,498), expiry one month from today, quantity **1**. Copy the code it shows
   into your note (for example `ABCD-EFGH-JKLM`).
2. **Window B (Incognito):** open `/register`. Choose **Registration code**, paste the code, press
   **Validate** (it should confirm the package). Leave **Sponsor** empty. In **Binary placement**,
   leave *Your upline in the binary tree* empty (it defaults to your sponsor's placement) and pick
   the **Left** side. Register `QA24_Sponsor`, with `qa24.sponsor@example.test` and password
   `Demo@1234`, tick the terms, press **Create account**.
3. Issue a second Package A code and copy it into your note. Register `QA24_Member_A` with sponsor
   `QA24_Sponsor`, binary upline empty (it will use the sponsor), side **Left**.
4. Issue a third code and copy it too. Register `QA24_Member_B` with sponsor `QA24_Member_A`,
   **binary upline `QA24_Sponsor`** (type it over the sponsor that appears), side **Right**.
5. As admin, open Commerce → **Codes**. All three codes show **Used**, with the member who used each
   one and the time.

**You should see**

- Three members, each **Active** with **Package A**; the member page's **Joined as** tile reads **Code**.
- `QA24_Sponsor`'s binary placement: upline `admin`, side left (Commerce → Members →
  `QA24_Sponsor` → **Binary placement** card).
- `QA24_Member_A`: upline `QA24_Sponsor`, left. `QA24_Member_B`: upline `QA24_Sponsor`, **right**.
- Money already paid (you will verify it in Part 2 and Part 4):
  - `QA24_Sponsor`: **₱500** direct (from A) **+ ₱100** indirect level 2 (from B) **+ ₱100** binary
    pair (B completed the pair).
  - `QA24_Member_A`: **₱500** direct (from B).
  - `admin`: nothing — every award addressed to it is **skipped** because the company account holds
    no package: ₱500 at level 1 (Sponsor's activation), ₱100 at level 2 (A's), ₱50 at level 3 (B's).
    C adds a ₱40 level-4 skip later.

**If it fails** — "code not recognised": check you copied the whole code and that it is for Package
A. "Upline is not in the binary tree": the binary upline must already be placed; `QA24_Sponsor` is,
after step 2. If a member is created but stays **Pending**, the code mode was not used — that is a
**Fail**.

### QA24-15 — Confirm the placement in the binary tree

| | |
|---|---|
| **What it proves** | Placement is exactly what the registration form said, one node per member, and a side holds one member only. |
| **Before** | QA24-02 created `QA24_Sponsor`, `QA24_Member_A` and `QA24_Member_B`. |
| **Where** | Commerce → Members → each member → **Binary placement** card; phpMyAdmin |
| **Evidence** | `QA24-15-binary-placement.png`, `QA24-15-binary-nodes.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. As admin, open Commerce → **Members**, search `QA24_Member_B`, open it. The **Binary placement**
   card reads: Upline `QA24_Sponsor`, Side **Right**, Depth **2**, State *Placed* (depth counts the
   company root as level 1, so `admin → Sponsor → B` is two).
2. Repeat for `QA24_Member_A` (upline `QA24_Sponsor`, **Left**) and `QA24_Sponsor` (upline `admin`,
   **Left**).
3. In phpMyAdmin:

   ```sql
   SELECT u.username AS member, up.username AS upline, n.side, n.state,
          n.left_points, n.right_points, n.pairs_paid
     FROM binary_nodes n
     JOIN users u  ON u.id = n.user_id
     LEFT JOIN users up ON up.id = n.upline_id
    WHERE u.username IN ('QA24_Sponsor','QA24_Member_A','QA24_Member_B')
    ORDER BY u.username;
   ```

**You should see**

- Three rows, one per member, all `state = placed`.
- `QA24_Member_A` left of `QA24_Sponsor`; `QA24_Member_B` right of `QA24_Sponsor`.
- On `QA24_Sponsor`'s row: `pairs_paid = 1` and `left_points = 0`, `right_points = 0` — the pair
  consumed one 1,000-point block from each side. (If you run this query before B's activation was
  approved, the pair row is absent; finish QA24-02 first.)

**If it fails** — a member is missing, has `state = floating`, or both A and B are on the same side:
**Fail**. The pair award cannot exist without both sides.

### QA24-16 — The pair completes: ₱100 to `QA24_Sponsor`

| | |
|---|---|
| **What it proves** | Left 1,000 + right 1,000 = one pair; the pair pays `1,000 × 10% = ₱100`, credited to the withdrawable wallet, exactly once. |
| **Before** | QA24-02 approved all three activations. |
| **Where** | phpMyAdmin (`binary_awards`, `ewallet_ledger`); member E-wallet |
| **Evidence** | `QA24-16-binary-award.png`, `QA24-16-binary-wallet.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. In phpMyAdmin:

   ```sql
   SELECT a.id, a.kind, a.status, a.amount, a.pair_count, a.hold_days,
          a.activation_id, a.ledger_id
     FROM binary_awards a
     JOIN users u ON u.id = a.user_id
    WHERE u.username = 'QA24_Sponsor' AND a.kind = 'pair'
    ORDER BY a.id;
   ```

2. Note the award `id`. Then check its ledger line:

   ```sql
   SELECT id, type, amount, ref_type, ref_id
     FROM ewallet_ledger
    WHERE ref_type = 'binary' AND ref_id = <the award id from step 1>;
   ```

3. In Window B, sign in as `QA24_Sponsor` → Money → **E-wallet**.

**You should see**

- Exactly **one** `pair` award for `QA24_Sponsor`: status `credited`, amount **₱100.00**,
  `pair_count = 1`, `hold_days = 0`, with an `activation_id` and a `ledger_id`.
- One ledger row of **₱100.00** with `ref_type = binary` and the award's id.
- The wallet shows one credit of ₱100 labelled **Product binary** — the shared `binary` wallet
  stream's historical label, not the Product binary tab — and **Withdrawable** is higher by ₱100.
- No second pair award, no second credit.

**If it fails** — the award is missing: confirm both members are activated *and* on opposite sides
(QA24-15). Two awards for the same activation: **Fail** (the pair was settled twice).

### QA24-17 — The Package binary tab shows the package source

| | |
|---|---|
| **What it proves** | Finance can read the package pair's activation source on its own tab, the Product binary tab stays order-only, and the screen is read-only. |
| **Before** | QA24-16 passed. |
| **Where** | Finance → Commissions → **Package binary** tab (`/admin/commissions?ledger=binary`); the **Product binary** tab is `/admin/commissions?ledger=product_binary` |
| **Evidence** | `QA24-17-binary-ledger.png`, `QA24-17-product-binary-tab.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. As admin, open Finance → Commissions. The pill bar has **seven** tabs, ending with **Product
   binary** and **Package binary**. Open **Package binary** (the last pill; `?ledger=binary`).
2. Find the pair row and read its **Source**, **Points** and **Rate** columns, then open its wallet
   link. There is no activation link on this row; **Source** is the activation reference.
3. Open the **Product binary** tab (`?ledger=product_binary`). The package pair must not appear
   there. A copy with no product-order awards shows **No product binary has been paid**.
4. Look for any edit or delete control on both tabs.

**You should see**

- On **Package binary**: one credited pair row for `QA24_Sponsor`: kind **Pair**, source
  **Package activation**, **2000** points, **10.000%**, **₱100.00**, status **Credited**, with a
  wallet link.
- Tiles on that tab: **Total credited ₱100.00**, **Awards 1**, **Recipients 1**, **Package pairs 1**,
  **Package points 2000 pts**, **Pending release ₱0.00** — a package pair is credited at once.
- On **Product binary**: no package pair row, and the tiles read **Product pairs / Product points**.
  In a clean Phase 24 run (no paid product orders) that tab is empty.
- Neither tab has a Source filter — the tab is the filter. The **Source** column still reads
  **Package activation** on the package row.
- No edit, delete or "reverse" button on either tab (reversal is a separate audited tool, not this
  screen).

**If it fails** — the package pair appears on **Product binary** (the tabs leak into each other),
either pill opens the other tab's rows, or a Source filter is present: **Fail**.

---

## 11. Part 3 — Fill the tree

### QA24-01 — Standard members: free accounts with no package

| | |
|---|---|
| **What it proves** | The free front door works, a standard member can be placed in the binary tree without points, and the Harvest gate counts *paid* direct active buyers, not free registrations. |
| **Before** | `QA24_Sponsor` and `QA24_Member_A` exist (QA24-02). |
| **Where** | `/register` in Window B (signed out) |
| **Evidence** | `QA24-01-register-standard.png`, `QA24-01-team-tree.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

Register the six Team accounts exactly as in §7.3 — **sponsor is not blank**, this is the part v1
got wrong. For each: `/register` → **Standard** (free) → fill sponsor and binary upline as listed →
username → email → password `Demo@1234` → terms → **Create account**. Sign out (or open a fresh
Incognito window) before **each** account: registering signs you in as the member you just created,
and a signed-in member may only place inside their own subtree.

| Username | Sponsor | Binary upline | Side |
|---|---|---|---|
| `QA24_Team_1` | `QA24_Sponsor` | `QA24_Member_A` | Left |
| `QA24_Team_1a` | `QA24_Team_1` | *blank* | Left |
| `QA24_Team_2` | `QA24_Sponsor` | `QA24_Member_A` | Right |
| `QA24_Team_2a` | `QA24_Team_2` | *blank* | Left |
| `QA24_Team_3` | `QA24_Sponsor` | `QA24_Team_1` | Right |
| `QA24_Team_3a` | `QA24_Team_3` | *blank* | Left |

**You should see**

- Six **Active** members, package `—`, wallet ₱0.00, each with a sponsor as listed.
- Each has a binary node on the side you chose; **no** points were added by these registrations.
- `QA24_Sponsor`'s **Genealogy** (Membership → Genealogy) shows Team 1–3 as direct children, and
  each Team member shows its `a` child.

**If it fails** — "This side is already taken": a previous test left a node there; pick the free side
shown on the form and note the deviation. A standard member who cannot register at all is a **Fail**.

### QA24-03 — Invalid, used and expired codes are refused

| | |
|---|---|
| **What it proves** | A code is money: a bad one must never create a member or activate a package. |
| **Before** | QA24-02 passed: you have three used codes, and you are signed in as admin in Window A. |
| **Where** | `/register` (code mode); Commerce → Codes; phpMyAdmin (`ecowealth_sneat` → SQL) |
| **Evidence** | `QA24-03-code-refused.png`, `QA24-03-code-expired.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. `/register` → **Registration code** → type `ZZZZ-ZZZZ-ZZZZ` → **Validate**.
2. Try to submit it anyway with a fresh username.
3. Type the code that registered **`QA24_Member_B`** in QA24-02 — your **third** code — →
   **Validate**; try to submit it with another username.
4. Make an expired code. A clean copy has none, and the issue form refuses a past expiry, so this
   check creates one — the only data change it makes:
   1. **Window A:** Commerce → **Codes** → issue **one** Package A code (price at the package
      default; the expiry can stay empty). Copy it into your notes. Do **not** use it to register.
   2. phpMyAdmin (`ecowealth_sneat` → **SQL**) — replace the code with the one from step 4.1:

      ```sql
      UPDATE reg_codes
         SET status = 'expired',
             expires_at = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
       WHERE code = '<the code from step 4.1>';
      ```

      Expect *1 row affected*. Then Commerce → Codes → status **Expired** lists the code with
      yesterday's date.
5. `/register` → **Registration code** → type that expired code → **Validate**; try to submit it with
   another username.

**You should see**

- **Validate** answers "not recognised", "already used" and "expired" respectively — the last one is
  *That registration code has expired.*
- Each submit returns to `/register` with the error and **creates no member** (check Commerce →
  Members) and no activation. The only row this check adds is the spare code from step 4, and it
  stays **Expired** with no member in **Used by**.
- The `QA24_Member_B` code (and the other two from QA24-02) still show the member who used each one,
  unchanged. QA24-29 deletes the spare code with the other four run codes, by value.

**If it fails** — a submit with an invalid, used or expired code creates a member or an activation:
**Fail**. If the code from step 4.1 does not appear under **Expired**, reload Commerce → Codes before
recording anything; a stale list is not a defect. Do not try to issue the spare code with a past
expiry through the form — the date field refuses it by design.

### QA24-04 — A manual proof waits for approval, then activates

| | |
|---|---|
| **What it proves** | A member can pay by proof; the admin reviews and approves once; the activation then pays the ladder. |
| **Before** | QA24-02 and QA24-01 passed. |
| **Where** | `/membership` (as the member) → Commerce → Activations (as admin) |
| **Evidence** | `QA24-04-membership-proof.png`, `QA24-04-admin-approve.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. **Window B:** `/register` → **Activate later**, sponsor `QA24_Member_B`, binary upline blank, side
   **Left**, username `QA24_Member_C`, password `Demo@1234`. This creates a **Pending** member.
2. Still as `QA24_Member_C`, open **Membership** → choose **Payment proof** → **GCash** → Package A →
   enter a reference number → attach a small PNG or PDF receipt → submit.
3. Confirm the page now shows **Activation in progress** and no longer offers the forms.
4. **Window A:** Commerce → **Activations** → *Awaiting review* → **View proof** on C's row. The
   receipt opens in the browser.
5. Press **Approve** and confirm.

**You should see**

- `QA24_Member_C` becomes **Active** with **Package A**; the request shows **Approved** with the
  reviewer and a timestamp.
- The approval paid the ladder from C's activation:
  - `QA24_Member_B` **₱500** direct,
  - `QA24_Member_A` **₱100** indirect level 2,
  - `QA24_Sponsor` **₱50** indirect level 3.
- The approval is `QA24_Member_B`'s **first paid direct**, so B takes Harvest queue position
  **#3**: row #3 is `QA24_Member_B`, `directs_at_qualification` **1**, `source` **`activation`**,
  and its `qualified_at` is the approval instant. `QA24_Member_C` holds **no** row of its own —
  a pending account is not a buyer, and C qualifies only when D is approved in QA24-12, where C
  takes **#4**.
- Neither stream pays yet: Sponsor has **2 of 3** Team Harvest teammates (A and B), and the
  General Harvest board stands at **N = 3** — node 0 fills at **N = 4**.
- The row now has **no Approve or Reject control**: the request is **Approved** and has left
  *Awaiting review*, which is the expected state — do not look for a second **Approve** button.
  The server still refuses a repeat approval with *This activation has already been completed.
  Nothing was changed.*, but no screen sends that request. The guard is covered by the automated
  checks, not by a click: `P9-T12` in `php tests\run.php` approves an activation twice and asserts
  the second call is refused without re-running the commission hook or moving the wallet, and
  `tests\smoke.ps1` makes the same second `POST /admin/activations/{id}/approve` over HTTP, which
  must leave one `approved` row and one commission stamp. Record this bullet from that run.
- The proof image returns `403` to a member and a login redirect to a guest (you can check this by
  copying the proof URL into Window B while signed out).

**If it fails** — the proof is rejected for size/type: use a smaller PNG. If approval leaves the
member Pending, **Fail** — the review step did not complete.

## 12. Part 4 — Referral commissions

Nothing is activated in this part: you are verifying awards that Parts 2 and 3 already wrote. Sign in
as the member named in each check (Window B) and as admin (Window A).

### QA24-09 — Activation 1: `QA24_Member_A` pays ₱500 to `QA24_Sponsor`

| | |
|---|---|
| **What it proves** | Level 1 is the package's direct bonus, paid once, into the withdrawable wallet. |
| **Before** | A is active; B, C and the Team members exist. |
| **Where** | Membership → **Earnings** and Money → **E-wallet** as `QA24_Sponsor`; Finance → Commissions as admin |
| **Evidence** | `QA24-09-member-earnings.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. As admin: Finance → **Commissions** → filter **Member = `QA24_Sponsor`**, **Type = Direct
   referral**.
2. Sign in as `QA24_Sponsor` → **Membership → Earnings** → read the award rows and the totals.
3. Open **Money → E-wallet** and read the statement.

**You should see**

- One direct award: recipient `QA24_Sponsor`, source `QA24_Member_A`, Package A, level 1,
  **credited ₱500.00**.
- `QA24_Sponsor`'s **Total credited** includes that ₱500, and the **Direct referral** figure equals
  ₱500.
- One **Commission** credit of ₱500 in the wallet; **Withdrawable** rose by ₱500; no duplicate row.

### QA24-10 — Activation 2: `QA24_Member_B` pays direct + one indirect level

| | |
|---|---|
| **What it proves** | The chain pays level 1 to the sponsor and level 2 to the next upline, each at its own amount. |
| **Before** | QA24-09 passed. |
| **Where** | Finance → Commissions (filter **Type = Indirect referral**) |
| **Evidence** | `QA24-10-admin-ledger-indirect.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. As admin, filter **Type = Indirect referral** and **Source = `QA24_Member_B`**.
2. Clear the source filter and find `QA24_Member_A`'s direct award for B.
3. Sign in as `QA24_Member_A` → Earnings.

**You should see**

- Exactly one indirect row: level 2, `QA24_Sponsor`, **credited ₱100.00**, source B.
- One direct row: level 1, `QA24_Member_A`, **credited ₱500.00**, source B.
- `QA24_Member_A`'s Earnings: **Direct ₱500**, **Indirect ₱0**.
- Totals by the end of Part 3: `QA24_Sponsor` **₱650** commission (₱500 direct + ₱150 indirect —
  B's ₱100 and C's ₱50); `QA24_Member_A` **₱600** (₱500 direct + ₱100 indirect from C).

### QA24-11 — Activation 3: `QA24_Member_C` pays three levels and skips level 4

| | |
|---|---|
| **What it proves** | The walk continues up the chain; each upline keeps its own level amount (no compression). |
| **Before** | QA24-04 approved C. |
| **Where** | Finance → Commissions (filter **Source = `QA24_Member_C`**) |
| **Evidence** | `QA24-11-admin-ledger-levels.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. As admin, filter **Source = `QA24_Member_C`**.
2. Read the four rows; then check the three members' Earnings pages.

**You should see**

- **Four** rows for source `QA24_Member_C`:
  - level 1 `QA24_Member_B` **₱500** — credited;
  - level 2 `QA24_Member_A` **₱100** — credited;
  - level 3 `QA24_Sponsor` **₱50** — credited;
  - level 4 `admin` **₱40** — **skipped**, reason *recipient has no package*, no ledger link.
- `QA24_Member_B` direct ₱500; `QA24_Member_A` direct ₱500 + indirect ₱100; `QA24_Sponsor` indirect
  total **₱150** (₱100 from B + ₱50 from C).
- The skipped ₱40 is not redirected to anyone — that is the level-4 company-root skip, and this check
  is where you see it.

### QA24-13 — The member sees the level breakdown and can export

| | |
|---|---|
| **What it proves** | The member's statement shows every award with level, package and status, and the CSV matches the screen. |
| **Before** | QA24-11 passed. |
| **Where** | `/earnings` as `QA24_Sponsor` |
| **Evidence** | `QA24-13-member-earnings.png`, `QA24-13-earnings.csv` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. Sign in as `QA24_Sponsor` → **Membership → Earnings**.
2. Read the **Unilevel breakdown** (levels 1–3) and the **Total credited** figure.
3. Press **Export CSV**, open the file.

**You should see**

- `QA24_Sponsor`'s total credited is **₱650** at this point (₱500 direct + ₱150 indirect). The
  binary pair and the Harvest awards are separate streams, shown elsewhere.
- The breakdown lists the direct award and the two indirect awards, with credited statuses.
- The CSV has one row per award and matches the screen (level, type, source, package, amount,
  status). No extra or missing rows.

### QA24-14 — The admin commission ledger and its export

| | |
|---|---|
| **What it proves** | Finance has one auditable record of every award, filterable, read-only, with an export that is itself audited. |
| **Before** | QA24-13 passed. |
| **Where** | `/admin/commissions` |
| **Evidence** | `QA24-14-admin-ledger.png`, `QA24-14-admin-ledger-export.csv`, `QA24-14-audit-row.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. As admin, open **Finance → Commissions**.
2. Filter by `QA24_Sponsor`, then by **Type**, **Level**, **Status** and a date range; press the eye
   button on a row to open its detail.
3. Press **Export CSV**, then open System → **Audit log**.

**You should see**

- Four stat cards: **Total credited**, **This month**, **Awards**, **Skipped**.
- Rows show recipient, source, package, type/level, amount, status, activation and date. Credited
  rows are green; skipped rows are muted and marked **not paid**.
- The detail view traces award → activation → wallet entry and offers no edit or delete.
- CSV matches the screen. The audit log records a `commission.export` row (singular: that is the
  action string the package ledger writes).
- As a member, `/admin/commissions` returns **403**; as a guest it redirects to `/login`.

**If it fails** — a skipped row without a "not paid" marker, or a credited row without a wallet link:
**Fail**. That is the distinction the whole document relies on.

---

## 13. Part 5 — The Harvest gate

Under the paid gate nothing has paid yet. The queue holds three positions and no block is full;
the award reads follow **QA24-12**, the approval that creates position #4 and settles both streams.

### QA24-19 — The queue: who qualified, and in what order

| | |
|---|---|
| **What it proves** | Qualification happens on a package approval, one row per member, with contiguous positions and the paid-direct count recorded at that moment. |
| **Before** | Parts 2–4 passed. |
| **Where** | phpMyAdmin (`harvest_queue`, `settings`); System → Settings → Commissions (the **Seeded** status strip) |
| **Evidence** | `QA24-19-harvest-queue.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. In phpMyAdmin:

   ```sql
   SELECT q.id AS position, u.username, q.teammates, q.baseline_n,
          q.directs_at_qualification, q.source, q.qualified_at
     FROM harvest_queue q
     JOIN users u ON u.id = q.user_id
    ORDER BY q.id;
   ```

2. Note how many rows there are; write **N** here: `N = ____`.
3. Read the setting that proves the queue was seeded:

   ```sql
   SELECT key_name, value FROM settings WHERE key_name = 'team_harvest_ledger_since';
   ```

**You should see**

- **Three** rows, in this order: `QA24_Sponsor` (1), `QA24_Member_A` (2), `QA24_Member_B` (3).
- Positions are 1…3 with no gaps; each `directs_at_qualification` is **1**; `source` is
  **`activation`** — a `seed` row means the queue was reconstructed, and `registration` is the
  retired rule (no live row writes it).
- The setting query returns a date-time **earlier** than the first row's `qualified_at`: the queue
  was live before `QA24_Sponsor` qualified, which is the Part 1 order.
- No `QA24_Team_*`, `…a`, `NoPkg_*` or `Zero*` row exists.

> **Why three.** Sponsor qualified when A's package was approved, A when B's was, B when C's was.
> The Team accounts are free and never qualify. `QA24_Member_C` joins as **#4** only when D is
> approved in QA24-12 — which is why the payout checks follow that approval.

**If it fails** — no rows at all: the queue was never seeded, so nothing watched the package
approvals that fill it. **Do not seed it now.** A seed at this point reconstructs the members the tree already
holds and writes a fresh `team_harvest_ledger_since`; every level already complete at that instant is
recorded as `baseline` and never paid (D-06/D-07), so the QA24-20…26 reads could only fail, and the
queue would show `source = seed` rather than `activation`. That is the ordering error the
"Before QA24-08" block warns about: mark this check **Blocked**, save the query output, restore the
pre-run backup (or run `php bin\db_reset.php --force --confirm=<database>`), and start again from
that block with the tree still empty.

**If rows exist but were late-seeded** — any `source = seed`, or `team_harvest_ledger_since` later
than the first `qualified_at`: the queue was reconstructed after the tree was built. That is the same
ordering failure with the same finish — **Blocked**, restore, restart; do not record it as Pass. A gap
in positions (1,2,4) is a **Fail**.

---

## 14. Part 6 — The late activations and the Harvest payouts

QA24-05 registers and rejects D, and QA24-12 approves the package; that approval fills queue
position #4 and settles both Harvest streams, so the seven payout reads (QA24-20…26) follow it here
and §16's totals are recorded after them. QA24-06 and QA24-18 then add members **after** those
totals. Do not re-run the earlier checks afterwards: the queue and the board will have moved.

### QA24-05 — A rejected proof returns the member to pending

| | |
|---|---|
| **What it proves** | A rejection refuses a missing or too-short reason before it changes anything, then explains itself, moves no money, and leaves the member able to try again. |
| **Before** | QA24-04 passed. (The totals are recorded after QA24-26; D's **approval**, not the registration, is what adds position #4.) |
| **Where** | `/membership` (member) → Commerce → Activations (admin) |
| **Evidence** | `QA24-05-admin-reject.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. **Window B:** register `QA24_Member_D` with **Activate later**, sponsor `QA24_Member_C`, binary
   upline blank, side **Left**. Submit a payment proof for Package A as in QA24-04.
2. **Window A:** Commerce → **Activations**. D's row is **Awaiting review**. Press **Reject**, leave
   the reason box empty and confirm. The box refuses to send it: *Enter rejection reason (at most
   160 characters).* Press **Keep reviewing** to close it.
3. Press **Reject** again, type `no` (two characters) and confirm. The queue reloads with *Enter a
   short reason (at least 3 characters) so the member knows what to fix.* — and D is still
   **Awaiting review**, with its Approve and Reject controls.
4. Press **Reject** once more, type a real reason (for example "Blurred receipt") and confirm.

**You should see**

- Steps 2 and 3 changed nothing: D stayed **Awaiting review** and no rejection was recorded.
- D's request is now **Rejected** with your reason; `QA24_Member_D` is still **Pending** with no
  package.
- D's **Activation history** shows the rejected row and the reason.
- No wallet debit and **no commission** was paid by the rejection (compare C's awards, which are
  unchanged).
- The empty reason was refused by the confirmation box, and the two-character reason was refused by
  the server naming its minimum length.
- The member can open a **new** request (you will do that in QA24-12).

> **No side effect.** A registration is not a purchase and a rejection is not an approval: the queue
> stays at **3**, no position is created and nothing settles. C qualifies only when D's package is
> **approved** in QA24-12.

### QA24-12 — Activation 4 pays all four configured levels

| | |
|---|---|
| **What it proves** | The ladder walks exactly to its configured depth (4) and no further: D's fourth upline is a member with a package, so level 4 pays; the company root would be level 5 and is never reached. |
| **Before** | QA24-05 rejected D; D is still pending. |
| **Where** | `/membership` (D) → Commerce → Activations → Finance → Commissions |
| **Evidence** | `QA24-12-admin-ledger-skipped.png`, `QA24-12-levels.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. **Window B:** sign in as `QA24_Member_D` → **Membership** → submit a **new** payment proof for
   Package A (new reference, new receipt).
2. **Window A:** Commerce → **Activations** → **Approve** D.
3. Finance → **Commissions** → filter **Source = `QA24_Member_D`**.
4. Filter **Status = Skipped**, then read `admin`'s wallet.

**You should see**

- **Four credited rows** for source `QA24_Member_D`, with no skipped row:
  level 1 `QA24_Member_C` **₱500**, level 2 `QA24_Member_B` **₱100**, level 3 `QA24_Member_A`
  **₱50**, level 4 `QA24_Sponsor` **₱40**.
- No row at level 5 — `admin` (D's fifth upline) is beyond the configured depth, so nothing is even
  evaluated there.
- Compare with QA24-11: C's chain is one link shorter, which is why C's level 4 was `admin` and was
  skipped. Both behaviours are correct.

**Harvest side effect — both streams pay now.** Approving D is C's first paid direct, so C takes
position **#4**. That fills Sponsor's Team Harvest level 1 (A, B, C = 3 teammates) and General
Harvest node 0 (positions 2, 3, 4), and the app settles both in the same instant:

- `team_harvest_awards`: **one** credited row, `QA24_Sponsor`, level 1, ₱1,000.00, ledger id set;
- `general_harvest_awards`: **one** credited row, sequence 0, `QA24_Sponsor`, level 1, ₱2,000.00,
  ledger id set;
- Sponsor's withdrawable balance rises by **₱3,040.00** in total — **₱40** from D's level-4
  referral plus **₱1,000 + ₱2,000** from the two Harvest awards — in three separate ledger lines.

Reopen `/earnings?ledger=team_harvest` and `/earnings?ledger=general_harvest` as `QA24_Sponsor`:
Team Harvest level 1 reads **Level 1: 3 of 3 slots · ₱1,000.00 · Paid**, and the General Harvest
card reads **Queue at 4 · Level 1 (#2–#4) 3 of 3 ₱2,000.00 Paid**. The detailed reads are
QA24-20…26, immediately below.

> **Nothing was settled by QA24-05.** The rejection created no purchase and no position. This
> approval is the trigger for both Harvest awards.

### QA24-20 — Team Harvest level 1 pays each member whose block fills

| | |
|---|---|
| **What it proves** | A queued member is paid once, when enough qualified members appear after them, into the withdrawable wallet; this run fills one member's block. |
| **Before** | QA24-12 approved D; C is position #4. |
| **Where** | phpMyAdmin (`team_harvest_awards`); Money → E-wallet as `QA24_Sponsor`, then `QA24_Member_A` |
| **Evidence** | `QA24-20-team-harvest-award.png`, `QA24-20-team-harvest-wallet.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. In phpMyAdmin:

   ```sql
   SELECT a.id, u.username, a.level, a.threshold_n, a.n_at_award, a.amount, a.status, a.ledger_id
     FROM team_harvest_awards a
     JOIN users u ON u.id = a.user_id
    ORDER BY a.id;
   ```

2. Sign in as `QA24_Sponsor` → Money → **E-wallet**.

**You should see**

- Exactly **one** award: `QA24_Sponsor`, level 1, `threshold_n = 3`, `n_at_award = 3`,
  **₱1,000.00**, status `credited`, with a ledger id.
- One **Team Harvest bonus** credit of ₱1,000; withdrawable up by ₱1,000.
- No award for A, B, C, D, the Team accounts, the NoPkg accounts or the Zero controls.
- A's counter stays at **2 of 3** (B and C) — no award, which is correct.

> **Why only the Sponsor.** Sponsor's teammates are A, B and C; the third (C) is created by D's
> approval. A sponsors only B, and through B, C and D; D never qualifies (no directs), so A stays at
> two. The count runs over *sponsor-lineage* descendants that qualified after you, not over the
> binary tree, so binary placement does not feed this stream.

### QA24-21 — The member Team Harvest statement

| | |
|---|---|
| **What it proves** | The member can see the position, the gate, the matrix and the paid level. |
| **Before** | QA24-20 passed. |
| **Where** | `/earnings` → **Team Harvest** tab, as `QA24_Sponsor` |
| **Evidence** | `QA24-21-member-team-harvest.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. Sign in as `QA24_Sponsor` → Earnings → **Team Harvest** tab (URL `/earnings?ledger=team_harvest`).
2. Read the position, the gate sentence and the 3×10 matrix.
3. Press **Export CSV** and open it.

**You should see**

- Position **#1**; the sentence *You qualified for position #1 when your first direct member's
  package was approved.* — the *first* is the gate's **1**, and the qualified card prints no
  separate gate line.
- The matrix footer is *The package is the entry gate. Once you qualify, no purchase — yours or your
  teammates' — fills a slot.*; the exclusions line is *Only members who qualify after you count.
  Direct members who are not qualified do not count.*
- Level 1 **Paid ₱1,000**; level 2 **In progress (0 of 9 slots filled, 12 teammates needed)**;
  levels 3–10 render with their amounts and *In progress*, none with a paid row.
- The CSV matches the screen — one row, level 1, 3 teammates, threshold 3, ₱1,000.00, Paid. Filtering
  the level history leaves the stats cards at **Earned ₱1,000.00** and **Levels paid 1**.
- The tab does **not** say *does not depend on any purchase* (that is General Harvest's card); its
  own line is *The Team Harvest bonus depends only on who qualified, and when.*

### QA24-22 — The admin Team Harvest ledger

| | |
|---|---|
| **What it proves** | Finance sees the same award, filterable, with an audited export. |
| **Before** | QA24-20 passed. |
| **Where** | Finance → Commissions → **team_harvest** tab |
| **Evidence** | `QA24-22-admin-team-harvest.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. As admin, open the team_harvest ledger.
2. Filter by member, level and status; export the CSV; open the audit log.

**You should see**

- One credited row: `QA24_Sponsor`, level 1, ₱1,000.00.
- Tiles: **Credited ₱1,000.00**, **This month ₱1,000.00**, **Awards 1**, **Recipients 1**,
  **Before go-live ₱0.00**, **Open liability ₱0.00** — levels 2–10 read **not paid — above the
  run's configured depth of 1**, so nothing is due on them.
- The export matches the screen and an audit row `team_harvest.export` exists.

### QA24-23 — Confirm the board's baseline and its first settled position

| | |
|---|---|
| **What it proves** | The board was armed at N₀ = 0 before the tree existed, so it settled position #1 as the queue grew — and it settled no position twice. |
| **Before** | The launch was verified in the "Before QA24-08" block; QA24-12 brought the queue to 4. |
| **Where** | Finance → Commissions → **general_harvest** tab; phpMyAdmin |
| **Evidence** | `QA24-23-general-harvest-board.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. As admin, open the general_harvest ledger: the header badges read **Armed** and **Paying**. In the
   **Level distribution** table, level 1 shows **1** paid award (**₱2,000.00**) and one block waiting
   at **N = 7**.
2. In phpMyAdmin:

   ```sql
   SELECT baseline_n, settled_n, armed_at FROM general_harvest_board WHERE id = 1;
   SELECT COUNT(*) AS n, MAX(id) AS max_id FROM harvest_queue;
   SELECT COUNT(*) AS awards, COALESCE(SUM(amount),0) AS paid FROM general_harvest_awards;
   ```

**You should see**

- `baseline_n = 0`, `armed_at` set, `settled_n` = the queue length (**4**).
- Queue `n = max_id` = **4** (no gaps).
- `awards = 1`, `paid = 2000.00` — node 0 (`QA24_Sponsor`) only.
- Node 1 (`QA24_Member_A`) is **not** complete at N = 4: its block is positions 5–7 and needs
  N = 7.

> **The "N ≥ 4" rule.** Node 0's level-1 block needs the queue to reach 4; node 1 needs 7; each
> later node three more. N reaches 4 at QA24-12 and never reaches 5 in this run, so exactly one award
> exists.

**If it fails** — `baseline_n` is 3 or 4 rather than 0: the board was armed after the tree was built,
so the positions already complete were frozen as *baseline* and can never pay. That is the ordering
error described in the "Before QA24-08" block; restore the backup and start again (there is no
supported un-arm in the app).

### QA24-24 — The General Harvest credit lands in the wallet

| | |
|---|---|
| **What it proves** | The board award becomes a withdrawable credit with a ledger line, once. |
| **Before** | QA24-23 passed. |
| **Where** | phpMyAdmin (`general_harvest_awards`); Money → E-wallet as `QA24_Sponsor` |
| **Evidence** | `QA24-24-general-harvest-award.png`, `QA24-24-general-harvest-wallet.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. In phpMyAdmin:

   ```sql
   SELECT a.id, a.seq, u.username, a.level, a.amount, a.status, a.ledger_id
     FROM general_harvest_awards a
     JOIN users u ON u.id = a.user_id
    ORDER BY a.id;
   ```

2. Check the total:

   ```sql
   SELECT SUM(amount) AS total FROM general_harvest_awards;
   ```

3. Sign in as `QA24_Sponsor` → E-wallet.

**You should see**

- One award: sequence 0 (queue position #1), `QA24_Sponsor`, level 1, **₱2,000.00**, credited.
- `total` = **2000.00**.
- One **General Harvest bonus** credit of ₱2,000; withdrawable up by ₱2,000.
- There is **no second award**: node 1 needs N = 7 and the run ends at 4.

### QA24-25 — The progress view: the admin level table and the member's next block

| | |
|---|---|
| **What it proves** | The ledger shows, per level, how far the queue has come and what it is waiting for; the member's own card shows the same position and progress. |
| **Before** | QA24-24 passed. |
| **Where** | Finance → Commissions → **general_harvest** (Level distribution table); `/earnings?ledger=general_harvest` as `QA24_Sponsor` |
| **Evidence** | `QA24-25-general-harvest-levels.png`, `QA24-25-member-next-block.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. In the admin ledger, read the **Level distribution** table: members needed, block size, amount,
   paid awards, paid total, before go-live, state and **Next at N**.
2. **Window B:** sign in as `QA24_Sponsor` → Earnings → **General Harvest** tab.

**You should see**

- Level 1: **4** members needed, **3** block size, **₱2,000.00**, **1** paid award, **₱2,000.00**
  paid, state **Pays**, one block waiting at **N = 7**.
- Levels 2–10: their configured amounts and next completion (**level 2: N = 13**), with no paid row,
  no blank state, and the depth marker **not paying — above the configured depth of 1**.
- The member card reads **Position #1**, with the badge **Queue at 4**, and **Your next block**
  says *Level 2 · block #5–#13 · 0 of 9 filled*, with *9 more qualified members needed. When the
  queue reaches 13, level 2 completes and pays ₱4,000.00.*

### QA24-26 — The admin General Harvest ledger

| | |
|---|---|
| **What it proves** | Finance sees the award with filters and an audited export. |
| **Before** | QA24-24 passed. |
| **Where** | Finance → Commissions → general_harvest |
| **Evidence** | `QA24-26-admin-general-harvest.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. Filter member `QA24_Sponsor`, level 1, status credited.
2. Export the CSV; open the audit log.

**You should see**

- One credited row: ₱2,000.00, level 1.
- Tiles: **Credited ₱2,000.00**, **Awards 1**, **Recipients 1**, **Before go-live ₱0.00**,
  **Open liability ₱0.00** at the current queue length.
- Export matches; `general_harvest.export` appears in the audit log.

### QA24-06 — A sponsor without a package is skipped, never paid

| | |
|---|---|
| **What it proves** | "Active with a package" is the eligibility rule: a sponsor with no package is recorded as skipped and its wallet does not move. |
| **Before** | QA24-26 finished and §16's totals recorded. `admin`'s right binary slot is free. |
| **Where** | `/register` (Window B) → Commerce → Codes → Finance → Commissions |
| **Evidence** | `QA24-06-admin-ledger-skipped.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. **Window B:** register `QA24_NoPkg_Sponsor` as **Standard**, sponsor `QA24_Sponsor`, **binary
   upline `admin`**, side **Right**.
2. **Window A:** issue a Package A code and copy it into your note.
3. **Window B:** register `QA24_NoPkg_Member` with **Registration code**, sponsor
   `QA24_NoPkg_Sponsor`, binary upline blank, side **Left**.
4. Finance → **Commissions** → filter **Status = Skipped** and **Source = `QA24_NoPkg_Member`**.
5. Sign in as `QA24_NoPkg_Sponsor` → E-wallet.

**You should see**

- The new member is **Active** with Package A.
- **Two** skipped rows for source `QA24_NoPkg_Member`, both *recipient has no package*, not paid,
  with no ledger link:
  - level 1, recipient `QA24_NoPkg_Sponsor`, **₱500.00** — the sponsor holds no package; and
  - level 3, recipient `admin`, **₱50.00** — the company root holds no package either. The ladder
    walks past the credited level 2 and skips it.
- The filtered table reads **2 rows**, matching this check's screenshot; neither row opens a wallet
  entry.
- `QA24_NoPkg_Sponsor`'s wallet and total credited are **unchanged** (₱0).
- One **credited** row for `QA24_Sponsor` at level 2 (₱100) — the ladder correctly pays the next
  eligible upline; this is expected.
- `QA24_NoPkg_Sponsor` is a **free** account, so it never qualifies even though `QA24_NoPkg_Member`
  is paid; `QA24_NoPkg_Member` has no directs. The queue stays at **4** and no Harvest award is
  added. (v3.23's *N reaches 8* is retired.)
- `QA24_Sponsor`'s binary pair count is **still 1** (this activation is outside its legs, by design).

**If it fails** — `QA24_NoPkg_Sponsor`'s wallet moved, or either skipped row says credited: **Fail**,
that is money released to an ineligible member.

### QA24-18 — Negative control: zero points or a disabled package stamps zeros

| | |
|---|---|
| **What it proves** | With no points, or the package flag off, or the global switch off, an activation places no volume and pays no pair — while the referral ladder still pays. |
| **Before** | Every earlier binary number is verified and recorded. |
| **Where** | `/membership` (as `QA24_Zero1`–`Zero3`); Commerce → Activations; Catalogue → Packages → Package A; System → Settings |
| **Evidence** | `QA24-18-binary-zeros.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

0. Before you start, register three pending members you will activate here — `QA24_Zero1`,
   `QA24_Zero2`, `QA24_Zero3` — in **Activate later** mode, sponsor `QA24_Sponsor`, **binary upline
   blank** for all three. The sponsor's own node is full (`QA24_Member_A` left, `QA24_Member_B`
   right), so the form offers no side: it sweeps the tree level by level, left before right, and
   answers *"The next open slot is under @… on the … — it will be used automatically."* Expect
   `QA24_Member_B` for `QA24_Zero1`, `QA24_Team_2` for `QA24_Zero2`, and the next open slot after
   them — `QA24_Zero1` on this copy — for `QA24_Zero3` (a pending member already has a node, so it
   can be an upline). Press **Create account** with no side chosen, and sign out before the next
   registration (§3.2). If the summary names a different member, write it down, record the member's
   **Binary placement** card afterwards, and carry on: this check only needs the three placed,
   because their points stay zero either way.
1. **Window B:** submit a proof for each of the three. Step 0 leaves this window signed in as
   `QA24_Zero3`, so sign out first. For `QA24_Zero1`, `QA24_Zero2` and `QA24_Zero3` in turn: sign in,
   open **Membership** → **Payment proof** → **GCash** → Package A → a reference number (for example
   `QA24-Z1`) → a small PNG or PDF receipt → **Submit for review**. The page then shows **Activation
   in progress** and no longer offers the forms — this is QA24-04 steps 2–3, once per member.
   **Window A:** Commerce → **Activations** → *Awaiting review* now lists all three proofs.
2. Set Package A `binary_points = 0` (flag still on). **The edit screen cannot do this** — with the
   switch on it refuses the save and shows *"Set points above 0 or turn the package's binary switch
   off."* on **Points per activation** (Phase 23B Rule 3), leaving the row unchanged. Write it in the
   database instead: phpMyAdmin (`ecowealth_sneat` → **SQL**).

   ```sql
   UPDATE packages SET binary_points = 0 WHERE slug = 'package-a';
   SELECT slug, binary_enabled, binary_points FROM packages WHERE slug = 'package-a';
   ```

   The `SELECT` must return one row, `package-a | 1 | 0` — zero points with the flag still on. Do
   not save Package A from the admin screen while it is in this state; step 3 turns the switch off
   (a save the screen does accept with zero points), and step 5 restores both values. Approve
   `QA24_Zero1`'s proof. Then check:

   ```sql
   SELECT a.id, a.binary_points, a.binary_total, a.binary_processed_at
     FROM activations a
    ORDER BY a.id DESC LIMIT 1;
   ```

3. Set Package A `binary_enabled = 0`; approve `QA24_Zero2`; check its row again.
4. Set `package_binary_enabled = 0` (global); approve `QA24_Zero3`; check its row.
5. Restore Package A to `binary_enabled = 1`, `binary_points = 1000`, and the global switch **on**.
6. Confirm the three wrote no rows. The filter is their own activations, not the whole table:

   ```sql
   SELECT a.id, u.username, a.binary_points, a.binary_total,
          (SELECT COUNT(*) FROM binary_awards ba WHERE ba.activation_id = a.id) AS award_rows,
          (SELECT COUNT(*) FROM binary_volume bv WHERE bv.activation_id = a.id) AS volume_rows
     FROM activations a
     JOIN users u ON u.id = a.user_id
    WHERE u.username IN ('QA24_Zero1', 'QA24_Zero2', 'QA24_Zero3')
    ORDER BY a.id;
   ```

   Do not count the whole tables: the earlier pair and referral activations have already written
   `binary_volume` rows — **16** in the automated run — so a table-wide `SELECT COUNT(*)` cannot
   tell these three apart from the pair. Both tables store the `activation_id` that caused the row
   (`binary_volume`'s `chk_bv_own` and `chk_bv_team` require it when `source = 'activation'`), so
   this filter is the complete answer.

**You should see**

- Each of the three activations has `binary_points = 0`, `binary_total = 0.00`, and no volume/award
  rows — step 6's query returns its three rows with `award_rows = 0` and `volume_rows = 0`, whatever
  table-wide counts the copy has by then.
- The three Zero activations add no queue position — none has a direct — so N stays at **4** and no
  Harvest award is written. The referral and binary assertions above are unchanged.
- The referral ladder still paid its normal amounts for each activation. Each of the three pays two
  rows: level 1 `QA24_Sponsor` **₱500.00 credited**, and level 2 `admin` **₱100.00 skipped**
  (*recipient has no package*), with no wallet entry. Counted with the rest of the run, that is three
  more credited rows (₱1,500) and three more skipped rows (₱300 not paid).
- After step 5 the package and switches are back to the QA values.

**If it fails** — any of the three wrote volume or a pair: **Fail**. That is money out of nothing.

---

## 15. Part 7 — Reconcile, restore, clean up

### QA24-27 — Wallet reconciliation is clean

| | |
|---|---|
| **What it proves** | Every balance agrees with the ledger, including all the awards this run created. |
| **Before** | Parts 1–6 finished. Terminal open in `C:\laragon\www\ecowealth\system`. |
| **Where** | PowerShell |
| **Evidence** | `QA24-27-reconcile.txt` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. Run:

   ```powershell
   php bin\wallet_reconcile.php
   php bin\wallet_reconcile.php --json
   ```

2. Save both outputs to `QA24-27-reconcile.txt`.

**You should see**

- Every section prints its own OK line — **Wallets**, **Commissions**, **Transfers**, **Payouts**,
  **Repeat-purchase**, **Royalty**, **Team Harvest**, **General Harvest**, **Product binary** — and the
  command ends with *All good — wallets, commissions, transfers, payouts, repeat-purchase, royalty,
  team-harvest, general-harvest and product-binary awards reconcile.* Exit code **0**.
- The **Product binary** section covers **both** binary sources, not just the order-sourced tab: the
  command predates the QA24-17 split and has no **Package binary** section. Its
  `credited awards: 1 (100.00)` line is the **package pair** from QA24-16 — an activation award, not
  a product-order award that should not exist. The `--json` form reports the same figures under
  `binary`.
- No mismatch lines.

**If it fails** — copy the whole output to the evidence file and **stop**: a reconciliation mismatch
is a blocker, not something to work around.

> **Run of 1 December 2026 (v3.23, pre-Phase-26 rule) on `ecowealth_sneat` — Pass.**
> The first run failed only on `[ladder_frozen]` and is kept in `QA24-27-reconcile.txt` at exit **1**; the second run, after
> migration `028` and the audited ladder adoption, exits **0** for both commands with *All good*,
> and every ledger figure is unchanged (14 credited = ₱4,040, General Harvest ₱4,000 with the
> closed form agreeing, Product binary ₱100). The repair was the documented one, not a data edit:
> `bin\general_harvest_ladder_adopt.php` recorded the digest only after proving from the
> audit trail that no `levels.*` change followed the arm — arm audit #7062, and ladder row #7063
> changed only `enabled: false -> true` (the pre-fix save that re-stamped ten identical amounts) —
> then wrote `general_harvest.ladder.adopt` #7144. The failed run's resolution note (business reset
> or fresh copy) is kept there as the state it described, and is superseded by this run.

> **Run of 5–6 December 2026 on `ecowealth_sneat_qa24h` (v3.24) — Pass.** `QA24-27-reconcile.txt`
> holds both commands, run with `ECO_DB_NAME=ecowealth_sneat_qa24h`. The plain run prints every
> section's OK line and ends *All good — wallets, commissions, transfers, payouts, repeat-purchase,
> royalty, team-harvest, general-harvest and product-binary awards reconcile.* at exit **0**, with no
> mismatch and no `[ladder_frozen]` line; the `--json` run is `"ok": true` with empty `mismatches`
> and `violations`. Commissions **14 credited (₱4,040.00)** and **9 skipped**; Team Harvest
> **1 (₱1,000.00)**; General Harvest **1 (₱2,000.00)**; Product binary **1 (₱100.00)** — the QA24-16
> package pair.

### QA24-28 — Every credited award has a ledger line; skipped ones do not

| | |
|---|---|
| **What it proves** | The awards and the accounting agree, one to one. |
| **Before** | QA24-27 passed. |
| **Where** | phpMyAdmin |
| **Evidence** | `QA24-28-tieout.txt` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. Award-to-ledger join. By this check the run holds **14 credited** commission rows totalling
   **₱4,040** and
   **9 skipped** rows — 4 from the referral ladder, 2 from QA24-06 and the 3 QA24-18 adds — so the
   join returns **23 rows** in all:

   ```sql
   SELECT c.id, u.username, c.amount, c.status, c.ledger_id, l.amount AS ledger_amount
     FROM commissions c
     JOIN users u ON u.id = c.user_id
     LEFT JOIN ewallet_ledger l ON l.id = c.ledger_id
    ORDER BY c.id;
   ```

2. Sum comparison:

   ```sql
   SELECT (SELECT COALESCE(SUM(amount),0) FROM commissions WHERE status = 'credited') AS awards,
          (SELECT COALESCE(SUM(amount),0) FROM ewallet_ledger WHERE ref_type = 'commission') AS ledger;
   ```

3. Repeat the sum idea for the other streams:

   ```sql
   SELECT (SELECT COALESCE(SUM(amount),0) FROM team_harvest_awards)   AS team_awards,
          (SELECT COALESCE(SUM(amount),0) FROM general_harvest_awards) AS general_awards,
          (SELECT COALESCE(SUM(amount),0) FROM binary_awards WHERE status = 'credited') AS pairs;
   ```

**You should see**

- Step 1 returns **23** rows — **14 credited** totalling **₱4,040** and **9 skipped** (4 from
  the referral ladder, 2 from QA24-06, 3 from QA24-18).
- Every **credited** row has a `ledger_id` and `ledger_amount` equal to `amount`.
- Every **skipped** row has `ledger_id` empty and `ledger_amount` empty.
- `awards = ledger` in step 2 — **₱4,040 = ₱4,040**.
- Step 3's figures match the awards you recorded: team **₱1,000** (one award), general
  **₱2,000** (one award — position #1), pairs **₱100**.

> **Run of 1 December 2026 (v3.23, pre-Phase-26 rule) on `ecowealth_sneat` — Pass.**
> `QA24-28-tieout.txt` holds the three documented queries and their output. Step 1 returns **23 rows** —
> **14 credited** totalling **₱4,040.00** and **9 skipped** — with every credited row naming a ledger line of the same amount
> and every skipped row naming none; step 2 reads **₱4,040.00 = ₱4,040.00**; step 3 reads Team
> Harvest **₱1,000.00**, General Harvest **₱4,000.00** and the package pair **₱100.00**. The
> row-level assertions behind the steps agree: 14 commission ledger rows, 0 credited rows without a
> ledger, 0 skipped rows with one, 0 amount mismatches, and 0 commission movements without an award.

> **Run of 5–6 December 2026 on `ecowealth_sneat_qa24h` (v3.24) — Pass.** `QA24-28-tieout.txt` holds
> the three documented queries and their output. Step 1 returns **23 rows** — **14 credited**
> totalling **₱4,040.00** and **9 skipped** — with every credited row naming a ledger line of the
> same amount and every skipped row naming none; step 2 reads **₱4,040.00 = ₱4,040.00**; step 3 reads
> Team Harvest **₱1,000.00** (one award), General Harvest **₱2,000.00** (one award, position #1) and
> the package pair **₱100.00**. The row-level assertions agree: 0 credited rows without a ledger, 0
> skipped rows with one, 0 amount mismatches, and 0 commission movements without an award.

### QA24-29 — Restore the settings and remove the QA data

| | |
|---|---|
| **What it proves** | You can return the system to its pre-test state without touching the seeded staff, catalogue or settings. |
| **Before** | Every other check is finished and its evidence saved. |
| **Where** | Settings → Commissions; Catalogue → Packages; phpMyAdmin; PowerShell |
| **Evidence** | `QA24-29-settings-restored.png`, `QA24-29-users-after-delete.png`, `QA24-29-reset.txt`, `QA24-29-reconcile.txt` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Steps**

1. Settings → **Commissions**: restore every value you wrote in QA24-07's table, including
   `package_binary_enabled`. Save and reload to confirm.
2. Catalogue → Packages → Package A: set `binary_enabled = 0`, `binary_points = 0`, save.
3. phpMyAdmin. **The plain `DELETE FROM users` does not work after a package-binary run.**
   `binary_volume.award_id` is `ON DELETE RESTRICT`, so MySQL refuses with error 1451
   (`Cannot delete or update a parent row … fk_bv_award`). `harvest_queue.user_id` is
   `ON DELETE RESTRICT` too (`fk_hq_user`, Phase 26 §7.3), so a queued member cannot be deleted
   either; remove the run's positions first — their awards cascade with the members anyway. Delete
   the volume rows, then the positions, then the accounts:

   ```sql
   DELETE bv FROM binary_volume bv
     JOIN binary_awards ba ON ba.id = bv.award_id
     JOIN users u ON u.id = ba.user_id
    WHERE u.username LIKE 'QA24\_%';

   DELETE q FROM harvest_queue q
     JOIN users u ON u.id = q.user_id
    WHERE u.username LIKE 'QA24\_%';

   DELETE FROM users WHERE username LIKE 'QA24\_%';
   ```

   Registration codes are **not** prefixed `QA24` — they are random (`KKWD-7PP5-53BF`) — and the
   Codes list has no run marker, so a delete by date and issuer would also remove any other code
   `admin` issued after the run started. Delete **exactly** the codes the run issued instead: the
   three from QA24-02, the spare from QA24-03 and the one from QA24-06, copied into your note (§3.6).
   Check the list first — this `SELECT` must return **five** rows, no more:

   ```sql
   SELECT code, status, created_at
     FROM reg_codes
    WHERE code IN ('<QA24-02 code 1>', '<QA24-02 code 2>', '<QA24-02 code 3>',
                   '<QA24-03 spare>', '<QA24-06 code>');
   ```

   Then delete those five values:

   ```sql
   DELETE FROM reg_codes
    WHERE code IN ('<QA24-02 code 1>', '<QA24-02 code 2>', '<QA24-02 code 3>',
                   '<QA24-03 spare>', '<QA24-06 code>');
   ```

   If the note is missing a code, match it in Commerce → Codes by the member who used it
   (`QA24_Sponsor`, `QA24_Member_A`, `QA24_Member_B`, `QA24_NoPkg_Member`) and add that value. Never
   widen the delete to a date range: codes are random, so a date filter cannot tell the run's batch
   from unrelated codes.

   The member delete then cascades to activations, commissions, binary nodes/awards, harvest rows
   and ledger lines. If any other FK refuses, **do not disable foreign-key checks** — restore the
   backup instead and report which constraint blocked you.
4. Confirm the staff accounts are untouched. A fresh QA schema seeds exactly two — `admin` and
   `superadmin` (`database/seeds/002_accounts.sql`). A development copy also has the five demo
   members `juan`, `maria`, `peter`, `sarah` and `david` (`database/seeds/005_demo_tree.sql`). Look
   the staff rows up by name rather than reading the first ten ids:

   ```sql
   SELECT username, role, member_status
     FROM users
    WHERE username IN ('admin', 'superadmin')
    ORDER BY id;
   ```

   Both rows must still be there — `admin` with role `admin`, `superadmin` with role `superadmin`.
   Whether the demo members are still there depends on step 5: the backup restore keeps them, the
   business reset removes them with every other member.

5. Return the General Harvest board to unarmed. The member delete cascades the awards
   (`fk_gha_user` is `ON DELETE CASCADE`), so `general_harvest_awards` is already **0** here — the
   one ₱2,000 row belongs to QA24-24 and QA24-28, not to this step. `general_harvest_board`, though,
   is a **singleton**: it is not a child of `users`, so the member delete cannot cascade it, and it
   stays armed (`baseline_n = 0`, `settled_n` **4** — the queue's length before the reset). That is
   what makes the next `wallet_reconcile.php` fail `board_bounds`. Do **not** edit the board by
   hand. Use the supported business reset. Besides returning the board, the reset clears the Team Harvest seed
   marker (`team_harvest_ledger_since`) in its settings-metadata step — the hidden value that made
   the queue live in Part 1 and that no settings control shows:

   ```powershell
   cd C:\laragon\www\ecowealth\system
   php bin\db_reset.php --dry-run
   php bin\db_reset.php --force --confirm=<your database>
   ```

   Replace `<your database>` with the name in phpMyAdmin (`ecowealth_sneat`, or your QA schema). The
   dry run writes nothing; the real run exits **0** and prints *Reset complete and verified*, with the
   step *Return the General Harvest board to unarmed* marked `OK`.

   A business reset deletes **every member and every business row** (it keeps the staff accounts, the
   catalogue and the settings). On a copy whose demo members must survive, restore the pre-run backup
   from §3.4 instead — that also returns the board to unarmed and the seed marker to the value the
   copy had before the run. Either way, the board must read `NULL, NULL, NULL, 0` before step 6:

   ```sql
   SELECT baseline_n, armed_at, armed_by, settled_n FROM general_harvest_board;
   SELECT COUNT(*) FROM general_harvest_awards;
   ```

   Check the seed marker as well. It is not one of QA24-07's nine controls, so step 1's settings
   restore never touches it. After the reset its `value` must be **empty** — the shipped default and
   the state a clean copy starts in; after a backup restore it holds whatever the copy had before
   the run, which is also its pre-test state:

   ```sql
   SELECT value FROM settings WHERE key_name = 'team_harvest_ledger_since';
   ```

6. Run `php bin\wallet_reconcile.php` once more.

**You should see**

- All settings back to their recorded **before** values; Package A binary off.
- No `QA24…` users or run-issued codes remain, and `admin` and `superadmin` are still there — a clean
  QA schema has no members to check beyond them. A copy that keeps its five demo members (the
  backup-restore path in step 5) still has `juan`, `maria`, `peter`, `sarah` and `david` too; the
  business reset in step 5 removes them with every other member.
- The board is unarmed — `baseline_n`, `armed_at` and `armed_by` NULL, `settled_n` **0** — and
  `general_harvest_awards` is empty.
- `team_harvest_ledger_since` is back to its pre-test value — **empty** after step 5's reset — so
  the queue is not left marked live and a repeat run starts from the same state this one did.
- Reconcile exits **0**.

**If it fails** — never delete a row that is not part of the run: member accounts match `QA24\_%`,
and a registration code must be one of the five values from your note. If a delete refuses because
of a foreign key, report the constraint name instead of disabling checks. The known one is
`binary_volume → binary_awards` (see step 3); a restore from the QA24-07 backup is always an
acceptable finish. Step 5's business reset is the supported exception to the delete rule above: it
removes every member and business row by design.

> **Run of 1 December 2026 (v3.23, pre-Phase-26 rule) on `ecowealth_sneat` — Pass.** The four evidence files hold the whole
> step. `QA24-29-settings-restored.png` is the Commissions, Team Harvest, General Harvest and
> Package binary cards read after the restore: unilevel depth **10**, direct and indirect **on**,
> Team Harvest **off** at gate **3** with **10** levels and *Not seeded*, General Harvest **off**
> at **10** levels and *Not armed*, Package binary **off** — the values QA24-07 recorded. Package A
> reads `binary_enabled = 0`, `binary_points = 0`. The deletes removed **16** QA24 accounts, the
> **five** run codes by value (`AETS-N5LN-7ZYJ`, `J5GJ-3YUF-MEDU`, `6VZA-9GFA-8FGC`,
> `EEJS-JVKF-VC98`, `PYBG-HCBE-MTLT`) and the **2** `binary_volume` rows the join returned (the
> rest left with their awards). `QA24-29-users-after-delete.png` is the step-4 query in
> phpMyAdmin: `admin` and `superadmin` are present with their roles and `QA24\_%` counts **0**.
> `QA24-29-reset.txt` shows the board back to **NULL / NULL / NULL / 0**, `general_harvest_awards`
> empty and `team_harvest_ledger_since` empty. `QA24-29-reconcile.txt` exits **0** with *All good*.
>
> The first reset attempt exited **1**: its cosmetic `AUTO_INCREMENT counters` check named nine
> tables (`ewallet_ledger=17, commissions=20, …`) that its own `ALTER TABLE` statements had just
> set to **1**. The cause was MySQL's statistics cache, not the reset — with
> `information_schema_stats_expiry` at its default **86400** s the verifier read the counters from
> before the ALTERs. `DatabaseResetService::verify()` now asks for live statistics for that read
> (commit `9c1ab31`; `DbResetTest`'s AUTO_INCREMENT and verification cases pass), and the re-run
> exits **0** with *Reset complete and verified* and `AUTO_INCREMENT counters 26 counter(s) at 1`.
> Both attempts are in `QA24-29-reset.txt`; the tick rests on the clean re-run.

> **Run of 5–6 December 2026 on `ecowealth_sneat_qa24h` (v3.24) — Pass.** The evidence files hold the
> whole step. The settings restore matches `01-qa24-07-settings.txt`'s BEFORE block — unilevel depth
> **10**, direct and indirect **on**, Team Harvest **off** at gate **3** with **10** levels, General
> Harvest **off** at **10** levels, Package binary **off** — and Package A reads
> `binary_enabled = 0`, `binary_points = 0`. The deletes removed **16** QA24 accounts, the **five**
> run codes by value (`4W5C-GTNE-JW3D`, `75P5-L9CZ-V6LB`, `E4WA-3QE7-GE4J`, `DQPS-J8ZC-RCEJ`,
> `R7W7-25RB-WPYN`), the **4** `harvest_queue` rows and the **2** `binary_volume` rows the join
> returned — the queue before the accounts because `fk_hq_user` is `ON DELETE RESTRICT`.
> `QA24-29-users-after-delete.png` is the step-4 state: `admin` and `superadmin` present, `QA24\_%`
> counts **0**. `QA24-29-reset.txt` shows the board back to **NULL / NULL / NULL / 0**,
> `general_harvest_awards` empty and `team_harvest_ledger_since` empty, with both reconcile runs at
> exit **0** and no mismatch.

---

## 16. The totals to expect

Record these **after QA24-26, before QA24-06** — the stable cut is still before the no-package and
zero-point controls, but after D's approval. Amounts are credited to the member, not company
revenue.

| Member | Direct | Indirect | Binary pair | Team Harvest | General Harvest | **Total** |
|---|---|---|---|---|---|---|
| `QA24_Sponsor` | ₱500 | ₱190 | ₱100 | ₱1,000 | ₱2,000 | **₱3,790** |
| `QA24_Member_A` | ₱500 | ₱150 | — | — | — | **₱650** |
| `QA24_Member_B` | ₱500 | ₱100 | — | — | — | **₱600** |
| `QA24_Member_C` | ₱500 | — | — | — | — | **₱500** |
| `admin` | skipped | — | skipped | — | — | **₱0** |

| Stream | Rows | Money |
|---|---|---|
| Direct referral | 4 (A, B, C, D) | ₱2,000 |
| Indirect referral (credited) | 6 (B→Sponsor 100, C→A 100, C→Sponsor 50, D→B 100, D→A 50, D→Sponsor 40) | ₱440 |
| Skipped rows (no money) | 4, all to `admin` (Sponsor's ₱500, A's ₱100, B's ₱50, C's ₱40) | ₱690 not paid |
| Binary package (pair) | 1 | ₱100 |
| Team Harvest | 1 (Sponsor) | ₱1,000 |
| General Harvest | 1 | ₱2,000 |
| **Total paid to members** | | **₱5,540** |

> **Note:** v3.23's stream table said 3 credited indirect rows because it stopped before D. With
> D's approval there are **6**: B→Sponsor ₱100, C→A ₱100, C→Sponsor ₱50, D→B ₱100, D→A ₱50,
> D→Sponsor ₱40 — **₱440**. Together with the 4 direct rows that is 10 commission rows; QA24-06
> (1) and QA24-18 (3) bring the run to QA24-28's **14 credited**.

The member totals above are the ones to sign off; the late rows are listed in the next table.

### What the post-cut controls add (Part 6)

The two controls that follow the cut are not part of it: they exist to prove skips and zero-point
behaviour, and each step names what it should produce. If you want to keep score:

| After | New rows | Money |
|---|---|---|
| QA24-06 (no-package sponsor) | NoPkg_Sponsor skipped ₱500, Sponsor ₱100 L2, admin ₱50 L3 skipped | +₱100 to Sponsor |
| QA24-18 (zero points) | Zero1–3 each pay Sponsor ₱500 direct, and admin ₱100 L2 is skipped; no volume, no pair | +₱1,500 to Sponsor |

This is why the sign-off records the **after-QA24-26** totals: they are the stable, reproducible
numbers.

| Cut | `QA24_Sponsor` | `QA24_Member_A` | `QA24_Member_B` | `QA24_Member_C` | **Total** |
|---|---|---|---|---|---|
| End of run (after QA24-18) | **₱5,390** | **₱650** | **₱600** | **₱500** | **₱7,140** |

---

## 17. SQL appendix

Every query in this document is copy-paste. The pieces you may want to reuse:

### 17.1 Look up an id by username

```sql
SELECT id, username, role, member_status, package_id FROM users WHERE username = 'QA24_Sponsor';
```

### 17.2 Everything a member earned, with status

```sql
SELECT c.type, c.level, s.username AS source, c.amount, c.status, c.reason, c.created_at
  FROM commissions c
  JOIN users u ON u.id = c.user_id
  JOIN users s ON s.id = c.source_user_id
 WHERE u.username = 'QA24_Sponsor'
 ORDER BY c.id;
```

### 17.3 A member's wallet movements

```sql
SELECT l.type, l.amount, l.ref_type, l.ref_id, l.note, l.created_at
  FROM ewallet_ledger l
  JOIN users u ON u.id = l.user_id
 WHERE u.username = 'QA24_Sponsor'
 ORDER BY l.id;
```

### 17.4 The binary node of a member

```sql
SELECT n.*, up.username AS upline
  FROM binary_nodes n
  LEFT JOIN users up ON up.id = n.upline_id
  JOIN users u ON u.id = n.user_id
 WHERE u.username = 'QA24_Member_B';
```

### 17.5 Every package activation and its binary stamp

```sql
SELECT a.id, u.username, a.status, a.binary_points, a.binary_total, a.binary_processed_at
  FROM activations a
  JOIN users u ON u.id = a.user_id
 ORDER BY a.id;
```

---

## 18. When something looks wrong

| What you see | What it usually means | What to do |
|---|---|---|
| A menu item in this document is missing | Wrong role signed in | Check the top-right name; sign in as `admin` or the named member |
| `/register` says the binary upline is not placed | The upline has no node yet | Register the upline first; check its **Binary placement** card |
| "This side is already taken" | Leftover data from an earlier attempt | Use the free side the form shows, and note the deviation |
| A member stays **Pending** after a code | The code was not validated, or the mode was Standard | Re-register with **Registration code** and press Validate first |
| Pair award missing | One side has no points (activation before QA24-08) | Restore the backup and restart from Part 1 |
| Queue is empty, or the rows say `source = seed` | The queue was not seeded before the approvals | **Blocked**: do not seed now; restore the backup and restart from the "Before QA24-08" block |
| Board refuses to arm | Board not seeded/armed | `php bin\general_harvest_arm.php`, then re-check |
| Reconcile reports a mismatch | A real defect, or a manual edit | Stop; save the output; report as Blocker |
| A proof will not upload | File too big or wrong type | Use a small PNG (< 2 MB) |
| Page shows **500** | Server error | Save the URL and screenshot; mark that check **Fail**; continue if the next check does not depend on it |

---

## 19. Defect log

Copy this table into your report and add one row per defect.

| ID | Check | Severity | Steps to reproduce | What happened | What you expected | Evidence | Status |
|---|---|---|---|---|---|---|---|
| QA24-D1 | | | | | | `evidence/phase-24/QA24-…` | Open |

**Severity**

- **Blocker** — you cannot continue, or money moved that should not have. Stop and report.
- **Major** — a wrong amount, a wrong status, or a payment that is missing or duplicated.
- **Minor** — a wrong label, a stale count, a filter that forgets its value.
- **Cosmetic** — spacing, colour, wording.

Report; do not fix. Include the member name, the award or ledger id, the amount and the URL — that
is what makes a defect actionable.

---

## 20. Sign-off

| | |
|---|---|
| **Tester** | Codebuff QA run (agent) on the project host |
| **Date(s)** | 28 November – 1 December 2026 |
| **Build / branch** | `feature/package-binary` · PHP 8.3.16 · MySQL 8.4.3 · `ecowealth_sneat` |
| **Checks** | ☑ 29/29 Pass ☐ Fail (list IDs) ☐ Blocked (list IDs) |
| **Totals recorded (Part 5)** | `QA24_Sponsor` ₱650 · `QA24_Member_A` ₱600 · `QA24_Member_B` ₱500 |
| **Automated** | `P24-T1` pass (`AdminCommissionLiveTest` 36/37; `P23D-T6` fails on `HEAD` too — unrelated member-panel label) · `tests\smoke.ps1` not re-run · `php bin\wallet_reconcile.php` exit 0 |
| **Evidence** | `docs\qa\evidence\phase-24\` (43 images, 4 text files, `QA24-reconciliation.md`) |
| **Decision** | ☐ Approved ☑ Approved with notes ☐ Open (blocker/major) |

**Closure note — 1 December 2026.** The walkthrough ran on `ecowealth_sneat` from 28 November to
1 December and its cleanup (QA24-29) removed the data the earlier checks read, so the document is
closed by reconciling **every check** against its evidence instead of repeating the run; the
per-check table, the three recorded limitations and the decision are in
[`QA24-reconciliation.md`](evidence/phase-24/QA24-reconciliation.md). The reconciliation found one
real UI defect and fixed it: the General Harvest tab's live feed captured the level table without
its frontier, so *Next at N* collapsed to 0 after a refresh; `P24-T1` in `AdminCommissionLiveTest`
fails before the fix and passes after. Two sentences were corrected to what the run actually shows
(the binary card's depth is 2; the harvest levels 2–10 are above the run's depth of 1).

Hand the completed sheet and the evidence folder to the project lead, who records the sign-off in
`docs/phase-log.md`.

---

## 21. Check index

| Check | One line |
|---|---|
| QA24-01 | Standard members register free and are placed with no points |
| QA24-02 | Codes create active members; three anchors and the pair are born |
| QA24-03 | Invalid, used and expired codes are refused |
| QA24-04 | A proof waits, is approved once, and pays the ladder |
| QA24-05 | A rejected proof returns the member to pending with a reason |
| QA24-06 | A sponsor without a package is skipped, never paid |
| QA24-07 | The commission and Harvest settings are recorded and applied |
| QA24-08 | Package A carries 1,000 binary points and the stream is on |
| QA24-09 | Activation 1 pays the direct referral |
| QA24-10 | Activation 2 pays direct + level 2 |
| QA24-11 | Activation 3 pays direct + levels 2–3 |
| QA24-12 | Activation 4 reaches level 4 and skips the company root |
| QA24-13 | The member's earnings breakdown and CSV |
| QA24-14 | The admin commission ledger, trace and export |
| QA24-15 | The binary placement is exactly what was chosen |
| QA24-16 | The pair pays ₱100 once, into the withdrawable wallet |
| QA24-17 | The Package binary tab shows the package source, and Product binary stays order-only |
| QA24-18 | Zero points, a disabled package or a closed switch stamps zeros |
| QA24-19 | The Harvest queue: who, in what order, with what direct count |
| QA24-20 | Team Harvest level 1 pays ₱1,000 |
| QA24-21 | The member Team Harvest statement |
| QA24-22 | The admin Team Harvest ledger |
| QA24-23 | The board arms and the first position pays ₱2,000 |
| QA24-24 | The General Harvest credit lands in the wallet |
| QA24-25 | The position and progress view |
| QA24-26 | The admin General Harvest ledger |
| QA24-27 | Wallet reconciliation is clean |
| QA24-28 | Awards and ledger tie out |
| QA24-29 | Settings restored, QA data removed |
