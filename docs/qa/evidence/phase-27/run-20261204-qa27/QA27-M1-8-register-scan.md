# QA27-M1 — screen 8: the register scan

| | |
|---|---|
| Slice | S29 (guide §4 step 13) |
| Screen | 8 — the register scan |
| Run | `run-20261204-qa27` |
| Read on | 2026-12-05 |
| Build under test | `3268c6d` |
| Schema | `ecowealth_sneat_qa27` |
| Verdict | **Pass** — no positive “qualifies by registering” claim on any of the eight screens |

## What was scanned

Each screen was opened through the app on qa27 as the member or the administrator the check
names, and the served HTML was reduced to the text a reader sees (scripts, styles and noscript
blocks removed; tags, entities and whitespace normalised). Every occurrence of *register*,
*registers*, *registered*, *registering*, *registration*, *sign up*, *sign-up* and *signup* was
then read in its sentence.

| Screen | Official | URL | State read | Register language on the screen |
|---|---|---|---|---|
| 1 | 1 | `/earnings?ledger=team_harvest` as `david` | Not qualified, at the gate | none in the card; the FAQ carries the **negative** “an account that has not paid does not count” |
| 2 | 2 | `/earnings?ledger=team_harvest` as `maria` | Queued, position #1 | none in the card; the same FAQ negative |
| 3a | 3a | `/dashboard` as `david` | Tile visible, not queued | the General Harvest tile's **negative** “A registered account does not count…” ; the referral widget's “every signup through this link is recorded in your Team chain” (see below) |
| 3b | 3b | `/dashboard` as `maria` | Tile visible, queued | the same referral-widget sentence; no Harvest card claim |
| 4a | 4a | `/admin/members` | Queue empty (**read at S20; the state is gone on qa27 now that maria is queued**) | none — the card copy is the same header sentence plus “Nobody holds the gate yet…” |
| 4b | 4b | `/admin/members` | Queue populated, `#1 @maria` | none — “A member enters the queue as an active buyer with 3 direct active buyers.” |
| 5a | 5a | `/admin/members/7` as `superadmin` | david, not qualified | none in the Team Harvest panel; “Member · sign-in enabled” / “Last sign-in” are account metadata |
| 5b | 5b | `/admin/members/4` as `superadmin` | maria, position #1 | none — the same sign-in metadata only |
| 6a | 6a | `/admin/reports` | Empty gate (**read at S22; the state is gone on qa27**) | none — the empty-state sentence names the gate, not registration |
| 6b | 6b | `/admin/reports#report-team-harvest` | Populated, maria #1 | “Registration codes”, “Registration-code revenue”, “Payout register” — other report names, not a qualification claim |
| 6c | 6c | `/admin/commissions?ledger=team_harvest` | Seeded and Paying | none |
| 7 | 7 | `/admin/settings#settings-commissions-team-harvest` | Stream on, ten levels | the one **allowed** negative in the gate hint; other register words belong to other cards (see below) |

Ten live screen states were fetched for this scan (the 4a and 6a empty states are recorded from
S20 and S22, because maria now holds position #1 and those states no longer exist on qa27). Every
live fetch answered **200**.

## The one allowed use — the negative in the settings hint

> A member enters the queue only when they and at least this many of their direct members have
> paid for a package — **a registered account does not count**. Staff accounts never count.

`/admin/settings`, the **Direct members needed to qualify** field. This is the negative the guide
allows, and it is the only place on the eight screens where the word *registered* meets the gate.

## The second negative — the FAQ on the member statement

> You and 3 of your direct members pay for a package — **an account that has not paid does not
> count.**

`/earnings?ledger=team_harvest`, **How do I qualify?** — on both david's and maria's card. A
negative, as the guide expects.

## Other uses of the word, each not a qualification claim

| Where | Text | What it is |
|---|---|---|
| Every page, sidebar | **Register** | The nav link to `/ecowealth/system/register`, the member-facing join form. A label, not a sentence about Harvest. |
| Both dashboards, referral widget | “every signup through this link is recorded in your Team chain” | Describes the unilevel referral chain the link feeds. It does not say a signup counts toward the Team Harvest gate; the same dashboard's Harvest tile states the paid-package rule. |
| david's dashboard, General Harvest tile | “A registered account does not count: each direct member must have paid for a package.” | A **negative** (Phase 26's General Harvest surface). |
| `/admin/reports` | “Registration codes”, “Registration-code revenue”, “Payout register” | Names of other report cards; the codes report is about code sales. |
| `/admin/settings` | “Registered business name” | Branding field for invoices. |
| `/admin/settings` | “Referral bonuses and registration”, “…free registration lets an account exist with no package and no code”, “Free standard registration — Allow a shopping-only account with no package and no code.” | The direct/indirect commission card and the registration-mode switch. They describe what a free account is (no package), not that it qualifies. |
| `/admin/settings`, rank ladder | “Member — Automatic on registration” | The Member **rank** is assigned at registration. Rank is not the Harvest gate. |
| Admin member cards | “Member · sign-in enabled”, “Last sign-in” | Account metadata. |

## The positive-claim search

- No sentence on any of the eight screens says a member **qualifies** for the Team Harvest bonus
  by **registering**, by **creating an account**, or by **signing up**. The word *registers* does
  not appear on any of the ten saved screen states.
- Everything that states the gate names the **paid package**: “You qualify when you and 3 of your
  direct members have a paid package.”, “You qualified for position #1 when your third direct
  member's package was approved.”, “A member enters the queue as an active buyer with 3 direct
  active buyers.”
- Source cross-check: the seventeen Team Harvest view files
  (`member/earnings/_team_*.php`, `member/earnings.php` — the FAQ card,
  `member/dashboard/_team_harvest.php`, `admin/members/_harvest.php`,
  `admin/members/_team_harvest.php`, `admin/reports/_team_harvest.php`,
  `admin/commissions/_team_harvest_*.php`, `admin/settings/_team_harvest.php`) carry **zero**
  matches for register / registration / sign-up. `TeamHarvestService`'s four matches are code
  comments about the registration hook; none is screen copy.

## Outside the scan, for the lead

The **General Harvest** progress card still carries a positive registration sentence —
`app/views/member/earnings/_general_progress.php:42`: “When your third direct member registers,
you enter the queue and your blocks start…”. It is General Harvest's surface on the General
Harvest tab, not one of the eight Team Harvest screens: the sentence does not appear in any of the
ten saved screen states, and the phase's sweep already lists the `_general_*` surfaces as out of
scope. Recorded here, not counted as a QA27-M1 finding; the copy was not touched.

## No write

Reading wrote nothing. After the scan the qa27 state is the state S28 left: `team_harvest_enabled`
1, `general_harvest_enabled` 0, gate 3, depth 10, baseline `2026-12-04 13:10:20`, one
`harvest_queue` row (maria, #1, `source=activation`), `team_harvest_awards` 0 rows, and the audit
log still at 6 rows ending at S23's `code.redeem` and `member.activate` (both
`2026-12-05 08:42:03`).

## Result

**QA27-M1 screen 8 — Pass.** Eight screens read (ten live states, plus 4a and 6a from their S20 and
S22 records); no positive “qualifies by registering” claim anywhere; only the negative in the
settings hint and the negative in the FAQ.
