# Royalty & Product Unilevel — a beginner's confirmation QA

**What this document is.** A step-by-step browser test of the **Royalty bonus** and, on the side, the
**Product Unilevel (repeat-purchase) bonus**, run on the small network the Team Harvest confirmation left
behind. It proves one thing those two packs assume: **that every Royalty screen properly confirms the
plan** — to the member, to the administrator, and to the person who has to explain a number to a member.
The section on Product Unilevel is deliberately smaller: it confirms that a paid shop order pays the
buyer's sponsor chain, holds the award, and releases it once.

**Beyond this pack.** [`royalty-unilevel-confirmation-follow-ups.md`](royalty-unilevel-confirmation-follow-ups.md)
lists the checks this run does not cover, ranked by value, with a status column to update as each is done.

**Who it is for.** Someone who has never used EcoWealth, has never read the code, and does not know what
a "rank", a "group volume" or a "close" is. Every check is done in a normal browser, at the same screens
an administrator and a member use. Two checks need a terminal, D2 and E5; the other 33 are pure
browser.

**What "confirmation" means here.** The word is used in four senses, and every section tests at least
one of them:

| # | Kind of confirmation | The question it answers |
|---|---|---|
| 1 | **State confirmation** | Where does this member stand, and *why*? Is the reason on the screen, in plain words? |
| 2 | **Receipt confirmation** | After I press a button, does the screen say exactly what happened — and, when it refused, exactly what did *not* happen? |
| 3 | **Agreement confirmation** | Do the member card, the dashboard, the admin panel, the ledger, the report and the export all say the *same* thing? |
| 4 | **Rule confirmation** | Are the plan's irreversible rules stated where the reader acts: one award per member per closed month, a quota is all-or-nothing, a closed month is never rewritten, a Leader earns nothing? |

**What you will do.** Keep the seven members of the Team Harvest run, turn their wallets into known
opening balances, register **two** more members, set a small five-rank ladder and one product ladder,
place **three real shop orders**, force **two completed months** with a small tool, close both months with
the real Royalty job, and follow three paying members across every Royalty surface. You compare what you
see with the expected result and record **Pass**, **Fail** or **Blocked**.

**Time.** About **5 hours (300 minutes)** for the setup and required checks, plus **20–30 minutes** for
the optional ones. The three orders, the two forced months and the two closes are the slow
part; most false failures come from skipping a step or from a copy that was not clean.

> **This pack was written from the Phase 27 source on 10 December 2026. The screens were not re-walked
> for this document.** Every sentence quoted below is the sentence the code renders on Phase 27. If your
> copy is a later phase, a wording may have changed: record the difference, do not "fix" it, and compare
> the meaning rather than the punctuation.

| | |
|---|---|
| **Application** | EcoWealth, Phase 27 (`APP_PHASE = 27`) |
| **Address** | `http://localhost/ecowealth/system/` |
| **Environment** | A **local development copy only** — never the live site |
| **Scope** | **Royalty** (ranks, quota, monthly close, payment, ledger, report, export) plus **Product Unilevel** on the same orders. Direct Referral, Indirect Referral, Team Harvest, General Harvest, Product Binary and Package Binary are OFF |
| **Fixture** | The **7 members** of `team-harvest-confirmation.md`, plus **2 new members**; **3 paid shop orders**; **2 forced completed months**; **5 paid Royalty rows** and **1 skipped**; **9 credited + 1 skipped Product Unilevel rows** |
| **Required checks** | **35** — A1–A4, B1–B3, C1–C4, D1–D5, E1–E7, F1–F5, G1–G4, H1–H3 |
| **Optional checks** | **3** — I1–I3 |
| **Evidence** | `docs/qa/evidence/royalty-unilevel-confirmation/` (create the run folder in §2 S1) |
| **Helper tool** | `docs/qa/tools/royalty-forced-month.php` — re-dates this fixture into a completed month |
| **Written** | 10 December 2026, against the Phase 27 build |

> ### Stop — read this before you click anything
>
> This walkthrough is **destructive and pays test money**. It does **not** reset the database, so you
> keep the seven members — but it does change dates, settings and wallets.
>
> - **Back up the database or confirm it is disposable before S1.** D2 and E5 rewrite the fixture's join
>   dates and the three orders' paid dates, and move the Royalty baseline. There is no undo inside the app.
> - Run it **only** on the local development copy. **Never** on the live site, with a real customer's
>   account, or with real money.
> - The three orders pay **₱1,410.00** of test Product Unilevel and the two closes pay **₱1,305.00** of
>   test Royalty. That money is intentional and is not a defect.
> - Save the served settings page **before** you change it (§2 S2), and restore the values in
>   §12. If you cannot restore them, reset the copy (it is disposable).
> - **Do not delete a member, cancel an order, credit a wallet by hand, or run a seed, arm or catch-up
>   job.** The registrations, the three shop orders, the two forced months and the two closes are the only
>   writes in this test.
> - Do not use a second browser tab to "help" an order. One member, one tab, one order at a time.
> - If you are not sure which copy you are looking at, **stop and ask the system owner**.

---

## The six promises this test confirms

Royalty is simple to state and easy to misread. The plan rests on five promises; Product Unilevel adds a
sixth on the same orders. The test is organised around confirming each one **where a user actually meets
it**.

| Promise | In one sentence | Where it must be confirmed | Checks |
|---|---|---|---|
| **1. The rank** | The rank is **derived from the sponsor tree** on every read (Member, Leader, Supervisor, Manager, Director); **Leader earns nothing**; the first paying rank is Supervisor. | Settings ladder, member directory, member rank card, admin member panel | A1, F1–F5 |
| **2. The gate** | A paying rank is paid only when the month's **group sales** reach its **monthly group quota**; one centavo short pays **nothing**, including the personal rate. | Settings ladder, member card, admin panel, ledger row | A2, B3, E1, E4–E6 |
| **3. The month** | **One award per member per closed calendar month**, calculated after the month ends from **paid shop orders** — never per order. | Settings copy, admin ledger, member statement, report | A1, D3, E1–E7, G3 |
| **4. The payment** | Evaluation writes **no wallet money**; payment is the only creditor, one movement per award; a payment pause keeps awards **pending** and resumes without double-paying. | Close output, ledger status, member card, wallet | D4–D5, E1–E5 |
| **5. The proof** | The member card, the admin ledger, the report, the CSV exports and the wallet ledger all agree, and a member's export contains only that member. | Ledger, report, both CSVs, wallet | E2, F1–F5, G2–G4 |
| **6. The side stream** | A **paid** order line pays the buyer's sponsor chain at the **product's** ladder, is **held** until delivery plus the hold, and is credited by the **release job** — once. | Checkout preview, order card, member statement, admin repeat ledger | C1–C4 |

**The one-line acceptance rule:** every required check passes, **and** no screen ever claims a member was
paid, ranked or credited when another screen says otherwise. A single disagreement about a rank, a quota,
a month or an amount is a **Fail of the whole plan's integrity**, not a cosmetic note.

---

## Route map

| Part | Checks | What it confirms | Time |
|---|---|---|---|
| **Setup** | S1–S9 | You confirm the copy, record and apply the five-rank ladder, the stream mix and one product ladder, register two members, build a nine-member fixture, and place the first real shop order | 90–110 min |
| **A — The plan confirms itself** | A1–A4 | An operator can read the rank ladder, quotas, rates and both switches, and cannot save an impossible one | 20–25 min |
| **B — The shop writes the volume** | B1–B3 | The cart, the order and the open month count the same paid line — and no money is promised before the close | 20–25 min |
| **C — The side stream confirms the order** | C1–C4 | The product ladder previews, the order pays four levels, delivery plus release credits them once | 20–25 min |
| **D — The forced month closes** | D1–D5 | The close refuses the wrong month, a dry run writes nothing, the real close pays, and a closed month is never rewritten | 30–35 min |
| **E — The money confirms the ledger** | E1–E7 | Month 1 rows, the second month, the projection, evaluate-only, the payment pause, the resume, and three member statements | 40–45 min |
| **F — The ranks confirm the team** | F1–F5 | The five ranks, the distribution, the Director, the Leader and the Member each read their true state | 20–25 min |
| **G — The proof confirms the screen** | G1–G4 | Filters, the ledger CSV, the report, both report exports and the member scope agree | 20–25 min |
| **H — Integrity under change** | H1–H3 | A settings change moves no closed money; switching a stream off pauses without erasing history | 15–20 min |
| **I — Optional** | I1–I3 | 390 px, keyboard, and the doctor command | 20–30 min |

**Contents.** [§1 Before you start](#1-before-you-start) · [§2 Setup gates](#2-setup-gates-s1s9) ·
[§3 A — The plan](#3-a--the-plan-confirms-itself-a1a4) · [§4 B — The shop](#4-b--the-shop-writes-the-volume-b1b3) ·
[§5 C — The side stream](#5-c--the-side-stream-confirms-the-order-c1c4) · [§6 D — The forced close](#6-d--the-forced-month-closes-d1d5) ·
[§7 E — The money](#7-e--the-money-confirms-the-ledger-e1e7) · [§8 F — The ranks](#8-f--the-ranks-confirm-the-team-f1f5) ·
[§9 G — The proof](#9-g--the-proof-confirms-the-screen-g1g4) · [§10 H — Integrity](#10-h--integrity-under-change-h1h3) ·
[§11 Optional](#11-optional-checks-i1i3) · [§12 Clean-up](#12-clean-up-and-restore) · [§13 Results sheet](#13-results-sheet) ·
[§14 Troubleshooting](#14-if-something-doesnt-match) · [§15 Glossary](#15-glossary) · [Appendix A](#appendix-a--the-numbers-in-one-place) ·
[Appendix B](#appendix-b--where-each-confirmation-lives) ·
[Appendix C](#appendix-c--the-forced-month-tool) · [Appendix D](#appendix-d--evidence-and-defect-reports) · [Appendix E](#appendix-e--the-nine-member-fixture)

### What this test does not cover

- The **full** Royalty ladder at its reference thresholds (10/10/10/10, quotas ₱500k/₱1M/₱5M). This run
  lowers the thresholds to 1 and the quotas to ₱1,000/₱3,000/₱5,000 so nine members can reach all five
  ranks. The reference values are checked as **stored configuration** in A1, not as a payout.
- A **real** month boundary. Both months are forced into the past by D2's tool; the system clock is never
  changed and the current month is never closed. That is the point of the tool, and Appendix C explains
  exactly what it rewrites.
- A **cancel after close**, a **refund**, a **payout**, a **rank change between months**, and a **catch-up
  of three or more missed months**. Each has its own Phase 19 check.
- The **full** Product Unilevel depth and the monthly Active rule. This run pays four levels on one order
  and switches the Active rule off so no extra purchases are needed; Phase 17 covers both.
- 390 px layout as a gate (it is optional, I1), dark mode, translations, performance.

The engine's own tests prove the payout maths; this document proves that the plan is *confirmed to the
person reading the screen* on a network whose every credit is expected.

---

## 1. Before you start

### 1.1 Your checklist

Tick every line before you begin. If a line is false, fix it first; otherwise a later check will fail
for a reason that has nothing to do with Royalty.

- [x] The application is running at `http://localhost/ecowealth/system/` (Laragon → **Start All** if it
      does not load).
- [x] I can sign in as an administrator (and as `superadmin` if asked).
- [x] I am on a **test copy**, not the live site.
- [x] I have confirmed the database is disposable, or I have a verified backup.
- [x] The seven members of `team-harvest-confirmation.md` still exist (S2 proves it).
- [x] I have **300 minutes** for the setup and required checks.
- [x] I have a text editor (Notepad is fine) for the two codes and the settings I record in S2.
- [x] I have PHP on the command line (`php -v` answers). This is needed twice, in D2 and E5.
- [x] I have the evidence folder `docs/qa/evidence/royalty-unilevel-confirmation/` (S1 creates it).
- [x] I have read the warning block above, and I accept that D2 rewrites this fixture's dates.
- [x] I have no real customer data or real money on this copy.

> **Checked on this copy, 10 December 2026.** The app answered; `admin` signed in; the database is the
> local `ecowealth_sneat` copy; the backup is `backups/ecowealth_sneat_backup_101220260437p.sql`; the
> seven members and wallets are in `results.md` (S2); `php` answered on the command line; the evidence
> folder holds the S1/S2 files; the copy holds only the demo staff and members (`@example.test`), with no
> real customer or money. The operator accepted the 300-minute run and the D2 date rewrite.

> The development seed passwords are usually `Admin@123` for the administrator and `Demo@1234` for the
> demo members. If they have been changed on your copy, ask the owner. Nothing else in the walkthrough
> changes.

### 1.2 The nine people the fixture uses

The copy must already hold the **seven** retained members of `team-harvest-confirmation.md`. This run
adds **two**. Do not use anyone else, and do not add a tenth.

| Person | Exists? | Sponsor | Rank after setup | Why they exist |
|---|---|---|---|---|
| `THC_R` | retained | admin | **Director** | The primary member: 3 direct Leaders and 1 Manager below |
| `THC_A` | retained | `THC_R` | **Manager** | Buys in month 2, so her own purchase earns the personal rate |
| `THC_B` | retained | `THC_R` | **Leader** | The second direct Leader under R |
| `THC_C` | retained | `THC_R` | **Leader** | The third direct Leader under R |
| `THC_D` | retained | `THC_A` | **Supervisor** | The Supervisor between the Director and the new Leader |
| `THC_E` | retained | `THC_B` | **Member** | A leaf; no award |
| `THC_F` | retained | `THC_C` | **Member** | A leaf; no award |
| `RYC_L` | **new** | `THC_D` | **Leader** | One direct member (`RYC_X`), so D becomes a Supervisor |
| `RYC_X` | **new** | `RYC_L` | **Member** | The buyer of months 1 and 2 |
| Administrator | staff | — | — | Settings, ledger, reports. Holds no package and is never paid |

**The tree**

```text
admin (staff, never paid)
└── THC_R                      Director
    ├── THC_A                  Manager
    │   └── THC_D              Supervisor
    │       └── RYC_L          Leader
    │           └── RYC_X      Member  ← buys
    ├── THC_B                  Leader
    │   └── THC_E              Member
    └── THC_C                  Leader
        └── THC_F              Member
```

> **If any row or sponsor is wrong after S7, the fixture is dirty.** Do not continue and mark later checks
> Pass; fix the registration with the owner, or reset and rebuild the seven-member run first. A clean tree
> is the whole point of reusing the retained fixtures.

### 1.3 Why nine is the smallest clean network

The threshold is a **setting**, not a plan amount. S3 sets every rank requirement to **1**, so the
smallest tree that shows all five ranks is a single chain plus R's three retained Leaders:

- `RYC_X` is `RYC_L`'s direct member, so `RYC_L` is a **Leader** (1 direct).
- `RYC_L` is a Leader below `THC_D`, so `THC_D` is a **Supervisor** (Leader + 1 downline Leader).
- `THC_D` is a Supervisor below `THC_A`, so `THC_A` is a **Manager** (Supervisor + 1 downline Supervisor).
- `THC_A` is a Manager below `THC_R`, so `THC_R` is a **Director** (Manager + 1 downline Manager).
- `THC_B`, `THC_C` and `RYC_L` are **Leaders**; `THC_E`, `THC_F` and `RYC_X` are **Members**.

Two new members are enough. Adding a third would not prove anything new. The seven retained members are
already the smallest Team Harvest network, so **nine is the minimum** for all five ranks with a paying
Director, Manager and Supervisor.

### 1.4 The two forced months

Royalty pays only for a **completed** calendar month, so this run moves its own orders into the two months
before the run month. The system clock is never changed.

| Name | Worked example (run on 10 December 2026) | What happens there |
|---|---|---|
| **M1** | **2026-10** | `RYC_X` buys 10 × Coffee (₱3,000). One close: D pays, A pays, R is skipped by the quota |
| **M2** | **2026-11** | `RYC_X` buys 10 more and `THC_A` buys 7 (₱2,100). One close: all three pay |

Write your own two months here before S2 — they must be the **last two completed months**:

| Name | Your month | Last day |
|---|---|---|
| **M1** | `2026-10` | `2026-10-31` |
| **M2** | `2026-11` | `2026-11-30` |

> The worked examples in this document use **2026-10** and **2026-11**. When your copy's months differ,
> replace every `2026-10` and `2026-11` in a URL or command with your own values. The amounts do not
> change.

### 1.5 The money map — every credit this run must produce

**The three orders**

| Order | Buyer | When | Line | Total |
|---|---|---|---|---:|
| 1 | `RYC_X` | M1 | 10 × Coffee @ ₱300 | **₱3,000.00** |
| 2 | `RYC_X` | M2 | 10 × Coffee @ ₱300 | **₱3,000.00** |
| 3 | `THC_A` | M2 | 7 × Coffee @ ₱300 | **₱2,100.00** |

**Royalty — the six rows the two closes must write**

| Month | Member | Rank | Group sales | Personal | Quota | Rates | Award | Status |
|---|---|---|---|---:|---:|---|---:|---|
| M1 | `THC_D` | Supervisor | 3,000.00 | 0.00 | 1,000.00 | 3% / 5% | **90.00** | Paid |
| M1 | `THC_A` | Manager | 3,000.00 | 0.00 | 3,000.00 | 5% / 10% | **150.00** | Paid |
| M1 | `THC_R` | Director | 3,000.00 | 0.00 | 5,000.00 | 10% / 15% | **0.00** | Skipped — `Group sales below the ₱5,000.00 quota` |
| M2 | `THC_D` | Supervisor | 3,000.00 | 0.00 | 1,000.00 | 3% / 5% | **90.00** | Paid |
| M2 | `THC_A` | Manager | 5,100.00 | 2,100.00 | 3,000.00 | 5% / 10% | **465.00** | Paid |
| M2 | `THC_R` | Director | 5,100.00 | 0.00 | 5,000.00 | 10% / 15% | **510.00** | Paid |

- M1 pays **₱240.00**; M2 pays **₱1,065.00**; both months **₱1,305.00**.
- M1's Manager is **exactly at** her quota (₱3,000 of ₱3,000) — that is a pay, not a skip.
- M1's Director is **₱2,000 short** — the whole award is ₱0.00, even though the personal rate would have
  paid nothing anyway. The admin ledger shows "would have been ₱300.00".
- M2's Director is **₱100 over** her quota — the gate is monthly, not permanent.

**Product Unilevel — the nine credited rows and the one skipped row**

| Order | Level | Recipient | Rate | Base | Amount | Status |
|---|---:|---|---:|---:|---:|---|
| 1 (X) | 1 | `RYC_L` | 10% | 3,000.00 | **300.00** | Credited |
| 1 (X) | 2 | `THC_D` | 5% | 3,000.00 | **150.00** | Credited |
| 1 (X) | 3 | `THC_A` | 3% | 3,000.00 | **90.00** | Credited |
| 1 (X) | 4 | `THC_R` | 2% | 3,000.00 | **60.00** | Credited |
| 2 (X) | 1 | `RYC_L` | 10% | 3,000.00 | **300.00** | Credited |
| 2 (X) | 2 | `THC_D` | 5% | 3,000.00 | **150.00** | Credited |
| 2 (X) | 3 | `THC_A` | 3% | 3,000.00 | **90.00** | Credited |
| 2 (X) | 4 | `THC_R` | 2% | 3,000.00 | **60.00** | Credited |
| 3 (A) | 1 | `THC_R` | 10% | 2,100.00 | **210.00** | Credited |
| 3 (A) | 2 | admin | 5% | 2,100.00 | **105.00** | Skipped — `company account is not paid` |

- Levels 5–10 are **0%**, so no row is written above level 4. A zero rate pays nothing and still consumes
  its level — no money is moved to another member.
- The admin row is expected: the company account is in every chain and is never paid. It has no wallet
  movement.
- Product Unilevel credits **₱1,410.00** in total.

**The wallets — opening + credits = closing**

| Member | Opening | Royalty | Unilevel | Closing |
|---|---:|---:|---:|---:|
| `THC_R` | 4,800.00 | 510.00 | 330.00 | **5,640.00** |
| `THC_A` | 500.00 | 615.00 | 180.00 | **1,295.00** |
| `THC_D` | 0.00 | 180.00 | 300.00 | **480.00** |
| `RYC_L` | 0.00 | 0.00 | 600.00 | **600.00** |
| `THC_B` | 500.00 | 0.00 | 0.00 | **500.00** |
| `THC_C` | 500.00 | 0.00 | 0.00 | **500.00** |
| `THC_E`, `THC_F`, `RYC_X` | 0.00 | 0.00 | 0.00 | **0.00** |

> The opening balances are the retained fixture's balances. If your copy's balances differ, write the real
> ones in S2 and use opening + credits, never the closing column alone.

**Signal-to-noise contract.** On a clean run there are exactly:

- **3 paid shop orders**, all for Coffee;
- **6 Royalty award rows** (5 paid, 1 skipped) and **2 period headers**;
- **10 Product Unilevel rows** (9 credited, 1 skipped);
- **no** new package commission row — the **Package** tab keeps the count you wrote down in S2, and the
  worked copy holds **0** rows with or without an earlier run; **no** Team or General Harvest row, **no**
  binary row, **no** transfer.

If you see an extra row of any kind, **stop**: the fixture is dirty. Do not continue and mark later
checks Pass.

### 1.6 The settings profile this run applies

| Setting | Card | Value | Why |
|---|---|---|---|
| Enable the Royalty bonus | Royalty bonus | **ON** | The stream must earn |
| Pay Royalty awards | Royalty bonus | **ON** | The close must pay (D5 pauses it on purpose) |
| Leader: direct members | Royalty bonus | **1** | Nine members can reach every rank |
| Supervisor: downline Leaders | Royalty bonus | **1** | R and D qualify from the retained leaders |
| Manager: downline Supervisors | Royalty bonus | **1** | A qualifies from D |
| Director: downline Managers | Royalty bonus | **1** | R qualifies from A |
| Supervisor: monthly group quota | Royalty bonus | **1,000.00** | D pays on ₱3,000 |
| Manager: monthly group quota | Royalty bonus | **3,000.00** | A is exactly at quota in M1 |
| Director: monthly group quota | Royalty bonus | **5,000.00** | R is short in M1, over in M2 |
| Group / personal rates | Royalty bonus | **3/5, 5/10, 10/15** | The reference rates, unchanged |
| Direct referral bonus | Commissions | **OFF** | No package commission noise |
| Indirect referral (unilevel) | Commissions | **OFF** | No package commission noise |
| Repeat-purchase bonus enabled | Repeat-purchase bonus | **ON** | The side stream must earn |
| Require the monthly Active rule | Repeat-purchase bonus | **OFF** | No extra payments needed to make uplines Active |
| Upline depth | Repeat-purchase bonus | **5** | X's chain is four levels deep |
| Release delay after delivery | Repeat-purchase bonus | **0 days** | The release job can pay at once |
| Release repeat-purchase bonuses | Repeat-purchase bonus | **ON** | The release job must run |
| Pay this product's ladder | Coffee product | **ON** | One product carries the ladder |
| Bonus base | Coffee product | **Auto — P.V. when set, else the price** | Coffee's P.V. is 0, so the base is ₱300 |
| Levels 1–4 | Coffee product | **10 / 5 / 3 / 2 %** | 20% total; levels 5–10 are 0 |
| Enable the Team Harvest bonus | Team Harvest bonus | **OFF** | No harvest noise |
| Enable the General Harvest bonus | General Harvest bonus | **OFF** | No harvest noise |
| Product binary enabled | Product binary | **OFF** | No binary noise |
| Package binary enabled | Package binary | **OFF** | No binary noise |

### 1.7 Browser windows

You will switch between an administrator and a member.

- **Window A (normal window):** stays signed in as the administrator.
- **Window B (private / incognito):** used for the member. One member at a time.

| Browser | Private window |
|---|---|
| Chrome / Edge | `Ctrl` + `Shift` + `N` |
| Firefox | `Ctrl` + `Shift` + `P` |

Do not open two private windows in the same browser and expect two different people; they usually share
the session. Use one private window and sign in and out, or use a second browser.

**How to tell which layout you are in:** the member menu has **Shop**, **Cart**, **My orders**,
**Earnings** and **E-wallet**; the admin menu has **Products**, **Members**, **Orders**, **Commissions**,
**E-wallet monitor** and **Settings**. Sign out is a button at the bottom of the left menu.

### 1.8 What you may change, and what you must put back

This run makes **five kinds of writes**:

1. **S3–S6 write the settings** — the Royalty ladder and switches, the four stream switches, the repeat
   purchase rules, and one product's ladder. Each card has its own **Save settings** button and receipt.
2. **S7 registers two members** — two Package A codes, no commission (Direct and Indirect are off).
3. **S9 and E3 place three shop orders** — GCash payment proofs, verified by an administrator, then
   shipped and delivered. The goods are test stock.
4. **D2 and E5 rewrite the fixture's dates** — the nine members' join dates, the three orders' created and
   paid dates, their timeline events, their Product Unilevel rows, and the two ledger baselines. No money
   moves.
5. **C3, D2–D5, E5–E6 and H1–H3 run the release job, the force, the two closes and a few stream switches.**

Record the original values in S2; §12 is the restore checklist. A refused save writes nothing. If you are
not willing to reset the copy afterwards, this walkthrough is not suitable; use the read-only Phase 19
pack. A skipped integrity guard is weaker evidence, not a pass.

### 1.9 How each check is laid out

| | |
|---|---|
| **Why it matters** | One sentence about what would go wrong for a member or the company if this screen were wrong. |
| **Where** | The menu path and the URL, so you can find it again. |
| **Evidence** | The saved page or file name to save. |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

Then **Do this** gives the clicks and **You should see** gives the exact labels, amounts and sentences.
If everything in "You should see" is true, tick **Pass**. If the page works but something differs, tick
**Fail**. If you cannot run the check at all (no closed month, page down, earlier step impossible), tick
**Blocked** and write why.

Write the check ID (`A1`, `E3`, …) in every evidence file name and every defect report. It is the fastest way
for a developer to find the screen you mean.

### 1.10 Severity — what "critical" means here

Project the plan, not the pixels. Use these three labels in a defect report:

| Severity | Use it when | Examples |
|---|---|---|
| **Critical** | A number, a rank, a month state or a payment disagrees between screens, or an action moves money when it must not | A paid total includes a skipped row; a re-run pays a closed month; the member card and ledger show different amounts |
| **Major** | A confirmation is missing, ambiguous or misleading, and a member or operator could act on the wrong reading | A close receipt says "paid" while the header is evaluated; a Leader is shown a quota; a skipped month is not explained |
| **Minor** | Wording, spacing, a duplicate word, an anchor that hides the banner | The success banner appears above the fold after a save |

A **Critical** finding stops the run: capture it, do not try to repair the data, and tell the lead. A
**Major** finding lets you continue, but the affected checks are **Fail**, not "Pass with a note".

---

## 2. Setup gates (S1–S9)

These are not scored. They make the scored checks meaningful. Do them in order.

### S1 — Confirm the copy, back up, and make the evidence folder

> This step does **not** reset the database: the seven retained members are the fixture. But it is still
> the last moment before the copy changes.

1. Sign in as the administrator.
2. Read the browser address bar. It must be `http://localhost/ecowealth/system/…`, never a public host.
3. Open **E-wallet monitor** and **Settings** once, and confirm the menu is the admin menu.
4. Create the evidence folder (replace the date with today's `yyyyMMdd`):

```bash
mkdir -p docs/qa/evidence/royalty-unilevel-confirmation/run-20261210
```

5. Save the served admin dashboard as `RYC-S1_dashboard.html`.
6. Confirm the copy is disposable, or take a database dump **outside** the repository. Write the file name
   in the results sheet.

**You should see** the admin dashboard with no error, and the left menu showing **Products**, **Members**,
**Orders**, **Commissions**, **E-wallet monitor** and **Settings**. If the address is public, **stop**. S1 is
Blocked.

**You are ready when:** the address is local, the folder exists, and the backup is real.

### S2 — Record the state you must restore

Before changing anything, write down every value below. Each card has its **own** form and **Save
settings** button; one save never covers another card.

1. Open **Settings** (`/admin/settings`). Read and record:

| Stream | Card | Switch label | Value now |
|---|---|---|---|
| **Royalty — earning** | Royalty bonus | **Enable the Royalty bonus** | **OFF** |
| **Royalty — payment** | Royalty bonus | **Pay Royalty awards** | **OFF** |
| **Direct Referral** | Commissions | **Direct referral bonus** | **ON** |
| **Indirect Referral** | Commissions | **Indirect referral (unilevel)** | **ON** |
| **Product Unilevel** | Repeat-purchase bonus | **Repeat-purchase bonus enabled** | **OFF** |
| **Product Unilevel — rule** | Repeat-purchase bonus | **Require the monthly Active rule** | **ON** |
| **Team Harvest** | Team Harvest bonus | **Enable the Team Harvest bonus** | **ON** |
| **General Harvest** | General Harvest bonus | **Enable the General Harvest bonus** | **ON** |
| **Product Binary** | Product binary | **Product binary enabled** | **OFF** |
| **Package Binary** | Package binary | **Package binary enabled** | **OFF** |

2. In the **Royalty bonus** card, record the four rank requirements, the three quotas and the six rates.
   On a fresh copy they are **10 / 10 / 10 / 10**, **₱500,000.00 / ₱1,000,000.00 / ₱5,000,000.00**, and
   **3/5 · 5/10 · 10/15**. Write down what your copy really holds.
3. In the **Repeat-purchase bonus** card, record **Upline depth**, **Monthly personal-purchase minimum**,
   **Release delay after delivery** and **Release repeat-purchase bonuses**.
4. Open **Members** (`/admin/members`) and confirm the seven retained members exist. Write down each
   **Wallet** figure from the member rows, then open **E-wallet monitor** (`/admin/wallets`) and cross-check
   the same balances. On the worked copy they are:

| Member | Wallet now |
|---|---:|
| `THC_R` | 4,800.00 |
| `THC_A`, `THC_B`, `THC_C` | 500.00 each |
| `THC_D`, `THC_E`, `THC_F` | 0.00 each |

5. Open **Commissions** and read the row count on the **Package** tab (the default). Write it down; S7
   checks that the two registrations add no row.
6. Open **Commissions → Royalty** (`/admin/commissions?ledger=royalty`). Confirm **No Royalty periods
   yet** and record it. This proves the run starts with no closed month.
7. Open **Commissions → Repeat-purchase bonus** (`/admin/commissions?ledger=repeat`). Confirm no award rows.
8. Save the served settings page as `RYC-S2_settings.html` and the member list as `RYC-S2_members.html`.
   Open each saved file in a browser to read what the page rendered.

**You are ready when:** every switch, threshold, quota, rate, depth, hold and opening balance is written
down, and the ledger shows no Royalty period.

> If the seven members are missing, or their wallets do not match, **stop**. This pack reuses that
> fixture; rebuild it with `team-harvest-confirmation.md` first.

### S3 — Apply the Royalty ladder

Open **Settings → Commissions → Royalty bonus** (`/admin/settings#settings-commissions-royalty`). Read the
whole card once, then set:

| Field | Value |
|---|---|
| **Enable the Royalty bonus** | **ON** |
| **Pay Royalty awards** | **ON** |
| **Leader: direct members** | **1** |
| **Supervisor: downline Leaders** | **1** |
| **Manager: downline Supervisors** | **1** |
| **Director: downline Managers** | **1** |
| **Supervisor: monthly group quota** | **1,000.00** |
| **Manager: monthly group quota** | **3,000.00** |
| **Director: monthly group quota** | **5,000.00** |
| **Group / personal rates** | leave **3/5**, **5/10**, **10/15** |

Click **Save settings** and read the banner. It should say **Royalty bonus: N settings saved.** (or
**No changes to save.** if your copy already held them). Reload the card and confirm every value and the
**Saved ladder** table.

**You should see** the saved ladder rows:

| Rank | Requirement | Quota | Group % | Personal % | Own purchase |
|---|---|---:|---:|---:|---:|
| Member | Automatic on registration | — | — | — | — |
| Leader | 1 direct member | — | — | — | — |
| Supervisor | Leader + 1 downline Leader | ₱1,000.00 | 3.000% | 5.000% | 8.000% |
| Manager | Supervisor + 1 downline Supervisor | ₱3,000.00 | 5.000% | 10.000% | 15.000% |
| Director | Manager + 1 downline Manager | ₱5,000.00 | 10.000% | 15.000% | 25.000% |

**If the save is refused** with a red field error, read it: the common one is a quota below the rank under
it, or a rate below the rank under it. Fix the numbers; do not continue with a half-saved ladder.

### S4 — Apply the stream mix

One card at a time. Each save has its own receipt. The target is **exactly two earning streams**: Royalty
and Product Unilevel.

1. **Commissions card.** Turn **Direct referral bonus** **OFF** and **Indirect referral (unilevel)**
   **OFF**. Save. Receipt **Commissions: N settings saved.**
2. **Team Harvest bonus card.** Turn **Enable the Team Harvest bonus** **OFF**. Save. This pauses the
   stream; it does not delete its queue.
3. **General Harvest bonus card.** Turn **Enable the General Harvest bonus** **OFF**. Save. This pauses
   the stream; it does not unseed or unarm its board.
4. **Product binary card.** Turn **Product binary enabled** **OFF**. Save.
5. **Package binary card.** Turn **Package binary enabled** **OFF**. Save.
6. **Royalty card.** Confirm **Enable the Royalty bonus** is still **ON** and **Pay Royalty awards** is
   still **ON**.

**You should see** four stream cards off (Direct, Indirect, Team Harvest, General Harvest) and two binary
cards off, with Royalty and Product Unilevel the only earners. A card that did not change replies **No
changes to save.** — that is a pass.

> **Do not run the Team or General Harvest seed, arm or catch-up jobs.** Their streams are off for this
> run. The queue state is irrelevant here.

### S5 — Apply the repeat-purchase rules

Open **Settings → Commissions → Repeat-purchase bonus** (`/admin/settings#settings-commissions-repeat`).

| Field | Value |
|---|---|
| **Repeat-purchase bonus enabled** | **ON** |
| **Require the monthly Active rule** | **OFF** |
| **Upline depth** | **5** |
| **Release delay after delivery** | **0** |
| **Release repeat-purchase bonuses** | **ON** |

Leave **Monthly personal-purchase minimum** as recorded (it is not read while the Active rule is off).
Leave the reversal switch as recorded. Save and read the receipt **Repeat-purchase bonus: N settings
saved.**

**You should see** the card's copy unchanged, the master switch on, and the Active rule off. The product
ladder is edited on the product, not here.

### S6 — Put the ladder on Coffee

1. Open **Products** (`/admin/products`) and open **Coffee** (SKU `EW-COFFEE`, ₱300.00, stock 50).
2. In the **Unilevel repeat-purchase bonus** card:
   - Turn **Pay this product's ladder** **ON**.
   - Leave **Bonus base** at **Auto — P.V. when set, else the price**. The helper should read
     **This unit's base is ₱300.00 (price).**
   - Set **Level 1 = 10**, **Level 2 = 5**, **Level 3 = 3**, **Level 4 = 2**; leave levels 5–10 blank.
3. Save the product. Read the banner and reopen the product.

**You should see** the card footer total **20.000%**, the per-unit column **₱30.00 / ₱15.00 / ₱9.00 /
₱6.00**, and a saved ladder badge of **20%**. Level 5–10 read **—**.

> If the base reads **P.V.**, your copy's Coffee has a P.V. above zero. Write the real base down and
> expect **base × rate** instead of the ₱300 figures. The rates stay the same.

### S7 — Register the two new members

You need two **Package A** registration codes. Direct and Indirect are off, so a code activates the
package but pays no package commission.

1. In Window A, open **Commerce → Codes** and issue **2** codes for **Package A**. Write them in the table
   below.
2. In Window B (private), signed out, open `/register`.
3. Register, in this order:

| # | Username | Sponsor | Password | Email |
|---|---|---|---|---|
| 1 | `RYC_L` | `THC_D` | `Demo@1234` | `ryc.l@example.test` |
| 2 | `RYC_X` | `RYC_L` | `Demo@1234` | `ryc.x@example.test` |

For each: choose **Registration code**, paste the code, press **Validate**, confirm **Package A**, fill the
sponsor exactly, tick the terms, and press **Create account**. Confirm the dashboard says **Active** with
**Package A**. **Sign out** before the next registration.

4. After both, sign in as admin and open **Members**. Expect **9 members**. Then open **Commissions**
   and read the row count on the **Package** tab (the default). It must equal the count you wrote down
   in S2: a code pays the package but this run has Direct and Indirect off, so two registrations add
   **no** package row. On a copy with no earlier runs the ledger is empty, so the count stays **0**.

**You should see** both new members active, sponsored as above, with wallet **₱0.00**, and **no** new
package, Team or General Harvest row.

**If a registration is refused:** fix the field (usually the sponsor) and try again. If the code now reads
**Used**, issue one replacement and write it here. Do not skip the row.

| Code | Used by |
|---|---|
| `J2JK-N9L8-ATSA` | `RYC_L` |
| `KE6D-ZBC4-JUPH` | `RYC_X` |

### S8 — Confirm the nine ranks before any money

Open **Members** (`/admin/members`). Read every **Rank** badge and the **Rank distribution** strip.

**You should see** exactly:

| Rank | Count | Who |
|---|---:|---|
| Director | 1 | `THC_R` |
| Manager | 1 | `THC_A` |
| Supervisor | 1 | `THC_D` |
| Leader | 3 | `THC_B`, `THC_C`, `RYC_L` |
| Member | 3 | `THC_E`, `THC_F`, `RYC_X` |

and the strip's count **3 ranked (Supervisor+)** — the strip counts only the paying ranks, so 1 Director
+ 1 Manager + 1 Supervisor. Save the served page as `RYC-S8_ranks.html`.

**If a badge is lower than the table:** the sponsor tree is wrong, or a threshold did not save. Fix the
tree (a wrong sponsor cannot be edited — ask the owner), or correct S3, then reload. Do not continue.

### S9 — Place the first real shop order

You will do this three times in the run. This is the month-1 order.

1. In Window B, sign in as **`RYC_X`** (`Demo@1234`).
2. Open **Shop**, open **Coffee**, set the quantity to **10**, and **Add to cart**. Open **Cart**.
3. Confirm the line reads **10 × ₱300.00 = ₱3,000.00** and the cart total is **₱3,000.00**.
4. Press **Checkout**. Fill the delivery details (any test address), choose **GCash** (not E-wallet — the
   wallet is empty), tick the terms, and press **Place order**.
5. On the order page, upload a small image as the **payment proof** (a 1×1 PNG or any screenshot), enter
   the **amount 3000** and the **Reference number `RYC-M1-001`**, and press **Submit payment proof**.
6. In Window A, open **Orders**, open the new order (status **Payment review**), read the proof, enter
   **Amount received 3000**, **Payment reference RYC-M1-001**, and press **Verify payment**.
7. Confirm the order reads **Paid** and the amount is **₱3,000.00**.
8. Save the served **admin** order page (`/admin/orders/{id}`) as `RYC-S9_order1.html`.

**You should see** the order status **Paid**, the payment method **GCash**, the total **₱3,000.00**, no
shipping fee, and — on the **admin** order page's **Repeat-purchase bonus** card — four rows still
**Pending release**. The buyer's own page shows only the reserved total, not the per-member rows. The
wallet of `RYC_X` stays **₱0.00**: a buyer never earns on their own purchase.

> **Do not ship or deliver yet.** Section C checks the pending rows first.

**You are ready when:** `RYC_X` has one paid order for ₱3,000, the admin order page shows four pending
Product Unilevel rows, and no Royalty period exists.

## 3. A — The plan confirms itself (A1–A4)

These four checks are the plan's own documentation. A1 and A4 are read-only; A2 and A3 make two small
saves and put them back. None of them needs a member or an order.

### A1 — The card states the whole five-rank plan

**Why it matters.** If an operator cannot read the ladder off one card, every later "why did this member
not get paid" is a guess.

**Where.** Window A → **Settings** → **Commissions** → **Royalty bonus**
(`/admin/settings#settings-commissions-royalty`).

**Evidence.** `RYC-A1_card.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the card and read it from top to bottom. Do not save.

**You should see** — all of these on one card:

- The two switches **Enable the Royalty bonus** and **Pay Royalty awards**, each with its own hint.
- The five rank rows: **Member**, **Leader**, **Supervisor**, **Manager**, **Director**.
- Requirements: Member **automatic on registration**, Leader **1 direct member**, Supervisor **Leader +
  1 downline Leader**, Manager **Supervisor + 1 downline Supervisor**, Director **Manager + 1 downline
  Manager**.
- A quota box on **Supervisor, Manager and Director only**; Leader and Member show **—**.
- Three rate columns: **Group** (3 / 5 / 10), **Personal** (5 / 10 / 15) and **Own purchase** (8 / 15 / 25).
- The **Saved ladder** table repeating exactly that, with your S3 values.
- A note that ranks are **derived from the sponsor tree**, not stored on the member.
- A note that a saved change applies **from the next close**, and a closed month keeps the ladder it was
  evaluated with.
- The card's opening paragraph uses the plan's reference wording (**\"a Leader is 10 direct members\"**),
  while this run stores **1**. That is paragraph copy, not the ladder: the **Saved ladder** table and the
  requirement field are what pay. Note it in the results sheet; do not treat the paragraph as the ladder.

**Pass** if every line is present and no quota sits next to Leader. **Fail** if a rank is missing, a rate
is in the wrong column, or the card offers a Leader quota.

### A2 — One save, one receipt, one audit row

**Why it matters.** A saved ladder that disagrees with its inputs makes every later number suspect.

**Where.** The same card; then **Audit** (`/admin/audit`).

**Evidence.** `RYC-A2_receipt.html`, `RYC-A2_audit.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.**

1. Change **Director: monthly group quota** from **5,000.00** to **5,001.00**. Press **Save settings**.
2. Read the banner. It should say **Royalty bonus: 1 setting saved.** (If your copy already held 5,001,
   it says **No changes to save.** — set 5,000, save, then repeat.)
3. Reload. Both the input and the **Saved ladder** row read **5,001.00**.
4. Open **Audit**, newest first. Find the new **settings.update** row. Its key names the Royalty quota, its
   old and new values are **5000** and **5001**, and the actor is your admin account.
5. Set the field back to **5,000.00**, save, and confirm the banner and the reloaded ladder.

**You should see** one receipt per save, one audit row per save, and no other card changed. **Pass** if the
input, the ladder and the audit row agree. **Fail** if the banner claims a save that the reloaded card
does not show.

### A3 — Impossible ladders are refused, and nothing is saved

**Why it matters.** A ladder that pays a quota three ranks deep, or a rank whose two rates add up past
100%, must be impossible to store — not merely discouraged.

**Where.** The same card.

**Evidence.** `RYC-A3_quota.html`, `RYC-A3_rates.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.**

1. Set **Manager: monthly group quota** to **900.00** (below the Supervisor's 1,000.00). Save.
2. Read the refusal, then reload. The Manager quota is still **3,000.00**.
3. Set **Director: group rate** to **60** and **Director: personal rate** to **50** (110% together). Save.
4. Read the refusal, then reload. The Director rates are still **10 / 15**.

**You should see**, word for word:

- **The Manager quota cannot be below the Supervisor quota.**
- **Director group + personal cannot exceed 100% (currently 110%).**

**Pass** if both are refused, both field errors are visible, and both reloads show the old values. **Fail**
if either value is stored. A refusal that leaves the form half-saved is a **Critical** finding.

### A4 — The two switches are separate, and the card says what each one does

**Why it matters.** "Royalty is off" and "Royalty is not being paid" are different states. An operator
who turns off the wrong switch either stops the plan or stops the money.

**Where.** The same card, switches at the top.

**Evidence.** `RYC-A4_switches.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Read both switches and both hints. Confirm both are **ON**. Do not save.

**You should see**:

- **Enable the Royalty bonus** — its hint says that off makes the next close a **skipped month**: no awards
  are written and no money moves, and the ranks stay visible on the member pages.
- **Pay Royalty awards** — its hint says that off **pauses payment**: evaluated awards stay pending and a
  later run can pay them; evaluation keeps running.
- Neither switch hides or disables the other, and each has its own Save.

**Pass** if both hints are present and different, and both switches are on. **Fail** if one switch is
missing, or if the card calls either one a master switch for the whole plan.

---

## 4. B — The shop writes the volume (B1–B3)

The shop is the **only** source of Royalty volume. These three checks read the order you paid in S9,
**before** any month is forced: the open month is still the run month here.

### B1 — The paid order's arithmetic is the cart's arithmetic

**Why it matters.** Royalty volume is `line_total` on paid orders. If the order page and the cart tell
different stories, the volume is wrong from the first centavo.

**Where.** Window A → **Orders** → the order from S9 (`/admin/orders/{id}`).

**Evidence.** `RYC-B1_order.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the order. Read the items table and the totals block.

**You should see**:

| Field | Value |
|---|---|
| Status | **Paid** |
| Payment method | **GCash** |
| Items | **Coffee × 10 · ₱300.00 · ₱3,000.00** |
| Subtotal | **₱3,000.00** |
| Shipping | **Free** (no fee line) |
| Total | **₱3,000.00** |
| Buyer | **`RYC_X`** |

The **History** timeline shows three status changes, each with a date and the actor who did it:
**Pending** (Member · `@RYC_X` — *Order placed via GCash*), **Pending → Payment review** (Member ·
`@RYC_X` — *Proof #1 · attempt 1 of 4 · ₱3,000.00 · ref RYC-M1-001*) and **Payment review → Paid**
(Admin · `@admin` — *Received ₱3,000.00 · ref RYC-M1-001*).

**Pass** if the line, the subtotal and the total agree and no fee was added. **Fail** if the total is not
₱3,000.00 or the status is not Paid.

### B2 — The open month counts the paid line, and the projection refuses to promise money

**Why it matters.** This is the member's first sight of Royalty. It must show the volume that exists, the
quota that applies, and — when the quota is short — **₱0.00**, not a maybe.

**Where.**

1. Window B as **`THC_R`** → **Earnings** → **Royalty** tab (`/earnings?ledger=royalty`).
2. The same member's **Dashboard** Royalty tile.
3. Window A → **Members** → `THC_R`.

**Evidence.** `RYC-B2_member.html`, `RYC-B2_dashboard.html`, `RYC-B2_admin.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Sign in as `THC_R` (`Demo@1234`, or the password you set in the Team Harvest run). Open the
Royalty tab, then the dashboard, then the admin panel.

**On the statement card** you should see: rank **Director**; **Personal sales ₱0.00**; **Group sales
₱3,000.00**; **Director quota ₱5,000.00**; **Your rates 10.000% group / 15.000% personal**; **Quota progress
60%**; and the grey alert **If this month closed now: ₱0.00. Group sales are ₱2,000.00 below the ₱5,000.00
quota. Missing the quota by one centavo pays nothing — including the personal rate.**

**On the dashboard tile** you should see: **Director · ₱3,000.00 of ₱5,000.00 group this month — 60% of the
quota**, then **Group sales this month ₱3,000.00**, **If this month closed now ₱0.00**, **Paid all-time
₱0.00** and **Last paid —**.

**On the admin panel** you should see: **Group sales ₱3,000.00 of the ₱5,000.00 quota — not met yet**,
quota progress **60%**, and **Personal this month ₱0.00**.

**Pass** if all three show the same 3,000 / 5,000 and the same ₱0.00 with a shortfall reason. **Fail** if
any surface shows a positive projection, hides the quota, or counts A's later purchase here (A has not
bought yet at this point).

> The open month is the **run month**. After D2 forces M1, this same card reads 0 / 5,000 — that is
expected, because the orders move. Check B2 **before** D2.

### B3 — No Royalty money exists before a close

**Why it matters.** This is the promise "evaluation is not payment" in its simplest form: an order alone
must not credit a Royalty wallet.

**Where.** Window A → **Commissions** → **Royalty** (`/admin/commissions?ledger=royalty`); **Members** →
each wallet.

**Evidence.** `RYC-B3_ledger.html`, `RYC-B3_wallets.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the ledger, then the three paying members' wallets.

**You should see**: no closed month — the closed-months table reads **No Royalty periods yet** and the
ledger lists no award rows. (The page may show a preview panel for the open month; that is a projection,
not a row.) The wallets are still
`THC_R` **₱4,800.00**, `THC_A` **₱500.00**, `THC_D` **₱0.00**. The members' Royalty statements are empty and
**Paid all-time** reads **₱0.00**.

**Pass** if no period, no row and no wallet movement exists. **Fail** if any Royalty row exists before D4.

---

## 5. C — The side stream confirms the order (C1–C4)

Product Unilevel is deliberately small in this run: one product ladder, four levels, two rules switched
off. These four checks prove the side stream confirms the same order the Royalty section will use.

### C1 — The product page states the ladder that will pay

**Why it matters.** The ladder lives on the product, not in the settings. If the product page and the
order disagree, the member cannot see why a level paid what it did.

**Where.** Window A → **Products** → **Coffee** → **Edit** → **Unilevel repeat-purchase bonus**.

**Evidence.** `RYC-C1_product.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open Coffee (`EW-COFFEE`, ₱300.00) and read the card, then scroll to the member-facing preview
of the same product in Window B.

**You should see** on the admin card:

- **Pay this product's ladder** **ON**; **Bonus base Auto — P.V. when set, else the price**, with the
  helper reading **This unit's base is ₱300.00 (price).**
- **4 of 10 levels pay** (levels 5–10 read **—**).
- Level 1 **10% / ₱30.00**, level 2 **5% / ₱15.00**, level 3 **3% / ₱9.00**, level 4 **2% / ₱6.00** per unit.
- Footer total **20.000%**, or **₱60.00** per unit.
- The note that the **monthly Active rule is off**, so every eligible member is paid without a purchase
  check.

And on the member-facing product panel (Window B → **Shop → Coffee**): the badge **Up to 20%**, **Bonus base
₱300.00 per unit (the product's price)**, **4 of 10 levels pay on this base**, **Total up to 20.000%** and
**₱60.00 per unit**.

**Pass** if the four rates, the base and the 20% total agree. **Fail** if the base reads a P.V. you did not
intend, or a level rate is missing.

### C2 — The paid order holds four awards, not four credits

**Why it matters.** An award that appears as money before delivery makes the wallet lie, and a returned
order cannot be reversed cleanly.

**Where.** Window A → the order → **Repeat-purchase bonus** card. Window B as `RYC_X` → **Earnings** →
**Repeat-purchase bonus** (`/earnings?ledger=repeat`).

**Evidence.** `RYC-C2_order.html`, `RYC-C2_buyer.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the paid order's card, then the buyer's statement.

**You should see** on the order card: four rows — L1 `RYC_L` 10% ₱300.00, L2 `THC_D` 5% ₱150.00, L3 `THC_A`
3% ₱90.00, L4 `THC_R` 2% ₱60.00 — each **Pending release — after delivery + 0 days**; and the footer
**Awarded ₱600.00 · Released ₱0.00 · Pending ₱600.00**.

**You should see** on the buyer's statement: **no rows**. `RYC_X` bought the product; the buyer is never a
recipient of their own order.

**Pass** if there are exactly four rows, all pending, and the buyer has none. **Fail** if a row is already
Credited before delivery, or a fifth recipient appears.

### C3 — Delivery plus the release job credits them once

**Why it matters.** "Held until delivery" is the plan's only protection against paying for an order that
comes back. The release job is the only creditor.

**Where.** Window A → the order → **Start packing**, then **Ready to ship**, then **Ship order**, then
**Mark delivered**; then `/cron/unilevel_release.php?stream=unilevel&dry-run=1` and `...?stream=unilevel`.

**Evidence.** `RYC-C3_ship.html`, `RYC-C3_release_dry.txt`, `RYC-C3_release.txt`, `RYC-C3_order.html`.
— **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.**

1. On the order, press **Start packing**, then **Ready to ship**, then **Ship order** (choose a courier;
   tracking is optional). Then press **Mark delivered**.
2. Open the release dry run: `/cron/unilevel_release.php?stream=unilevel&dry-run=1`.
3. Open the real run: `/cron/unilevel_release.php?stream=unilevel`.
4. Reload the order card, then the same release URL again.

**You should see**:

- The dry run lists **1 order** and **4 awards** worth **₱600.00**, and writes nothing.
- The real run reports **1 order(s) · 4 award(s) · ₱600.00** released.
- All four rows read **Credited**, and the footer reads **Awarded ₱600.00 · Released ₱600.00 · Pending
  ₱0.00**.
- The second run reports **0** released: nothing is credited twice.
- The wallets are now `RYC_L` **₱300.00**, `THC_D` **₱150.00**, `THC_A` **₱90.00**, `THC_R` **₱60.00**.

**Pass** if all four are credited once and the second run moves nothing. **Fail** if a row is credited
before delivery, twice, or to the buyer.

### C4 — The statement and the admin ledger agree

**Why it matters.** The member sees the statement; the administrator sees the ledger. They must be the same
four rows.

**Where.** Window B → each recipient's **Earnings → Repeat-purchase bonus**; Window A → **Commissions →
Repeat-purchase bonus** (`/admin/commissions?ledger=repeat`).

**Evidence.** `RYC-C4_member.html`, `RYC-C4_admin.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Sign in as `RYC_L`, `THC_D`, `THC_A` and `THC_R` in turn, then open the admin tab.

**You should see**, in each member's statement, one row: the buyer **@RYC_X**, **Coffee**, the level, the
base **₱3,000.00**, the rate, the amount (**300 / 150 / 90 / 60**) and the status **Credited**. The stats
read **Total credited** equal to that one amount and **Pending release ₱0.00**.

The admin tab lists the same four rows with the order number and a **Level** column, and a total of
**₱600.00**.

**Pass** if the four amounts and the 600 total agree on both sides. **Fail** if a member sees someone
else's row, or the admin total differs.

---

## 6. D — The forced month closes (D1–D5)

This is the core of "test two months without waiting two months". The close is the **real** job
(`bin/royalty_month_close.php`). The tool in D2 only re-dates the fixture into a completed month; it
writes no Royalty row and moves no money. Appendix C lists exactly what it touches.

### D1 — The close refuses the present, the future, and the past before the baseline

**Why it matters.** A close that can be run on the current month pays a part-month; a close that can be
run twice rewrites history. Both refusals must be real, not a warning.

**Where.** One admin tab, three URLs:

1. `/cron/royalty_month_close.php?period=2026-12` (the current month)
2. `/cron/royalty_month_close.php?period=2027-01` (next month)
3. `/cron/royalty_month_close.php?period=2026-09` (before the baseline)

**Evidence.** `RYC-D1_current.txt`, `RYC-D1_future.txt`, `RYC-D1_baseline.txt`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open each URL in turn, read the reason, then reload the ledger.

**You should see**, word for word (with your months):

- **The period 2026-12 has not finished yet (the current month is 2026-12); only a completed month can be
  closed.**
- **The period 2027-01 is in the future (the current month is 2026-12); only a completed month can be
  closed.**
- **The period 2026-09 is before the Royalty ledger baseline (2026-12); months before the baseline are
  never paid (plan D-15).**

If you re-run these URLs after D2, the third message names **M1 (2026-10)** as the baseline instead — the
forcing moved it. The refusal itself is the same.

And after all three: the ledger still reads **No Royalty periods yet**, and the wallets are unchanged.

**Pass** if all three refuse and write nothing. **Fail** if any of them closes, or writes a row with a
refusal notice above it.

> The baseline reason is the one that proves the forcing must happen: on a fresh copy
> `royalty_ledger_since` is mid-month, so the first payable month is the **run month**, and M1 is before
> it. D2 moves the baseline into M1.

### D2 — Force month 1 (terminal)

**Why it matters.** Royalty pays only for a completed month, and the current month cannot be closed. This
step moves this run's fixture into **M1** so the real close can run today.

**Where.** A terminal at the repository root, then the browser.

**Evidence.** `RYC-D2_force.txt`, `RYC-D2_order_dated.html`, `RYC-D2_members.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** From the repository root, read the plan first:

```bash
cd C:/laragon/www/ecowealth
php docs/qa/tools/royalty-forced-month.php --month=2026-10 \
  --members=THC_R,THC_A,THC_B,THC_C,THC_D,THC_E,THC_F,RYC_L,RYC_X --dry-run
```

Replace `2026-10` with **your M1**. If it refuses, read the reason (not a completed month, the database
does not look disposable, a period already exists, an unknown member, or no paid order in the current
month) and fix that first. Then run it for real, with the same members:

```bash
php docs/qa/tools/royalty-forced-month.php --month=2026-10 \
  --members=THC_R,THC_A,THC_B,THC_C,THC_D,THC_E,THC_F,RYC_L,RYC_X --confirm=FORCE
```

**You should see** a block like this (the order number and the amounts are yours):

```text
EcoWealth QA — force one Royalty month
  database:  ecowealth_sneat (localhost)
  month:     2026-10
  members:   9 — THC_R, THC_A, THC_B, THC_C, THC_D, THC_E, THC_F, RYC_L, RYC_X
  orders:    1
    RYC-000001 (#1) · RYC_X · ₱3,000.00 · delivered
  unilevel award rows on those orders: 4
  new dates: members 2026-10-01 09:00:00 · orders 2026-10-15 12:00:00
  royalty_ledger_since -> 2026-10-01 00:00:00 (first payable month 2026-10)
  unilevel_ledger_since -> 2026-10-01 00:00:00
  result:   written in one transaction.
  next:     run the real close for 2026-10.
```

C3 delivered the order before this step, so the tool lists it as **delivered**, not paid.

Then verify in the browser: the order's **Placed** date reads **Oct 15, 2026**; the admin member page
reads **joined Oct 1, 2026 9:00 AM** (the member's own dashboard labels the same date **Member since**);
**Commissions → Royalty** still shows **No Royalty periods yet**; and every wallet is unchanged.

**Pass** if exactly **1 order** and **4 award rows** moved and no money moved. **Fail** if the tool names
a second order (the fixture had noise), or if a wallet or Royalty row changed.

### D3 — The dry-run close previews the exact month and writes nothing

**Why it matters.** The dry run is how an operator checks a month before paying it. If it writes, it is not
a dry run.

**Where.** `/cron/royalty_month_close.php?period=2026-10&dry-run=1`.

**Evidence.** `RYC-D3_dry.txt`, `RYC-D3_ledger.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the URL, read the line, then reload the ledger and the wallets.

**You should see**:

```text
EcoWealth Royalty month close (dry run — nothing is written)
  database:  ecowealth_sneat (localhost)
  enabled:   yes
  payments:  on
  periods:   1
  2026-10  status evaluated  awards 3  paid 2  skipped 1  award_total ₱240.00  paid_total ₱0.00
```

And after it: the ledger still shows **No Royalty periods yet**; the wallets are unchanged. (`paid_total`
reads **₱0.00** until a close pays; the **₱240.00** is what the close *would* pay.)

**Pass** if the line reads **3 / 2 / 1 / ₱240.00** and nothing was written. **Fail** if the dry run
created a period, a row or a wallet movement.

### D4 — The real close pays the two awards

**Why it matters.** This is the only step that turns a month into money. Its receipt, the header, the rows
and the wallets must all agree.

**Where.** `/cron/royalty_month_close.php?period=2026-10`.

**Evidence.** `RYC-D4_receipt.txt`, `RYC-D4_ledger.html`, `RYC-D4_wallets.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the URL once. Read the receipt, then the ledger and the three wallets.

**You should see**:

```text
EcoWealth Royalty month close
  database:  ecowealth_sneat (localhost)
  enabled:   yes
  payments:  on
  closed:    1
  periods:   2026-10
  awards:    3 written · 1 skipped
  paid:      2 award(s) · ₱240.00
```

The ledger's closed-months table gains one row: **October 2026 · Paid · ₱240.00 paid · 3 awards**, and
the row table lists the Director's skipped row and the Manager's and Supervisor's paid rows. The wallets
move by **+₱150.00** (`THC_A`), **+₱90.00** (`THC_D`) and **+₱0.00** (`THC_R`). With the Phase 3 credits
already in, that reads `THC_A` **₱740.00**, `THC_D` **₱240.00**, `THC_R` **₱4,860.00**.

**Pass** if the receipt, the header, the rows and the wallets all read the same 3 / 2 / 1 / 240. **Fail** if
payment is not ₱240.00, or the Director was paid.

### D5 — A closed month is never rewritten

**Why it matters.** A second close that silently re-evaluates would pay a changed ladder, or a changed
order, against a month that has already been paid out.

**Where.** The same URL again, then `...?period=2026-10&evaluate-only=1`.

**Evidence.** `RYC-D5_rerun.txt`, `RYC-D5_ledger.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Run the close a second time. Then run it with `evaluate-only=1`.

**You should see** both times:

```text
  result:   already final (Paid) — a closed month is never rewritten.
  paid:     2 award(s) · ₱240.00
```

and **nothing was written**. The ledger still has 3 rows, one header and ₱240.00; the wallets are
unchanged; the audit log has no new Royalty payment row.

**Pass** if both receipts say final and no row or wallet changes. **Fail** if a second set of rows appears,
or the totals grow.

---

## 7. E — The money confirms the ledger (E1–E7)

Section D paid one month. This section reads that month row by row, builds the second month, checks the
member-facing projection against the close, and then proves that a paused payment resumes without paying
twice.

### E1 — The three month-1 rows

**Why it matters.** The month is only correct if each row's rank, volume, quota, rates, amount and status
are correct — not just the total.

**Where.** Window A → **Commissions** → **Royalty**, period **October 2026**.

**Evidence.** `RYC-E1_rows.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Filter the ledger to **2026-10** and compare every row.

**You should see**:

| Column | `THC_R` | `THC_A` | `THC_D` |
|---|---|---|---|
| Rank | Director | Manager | Supervisor |
| Group sales | ₱3,000.00 | ₱3,000.00 | ₱3,000.00 |
| Personal | ₱0.00 | ₱0.00 | ₱0.00 |
| Quota | ₱5,000.00 | ₱3,000.00 | ₱1,000.00 |
| Group / personal rate | 10% / 15% | 5% / 10% | 3% / 5% |
| Award | **₱0.00** | **₱150.00** | **₱90.00** |
| Status | **Skipped** | **Paid** | **Paid** |
| Reason | **Group sales below the ₱5,000.00 quota** | — | — |

The Director's row must also say **would have been ₱300.00**. The header tiles read **Paid in this period
₱240.00 · 2 paid awards** and **Skipped 1**, and the closed-months row reads **October 2026 · Paid ·
₱240.00 paid · 3 awards**.

**Pass** if every cell matches. **Fail** if R is paid, A is skipped, or A's row is ₱300.00 (that would
mean the quota gate and the personal rate were confused).

### E2 — The wallet credits carry the month and the rank

**Why it matters.** A wallet line without its month and rank cannot be explained to a member, and a
"Royalty" credit that is really an unilevel credit is a support ticket.

**Where.** The wallet icon on each paid ledger row; then Window A → **E-wallet monitor**.

**Evidence.** `RYC-E2_wallet_a.html`, `RYC-E2_wallet_d.html`, `RYC-E2_monitor.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open `THC_A`'s wallet from her row, then `THC_D`'s. Open the monitor.

**You should see** one movement each: **+₱150.00** with the note **Royalty bonus — 2026-10 — Manager**, and
**+₱90.00** with **Royalty bonus — 2026-10 — Supervisor**. Each is dated today (the day you ran the close). The monitor is a balance list — it shows `THC_A`
**₱740.00** and `THC_D` **₱240.00** with a link to each wallet, not the movements themselves. The
Director's skipped row has **no** wallet button.

**Pass** if there are exactly two movements, ₱240.00 together, each labelled with its month and rank.
**Fail** if a skipped row has a movement, or a note lacks the month.

### E3 — Month 2: two more orders, a preview, and the release

**Why it matters.** Month 2 is what makes the quota gate a monthly gate: the same Director is now over
quota. The checkout preview is also the buyer's only advance notice of the bonus.

**Where.** Window B as `RYC_X`, then `THC_A`; Window A → Orders; the release URLs.

**Evidence.** `RYC-E3_preview_x.html`, `RYC-E3_preview_a.html`, `RYC-E3_orders.html`, `RYC-E3_release.txt`.
— **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.**

1. As `RYC_X`: add **10 Coffee**, open the cart (₱3,000.00), press **Checkout**. **Before** placing the
   order, read the summary and the bonus preview. Place it, pay by **GCash** with proof `RYC-M2-001`,
   amount 3000, and have the administrator verify **₱3,000.00**.
2. As `THC_A`: add **7 Coffee**, cart ₱2,100.00, checkout preview, place, pay with proof `RYC-M2-002`,
   amount 2100, verify **₱2,100.00**.
3. As admin: **Ship** and **Mark delivered** both orders.
4. Release: open `/cron/unilevel_release.php?stream=unilevel&dry-run=1`, then the same URL without
   `dry-run`.

**You should see** at checkout: the total, and the sentence **Up to ₱600.00 is earned by the members above
you when this order is paid.** followed by **… released to their e-wallets after the return window
(delivery).** On the ₱2,100 order the same sentence reads **up to ₱420.00**. ("Up to" is correct: levels
5–10 pay 0%.)

After the release: **2 orders · 5 awards · ₱810.00** released; X's order card shows four credited rows
(₱600.00); A's order card shows **₱210.00** credited to `THC_R` at level 1 and **₱105.00** for the company
account **skipped** with the reason **company account is not paid**. Unilevel credits alone now total `RYC_L` **₱600.00**, `THC_D` **₱300.00**, `THC_A` **₱180.00**,
`THC_R` **₱330.00**. The wallet balances include the openings and the month-1 Royalty: `RYC_L`
**₱600.00**, `THC_D` **₱390.00**, `THC_A` **₱830.00**, `THC_R` **₱5,130.00**.

**Pass** if both previews, both paid totals, the 810 release and the four wallets match. **Fail** if the
company account is paid, or the second order pays a fourth level (it has only one paid upline above the
buyer).

### E4 — The open month projects 510 / 465 / 90, and says it pays nothing yet

**Why it matters.** The preview is the number a member will quote back to support. It must equal the
close, and it must not pretend the money already exists.

**Where.** Window B as `THC_R`, then `THC_A`, then `THC_D` → **Earnings → Royalty**.

**Evidence.** `RYC-E4_r.html`, `RYC-E4_a.html`, `RYC-E4_d.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Before forcing M2, open each member's Royalty tab (the open month is still the run month).

**You should see**:

| Member | Group | Personal | Quota | Projection |
|---|---:|---:|---:|---:|
| `THC_R` | ₱5,100.00 | ₱0.00 | ₱5,000.00 | **₱510.00** |
| `THC_A` | ₱5,100.00 | ₱2,100.00 | ₱3,000.00 | **₱465.00** |
| `THC_D` | ₱3,000.00 | ₱0.00 | ₱1,000.00 | **₱90.00** |

The card labels this number **If this month closed now** and states that **nothing is paid until the month
closes**. The admin panels show the same group and personal volumes. R's volume is 5,100 because it
includes A's own purchase.

**Pass** if all three projections match and the "not paid yet" note is present. **Fail** if R shows 300
(the old shortfall), or A shows 255 (personal rate missing).

### E5 — Force month 2 and preview it

**Why it matters.** Month 2 must be forced with the same tool, or the two months would be built by two
different methods.

**Where.** Terminal, then `/cron/royalty_month_close.php?period=2026-11&dry-run=1`.

**Evidence.** `RYC-E5_force.txt`, `RYC-E5_dry.txt`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Run the same tool for **M2** (dry run, then `--confirm=FORCE`), then the close dry run.

**You should see** from the tool: **orders 2**, **unilevel award rows 6**, and `royalty_ledger_since ->
2026-11-01 00:00:00 (first payable month 2026-11)`. From the dry run:

```text
  2026-11  status evaluated  awards 3  paid 3  skipped 0  award_total ₱1,065.00  paid_total ₱0.00
```

The ledger still shows only M1 closed at this point. `paid_total` stays **₱0.00** until a close pays; the
**₱1,065.00** is what the close would pay.

**Pass** if the tool names exactly 2 orders and 6 award rows, and the preview reads **3 / 3 / 0 /
₱1,065.00**. **Fail** if a third order or a tenth unilevel row appears.

### E6 — Evaluate-only, a payment pause, and a resume without a double pay

**Why it matters.** This is the plan's "one award, one payment" promise under the one condition that
breaks it in most systems: a payment run that stops and starts again.

**Where.** The close URL with `evaluate-only=1`, then `pay-only=1`; the Royalty settings card; the ledger
and a member card.

**Evidence.** `RYC-E6_evaluated.html`, `RYC-E6_paused.html`, `RYC-E6_paid.html`, `RYC-E6_member.html`.
— **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.**

1. Open `/cron/royalty_month_close.php?period=2026-11&evaluate-only=1`.
2. Open the ledger. Then open `THC_R`'s Royalty tab.
3. In **Settings → Royalty bonus**, turn **Pay Royalty awards** **OFF**; save.
4. Open `/cron/royalty_month_close.php?period=2026-11&pay-only=1`.
5. Reload the ledger and R's card.
6. Turn **Pay Royalty awards** back **ON**; save.
7. Open `/cron/royalty_month_close.php?period=2026-11&pay-only=1` again, then reload the ledger.

**You should see**:

1. `closed: 0 — evaluated only; payment was not run (--evaluate-only)`, `awards: 3 written · 0 skipped`,
   `paid: 0 award(s) · ₱0.00`.
2. Header **Evaluated**, 3 rows **Awaiting payment**, ₱0.00 paid of ₱1,065.00; wallets unchanged. R's card
   shows M2 as **Awaiting payment**.
4. `closed: 0 — evaluated; payment is paused (royalty_pay_enabled = 0)`, `paid: 0 award(s) · ₱0.00`, plus
   the line **paused: payments are off (royalty_pay_enabled = 0) — the awards stay pending.**
5. Still 3 rows awaiting; R's card still shows M2 as **Awaiting payment**, and the card footer reads
   **Payment is paused right now: an evaluated award stays Awaiting payment until payments resume.**
7. `closed: 1`, `paid: 3 award(s) · ₱1,065.00`; the header becomes **Paid**, all three rows **Paid**.

Final wallets: `THC_R` **₱5,640.00**, `THC_A` **₱1,295.00**, `THC_D` **₱480.00**.

**Pass** if each step's numbers match and no award is paid twice. **Fail** if the paused run credits
anything, or the resume pays more than ₱1,065.00. A second payment for the same award is **Critical**.

### E7 — The three statements and the header agree

**Why it matters.** The month is only "confirmed" when the member's own page, the admin panel and the
header tell one story.

**Where.** Window B as `THC_R`, `THC_A`, `THC_D` → **Earnings → Royalty**; Window A → the closed-months
table.

**Evidence.** `RYC-E7_r.html`, `RYC-E7_a.html`, `RYC-E7_d.html`, `RYC-E7_table.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Read each member's statistics and history, then the two closed months.

**You should see**:

| | `THC_R` | `THC_A` | `THC_D` |
|---|---:|---:|---:|
| Paid all-time | ₱510.00 | ₱615.00 | ₱180.00 |
| This period | ₱510.00 | ₱465.00 | ₱90.00 |
| Awaiting payment | ₱0.00 | ₱0.00 | ₱0.00 |
| Not paid (count) | 1 | 0 | 0 |
| Last paid (hint) | ₱510.00 (Nov 2026) | ₱465.00 (Nov 2026) | ₱90.00 (Nov 2026) |
| History | M1 Not paid, M2 Paid ₱510.00 | M1 ₱150.00, M2 ₱465.00 | M1 ₱90.00, M2 ₱90.00 |

The closed-months table reads **2 months, both Paid, awards 3 and 3, paid 2 and 3, skipped 1 and 0,
₱240.00 and ₱1,065.00**.

**Pass** if every figure agrees with E1 and E6. **Fail** if "Paid all-time" includes an unclosed month, or
a statement omits the skipped month.

---

## 8. F — The ranks confirm the team (F1–F5)

Royalty is paid by rank, and a rank is derived from the sponsor tree. These five checks read the same nine
people from five angles.

### F1 — The directory and the distribution

**Why it matters.** If the directory and the distribution disagree, one of them is computing ranks from a
different tree or a different date.

**Where.** Window A → **Members** (`/admin/members`).

**Evidence.** `RYC-F1_directory.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Read the rank distribution strip, then the badges.

**You should see**: **9 members**, distribution **Director 1 · Manager 1 · Supervisor 1 · Leader 3 ·
Member 3**, and **3 ranked (Supervisor+)** — the strip counts only the paying ranks. `THC_R` Director;
`THC_A` Manager; `THC_D` Supervisor; `THC_B`, `THC_C`, `RYC_L` Leader; `THC_E`, `THC_F`, `RYC_X` Member.

**Pass** if the strip and the badges agree. **Fail** if any count differs from the badges.

### F2 — The Director's admin panel

**Why it matters.** The admin panel is where an operator answers "why is R a Director?" without reading
the tree by hand.

**Where.** Window A → **Members** → `THC_R` (`/admin/members/{id}`).

**Evidence.** `RYC-F2_panel.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open R's profile and read the rank card and the Royalty history.

**You should see**: the badge **Director**; the header **December 2026 · month to date** (the current month)
and **3 directs · 5 in the team at Leader or above · 2 at Supervisor or above · 1 at Manager or above**.
The tiles count each rank **or above**, because that is how the ladder counts a requirement: a downline
Director also satisfies the Manager requirement. The 5 are B, C, L, D and A; the 2 are D and A; the 1 is
A — the Director's requirement. **Next rank — Top rank reached**; **Paid all time ₱510.00**; **Last paid
₱510.00 · November 2026**.

Because E5 moved the orders into M2, **this month is empty**: the panel reads **Group sales ₱0.00 of the
₱5,000.00 quota — not met yet**, quota progress **0%**, and the personal tile **₱0.00**. That is expected;
the closed months are the evidence, not the open one.

The **Last six awards** table lists two rows: October **Not paid** ₱0.00 with its reason (*group sales below
quota*), and November **Paid** ₱510.00.

**Pass** if the tree counts, the two awards and the paid totals match. **Fail** if the panel calls M1 a pay,
or the Managers-below count is not 1 (the Director requirement).

### F3 — The Director's member card

**Why it matters.** The member must be able to read the same state the administrator sees, including the
month that paid nothing.

**Where.** Window B as `THC_R` → **Earnings → Royalty** (`/earnings?ledger=royalty`).

**Evidence.** `RYC-F3_card.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the card after both closes.

**You should see**: rank **Director**; the card reads **You have reached the highest rank.**; quota
**₱5,000.00**; the five
counters **Paid all-time ₱510.00**, **This period ₱510.00**, **Awaiting payment ₱0.00**, **Not paid 1** and
**Last paid ₱510.00** with the hint **For November 2026**; history rows for both months, the first **Not
paid** with its reason and a **₱0.00** amount.

For the **open month** the card reads **0 / ₱5,000.00** and **₱0.00**, because both orders moved into M1 and
M2. That is expected, not a defect.

**Pass** if the closed history and the statistics match E7. **Fail** if the open-month zero is presented as
a lost award without saying the month is empty.

### F4 — The Leader's card

**Why it matters.** "Leader earns nothing" is the rule most often misunderstood. The Leader's own page must
say it before a member asks support.

**Where.** Window B as `RYC_L` → **Earnings → Royalty**.

**Evidence.** `RYC-F4_leader.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the card.

**You should see**: rank **Leader**; **no quota box** and **no projection**; the card explains that Leader
is a **rank, not a royalty rank**, and that the first rank that pays is **Supervisor**.

The next-rank block reads **Reach 1 Leader in your team to become a Supervisor.** with **0 of 1 so far.**
and the row **Leaders in your team 0** — L has one direct member (`RYC_X`, a Member), not a Leader below.
That is the correct count and the reason L is not yet a Supervisor.

No Royalty history and a **₱0.00** paid total. L's wallet is **₱600.00** from Product Unilevel, and the
Royalty card must still read **₱0.00** — the streams are separate.

> If the card shows **1 of 1**, the requirement is being counted on the wrong side of the tree. Record the
> words and mark **Fail**.

**Pass** if the card denies a Leader quota, explains the first paying rank and shows no Royalty money.
**Fail** if a Leader is shown a quota or a projection.

### F5 — The Member's card

**Why it matters.** The buyer of both months must not see a Royalty promise, and must not be paid for buying.

**Where.** Window B as `RYC_X` → **Earnings → Royalty**.

**Evidence.** `RYC-F5_member.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Open the card.

**You should see**: rank **Member**; **no quota** and **no projection**; the next-rank block reads **Reach 1
direct member to become a Leader.** with **0 of 1 so far.**, and the explanatory line **Royalty starts at
Supervisor. Reach Supervisor first; the group quota applies from there.**; no Royalty history; **Paid
all-time ₱0.00**. The wallet is **₱0.00** even though X paid for two orders.

**Pass** if every line matches. **Fail** if Member is shown a quota, a projection, or any Royalty credit for
buying.

---

## 9. G — The proof confirms the screen (G1–G4)

Everything so far is on screen. This section proves the same numbers survive a filter, a CSV and a report —
the places a finance person actually works.

### G1 — The ledger's filters and closed months

**Why it matters.** A filter that shows the right rows but counts them wrong is a reconciliation error once
someone exports it.

**Where.** Window A → **Commissions → Royalty** (`/admin/commissions?ledger=royalty`).

**Evidence.** `RYC-G1_filters.html`, `RYC-G1_table.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** The period filter always shows **one** month: its default is **Latest closed month**, and the
last option is the current month as a preview. Apply each combination and read the rows and the footer.

**You should see**:

| Period | Status / rank / search | Rows | Paid total |
|---|---|---:|---:|
| default — **Latest closed month** | — | 3 (November) | ₱1,065.00 |
| **October 2026** | — | 3 | ₱240.00 |
| **November 2026** | — | 3 | ₱1,065.00 |
| **October 2026** | Status **Paid** | 2 | ₱240.00 |
| **October 2026** | Status **Skipped** | 1 | ₱0.00 |
| **October 2026** | Rank **Manager** | 1 | ₱150.00 |
| **November 2026** | Rank **Manager** | 1 | ₱465.00 |
| **October 2026** | Search **`THC_D`** | 1 | ₱90.00 |
| **December 2026 — current month (preview)** | — | 0 rows | preview only |

The closed-months table lists **October 2026** and **November 2026**, both **Paid**, with awards 3 / 3,
paid 2 / 3, skipped 1 / 0, totals ₱240.00 / ₱1,065.00.

**Pass** if every count matches. **Fail** if a filter changes the rows but not the count, or the table
omits a month. The six-row, ₱1,305.00 view exists only in the **report** (G3), because the ledger is
month-by-month by design.

### G2 — The ledger CSV and the audit row

**Why it matters.** The CSV is what leaves the building. If it drops the skipped row or the status, the
month cannot be reconciled.

**Where.** **Export CSV** on the ledger (`/admin/commissions/export?ledger=royalty&period=2026-10`);
**Audit**.

**Evidence.** `RYC-G2_ledger.csv`, `RYC-G2_audit.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Download the October export with the period filter on. Open it in a spreadsheet. Then open
the audit log.

**You should see** **3 data rows**: the Director's skipped row (with its reason and **0.00**), the
Manager's **150.00** and the Supervisor's **90.00**; a paid total of **240.00**; and a **status** column
that says **paid** for two rows and **skipped** for one. The skipped row has no ledger id and no paid date.
The columns cover the period, the member, the rank, group sales, personal volume, quota, both rates, the
award, the status, the reason, the ledger id and the paid date.

The audit list shows a new **royalty.export** row by your admin account. The stored entry names the ledger,
the period **2026-10** and the row count **3**; the list itself shows only the action, subject, actor and
time.

**Pass** if the CSV matches E1 and the export is audited. **Fail** if the skipped row is missing, or a
paid amount is in the wrong row.

### G3 — The report card and the rank table

**Why it matters.** The report is the management view. Its ratio and its "paid awards" are the two numbers
that get quoted in a meeting.

**Where.** Window A → **Reports** (`/admin/reports?from=2026-10-01&to=2026-11-30`).

**Evidence.** `RYC-G3_report.html`, `RYC-G3_ranks.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Set the range to cover both months (1 October to 30 November) and read the Royalty cards.

**You should see**:

| Figure | Value |
|---|---:|
| Royalty paid | **₱1,305.00** |
| Paid sales in the window | ₱8,100.00 |
| Royalty as a share of paid sales | **16.1%** |
| Recipients | **3** |
| Paid awards | **5** |
| Skipped awards | **1** |
| Average award | **₱261.00** |
| Months with a close | **2** |

and the rank table **Director ₱510.00 · Manager ₱615.00 · Supervisor ₱180.00 · total ₱1,305.00**.

**Pass** if every figure matches. **Fail** if the ratio reads about 48% (1,305 ÷ 2,715, the wallet
credits) — that would mean the report divides by credits instead of paid sales.

### G4 — The report CSV and the member's own export

**Why it matters.** A report export is shared; a member export must never carry another member's rows.

**Where.** **Export CSV** on the report (`/admin/reports/export?type=royalty&from=2026-10-01&to=2026-11-30`);
Window B → **Earnings → Royalty → Export CSV** (`/earnings/export?ledger=royalty`).

**Evidence.** `RYC-G4_report.csv`, `RYC-G4_member.csv`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.** Download the report export, then sign in as `THC_A` and download her member export. Then sign
in as `RYC_X` and download his.

**You should see**: the report file has **5 data rows** — two month rows and three rank rows — clearly
labelled by scope. It has no total row: the two month rows sum to **₱1,305.00**, and the three rank rows
are **510.00 / 615.00 / 180.00**. `THC_A`'s file has **only her** two month rows
(₱150.00 and ₱465.00, **₱615.00** together); no other username or amount appears. `RYC_X`'s file has a
header and **no data rows**.

**Pass** if the report totals ₱1,305.00 and each member file is scoped to its owner. **Fail** if a member
file contains another member's row.

---

## 10. H — Integrity under change (H1–H3)

These three checks run **after** both closes. They change settings on purpose, read the stored months, and
put the settings back. They prove that a closed month is data, not a live calculation.

### H1 — A settings change after a close moves no closed money

**Why it matters.** An operator who raises a quota must not silently change what a past month paid.

**Where.** **Settings → Royalty bonus**; the **2026-11** ledger; R's card.

**Evidence.** `RYC-H1_before.html`, `RYC-H1_after.html`, `RYC-H1_audit.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.**

1. Write down R's M2 row (group ₱5,100.00, quota ₱5,000.00, award ₱510.00) and the header total.
2. Change **Director: monthly group quota** to **6,000.00**; save.
3. Reload the 2026-11 ledger and R's card.
4. Set the quota back to **5,000.00**; save; confirm the reload.

**You should see** the M2 row still reads quota **₱5,000.00** and award **₱510.00**; the header still reads
**₱1,065.00**; R's **Paid all-time** is still **₱510.00**. The audit log shows the two saves.

**Pass** if no closed figure changes. **Fail** if the quota or the award in the past month follows the new
setting.

### H2 — Turning Royalty earning off keeps history and warns

**Why it matters.** Switching a stream off is a pause, not a delete. The history must stay and the next
close must say what it will do.

**Where.** **Settings → Royalty bonus**; the ledger; R's card.

**Evidence.** `RYC-H2_off.html`, `RYC-H2_member.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.**

1. Turn **Enable the Royalty bonus** **OFF**; save.
2. Reload the ledger and R's card.
3. Turn it back **ON**; save.

**You should see** the switch's hint warn that the **next close will be a skipped month** — no awards, no
money, and the ranks stay visible. Both closed months, all six rows, the ₱1,305.00 total and R's history
are unchanged. After step 3 the hint reads as before.

**Pass** if the history survives and the warning appears. **Fail** if a row disappears, a total changes, or
the switch reads as if it had paid.

> Do **not** run a close while the switch is off in this section. H2 is a read of the warning; a real
> skipped month would add a header the results sheet does not expect.

### H3 — The payment switch does not change stored money

**Why it matters.** "Payments paused" must not rewrite a paid month, and resuming must not re-open it.

**Where.** **Settings → Royalty bonus**; the 2026-11 ledger; R's card.

**Evidence.** `RYC-H3_paused.html`, `RYC-H3_restored.html`. — **Result:** ☑ Pass ☐ Fail ☐ Blocked

**Do this.**

1. Turn **Pay Royalty awards** **OFF**; save.
2. Reload the ledger and R's card.
3. Turn it back **ON**; save.

**You should see** the header still **Paid**, all three M2 rows still **Paid**, the totals still
**₱1,065.00**, and R's **Paid all-time** still **₱510.00**. The switch adds a pause notice; it does not
change a status.

**Pass** if no row or total changes. **Fail** if a paid row becomes pending, or a paid total drops.

---

## 11. Optional checks (I1–I3)

These do not change the verdict. Run them if you have 20–30 minutes, or if the copy will be shown on a
phone or by a keyboard-only user.

### I1 — 390 px

Open R's Royalty tab and the admin ledger at 390 px wide (DevTools → device toolbar). The rank, quota,
projection and history must stack, no figure is clipped, and the ledger's filters stay usable. **Fail** if a
number is cut off or a horizontal scroll hides a column.

### I2 — Keyboard only

From **Settings → Royalty bonus**, reach every field and both switches with `Tab`, change the Supervisor
quota, save with `Enter`, and read the banner with a screen reader if one is available. **Fail** if focus
disappears, or the banner is not announced.

### I3 — The two maintenance commands

```bash
php bin/royalty_month_close.php --doctor
php bin/wallet_reconcile.php
```

**You should see** the doctor's checks all **ok** (the ledger baseline, the switches, the period pipeline,
the wallet column) and the reconcile's Royalty section reading **2 periods paid · 5 paid awards ·
₱1,305.00 · 0 pending · OK**. A warning about the **paused** payment switch is expected only if you left it
off; leave both switches on when you finish.

---

## 12. Clean-up and restore

Do this **after** the results sheet is complete. The point is to leave the copy explainable, not pristine —
the forced dates cannot be undone from inside the app.

| What | Where | Restore to |
|---|---|---|
| Royalty ladder | Settings → Royalty bonus | The S2 values (a fresh copy: **10/10/10/10**, **₱500k/₱1M/₱5M**, **3/5 · 5/10 · 10/15**) |
| Royalty switches | Royalty bonus | The S2 values (usually **ON / ON**) |
| Direct / Indirect | Commissions | The S2 values |
| Team / General Harvest | Their cards | The S2 values |
| Product / Package binary | Their cards | The S2 values |
| Repeat-purchase master, Active rule, depth, hold, release | Repeat-purchase bonus | The S2 values |
| Coffee's ladder | Products → Coffee | The S2 values |
| The shop switch | Settings → Shop | **OFF** — the value this run found and Phase 2 changed for S9 |
| Coffee's listing status | Products → Coffee | **Inactive** — the value this run found and Phase 2 changed for S9 |
| The nine members | Members | **Leave them.** They are the fixture for the next run |
| The three orders | Orders | **Leave them.** They are delivered test stock |
| Forced dates and baselines | Database | **Cannot be restored in the app.** Restore the S1 dump, or keep this copy as the Royalty fixture |

**What "keeping the copy" means.** If you keep it, write on the results sheet: the two months used, the
fact that `royalty_periods` holds two paid months, and that the nine members' join dates are the forced
ones. The next person to run this pack must start from a **fresh** dump or rebuild the seven-member
fixture with the Team Harvest pack, because D2 refuses a month that already has a header.

**Do not** delete members, cancel orders, reverse wallet credits by hand, or drop the ledger tables. Those
actions make the next run unverifiable and are not part of this test.

---

## 13. Results sheet

Copy this sheet into the run folder as `results.md` and fill it in as you go. `P` = Pass, `F` = Fail,
`B` = Blocked. One row per check; the evidence column holds the file name only.

**Run header**

| | |
|---|---|
| Build / phase | Phase 27 (`p27-sweep`) |
| Date and operator | 10 December 2026 · agent-served HTTP with the operator |
| Database and host | `ecowealth_sneat` @ localhost |
| M1 / M2 used | 2026-10 / 2026-11 |
| Backup file (S1) | `backups/ecowealth_sneat_backup_101220260437p.sql` |
| Browser and version | No browser: the served HTML was saved over HTTP |
| Copy kept or restored | Kept |

| Check | What it confirms | P/F/B | Evidence | Notes |
|---|---|:---:|---|---|
| A1 | The whole five-rank ladder on one card, no Leader quota | | | |
| A2 | One save = one receipt + one audit row, inputs = ladder | | | |
| A3 | Quota inversion and >100% rates refused, nothing saved | | | |
| A4 | Earning and payment switches are separate, hints differ | | | |
| B1 | Paid order's line, subtotal, free shipping, total agree | | | |
| B2 | Open month counts 3,000 and projects 0 with the shortfall | | | |
| B3 | No Royalty period, row or wallet before a close | | | |
| C1 | Coffee's base, four rates and 20% total | | | |
| C2 | Four pending awards on the order, none for the buyer | | | |
| C3 | Delivery + release credits 600 once; second run 0 | | | |
| C4 | Member statements and admin repeat ledger agree on 600 | | | |
| D1 | Close refuses current, future and pre-baseline months | | | |
| D2 | Force moves 1 order + 4 rows, no money | | | |
| D3 | Dry run reads 3/2/1/240 and writes nothing | | | |
| D4 | Close writes 3 rows, pays 2/240, header Paid | | | |
| D5 | Re-run says already final, no new rows | | | |
| E1 | M1 rows: 0/150/90; R skipped for quota; totals 240 | | | |
| E2 | Two wallet credits, each labelled with month and rank | | | |
| E3 | Two M2 orders, previews 600/420, release 810, wallets | | | |
| E4 | Open month projects 510/465/90 and says not paid yet | | | |
| E5 | Force M2: 2 orders, 6 rows; preview 3/3/0/1,065 | | | |
| E6 | Evaluate-only, pause, resume: 0 then 1,065, no double pay | | | |
| E7 | Statements and headers agree: 510/615/180, 240/1,065 | | | |
| F1 | 3 ranked (Supervisor+); 1/1/1/3/3 distribution | | | |
| F2 | R's panel: Director, 3 directs, M1 skip, M2 pay | | | |
| F3 | R's card: 510 paid, M1 explained, open month empty | | | |
| F4 | L's card: Leader, no quota, 0 of 1, 0 Royalty | | | |
| F5 | X's card: Member, no quota, no Royalty, wallet 0 | | | |
| G1 | Every filter's rows and totals; two closed months | | | |
| G2 | October ledger CSV = E1; export audited | | | |
| G3 | Report: 1,305 / 16.1% / 3 / 5 / 1 / 261 / 2 | | | |
| G4 | Report CSV 5 rows; member CSV scoped to its owner | | | |
| H1 | A post-close quota change moves no closed figure | | | |
| H2 | Royalty off keeps history and warns of a skipped month | | | |
| H3 | Payment pause changes no stored status or total | | | |

**Tally:** required **35** · passed **__** · failed **__** · blocked **__** · critical findings **__**

**Verdict.** Pass only if every required check is Pass and no Critical finding is open. A single
disagreement about a rank, a quota, a month state or an amount is a **Fail of the plan's integrity**, not a
cosmetic note.

---

## 14. If something doesn't match

Find your symptom, check the cause, then re-run the **single** check. Do not repair data to make a check
pass; a repaired row proves nothing.

| Symptom | Most likely cause | What to do |
|---|---|---|
| The close says the period **has not finished yet** | You used the current month | Use M1 or M2. The current month is never closable |
| The close says **before the Royalty ledger baseline** | The baseline is still the run month — D2 has not run, or ran for another month | Run D2 for the month you are closing. Check **Settings → Royalty** and the doctor |
| The close says `--period` is **not a calendar month** | A typo, or `2026-9` instead of `2026-09` | Use `YYYY-MM` with two digits |
| The dry run reads **awards 0** | The paid order is not in that month (the force failed), or the order is cancelled | Check the order's **Paid** date; re-run the D2/E5 dry run and read the order list |
| M1 pays the Director | The Director quota was not saved, or is still ₱500k | Re-read A1; fix the ladder; a closed month cannot be corrected — restore the dump and start again |
| M2's Director pays ₱300, not ₱510 | A's ₱2,100 order is missing or not counted | Check A's order is **Paid** in M2; check the group volume on R's card is ₱5,100.00 |
| M2's Manager pays ₱255, not ₱465 | A's own purchase is not counted as personal volume | Check **Personal ₱2,100.00** on A's card; if it reads 0, the order is not hers or not paid |
| The order card shows **no** unilevel rows | Master switch off, product ladder off, base 0, or the Active rule on | Re-read S5/S6/C1; check the action was **Verify payment**, not just proof submitted |
| The release says **0 candidates** | Not delivered, the hold is not 0, or the release switch is off | Check the order is **Delivered**, the hold reads **0**, the release switch is **ON** |
| The release paid the company account | The company account was excluded from the chain or given a paid flag | Mark **Critical**. The row must read **company account is not paid** |
| The repeat preview reads a different amount | Coffee's P.V. is not 0, or a level rate changed | Read C1; use the real base in your results sheet |
| The open month shows 0 after E4 | Expected after E5 forced M2 — the orders moved | Not a defect. Check the closed months, not the open one |
| The member card shows a quota for a Leader | The card is reading the wrong rank row | **Fail** F4. A Leader has no quota and no projection |
| The report ratio is about 48% | The ratio divides by wallet credits, not paid sales | **Fail** G3. Expected **16.1%** |
| A member CSV contains other members | The export ignores the scope | **Critical**. **Fail** G4 and report it |
| A page says **419** or **Page expired** | The session expired while you were in the other window | Sign in again and re-open the URL. No data changed |
| `php` is not found | Laragon's PHP is not on the PATH | Use the full path, for example `C:/laragon/bin/php/php-8.3.16-Win32-vs16-x64/php.exe` |
| The tool refuses the **database** | `DB_NAME` does not contain `sneat`, `qa`, `test` or `local` | This is the guard working. Use the disposable copy |

---

## 15. Glossary

| Term | Meaning in this test |
|---|---|
| **Rank** | Member → Leader → Supervisor → Manager → Director. Derived from the sponsor tree on every read; not stored |
| **Group sales (GS)** | The paid shop volume of the member **and everyone below them** in the sponsor tree, for the closed month |
| **Personal volume (PS)** | The member's **own** paid shop volume in the month |
| **Quota** | The monthly group sales a paying rank must reach. All-or-nothing: one centavo short pays nothing |
| **Group rate** | The percentage of group sales a rank earns when the quota is met |
| **Personal rate** | The percentage of the member's own purchase a rank earns when the quota is met |
| **Own purchase** | A member's rate on their own purchase **when they are not a paying rank**. Only paid when the quota gate is met |
| **Award** | One member's Royalty for one closed month. One row per member per month |
| **Skipped** | An evaluated row that paid nothing: the quota was missed, or the stream was off |
| **Period / header** | One row per closed calendar month, with a status: **evaluated**, **paid** or **skipped** |
| **Evaluate** | Compute and write the awards and the header. Writes **no** wallet money |
| **Pay** | The only step that credits wallets, one movement per award |
| **Baseline** | `royalty_ledger_since`. The first month the plan may pay; earlier months are never paid |
| **Close** | Evaluate + pay a completed month. The current month is never closable |
| **Forced month** | A completed month this run re-dates its own orders into, so the real close can run today |
| **Product Unilevel** | The repeat-purchase bonus: a paid order line pays the buyer's sponsor chain, level by level, at the product's ladder |
| **Ladder** | The product's per-level rates (this run: 10 / 5 / 3 / 2 %) |
| **Base** | The amount a level's rate is applied to. Coffee: price ₱300.00 because its P.V. is 0 |
| **Hold** | Days after delivery before an award may be released (this run: 0) |
| **Release** | The job that moves a held award to **Credited** and credits the wallet, once |
| **Active rule** | The optional monthly purchase an upline must make to be paid. Off in this run |
| **Company account** | The admin account in every sponsor chain. Never paid; its row is **skipped** |

---

## Appendix A — the numbers in one place

**Orders:** 3 — X ₱3,000.00 (M1), X ₱3,000.00 (M2), A ₱2,100.00 (M2). Paid sales ₱8,100.00.

**Royalty:** 6 rows, 5 paid, 1 skipped.

| Month | Member | Rank | GS | PS | Quota | Rates | Award | Status |
|---|---|---|---:|---:|---:|---|---:|---|
| M1 | THC_D | Supervisor | 3,000 | 0 | 1,000 | 3 / 5 | 90 | Paid |
| M1 | THC_A | Manager | 3,000 | 0 | 3,000 | 5 / 10 | 150 | Paid |
| M1 | THC_R | Director | 3,000 | 0 | 5,000 | 10 / 15 | 0 | Skipped — quota |
| M2 | THC_D | Supervisor | 3,000 | 0 | 1,000 | 3 / 5 | 90 | Paid |
| M2 | THC_A | Manager | 5,100 | 2,100 | 3,000 | 5 / 10 | 465 | Paid |
| M2 | THC_R | Director | 5,100 | 0 | 5,000 | 10 / 15 | 510 | Paid |

M1 **₱240.00** · M2 **₱1,065.00** · both **₱1,305.00**.

**Product Unilevel:** 10 rows, 9 credited, 1 skipped.

| Order | L1 | L2 | L3 | L4 | Skipped |
|---|---:|---:|---:|---:|---:|
| 1 (X, 3,000) | RYC_L 300 | THC_D 150 | THC_A 90 | THC_R 60 | — |
| 2 (X, 3,000) | RYC_L 300 | THC_D 150 | THC_A 90 | THC_R 60 | — |
| 3 (A, 2,100) | THC_R 210 | admin 105 | — | — | admin: company account |

Credited **₱1,410.00**; skipped ₱105.00 (no wallet).

**Wallets:** R **5,640.00** (+840) · A **1,295.00** (+795) · D **480.00** (+480) · L **600.00** (+600) ·
B **500.00** · C **500.00** · E, F, X **0.00**. Added **₱2,715.00**.

**Report:** paid ₱1,305.00 · paid sales ₱8,100.00 · **16.1%** · recipients 3 · paid awards 5 · skipped 1 ·
avg ₱261.00 · 2 months · Director 510 / Manager 615 / Supervisor 180.

**Receipts:** M1 `awards: 3 written · 1 skipped` / `paid: 2 award(s) · ₱240.00`. M2 `awards: 3 written · 0
skipped` / `paid: 3 award(s) · ₱1,065.00`. Re-run `already final (Paid)`. Dry M1 `3 / 2 / 1 / 240.00`. Dry
M2 `3 / 3 / 0 / 1,065.00`.

---

## Appendix B — where each confirmation lives

Use this when you are unsure which screen should carry a fact. **●** = the primary place; **○** = it must
agree; — = not shown, by design.

| Fact | Settings | Admin ledger | Member card | Report | CSV | Wallet |
|---|---|:---:|:---:|:---:|:---:|:---:|
| The ladder and the quotas | ● | ○ | — | — | — | — |
| The rank and why | ○ | ○ | ● | ○ | ○ | — |
| The month's group and personal volume | — | ● | ● | ○ | ○ | — |
| Quota met / missed and the reason | — | ● | ● | — | ● | — |
| The award amount | — | ● | ● | ○ | ● | ○ |
| Paid vs pending vs skipped | — | ● | ● | ○ | ● | — |
| One award per month | ○ | ● | ● | — | ● | ○ |
| The wallet movement | — | ○ | — | — | — | ● |
| The product ladder and the base | Product | Order card | ○ | — | — | — |
| The held and released unilevel award | Repeat card | Repeat ledger | ○ | — | — | ● |
| The company account is never paid | — | Order card | — | — | — | — |

**The three screens that must always agree:** the admin ledger row, the member card's history row and the
report's total. If two agree and one differs, the odd one is the defect.

---

## Appendix C — the forced-month tool

**File:** `docs/qa/tools/royalty-forced-month.php`. **CLI only.** Run it from the repository root.

**Why it exists.** Royalty pays only for a completed month, and the close refuses the current month. To test
two months today, the fixture must *be* in two completed months. Changing the server clock would move every
date in the application and is forbidden; inserting a `royalty_periods` row by hand would skip the very code
under test. This tool does the smallest possible thing instead: it **re-dates this run's fixture** into the
month you name, then the **real** close runs on it.

**What it rewrites, in one transaction**

| Table | Column | New value |
|---|---|---|
| `users` | `created_at` | `<month>-01 09:00:00` for the listed members |
| `shop_orders` | `created_at`, `paid_at`, `updated_at` | `<month>-15 12:00:00` for their paid orders **of the current month** |
| `shop_order_events` | `created_at` | `<month>-15 08:00:00`, one second apart, in id order |
| `unilevel_awards` | `paid_at`, `created_at` | `<month>-15 12:00:00` for those orders |
| `settings` | `royalty_ledger_since` | `<month>-01 00:00:00`, so the first payable month is `<month>` |
| `settings` | `unilevel_ledger_since` | `<month>-01 00:00:00` |

**What it never does**

- It never writes a `royalty_periods` or `royalty_awards` row.
- It never credits a wallet, changes a price, a rate, a total, a status or a stock level.
- It never touches an order that is not **paid**, or a member that is not listed.
- It never moves a month that already has a header, and never the current or a future month.

**Guards and exit codes**

| Guard | Refusal | Exit |
|---|---|---|
| Not a CLI | `This tool runs from the CLI only.` | 2 |
| Missing `--month` or `--members` | The usage block | 2 |
| `--month` not `YYYY-MM` | `Refused: --month must be a calendar month written YYYY-MM.` | 1 |
| Month is current or future | `Refused: <month> is not a completed month (the current month is <now>).` | 1 |
| Database name lacks `sneat`/`qa`/`test`/`local` | `Refused: database "…" does not look like a disposable QA copy.` | 1 |
| Real run without `--confirm=FORCE` | `Refused: a real run needs --confirm=FORCE (try --dry-run first).` | 1 |
| A header already exists | `Refused: <month> already has a Royalty period (<status>). A closed month is never rewritten.` | 1 |
| Unknown username | `Refused: unknown member(s): …` | 1 |
| No paid order in the current month | `Refused: no paid order by the listed members in the current month — nothing to force.` | 1 |

**The two invocations** (replace the month and keep the nine names together)

```bash
php docs/qa/tools/royalty-forced-month.php --month=2026-10 \
  --members=THC_R,THC_A,THC_B,THC_C,THC_D,THC_E,THC_F,RYC_L,RYC_X --dry-run

php docs/qa/tools/royalty-forced-month.php --month=2026-10 \
  --members=THC_R,THC_A,THC_B,THC_C,THC_D,THC_E,THC_F,RYC_L,RYC_X --confirm=FORCE
```

**One known artefact.** The wallet **ledger movements** created by the release job and the closes keep the
real calendar date (the day you ran them); only the award rows carry the forced month. That is expected: the
money did move today. Do not "fix" the movement dates, and do not treat the difference as a defect.

**If you must undo it.** There is no undo. Restore the S1 dump. That is why S1 asks for a backup before the
first force.

---

## Appendix D — evidence and defect reports

**Folder**

```text
docs/qa/evidence/royalty-unilevel-confirmation/run-20261210/
  RYC-S1_dashboard.html
  RYC-A1_card.html
  …
  results.md
  defects.md
```

**Naming:** `RYC-<check>_<what>.html`, `RYC-<check>_<what>.csv`, `RYC-<check>_<what>.txt`. One file per
claim. `.html` holds a served page; open it in a browser to see what the page rendered. `.txt` holds a
served tool or cron reply. Record the URL, the signed-in user and the figure in the results sheet,
because a saved page does not carry them.

**Defect template** (one block per finding, in `defects.md`)

```text
ID:        RYC-<check>-<n>
Check:     E1
Severity:  Critical / Major / Minor
Screen:    /admin/commissions?ledger=royalty&period=2026-10
Expected:  Director award 0.00, status Not paid, reason group sales below quota
Actual:    Director award 300.00, status Paid
Build:     Phase 27, 10 Dec 2026
Steps:     1. … 2. … 3. …
Evidence:  RYC-E1_rows.html
Impact:    One sentence a support agent would say to a member.
```

**Before you file:** re-read the check's "You should see", confirm the month and the member, and confirm
you are on the copy you think. A defect filed against the wrong database costs a day.

---

## Appendix E — the nine-member fixture

**Where it comes from.** The seven `THC_*` members are the ones `team-harvest-confirmation.md` registered.
Their wallets at the end of that run are this run's opening balances. `RYC_L` and `RYC_X` are the only new
registrations.

**What each member proves**

| Member | Rank | Proves |
|---|---|---|
| `THC_R` | Director | The top rank, a quota miss in M1 and a quota pass in M2, 3 direct Leaders, a Manager below |
| `THC_A` | Manager | A Manager at exactly quota in M1, then over quota **and** buying herself in M2 |
| `THC_B` | Leader | A second direct Leader (only the direct count matters) |
| `THC_C` | Leader | A third direct Leader (shows the count is a threshold, not a cap) |
| `THC_D` | Supervisor | A Supervisor between a Manager and a Leader, paid in both months |
| `THC_E` | Member | A leaf under a Leader; never paid |
| `THC_F` | Member | A second leaf; never paid |
| `RYC_L` | Leader | One direct Member, so D becomes a Supervisor; earns unilevel only |
| `RYC_X` | Member | The buyer of both months; never paid for buying |

**Why the extra two are the minimum.** Without `RYC_L`, `THC_D` has no downline Leader and stays a Member;
without `RYC_X`, `RYC_L` has no direct member and stays a Member. Both are needed to lift the chain to
Supervisor, Manager and Director with a threshold of 1. A tenth member would not change a single rank.

**Why not rebuild from scratch.** The seven retained members already carry the package, the wallets and the
sponsor tree the Team Harvest run verified. Rebuilding them would add registration noise, and the two months
would then have to carry that noise too. Reusing them is what makes this run nine people instead of ten or
twelve.

**Leave them in place.** Do not delete, rename or re-sponsor them, and do not change their passwords. The
next confirmation run reuses the same nine.

---

*End of the pack. If a sentence above and a screen disagree, the screen wins — and the difference is the
defect.*
