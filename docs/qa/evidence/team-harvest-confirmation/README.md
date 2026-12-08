# Team Harvest confirmation QA — evidence

This folder holds the screenshots, CSVs and notes for
[`../../team-harvest-confirmation.md`](../../team-harvest-confirmation.md).

Create one run folder per run:

```text
docs/qa/evidence/team-harvest-confirmation/run-YYYYMMDD/
```

Use the check ID at the start of every file name (`THC-A1_ladder.png`, `THC-C3_position_queue.png`,
`THC-E2_wallet.png`). Keep the page header, the URL and the account name in the screenshot; they are the
context that makes the evidence usable.

S1, S4 and S5 are setup evidence, not scored checks:

- **S1** — the zeroed reset report (`THC-S1_reset.png`) and the seven Package A codes
  (`THC-S1_codes.png`).
- **S4** — one switch screenshot per card (`THC-S4_<card>.png`), Package A
  (`THC-S4_package_a.png`), and whether General Harvest launched (queue seeded / board armed at N0 = 0).
- **S5** — the 7-member list, the 4-position queue, the Team/General states, R's ₱4,800 wallet, and the
  package/Team/General ledgers (`THC-S5_*.png`).

Write the stream mix, the fixture totals (7 members · 4 queued · 11 paid · 4 skipped / ₱800 · R
₱4,800) and the reset result in `results.md`. A fixture that does not match §1.6 is a **dirty run**, not
a pass.

The required checks are **23** (A1–A5, B1–B4, C1–C3, D1–D4, E1–E3, F1–F2, G1–G2). H1–H4 are optional.
The run's `results.md` is the filled results sheet from §12 of the guide.

Do not place passwords, session tokens or real customer data in this folder.
