# D-26-2 — what the cut excludes, and when the launch happens

**Decision:** **Option C.**
**Owner:** product owner (`reybitgo`).
**Date:** 2026-12-02.
**Reference:** [`docs/phase-26-general-harvest-launch.md`](../../../phase-26-general-harvest-launch.md) §2.2, §18 and §18.1. The signed spec text is [`docs/general-harvest.md`](../../../general-harvest.md) §5.1.

## What was decided

- **A fresh install** seeds and arms at `N₀ = 0` with the stream **off**: no baseline row, nothing
  excluded, nothing payable until a human enables the stream. An **upgrade** never arms an existing
  board.
- **A board that is still unarmed** — an upgrade, a restore, a reset — is armed by its **first
  enable**, which runs **seed (if needed) → arm → enable in one transaction**, the switch being the
  last write. The cut is taken at the click: `N₀` is the qualified count at that instant and one
  `baseline` row is written per already-complete block.
- **No installation type is ever left `on + unarmed`**, and seed and arm never run while the stream is
  already on.

The one permanent exclusion is the same in every case: a block complete at `N₀` is `baseline`, is
recorded, and is never paid.

## Why C — the step-0 audit

`harvest_gate_audit.php` (plan P26B-T7, read-only) was run before signing; its output is the evidence
for this decision.

| Copy | Accounts | Active buyers | Would qualify | Queue today | Missing / extra / instant |
|---|---:|---:|---:|---:|---|
| `ecowealth_sneat` (development) | 3 | 0 | 0 | 0 | 0 / 0 / 0 |
| `ecowealth_sneat_test` (accumulated fixture copy) | 19 | 11 | 2 | 2 | 1 / 1 / 1 |

Files: `audit/gate-audit-2026-12-02.json`, `audit/gate-audit-2026-12-02.txt`,
`audit/gate-audit-dev-2026-12-02.txt`.

The two rows are the two installation types, and they want opposite things:

- the development copy is fresh, so `N₀ = 0` is trivial and the install can arm with nothing to
  exclude — option B's strength;
- the accumulated copy already carries an old-rule queue (2 positions, 1 missing member, 1 member the
  new gate would not queue, 1 wrong instant), which cannot be patched (spec §5.3) and must be reset.
  After a reset the board is unarmed, and the next enable has to arm it or the installation sits
  `on + unarmed` while settlement refuses — option A's strength.

A alone leaves an upgraded or reset board without an automatic cut; B alone leaves a reset board able
to be switched on while unarmed. **C is both**, and the order (seed → arm → enable) is already the
order the manual runbook uses.

## Consequences

- 26F implements both halves: the installer step (P26F-B-T1…T6) and the toggle's launch
  (P26F-A-T1…T9), with the shared `GeneralHarvestLaunchService` and the refusals of §8.1.
- The spec's §5.1/§5.2 were rewritten the same day (§5.1 is this policy; §5.2 is demoted to the
  repair/CLI path).
- The cutover for an already-running installation is the reset of plan §11: the audit's "missing",
  "extra" and "instant" counts are read before anything moves.
- The three acknowledgements (shared gate, the D-02 reversal, the reset) are recorded in the plan §18.
