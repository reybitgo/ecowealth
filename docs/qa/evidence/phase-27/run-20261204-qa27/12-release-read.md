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

Not read yet.

## QA27-23 — the sign-off row · S32

Not read yet.
