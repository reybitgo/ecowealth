# Team Harvest — a beginner's confirmation QA

**What this document is.** A step-by-step browser test of the **Team Harvest bonus**, run on a clean,
deliberately tiny network that also pays **a deterministic set of awards** from each of the three streams
enabled with it — **Direct Referral, Indirect Referral and General Harvest**. It does not try to repeat
the 58 surgical checks in the Phase 20 pack or the 23 copy checks in the Phase 27 pack. It tests one
thing those packs assume: **that every Team Harvest screen properly confirms the plan** — to the member,
to the administrator, and to the person who has to explain a number to a member. The clean fixture is
there so that every number on those screens has one known cause.

**Who it is for.** Someone who has never used EcoWealth, has never read the code, and does not know what
a "ladder", a "queue" or a "baseline" is. Every check is done in a normal browser, through the same
screens an administrator and a member use.

**What "confirmation" means here.** The word is used in four senses, and every section tests at least
one of them:

| # | Kind of confirmation | The question it answers |
|---|---|---|
| 1 | **State confirmation** | Where does this member stand, and *why*? Is the reason on the screen, in plain words? |
| 2 | **Receipt confirmation** | After I press a button, does the screen say exactly what happened — and, when it refused, exactly what did *not* happen? |
| 3 | **Agreement confirmation** | Do the member card, the dashboard, the admin panel, the ledger, the report and the export all say the *same* thing? |
| 4 | **Rule confirmation** | Are the plan's irreversible rules stated where the reader acts: a level pays once ever, a position never moves, a pre-go-live level is never paid? |

**What you will do.** Reset a disposable copy to zero, apply the four-stream mix and a one-direct gate,
register a seven-member fixture in a fixed order, confirm the eleven awards it must produce, then follow
the root member and their position across every Team Harvest surface. You compare what you see with the
expected result and record **Pass**, **Fail** or **Blocked**.

**Time.** About **4 hours (240 minutes)** for the reset, fixture and required checks, plus **30–40
minutes** for the optional ones. The reset and the seven registrations are the slow part; most false
failures come from skipping them or from a copy that was not actually clean.

> **This pack was written from the Phase 27 source on 8 December 2026. The screens were not re-walked
> for this document.** Every sentence quoted below is the sentence the code renders on Phase 27. If your
> copy is a later phase, a wording may have changed: record the difference, do not "fix" it, and compare
> the meaning rather than the punctuation.

| | |
|---|---|
| **Application** | EcoWealth, Phase 27 — the Team Harvest copy pass, released at 27E (`APP_PHASE = 27`) |
| **Address** | `http://localhost/ecowealth/system/` |
| **Environment** | A **local development copy only** — never the live site |
| **Scope** | **Team Harvest**, plus a deterministic set of awards from **Direct Referral, Indirect Referral and General Harvest** in the same clean fixture. Their full plans, payouts and the queue's CLI jobs are out of scope |
| **Stream mix** | S4: **Direct Referral, Indirect Referral, General Harvest, Team Harvest ON**; **Product Unilevel, Royalty, Product Binary, Package Binary OFF** |
| **Fixture** | A clean reset, then **7 members**: `THC_R` + 3 paid directs + 3 paid leaves; **4 queued**; **11 paid awards** (R ₱4,800, A/B/C ₱500 each) |
| **Required checks** | **23** — A1–A5, B1–B4, C1–C3, D1–D4, E1–E3, F1–F2, G1–G2 |
| **Optional checks** | **4** — H1–H4 |
| **Evidence** | `docs/qa/evidence/team-harvest-confirmation/` (create the folder with §2, S1) |
| **Written** | 8 December 2026, against the Phase 27 build |

> ### Stop — read this before you click anything
>
> This walkthrough is **destructive and pays test money**. **S1 resets the database** — it deletes every
> member, order, wallet, code, commission and Harvest row, with no undo. **S4** changes the global
> compensation settings and, on an unarmed board, enabling **General Harvest** launches the shared queue
> (seed → arm), which is irreversible. **S5** registers seven members, and the four enabled streams pay
> **₱6,300 of test commission** by design.
>
> - **Back up the database or confirm it is disposable before S1.** The reset is global, not a per-member
>   clean-up.
> - Run it **only** on the local development copy, or on a copy you are allowed to throw away.
> - **Never** run it on the live site, with a real customer's account, or with real money.
> - Take a screenshot of the reset report and write down every setting **before** you touch it (§2, S3).
>   Restore the settings in §11; reset the copy again if it is disposable.
> - **Do not press S4's General Harvest switch without the owner's approval.** On an unarmed board it
>   seeds and arms the shared queue; switching it off afterwards does not undo that.
> - Do **not** delete a member by hand, cancel an order, credit a wallet by hand, or run a seed, arm or
>   catch-up job. The reset, S4 and the seven code registrations are the only writes in this test.
> - Background release jobs may still credit awards earned before the run (repeat-purchase, binary,
>   royalty). S4 turns those streams off; if a pre-run award still releases, it is not Team Harvest
>   evidence, and it makes the fixture dirty — record it.
> - **Do not use the database.** This test needs only a browser. If you have a terminal open, close it.
> - If you are not sure which copy you are looking at, **stop and ask the system owner**.

---

## The five promises this test confirms

Team Harvest is simple to state and easy to misread. The whole compensation plan rests on these five
promises. The test is organised around confirming each one **where a user actually meets it**.

| Promise | In one sentence | Where it must be confirmed | Checks |
|---|---|---|---|
| **1. The ladder** | Ten levels of a private 3×10 matrix; level `L` fills with `3^L` teammates and completes at `(3^(L+1) − 3) / 2`; each pays its fixed amount **once**. | Settings card, generated ladder, member matrix, admin level card | A1, A2, D1, E3 |
| **2. The gate** | A member enters the queue only as an **active buyer with the configured number of direct active buyers** (3 by default; **this run sets it to 1**); a registration or a repeat purchase does not qualify anyone. | Member progress card, dashboard, FAQ, admin member panel, queue card | A2, B1–B4, C1 |
| **3. The position** | A position is assigned once, never renumbered, and only members who qualify **after** you count as teammates. | Queue card, member statement, dashboard, genealogy | C2, C3, D4 |
| **4. The payment** | A level pays only when its block is **completely full**; a paid amount is fixed at payment; a level complete before go-live is recorded and **never paid**. | Member matrix, level rows, ledger tiles, wallet receipt | D2, D4, E1–E3 |
| **5. The proof** | Every screen that reports money agrees with the ledger, the report and the export; the export contains only the signed-in member's rows. | Admin ledger, reports, both CSVs | E3, F1, F2 |

**The one-line acceptance rule:** every required check passes, **and** no screen ever claims a member is
paid, positioned or qualified when another screen says otherwise. A single disagreement about a
position, a level state or an amount is a **Fail of the whole plan's integrity**, not a cosmetic note.

---

## Route map

| Part | Checks | What it confirms | Time |
|---|---|---|---|
| **Setup** | S1–S8 | You reset to zero, record the plan, apply the four-stream mix and one-direct gate, build the seven-member fixture, verify its 11 awards, and know the queue state | 70–90 min |
| **A — The plan confirms itself** | A1–A5 | An operator can read the ladder, sees the gate and depth, cannot save an impossible ladder, and gets a receipt that says exactly what changed | 25–30 min |
| **B — The gate confirms why** | B1–B4 | A member who is not qualified is told the real reason (a paid package, not a signup) on every surface | 15–20 min |
| **C — The position confirms order** | C1–C3 | The queue explains itself, positions are fixed and unique, and one position reads the same on five screens | 15–20 min |
| **D — The matrix confirms progress** | D1–D4 | All ten levels, the real arithmetic, an honest state per level, and the plan's five rule sentences — with no promise of a date | 25–30 min |
| **E — The money confirms the ledger** | E1–E3 | Paid and recorded are separated; a paid row traces to one wallet movement; each level has one row and one amount | 15–20 min |
| **F — The proof confirms the screen** | F1–F2 | The report and the two exports agree with the screens, and the member file contains only that member | 15–20 min |
| **G — Integrity under change** | G1–G2 | Saving the ladder moves no position and no money; switching the stream off pauses without forfeiting | 15–20 min |
| **H — Optional** | H1–H4 | The irreversible seed asks for a typed confirmation; depth, mobile and assistive-technology confirmations | 30–40 min |

**Contents.** [§1 Before you start](#1-before-you-start) · [§2 Setup gates](#2-setup-gates-s1s8) ·
[§3 A — The plan](#3-a--the-plan-confirms-itself-a1a5) · [§4 B — The gate](#4-b--the-gate-confirms-why-b1b4) ·
[§5 C — The position](#5-c--the-position-confirms-order-c1c3) · [§6 D — The matrix](#6-d--the-matrix-confirms-progress-d1d4) ·
[§7 E — The money](#7-e--the-money-confirms-the-ledger-e1e3) · [§8 F — The proof](#8-f--the-proof-confirms-the-screen-f1f2) ·
[§9 G — Integrity under change](#9-g--integrity-under-change-g1g2) · [§10 H — Optional](#10-h--optional-h1h4) ·
[§11 Clean-up](#11-clean-up-and-restore) · [§12 Results sheet](#12-results-sheet) ·
[§13 Troubleshooting](#13-if-something-doesnt-match) · [§14 Glossary](#14-glossary) ·
[Appendix A](#appendix-a--the-numbers-in-one-place) · [Appendix B](#appendix-b--where-each-confirmation-lives) ·
[Appendix C](#appendix-c--the-10-minute-smoke-eight-confirmations) · [Appendix D](#appendix-d--evidence-and-defect-reports) · [Appendix E](#appendix-e--the-seven-member-fixture)

### What this test does not cover

- The full General Harvest plan above level 1. The fixture completes exactly one General level at N=4;
  the higher bands, a baseline with history and the catch-up job are out of scope.
- The full Direct and Indirect ladders above level 2. The fixture pays exactly one direct level per
  activation and one indirect level 2; the rest of the package ladder is out of scope.
- Royalty, unilevel repeat-purchase, product/package binary, payouts.
- A real customer's money. The fixture pays test commission from code registrations on a disposable
  copy; this is not a payout or withdrawal test.
- The seed, rebuild and catch-up commands as a job: §10 H1 tests only the **web confirmation**, and only
  on a disposable copy.
- 390 px layout as a gate (it is optional, H3), dark mode, translations, performance.

The engine's own tests prove the payout maths; this document proves that the plan is *confirmed to the
person reading the screen* on a network whose every credit is expected.

---

## 1. Before you start

### 1.1 Your checklist

Tick every line before you begin. If a line is false, fix it first; otherwise a later check will fail
for a reason that has nothing to do with Team Harvest.

- [x] The application is running at `http://localhost/ecowealth/system/` (Laragon → **Start All** if it
      does not load).
- [x] I can sign in as an administrator (and, if the General Harvest launch asks, as a superadmin).
- [x] I am on a **test copy**, not the live site.
- [x] I have confirmed the database is disposable, or I have a verified backup.
- [x] I have **200–260 minutes** for the reset, fixture and required checks.
- [x] I have a text editor (Notepad is fine) for the seven codes and the settings I record in S3.
- [x] I have the evidence folder `docs/qa/evidence/team-harvest-confirmation/` (S1 creates it).
- [x] I have read the warning block above, and I accept that S1 deletes this copy's business data.
- [x] I have no real customer data or real money on this copy.

> The development seed passwords are usually `Admin@123` for the administrator and `Demo@1234` for the
> demo members. If they have been changed on your copy, ask the owner. Nothing else in the walkthrough
> changes.

### 1.2 The seven people the fixture creates

S5 creates exactly seven members. Do not use anyone else on the copy, and do not add an eighth.

| Person | Why they exist | What they must show after S5 |
|---|---|---|
| `THC_R` | The primary member: the gate, the position, the matrix, the paid receipt | Queued **#1**; 3 teammates; Team level 1 **Paid ₱1,000**; wallet **₱4,800** |
| `THC_A` | Peer control: a queued member with one direct, no Team award | Queued **#2**; wallet **₱500**; no Team/General award |
| `THC_D` | Unqualified control: a paid package and no direct active buyer | **0 of 1** gate; **no** queue position; wallet **₱0** |
| `THC_B`, `THC_C` | The other two teammates who complete R's level 1 | Queued **#3/#4**; wallet **₱500** each |
| `THC_E`, `THC_F` | The leaves that qualify B and C | No position; wallet **₱0** |
| Administrator | Settings, ledger, queue, reports | The account you sign in with |

A, B, C are R's direct members; D, E, F are R's level 2 (A, B, C's direct members). The admin is the
company root and holds no package; every award addressed to it is **skipped**.

> **If any row is wrong after S5, the fixture is dirty.** Do not continue and mark later checks Pass;
> reset and rebuild (S1), or record the run as Blocked. A clean fixture is the whole point of the reset.

### 1.3 Browser windows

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

### 1.4 Find your state before you judge a screen

Team Harvest has four stream/queue states, and the same screen is *correct* in different ways in each.
Record yours in S5 and read the matching column below. This table is the single most useful thing in the
document.

| State | How you recognise it | What a member should be told | What an admin should be told |
|---|---|---|---|
| **Unseeded** | Settings strip says **Not seeded — no position has been assigned.** | *The Team Harvest bonus is being prepared. No position has been assigned yet…* | Member panel: *The queue is not seeded, so this member holds no position yet.* Queue card: **Not seeded** and the seed command |
| **Seeded, off** | Strip says **Seeded and switched off.** | *The Team Harvest bonus is not currently paying.* Position and progress are retained | Panel: *currently off… no new award is written* |
| **Seeded, on, nothing waiting** | Strip says **Seeded, switch on — nothing is waiting.** | No warning; the normal card | No warning; the normal panel |
| **Seeded, on, backlog** | Strip says **Seeded, switch on — levels are waiting to be evaluated.** | A completed level may read **Complete — payment pending** | The strip names the pending levels, the amount owed and the catch-up command |

**A warning is not automatically a failure.** A warning that matches the state above is a **Pass** for
state confirmation. A warning that claims the stream is paying while the strip says off — or silence
while the strip says a backlog exists — is a **Fail**.

### 1.5 What you may change, and what you must put back

This run makes **three kinds of writes**:

1. **S1 resets the database.** It deletes every member, order, wallet, code, commission, activation and
   Harvest row. It keeps the staff, the settings and, unless you uncheck it, the catalogue. It has no
   undo.
2. **S4 writes the settings.** It sets the four-stream mix, the one-direct gate, the reference ladder and
   the indirect depth. It may launch General Harvest (seed + arm), which cannot be undone.
3. **S5 registers seven members.** The seven code registrations pay **₱6,300** of test commission (11
   paid rows) and record **4 skipped** admin rows. That money is intentional and is not a defect.

After that, the required checks make **three Team Harvest settings writes** in sections A and G:

1. a refused over-ceiling ladder (nothing saves);
2. a refused enabled all-zero ladder (nothing saves);
3. a real +₱1.00 change to level 1, then a restore of the recorded value.

G2 switches the Team Harvest stream off and back on. **Everything else is a read.** Record the original
values in S3; §11 is the restore checklist. If you are not willing to reset or pay test commission, this
walkthrough is not suitable; use the read-only Phase 20/27 packs. If you are not willing to change the
Team Harvest values, do A1, A2, A5, B–F and skip A3, A4 and G — and say so in the results sheet. A skipped
integrity guard is weaker evidence, not a pass.

### 1.6 The seven-member fixture — the smallest clean network that pays all four streams

The reset in S1 leaves an empty network. S5 then builds **seven members, no more**. The shape is chosen
so that one code registration per member creates every paid award exactly once, and no other paid award
can appear. The only other rows are the four expected **skipped** admin rows.

```text
Sponsor tree (who introduced whom)
admin (staff, never paid)
└── THC_R
    ├── THC_A
    │   └── THC_D
    ├── THC_B
    │   └── THC_E
    └── THC_C
        └── THC_F
```

**Why this is the minimum with the gate at 1**

- `THC_R` needs **3 qualified teammates** for Team Harvest level 1. Those are A, B and C.
- With the gate at 1, each of A, B and C needs **one** paid direct member to qualify. Those are D, E and F.
- The same four qualified members (R, A, B, C) fill General Harvest positions **#1–#4**, which completes
  R's level 1 at `N = 4`.
- D, E and F are R's **level 2** in the sponsor tree, so the same three leaves pay R's indirect level 2.
- No eighth member is needed. The admin is staff, not a member; every award addressed to admin is
  **skipped** because the company account holds no package.
- The gate is a setting, not a plan amount: S4 sets **Direct members needed to qualify = 1** so seven
  members are enough. Team Harvest's level 1 still needs **3 teammates**; the gate and the matrix
  threshold are different numbers.

**The seven registrations, in this order**

| # | Username | Code | Sponsor | What this registration does |
|---|---|---|---|---|
| 1 | `THC_R` | `3KDB-PX7V-LYLC` | *blank* (→ admin) | R is active. No queue position yet: R needs A. |
| 2 | `THC_A` | `BTEA-KHE9-L5FT` | `THC_R` | R gets direct L1. R's paid directs = 1 → **R enters queue #1**. |
| 3 | `THC_B` | `V4GK-URT3-GNBB` | `THC_R` | R gets direct L1. B is not qualified yet; no new position. |
| 4 | `THC_C` | `QBHT-A2WT-DWFW` | `THC_R` | R gets direct L1. C is not qualified yet; no new position. |
| 5 | `THC_D` | `VYY5-BLW2-DT6E` | `THC_A` | A gets direct L1; R gets indirect L2. A is qualified → **queue #2**. |
| 6 | `THC_E` | `6SNZ-A8ZN-5KPJ` | `THC_B` | B gets direct L1; R gets indirect L2. B is qualified → **queue #3**. |
| 7 | `THC_F` | `9WES-7F9Z-8W3Y` | `THC_C` | C gets direct L1; R gets indirect L2. C is qualified → **queue #4**. R's Team L1 and General L1 pay now. |

- *Blank* sponsor for R means the company/admin.
- The seven codes come from S1's reset (Package A). A code is single-use and **activates the package
  immediately**; there is no activation-approval step.

**The eleven awards this fixture must produce**

| Trigger | Recipient | Stream | Level | Amount | Why it is paid |
|---|---|---|---:|---:|---|
| A registers | `THC_R` | Direct referral | 1 | ₱500 | A is R's direct |
| B registers | `THC_R` | Direct referral | 1 | ₱500 | B is R's direct |
| C registers | `THC_R` | Direct referral | 1 | ₱500 | C is R's direct |
| D registers | `THC_A` | Direct referral | 1 | ₱500 | D is A's direct |
| D registers | `THC_R` | Indirect referral | 2 | ₱100 | D is R's level 2 |
| E registers | `THC_B` | Direct referral | 1 | ₱500 | E is B's direct |
| E registers | `THC_R` | Indirect referral | 2 | ₱100 | E is R's level 2 |
| F registers | `THC_C` | Direct referral | 1 | ₱500 | F is C's direct |
| F registers | `THC_R` | Indirect referral | 2 | ₱100 | F is R's level 2 |
| F registers | `THC_R` | Team Harvest | 1 | ₱1,000 | A, B, C qualified after R; 3/3 teammates |
| F registers | `THC_R` | General Harvest | 1 | ₱2,000 | `N = 4` completes R's level-1 block |

**The totals that make the fixture clean**

| Figure | Expected | Where it shows |
|---|---:|---|
| `THC_R` wallet | **₱4,800.00** | 3 direct + 3 indirect + Team L1 + General L1 |
| `THC_A`, `THC_B`, `THC_C` wallets | **₱500.00 each** | One direct each (D, E, F) |
| `THC_D`, `THC_E`, `THC_F` wallets | **₱0.00** | Leaves earn nothing |
| All paid commission | **₱6,300.00** | 11 paid award rows |
| Skipped rows | **₱800.00** across 4 rows | admin: ₱500 + 3×₱100; the level-3 admin skip is beyond the depth of 2, so it is not written |
| Queue | **R #1, A #2, B #3, C #4** | D/E/F show `—` |
| R's Team matrix | Level 1 **Paid**, 3/3, ₱1,000; level 2 **In progress**, **0/9 slots** (3/12 cumulative) | `/earnings?ledger=team_harvest` |
| General board | **N₀ = 0**, settled **4**, 1 credited award (R L1 ₱2,000), 0 baseline | Settings → General Harvest card |

**The settings profile S4 applies**

| Setting | Value | Why |
|---|---|---|
| Direct referral bonus | ON | Package activation pays direct |
| Indirect referral (unilevel) | ON | The leaves pay R level 2 |
| **Unilevel depth (levels)** | **2** | R's grandchildren are level 2; no deeper award is possible |
| Repeat-purchase bonus enabled | OFF | No repeat-purchase noise |
| Enable the Royalty bonus / Pay Royalty awards | OFF / OFF | No royalty noise |
| Product binary enabled | OFF | No product-binary noise |
| Package binary enabled | OFF | No package-pair noise |
| Enable the General Harvest bonus | ON, depth 10 | Only level 1 can complete at N=4 |
| Enable the Team Harvest bonus | ON, depth 10 | Only level 1 can complete with 3 teammates |
| **Direct members needed to qualify** | **1** | Seven members instead of thirteen |
| Team Level 1 / General Level 1 | **₱1,000 / ₱2,000** | Reference amounts |
| Package A direct / indirect L2 | **₱500 / ₱100** | Seeded catalogue |

**Signal-to-noise contract.** On a clean run there are exactly **11 paid rows** and **4 skipped rows**.
If you see a twelfth paid row, an award to D, E or F, a royalty/binary/repeat-purchase row, or a second
Team or General award, **stop**: the fixture is dirty. Do not continue and mark later checks Pass. Reset
and rebuild (S1) rather than patching a row by hand.

> The rates above are the seeded values. S1's **catalogue reset** restores Package A; S4's **Load
> reference ladder** restores the Team ladder; set General Level 1 to **₱2,000**. If your copy keeps a
> custom catalogue or ladder, write the real values in S3 and update this table **before** S5; otherwise
> S5 will fail for a known reason.

### 1.7 How each check is laid out

| | |
|---|---|
| **Why it matters** | One sentence about what would go wrong for a member or the company if this screen were wrong. |
| **Where** | The menu path and the URL, so you can find it again. |
| **Evidence** | The screenshot name to save. |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

Then **Do this** gives the clicks and **You should see** gives the exact labels, amounts and sentences.
If everything in "You should see" is true, tick **Pass**. If the page works but something differs, tick
**Fail**. If you cannot run the check at all (no queued member, page down, earlier step impossible), tick
**Blocked** and write why.

Write the check ID (`A1`, `B3`, …) in every screenshot name and every defect report. It is the fastest
way for a developer to find the screen you mean.

### 1.8 Severity — what "critical" means here

Project the plan, not the pixels. Use these three labels in a defect report:

| Severity | Use it when | Examples |
|---|---|---|
| **Critical** | A number, a position, a level state or a payment disagrees between screens, or an action moves money/position when it must not | A paid total includes a Before go-live row; a save moves a position; the member and the ledger show different positions |
| **Major** | A confirmation is missing, ambiguous or misleading, and a member or operator could act on the wrong reading | The save has no receipt; a refusal says "saved"; an unqualified member sees an empty matrix instead of the gate |
| **Minor** | Wording, spacing, a duplicate word, an anchor that hides the banner | The banner appears above the fold after a save |

A **Critical** finding stops the run: capture it, do not try to repair the data, and tell the lead. A
**Major** finding lets you continue, but the affected checks are **Fail**, not "Pass with a note".

---

## 2. Setup gates (S1–S8)

These are not scored. They make the scored checks meaningful. Do them in order.

### S1 — Confirm the copy, reset it to zero, and make the evidence folder

> **This step deletes every member, order, wallet, code, commission, activation and Harvest row on the
> copy.** It is global and has no undo. Do it only after §1.1's backup/disposable check.

1. Sign in as the administrator.
2. Read the browser address bar. It must be `http://localhost/ecowealth/system/…`, never a public host.
3. Open **E-wallet monitor** and **Settings** once, and confirm the menu is the admin menu.
4. Create the evidence folder (replace the date with today's `yyyyMMdd`):

```bash
mkdir -p docs/qa/evidence/team-harvest-confirmation/run-20261208
```

5. Save a screenshot of the admin dashboard as `00-dashboard.png`.
6. Open the reset console: `http://localhost/ecowealth/system/reset.php`.
7. Read **Current state** and **What will be cleared / kept**. Save a screenshot as
   `THC-S1_before.png`. If the page is a 404 or asks for a database name, this is not a development
   copy: **stop**, S1 is Blocked.
8. Set the options exactly:

| Option | Set it to | Why |
|---|---|---|
| **Keep the existing catalogue** | **unchecked** | Re-seeds Package A's ₱500 direct and ₱100 level-2 amounts, so the expected table is true |
| **Generate registration codes** | **7** | One Package A code per fixture member |
| **Code package** | **Package A** | The fixture package |
| **Keep the audit log** | checked | History, not business data |
| **Keep uploaded files** | unchecked | Removes old proof images |
| **Seed the demo tree** | unchecked | No demo members; the fixture is the only network |

9. Type **RESET** in the confirmation box.
10. Tick **I have a backup, or this database is disposable**.
11. Click **Reset database**. Read the report **before** clicking Done.
12. Copy the **seven codes** into the table in §1.6 while they are on screen. Save a screenshot of the
    report and the code chips as `THC-S1_reset.png` and `THC-S1_codes.png`.

**You should see**

- The green reset banner and a verification list that includes **Member accounts 0**, **no orders or
  wallet rows**, **Catalogue 7 products / 2 packages / 18 levels / 10 contents**, **Registration codes
  7**, the General Harvest board **unarmed**, and the wallet/commission/transfer/payout reconciliations
  **clean**. The seven codes are the intentional exception to a zero business count.
- The report shows **no members** and **no orders**. Any member other than the two staff accounts is
  residual data: stop and reset again.
- The seven codes look like `ABCD-EFGH-JKLM` and each is for **Package A**. If the report shows fewer
  than seven codes, the reset itself is still clean; issue the missing Package A codes from **Commerce →
  Codes** and write them in §1.6.
- The reset **keeps the settings**. The General Harvest switch may still be on from a previous run, but
  the board is unarmed and the queue marker is empty. S4 handles that; S3 records it.
- If the reset signs you out, sign in again with the same password. The reset never changes staff
  passwords.

**You are ready when:** the address is local, the reset report is green and zeroed, the seven codes are
written down, and the folder exists. If the reset is unavailable, do **not** hand-delete rows; stop and
ask the owner for a disposable copy.

### S2 — Keep the plan's numbers in front of you

You will compare the settings card and the member matrix with these ten lines. You do not need to
memorise them; keep [Appendix A](#appendix-a--the-numbers-in-one-place) open or print it.

```text
Level   1    2     3     4      5      6       7        8         9          10
Slots   3    9     27    81     243    729     2,187    6,561     19,683     59,049
Need    3    12    39    120    363    1,092   3,279    9,840     29,523     88,572
Pays    ₱1,000  ₱2,000  ₱4,000  ₱6,000  ₱12,000  ₱50,000  ₱120,000  ₱200,000  ₱1,200,000  ₱3,500,000
Total   ₱5,095,000.00 for one member who gathers 88,572 qualified teammates
```

**You are ready when:** you can see the ten rows. Do not continue with a different ladder from memory;
if your copy's ladder is custom, compare the screen with the *stored* ladder you record in S3, and note
where it differs from the reference. **S4 lowers only the gate**, not the ladder: it loads the reference
amounts and keeps the depth at 10, so A1 and D1 still see the full 3×10 matrix.

### S3 — Record the settings and board state

1. Open **Settings** (`/admin/settings`). Before changing anything, read every bonus-stream card and
   write down the current switch values. Each card has its **own** form and **Save settings** button;
   one save never covers another card.

| Stream | Settings card | Switch label | Value now |
|---|---|---|---|
| **Direct Referral** | Commissions | **Direct referral bonus** | **On** |
| **Indirect Referral** | Commissions | **Indirect referral (unilevel)** | **On** |
| **Product Unilevel** | Repeat-purchase bonus | **Repeat-purchase bonus enabled** | **Off** |
| **Royalty** | Royalty bonus | **Enable the Royalty bonus** | **Off** |
| **Royalty payment** | Royalty bonus | **Pay Royalty awards** | **Off** |
| **Product Binary** | Product binary | **Product binary enabled** | **Off** |
| **Package Binary** | Package binary | **Package binary enabled** | **Off** |
| **General Harvest** | General Harvest bonus | **Enable the General Harvest bonus** | **On** |
| **Team Harvest** | Team Harvest bonus | **Enable the Team Harvest bonus** | **On** |

The eight stream rows are the mix. **Pay Royalty awards** is a payment control, not a ninth stream:
it can pay an award that was already evaluated, so S4 turns it off if it is on.

2. In the **Team Harvest bonus** card, also write down the two knobs and the ten amounts:

| Item | What to write | Your value |
|---|---|---|
| `team_harvest_qualify_directs` | **Direct members needed to qualify** (current value; S4 sets `1`) | **1** |
| `team_harvest_max_levels` | **Levels that pay** (current value; S4 keeps `10`) | **10** |
| The ten amounts | Level 1 … Level 10, exactly as the inputs show | **₱1,000.00, ₱2,000.00, ₱4,000.00, ₱6,000.00, ₱12,000.00, ₱50,000.00, ₱120,000.00, ₱200,000.00, ₱1,200,000.00, ₱3,500,000.00** |
| The full ladder total | The badge beside **full ladder · ceiling ₱25,000,000.00** | **₱5,095,000.00** |

3. In the **Commissions** card, write down **Unilevel depth (levels)** (current value; S4 sets `2`). In
   the **General Harvest bonus** card, write down **Levels that pay** and **Level 1** (current values).
4. Open **Catalogue → Packages → Package A** and write down **Direct referral** and **Indirect Level 2**.
   On a clean catalogue these are **₱500.00** and **₱100.00**.
5. In the **General Harvest bonus** card, read the board state: armed or unarmed, and whether the queue
   is seeded. **After S1's reset it must be unarmed and unseeded.** If it is armed, the reset did not
   complete; stop and reset again. This tells you whether S4's enable is a plain switch or a launch.

6. Screenshot each card's switch row as `THC-S3_<card>.png` (at least the Commissions, General Harvest
   and Team Harvest cards), and the whole Team Harvest card as `THC-S3_team_harvest.png`.

**You are ready when:** you can restore every switch, the gate, the depth, the indirect depth, the
General Level 1 and every Team Harvest value without guessing, and you know that S4 will launch General
Harvest at **N₀ = 0**.

### S4 — Apply the four-stream plan and the one-direct profile

This is the compensation-plan mix the rest of this run assumes. The request names **Product Unilevel**;
the application calls that card **Repeat-purchase bonus**. **Package Binary** is a separate card from
**Product Binary**. The target is:

| Stream (request name) | Settings card | Switch label | Target |
|---|---|---|---|
| **Direct Referral** | Commissions | **Direct referral bonus** | **ON** |
| **Indirect Referral** | Commissions | **Indirect referral (unilevel)** | **ON** |
| **Product Unilevel** | Repeat-purchase bonus | **Repeat-purchase bonus enabled** | **OFF** |
| **Royalty** | Royalty bonus | **Enable the Royalty bonus** | **OFF** |
| **Product Binary** | Product binary | **Product binary enabled** | **OFF** |
| **Package Binary** | Package binary | **Package binary enabled** | **OFF** |
| **General Harvest** | General Harvest bonus | **Enable the General Harvest bonus** | **ON** |
| **Team Harvest** | Team Harvest bonus | **Enable the Team Harvest bonus** | **ON** |

If a card named here is missing from your build, stop and record it: the mix cannot be applied, and S4
is **Blocked**.

This is about the eight **master stream switches**. The Active-rule, release, reversal and eligibility
switches are controls *inside* a stream, not streams; they stay as recorded unless the owner asks. The
profile's **Unilevel depth**, **Team gate**, **Team depth**, **General depth** and **General Level 1** are
the deliberate exceptions (see §1.6). **Pay Royalty awards** is also turned off because it can pay an
award the disabled Royalty stream already evaluated.

> **Read this before the General Harvest step.** On an **unarmed** board, turning **Enable the General
> Harvest bonus** on is not a plain switch: the save **seeds the shared queue, arms the board and then
> turns the stream on**, in one transaction. That is a launch; it cannot be undone (you can switch the
> stream off, but the baseline and positions stay). It requires the **superadmin** account. Do it only
> on the disposable copy, and only with the owner's approval. If you cannot or may not, mark S4
> **Blocked** and ask the owner to prepare the mix — do not run the seed or arm command by hand.

**Do this — one card at a time. Each save has its own receipt.**

1. **Commissions card.** Turn **Direct referral bonus** **on** and **Indirect referral (unilevel)**
   **on**. Set **Unilevel depth (levels)** to **2**. Leave **Require an active sponsor**, **Upline
   compression** and **Free standard registration** as recorded. Click **Save settings** and read the
   banner. The receipt should say **Commissions: 3 settings saved.** if all three changed, **1 setting
   saved.** if only the depth changed, or **No changes to save.** if all three were already set.
2. **Repeat-purchase bonus card.** Turn **Repeat-purchase bonus enabled** **off**. Leave the Active
   rule, reversal and release switches as recorded. The per-product ladders are untouched; the master
   switch is what turns the stream off. Save; read the banner. (If the release switch is on, awards
   earned earlier may still release in the background; they are repeat-purchase, not Team Harvest.) If
   the owner wants no background payouts at all, also turn **Release repeat-purchase bonuses** off and
   record it.
3. **Royalty bonus card.** Turn **Enable the Royalty bonus** **off**. If **Pay Royalty awards** is
   **on**, turn it **off** as well so a previously evaluated award cannot pay during the run. Save;
   read the banner.
4. **Product binary card.** Turn **Product binary enabled** **off**. Leave its release, reversal and
   Active switches as recorded. The per-product points toggles are untouched; the master switch is what
   turns the stream off. Save; read the banner. If the owner wants no background payouts at all, also
   turn **Release Product binary awards** off and record it.
5. **Package binary card.** Turn **Package binary enabled** **off**. Leave the package-requirement
   switch as recorded. The per-package binary switches are untouched; the master switch disables the
   stream. Save; read the banner.
6. **General Harvest bonus card.** Read the board state first.
   - If the switch is **on**, turn it **off** and Save. This pauses; it does not unarm or unseed. Read the
     receipt. (A reset can leave the old switch on with an unarmed board; the off→on pair is what makes
     the launch unambiguous.)
   - Set **Levels that pay** to **10**. Set **Level 1** to **₱2,000.00** (or click **Load reference
     ladder** if the card offers it, then confirm Level 1 is still **₱2,000.00**), and make sure **every
     level inside the depth has an amount above zero** — one zero level makes the launch refuse. The reset left the
     board **unarmed**, so the amounts are editable; if the card refuses, stop and mark S4 **Blocked**.
   - With the owner's approval, turn **Enable the General Harvest bonus** **on** and Save. On an unarmed
     board this is the launch: **seed → arm at N₀ = 0 → enable**, in one transaction. It requires the
     **superadmin** account.
   - Read the banner **and** the card's new board state: **armed**, **N₀ 0**, **settled 0**, **no
     baseline**. If the card still says unarmed, the launch was refused; S4 is **Blocked**.
7. **Team Harvest bonus card.** Turn **Enable the Team Harvest bonus** **on** if it is off. Set **Direct
   members needed to qualify** to **1** and **Levels that pay** to **10**. Click **Load reference ladder**
   (if present) to restore the ten amounts; if the button is not there, set **Level 1** to **₱1,000.00**
   (the other amounts do not affect this fixture). Save. This is a plain switch/settings save: it never
   seeds, arms or pays. Read the banner and the strip; with the queue seeded by General and no members
   yet, it should read **Seeded, switch on — nothing is waiting.**
   - Lowering the gate while the queue is empty needs no rebuild. If the queue is not empty, stop: S1 did
     not clean it.
8. **Verify the profile.** Return to each card and read the values. The four **ON** and four **OFF** must
   match the table; **Unilevel depth** = **2**; **Team gate** = **1**; **Team depth** = **10**; **General
   depth** = **10**; **Team Level 1** = **₱1,000.00**; **General Level 1** = **₱2,000.00**. Open
   **Catalogue → Packages → Package A** and confirm **Direct referral** **₱500.00**, **Indirect Level 2**
   **₱100.00**, and that Package A's **Indirect referral** switch is **on** (the amount alone is not
   enough). Screenshot each card and Package A as `THC-S4_<card>.png` and `THC-S4_package_a.png`.

Write the loaded Team ladder and General Level 1 in your notes as the **test ladder**. S3 holds the
pre-run values that §11 restores; A1, A3, A4 and D1 compare against the **test ladder**.

**You should see**

- A green receipt after each card that changed, for example **Commissions: 3 settings saved.**,
  **Repeat-purchase bonus: 1 setting saved.**, **Royalty bonus: 1 setting saved.**,
  **Product binary: 1 setting saved.**, **Package binary: 1 setting saved.**,
  **General Harvest bonus: … saved.**, **Team Harvest bonus: … saved.**
- A card that did not change replies **No changes to save.** — that is a pass, not a failure. A partial
  change replies with the number that actually changed; the number is not a score.
- Only the four named streams are on. The four disabled stream masters are off, and so is the
  disabled Royalty payment switch. The profile reads **Unilevel depth 2**, **Team gate 1**, **Team depth
  10**, **General depth 10**, **Team L1 ₱1,000**, **General L1 ₱2,000**.
- **No members exist yet**, so no award can be paid by these saves. If S4 launched General Harvest, the
  team queue is now seeded and the board armed at **N₀ = 0**; S5 records it.

**If the mix cannot be applied:** capture the card and the refusal, mark S4 **Blocked**, and do not
improvise. The rest of the run is still useful, but it is **not** on the requested four-stream
configuration.

### S5 — Build the seven-member fixture, verify its awards, and record the state

> The seven registrations are the only paid events in the required run. Follow §1.6's order exactly.
> A wrong sponsor or a skipped row makes the rest of the test meaningless; do not "fix" it by adding an
> eighth member.

1. Write the seven codes from S1 into the **Code** column of §1.6.
2. Open Window B (Incognito), **signed out**, at `/register`.
3. For each row 1–7 in §1.6, in order:
   - Choose **Registration code**, paste the row's code, press **Validate**, and confirm **Package A**.
   - Fill **Sponsor** exactly as the row says; leave it empty for `THC_R` (the company/admin).
   - Username, a unique email (`thc.r@example.test`, …), password `Demo@1234`, tick the terms, and press
     **Create account**.
   - Confirm the dashboard says the account is **Active** with **Package A**.
   - **Sign out** before the next row. Registration signs you in as the new member.
4. After row 7, sign in as admin and open **Members**. Expect exactly **7 members**; the **Harvest**
   column shows `THC_R #1`, `THC_A #2`, `THC_B #3`, `THC_C #4`; `THC_D/E/F` show `—`.
5. Open the **Team Harvest queue** card: **4 positions**, badge **Seeded · `<date>`**. Open the Team
   Harvest settings card: strip **Seeded, switch on — nothing is waiting.** Open the General Harvest
   card: **armed**, **N₀ 0**, **settled 4**, **0 baseline**, **1 award**.
6. Verify the money. Open each member's **E-wallet**:
   - `THC_R` **₱4,800.00**; `THC_A`, `THC_B`, `THC_C` **₱500.00** each; `THC_D`, `THC_E`, `THC_F` **₱0.00**.
   - R's **E-wallet statement** shows **8 credits**: 3 direct, 3 indirect, 1 Team, 1 General.
7. Verify the admin ledgers:
   - **Package commission ledger** (`/admin/commissions`): **9 paid referral rows** — 6 direct × ₱500 =
     **₱3,000**, 3 indirect × ₱100 = **₱300**; total **₱3,300**. R has 6 of them (3 direct + 3 indirect);
     A/B/C have one each.
   - **Team Harvest** tab: **1 paid row**, R level 1, **₱1,000**.
   - **General Harvest** tab: **1 paid row**, R level 1, **₱2,000**.
   - **No** repeat-purchase, Royalty, Product binary or Package binary paid row. The package ledger may
     show **4 skipped rows** addressed to admin (₱800); they have **no wallet credit**.
8. Screenshot the member list, queue, Team strip, General card, R's wallet and the three ledgers:
   `THC-S5_members.png`, `THC-S5_queue.png`, `THC-S5_state.png`, `THC-S5_general.png`,
   `THC-S5_r_wallet.png`, `THC-S5_ledger_package.png`, `THC-S5_ledger_team.png`,
   `THC-S5_ledger_general.png`.
9. Record in the results sheet: queue **4 positions**, Team strip **seeded, on, nothing waiting**,
   General **armed at N₀ 0, settled 4**, paid awards **11**, skipped **4**.

**You should see** exactly the totals in §1.6. If any amount, row count, wallet, position or stream
differs, **stop**: S5 is **Blocked/Fail**, the fixture is dirty, and the later Team Harvest checks cannot
be trusted. Capture the difference and reset (S1) rather than adding a member or editing a row.

**If a registration is refused:** fix the field (usually a wrong sponsor) and try again. A refused
registration usually does not consume the code; if the code now reads **Used**, issue one replacement
Package A code from **Commerce → Codes** and write it in the table. Do not skip the row.
**If a member was created with the wrong sponsor:** there is no tree edit; reset and rebuild from S1.
Do not add an eighth member to compensate.

**You are ready when:** 7 members, 4 queued, 11 paid awards, 4 skipped rows, R ₱4,800, A/B/C ₱500, D/E/F
₱0, and the Team/General states above. Only then continue.

### S6 — Choose the fixture members

1. In Window A, open **Members** (`/admin/members`).
2. The primary is **`THC_R`**: queued **#1**, 3 teammates, Team level 1 paid. Every check uses R unless it
   names someone else.
3. The peer control is **`THC_A`**: queued **#2**, one direct, no Team award.
4. The unqualified control is **`THC_D`**: package **A**, **0 of 1** directs, **no** queue position.
5. Open each of the three admin member pages once, so the browser has their ids.

**You are ready when:** all three exist with the rows above. If any is missing or different, **S5
failed**; do not continue as if the fixture were clean. Mark the affected checks Blocked and record why.

### S7 — Open the member's window

1. In Window B, sign in as **`THC_R`** (`Demo@1234`).
2. Open **Earnings** and click the **Team Harvest** pill (or open `/earnings?ledger=team_harvest`).
3. Confirm the heading **Your Team Harvest bonus** is visible and the badge reads **Harvest position #1**.

**You are ready when:** Window A is admin and Window B is the member, both on the Team Harvest surface.
If the member sees the admin menu, you are in the wrong window; sign out and back in.

### S8 — Read the two safety rules aloud

- **A refusal is evidence.** If a page says "Nothing was changed", confirm it by reloading and reading
  the stored value. Do not press the same button again and assume.
- **A disagreement is the finding.** If the member says `#8` and the admin says `#9`, stop and capture
  both screens. Do not "correct" either.

---

## 3. A — The plan confirms itself (A1–A5)

This section proves that the settings card is a faithful, guarded **statement of the plan**. It is the
administrator's confirmation: what the company will pay, what it will refuse to save, and what the
receipt says afterwards.

> All five checks happen on `/admin/settings#settings-commissions-team-harvest` in Window A. Read the
> whole card once before changing anything.

### A1 — The ladder is the published plan, line for line

| | |
|---|---|
| **Why it matters** | If the card's arithmetic is wrong, every downstream screen can be internally consistent and still pay the wrong plan. This is the root confirmation. |
| **Where** | Admin → **Settings** → **Commissions** → **Team Harvest bonus** (`/admin/settings#settings-commissions-team-harvest`) |
| **Evidence** | `THC-A1_ladder.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Read the card heading and the paragraph under it.
2. Read the ten input rows, **Level 1** to **Level 10**. Under each input, read the helper line.
3. Scroll to the **Saved ladder** table and read all ten rows and the header.
4. Read the total badge and the sentence under it.

**You should see**

- Heading **Team Harvest bonus**, sub-line **A private 3×10 matrix per qualified member**, badge
  **Levels 1–10 · 3×10 matrix**.
- The intro says, in substance: every qualified member holds a private **3×10 matrix**; level 1 fills
  with **3** qualified teammates, level 2 with **9 more**, level 3 with **27 more**; **a level pays its
  amount once, when its block is full**; the bonus never depends on purchases, rank or the month.
- In the **Saved ladder** table, exactly **ten** rows, with these values (when the reference ladder is
  loaded):

| Level | Slots | Teammates needed | Stored amount | Cumulative | Depth |
|---:|---:|---:|---:|---:|---|
| 1 | 3 | 3 | ₱1,000.00 | ₱1,000.00 | Paid |
| 2 | 9 | 12 | ₱2,000.00 | ₱3,000.00 | Paid |
| 3 | 27 | 39 | ₱4,000.00 | ₱7,000.00 | Paid |
| 4 | 81 | 120 | ₱6,000.00 | ₱13,000.00 | Paid |
| 5 | 243 | 363 | ₱12,000.00 | ₱25,000.00 | Paid |
| 6 | 729 | 1,092 | ₱50,000.00 | ₱75,000.00 | Paid |
| 7 | 2,187 | 3,279 | ₱120,000.00 | ₱195,000.00 | Paid |
| 8 | 6,561 | 9,840 | ₱200,000.00 | ₱395,000.00 | Paid |
| 9 | 19,683 | 29,523 | ₱1,200,000.00 | ₱1,595,000.00 | Paid |
| 10 | 59,049 | 88,572 | ₱3,500,000.00 | ₱5,095,000.00 | Paid |

- Each input row carries a badge with its slot count (for example **3 slots**), the badge **Pays at this
  depth**, and a helper such as **Fills at 3 qualified teammates · cumulative after this level
  ₱1,000.00**.
- The total badge reads **₱5,095,000.00**, followed by **full ladder · ceiling ₱25,000,000.00**.
- The sentence reads **The full ladder pays ₱5,095,000.00 to one member who gathers 88,572 qualified
  teammates — this stream's per-member maximum.**
- The table footer says **A level pays once, ever. A level that was already complete at go-live is
  recorded Before go-live and is never paid.**
- Nothing on the card offers a monthly figure, a date, a rank, or a purchase requirement.

**If it fails:** do not save anything. Capture the table and the total in one screenshot and stop. A
wrong slot count, threshold or cumulative means the downstream matrix cannot be trusted.

### A2 — The two knobs confirm the gate and the payable depth

| | |
|---|---|
| **Why it matters** | These are the two numbers an operator can change that alter eligibility and payout depth. The labels and hints must say what the plan says: a **paid package** opens the gate, and a level above the depth still completes but does not pay. |
| **Where** | Same card, the switch and the two inputs above the ten amounts |
| **Evidence** | `THC-A2_knobs.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Read the switch, then the two inputs and the small hint under each.
2. Do **not** change them in this check.

**You should see**

- **Enable the Team Harvest bonus**, with a hint that off means **no award is written and no money
  moves**, and that **qualifications are still recorded, so nothing is lost while it is off**.
- **Direct members needed to qualify**, suffix **members**, expected value **1 in this run** (the seeded
  default is **3**). The hint says a member enters only when they and at least this many direct members
  **have paid for a package — a registered account does not count**, and **staff accounts never count**.
  It also says changing it never moves an existing position. S4 deliberately lowers it to 1 so the fixture
  needs seven members, not thirteen.
- **Levels that pay**, suffix **levels**, expected value **10**. The hint says the deepest level that may
  pay; levels above it **still complete** and are **marked not paid**; their amounts are kept, and
  raising the depth pays them at the next evaluation.
- Both inputs accept whole numbers **1–10** only (you can test the arrows, but do not save an invalid
  value).

**If it fails:** a label that says "direct members" without **paid** or a hint that calls the gate a
registration is a **Major** copy defect: it is the exact confusion Phase 27 existed to remove.

### A3 — Two impossible ladders are refused, and nothing is saved

| | |
|---|---|
| **Why it matters** | The ladder is the company's largest single liability. A slipped zero must be stopped by the card, not caught after a member is paid. Equally important is the receipt: a refusal must say what did **not** happen. |
| **Where** | Same card: the ten amount inputs, the **Clear ten amounts** / **Load reference ladder** toolbar, and **Save settings** |
| **Evidence** | `THC-A3_over_ceiling.png`, `THC-A3_all_zero.png`, `THC-A3_after_reload.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this — part 1, the typo guard**

1. Confirm the **Saved ladder** table still shows the **test ladder** S4 loaded (the reference values).
2. In **Level 1**, select the value and type `9999999.99`.
3. In **Level 2**, type `9999999.99`.
4. Read the total badge and the sentence; then click **Save settings**.
5. Read the red message inside the card. Do **not** retype anything yet.

**You should see**

- The live total under the inputs (or the red error's own figure) reads **₱25,091,999.98** — the exact
  sum of your two edits and the other eight stored amounts. The **red error is the authoritative
  confirmation**; with JavaScript off, the badge beside the inputs may keep showing the stored total
  until the page is reloaded, and that is not a failure by itself.
- The red error reads:
  **The ten amounts total ₱25,091,999.98 — the full ladder cannot exceed ₱25,000,000.00. Lower a level
  instead of saving this ladder.**
- **Nothing was saved.** The **Saved ladder** table still shows the original Level 1 `₱1,000.00` and
  Level 2 `₱2,000.00` (or the values you recorded).
- The page did **not** show a green "saved" banner.

**Do this — part 2, the all-zero guard**

1. Click **Clear ten amounts** in the ladder toolbar. The ten inputs become blank; the **Saved ladder**
   table must **not** change.
2. Turn **Enable the Team Harvest bonus** **on** (if it was off).
3. Click **Save settings**.
4. Read the error under the switch.

**You should see**

- An error on the switch: **Turn the switch off or give at least one level an amount above zero.**
- The **Saved ladder** table still shows the stored amounts; nothing was zeroed.
- Still no green banner.

**Do this — part 3, prove the store did not change**

1. Reload the page (`Ctrl` + `R`).
2. Read the **Saved ladder** table and the inputs.
3. Restore the inputs exactly to the **test ladder** S4 loaded, restore the switch to its state at the
   start of A3 (**on**), and click **Save settings** once to leave the card clean. Confirm the green
   receipt (A4 covers it).

**You should see**

- After the reload, the stored table is **identical** to the **test ladder**: the refused saves changed
  no row.
- After the restore save, the card matches the **test ladder** again.

**If it fails:** a green banner after a refusal, a changed stored amount, or a total that does not add
up is **Critical**. Stop, capture the card and the stored table, and do not try to "put it right" by
editing the database.

### A4 — A save confirms exactly what changed, and says so again when nothing did

| | |
|---|---|
| **Why it matters** | This is the administrator's receipt. If the receipt is vague, an operator cannot tell a save from a no-op; if a no-op claims success, the next person believes a change exists that does not. |
| **Where** | Same card → **Save settings** → the flash banner at the top of the page |
| **Evidence** | `THC-A4_saved.png`, `THC-A4_no_changes.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Confirm the card matches the **test ladder** S4 loaded and the stored table matches the inputs.
2. Change **Level 1** by exactly **+₱1.00** from its stored value (for example `1,000.00` → `1,001.00`).
3. Click **Save settings**.
4. Scroll to the top of the page and read the banner. It may be above the card you were returned to;
   note whether you can see it without scrolling.
5. Reload and read Level 1 and the total badge.
6. Press **Save settings** again **without changing anything**.
7. Read the banner again.
8. Restore Level 1 to its recorded value and save once more.

**You should see**

- After step 3, a **green** banner whose text is exactly:
  **Team Harvest bonus: the Team Harvest ladder saved.**
  (If the switch also changed, the count of settings is included, for example
  **Team Harvest bonus: 1 setting and the Team Harvest ladder saved.**)
- After the reload, Level 1 is the new value and the total badge has risen by exactly **₱1.00**.
- After step 6, a **blue/info** banner reading exactly **No changes to save.**
- After step 8, the green receipt again, and the reload shows the original value.
- The banner is dismissible with a close button; closing it does not undo the save.

**If it fails:** no receipt, a receipt naming the wrong section, a green receipt for a no-op, or a value
that does not persist is a **Major** (a missing receipt) or **Critical** (a save that claims one value and
stores another) finding. Capture the banner **and** the reloaded card in one screenshot.

> **UX note to record, not a fail:** the app redirects back to `#settings-commissions-team-harvest`, so
> the browser may land with the banner just above the viewport. If you had to scroll up to see it, record
> it as a **Minor** note under A4. The confirmation exists; the question is whether an operator sees it.

### A5 — The status strip tells the truth about whether the stream can pay

| | |
|---|---|
| **Why it matters** | The strip is the operator's first answer to "why is nobody being paid?". It must never say the stream is live when the queue is unseeded or the switch is off, and it must name the next action. |
| **Where** | Top of the **Team Harvest bonus** card |
| **Evidence** | `THC-A5_status.png`, plus the matching member/admin warning |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Read the coloured strip at the top of the card: its icon, title and body.
2. Match it to one row of §1.4 and write the state in S5 if you have not already.
3. Open the member's **Team Harvest** tab and the admin member panel, and compare their warning (or
   absence of one) with the strip.
4. Do **not** seed, enable or run a job just to see another state.

**You should see one of these, and no contradiction**

| Strip title | Strip body must say | Where else it must show |
|---|---|---|
| **Not seeded — no position has been assigned.** | The shared queue is seeded by the General Harvest launch (the installer on a fresh board, or the first enable); nothing can pay until the queue exists; the go-live card is the manual repair path. | Member: *being prepared… no position has been assigned yet… your account is unaffected.* Queue card: **Not seeded** + the seed command. |
| **Seeded and switched off.** | The number of positions recorded, the seeded date, and that positions are still recorded; turning the switch on starts paying. | Member: *not currently paying… position and progress are recorded.* Admin panel: *currently off… no new award is written.* |
| **Seeded, switch on — nothing is waiting.** | The number of positions recorded since the date, and that every completed level has been evaluated. | No warning on the member card; no warning on the admin panel. |
| **Seeded, switch on — levels are waiting to be evaluated.** | The number of levels complete since the baseline and **not paid yet**, the amount owed, and **`bin/team_harvest_catchup.php`** to settle the backlog. | A completed level may read **Complete — payment pending**; the ledger's **Open liability** is not paid. |

- The strip is a `role="status"` alert: it is not dismissible, and it does not animate away.
- No state says "paid" or "active" while the switch is off or the queue is unseeded.

**If it fails:** a green "switch on" strip while the member reads "not currently paying" is a
**Critical** state contradiction. Capture both screens and stop.

---

## 4. B — The gate confirms why (B1–B4)

This section is about the member who is **not** in the queue. The plan's most damaging confusion is the
belief that a signup, a purchase or a recruit "starts" the matrix. Every surface must answer the same
question in the same words: *you and the configured number of direct members must have a paid package.*
This run's gate is **1**.

> Use **`THC_D`** in Window B. It has a paid package and **0** direct active buyers, so it must read
> **0 of 1** and hold no position. If D is queued, S5 built the wrong tree; stop.

### B1 — The statement shows the gate, not an empty matrix

| | |
|---|---|
| **Why it matters** | An empty ten-level table reads like "you have earned nothing yet"; the gate sentence reads like "here is the one thing still missing". The first is discouraging and ambiguous; the second is the plan. |
| **Where** | Member → **Earnings** → **Team Harvest** (`/earnings?ledger=team_harvest`) |
| **Evidence** | `THC-B1_gate.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Sign in as the unqualified member in Window B.
2. Open **Earnings**, then the **Team Harvest** pill.
3. Read the card from the heading down, and look for a matrix table, a position badge, and an awards
   table.

**You should see**

- The heading **Your Team Harvest bonus** and the badge **Not qualified yet**.
- The exact sentence: **You are not qualified yet: X of 1 direct active buyers.** where **X** is **0**
  for `THC_D` (the number is the gate S4 set).
- The next sentence: **You qualify when you and 1 of your direct members have a paid package. When your
  first direct member's package is approved, you enter the queue and your matrix starts filling with
  members who qualify after you.**
- The gate bar: label **Direct members**, value **X / 1 paid**, and a progress bar whose accessible label
  is **Direct members with a paid package toward the Team Harvest gate**.
- **No** **Your Team matrix** table.
- **No** **Harvest position #…** badge.
- The five counters may still render with **Harvest position —**, **Next level —** and the hints
  **Not qualified yet** / **The matrix starts when you qualify**; that is a pass, because the values
  are dashes, not invented numbers.
- The footer: **The Team Harvest bonus depends only on who qualified, and when. Nothing on this card is
  a promise of a date: a level pays the moment its block is full.**

**If it fails:** an empty matrix, a position of `#0`, a `0%` progress card, or a gate sentence that says
"register" or "sign up" is a **Major** copy defect. Capture the card.

### B2 — The administrator's panel confirms the same gate, and explains its two numbers

| | |
|---|---|
| **Why it matters** | This is where an operator answers a member's question. If the panel counts a different population than the member card, the operator will give a different answer to the same question. |
| **Where** | Admin → **Members** → the unqualified member → the **Team Harvest** panel (`/admin/members/{id}`) |
| **Evidence** | `THC-B2_admin_gate.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. In Window A, open **Members**, search the unqualified member's username, and open their account.
2. Scroll to the **Team Harvest** panel and read the badge, the sentence and the two tiles.
3. Compare the paid count with B1's **X of 1**.

**You should see**

- The badge **Not qualified** and the line **No queue position, no matrix.**
- The sentence **Not qualified: X of 1 direct active buyers.** with the **same X** as the member card
  (**0** for `THC_D`).
- The sentence **They enter the queue when their first direct member's package is approved; from that
  instant their matrix fills with members who qualify after them.**
- The tile **Direct members** showing **N · X paid**, where **N** is all direct accounts and **X** is the
  paid ones. **N and X may legitimately differ**: an unpaid direct still counts as a direct, but not
  toward the gate. The panel must label both populations, not print one number twice.
- The tile **Queue position** showing **—**.
- No award table below (the table only renders for a queued member).

**If it fails:** a panel that says a different paid count, calls the gate a registration count, or shows
an empty award table for a member who has never qualified is a **Major** defect. Capture both cards in
one screenshot if possible.

### B3 — The dashboard repeats the same gate, and has no form

| | |
|---|---|
| **Why it matters** | The dashboard is the page a member opens every day. It must not argue with the earnings tab, and it must not offer a "claim" or "activate" button that does not exist in the plan. |
| **Where** | Member → **Dashboard** (`/dashboard`), the **Team Harvest** tile |
| **Evidence** | `THC-B3_dashboard_gate.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. In Window B, open **Dashboard**.
2. Find the card titled **Team Harvest**.
3. Compare its badge, sentence, progress and button with B1.

**You should see**

- The title **Team Harvest** and the badge **Not qualified yet** (or **Harvest position #N** if the
  member is queued; in that case B3 is testing the queued form, and you should still see the same
  position as C3).
- The same gate sentence as B1: **You are not qualified yet: X of 1 direct active buyers.** and the same
  **X / 1 paid** bar.
- The button reads **How the bonus works** for an unqualified member (or **View your matrix** for a
  queued member) and links to the Team Harvest statement. There is **no** claim, join, activate or
  purchase button.
- The footer **A private 3×10 matrix, paid level by level the moment a block is full. The Team Harvest
  bonus depends only on who qualified, and when.**
- If the stream is off, the same **not currently paying** warning as the statement.

**If the tile is absent:** it is deliberately hidden only when the stream is **off**, the member has no
position and no history. After S4 the Team Harvest stream is **on**, so an unqualified member must see
the tile; if it is absent, record **Fail**, not Blocked. (If you had to run B3 in the seeded-off state
created by G2, the hidden tile is by design; record **Blocked** and recheck after restoring the switch.)
**If the tile contradicts B1:** that is a **Critical** agreement defect.

### B4 — The FAQ confirms the package rule, and that buying more fills no slot

| | |
|---|---|
| **Why it matters** | New members read the FAQ before the card. Two questions decide whether they understand the plan: *how do I qualify?* and *does buying help?* |
| **Where** | Member → **Earnings** → **Team Harvest** → **Team Harvest questions** (below the statement) |
| **Evidence** | `THC-B4_faq.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Scroll below the statement to **Team Harvest questions**.
2. Read every answer, especially the first and third.

**You should see**

- **How do I qualify?** — **You and 1 of your direct members pay for a package — an account that has not
  paid does not count.** (The number follows the gate setting; this run uses 1.)
- **Who counts as my teammate?** — **A member below you, in any generation, who qualified after you.**
- **Does buying anything help?** — **Buying a package is what opens your gate. Repeat purchases do not
  fill a level.**
- The other answers (when am I paid, what happens above the depth, can an amount change) must not
  contradict the matrix or promise a date.
- The FAQ renders **once**, on the Team Harvest tab, not on the other earnings tabs.

**If it fails:** an answer that says *register*, *sign up*, *invite*, or *buy more to advance* is a
**Major** copy defect. It is the exact misreading the plan cannot afford.

---

## 5. C — The position confirms order (C1–C3)

The queue is the irreversible part of Team Harvest: `harvest_queue.id` is the member's position, it is
never renumbered, and every later award depends on it. This section confirms that the admin can see the
order and that one position reads the same everywhere.

> Use the **Team Harvest queue** card on `/admin/members`. The fixture is seeded with **4 positions**;
> use **`THC_R`** for C3. If the queue is empty or not seeded, S4/S5 failed and C1 is the empty-state
> check only.

### C1 — The queue card explains its state and names the next action

| | |
|---|---|
| **Why it matters** | An empty queue is not a bug; an unexplained empty queue is. An operator must know whether to seed, to wait for the first qualified member, or to read the table. |
| **Where** | Admin → **Members** → the **Team Harvest queue** card |
| **Evidence** | `THC-C1_queue_state.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. In Window A, open **Members**.
2. Find the **Team Harvest queue** card and read its badge, intro, body and footer.

**You should see exactly one of the three states**

| State | What you must see | The next action it must name |
|---|---|---|
| **Not seeded** | Badge **Not seeded**; warning **Not seeded. No position has been assigned, so the queue is empty and nothing can pay.** | Run **`bin/harvest_queue_seed.php`** to reconstruct positions, then enable the bonus in Settings |
| **Seeded, nobody queued** | Badge **Seeded · `<date>`**; info **Nobody holds the gate yet. The first member to reach 1 direct active buyer takes position #1.** | Wait for the first qualified member; no job needed |
| **Seeded, populated** | Badge **Seeded · `<date>`**; four tiles **Queued**, **Next position**, **Deepest team**, **Open liability · not yet paid**; a line with paid levels, recorded-before-go-live levels, and how many levels would be complete now | Read the table; the ledger link opens the awards |

- The card intro says: **A member enters the queue as an active buyer with 1 direct active buyer.**
  **Positions are fixed for ever; a member's team fills with qualified members who join after them.**
- The footer says **Read-only. A position is never renumbered; a level pays once, ever.**
- **Open liability** is labelled **not yet paid**; it is a number, not a warning.
- On this fixture the **Seeded, populated** row must read **Queued 4**, **Next position 5**, **Deepest
  team 3**, **Open liability ₱0.00**, with **1 paid level**, **0 Before go-live** and **1 level complete
  now**.
- No button on this card writes a position, an award or a wallet movement. The only button is **Open the
  ledger** (a link).

**If it fails:** a blank card with no explanation, an empty state that does not name the next action, or
an **Open liability** figure presented as paid money is a **Major** defect.

### C2 — Positions are unique, ordered and never renumbered

| | |
|---|---|
| **Why it matters** | If a position can change, every teammate count and every level below it is wrong. This is the integrity anchor of the whole stream. |
| **Where** | Same queue card; the **Harvest** column; the `?harvest=yes\|no` filter |
| **Evidence** | `THC-C2_positions.png`, `THC-C2_filter_yes.png`, `THC-C2_filter_no.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Read the **Position** column from top to bottom. Write the numbers down.
2. Compare the highest position with the **Next position** tile.
3. Reload the page and read the same rows again.
4. Open the member directory and compare the **Harvest** column with the queue table: a queued member
   shows **#N**, an unqualified member shows **—**.
5. Apply the harvest filter's **Yes** option (the label may read **Team Harvest** or **Harvest**) and
   **Filter**, then **No** (or open `/admin/members?harvest=yes` and `?harvest=no` directly). Compare
   the counts.

**You should see**

- Every row has a position **#1, #2, …** with **no duplicates**.
- The column is **strictly ascending**; there is no row where a later qualification has a smaller
  position.
- **Next position** is a number **no displayed member holds** and is greater than every displayed
  position — the next number the queue will assign. When the whole queue is on screen it equals the
  highest position plus one (for example **#5** after **#4** in this fixture). If the table is truncated, use the
  footer's total; do not expect the tile to equal the last visible row. If you see a gap in the middle,
  note it: positions are never renumbered, so a gap is not automatically a failure, but it must be
  explained by the lead.
- Reloading changes **no** position.
- The **Harvest** column agrees with the queue table row for row; the unqualified member shows **—**.
- **Team Harvest — Yes** shows only members with a position; **No** shows only those with `—`. In this
  fixture: **Yes = 4** (R, A, B, C), **No = 3** (D, E, F).
- The footer says **Showing the first N of M positions** when the table is truncated, and the numbers
  are consistent.

**If it fails:** a duplicate position, a position that changes on reload, a member with two positions, or
a queue row whose **Harvest** column disagrees is **Critical**. Capture the whole table and stop.

### C3 — One position, five screens, the same number

| | |
|---|---|
| **Why it matters** | The member, the admin and the genealogy must never disagree about where someone stands. This is the agreement confirmation that prevents "the system moved me" disputes. |
| **Where** | (1) `/admin/members` queue row; (2) `/admin/members/{id}` **Team Harvest** panel; (3) `/earnings?ledger=team_harvest`; (4) `/dashboard`; (5) `/genealogy` |
| **Evidence** | `THC-C3_position_queue.png`, `THC-C3_position_admin.png`, `THC-C3_position_member.png`, `THC-C3_position_dashboard.png`, `THC-C3_position_genealogy.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Use **`THC_R`** and write down **#1** from the queue table.
2. Open R's admin member page; read the badge **Position #1** and the sentence **Qualified `<date>` ·
   when their first direct member's package was approved**.
3. In Window B (the member), read the badge **Harvest position #N** on the earnings card, and the stat
   tile **Harvest position #N**.
4. Read the dashboard badge **Harvest position #N**.
5. Open **Genealogy**. Read the header badge **Harvest #N** (it may add **· node N** for General
   Harvest — the Harvest number is the one under test) and the **Harvest #N** on the member's own row in
   the team-by-level card.
6. Compare all five.

**You should see**

- All five read the **same N**.
- The member card's sentence and the admin panel's sentence both name a **package approval**, not a
  registration, and both use the **first** direct member for this gate-1 run.
- A member who is not queued reads **Not qualified yet** / **Not qualified** / **Harvest —**, never
  `#0`.
- The genealogy badge is absent (not `Harvest —`) for a member who has never qualified, while rows in
  the team card may show **Harvest —** for their unqualified recruits. Both are correct for their
  populations.

**If it fails:** any two numbers differ, or a queued member is shown as not qualified on any one screen,
that is **Critical**. Capture the two screens; do not reload one to "make it agree" before capturing.

---

## 6. D — The matrix confirms progress (D1–D4)

This is the member's own view of the plan, and the place where the compensation plan is either
understood or misread. The matrix shows **all ten levels**, including empty ones, because the amount on
an empty level is the offer.

> Use **`THC_R`** in Window B. The fixture guarantees one queued member with a paid level 1; if R is
> missing, S5 failed and D1–D4 are **Blocked**.

### D1 — All ten levels, with the plan's own arithmetic

| | |
|---|---|
| **Why it matters** | This is the member's proof that the ladder they were sold is the ladder the system holds. A missing level or a wrong threshold is a plan-integrity defect, not a display issue. |
| **Where** | `/earnings?ledger=team_harvest` → **Your Team matrix** |
| **Evidence** | `THC-D1_matrix.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Scroll to **Your Team matrix**.
2. Read the subtitle, the table header, all ten rows, and the badge in the card header.
3. Compare each row's **Teammates needed** and **Amount** with the **Saved ladder** table (the **test
   ladder** S4 loaded).

**You should see**

- The heading **Your Team matrix**, the subtitle **All ten levels, filled and empty. A level is
  all-or-nothing: an empty block still carries its amount, because the amount is the offer.**, and a
  badge with the teammate count.
- Columns: **Level**, **Slots**, **Teammates needed**, **Amount**, **State**, **Progress**.
- Exactly **ten** rows, **Level 1** to **Level 10**, with the slot totals **3, 9, 27, 81, 243, 729, 2,187,
  6,561, 19,683, 59,049** and the thresholds **3, 12, 39, 120, 363, 1,092, 3,279, 9,840, 29,523, 88,572**.
- The **Slots** column reads **filled of total** (for example **3 of 3** at level 1 and **0 of 9** at
  level 2 for `THC_R`), not just the total.
- The **Amount** column equals the saved ladder, including for an empty level. A zero amount reads
  **₱0.00**, not a blank.
- The **Progress** bar's percentage is `filled / slots`, rounded to one decimal; the accessible value is
  that rounded percentage.
- An empty level has its amount and its state, never a dash that hides the offer.

**If it fails:** nine or eleven rows, a threshold that differs from the saved ladder, a missing level, or
an amount that is blank on an empty block is **Critical**. Capture the whole table.

### D2 — Every level carries an honest state, in the member's language

| | |
|---|---|
| **Why it matters** | The state is what tells a member whether a level is waiting, paid, recorded-but-never-paid, or complete-but-not-paying. A wrong state is a wrong promise. |
| **Where** | Same matrix, the **State** column; compare with the admin panel's level table |
| **Evidence** | `THC-D2_states.png`, `THC-D2_admin_states.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Write down each of the ten rows' **State** badges.
2. For each row, compare **filled** with **slots**, and cross-check the member's level rows if they have
   awards.
3. Open the admin member panel and read the same ten levels' **State** badges.

**You should see only these member states, used according to the facts**

| Member state | It means | It is correct only when |
|---|---|---|
| **In progress** | The block is not full; nothing is due | `filled < slots` |
| **Paid** | The level was credited to the wallet | `filled = slots` **and** a paid award row exists for that level |
| **Before go-live** | Complete at the baseline; recorded, never paid | The level was complete at go-live; it is **not** in **Earned** and has no wallet link |
| **Complete — payment pending** | The block is full but the award has not been written (stream off or backlog) | `filled = slots`, no credited award yet |
| **Complete — not paying at this depth** | The block is full but the level is above **Levels that pay** | The level number is above the configured depth; the amount is kept |
| **Complete — no amount configured** | The block is full and the level's amount is zero | The saved amount is ₱0.00 |

- The admin uses its own vocabulary for the same facts — **Paid**, **Before go-live**, **Complete — not
  paid yet**, **Complete — beyond the configured depth**, **Complete — no amount configured** — and the
  two vocabularies must describe the **same state**, not disagree.
- **No** row reads **Paid** while `filled < slots`, and no row reads **In progress** while the block is
  full and an award is credited.
- A row above the depth may be **Complete — not paying at this depth** and still show its amount; that is
  the plan's "kept, not paid" rule.
- A **Before go-live** row never shows a peso amount in the **Earned** counter and never has a wallet
  link in the level rows.
- On this fixture R's rows are: **Level 1 Paid**; **Levels 2–10 In progress**; no **Before go-live**,
  no **Complete — payment pending**, no **Complete — not paying at this depth**, and no **Complete — no
  amount configured**. The admin table must describe the same facts.

**If it fails:** a paid row that is not full, a full row that says **In progress** when the stream is on
and the level is payable, or a **Before go-live** row counted as **Earned** is **Critical**. Capture both
the member and admin tables.

### D3 — The next level and the three counters agree with the matrix

| | |
|---|---|
| **Why it matters** | The next-level sentence is the member's daily answer to "how close am I?". A wrong "3 more needed" or a wrong amount turns the plan into a guess. |
| **Where** | `/earnings?ledger=team_harvest` → the progress card **Your Team Harvest bonus** |
| **Evidence** | `THC-D3_next_level.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Read the progress card's **Level N**, the **X of Y slots · P%** line, the bar, and the sentence under
   it.
2. Find Level N in the matrix and compare **X**, **Y**, the amount and the threshold.
3. Read the three counters **Teammates**, **Levels paid**, **Earned**.
4. Add up the **Amount** column of the **Paid** rows (or the member's level rows) and compare with
   **Earned**.
5. If the member has zero teammates, read the info box under the card.

**You should see**

- The label **Level N** for the **lowest level within the configured depth that is not complete** (even
  if its amount is zero), or **Every level that pays at this depth is complete** when there is none.
- **X of Y slots · P%** where **Y** is the level's slot total (3, 9, 27 …) and **P = X / Y × 100**, one
  decimal.
- The sentence: **R more qualified teammates needed. When your teammates reach T, level N completes and
  pays ₱A.** where **T** is the threshold for level N and **A** is its saved amount.
- **Teammates** equals the member's total teammates (not the filled count of one level).
- **Levels paid** equals the number of **Paid** badges in the matrix.
- **Earned** equals the sum of the **Paid** amounts only. **Before go-live** is excluded; if it is
  included, the member is being told they earned money they never received. Each **Paid** row's amount
  must equal the wallet movement it links to (E2); an award keeps the amount it was paid at, even after
  a ladder edit (G1).
- When every payable level is complete: **Every level that pays at this depth is complete** and **Your
  teammates keep counting, but no level beyond the configured depth pays.**
- When the member is queued with zero teammates: **You are position #N. Your first level needs 3
  qualified teammates; you have 0.**
- On this fixture R reads **Level 2**, **0 of 9 slots · 0.0%**, **9 more qualified teammates needed.
  When your teammates reach 12, level 2 completes and pays ₱2,000.**; the counters read **Teammates 3**,
  **Levels paid 1**, **Earned ₱1,000.00**.

**If it fails:** a wrong percentage (more than rounding), a threshold or amount that does not match the
matrix, or an **Earned** that includes **Before go-live** is **Critical**.

### D4 — The rules are stated once, where the member reads them, and no date is promised

| | |
|---|---|
| **Why it matters** | These five sentences are the plan's contract in plain language. If one is missing or softened, the member has been sold something the engine will not do. |
| **Where** | Same statement: the matrix card's body/footer and the page footer |
| **Evidence** | `THC-D4_rules.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Read the matrix card's intro and footer, the statement footer, and the FAQ once more.
2. Look for these five sentences (the first four are on the matrix card, the last is on the progress
   card). They must appear **once each**, not twice and not paraphrased into a weaker claim.
3. Search the page for promise words: `guarantee`, `guaranteed`, `passive`, `spillover`, `will be paid
   by`, `monthly payout`, `matrix scheme`. Use `Ctrl` + `F`.

**You should see**

- **A level pays its amount once, when its block is full — a partial block pays nothing.**
- **Only members who qualify after you count. Direct members who are not qualified do not count.**
- **The package is the entry gate. Once you qualify, no purchase — yours or your teammates' — fills a
  slot.**
- **The ten amounts can change while the bonus is running. A change affects levels not yet awarded; an
  award keeps the amount it was paid at.**
- **The Team Harvest bonus depends only on who qualified, and when. Nothing on this card is a promise of
  a date: a level pays the moment its block is full.**
- If the member has a pre-go-live level, the dated footnote:
  **The plan started paying on `<date>`. A level that was already complete then is recorded as Before
  go-live and is not paid.**
- **This clean launch has no Before go-live row.** That is correct: S4 armed at **N₀ = 0** and R's level 1
  completed after launch. Confirm the rule sentence is still present and that no row, counter or CSV calls
  a level Before go-live.
- None of the promise words above appears in the Team Harvest card or the FAQ. (The page's tab labels
  may name other streams; they are not part of this card.)
- No **future** payment date is offered. A past qualification date (for example **Qualified
  `<date>`**) is allowed; the rule is that no screen promises *when* a future level will pay.

**If it fails:** a missing rule sentence, a "guaranteed" or "passive" claim, or a concrete "you will be
paid by…" is a **Critical** copy/integrity defect. Capture the sentence and its location.

---

## 7. E — The money confirms the ledger (E1–E3)

This section follows the money from the admin ledger to the member statement and the wallet. The fixture
pays exactly **one Team Harvest level** to `THC_R` (₱1,000), so E2 has a real receipt. If S5 failed, E2 is
**Blocked**; do not invent an award.

> All three checks start at `/admin/commissions?ledger=team_harvest` in Window A.

### E1 — The six tiles separate paid, recorded and still-owed money

| | |
|---|---|
| **Why it matters** | This is the finance view. If **Before go-live** leaks into **Credited**, the company reports money it never paid; if **Open liability** is read as paid, it reports money it still owes as settled. |
| **Where** | Admin → **Commissions** → the **Team Harvest** tab (`/admin/commissions?ledger=team_harvest`) |
| **Evidence** | `THC-E1_tiles.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Open the ledger and read the heading, the six tiles and their hints.
2. Read the badges beside the heading (seeded / stream state).
3. Change one filter (for example the level) and read the tiles again.

**You should see**

- Heading **Team Harvest ledger** and the sentence **One row per level a member completed. Rows marked
  Before go-live were already complete when the plan started: they are recorded, not paid.**
- Six tiles: **Credited**, **This month**, **Awards**, **Recipients**, **Before go-live**, **Open
  liability**.
- **Credited** hint: **N paid levels in the wallets**; **Before go-live** hint: **N levels recorded,
  never paid**; **Open liability** hint: **N levels across M members — not yet paid**.
- With no awards: **Credited ₱0.00**, **This month ₱0.00**, **Awards 0**, **Recipients 0**, **Before
  go-live ₱0.00**, **Open liability ₱0.00** — and none of the zeros is styled as money earned.
- Filtering the rows **does not change the tiles**. The tiles are the whole ledger, not the current page
  or filter.
- **Open liability** is a number, never a warning or an error.
- On this fixture: **Credited ₱1,000.00**, **This month ₱1,000.00**, **Awards 1**, **Recipients 1**,
  **Before go-live ₱0.00**, **Open liability ₱0.00**. The one credit is R's Team level 1.

**If it fails:** a **Before go-live** amount inside **Credited**, a **Credited** total that does not
equal the sum of the paid rows you can see, or tiles that change with the filter is **Critical**.

### E2 — A paid level traces to one wallet movement, to the centavo

| | |
|---|---|
| **Why it matters** | This is the receipt the member will bring to a support conversation. The ledger row, the award and the wallet movement must be three views of one event. |
| **Where** | Same ledger → a **Paid** row's wallet button; the member's **E-wallet** |
| **Evidence** | `THC-E2_paid_row.png`, `THC-E2_wallet.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Find the **Paid** row for **`THC_R`, Level 1, ₱1,000.00** (not a **Before go-live** row). Write down
   the member, level and amount.
2. Click the wallet icon on the row.
3. Read the wallet movement's amount, reference label and note.
4. Open the member's **Earnings → Team Harvest** and find the same level row; compare the amount.
5. If there is **no Paid row**, read the empty state and mark E2 **Blocked — no paid Team Harvest level
   in this copy**; do not invent one.

**You should see**

- The wallet page shows a movement whose amount is **exactly** the award row's amount (same centavos),
  with the reference label **Team Harvest bonus** and a note of the form **Team Harvest level N bonus**.
- The movement is a **credit** into the **withdrawable** balance; the member's **E-wallet** total includes
  it. R's wallet also holds the fixture's direct, indirect and General credits (₱3,800 more); find the
  Team movement by its label, and do not count the others as Team Harvest.
- The member's level row shows the same **amount**, the same **Level N**, and a **Paid** badge with a
  wallet link (the same movement). This holds even if the ladder has been edited since the award: the
  row must show the **paid** amount, not the new configured amount.
- The member's **Earned** counter includes it exactly once.
- A **Before go-live** row has **no** wallet button and its amount reads **not paid**; it never opens a
  wallet page.

**If it fails:** amounts differ by even one centavo, the label says another stream, the same level opens
two movements, or a **Before go-live** row has a wallet link is **Critical**. Capture the row and the
wallet movement together.

### E3 — One row per level, one amount per row, and the level card explains every state

| | |
|---|---|
| **Why it matters** | "A level pays once, ever" is the promise that makes the plan affordable. The level distribution card is where an operator confirms it across all ten levels. |
| **Where** | Same ledger → **Level distribution** |
| **Evidence** | `THC-E3_level_card.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Read the **Level distribution** card above the rows.
2. Check all ten rows and the badge **Levels that pay: N**.
3. Pick one level with paid awards; apply the **Level** filter and compare the card's **Paid total** for
   that level with the sum of the filtered **Amount** column.
4. Read the footer.

**You should see**

- The heading **Level distribution** and the subtitle **The ladder's ten levels. A level pays once, when
  its block is full — 3, 12, 39 … 88,572 qualified teammates.**
- Exactly ten rows, with **Teammates needed**, **Block size**, **Amount**, **Paid awards**, **Paid
  total**, **Before go-live** and **State**.
- **State** is **Pays** (green), **Not paid** (grey, above the configured depth, with **above the
  configured depth of N**) or **No amount** (yellow, **a zero amount is a switch**).
- The **Paid awards** count and **Paid total** for the chosen level equal the filtered rows' count and
  amount sum.
- A level can have **Paid awards** and still be **Not paid** now if the depth was lowered after those
  awards — history is not rewritten; the row says so.
- The footer: **A level pays once, ever. A level that was already complete at go-live is recorded Before
  go-live and is never paid.**
- On this fixture: Level 1 shows **Paid awards 1**, **Paid total ₱1,000.00**, **State Pays**;
  Levels 2–10 show **Paid awards 0** and **State Pays** (all are within the depth of 10).

**If it fails:** the card shows fewer or more than ten levels, a threshold differs from the saved
ladder, a paid total does not equal its rows, or a level above the depth is silently hidden is
**Critical**. Capture the card and the filtered rows.

---

## 8. F — The proof confirms the screen (F1–F2)

The report and the CSV are what an owner takes to an accountant. They must be the same numbers as the
screens, and the member's file must contain only that member.

### F1 — The report block agrees with the ledger and the member statement

| | |
|---|---|
| **Why it matters** | A report that disagrees with the ledger creates two versions of the truth; an accountant will pick the wrong one. |
| **Where** | Admin → **Reports** (`/admin/reports`) → the **Team Harvest bonus** block |
| **Evidence** | `THC-F1_report.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Open **Reports** and find the **Team Harvest bonus** block.
2. Set the date window to cover the same period as the ledger rows you checked (or write the window
   down).
3. Compare **credited**, **awards**, **recipients**, **before go-live**, the queue figure and the
   ten-level ladder with E1/E3.
4. Read the **by month** breakdown.

**You should see**

- The block heading **Team Harvest bonus** and the same ten-level ladder, with the same amounts and
  thresholds.
- **Credited** equals the ledger's **Credited** when the windows match; if the report is a window and
  the ledger is all-time, the report is **less than or equal to** the ledger and the difference is
  explained by the window. Record the window — do not mark a window difference as a failure.
- **Before go-live** is its own figure and is **not** added to credited.
- **Recipients** counts members with at least one paid level in the window; it is not the number of
  award rows.
- The **by month** rows sum to the block's credited figure for the same window.
- The queue figure and the ladder are read-only; no button on this page writes an award.
- On this fixture, when the window covers the run: **credited ₱1,000.00**, **awards 1**, **recipients 1**,
  **before go-live ₱0.00**, queue **4**.

**If it fails:** a lifetime total presented as a window total, a **Before go-live** figure folded into
credited, or a level amount that differs from settings is **Critical** for the report. Capture the block
and the ledger tiles.

### F2 — The two CSVs match the screen, and the member's file is scoped to that member

| | |
|---|---|
| **Why it matters** | Exports leave the building. An admin CSV that silently drops rows, or a member CSV that includes someone else's level, is a data-leak and a reconciliation defect. |
| **Where** | Admin ledger → **Export**; member statement → the Team Harvest CSV link |
| **Evidence** | `THC-F2_admin.csv`, `THC-F2_member.csv`, `THC-F2_scoped.csv` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. In the admin ledger, click the export button. Save the file as `THC-F2_admin.csv`.
2. Read its header and row count. Compare the row count with the ledger's count badge (the **N rows**
   badge, not the 25 rows on the current page).
3. Sum the amount column and compare with **Credited** (paid rows only) and **Before go-live** (recorded
   rows only). The fixture's Team Harvest ledger has exactly **1 row**, so the admin CSV must contain
   **1 data row** (plus the header), and the member CSV for `THC_R` must contain the same **1 row**;
   `THC_D`'s member CSV must contain **0 data rows**.
4. In Window B, open `/earnings?ledger=team_harvest` and click the CSV link. Save it as
   `THC-F2_member.csv`.
5. Open the same URL with `&user_id=` set to **another** member's id, and download again as
   `THC-F2_scoped.csv`.

**You should see**

- The admin file is named **`team-harvest-ledger_YYYY-MM-DD.csv`** and contains every ledger row for the
  current filter, not just the visible page. Each row's member, level, amount and status match the
  screen. **Paid** rows name a wallet reference; **Before go-live** rows have none.
- The member file is named **`team-harvest-statement_YYYY-MM-DD.csv`** and contains **only** the
  signed-in member's rows.
- `THC-F2_scoped.csv` is **identical** to `THC-F2_member.csv`: the `&user_id=` parameter changes neither
  the rows nor the file. There is no other member's username, level or amount in either file.
- The member file's levels and amounts match the statement exactly, including the **Before go-live**
  label where it applies.
- No password, session token, admin note or internal id beyond the documented columns appears in either
  file.

**If it fails:** a member file that contains another member's row, an admin export that omits rows, a
total that does not reconcile, or a `user_id` that changes the file is **Critical**. Keep both files as
evidence; do not edit them.

---

## 9. G — Integrity under change (G1–G2)

The plan is only as good as its behaviour when an operator changes a setting. These two checks confirm
the two promises that survive every edit: **a position never moves**, and **off is a pause, not a
forfeit**.

### G1 — Saving the ladder moves no position and no money

| | |
|---|---|
| **Why it matters** | If a settings save can renumber a queue or rewrite an award, the plan's "never renumbered / pays once" promise is false. |
| **Where** | `/admin/settings#settings-commissions-team-harvest` → **Save settings**; `/admin/members` queue; the ledger tiles |
| **Evidence** | `THC-G1_before.png`, `THC-G1_after.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Record the queue table (positions, next position), the ledger's **Credited** and **Before go-live**
   totals, and **`THC_R`'s** **Earned** plus the amount on the **Paid** level 1 row.
2. Change **Level 1** by **+₱1.00** and click **Save settings**. Confirm the green receipt.
3. Reload the queue, the ledger and the member's Team Harvest tab.
4. Compare every position, the **Next position**, **Credited** and **Before go-live** with step 1.
5. Compare the member's **Earned** and the **Paid** row's amount with step 1.
6. Restore the amount and save; confirm the receipt again.

**You should see**

- Every position is **unchanged**, the **Next position** is unchanged, and no row appears or disappears.
- **Credited** and **Before go-live** are unchanged. **Open liability** may move only because the ladder
  price changed; that is the one expected effect, and it is not a payment.
- The member's **Earned** and every **Paid** row's amount are **unchanged**: a paid award keeps the amount
  it was paid at, not the new configured amount. If either moves, the snapshot rule is broken — record it
  as **Critical**.
- No new award, no new wallet movement, and no new award or queue row appears.
- The card's sentence still says **saving never moves a member's position**, and the settings save
  receipt names the ladder (A4).
- Restoring the amount changes only the ladder; positions stay put.

**If it fails:** any position moves, a new award or wallet movement appears, or a total changes is
**Critical**. This is the single most important integrity check in the document. Capture before/after.

### G2 — Off is a pause, not a forfeit

| | |
|---|---|
| **Why it matters** | The stream ships off and operators turn it off during a review. A member must be told "not paying now", not "you lost your position"; the queue must keep its order. |
| **Where** | Settings switch; member statement and dashboard; admin member panel; ledger badges; queue |
| **Evidence** | `THC-G2_off_member.png`, `THC-G2_off_admin.png`, `THC-G2_on_restored.png` |
| **Result** | ☑ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Record the switch's **current** state (after S4 it should be on) and the queued member's position.
   This check restores the state it found, not the pre-run value in S3.
2. Turn **Enable the Team Harvest bonus** **off** and click **Save settings**.
3. Read the member's statement, the dashboard tile, the admin member panel and the ledger badges.
4. Read the queue positions again.
5. Turn the switch back to its original state, save, and confirm the  receipt.

**You should see — while off**

- Member statement: **The Team Harvest bonus is not currently paying.** followed by **Your position and
  progress are recorded and will count when it is switched on.**
- Dashboard: the same warning; the position, counters and matrix are still shown.
- Admin panel: **The Team Harvest bonus is currently off. Positions and progress are still recorded; no
  new award is written until the stream is switched on.**
- Ledger: the header badges say the stream is off/not paying; **Open liability** remains a number; no
  "paid" claim is added.
- Every queue position and the **Next position** are unchanged.
- A completed level may read **Complete — payment pending**, not **Paid**, and the member's **Earned**
  does not rise.

**You should see — after restoring**

- The warning disappears from all three member/admin surfaces.
- The position and totals are unchanged.
- The settings strip reflects the restored state (seeded/on or seeded/off), and a second **Save settings**
  with no changes says **No changes to save.**

**If it fails:** a position is lost, the member is told their progress is void, or the stream claims to
be paying while off is **Critical**. Capture the member and admin warnings together.

---

## 10. H — Optional (H1–H4)

These are not required for the 23-check result. They deepen the confirmation where the risk is highest:
the irreversible seed, the depth rule, the phone layout and assistive technology.

### H1 — The irreversible seed asks for a typed confirmation, and says what it did

| | |
|---|---|
| **Why it matters** | Seeding fixes every position for ever. A one-click seed is a one-click catastrophe; the typed word is the last confirmation before an irreversible act. |
| **Where** | Admin → **Settings** → **Harvest go-live** (`/admin/settings#harvest-go-live`) |
| **Evidence** | `THC-H1_wrong_phrase.png`, `THC-H1_seeded.png`, `THC-H1_again.png` |
| **Result** | ☐ Pass ☐ Fail ☐ Blocked |

> **S4 launched this queue, so H1's success path is N/A.** If the card still offers a seed action, type
> `SEED` and press it once to see the idempotent refusal; if the action is hidden because the queue is
> already seeded, record H1 **N/A — S4 launched the queue; no seed action was reachable**. Do not unseed
> or reset just to make H1 runnable. The seed moves no money.

**Do this**

1. Open the **Harvest go-live** card and read the preview (the order, the baseline, what is excluded).
2. Type `SEEDX` in the confirmation field and press the seed button.
3. Read the message.
4. Type exactly `SEED` and press the seed button again.
5. Read the success message and the new status strip.
6. Press the seed action once more.

**You should see**

- On the wrong phrase: a red message **Type SEED into the confirmation field to seed the queue. Nothing
  was changed.** No queue row is written.
- On `SEED`: a green message of the form **Queue seeded: N position(s) added, M member(s) hold the gate;
  baseline `<timestamp>`. The stream switches were not touched — turn Team Harvest on in the Commissions
  card when ready.**
- The Team Harvest card's strip changes from **Not seeded** to **Seeded …**, and the queue card shows
  the reconstructed positions. No award is written and no money moves: **Credited** stays at its previous
  figure.
- Pressing again: a blue/info message **The Harvest queue is already seeded (baseline `<timestamp>`; N
  position(s)). Nothing was changed.** The positions are identical.

**If it fails:** a seed without the typed word, a success message that omits the position count or the
baseline, or a second press that changes the queue is **Critical**. Capture the message and the queue.

### H2 — A lowered depth marks levels not paid without turning paid history red

| | |
|---|---|
| **Why it matters** | "Levels above the depth complete but are not paid" is a subtle plan rule. Lowering the depth must not rewrite a level that already paid, and raising it must let the level pay at the next evaluation. |
| **Where** | Settings **Levels that pay**; member matrix; admin level card; ledger |
| **Evidence** | `THC-H2_depth.png` |
| **Result** | ☐ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Record the depth (expected 10) and a member with a complete level 2 (if any).
2. Set **Levels that pay** to `1` and save (record the receipt).
3. Read the member's matrix levels 2–10, the settings **Depth** column, and the ledger level card.
4. Raise the depth back to the recorded value and save.

**You should see**

- The settings **Saved ladder** marks levels 2–10 **Not paid**, keeps their amounts, and the hint still
  says raising the depth pays them at the next evaluation.
- A member's **complete but un-paid** levels above the depth read **Complete — not paying at this
  depth**; a level that was already paid keeps **Paid** (history is not rewritten), and a level that is
  not complete still reads **In progress** (the depth does not make an incomplete level complete).
- The ledger's level card shows **Not paid** with **above the configured depth of 1** and keeps any
  historical paid awards visible; it does not turn the row into an error.
- Restoring the depth returns the labels to **Paid** / **In progress** and writes no new award by
  itself.

**If it fails:** a level above the depth pays, a historical award disappears, or the ledger reports a
reconciliation failure merely because the depth was lowered is **Critical**. Capture the three surfaces.

### H3 — 390 px: the plan stays readable and the confirmations stay reachable

| | |
|---|---|
| **Why it matters** | A member checking their matrix on a phone must not lose the level table or the save button off the side of the screen. |
| **Where** | Member statement and admin settings at a 390 px viewport |
| **Evidence** | `THC-H3_member_390.png`, `THC-H3_settings_390.png` |
| **Result** | ☐ Pass ☐ Fail ☐ Blocked |

**Do this**

1. In the browser's device mode, set a **390 × 844** viewport.
2. Open the member's Team Harvest statement and the settings card.
3. Scroll sideways; try to reach the last column of each table and the **Save settings** button.

**You should see**

- The page itself does **not** scroll sideways; each wide table scrolls **inside its card**.
- The ten amount inputs stack one per row (not two cramped columns).
- The **Save settings** button is reachable without horizontal scrolling.
- The status strip, the gate sentence and the six tiles wrap rather than clip.
- No confirmation text is cut off at the right edge.

**If it fails:** the page is wider than the viewport, a column is unreachable, or the save button is off
screen is **Major** (Minor if only a label clips). Capture the viewport, not the full page.

### H4 — Keyboard and screen-reader confirmations

| | |
|---|---|
| **Why it matters** | A confirmation that only sighted mouse users receive is not a confirmation for everyone. |
| **Where** | Settings save button; member progress bars; status alerts; wallet links |
| **Evidence** | `THC-H4_a11y.txt` (notes) |
| **Result** | ☐ Pass ☐ Fail ☐ Blocked |

**Do this**

1. Tab through the settings card. Stop on the save button and read its accessible name (browser
   accessibility inspector, or a screen reader).
2. Tab through the member card and read the progress bars' names and values.
3. Read the warned alerts' roles.
4. Read the wallet link's accessible name.

**You should see**

- The save button's accessible name is **Save team harvest settings** (the visible label is **Save
  settings**).
- Each progress bar is a `progressbar` with `aria-valuenow` equal to the displayed percentage, `0`/`100`
  bounds and a name that says what it measures (gate or level slots).
- Warnings are `role="status"` and are not announced only by colour; the title carries the meaning.
- A wallet link is named **Open the wallet movement**, not "link" or an icon name.
- Focus is visible on every control.

**If it fails:** a control with no accessible name or a status conveyed only by colour is **Major**.
Record the control and the screen.

---

## 11. Clean-up and restore

Do this before you leave the copy, even if you stopped early.

1. **Team Harvest values.** Compare the card with S3, field by field: the switch, **Direct members needed
   to qualify**, **Levels that pay**, and all ten amounts. Restore any value you changed, click **Save
   settings** and read the receipt. If it says **No changes to save.**, you are already back.
2. **Stream mix and profile.** Restore every switch in the S3 table, plus **Unilevel depth (levels)**, the
   **General** depth and Level 1, and **Package A** if you changed it: **Direct referral bonus**,
   **Indirect referral (unilevel)**, **Repeat-purchase bonus enabled**, **Enable the Royalty bonus**,
   **Pay Royalty awards**, **Product binary enabled**, **Package binary enabled**, **Enable the General
   Harvest bonus**, **Enable the Team Harvest bonus**. Each card has its own Save; read each receipt.
3. **General Harvest.** If S4 launched (queue seeded / board armed), switching the stream off restores
   the switch but **not** the queue or the board. Write **“launched during S4”** in the results sheet and
   tell the lead; do not try to unarm or reseed.
4. Reload each card and confirm the switch matches S3. Reload the Team Harvest card and confirm the
   **Saved ladder** table matches S3 exactly.
5. **Depth.** If H2 ran, restore **Levels that pay** and save.
6. **Do not hand-delete** a member, an award, a queue row or a wallet movement. There is no per-row undo;
   the supported global clean-up is the reset in step 9.
7. **Screenshots.** Keep every file in `docs/qa/evidence/team-harvest-confirmation/run-YYYYMMDD/`.
8. **Tell the lead** that the copy held the seven-member fixture, that S4 launched General Harvest, and
   whether you reset it at step 9. A shared copy must not be reused as a clean baseline.
9. **Reset to zero** if the copy is disposable: **turn the General Harvest switch off and save** first
   (the reset unarms the board but keeps the switch, and an on switch with an unarmed board is a broken
   state), then open `/reset.php`, leave **Keep the existing catalogue** **checked**, set **Generate
   registration codes** to **0**, keep the audit log, leave demo off, type **RESET**, tick the
   acknowledgement, and run. Verify **members 0**, **codes 0**, **awards 0**, **queue 0**, and an unarmed
   General board. If S3's Team Harvest switch was **on**, turn it **off** after the reset and save; a
   clean copy should not be left with the stream on and no queue. This deletes the seven members and the
   11 awards; it does not erase the audit history of the launch. If the copy was armed before the run,
   the reset leaves it unarmed; do not re-arm it yourself. If the copy is shared, **do not reset it**:
   label it **THC fixture — do not use as a baseline** and tell the lead.

Your results are only trustworthy if you either reset the copy or clearly mark it dirty. Write the
restore time, the final switch/depth values and the reset result at the bottom of the results sheet.

---

## 12. Results sheet

Copy this table into your notes or fill it in the evidence folder as `results.md`. **Critical** marks a
check whose failure breaks the plan's integrity.

| ID | Check | Critical? | Result | Evidence file | Notes |
|---|---|:---:|---|---|---|
| A1 | The ladder matches the published plan | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-A1_ladder.png` | 10/10 rows exact. The pack's quoted Before go-live footer belongs to the E3 level card; the A1 card footer reads **A level pays once, when its block is full; saving never moves a member's position.** |
| A2 | The gate and depth knobs say paid package / not paid above depth | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-A2_knobs.png` | Switch, gate **1** (suffix **members**) and depth **10** (suffix **levels**) all exact; gate/paid-package and above-depth hints match; both inputs bounded 1–10. No writes. |
| A3 | Over-ceiling and all-zero ladders are refused; stored ladder unchanged | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-A3_over_ceiling.png`, `THC-A3_all_zero.png`, `THC-A3_after_reload.png` | Levels 1–2 at `9999999.99` gave the live total and red error **₱25,091,999.98** with no save; the enabled all-zero ladder was refused on the switch with the exact message. Both times the **Saved ladder** kept its stored amounts, the reload confirmed it, and the card was restored to the test ladder and saved clean. |
| A4 | Save receipt names the change; no-op says **No changes to save.** | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-A4_saved.png`, `THC-A4_no_changes.png` | Level 1 `1,000.00` → `1,001.00` saved with the exact green receipt **Team Harvest bonus: the Team Harvest ladder saved.**; the reload showed `1,001.00` and the total **₱5,095,001.00**, and a second +₱1.00 save showed `1,002.00` / **₱5,095,002.00** with the stored ladder matching. The no-op save replied **No changes to save.** in a blue banner. The banner was visible at the top without scrolling, dismissible with its close button, and closing it left the save intact. Restored Level 1 to **₱1,000.00** (total back to **₱5,095,000.00**). |
| A5 | The status strip matches the real stream/queue state | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-A5_status.png`, `THC-A5_member.png`, `THC-A5_admin_panel.png` | Strip: **Seeded, switch on — nothing is waiting.** — *4 positions recorded since 2026-12-08 19:53:54 and every completed level has been evaluated.* `role="status"`, no close button. `THC_R`'s Team Harvest tab had **no warning** and read **Harvest position #1**, 3 teammates, ₱1,000.00 earned; the admin panel showed the same with **no warning**, Position #1, 1 level paid ₱1,000.00 and Before go-live ₱0.00. No contradiction. |
| B1 | The unqualified statement shows the gate, not an empty matrix | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-B1_gate.png` | `THC_D`: badge **Not qualified yet**; exact sentence **You are not qualified yet: 0 of 1 direct active buyers.** and the qualify-when sentence; gate bar **Direct members 0 / 1 paid** with aria-label **Direct members with a paid package toward the Team Harvest gate**; no matrix table, no position badge; footer exact. |
| B2 | The admin panel shows the same gate and labels both populations | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-B2_admin_gate.png` | Badge **Not qualified**, **No queue position, no matrix.**, **Not qualified: 0 of 1 direct active buyers.**, tile **Direct members 0 · 0 paid**, **Queue position —**, no award table. Same 0 of 1 as B1. |
| B3 | The dashboard repeats the gate and has no claim button | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-B3_dashboard_gate.png` | Tile **Team Harvest**, badge **Not qualified yet**, same gate sentence **0 of 1**, and the bar now prints **Direct members 0 / 1 paid** with aria-label **Direct members with a paid package toward the Team Harvest gate** — the same label and accessible name as B1; button **How the bonus works** linking to `/earnings?ledger=team_harvest`, no claim/join/activate form, footer exact. The earlier unlabelled bar was closed during this run. |
| B4 | The FAQ says a paid package, and repeat purchases fill no slot | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-B4_faq.png` | **How do I qualify?** → *You and 1 of your direct members pay for a package — an account that has not paid does not count.*; **Who counts as my teammate?** → *A member below you, in any generation, who qualified after you.*; **Does buying anything help?** → *Buying a package is what opens your gate. Repeat purchases do not fill a level.* The other three answers agree with the matrix and promise no date; the FAQ is absent from the default earnings tab. |
| C1 | The queue card explains every state and names the next action | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-C1_queue_state.png` | Populated state: badge **Seeded · Dec 8, 2026 7:53 PM**, intro and footer exact, tiles **Queued 4**, **Next position #5**, **Deepest team 3 teammates**, **Open liability · not yet paid ₱0.00**, line **1 level paid (₱1,000.00) · 0 recorded before go-live (₱0.00 — never paid) · 0 levels across 0 members would be evaluated as complete now.**; the only action is **Open the ledger**. **Minor note:** the pack expects **1 level complete now**, but the line counts *open* (not yet paid) levels and the only completed level is already paid, so **0** is correct. The intro reads **1 direct active buyer** — singular at gate 1 — and keeps the plural for higher gates. |
| C2 | Positions are unique, ordered and unchanged on reload | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-C2_positions.png`, `THC-C2_filter_yes.png`, `THC-C2_filter_no.png` | Queue rows **#1 THC_R, #2 THC_A, #3 THC_B, #4 THC_C** — unique, strictly ascending, no gaps — with **Next position #5**; a reload returned the same four rows. The directory's **Harvest** column agrees row for row (#1–#4) and shows **—** for D/E/F; **In the Harvest** shows **Showing 1–4 of 4**, **Not qualified** shows **Showing 1–3 of 3**; footer **Showing the first 4 of 4 positions.** |
| C3 | One position reads the same on five screens | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-C3_position_queue.png`, `THC-C3_position_admin.png`, `THC-C3_position_member.png`, `THC-C3_position_dashboard.png`, `THC-C3_position_genealogy.png` | All five read **#1**: queue row **#1 @THC_R**; admin panel **Position #1** · **Qualified Dec 8, 2026 9:07 PM · when their first direct member's package was approved**; earnings stat tile **#1** plus badge **Harvest position #1** and the same approval sentence; dashboard badge **Harvest position #1**; genealogy header **Harvest #1**. **Minor note:** the Team-chain self row (**THC_R · you**) prints no Harvest chip — the header badge carries #1 — and the team-by-level rows read **Harvest —** for the unqualified D/E/F, so the pack's "own row" sub-item has no equivalent element; no number conflicts. |
| D1 | All ten levels and the plan's arithmetic are on the member's matrix | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-D1_matrix.png` | Heading, subtitle and **3 teammates** badge exact; columns Level / Slots / Teammates needed / Amount / State / Progress; ten rows Level 1–10 with **3 of 3**, **0 of 9**, … **0 of 59,049**, thresholds **3, 12, 39, 120, 363, 1,092, 3,279, 9,840, 29,523, 88,572** and the saved amounts (**₱1,000.00** … **₱3,500,000.00**), every empty level still carrying its amount; progress reads **100.0%** / **0.0%** = filled ÷ slots. |
| D2 | Every level state is honest and used correctly | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-D2_states.png`, `THC-D2_admin_states.png` | Member: **Level 1 Paid** (3 of 3, 100.0%), **Levels 2–10 In progress** (0 of N, 0.0%). The admin panel describes the same facts in its own words: **Paid** at 3 / 3 100%, **In progress** at 0 / N 0%, the same amounts, **Before go-live 0 · ₱0.00**, and *This member qualified after go-live, so no level was complete before the plan started paying.* No paid row that is not full, no full payable row left **In progress**, no Before go-live row. |
| D3 | Next level, percentage and counters agree with the matrix | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-D3_next_level.png` | **Level 2**, **0 of 9 slots · 0.0%**, **9 more qualified teammates needed. When your teammates reach 12, level 2 completes and pays ₱2,000.00.**; counters **Teammates 3**, **Levels paid 1**, **Earned ₱1,000.00** — exactly the one **Paid** row's amount; the threshold 12 and ₱2,000.00 match Level 2 of the matrix. |
| D4 | The five rule sentences appear once; no date or income is promised | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-D4_rules.png` | All five sentences appear exactly once — four on the matrix card (the *Only members…* line above the roster and the three-sentence footer) and the fifth on the progress card footer. A page-wide search found no **guarantee**, **guaranteed**, **passive**, **spillover**, **will be paid by**, **monthly payout** or **matrix scheme**. No Before go-live row; the admin panel confirms none was ever complete pre-launch; the only date is the allowed **Qualified Dec 8, 2026**, with no future payment date. |
| E1 | Credited, Before go-live and Open liability are separate and labelled | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-E1_tiles.png` | Six tiles with their hints: **Credited ₱1,000.00** (*1 paid level in the wallets*), **This month ₱1,000.00** (*Credited since the first of the month*), **Awards 1**, **Recipients 1**, **Before go-live ₱0.00** (*0 levels recorded, never paid*), **Open liability ₱0.00** (*0 levels across 0 members — not yet paid*); badges **Seeded · Dec 8, 2026 7:53 PM**, **Paying**, **1 row**. Filtering the ledger to Level 1 left every tile unchanged. **Minor note:** the page title reads **Team Harvest bonus** (the pack quotes **Team Harvest ledger**, which is the ledger card's own heading). The tiles sit three across at 1440px, so every figure stays on one line at full size. |
| E2 | A paid level traces to exactly one wallet movement, to the centavo | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-E2_paid_row.png`, `THC-E2_wallet.png` | Ledger row **Dec 8, 2026 9:54 PM · @THC_R · #1 · Level 1 · 3 teammates · threshold 3 · +₱1,000.00 · Paid · wallet #10**. Its wallet page shows **Team Harvest bonus** / *Team Harvest level 1 bonus* / **+₱1,000.00** credited into the withdrawable balance, balance after **₱2,800.00**, wallet **Withdrawable ₱4,800.00** — the Team credit enters it once. The member's level row carries the same level, amount and **Paid** badge with the same wallet link, and **Earned ₱1,000.00** counts it once. No Before go-live row exists on this fixture to test the no-link rule. |
| E3 | One row per level; the level card explains every state and totals | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-E3_level_card.png` | **Level distribution** with the exact subtitle and **Levels that pay: 10** badge; ten rows with Teammates needed / Block size / Amount / Paid awards / Paid total / Before go-live / State; **Level 1: 1 paid award, ₱1,000.00, Pays**; Levels 2–10 zero and **Pays**; footer exact. Filtering the ledger to **Level 1** left the card unchanged (1 / ₱1,000.00), and the filtered table showed exactly one row worth **+₱1,000.00**, matching the card's paid total. |
| F1 | The report block agrees with the ledger for its window | No | ☑ Pass ☐ Fail ☐ Blocked | `THC-F1_report.png` | Window **Nov 10 – Dec 9, 2026**. **Team Harvest bonus** holds the same ten-level ladder as E3 (**Level 1** ₱1,000.00 / 3 … **Level 10** ₱3,500,000.00 / 88,572), **₱1,000.00** credited across **1 award and 1 recipient**, **Awards 1**, **Recipients 1**, **Before go-live ₱0.00** in its own column (*0 recorded, never paid*), **This month ₱1,000.00**, **All time ₱1,000.00**, **Open liability ₱0.00**; the queue reads **4 positions · next #5** with the four rows; **By month — December 2026: 1 decision, 1 paid award, ₱1,000.00, 0 before go-live**, summing to credited. Credited equals the ledger because the window covers the run; the block is read-only (Ledger and Queue links only). |
| F2 | The exports match the screens; the member file is scoped | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-F2_admin.csv`, `THC-F2_member.csv`, `THC-F2_scoped.csv` | Admin file **`team-harvest-ledger_2026-12-09.csv`**: header **Award id, Credited at, Member, Position, Level, Teammates (n), Threshold, Amount, Status, Wallet reference**, exactly **1 data row** (`1, 2026-12-08 21:54:53, THC_R, 1, 1, 3, 3, 1000.00, Paid, 10`) — the ledger's **1 row** badge, and the Paid row names wallet **10**. Member file **`team-harvest-statement_2026-12-09.csv`**: header **Date, Level, Teammates at award, Threshold, Amount, Status**, **1 row** with level 1 and **1000.00** — the statement's own row. Re-downloading the same URL with **`&user_id=1413`** gave a byte-identical file (`cmp` clean). Signed in as **THC_D**, the same export is header only (**0 data rows**). Neither file carries a password, token, admin note or id beyond the documented columns. The export date in the filename is the server's **2026-12-09**, one day past the award's local timestamp. |
| G1 | Saving the ladder moves no position and no money | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-G1_before.png`, `THC-G1_after.png` | Level 1 **₱1,000.00 → ₱1,001.00** and saved (**Team Harvest bonus: the Team Harvest ladder saved.**). Everything the snapshot rule protects stayed put: queue **#1–#4 · next #5**, **Credited ₱1,000.00**, **Before go-live ₱0.00**, **Open liability ₱0.00**, paid row **+₱1,000.00 · Paid**, level card **Paid total ₱1,000.00** beside **Amount ₱1,001.00**, member **Paid ₱1,000.00**, award row **₱1,000.00**. No new award, wallet movement or queue row appeared, and the card keeps its *saving never moves a member's position* sentence. **Defect found and fixed during the check:** while the ladder read ₱1,001 the member panel's Paid tile and the member's **Earned** briefly became **₱1,001.00**, because the status payload summed today's price for paid levels instead of the stored award amount — `TeamHarvestAward::decidedAmounts()` now supplies the amount each award was paid at. Re-checked at ₱1,001 (panel **₱1,000.00**), then restored Level 1 to **₱1,000.00** (receipt again, settings badge **Matches reference**). |
| G2 | Off pauses without losing position or progress | **Yes** | ☑ Pass ☐ Fail ☐ Blocked | `THC-G2_off_member.png`, `THC-G2_off_admin.png`, `THC-G2_on_restored.png` | **On → off:** statement and dashboard read **The Team Harvest bonus is not currently paying. Your position and progress are recorded and will count when it is switched on.**; the admin panel reads **The Team Harvest bonus is currently off. Positions and progress are still recorded; no new award is written until the stream is switched on.**; the ledger badges read **Switched off** with the row still **Paid +₱1,000.00** and **Open liability ₱0.00**; the queue kept **4 positions · next #5** with #1–#4 identical and **Earned ₱1,000.00** unchanged. **Off → on:** both warnings disappear, position **#1**, **Earned ₱1,000.00**, the strip returns to **Seeded, switch on**, the receipt names the setting, and a second save with no changes answers **No changes to save.** The run is left seeded and switched on. |
| H1 | The seed requires a typed word and reports what it did | Optional | ☐ Pass ☐ Fail ☐ Blocked | | |
| H2 | A lowered depth marks levels not paid without rewriting history | Optional | ☐ Pass ☐ Fail ☐ Blocked | | |
| H3 | 390 px keeps tables and the save button reachable | Optional | ☐ Pass ☐ Fail ☐ Blocked | | |
| H4 | Keyboard and screen-reader confirmations | Optional | ☐ Pass ☐ Fail ☐ Blocked | | |

**Setup verification (not scored)**

| Gate | Check | Result | Evidence |
|---|---|---|---|
| S1 | The reset report is zeroed; 7 Package A codes; board unarmed | ☑ Yes ☐ No ☐ Blocked | `THC-S1_reset.png` (includes the seven codes) |
| S4 | The mix and profile match: four streams on/off, gate 1, indirect 2, Team/General depth 10, L1 amounts | ☑ Yes ☐ No ☐ Blocked | `THC-S4_admin_settings.png`, `THC-S4_package_a.png` |
| S4 | General Harvest: launched (seeded + armed at N₀ 0) / refused | ☑ Seeded + armed at N₀ 0 | `THC-S4_admin_settings.png` |
| S5 | 7 members, 4 queued, 11 paid + 4 skipped; R ₱4,800, A/B/C ₱500 | ☑ Yes ☐ No ☐ Blocked | `THC-S5_*.png` |

**Run summary**

| | |
|---|---|
| Build / commit tested | |
| Copy URL | |
| Members / queued (S5) | **7 / 4** |
| Fixture paid / skipped (S5) | **11 / 4** |
| `THC_R` wallet (S5) | **₱4,800.00** |
| Stream mix applied (S4) | **Yes** |
| General Harvest during S4 | **Seeded + armed at N₀ 0** |
| Team Harvest switch at the start / end | |
| Gate and depth at the start / end | **1 / 10 · __ / __** |
| Copy reset at the end (§11) | Yes / No — marked dirty |
| Required: Pass / Fail / Blocked | **__ / 23 · __ / 23 · __ / 23** |
| Critical checks: Pass / Fail | **__ / 13 · __ / 13** |
| Optional: Pass / Fail / Blocked | **__ / 4 · __ / 4 · __ / 4** |
| Tester / date | |

**Acceptance:** all 23 required checks **Pass**, with no Critical Fail, **and** S1 reset the copy,
**and** S4 applied the four-stream profile, **and** S5 verified the 7 members / 4 queued / 11 paid / 4
skipped fixture. A **Blocked** required check is not a pass; write the reason and let the lead decide
whether the copy is suitable. A run with S4 **Blocked** is not a test of the requested four-stream
configuration, and a run with S5 dirty is not clean evidence, even if all 23 checks pass.

---

## 13. If something doesn't match

| # | Symptom | What it usually means | What to do |
|---|---|---|---|
| T1 | I land on a member page after signing in as `admin` | A stale session, or the private window was reused | Sign out and sign in again; use one private window per person |
| T2 | The card says **Not seeded**, and I have no queued member | The shared queue has not been seeded on this copy | Do **not** seed a shared copy. On a disposable copy, run H1; otherwise mark C3 and D **Blocked — unseeded** |
| T3 | The member card says **not currently paying** | The stream switch is off | That may be correct; run G2 to prove it is a pause. Do not turn it on just to make the warning disappear |
| T4 | The member and the admin show different positions | A real integrity defect | Capture both screens immediately. Do not reload one to make it agree, and do not edit the database |
| T5 | A saved change does not persist | The save may have been refused, or the input was never submitted | Read the banner and the stored table; reload; check that the value differs from the stored one |
| T6 | **No changes to save.** appears after I edited a field | The edited value equals the stored value, or the field was not posted | Change one value by a visible amount and save again; if it persists, capture the form |
| T7 | A number looks stale after another window acted | The page polls; the card refreshes in place | Wait for the next poll or hard-reload (`Ctrl` + `F5`); compare again before recording |
| T8 | A paid award changed after I edited the ladder | It must not: an award keeps its amount | **Critical.** Capture the award before/after, the ledger row and the wallet movement. Do not restore over the evidence |
| T9 | The page shows a 500/404 or a blank card | A server or routing problem, not a copy defect | Capture the URL and the page; check the app's log; mark the check **Blocked**, not **Fail** |
| T10 | The seed button is missing | The queue may already be seeded, or the repair card is not on this build | Read the strip: **Seeded** means there is nothing to seed; otherwise capture the card and ask the lead |
| T11 | `/reset.php` is a 404 or asks for the database name | This is not a development copy, or the reset console is disabled | **Stop.** Do not hand-delete rows and do not use a production reset; ask the owner for a disposable development copy |
| T12 | The reset report is green but members or awards remain | The reset targeted another database, or the report is from an earlier run | Re-read the target database and the counts; reset again on the right copy. Do not start S4 until **members 0 / awards 0** |
| T13 | A registration code is rejected | The code is for another package, already used, or mistyped | Check the code and **Package A**; the refused registration does not consume the code. If it is genuinely bad, issue one replacement from **Commerce → Codes** |
| T14 | A member was registered with the wrong sponsor | The sponsor tree cannot be edited member-by-member | **Reset and rebuild from S1.** Do not add an eighth member to compensate |
| T15 | The queue has fewer than 4 positions, or R's wallet is not ₱4,800 | The fixture order, a sponsor, or an amount is wrong | **Stop S5.** Capture the member list, queue and wallet; reset and rebuild. Do not continue with the 23 checks |
| T16 | S4's General card still says **unarmed** | The launch was refused (often not superadmin), or the switch was already on and no off→on save happened | Read the refusal; turn the switch off, save, then on, save as superadmin. If it still refuses, S4 is **Blocked** |

**Golden rule:** when a screen disagrees with another, the disagreement **is** the finding. Do not
"reconcile" it by changing settings, reloading one tab, or editing data. A developer needs the two
original screenshots.

---

## 14. Glossary

| Word | What it means here |
|---|---|
| **Active buyer** | A member who has **paid for a package**. A free, pending or rejected account is not a buyer; a registered account alone does not count. |
| **Baseline (`baseline_n`)** | The number of teammates a member already held at go-live. Levels at or below it are **Before go-live**: recorded, never paid. |
| **Block** | The `3^L` slots of one level. A level pays only when the whole block is full. |
| **Credited** | An award whose money reached the withdrawable e-wallet. Only credited money is **Earned**. |
| **Depth** | **Levels that pay** — the deepest level the engine may pay (1–10). A level above it still completes and keeps its amount, but is not paid. |
| **Direct** | A member whose sponsor is the member above them. Directs are the gate's population. |
| **Gate** | The qualification rule: the member and the configured number of direct active buyers (**3 by default; this run uses 1**). One gate, read by the queue. |
| **Go-live** | The instant the queue was seeded. Before it, a complete level is **Before go-live** and is never paid. |
| **Ladder** | The ten fixed amounts, one per level, stored in `team_harvest_levels`. A ladder edit prices only future awards. |
| **Level** | One row of the 3×10 matrix: level `L` has `3^L` slots and completes at `(3^(L+1) − 3)/2` teammates. |
| **Matrix** | The member's private 3×10 board. It is a display over the ordered roster, not a stored tree. |
| **Open liability** | What the engine would pay if every outstanding level were evaluated now. A number, **not yet paid**. |
| **Position** | The member's place in the shared `harvest_queue` (`#1`, `#2` …). Assigned once, never renumbered. |
| **Qualified** | An active buyer with the gate's direct active buyers. Only qualified members hold a position. |
| **Registration code** | A one-time, package-bound code sold offline. Redeeming it creates an **active** member with that package; it activates immediately and pays the package ladder. |
| **Reset** | The supported development/QA wipe at `/reset.php`. It deletes every business row, keeps the staff/settings and (optionally) the catalogue, and has no undo. |
| **Fixture** | The seven test members (R, A–F) and their 11 expected awards. "Clean" means every credit and skip matches §1.6. |
| **Seeded** | The queue has been reconstructed and a baseline written. An unseeded queue cannot pay. |
| **Slot** | One place in a level. Slot 1 is the first teammate in qualification order. |
| **Snapshot** | The amount and threshold stored on an award when it is written. A later ladder edit does not change it. |
| **Teammate** | A queued member below the member, at any depth, who qualified **after** them. |
| **Threshold** | The teammate count at which a level completes: 3, 12, 39, 120 … 88,572 for the reference ladder. |

---

## Appendix A — the numbers in one place

### A.1 The reference ladder

| Level | Slots (`3^L`) | Teammates needed (`(3^(L+1) − 3)/2`) | Amount | Cumulative |
|---:|---:|---:|---:|---:|
| 1 | 3 | 3 | ₱1,000.00 | ₱1,000.00 |
| 2 | 9 | 12 | ₱2,000.00 | ₱3,000.00 |
| 3 | 27 | 39 | ₱4,000.00 | ₱7,000.00 |
| 4 | 81 | 120 | ₱6,000.00 | ₱13,000.00 |
| 5 | 243 | 363 | ₱12,000.00 | ₱25,000.00 |
| 6 | 729 | 1,092 | ₱50,000.00 | ₱75,000.00 |
| 7 | 2,187 | 3,279 | ₱120,000.00 | ₱195,000.00 |
| 8 | 6,561 | 9,840 | ₱200,000.00 | ₱395,000.00 |
| 9 | 19,683 | 29,523 | ₱1,200,000.00 | ₱1,595,000.00 |
| 10 | 59,049 | 88,572 | ₱3,500,000.00 | **₱5,095,000.00** |

**Per-member maximum:** ₱5,095,000.00 at **88,572** qualified teammates. **Full-ladder ceiling:**
₱25,000,000.00 (a typo guard, not a payout cap). **Per-level ceiling:** ₱10,000,000.00. **Gate:** 3 direct
active buyers by default (1–10); **this run uses 1**. **Depth:** 10 (1–10). **Prices are fixed at payment**;
a later ladder edit changes only awards not yet written.

### A.2 The worked example used in section A3

Setting Level 1 and Level 2 to **₱9,999,999.99** each leaves the other eight levels at their reference
amounts (₱5,092,000.00). The total is **₱25,091,999.98**, which is **₱91,999.98 over** the ceiling, so
the card must refuse it. The stored ladder must still read **₱1,000.00** and **₱2,000.00** after the
refusal. If your copy's other eight amounts are custom, the exact total differs; the rule is the same.

### A.3 What "pays at this depth" looks like

| Level vs depth | Block complete? | Completes? | Pays? | Member sees | Admin sees |
|---|---|---|---|---|---|
| Level ≤ depth, amount > 0 | No | No | No | **In progress** | **In progress** |
| Level ≤ depth, amount > 0 | Yes | Yes | Yes, once | **Paid** | **Paid** |
| Level ≤ depth, amount = 0 | Yes | Yes | No | **Complete — no amount configured** | **Complete — no amount configured** |
| Level > depth | Yes | Yes | No | **Complete — not paying at this depth** | **Complete — beyond the configured depth** |
| Level ≤ depth, award not written yet | Yes | Yes | Not yet | **Complete — payment pending** | **Complete — not paid yet** |
| Any level whose threshold ≤ `baseline_n` | Yes | Yes | Never | **Before go-live** | **Before go-live** |

---

## Appendix B — where each confirmation lives

Use this table when a developer asks "where did you see that?". It is also the map for a copy review:
each sentence has one owner.

| Confirmation | Screen | Source (for the developer) |
|---|---|---|
| The ladder, slots, thresholds, cumulative and total | Settings → Team Harvest bonus → Saved ladder | `TeamHarvestLevel::rows()`, `threshold()`, `slots()`, `cumulative()`; `admin/settings/_team_harvest.php` |
| The gate and depth labels and hints | Settings → Team Harvest bonus | `AdminSettingsController::TEAM_HARVEST_FIELDS` |
| The over-ceiling refusal | Settings → the card, after Save | `TeamHarvestLevel::validate()` (`team_harvest_amounts.sum`) |
| The all-zero refusal | Settings → under the switch | `TeamHarvestLevel::validate()` (`team_harvest_enabled`) |
| **Team Harvest bonus: … saved.** / **No changes to save.** | Page flash after Save | `AdminSettingsController::save()` |
| The four-state strip | Settings → Team Harvest bonus → top | `admin/settings/_team_harvest.php`, `team_harvest_status` |
| The unqualified gate sentence and bar | `/earnings?ledger=team_harvest` → progress card | `member/earnings/_team_progress.php` |
| The five member counters | Same page → stat cards | `member/earnings/_team_stats.php` |
| The ten-level matrix and its states | Same page → **Your Team matrix** | `member/earnings/_team_matrix.php`; `TeamHarvestService::LEVEL_MEMBER_LABELS` |
| The five rule sentences | Same page → matrix footer and card footer | `TeamHarvestService::ALL_OR_NOTHING_COPY`, `EXCLUSIONS_COPY`, `PURCHASES_COPY`, `LADDER_COPY` |
| The dashboard tile | `/dashboard` → **Team Harvest** | `member/dashboard/_team_harvest.php` |
| The FAQ answers | `/earnings?ledger=team_harvest` → **Team Harvest questions** | `member/earnings.php` |
| The queue card and its three empty states | `/admin/members` → **Team Harvest queue** | `admin/members/_harvest.php` |
| The member's admin panel and level table | `/admin/members/{id}` → **Team Harvest** | `admin/members/_team_harvest.php` |
| The harvest badge in the directory / genealogy | `/admin/members`, `/genealogy` | `admin/members/index.php`, `member/genealogy/_header.php`, `member/genealogy/_team.php` |
| The ledger tiles and level distribution | `/admin/commissions?ledger=team_harvest` | `admin/commissions/_team_harvest_stats.php`, `_team_harvest_levels.php` |
| A paid row's wallet receipt | Ledger row → wallet icon; `/wallet?ref_type=team_harvest&ref_id=…` | `WalletService::credit()` note **Team Harvest level N bonus**; `wallet_ref_label('team_harvest')` = **Team Harvest bonus** |
| The report block | `/admin/reports` → **Team Harvest bonus** | `admin/reports/_team_harvest.php` |
| The two CSVs | Ledger export; member statement export | `TeamHarvestAward::exportRows()`; `team-harvest-ledger_YYYY-MM-DD.csv`, `team-harvest-statement_YYYY-MM-DD.csv` |
| The typed SEED confirmation | Settings → **Harvest go-live** | `AdminSettingsController` seed/arm action |

---

## Appendix C — the 10-minute smoke (eight confirmations)

If you have ten minutes **after S5**, do these eight and nothing else. They catch the failures that
damage the plan. **Prerequisite:** S1 reset the copy, S4 applied the profile, and S5 built the clean
seven-member fixture; if any of those is Blocked or dirty, fix or report it first, because these eight
assume the requested four-stream configuration and one known paid level.

1. **Settings, A1** — the ten rows are 3, 9, 27 … 59,049 slots; 3, 12, 39 … 88,572 needed; total
   **₱5,095,000.00**.
2. **Settings, A3** — set Level 1 and Level 2 to `9999999.99`: the save is refused, the error names the
   total, and the stored ladder still reads ₱1,000 / ₱2,000. Restore.
3. **Settings, A4** — a real +₱1.00 change gets the green **Team Harvest bonus: the Team Harvest ladder
   saved.**; pressing Save again gets **No changes to save.** Restore.
4. **Member, B1** — `THC_D` sees **You are not qualified yet: 0 of 1 direct active buyers.** and **no**
   matrix.
5. **Admin, C3** — `THC_R`'s **#1** is the same number in the queue, the admin panel, the member
   statement, the dashboard and the genealogy.
6. **Member, D2/D3** — R's level 1 is **Paid** (3/3), level 2 is **In progress** (0/9), the next-level
   sentence says **9 more … at 12 … ₱2,000**, and **Earned** is **₱1,000.00**.
7. **Admin, E1/E2** — **Credited ₱1,000.00**, **Awards 1**, **Before go-live ₱0.00**, **Open liability
   ₱0.00**; R's row opens exactly one wallet movement with the same amount and the label **Team Harvest
   bonus**.
8. **Admin, G1** — save a +₱1.00 ladder change: no position, no next position and no ledger total moves.
   Restore.

If all eight pass, the plan is confirmed at its five load-bearing points. The full 23 checks add the
copy, the empty states, the report/export agreement and the reversible on/off proof.

---

## Appendix D — evidence and defect reports

### D.1 Evidence naming

```text
docs/qa/evidence/team-harvest-confirmation/run-YYYYMMDD/
  00-dashboard.png
  THC-S1_reset.png
  THC-S1_codes.png
  THC-S3_team_harvest.png
  THC-S4_commissions.png
  THC-S4_general_harvest.png
  THC-S4_team_harvest.png
  THC-S4_package_a.png
  THC-S5_members.png
  THC-S5_queue.png
  THC-S5_state.png
  THC-S5_general.png
  THC-S5_r_wallet.png
  THC-S5_ledger_package.png
  THC-S5_ledger_team.png
  THC-S5_ledger_general.png
  THC-A1_ladder.png
  THC-A3_over_ceiling.png
  THC-A4_saved.png
  …
  results.md
```

One file per check is enough; if a check needs two screens compared, save both and name them with the
same ID (`THC-C3_position_queue.png` and `THC-C3_position_member.png`). Use PNG for screens and plain
text for the CSV checks' notes. Do not crop away the page header, the URL or the account name; they are
the proof of context.

### D.2 Defect report template

```text
Check:            THC-__
Screen:           (URL and menu path)
Build:            (commit / phase)
Severity:         Critical / Major / Minor
Expected:         (quote the sentence or number from this document)
Actual:           (what the screen showed — quote it, do not paraphrase)
Steps:            1. …  2. …  3. …
Evidence:         (file names)
Member/account:   (username, never a password)
Repeatable:       Always / Intermittent (how many times out of how many)
```

**What makes a good report:** the check ID, both screenshots when two screens disagree, the exact words
on the screen (copy them, do not retype from memory), and the account used. Do **not** include a
password, a session cookie or a customer's real data.

### D.3 What to do with each severity

| Severity | Action |
|---|---|
| **Critical** | Stop the run. Keep the evidence. Tell the lead the same day. Do not repair data or settings to "get past" it; a second observation is more valuable than a clean sheet. |
| **Major** | Continue the remaining checks if they are independent; mark every affected check **Fail**, not "Pass with note". |
| **Minor** | Continue; record the note against the check and keep the check **Pass** only if the confirmation is still unambiguous. |

Do not sign the official project sign-off sheet with this document. It is a focused confirmation pack,
not the Phase 20 or Phase 27 acceptance record. The lead countersigns those.

---

## Appendix E — the seven-member fixture

Print this page and keep it beside the browser. It is the one-page version of §1.6; the explanation and
the tree are there.

### E.1 Registrations, in this order

| # | Code (write it) | Username | Sponsor |
|---|---|---|---|
| 1 | | `THC_R` | *blank* (→ admin) |
| 2 | | `THC_A` | `THC_R` |
| 3 | | `THC_B` | `THC_R` |
| 4 | | `THC_C` | `THC_R` |
| 5 | | `THC_D` | `THC_A` |
| 6 | | `THC_E` | `THC_B` |
| 7 | | `THC_F` | `THC_C` |

Password for every account: `Demo@1234`. Email: anything unique that looks like an address. Sign out
after each registration.

### E.2 The awards this fixture must produce

| Trigger | Recipient | Stream | Amount |
|---|---|---|---:|
| A | `THC_R` | Direct L1 | ₱500 |
| B | `THC_R` | Direct L1 | ₱500 |
| C | `THC_R` | Direct L1 | ₱500 |
| D | `THC_A` | Direct L1 | ₱500 |
| D | `THC_R` | Indirect L2 | ₱100 |
| E | `THC_B` | Direct L1 | ₱500 |
| E | `THC_R` | Indirect L2 | ₱100 |
| F | `THC_C` | Direct L1 | ₱500 |
| F | `THC_R` | Indirect L2 | ₱100 |
| F | `THC_R` | Team Harvest L1 | ₱1,000 |
| F | `THC_R` | General Harvest L1 | ₱2,000 |

### E.3 The pass line

```text
7 members · 4 queued (#1 R, #2 A, #3 B, #4 C)
11 paid awards: R ₱4,800.00 · A/B/C ₱500.00 each · D/E/F ₱0.00
4 skipped admin rows, ₱800.00, no wallet credit
No royalty, repeat-purchase, product-binary or package-binary paid row
Team: 1 paid level (R L1) · General: 1 paid level (R L1) · General N0 = 0, settled 4
```

If any line differs, **stop**: the fixture is dirty. Capture the member list, queue and wallets, then
reset and rebuild (S1). Do not add a member, edit a tree or hand-credit a wallet to "make it pass".
