<?php
declare(strict_types=1);

/* ==============================================================
 *  GeneralHarvestException — a General Harvest rule was broken
 *  (plan §6 Phase 21C, §12.6, §14.3, §14.12)
 *
 *  Same shape as TeamHarvestException and RoyaltyException: a
 *  machine-readable `reason` plus a message the caller may render as-is.
 *  The arm job throws only for a state it must refuse — the stream on,
 *  the board already armed, the queue unseeded or not gapless, a ladder
 *  that was never priced. A member simply below a threshold is **not**
 *  an exception: that is a normal empty board read (21D).
 *
 *      enabled · armed · unseeded · not_gapless · invalid_ladder · state
 *
 *  `state()` is the catch-all the later phases use for the anomaly codes
 *  of §14.12 (`not gapless`, `queue shrank`, `ledger ahead of the queue`,
 *  …); the dedicated factories exist so the arm job can name the exact
 *  refusal without parsing a message.
 *
 *  There is deliberately no repair path: the baseline is irreversible,
 *  so a refusal is always "nothing was written, fix the cause and run it
 *  again" (plan §12.6 Rule 7).
 * ============================================================== */

final class GeneralHarvestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason = 'general_harvest'
    ) {
        parent::__construct($message);
    }

    /**
     * The stream is switched on. Arming while the money could pay would
     * make the baseline depend on the order of two operator actions, so
     * the only working order is configure → arm → enable (§14.3 Rule 3).
     */
    public static function enabled(): self
    {
        return new self(
            'The General Harvest stream is switched on (general_harvest_enabled = 1);'
                . ' switch the stream off before arming (plan §14.3).',
            'enabled'
        );
    }

    /** The board already holds a baseline: arm is a one-time act (§12.6 Rule 1). */
    public static function armed(?string $armedAt = null): self
    {
        $instant = $armedAt === null || $armedAt === ''
            ? 'The General Harvest board is already armed'
            : 'The General Harvest board was already armed on ' . $armedAt;

        return new self(
            $instant . '; there is no --force. The baseline is irreversible —'
                . ' a business reset is the only way to start a new network\'s history (plan §12.6).',
            'armed'
        );
    }

    /**
     * `team_harvest_ledger_since` is empty or not a datetime: the queue
     * has no history, so `N₀` would be meaningless (§14.3 Rule 4).
     */
    public static function unseeded(?string $value = null): self
    {
        $detail = $value === null || trim($value) === ''
            ? 'team_harvest_ledger_since is empty'
            : 'team_harvest_ledger_since is not a valid datetime (' . $value . ')';

        return new self(
            'The Harvest queue is not live (' . $detail . ');'
                . ' run bin/harvest_queue_seed.php before arming (plan §14.3 Rule 4).',
            'unseeded'
        );
    }

    /**
     * `COUNT(*) <> MAX(id)`: a hole would shift every later node, so the
     * arm fails closed and names both numbers (§12.3 Rule 1, D-03).
     */
    public static function notGapless(int $n, int $maxId): self
    {
        return new self(
            sprintf(
                'The Harvest queue is not gapless: COUNT(*) = %d but MAX(id) = %d, so N and the node index disagree.'
                    . ' A hole is out-of-band corruption; restore the queue from a backup before arming (plan D-03).',
                $n,
                $maxId
            ),
            'not_gapless'
        );
    }

    /**
     * A level is priced at zero (or the whole ladder is). All ten levels
     * must be positive because the amounts freeze at the arm (D-23); the
     * message names the level so the operator can fix it on the card.
     */
    public static function invalidLadder(int $level, float $total = 0.0): self
    {
        if ($level < 1) {
            return new self(
                sprintf(
                    'The General Harvest ladder is invalid: the ten amounts total %s, and the arm freezes them for ever.'
                        . ' Price all ten levels on /admin/settings → Commissions before arming (plan §14.3 Rule 5, D-23).',
                    money($total)
                ),
                'invalid_ladder'
            );
        }

        return new self(
            sprintf(
                'Level %d has no amount, and the arm freezes all ten amounts for ever (D-23).'
                    . ' Price every level 1–10 on /admin/settings → Commissions before arming (plan §14.3 Rule 5).',
                $level
            ),
            'invalid_ladder'
        );
    }

    /**
     * The queue was built by the old registration gate: arming it would freeze
     * positions and a baseline the new rule never produced (Phase 26E).
     *
     * The old rows are not patchable in place — reset and reseed, then launch
     * again (spec §5.3). `--legacy` prints the rows without writing anything.
     *
     * @param array<string, int> $reasons reason => count
     */
    public static function legacyGate(int $rows, array $reasons = []): self
    {
        $detail = '';

        if ($reasons !== []) {
            $parts = [];

            foreach ($reasons as $reason => $count) {
                $parts[] = $reason . ' ' . $count;
            }

            $detail = ' (' . implode(', ', $parts) . ')';
        }

        return new self(
            sprintf(
                'The Harvest queue holds %d position(s) that the activation gate would not write%s.'
                    . ' An arm would freeze the old registration order and a wrong baseline as history, so nothing was written.'
                    . ' Report them with bin/harvest_queue_seed.php --legacy, then reset and reseed the queue'
                    . ' in a maintenance window (plan 26E, spec §5.3).',
                $rows,
                $detail
            ),
            'legacy_gate'
        );
    }

    /**
     * D-26-1 = A: only a superadmin may arm the board. The toggle is
     * visible to every admin, but saving `0 → 1` on an unarmed board is
     * the superadmin's signature (Phase 26F, P26F-A-T3/T9).
     */
    public static function superadmin(): self
    {
        return new self(
            'Only a superadmin may launch the General Harvest board: turning the switch on for the first time'
                . ' records the go-live baseline and freezes the ladder (D-26-1). Nothing was changed — ask a'
                . ' superadmin to press it, or use Settings → Harvest go-live.',
            'superadmin'
        );
    }

    /**
     * A non-empty unseeded queue: a web launch never seeds over it. The
     * rows may be an old-rule registration queue, so the operator must
     * review `--legacy` and then the seed's reviewed `--force` (26E).
     */
    public static function seedBlocked(int $queued): self
    {
        return new self(
            sprintf(
                'The Harvest queue already holds %d position(s) but has no baseline, so a launch will not seed over it.',
                $queued
            )
                . ' Run bin/harvest_queue_seed.php --dry-run, review the diff (and --legacy), then --force only'
                . ' after that review. Nothing was written (plan P26F-T6).',
            'seed_blocked'
        );
    }

    /**
     * A fresh install must arm at `N₀ = 0`; any queue row means the board
     * is not fresh, so the install-time launch refuses rather than freeze
     * a history the owner never agreed to (P26F-B-T2).
     */
    public static function notEmpty(int $queued): self
    {
        return new self(
            sprintf(
                'The Harvest queue is not empty (%d position(s)); a fresh install arms at N0 = 0 only.',
                $queued
            )
                . ' Nothing was written. Drop and recreate the schema, or restore a backup before installing'
                . ' again (plan P26F-B-T2, D-26-2).',
            'not_empty'
        );
    }

    /** Any other state violation (a row or a lock the arm cannot represent). */
    public static function state(string $message): self
    {
        return new self($message, 'state');
    }

    /**
     * The audit trail cannot prove the stored ladder is the one the arm
     * froze: a later ladder save moved an amount, or its payload cannot be
     * read. `adoptLadder()` refuses rather than bless a changed ladder.
     */
    public static function ladderUnprovable(string $why): self
    {
        return new self(
            'The ladder cannot be adopted: ' . $why
                . ' Nothing was written. Compare the ten amounts with the audit trail, or start a fresh'
                . ' run — a business reset re-arms the board on the ladder you choose (plan D-23).',
            'ladder_unprovable'
        );
    }

    /** `N < settled_n`: a position vanished since the last settlement (§14.12). */
    public static function queueShrank(int $n, int $settled): self
    {
        return new self(
            sprintf(
                'The Harvest queue shrank: N = %d but settled_n = %d. Positions were deleted under the board.'
                    . ' Restore from a backup before settling again (plan §14.12).',
                $n,
                $settled
            ),
            'queue shrank'
        );
    }

    /** A level's rows exceed `qFor(L, target) + 1` (§14.12). */
    public static function ledgerAheadOfQueue(int $level, int $rows, int $expected): self
    {
        return new self(
            sprintf(
                'The General Harvest ledger is ahead of the queue at level %d: %d rows but the queue fills %d blocks.'
                    . ' A row was written for a block that does not exist yet (plan §14.12).',
                $level,
                $rows,
                $expected
            ),
            'ledger ahead of the queue'
        );
    }

    /** A priced level's rows are fewer than `qFor(L, settled_n) + 1` (§14.12). */
    public static function ledgerBehindSettled(int $level, int $rows, int $expected): self
    {
        return new self(
            sprintf(
                'The General Harvest ledger is behind settled_n at level %d: %d rows but %d blocks are complete.'
                    . ' An interrupted settlement left the prefix incomplete (plan §14.12).',
                $level,
                $rows,
                $expected
            ),
            'ledger behind settled_n'
        );
    }

    /** A settlement was asked to pay a node whose account is not a member (§14.12). */
    public static function notAMember(int $userId): self
    {
        return new self(
            sprintf(
                'General Harvest would pay node holder user %d, but that account is not a member.'
                    . ' The engine pays only role = member rows (plan §14.12).',
                $userId
            ),
            'not a member'
        );
    }
}
