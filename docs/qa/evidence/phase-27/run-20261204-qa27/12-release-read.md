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

Not read yet.
