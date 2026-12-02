# D-26-1 — who may arm the General Harvest board

**Decision:** **Option A — superadmin only.**
**Owner:** product owner (`reybitgo`).
**Date:** 2026-12-02.
**Reference:** [`docs/phase-26-general-harvest-launch.md`](../../../phase-26-general-harvest-launch.md) §2.1 and §18.

## What was decided

Turning the stream on (`general_harvest_enabled = 0 → 1`) while the board is **unarmed** requires
`is_superadmin()`. The toggle stays visible to every `admin`; on an unarmed board it renders disabled,
names the reason and links the go-live card.

On an **armed** board the same switch is a pause/resume, not the cut: an `admin` may save it, and it
never re-arms. That keeps the everyday settings page (`admin`) separate from the irreversible money
decision (`superadmin`).

## Options considered

| Option | Who | Why not |
|---|---|---|
| **A (chosen)** | superadmin for the arming transition; any `admin` for pause/resume | — |
| B | any `admin`, with a typed `LAUNCH` phrase and the numbers shown | weaker control: a settings editor could permanently exclude money |
| C | any `admin`, no phrase | rejected: an accidental tick permanently records (and excludes) the network's history |

## Consequences

- 26F implements the guard: P26F-A-T3 and P26F-A-T8 test the refusal for an `admin` and the accepted
  superadmin path; P26F-T9 tests the audit actor.
- 26F's card copy shows the reason and the link before the press; 26H keeps that copy true.
- No code, schema, route, view or test changes at 26A.
