# Phase 24 QA — applied edit: General and Team Harvest (v3.24)

**Plan date:** 2026-12-05. **Applied:** 2026-12-06 in `49dbef9`. **Target:** [`phase-24-package-commissions.md`](phase-24-package-commissions.md),
now **v3.24**; the 1 December boxes are labelled as the v3.23 record.
**Status:** applied. The §6 confirmation run was executed on 5–6 December and is committed in
`b1a6528` (`docs/qa/evidence/phase-24/run-20261205-qa24-harvest/`); every §3 figure and §5 capture
matched, so no plan correction was needed.

> **Rule for the editor.** Any string marked **⟨capture⟩** must be copied verbatim from the
> confirmation run's screenshot or query output. Do not invent a sentence, a label, a badge or a
> number that the run did not print. The figures in §4 are derived from the current code and are
> expected to match; if the run disagrees, the run wins and this plan is corrected first.

---

## 1. Why this edit

The Phase 24 walkthrough was executed against the engine as it stood before **Phase 26 (General
Harvest launch)** and **Phase 27 (Team Harvest copy)**. The Harvest portion still describes the
old rule — a free member qualifies by registering a direct — and therefore cannot pass on today's
tree:

| # | What the document says (v3.23) | What the code does now | Anchor |
|---|---|---|---|
| 1 | "Qualified member = a member with at least one direct member" (§4); gate lowered to **1 direct** (QA24-07) | A member qualifies only when **they are an active buyer** and have **N direct active buyers** (each with an approved activation for a package). Gate is 1–10, default 3 | `system/app/Models/HarvestQueue.php` — `ACTIVE_BUYER`, `gateCount()`, `qualificationInstant()` |
| 2 | "Qualification happens when that direct *registers*" (QA24-19) | Registration queues **nobody**. The live trigger is **activation approval**, ancestor first on a tie; rows carry `source = activation` | `HarvestQueue.php:828` (`SOURCE_ACTIVATION`); Phase 26 QA26-01; Phase 27 QA27-13 |
| 3 | Six queue rows after Part 3: Sponsor, A, Team_1, Team_2, Team_3, B | The `QA24_Team_*`, `…a` and `NoPkg_*` accounts are **free/standard** — never buyers, never positions. With the gate at 1 the queue after Part 3 is **three rows**: Sponsor, A, B | §4 predicate above; §7.3 account table |
| 4 | Team Harvest pays ₱1,000 and General Harvest pays twice (₱2,000 + ₱2,000) by the end of Part 5 | At N = 3 no block is full. Position #4 (C) is created by **D's approval** in QA24-12; that is when Sponsor's level 1 fills and General Harvest node 0 fills. **One** General Harvest award, not two | `TeamHarvestService::threshold()`; `general_harvest_board` node = position − 1 |
| 5 | Part 1 seeds the queue and arms the board by hand (card or CLI) | A fresh `bin\db_install.php` install **seeds the queue and arms the board at N₀ = 0 in one transaction**, stream off. A raw `database/install.sql` import leaves the board unarmed | `system/app/Services/DatabaseInstaller.php:684` → `GeneralHarvestLaunchService::install()`; `install.sql:1848-1851` (NULL board row); Phase 26 QA26-12 |
| 6 | QA24-21 reads "when you registered your **1st** direct member" and gate "1 direct" | The copy names the package approval and the paid gate: "when your **first** direct member's **package was approved**"; "**1** direct active buyer" ⟨capture⟩; matrix footer and the two exclusions from Phase 27 | `views/member/earnings/_team_progress.php`; `views/admin/members/_team_harvest.php:137-138`; Phase 27 QA27-01…11 |
| 7 | QA24-29 deletes `binary_volume`, then `users` | `harvest_queue.user_id` is now `ON DELETE RESTRICT` (`fk_hq_user`). A queued member cannot be deleted, so the current delete order fails with MySQL 1451 | `install.sql:1397`; Phase 26 QA26-17 |
| 8 | §16 records the totals at the end of Part 5, including the Harvest money | The Harvest money now lands with QA24-12, after C takes position #4. The stable cut moves to after QA24-26, before QA24-06 | §4 below; `TeamHarvestService.php:1062-1063` (`n_at_award` = the member's teammate count) |

The other 21 checks (registration, codes, manual approval, referral ladder, binary pair, exports,
cleanup) keep their v3.23 expectations; the one addition is QA24-04's Harvest bullet (§4.9), which
records the position the paid gate creates on C's approval. `QA24-13`'s **₱650** in particular must
stay: it is the proof that D's activation is still late.

---

## 2. Decisions this plan takes

| ID | Decision | Why |
|---|---|---|
| **D1** | Keep the run order and the gate at **1**. | Gate 1 is still legal (range 1–10) and is the only way to make a 3–4 hour run pay anything. Raising it to 3 would need three *paid* directs per qualifying member and would rewrite the tree, the referral totals and the binary arithmetic. |
| **D2** | Keep **QA24-13/14 and the Part 4 figures untouched**; do **not** move QA24-12 earlier. | If D's activation moved before Part 4, Sponsor's total would become ₱690 and QA24-13's **₱650** check would fail, QA24-14's tiles would shift, and the "late activations" narrative would collapse. |
| **D3** | **Part 5 becomes the gate read (QA24-19 only).** QA24-20…26 move to **Part 6, immediately after QA24-12**, keeping their check IDs. | The awards exist only after D's approval. Moving the reads keeps every check's stated purpose ("pays", "credit lands in the wallet") true, and leaves Part 5 as the proof that nothing has paid yet. |
| **D4** | §16's stable cut moves from "end of Part 5" to **after QA24-26, before QA24-06**. | The cut is still before the no-package and zero-point controls, so the numbers stay reproducible; it now includes D's referral rows and the Harvest payouts. |
| **D5** | QA24-29 keeps the "delete only the QA24 accounts" design, with one added FK-safe step: delete the run's `harvest_queue` rows before `users`. | The business reset (step 5) remains the supported finish. Deleting the queue rows first preserves the ability to keep demo members on a development copy. |
| **D6** | Re-run the harvest slice on a fresh schema before publishing v3.24. | The document's own standard: its amounts were reproduced by a run. No figure below is published until the run confirms it. |

**Rejected alternative:** move QA24-05/12 before Part 5 so the payouts stay in Part 5. Rejected under
**D2** — it breaks QA24-13's ₱650 and the Part 4 ledger cut.

---

## 3. Confirmed run state

Confirmed by the 5–6 December run (`b1a6528`); no figure below changed.

Gate **1**, Team Harvest depth **1**, General Harvest depth **1**, both streams configured before the
first activation.

### 3.1 The queue

| Instant | Event | N | New position | `directs_at_qualification` |
|---|---|---|---|---|
| Part 1 | queue seeded + board armed at N₀ = 0, streams off | 0 | — | — |
| QA24-02 | Sponsor, A and B approved (codes) | 2 | #1 Sponsor (A), #2 A (B) | 1 each |
| QA24-04 | C approved (manual proof) | 3 | #3 B (C) | 1 |
| QA24-05 | D registers, proof rejected | 3 | — | — |
| QA24-12 | D approved (second proof) | 4 | #4 C (D) | 1 |
| QA24-06 | NoPkg_Sponsor (standard) + NoPkg_Member (code) | 4 | — | NoPkg_Sponsor is not a buyer; NoPkg_Member has no directs |
| QA24-18 | Zero1–Zero3 approved | 4 | — | none has a direct |

`source` is **`activation`** on every live row. `QA24_Team_*`, the `…a` accounts, `NoPkg_Sponsor`
and `Zero*` never hold a position.

### 3.2 What pays, and when

| Stream | Award | Fires at | Amount |
|---|---|---|---|
| Team Harvest | Sponsor, level 1, threshold 3, `n_at_award` 3 | QA24-12 (C = #4 is Sponsor's third qualified teammate) | **₱1,000.00** |
| General Harvest | node 0 (Sponsor), level 1, sequence 0 | QA24-12 (positions 2, 3, 4 fill the block) | **₱2,000.00** |
| Team Harvest | A, level 1 | never — A has only B and C (2 of 3) | — |
| General Harvest | node 1 (A), level 1 | never — node 1's block is positions 5–7, needs N = 7 | — |

**One award per harvest stream**, not two. The General Harvest total drops from **₱4,000** to
**₱2,000**; the Team Harvest total stays **₱1,000**.

### 3.3 Totals (all cross-checked against QA24-28's 14 credited / ₱4,040 / 9 skipped)

| Cut | Sponsor | A | B | C | Total |
|---|---|---|---|---|---|
| End of Part 5 (before D) | ₱750 | ₱600 | ₱500 | — | **₱1,850** |
| After QA24-26 (before QA24-06) | ₱3,790 | ₱650 | ₱600 | ₱500 | **₱5,540** |
| After QA24-18 (end of run) | ₱5,390 | ₱650 | ₱600 | ₱500 | **₱7,140** |

- End of Part 5: direct 3 rows ₱1,500 + indirect 3 rows ₱250 + pair ₱100. No Harvest money.
- After QA24-26: + D's 4 referral rows (₱690) + Team Harvest ₱1,000 + General Harvest ₱2,000.
- After QA24-18: + QA24-06's ₱100 and QA24-18's ₱1,500 (both to Sponsor).
- Commission credited rows stay **14 / ₱4,040**; skipped stay **9 / ₱690 not paid**.

---

## 4. The edit list

Line numbers are from v3.23 and will drift; apply by section heading and quoted text.

### 4.1 Header and version (lines 13–231)

1. **Document version** row: bump to **v3.24** and append, after the v3.23 sentence:

   > v3.24 follows Phase 26 and Phase 27 into the Harvest part: the gate is paid direct active
   > buyers, the queue moves on activation approvals, the queue is three positions before QA24-12
   > and four after it, both Harvest awards fire in QA24-12, General Harvest pays once (₱2,000), the
   > Part 1 launch is verified rather than hand-run on a fresh install, and QA24-29 deletes the
   > queue rows before the accounts.

2. **Correction box** (the numbered list after "If you tested v1 or v2…"): append items **30–34**:

   > 30. **The Harvest gate is paid.** A member qualifies when they are an active buyer and N of
   > their direct members are active buyers; N is QA24-07's gate (1 in this run). A free
   > registration qualifies nobody — Phase 26 QA26-01, Phase 27 QA27-13.
   > 31. **The queue is fired by approvals, not registrations.** Every live row carries
   > `source = activation`; the six-row queue of v3.23 is now three rows before QA24-12 and four
   > after it. The Team, `…a`, NoPkg and Zero accounts never hold a position.
   > 32. **Both Harvest awards fire in QA24-12.** C takes position #4 when D is approved; that fills
   > Sponsor's Team Harvest level 1 (₱1,000) and General Harvest node 0 (₱2,000). Part 5 reads the
   > gate and the empty awards; the payout checks follow QA24-12.
   > 33. **Part 1 verifies the launch on a fresh install.** `bin\db_install.php` seeds the queue and
   > arms the board at N₀ = 0 with the stream off; the Seed/Arm card is the verification and repair
   > path. A raw `database/install.sql` import still leaves the board unarmed and uses the card.
   > 34. **QA24-29 deletes the queue rows before the accounts.** `harvest_queue.user_id` is
   > `ON DELETE RESTRICT` (`fk_hq_user`), so the v3.23 order now fails with MySQL 1451.

3. Any "N = 6 / two General Harvest awards / ₱4,000" claims in the intro or the box must be corrected
   to the figures in §3.

### 4.2 §4 — The words (line 449)

**Current:** `| **Qualified member** | A member with at least one direct member. That is the Harvest gate in this run. |`

**Replace with:**

> | **Qualified member** | A member who is an active buyer and has N direct active buyers (members with an approved package), where N is the gate set in QA24-07. N is **1** in this run. A free account never qualifies. |

**Queue row (line 450):** keep, but change "Position 1 is the first ever qualified" to
"Position 1 is the first ever qualified **under the paid rule; positions are created when a package
is approved**".

### 4.3 §7 — The tree (lines 526–597)

- **§7.1, third bullet:** delete "with the gate lowered to one direct, a member qualifies the moment
  they have one direct. Three extra standard members give the queue enough positions" and replace:

  > The **harvest streams** need paid members: with the gate lowered to one direct, a member
  > qualifies when their first direct member's **package is approved**. The three standard Team
  > accounts fill binary slots at zero points and hold **no** queue position; the positions come from
  > the paid chain — Sponsor, A, B and, at QA24-12, C.

- **§7.2:** no change to the tree drawing.
- **§7.3:** after the account table add:

  > **Who can enter the queue.** Only an account that is itself an active buyer with the gate's
  > number of active-buyer directs. `QA24_Team_1/2/3`, `QA24_Team_1a/2a/3a`, `QA24_NoPkg_Sponsor` and
  > `QA24_Zero1–3` are free accounts and never appear in `harvest_queue`.

### 4.4 §8 — Run order (lines 598–617)

Replace rows **1**, **5** and **6** of the table:

| Part | Checks | What it does | Why here |
|---|---|---|---|
| **1** | QA24-07, QA24-08 (+ launch verification) | Turns on the streams, stamps Package A's points, and **verifies** the queue seed and board arm at N₀ = 0 that the installer already wrote | Points are stamped **at activation**, and both Harvest baselines freeze anything already complete — the install-time launch is what keeps them empty |
| **5** | QA24-19 | Reads the queue at three positions and confirms **nothing has paid yet** | Under the paid gate no block is full until D is approved |
| **6** | QA24-05, QA24-12, QA24-20…26, QA24-06, QA24-18 | Registers and rejects D, approves D (**which fills position #4 and settles both Harvest streams**), then reads the awards; the no-package skip; the zero-point control | QA24-12 is the qualification trigger, so the Harvest payout reads follow it |

Time guide: Part 5 **5 min**, Part 6 **50 min** (the rest unchanged).

### 4.5 QA24-07 (lines 621–681)

- The table row `Direct members needed to qualify | **1**` stays, but the surrounding text must say
  what "direct" means:

  > Set the gate to **1**. The value counts **direct active buyers** — direct members with an approved
  > package — not registered accounts. A free account never counts, and neither does a staff account.

- The "Record here" row `Direct members needed to qualify | 3 | 1` stays.
- The "Two limits" note stays (1–10) and gains: "The gate's default is **3**; this run lowers it to
  **1** so a three-position queue can pay."
- The "What it proves" row: "the gates lowered" → "the gate lowered".

### 4.6 "Before QA24-08" (lines 683–721)

Retitle to **"Before QA24-08 — verify the launch (do this now)"** and replace the body:

> Both Harvest streams freeze a **baseline** the first time they are prepared, and anything already
> complete at that instant is recorded but **never paid**. The install is what prepares them on a
> fresh schema: `bin\db_install.php` seeds the queue and arms the General Harvest board at **N₀ = 0**
> with the stream still off, in one transaction (Phase 26 QA26-12). Nothing is left for you to run
> before the first registration.
>
> 1. Sign in as **superadmin** and open Settings → **Commissions** → **Harvest go-live**
>    (`/admin/settings#harvest-go-live`).
> 2. Read the **Team Harvest queue** half: state **Seeded** ⟨capture⟩, **0** positions, **0** members
>    holding the gate, `baseline:` **0 level(s), ₱0.00**.
> 3. Read the **General Harvest board** half: **Armed** ⟨capture⟩, `N₀ = 0`, **0** baseline rows,
>    switch **off**.
> 4. The buttons answer `Harvest is already seeded … and armed … Nothing was changed.` ⟨capture⟩ —
>    that is the idempotence proof. Screenshot both halves and the repeat banner
>    (`qa24-harvest-seed.png`, `qa24-general-arm.png`, `qa24-harvest-repeat.png`).
> 5. Settings → **Commissions** → **General Harvest** card: switch **Enable the General Harvest
>    bonus** **on** and save. From now on every qualification settles the board as the queue grows.
>
> **If you installed by importing `database/install.sql` directly** (not `bin\db_install.php`), the
> board row is seeded **unarmed** (`baseline_n`, `armed_at`, `armed_by` NULL). In that case use the
> same card as the launch: **Seed the queue** (typed `SEED`), then **Arm the board** (typed `ARM`),
> then switch the stream on. The terminal fallback stays documented as the repair path: the seed
> job takes `--rebuild` (`--rebuild --apply`) and `--force`; the arm job has no `--force` — it
> accepts only `--dry-run`, `--json` and `--quiet`, and a second arm is refused once the board is
> armed.
>
> **Verify before moving on** (phpMyAdmin):
>
> ```sql
> SELECT baseline_n, armed_at, settled_n FROM general_harvest_board WHERE id = 1;
> SELECT COUNT(*) FROM harvest_queue;
> SELECT value FROM settings WHERE key_name = 'team_harvest_ledger_since';
> ```
>
> `baseline_n = 0`, `armed_at` set, `settled_n = 0`, queue **0**, seed marker a date-time.
>
> **Why here, not later.** If you seed after the tree exists, every level already complete is written
> as `baseline` and is never credited (D-07). If you arm at three positions, position #1's block is
> already full and becomes a `baseline` row too — the ₱2,000 never pays.

### 4.7 Part 5 (lines 1200–1258)

- Heading: `## 13. Part 5 — Harvest` → `## 13. Part 5 — The Harvest gate`.
- Add after the heading:

  > Under the paid gate nothing has paid yet. The queue holds three positions and no block is full;
  > the award reads follow **QA24-12**, the approval that creates position #4 and settles both
  > streams.

- **QA24-19** stays. Replace its "What it proves" and "You should see":

  **What it proves:** "Qualification happens on a package approval, one row per member, with
  contiguous positions and the paid-direct count recorded at that moment."

  **You should see:**

  > - **Three** rows, in this order: `QA24_Sponsor` (1), `QA24_Member_A` (2), `QA24_Member_B` (3).
  > - Positions are 1…3 with no gaps; each `directs_at_qualification` is **1**; `source` is
  >   **`activation`** — a `seed` row means the queue was reconstructed, and `registration` is the
  >   retired rule (no live row writes it).
  > - The setting query returns a date-time **earlier** than the first row's `qualified_at`.
  > - No `QA24_Team_*`, `…a`, `NoPkg_*` or `Zero*` row exists.

  Replace the "Why six, and why B is last" note with:

  > **Why three.** Sponsor qualified when A's package was approved, A when B's was, B when C's was.
  > The Team accounts are free and never qualify. `QA24_Member_C` joins as **#4** only when D is
  > approved in QA24-12 — which is why the payout checks follow that approval.

  Keep the "If it fails" block (late seed → **Blocked**) but change "six positions" references to
  **three** and "QA24-20, QA24-23 and QA24-24 could only fail" to "the QA24-20…26 reads could only
  fail".

### 4.8 Move QA24-20…26 (lines 1261–1467)

Cut the seven check blocks from Part 5 and paste them into Part 6 **after QA24-12**, in the order
20, 21, 22, 23, 24, 25, 26. Keep every check ID and every heading. Then adjust:

**QA24-20 — Team Harvest level 1 pays each member whose block fills**
- **Before:** "QA24-12 approved D; C is position #4."
- **You should see:**
  > - Exactly **one** award: `QA24_Sponsor`, level 1, `threshold_n = 3`, `n_at_award = 3`,
  >   **₱1,000.00**, status `credited`, with a ledger id.
  > - One **Team Harvest bonus** credit of ₱1,000; withdrawable up by ₱1,000.
  > - No award for A, B, C, D, the Team accounts, the NoPkg accounts or the Zero controls.
  > - A's counter stays at **2 of 3** (B and C) — no award, which is correct.
- Replace "Why only the Sponsor" with: Sponsor's teammates are A, B and C; the third (C) is created
  by D's approval. A sponsors only B, and through B, C and D; D never qualifies (no directs), so A
  stays at two.

**QA24-21 — The member Team Harvest statement**
- **Before:** "QA24-20 passed."
- **You should see:**
  > - Position **#1**; the sentence **You qualified for position #1 when your first direct member's
  >   package was approved.** ⟨capture⟩ — the *first* is the gate's **1**, and the qualified card
  >   prints no separate gate line.
  > - The matrix footer is **The package is the entry gate. Once you qualify, no purchase — yours
  >   or your teammates' — fills a slot.**; the exclusions line is **Only members who qualify after
  >   you count. Direct members who are not qualified do not count.**
  > - Level 1 **Paid ₱1,000**; level 2 **In progress (0 of 9 slots filled, 12 teammates needed)**;
  >   levels 3–10 empty.
  > - The CSV matches the screen; the stats cards do not change when you switch source filters.
  > - The tab does **not** say *does not depend on any purchase* (that is General Harvest's card).

**QA24-22 — The admin Team Harvest ledger**
- No structural change. Expected tiles: **Credited ₱1,000.00**, **Awards 1**, **Recipients 1**,
  **Before go-live ₱0.00**, **Open liability ₱0.00**; levels 2–10 **not paid — above the run's
  configured depth of 1**.

**QA24-23 — Confirm the board's baseline and its first settled position**
- **Before:** "The launch was verified in the 'Before QA24-08' block; QA24-12 brought the queue to 4."
- **You should see:**
  > - `baseline_n = 0`, `armed_at` set, `settled_n = 4`.
  > - Queue `n = max_id` = **4** (no gaps).
  > - `awards = 1`, `paid = 2000.00` — node 0 (`QA24_Sponsor`) only.
  > - Node 1 (`QA24_Member_A`) is **not** complete at N = 4: its block is positions 5–7 and needs
  >   N = 7.
- Keep the "N ≥ 4" rule note, but rewrite the numbers: node 0 needs N = 4, node 1 needs N = 7,
  each later node three more; N reaches 4 at QA24-12 and never reaches 5 in this run.

**QA24-24 — The General Harvest credit lands in the wallet**
- **You should see:**
  > - One award: sequence 0 (queue position #1), `QA24_Sponsor`, level 1, **₱2,000.00**, credited.
  > - `total` = **2000.00**.
  > - One **General Harvest bonus** credit of ₱2,000; withdrawable up by ₱2,000.
  > - There is **no second award**: node 1 needs N = 7 and the run ends at 4.

**QA24-25 — The progress view**
- **You should see:**
  > - Level 1: **4** members needed, **3** block size, **₱2,000.00**, **1** paid award, **₱2,000.00**
  >   paid, state **Pays**, one block waiting at **N = 7**.
  > - Levels 2–10: their configured amounts and next completion (**level 2: N = 13**), no paid row,
  >   no blank state, depth marker **not paying — above the configured depth of 1**.
  > - The member card reads **Position #1 · queue at 4**, and **Your next block** says
  >   *Level 2 — 0 of 9 filled*, needing the queue to reach **13**. ⟨capture⟩

**QA24-26 — The admin General Harvest ledger**
- **You should see:** one credited row ₱2,000.00 level 1; tiles **Credited ₱2,000.00**,
  **Awards 1**, **Recipients 1**, **Before go-live ₱0.00**, **Open liability ₱0.00**; export matches;
  `general_harvest.export` in the audit log.

### 4.9 QA24-04 — record the Harvest side effect (line 1020)

QA24-04 keeps its v3.23 figures: C becomes **Active** with **Package A**, and the approval pays
`QA24_Member_B` **₱500** (level 1), `QA24_Member_A` **₱100** (level 2) and `QA24_Sponsor` **₱50**
(level 3). Under the paid gate the same approval is also a queue event, so the check must say so.

**Insert after the ladder's third sub-bullet** (the `QA24_Sponsor` **₱50** line), before the
"no Approve or Reject control" bullet:

> - The approval is `QA24_Member_B`'s **first paid direct**, so B takes Harvest queue position
>   **#3**: row #3 is `QA24_Member_B`, `directs_at_qualification` **1**, `source` **`activation`**,
>   and its `qualified_at` is the approval instant. `QA24_Member_C` holds **no** row of its own —
>   a pending account is not a buyer, and C qualifies only when D is approved in QA24-12, where C
>   takes **#4**.
> - Neither stream pays yet: Sponsor has **2 of 3** Team Harvest teammates (A and B), and the
>   General Harvest board stands at **N = 3** — node 0 fills at **N = 4**.

**Read the owner, not the applicant.** Position #3 belongs to `QA24_Member_B`; nothing in
`harvest_queue` names C before QA24-12. QA24-19 is still the full read (three positions at Part 5),
and this bullet is what explains why the third one exists. QA24-04's evidence files are unchanged.

### 4.10 QA24-05 (lines 1474–1511)

Replace the "Expected side effect" block:

> **No side effect.** A registration is not a purchase and a rejection is not an approval: the queue
> stays at **3**, no position is created and nothing settles. C qualifies only when D's package is
> **approved** in QA24-12.

Update **Before:** "QA24-04 passed and Part 5 finished. (The totals are recorded after QA24-26;
D's **approval**, not the registration, is what adds position #4.)" Update the "What it proves" line
if it mentions the queue.

### 4.11 QA24-12 (lines 1513–1543)

Update **Before:** it currently ends "Part 5 is finished and the totals recorded"; replace that
clause with "D is still pending" only — the totals are recorded after QA24-26.

Add after the four referral rows:

> **Harvest side effect — both streams pay now.** Approving D is C's first paid direct, so C takes
> position **#4**. That fills Sponsor's Team Harvest level 1 (A, B, C = 3 teammates) and General
> Harvest node 0 (positions 2, 3, 4), and the app settles both in the same instant:
>
> - `team_harvest_awards`: **one** credited row, `QA24_Sponsor`, level 1, ₱1,000.00, ledger id set;
> - `general_harvest_awards`: **one** credited row, sequence 0, `QA24_Sponsor`, level 1, ₱2,000.00,
>   ledger id set;
> - Sponsor's withdrawable balance rises by **₱3,040.00** in total — **₱40** from D's level-4
>   referral plus **₱1,000 + ₱2,000** from the two Harvest awards — in three separate ledger lines.
>
> Reopen `/earnings?ledger=team_harvest` and `/earnings?ledger=general_harvest` as `QA24_Sponsor`:
> level 1 now reads **Paid ₱1,000** and the General Harvest card reads **Position #1 · Paid
> ₱2,000.00** ⟨capture⟩. The detailed reads are QA24-20…26, immediately below.

Delete the old "**Already settled.** C qualified when D *registered*…" note; replace it with:

> **Nothing was settled by QA24-05.** The rejection created no purchase and no position. This
> approval is the trigger for both Harvest awards.

### 4.12 QA24-06 (lines 1545–1581)

Update **Before:** "Part 5 finished" → "QA24-26 finished and §16's totals recorded".

- **You should see:** add
  > - `QA24_NoPkg_Sponsor` is a **free** account, so it never qualifies even though `QA24_NoPkg_Member`
    > is paid; `QA24_NoPkg_Member` has no directs. The queue stays at **4** and no Harvest award is
    > added. (v3.23's "N reaches 8" is retired.)
- Keep the two skipped rows and Sponsor's ₱100 credit unchanged.

### 4.13 QA24-18 (lines 1583–1667)

- Add to **You should see:** "The three Zero activations add no queue position — none has a direct —
  so N stays at **4** and no Harvest award is written. The referral and binary assertions above are
  unchanged."
- No other change.

### 4.14 QA24-27 (lines 1671–1717)

- In the "You should see" text, change **General Harvest ₱4,000** to **₱2,000** (the new rule) and
  keep **Team Harvest ₱1,000**, **14 credited = ₱4,040**, **Product binary ₱100**.
- **Do not change the figures inside the historical "Run of 1 December 2026" box** — that run really
  paid ₱4,000 across two awards. Prefix it: "**Run of 1 December 2026 (v3.23, pre-Phase-26 rule) —
  Pass.**" and add a new run box for the confirmation run with **General Harvest ₱2,000.00**.

### 4.15 QA24-28 (lines 1719–1775)

- Step 3's expected line: team **₱1,000** (one award), general **₱2,000** (**one** award), pairs
  **₱100**.
- The "Run of 1 December" box: same label change as §4.14, and **leave its General Harvest
  ₱4,000.00 as printed** (v3.23, two awards). The new confirmation-run box carries **₱2,000.00**.
- Step 1's **23 rows / 14 credited / ₱4,040 / 9 skipped** are unchanged.

### 4.16 QA24-29 (lines 1776–1930)

- **Step 3:** insert the queue delete before the `users` delete and explain it:

  > `harvest_queue.user_id` is now `ON DELETE RESTRICT` (`fk_hq_user`, Phase 26 §7.3), so a queued
  > member cannot be deleted. Remove the run's positions first — their awards cascade with the
  > members anyway:
  >
  > ```sql
  > DELETE q FROM harvest_queue q
  >   JOIN users u ON u.id = q.user_id
  >  WHERE u.username LIKE 'QA24\_%';
  > ```
  >
  > Then the `DELETE FROM users …` line. Never disable foreign-key checks.

- **Step 3's order:** `binary_volume` → `harvest_queue` → `users`.
- **Step 5 expected:** board `settled_n` is **4** before the reset (not 8). The step-3 member delete
  cascades the awards (`fk_gha_user` is `ON DELETE CASCADE`), so `general_harvest_awards` is already
  **0** at step 5 — the **1** row / ₱2,000 belongs to QA24-24 and QA24-28, not to this step. After
  the reset the board is unarmed and the table stays **0**.
- **You should see:** update the "board must read NULL, NULL, NULL, 0" line — unchanged — and the
  seed-marker line — unchanged.
- The 1 December run box: keep, label as v3.23; add the new run box.

### 4.17 §16 — The totals (lines 1932–1971)

Rewrite the intro: "Record these **after QA24-26, before QA24-06** — the stable cut is still before
the no-package and zero-point controls, but after D's approval."

Replace the first table with the §3.3 "After QA24-26" row set:

| Member | Direct | Indirect | Binary pair | Team Harvest | General Harvest | **Total** |
|---|---|---|---|---|---|---|
| `QA24_Sponsor` | ₱500 | ₱190 | ₱100 | ₱1,000 | ₱2,000 | **₱3,790** |
| `QA24_Member_A` | ₱500 | ₱150 | — | — | — | **₱650** |
| `QA24_Member_B` | ₱500 | ₱100 | — | — | — | **₱600** |
| `QA24_Member_C` | ₱500 | — | — | — | — | **₱500** |
| `admin` | skipped | — | skipped | — | — | **₱0** |

Stream table:

| Stream | Rows | Money |
|---|---|---|
| Direct referral | 4 (A, B, C, D) | ₱2,000 |
| Indirect referral (credited) | 6 (B→Sponsor 100, C→A 100, C→Sponsor 50, D→B 100, D→A 50, D→Sponsor 40) | ₱440 |
| Skipped rows (no money) | 4, all to `admin` (Sponsor's ₱500, A's ₱100, B's ₱50, C's ₱40) | ₱690 not paid |
| Binary package (pair) | 1 | ₱100 |
| Team Harvest | 1 (Sponsor) | ₱1,000 |
| General Harvest | 1 (Sponsor) | ₱2,000 |
| **Total paid to members** | | **₱5,540** |

> **Note:** v3.23's stream table said 3 credited indirect rows because it stopped before D. With
> D's approval there are **6**: B→Sponsor ₱100, C→A ₱100, C→Sponsor ₱50, D→B ₱100, D→A ₱50,
> D→Sponsor ₱40 — **₱440**. Together with the 4 direct rows that is 10 commission rows; QA24-06
> (1) and QA24-18 (3) bring the run to QA24-28's **14 credited**.

Then the late table:

| After | New rows | Money |
|---|---|---|
| QA24-06 (no-package sponsor) | NoPkg_Sponsor skipped ₱500, Sponsor ₱100 L2, admin ₱50 L3 skipped | +₱100 to Sponsor |
| QA24-18 (zero points) | Zero1–3 each pay Sponsor ₱500 direct, and admin ₱100 L2 is skipped; no volume, no pair | +₱1,500 to Sponsor |

Close with a final table: Sponsor **₱5,390**, A **₱650**, B **₱600**, C **₱500**, total **₱7,140**.

### 4.18 Other references

- `§2` item 5 ("Team Harvest and General Harvest qualify, pay once…") — keep.
- `§5` URL table — keep.
- `§21` check index — the entries stay true; no renumbering.
- **§3.7 (line 421):** replace "Each registration adds points, queue positions or commission rows
  that later checks expect" with "Each activation adds points, queue positions or commission rows
  that later checks expect". Under the paid gate a registration creates no queue position.
- **QA24-01 "What it proves" (line 938):** replace "the Harvest gate is about *directs*, not
  packages" with "the Harvest gate counts *paid* direct active buyers, not free registrations".
- Any remaining "six", "N = 6", "two awards", "₱4,000", "registration", "1 direct" string outside
  the edits above is a miss: run the greps in §7.

---

## 5. Copy that must come from the run, not from this plan

Capture verbatim, then paste into the doc:

1. The Settings gate hint and the **Direct members needed to qualify** label/value (QA24-07).
2. The Harvest go-live card's **Seeded** / **Armed** state, N₀ and the repeat banner (Before QA24-08).
3. Sponsor's qualified Team Harvest sentence, the matrix footer and the two exclusions (QA24-21).
4. The General Harvest member card at position #1, paid (QA24-24/25).
5. The admin queue card at 4 positions, including **Queued 4** / **Next position #5** and the
   `SOURCE` column value `activation` (QA24-23/25).
6. The admin Team Harvest and General Harvest ledger tiles (QA24-22/26).
7. Any Phase 27 exclusions sentence rendered on the Team Harvest card (QA24-21).

---

## 6. Confirmation run (completed 2026-12-06)

**Schema:** `ecowealth_sneat_qa24h` — empty and utf8mb4 before the install (the setup below creates
it), then install with `bin\db_install.php` and choose a password (the installer refuses
`Admin@123`).
**Evidence:** `docs/qa/evidence/phase-24/run-20261205-qa24-harvest/` — run on `ecowealth_sneat_qa24h`, committed in `b1a6528`; no §3 figure differed.

**Setup — do this first, or the install stalls:**

1. **Move the install lock aside.** `system/storage/install.lock` makes every installer refuse with
   *This installation is already locked* (on this machine it records the 2026-11-28 install into
   `ecowealth_sneat_doc01_verify`):
   ```powershell
   Move-Item C:\laragon\www\ecowealth\system\storage\install.lock `
             C:\laragon\www\ecowealth\system\storage\install.lock.before-qa24h
   ```
   Git Bash: `mv system/storage/install.lock system/storage/install.lock.before-qa24h`. Restore it
   after the run if the development copy should stay the installed tree.
2. **Grant the app's MySQL user the new schema.** The app connects as the user in
   `system/app/config.local.php` — here `ecowealth@127.0.0.1`. It holds `CREATE` globally but `ALL`
   only on schemas granted by name, so the preflight passes and the first table/seed write fails.
   As MySQL root (phpMyAdmin → SQL):
   ```sql
   CREATE DATABASE IF NOT EXISTS ecowealth_sneat_qa24h
     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   GRANT ALL PRIVILEGES ON ecowealth_sneat_qa24h.* TO 'ecowealth'@'127.0.0.1';
   ```
3. **Verify before installing** — this must end `Preflight passed`; the two checks that failed on
   this machine were *Database empty* and *Install lock*:
   ```powershell
   php bin\db_install.php --check --database=ecowealth_sneat_qa24h
   ```

**Scope:** Parts 1–3 (the tree), Part 4 (to re-confirm QA24-13's ₱650), Part 5 (QA24-19), then
QA24-05, QA24-12, QA24-20…26, QA24-06, QA24-18, QA24-27, QA24-28, QA24-29.

Minimum capture set:

```
00-environment.txt
01-qa24-07-settings-before.png / -after.png
02-harvest-go-live.png (seeded + armed + repeat)
03-qa24-19-queue.txt (3 rows, activation)
04-qa24-12-harvest-awards.txt (team + general rows, ledger ids)
05-qa24-20..26-*.txt / *.png
06-qa24-28-tieout.txt (14 / 4,040 / 9; team 1,000; general 2,000; pairs 100)
07-qa24-29-*.txt
08-reconcile.txt (exit 0, general 2,000.00)
```

Queries that must produce the §3 figures:

```sql
SELECT q.id AS position, u.username, q.teammates, q.directs_at_qualification, q.source, q.qualified_at
  FROM harvest_queue q JOIN users u ON u.id = q.user_id ORDER BY q.id;

SELECT a.id, u.username, a.level, a.threshold_n, a.n_at_award, a.amount, a.status, a.ledger_id
  FROM team_harvest_awards a JOIN users u ON u.id = a.user_id ORDER BY a.id;

SELECT a.id, a.seq, u.username, a.level, a.amount, a.status, a.ledger_id
  FROM general_harvest_awards a JOIN users u ON u.id = a.user_id ORDER BY a.id;

SELECT baseline_n, armed_at, settled_n FROM general_harvest_board WHERE id = 1;
```

If any figure differs, correct this plan **before** editing the walkthrough. Do not edit the
walkthrough to match a run that disagrees with the code's stated rule without first explaining why.

---

## 7. Verification checklist for the edit

Applied in `49dbef9`; all seven were run:

1. `grep -n "six\|N = 6\|two awards\|₱4,000\|4,000.00" docs/qa/phase-24-package-commissions.md`
   — every surviving hit is either a historical run note (label it) or a miss.
2. `grep -n "qualification happens when that direct registers\|when you registered your 1st direct\|1 direct member\|gate is about \*directs\*, not packages\|adds points, queue positions" docs/qa/phase-24-package-commissions.md`
   — must return nothing.
3. `grep -n "source = registration\|source` is `registration"` — must return nothing for the live path.
4. Cold read of Parts 5–6 and §16 against §3 of this plan: positions, awards, totals, and the
   QA24-06/18 "no position" statements.
5. Confirm QA24-13's **₱650**, QA24-14's tiles, and QA24-28's **14 / ₱4,040 / 9** are unchanged.
6. Confirm the header's correction items 30–34 and the v3.24 sentence are present.
7. Re-run the confirmation run's QA24-19/20/23/28 queries against its evidence folder and diff the
   printed figures to the edited text (no eyeballing).

---

## 8. Out of scope

- **Parts 2–4 and the referral/binary expectations** — untouched, except QA24-01's "What it proves"
  sentence (paid directs, no expectation change) and QA24-04's Harvest bullet (§4.9), which records
  the queue position the approval creates; no ladder figure changes.
- **QA24-03, QA24-08, QA24-09…18** — untouched except the QA24-05/12 notes and QA24-18's
  no-position sentence. `QA24-04` left this list: §4.9 adds its Harvest bullet.
- **`docs/qa/README.md` and `sign-off-sheet.md`** — not edited by this plan. The Phase 24 sign-off
  row is the historical 2026-11-23/12-01 record and stays as written; if the lead wants the new run
  reflected there, that is a separate decision.
- **Phase 27's slices file / evidence index** — S37 remains the lead's optional call.

---

## 9. Risks

| Risk | Mitigation |
|---|---|
| The installer's launch differs from the raw-import path and Part 1 is written for the wrong one | Part 1 states both and tells the tester to read the board first; the run uses `bin\db_install.php` and captures the card |
| The queue is 2, not 3, if QA24-02's order differs | The plan states Sponsor → A → B; the run must register them in that order (the table already does) |
| Screen copy differs from the Phase 27 sentences | Every screen string is marked **⟨capture⟩**; the run supplies it |
| The General Harvest arithmetic is wrong (block boundaries) | The run's `settled_n`, awards and level table decide; if node 0 does not fill at N = 4, correct §3 before editing |
| QA24-29's queue delete is considered a data edit | It is cleanup, not a check: the FK forces the order, and the business reset remains the supported finish; the doc says so |
| Reader confusion at a Part 5 with one check | Part 5's intro explains that the payout reads follow QA24-12; Part 6's heading names the Harvest payouts |

---

## 10. Done when

- [x] Confirmation run complete; every §3 figure confirmed or the plan corrected. — `b1a6528`; no corrections.
- [x] All edits in §4 applied; version **v3.24**; correction items 30–34 present. — `49dbef9`.
- [x] §7's greps clean (or every remaining hit is a labelled historical note). — G3 clean; G1/G2 hits are the labelled 1 Dec box, literal counts, and captured copy.
- [x] Cold read of Parts 5–6 + §16 passes. — plus 19 figure / 12 capture checks.
- [x] QA24-13's ₱650, QA24-14's tiles, QA24-28's 14/₱4,040/9 unchanged. — confirmed.
- [x] Evidence folder named in the doc; the 1 December boxes labelled as the v3.23 run. — confirmed.
