# Phase 30 — Upline Support: manual QA checklist

Use this checklist with [`phase-30-upline-support.md`](phase-30-upline-support.md) on
`ecowealth_sneat_qa30`. The pack has the exact steps, SQL, expected results and evidence file names.
This checklist is a short guide only.

**Rule to repeat before every automated group:** restore `app/config.local.php` first. Run groups
from `C:\laragon\www\ecowealth\system`, one at a time.

## Setup (Section 0)

- [ ] Work from `C:\laragon\www\ecowealth\system`. Never use `ecowealth_sneat`.
- [ ] **0.1** Drop and recreate `ecowealth_sneat_qa30`. Import `database/install.sql`. Check exit code 0.
- [ ] **0.2** Add the demo tree to `ecowealth_sneat_qa30` with `db_reset.php --demo`. Check `ECO_DB_NAME` is empty after.
- [ ] **0.3** Back up `app/config.local.php`. Add the temporary `DB_NAME` line for qa30. Open a private browser window and sign in as `admin` / `Admin@123`.

## Section A — Defaults (QA30-01…06)

- [ ] Run the SQL checks: global switch `0`; both packages `0 / 3 / 3`; ladder `10/5/2/0`, 20 rows.
- [ ] Restore `config.local.php`. Run `Package` and `PackageView`. Check the validation cases pass.

## Section B — Settings and package form (QA30-07…11)

- [ ] Global off: Package A edit page hides the Upline Support card.
- [ ] Turn global on, then off: Package A values and ladder stay the same.
- [ ] Turn global on: new package shows the card with defaults and the exact hint.
- [ ] Save Package A with the switch on. Capture both red errors. Restore defaults.
- [ ] Check the Commissions card labels and copy.

## Section C — Engine (QA30-12…21)

- [ ] Restore `config.local.php`. Run `UplineSupport` and `UplineSupportActivation`.
- [ ] Capture the named PASS lines for each check into its evidence file.

## Section D — Statements and exports (QA30-22…26)

- [ ] Setup once: global on; Package A switch on with directs `0`; sign in as `david` and activate with `DEMO-PKGA-2A7K`.
- [ ] Admin ledger tab and summary cards.
- [ ] Member statement as `peter` (no skipped rows, own rows only).
- [ ] Wallet shows **Upline Support** with the up-arrow icon.
- [ ] Both CSV exports: admin 14 columns, member 10 columns.
- [ ] Restore config. Run `UplineSupportView`, `MemberEarningsLive`, `AdminCommissionLive`.

## Section E — Reports and health (QA30-27…31)

- [ ] Member dashboard tile; hidden when global off and no award.
- [ ] Admin report section and CSV; `ReportView` health count is 16.
- [ ] Admin member page panel and its ledger link.
- [ ] Health card shows **Upline Support stream** row and total 16.
- [ ] Run `wallet_reconcile` on qa30: exit 0 and the Upline Support section. Check `--json`.
- [ ] Run `MemberDashboardLive`, `AdminMemberLive`, `UplineSupportReport`, `UplineSupportReconcile` (restore config first).

## Section F — Install, migration, reset (QA30-32…34)

- [ ] Fresh install counts: 44 tables, 92 settings, 20 ladder rows, switch `0`. Run `build_install_sql.php --check` and `InstallSql`.
- [ ] Run migration `033` twice on qa30: both exit 0, still 20 rows and one setting row. Run `Migration` and `SeedParity`.
- [ ] Run `db_reset.php --dry-run` on qa30: exit 0, awards listed, ladder kept. Run `DbReset`.

## Section G — Safety (QA30-35…37)

- [ ] Turn Package A switch off first, then global off. Confirm `0 / 0 / 20`.
- [ ] Run `UplineSupportActivation` and `UplineSupport`. Check no new award or credit.
- [ ] Turn global on first, then Package A on. Record credited total. Turn global off again. Activate another `QA30_` package and confirm old awards stay.
- [ ] Try a ladder sum above 100%. Check the save is refused and the ladder is unchanged. Run `Package`.

## Section H — Added coverage (QA30-38…39)

- [ ] Admin dashboard shows **Upline Support (30 d)** card. Run `AdminDashboardLive`.
- [ ] Run `PackageView` for the zero-ladder case.

## Before you finish

- [ ] Restore `app/config.local.php`. Check `grep -n qa30 app/config.local.php` prints nothing. Check `ECO_DB_NAME` is empty.
- [ ] Every check has its exact evidence file in `docs/qa/evidence/phase-30/`. Read each command's exit code.
- [ ] Complete the sign-off block in the pack. Record any failure in [`sign-off-sheet.md`](sign-off-sheet.md). Do not fix it yourself.
