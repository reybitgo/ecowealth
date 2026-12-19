# Phase 30 — the evidence index

Phase 30 is the **Upline Support** stream (plan [`../../../phase-30-upline-support.md`](../../../phase-30-upline-support.md)),
delivered in gated phases **30A → 30H**: 30A the schema and defaults, 30B the settings and package
form, 30C the engine and award model, 30D the trigger wiring, 30E the statements and exports, 30F
the reports, dashboards, health check and reconcile section, **30G this QA pack and the manual run**,
30H the docs and release.

**The evidence files have been captured (run by the coding agent; the independent tester sign-off is still open).** This index names every evidence file the pack
[`../../phase-30-upline-support.md`](../../phase-30-upline-support.md) asks for. A check is not a
pass until the file exists in this folder, was captured on `ecowealth_sneat_qa30` (or the named test
schema), and a second person signs the pack's sign-off block.

Rules for the evidence folder:

- Name each file exactly as the *Evidence* line says, so the lead can match it one-for-one.
- Screen checks are screenshots (`.png`) saved in this folder.
- SQL, command and test-group checks are plain-text transcripts (`.txt`) with the command and its
  full output (including the exit code).
- Never test or capture evidence on `ecowealth_sneat`; use `ecowealth_sneat_qa30` for the screens
  and SQL, and `ecowealth_sneat_test` for the automated groups.
- Put the tester and date in the sign-off block of the pack, not in the file name.

## Section A — Defaults and switches (`QA30-01` … `QA30-06`)

| Check | Evidence file | What it proves | Status |
|---|---|---|---|
| QA30-01 | `QA30-01-default-off.txt` | `settings.upline_support_enabled` is `'0'` on a fresh install | Captured |
| QA30-02 | `QA30-02-package-off.txt` | Package A and B carry `upline_support_enabled = 0`, levels `3`, directs `3` | Captured |
| QA30-03 | `QA30-03-levels-three.txt` | The seeded packages use 3 levels | Captured |
| QA30-04 | `QA30-04-directs-three.txt` | The seeded packages require 3 active directs | Captured |
| QA30-05 | `QA30-05-default-ladder.txt` | Both packages have the 10 / 5 / 2 / 0 … ladder; 20 rows in total | Captured |
| QA30-06 | `QA30-06-validation.txt` | `validateUplineSupport()` refuses bad ranges, precision, sum > 100% and switch-on with no rate; new package defaults | Captured |

## Section B — Settings and package form (`QA30-07` … `QA30-11`)

| Check | Evidence file | What it proves | Status |
|---|---|---|---|
| QA30-07 | `QA30-07-card-hidden.png` | The package card is hidden while the global switch is off | Captured |
| QA30-08 | `QA30-08-values-preserved.png` | Turning the global switch off preserves the stored package switch, levels, directs and ladder | Captured |
| QA30-09 | `QA30-09-card-visible.png` | Turning the global switch on shows the card and new-package defaults (off / 3 / 3 / 10-5-2-0) | Captured |
| QA30-10 | `QA30-10-package-save.txt` | A valid save stores the columns and 10 ladder rows; the 100% and switch-on errors render | Captured |
| QA30-11 | `QA30-11-settings-toggle.png` | The Commissions card has the Upline Support toggle, hint and intro | Captured |

## Section C — Engine and eligibility (`QA30-12` … `QA30-21`)

| Check | Evidence file | What it proves | Status |
|---|---|---|---|
| QA30-12 | `QA30-12-direct-trigger.txt` | A credited direct referral commission pays support; a skipped one does not | Captured |
| QA30-13 | `QA30-13-indirect-trigger.txt` | A credited indirect referral commission triggers support | Captured |
| QA30-14 | `QA30-14-pool-split.txt` | Pool math rounds half-up; 3 and 10 eligible downlines split the pool to the centavo | Captured |
| QA30-15 | `QA30-15-odd-centavos.txt` | Extra centavos go to the lowest user IDs; a zero share is a skipped row | Captured |
| QA30-16 | `QA30-16-eligibility.txt` | Active membership, package and required directs gate eligibility; reasons are recorded | Captured |
| QA30-17 | `QA30-17-directs-zero.txt` | Required directs `0` disables only the count filter | Captured |
| QA30-18 | `QA30-18-no-compression.txt` | An ineligible downline consumes its level; deeper levels still pay | Captured |
| QA30-19 | `QA30-19-levels-used.txt` | `upline_support_levels` caps the walk above a stored higher rate | Captured |
| QA30-20 | `QA30-20-zero-rate-levels.txt` | A zero-rate level writes no rows and does not stop deeper levels | Captured |
| QA30-21 | `QA30-21-no-cascade-backfill-replay.txt` | No cascade, no backfill, replay-safe, and a wallet failure rolls the pass back | Captured |

## Section D — Statements, exports and wallet labels (`QA30-22` … `QA30-26`)

| Check | Evidence file | What it proves | Status |
|---|---|---|---|
| QA30-22 | `QA30-22-admin-ledger.png` | `/admin/commissions?ledger=upline_support` shows credited and skipped rows, stats and filters | Captured |
| QA30-23 | `QA30-23-member-statement.png` | `/earnings?ledger=upline_support` shows only the member's own credited awards | Captured |
| QA30-24 | `QA30-24-wallet-label.png` | The wallet statement labels the movement **Upline Support** with its icon | Captured |
| QA30-25 | `QA30-25-csv-exports.txt` | The admin CSV has 14 columns; the member CSV has 10 columns and only own credited rows | Captured |
| QA30-26 | `QA30-26-live-refresh.txt` | The live regions refresh on the existing admin and member surfaces | Captured |

## Section E — Reports, dashboards, health and reconcile (`QA30-27` … `QA30-31`)

| Check | Evidence file | What it proves | Status |
|---|---|---|---|
| QA30-27 | `QA30-27-member-dashboard.png` | The member dashboard tile shows totals and links to the statement; hidden when off with no awards | Captured |
| QA30-28 | `QA30-28-admin-report.png` | The `/admin/reports` section shows window totals, the 10-level table, the export and matches the ledger | Captured |
| QA30-29 | `QA30-29-member-panel.png` | The admin member page shows total, count, recent rows and the filtered ledger link | Captured |
| QA30-30 | `QA30-30-health.png` | Health shows the **Upline Support stream** row, migration 033 hint and the 16-check total | Captured |
| QA30-31 | `QA30-31-wallet-reconcile.txt` | `wallet_reconcile.php` exits 0, prints the Upline Support section and includes it in JSON | Captured |

## Section F — Install, migration and reset (`QA30-32` … `QA30-34`)

| Check | Evidence file | What it proves | Status |
|---|---|---|---|
| QA30-32 | `QA30-32-fresh-install.txt` | A fresh install has 44 tables, 92 settings, 20 ladder rows, switch `0`; the bundle check exits 0 | Captured |
| QA30-33 | `QA30-33-migration-idempotent.txt` | Migration 033 applies twice cleanly and does not duplicate ladder rows or enable a switch | Captured |
| QA30-34 | `QA30-34-reset-dry-run.txt` | The reset dry-run keeps the ladder and lists the Upline Support awards for deletion | Captured |

## Section G — Safety (`QA30-35` … `QA30-37`)

| Check | Evidence file | What it proves | Status |
|---|---|---|---|
| QA30-35 | `QA30-35-switches-off.txt` | With switches off, a package activation writes no awards, no credits and stamps zero | Captured |
| QA30-36 | `QA30-36-switch-off-after-awards.txt` | Switching off keeps old awards and stops new ones | Captured |
| QA30-37 | `QA30-37-sum-cap-refusal.txt` | A ladder whose used-level sum exceeds 100% is refused and the stored ladder is unchanged | Captured |

## Section H — Added coverage (`QA30-38` … `QA30-39`)

| Check | Evidence file | What it proves | Status |
|---|---|---|---|
| QA30-38 | `QA30-38-admin-dashboard.txt` | The admin dashboard shows **Upline Support (30 d)** with this month, all time and the ledger link | Captured |
| QA30-39 | `QA30-39-zero-ladder.txt` | A package with no ladder rows shows `0.000` rates, not the 10 / 5 / 2 defaults | Captured |

Total: **39 checks**, 39 evidence files. The pack also names the automated groups run as evidence:
`UplineSupport`, `UplineSupportActivation`, `UplineSupportView`, `UplineSupportReport`,
`UplineSupportReconcile`, `WalletView`, `MemberEarningsLive`, `AdminCommissionLive`,
`MemberDashboardLive`, `AdminDashboardLive`, `AdminMemberLive`, `ReportView`, `Package`,
`PackageView`, `Migration`, `SeedParity`, `InstallSql` and `DbReset`.
