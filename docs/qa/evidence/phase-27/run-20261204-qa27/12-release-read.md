# QA27-21 … 23 — the release reads

| | |
|---|---|
| Slices | S30 (QA27-21), then S31 (QA27-22) and S32 (QA27-23) |
| Run | `run-20261204-qa27` |
| Read on | 2026-12-05 |
| Build under test | `23f0115` |
| Schema | `ecowealth_sneat_qa27` (this slice queries no schema) |
| Working directory | `C:\laragon\www\ecowealth\system` |

Read-only: §5 reads the badge, the tag and the signed row. No code, no database and no document is
changed by these slices.

## QA27-21 — `APP_PHASE` is 27 · S30

```
START 2026-12-05T09:36:30+08:00
$ php -r "require 'app/config.php'; echo APP_PHASE;"
27
EXIT:0
END 2026-12-05T09:36:31+08:00
```

The badge reads **27**. The constant is defined once, at `app/config.php:39`:

```
$ grep -n "define('APP_PHASE'" app/config.php
39:defined('APP_PHASE') || define('APP_PHASE', 27);
EXIT:0
```

Part 2 already asserted the same value: S10's `TeamHarvestRelease` ran 4 / 4 in `11-release.txt`,
whose header states `phase 27` and whose first line is **P27E-T1 APP_PHASE is 27 in config and in
every phase-badge guard**. This run is the direct read §5 asks for.

The tree is `23f0115` and `git status --short` was empty before and after the read: the check wrote
nothing.

**QA27-21 — Pass.**

## QA27-22 — the tag · S31

```
START 2026-12-05T09:40:40+08:00
$ git tag -l p27e-release
p27e-release
EXIT:0
$ git log --oneline -1 p27e-release
c8d031d docs(phase-27): record the release, its QA row and the tag
EXIT:0
$ git status --short
EXIT:0
END 2026-12-05T09:40:42+08:00
```

The tag is present and resolves to `c8d031dc49e3a07a1bfd3cb17318a73eb66c0dd6`, committed `2026-12-04
09:51:58 +0800`. Its subject is `docs(phase-27): record the release, its QA row and the tag` and its
body opens **27E releases the copy pass:** — the phase the tag is named for, `p27e-release`. It is one
of five phase tags, and the four earlier ones are in its history:

```
$ git tag -l 'p27*'
p27a-decisions
p27b-copy
p27c-docs
p27d-qa
p27e-release
$ git merge-base --is-ancestor p27a-decisions p27e-release   # ditto b, c, d
EXIT:0
```

The tagged commit is the record itself: nine files, eight under `docs/` plus `system/README.md`, all
documentation.

`git status --short` printed nothing: the working tree has **zero** entries, so nothing —
documentation or otherwise — is uncommitted and nothing under `system/` is modified. The guide's rule
for this check is that the working tree's only entries are documentation files and that anything under
`system/` is a finding; an empty tree satisfies it with nothing to classify, and no finding arose.

Everything the run has produced is committed. HEAD is `0bd6e29` (S30's evidence commit, docs-only),
not the tag: the tag sits at `c8d031d` and HEAD is the run's own trail past it, which is the build
deviation `00-environment.txt` already records. Two commits in that range are not `docs(qa): …` —
`a96aac9` (the 27E gate close, which edits three `tests/Cases/*ReleaseTest.php` files and
`smoke.ps1`) and S27's follow-up `f86e375` (the General Harvest `progress` read, recorded as a finding
fixed outside the slice) — and both are committed, which is why the tree is clean. The build under
test is unchanged from S30.

**QA27-22 — Pass.**

## QA27-23 — the sign-off row · S32

```
START 2026-12-05T09:46:04+08:00
$ git rev-parse --short HEAD
80aab9e
$ git status --short
$ sha256sum docs/qa/sign-off-sheet.md
cdb090c39ff6ea8dde1a999c92cbe2cce9e3f14a53ed2009fb56b1a951d2bc70
$ grep -nF '## 27. Phase 27' docs/qa/sign-off-sheet.md
1750:## 27. Phase 27 — Team Harvest copy pass (sections A–E of the Phase 27 pack)
$ grep -nF '| Phase 27 |' docs/qa/sign-off-sheet.md
line 1889 (one decision row, 1411 bytes)

--- the 27 section (lines 1750-1810) ---
  [ OK ] heading: Phase 27 - Team Harvest copy pass
  [ OK ] sections A-E, 23 checks, released at 27E (2026-12-04)
  [ OK ] D-27-1 = A, the sentences not the labels
  [ OK ] D-27-2 = A, no ladder freeze
  [ OK ] both decisions signed 2026-12-03
  [ OK ] summary: 23 automated executed
  [ OK ] summary: passed / failed / blocked 23 / 0 / 0
  [ OK ] summary: 0 defects
  [ OK ] summary: Approved, signed at 27E 2026-12-04
  [INFO] group rows ticked Pass: 6 of 6

--- the final-decision row (line 1889) ---
  [ OK ] Phase 27 row is Yes
  [ OK ] row cites D-27-1 = A
  [ OK ] row cites D-27-2 = A
  [ OK ] row names p27e-release
  [ OK ] green: copy guard 4 / 4
  [ OK ] green: member view 19 / 19
  [ OK ] green: admin view 23 / 23
  [ OK ] green: settings page 10 / 10
  [ OK ] green: queue 32 / 32
  [ OK ] green: deletion guard 2 / 2
  [ OK ] green: release 4 / 4
  [ OK ] countersigned 2026-12-04 (lead)

facts: 22 OK, 0 missing

$ sha256sum docs/qa/sign-off-sheet.md   # after the read
cdb090c39ff6ea8dde1a999c92cbe2cce9e3f14a53ed2009fb56b1a951d2bc70
sheet unchanged: yes
$ git status --short -- docs/qa/sign-off-sheet.md
EXIT:0
END 2026-12-05T09:46:11+08:00
```

The row exists once, at `docs/qa/sign-off-sheet.md:1889` — the last of §21's final-decision rows — with
the phase cell **Phase 27** and the decision cell **☑ Yes ☐ No**. Its note opens **Team Harvest copy
pass, 27A–27E complete; released at 27E.**, cites both decisions with their values and dates —
**D-27-1 = A** (the sentences, not the labels) and **D-27-2 = A** (no ladder freeze), both signed
2026-12-03 — and states the rule the pass exists for: the copy names a paid package and the activation
approval on every Team gate surface, `TeamHarvestCopyTest` red on the 26H tree and green now, the
label, the value `3` and the range `1–10` unchanged.

All seven green totals the guide names are in that row: copy guard **4 / 4**, member view **19 / 19**,
admin view **23 / 23**, settings page **10 / 10**, queue **32 / 32**, deletion guard **2 / 2** and
`TeamHarvestRelease` **4 / 4**, with `TeamHarvestConfiguration` **25 / 25** and the bundle check,
`wallet_reconcile` and the doctor all at exit 0. The row also names every phase tag (`p27a-decisions` …
`p27e-release`), `APP_PHASE` 27 as the five guards assert it, the QA27-M1 eight-screen read at 27E on
`ecowealth_sneat_qa27` with its `manual-read-20261204.txt` transcript, and closes **Countersigned
2026-12-04 (lead).**

§27 above it is the phase's own page and agrees with the row: **sections A–E, 23 checks, released at 27E
(2026-12-04)**, the same two decisions and the same 2026-12-03 signatures, all six check-group rows
ticked **☑ Pass** (QA27-01…08, 09…12, 13…18, 19…20, QA27-M1, 21…23), and a summary block of **23
automated checks executed**, **23 / 0 / 0** passed / failed / blocked, **0** defects and **☑ Approved**
signed at 27E, 2026-12-04.

Cross-check against this run: the seven totals are the seven groups Part 2 ran on this machine — S02
4 / 0, S03 19 / 0, S04 23 / 0, S06 10 / 0, S07 32 / 0, S08 2 / 0 and S10 4 / 0, every one `EXIT:0` —
so the signed figures match the build under test and not only the phase pack's own transcripts
(`09-release.txt` and the rest under `evidence/phase-27/`, which are the files the row cites).

Read-only held: the sheet's sha256 is the same before and after the read (`cdb090c3…`), and `git status
--short -- docs/qa/sign-off-sheet.md` printed nothing. HEAD was `80aab9e` (S31's evidence commit) and
the tree was clean at both ends; no byte of the sheet, no code, no database row and no other document
was written by this slice. One placement note for the lead, not a finding: the row sits after Phase 24's
and before Phase 26's in §21's table, a quirk of the append that leaves its content unaffected.

**QA27-23 — Pass.**
