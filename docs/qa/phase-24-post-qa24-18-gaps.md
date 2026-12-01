# Phase 24 QA — gaps found after QA24-18 (Part 7)

| | |
|---|---|
| **Date** | 30 November 2026 |
| **Walkthrough reviewed** | [`phase-24-package-commissions.md`](phase-24-package-commissions.md) — v3.19 |
| **Copy inspected** | `ecowealth_sneat`, mid-run after QA24-06 and QA24-12 (QA24-18 not yet executed) |
| **Scope** | **QA24-27, QA24-28 and QA24-29** — the checks that run after QA24-18 in the current sequence. QA24-19…QA24-26 run in Part 5, *before* QA24-18, and are not re-reviewed here. |
| **Method** | Read the checks and their code paths; ran `php bin\wallet_reconcile.php`, its `--json` form, and `php bin\db_reset.php --dry-run`; ran read-only SQL against `ecowealth_sneat`. No member, code, award or setting was changed; the reset itself was not run. |
| **Result** | **1 blocker, 2 wording gaps** (G-02 fixed in v3.20 and G-03 fixed in v3.21 — doc clauses; G-01 fixed in the app in `8e56e3e`). QA24-27 passed on this copy on 2026-12-01 after the audited adoption (`bin\general_harvest_ladder_adopt.php`): the digest was adopted from the ten amounts, arm audit #7062, the only ladder row after the arm (#7063) changed merely `enabled`, and both reconcile commands exit 0. |

## Summary

| Gap | Check | Severity | The document says | This copy / this build does | What has to happen |
|---|---|---|---|---|---|
| **G-01** | QA24-27 | **Blocker** | Every section prints OK; the command ends with *All good …*; exit **0** | **General Harvest prints `[ladder_frozen]` and the command exits 1** | Fix the ladder save/reconcile — the **app fix landed in `8e56e3e`** (P21B-T37); a copy already stamped after its arm is repaired by the audited adoption (v3.23) — done on `ecowealth_sneat` on 2026-12-01, QA24-27 now passes — or by a reset or a fresh run |
| **G-02** | QA24-27 | Low | **Product binary** is one of the reconciled sections (QA24-17 defines it as order-sourced) | The CLI's **Product binary** section also counts the **package** pair (₱100); there is no Package binary section | Clarify the section's scope in the doc, or split the reconcile section — **done in v3.20** (the doc clause) |
| **G-03** | QA24-18 → QA24-28 | Low | QA24-18 only says "extra rows are expected"; QA24-28 does not count skipped rows | After QA24-18 there will be **three more skipped `admin` rows** (L2, ₱100 each) → **9 skipped** and **14 credited** commission rows (₱4,040) | Name the three rows in QA24-18 and the counts in QA24-28 — **done in v3.21** (the doc clauses) |

---

## G-01 — QA24-27 cannot pass: General Harvest reports `ladder_frozen`

### What the document expects

QA24-27 says every section prints its own OK line — Wallets, Commissions, Transfers, Payouts,
Repeat-purchase, Royalty, Team Harvest, General Harvest, Product binary — the command ends with

> *All good — wallets, commissions, transfers, payouts, repeat-purchase, royalty, team-harvest,
> general-harvest and product-binary awards reconcile.*

and exits **0**, with no mismatch lines.

### What the copy does

`php bin\wallet_reconcile.php` (and the same command with `--json`) exits **1**:

```text
General Harvest
  credited awards:   2 (4,000.00)
  baseline awards:   0 (0.00)
  general_harvest ledger: 4,000.00
  1 problem(s):
  - [ladder_frozen] a ladder level changed after the board was armed (D-23) (expected —, actual —)

No automatic repair was attempted. Inspect these records before touching money.
```

Every other section — Wallets, Commissions, Transfers, Payouts, Repeat-purchase, Royalty, Team
Harvest, Product binary — prints OK. The quoted *All good* line never prints because `$ok` is false.

### Evidence from the database and audit log

| Fact | Value |
|---|---|
| `general_harvest_board` | `baseline_n = 0`, `armed_at = 2026-11-29 15:20:58`, `armed_by = 2`, `settled_n = 8` |
| All ten `general_harvest_levels` rows | `updated_at = 2026-11-29 15:30:53` on every row |
| `audit_log` #7062 | `general_harvest.arm` at **15:20:58** |
| `audit_log` #7063 | `general_harvest.ladder.update` at **15:30:53**, with the same ten amounts in its payload |
| `audit_log` #7064 | `settings.update` at **15:30:53**, `general_harvest_enabled: 0 → 1` |

### Cause

1. Part 1 arms the board **before** the General Harvest stream is switched on: the arm refuses while
   the switch is on (the walkthrough says so in *Before QA24-08*, step 3), and
   `bin/general_harvest_arm.php` documents the order as **configure → arm → enable**.
2. Part 1 step 5 then saves the **General Harvest** settings card to switch the stream on. The card
   posts the switch, the depth and the ten amounts together, and
   `GeneralHarvestLevel::save()` rewrites all ten rows (`DELETE`/`INSERT`) even when the amounts did
   not change. The rows' `updated_at` moves to the save time.
3. `GeneralHarvestService::reconcile()` flags any `general_harvest_levels.updated_at` newer than
   `general_harvest_board.armed_at` as `ladder_frozen` (D-23). It is comparing timestamps, not the
   amount values, so a no-op save reads as a mid-stream ladder change.

The audit trail confirms the amounts were not changed: *#7063 carries the same ten amounts* and the
only settings change in #7064 is the switch. The save's own guard makes this conclusive: while the
board is armed, `GeneralHarvestLevel::save()` throws when `self::differs()` is true, so a successful
save proves the ten amounts were identical — only the rows' `updated_at` moved. The freeze is a
**false positive from a no-op rewrite**.

Code paths: `system/app/Models/GeneralHarvestLevel.php` (`save()`: `differs()` check, then
`DELETE FROM general_harvest_levels` and ten inserts) and
`system/app/Services/GeneralHarvestService.php` (`reconcile()`: `updated_at > armed_at` →
`ladder_frozen`).

### Why the automated run did not see it

The executed walkthrough in `phase-24-run-report.md` wrote the eight settings **by SQL**, not through
the settings card (§1 "Changed directly", §9 limitations). It therefore never re-stamped the ladder,
and its reconcile was clean. A manual run that follows Part 1 as written always hits this.

### Impact

- QA24-27 cannot produce its documented result on a doc-compliant run. Its "If it fails" rule calls a
  reconciliation mismatch a **blocker**: the run stops there.
- QA24-28 and QA24-29 are gated by "QA24-27 passed", so neither can be signed off while this stands.
- This state exists on the copy **now**, before QA24-18; QA24-18 does not change the ladder, so the
  problem will still be there at Part 7.

### Fixes

1. **Recommended — app fix.** In `GeneralHarvestLevel::save()`, when the board is armed and
   `self::differs($values, self::amounts($pdo))` is false, **skip the rewrite** (and the ladder audit
   row). Real amount changes must still be refused (D-23). Saving the switch would then leave
   `updated_at` untouched and QA24-27 passes as written.
2. **Alternative — reconcile against values.** Compare the current amounts with an arm-time snapshot
   instead of `updated_at`. No such snapshot exists today, so this is the larger change.
3. **No document-only workaround.** `bin/general_harvest_arm.php` has no `--force` — a second arm is
   refused ("one baseline per network"), and it also refuses while the stream is on. The only
   supported way to unarm is `bin\db_reset.php`, which ends the run's data. Until fix 1 (or 2) lands,
   record QA24-27 as **Blocked** with this output and do not mark it Pass.

**Fixed in `8e56e3e` — the app fix.** Fix 1 landed: `GeneralHarvestLevel::save()` still throws when
the board is armed and the posted amounts differ (D-23), but when they are identical it commits and
returns `written = false` without the `DELETE`/`INSERT`, so the ten rows keep their `updated_at`. The
settings card audits `general_harvest.ladder.update` only when `written` is true, while
`settings.update` still records the switch and the depth. The commit carries **P21B-T37**, which runs
the card's configure → arm → enable order and asserts that no row moved past `armed_at`, that no
ladder audit row was written and that `reconcile()` reports no `ladder_frozen`; it passes
(`php tests/run.php P21B-T37` → 1 passed).

**Reset caveat — the fix is forward-looking.** It does not rewrite stamps already stored, so a copy
whose ladder was re-stamped after its arm still fails: this copy's ten rows keep
`updated_at = 2026-11-29 15:30:53` against `armed_at = 15:20:58`, and `wallet_reconcile.php` here
still exits 1 with `[ladder_frozen]` — re-checked after the fix. Nothing rewrites stamps already
stored. `bin\general_harvest_ladder_adopt.php` repairs a copy whose ladder was re-stamped but
never changed: the dry run prints the evidence, and the real run records the digest and one
`general_harvest.ladder.adopt` audit row only when every ladder
audit row after the arm proves no amount moved. If it refuses, or the ladder did change,
clear the state with a business reset (`bin\db_reset.php`, which ends the run's data) and
start Part 1 again, or start from a fresh copy. A run that follows Part 1 on this build
passes QA24-27 as written. The walkthrough records the change as v3.22 and the repair path as
v3.23, change-log item 29.

**Cleared on `ecowealth_sneat` (1 December 2026).** Migration `028` was applied and the audited
adoption recorded the digest (`general_harvest.ladder.adopt` #7144): arm audit #7062, and the
only ladder row after the arm (#7063) moved `enabled` and left the ten amounts identical.
Both reconcile commands exit 0 and QA24-27 is marked **Pass**; the paragraphs above are kept as
the state they described.

---

## G-02 — QA24-27's "Product binary" section also reconciles the package pair

QA24-17 (v3.17) splits the UI ledger into **Product binary** (`?ledger=product_binary`, order-sourced)
and **Package binary** (`?ledger=binary`, activation-sourced). The CLI predates that split:

- `BinaryService::reconcile()` sums **every** `binary_awards` row and every `ewallet_ledger` row with
  `ref_type = 'binary'`; it has no source filter.
- The command therefore prints one **Product binary** section that includes the package award. On this
  copy it reads `credited awards: 1 (100.00)` — that one award is the **package pair** the run
  created in QA24-16.

**Impact:** no assertion fails (the check only asks for OK lines), but a tester taught that Product
binary is order-only can read the ₱100 as a product award that should not exist.

**Fix:** either add one clause to QA24-27 — *the CLI's Product binary section covers both sources;
the ₱100 pair is the only award here* — or give the CLI a Package binary section to match the tabs.

**Fixed in v3.20 — the doc clause.** QA24-27's *You should see* now states that the CLI's **Product
binary** section covers both sources (order and package activation), that its ₱100 award is QA24-16's
package pair, and that the `--json` form reports the same figures under `binary`; the change-log item
is 27. The command is unchanged: its section reconciles one money stream, and splitting it would
change QA24-27's documented output and the run evidence that quotes it. Not re-executed — the change
is documentation only, and G-01 still blocks the check itself.

---

## G-03 — QA24-18 adds three skipped `admin` rows that the checks do not name

Each `QA24_Zero*` activation pays the sponsor chain `QA24_Zero* → QA24_Sponsor → admin`:

- level 1 `QA24_Sponsor` **₱500 credited** (three rows, ₱1,500), and
- level 2 `admin` **₱100 skipped** (three rows, no package, no ledger).

The sponsor chain was verified in the copy: `QA24_Sponsor.sponsor_id = admin`. QA24-18's *You should
see* only says "extra rows are expected"; Part 16's late-activations table lists only *+₱1,500 to
Sponsor*; QA24-28 step 1 reviews every skipped row but states no count.

**Counts at QA24-28 after QA24-18:**

| Measure | Value |
|---|---|
| Skipped commission rows | **9** = 4 (Part 5, all `admin`) + 2 (QA24-06: NoPkg ₱500 L1, `admin` ₱50 L3) + 3 (QA24-18, `admin` ₱100 L2) |
| Credited commission rows | **14** = 11 now + 3 from QA24-18 |
| Credited commission total | **₱4,040** = ₱2,540 now + ₱1,500 |

The executed run's `docs/qa/evidence/phase-24/run/qa24-29-commissions-before-cleanup.csv` already
ends at exactly these figures — **14 credited rows totalling ₱4,040** and **9 skipped rows**,
including the three `admin / indirect_referral / level 2 / 100.00 / skipped` rows (ids 19, 21, 23).

**Impact:** no current assertion fails — QA24-28 only checks that skipped rows have no ledger — but
this is the same omission class as the QA24-06 fix (a skipped `admin` row the check did not name). A
tester comparing the ledger's *Skipped* tile with the Part 5 table will see 9, not 4.

**Fix:** add the three rows to QA24-18's expected list, and/or state the 9 / 14 / ₱4,040 figures in
QA24-28's step 1.

**Fixed in v3.21 — the doc clauses.** Both halves landed, because the omission is the same class as
QA24-06's: QA24-18's *You should see* now names the two ladder rows each `QA24_Zero*` activation
pays — level 1 `QA24_Sponsor` ₱500 credited and level 2 `admin` ₱100 skipped — and states the three
credited (₱1,500) and three skipped (₱300) rows they add. QA24-28's step 1 now states the whole
run's figures — **14 credited** rows totalling **₱4,040** and **9 skipped** rows (4 from Part 5,
2 from QA24-06, 3 from QA24-18, which is the 23 rows the join returns) — with `awards = ledger` at
₱4,040, and Part 16's late-activations row records the three skips. The change-log item is 28. The
figures match `docs/qa/evidence/phase-24/run/qa24-29-commissions-before-cleanup.csv` (23 rows: 14
credited totalling ₱4,040, 9 skipped); no check was re-executed, and G-01 still blocks QA24-27.

---

## Checked and consistent (no gap)

### QA24-28 — ledger tie-out

Read-only SQL on the copy:

| Check | Result |
|---|---|
| `SUM(commissions.amount WHERE credited)` vs `SUM(ewallet_ledger.amount WHERE ref_type='commission')` | **₱2,540 = ₱2,540** |
| Credited rows with `ledger_id IS NULL` | **0** |
| Skipped rows with `ledger_id IS NOT NULL` | **0** |
| Credited row whose ledger amount differs from the award amount | **0** |
| Team Harvest | ₱1,000 (one award) |
| General Harvest | ₱4,000 (two awards — positions #1 and #2) |
| Binary awards (`status = 'credited'`) | ₱100 (the package pair) |
| `binary_volume` rows | **16** — matches QA24-18's note |

The QA24-18 additions do not break any of these: the three credits add matching ledger rows and the
three skips add no ledger row.

### QA24-29 — cleanup, reset and final reconcile

| Claim in the document | Verified |
|---|---|
| Delete `binary_volume` first, then the members | `binary_volume.award_id → binary_awards` is the only `RESTRICT` on this path (`fk_bv_award`); 16 volume rows exist now |
| The member delete cascades to activations, commissions, nodes, harvest rows and ledger lines | `activations`, `commissions`, `binary_nodes` (including `upline_id`), `ewallet_ledger`, `harvest_queue`, `team_harvest_awards`, `general_harvest_awards` all `ON DELETE CASCADE` from `users`; `binary_awards` cascades from both `user_id` and `buyer_id` |
| Delete the five run codes first | The copy holds exactly five codes (three used from QA24-02, the expired spare, the QA24-06 code); `reg_codes.created_by` is `RESTRICT` but points at `admin`, not a QA24 account |
| `bin\db_reset.php --force --confirm=<database>` returns the board to unarmed and prints the step OK | `--dry-run` shows the `general_harvest_board` step in the 65-statement plan; `DatabaseResetService` writes `baseline_n/armed_at/armed_by = NULL`, `settled_n = 0`, and the real run prints per-step `OK` plus `Reset complete and verified.` |
| `team_harvest_ledger_since` is empty after the reset | The reset's settings-metadata step writes `UPDATE settings SET value = '' WHERE key_name = 'team_harvest_ledger_since'` |
| The final `wallet_reconcile.php` exits 0 | With the board unarmed the `ladder_frozen` comparison is skipped (`armed_at` is NULL); every money table is empty by then, so no other check can fail |

**Staff note:** the development copy currently has three staff accounts — `admin`, `superadmin` and
`admin_f4ae3a24` — not two. QA24-29's step-4 query filters `admin` and `superadmin` by name, so it
passes; the document's "a fresh QA schema seeds exactly two" remains true, but "a development copy"
should not be read as an exhaustive list. This copy currently has **no** demo members and **13** QA24
members (16 after QA24-18), all of which the member delete matches.

---

## What this pass did not cover

- QA24-18's three activations, the cleanup deletes and the business reset were **not executed** on the
  copy; the post-QA24-18 counts (9 skipped, 14 credited, ₱4,040) are derived from the current ledger
  plus the documented three credits and three skips.
- The registration form and the settings cards were not driven in a browser; the ladder finding comes
  from the card's audited write and the reconcile CLI, not from a fresh click-through.
- The reconcile was run on the mid-run copy, which is already enough to reproduce G-01; a fresh QA
  schema that follows Part 1 through the settings card will show the same `armed_at`/`updated_at`
  order.

## Verdict

| Check | Status for this run |
|---|---|
| QA24-27 | App fix landed (`8e56e3e`, P21B-T37). This copy's ladder stamps predate the fix, so it reported `ladder_frozen` at review time; the audited adoption repaired them on 2026-12-01, both reconcile commands exit 0, and QA24-27 is **Pass** — see the clearance note above |
| QA24-28 | Values are correct and the tie-out holds; G-03's 9 skipped / 14 credited / ₱4,040 figures are now stated in the check (v3.21) |
| QA24-29 | Steps and expected state match the build; executed on 2026-12-01 — 16 QA24 accounts and 5 run codes removed, reset exit 0 with 26 counters at 1, `wallet_reconcile.php` exit 0 — and QA24-29 is **Pass** |
