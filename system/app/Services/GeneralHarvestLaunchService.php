<?php
declare(strict_types=1);

/* ==============================================================
 *  GeneralHarvestLaunchService — Phase 26F, the launch
 *
 *  "Enabling" must be impossible to do half-way (plan §8):
 *
 *      install()   seed → arm at N0 = 0, never the switch (F-B/C)
 *      enable()    seed (if needed) → arm; the caller writes the
 *                  switch LAST (F-A/C, the 0 → 1 toggle)
 *      launch()    seed → arm → enable in one transaction (the CLI)
 *
 *  The arm itself is Phase 21C's: it records `N₀`, freezes the ladder,
 *  writes one `baseline` row per complete block and moves no money
 *  (P26F-T7). This service exists only to make the **order** safe: a
 *  board must never be `enabled = 1` with `armed_at IS NULL`, and a
 *  fresh install must never be left unarmed (D-26-2 = C).
 *
 *  One transaction.  `enable()` joins the caller's transaction (the
 *  settings save opens it before `applySection()`); `install()` and
 *  `launch()` open their own. Every step refuses before writing or
 *  throws, so the caller's rollback is all that is needed (P26F-T2/T3).
 *
 *  Refusals are the arm's ones (`enabled`, `armed`, `unseeded`,
 *  `invalid_ladder`, `not_gapless`, `legacy_gate`) plus:
 *
 *      seed_blocked  a non-empty queue with no baseline: a web launch
 *                    never seeds over it; run the CLI --force first
 *      not_empty     a fresh install must arm at N0 = 0 (any row means
 *                    this is not a fresh board)
 *      superadmin    D-26-1 = A: only a superadmin may arm
 *
 *  Nothing here writes a `credited` award, a wallet movement or a
 *  ledger row; `wallet_reconcile.php` is untouched by a launch.
 * ============================================================== */

final class GeneralHarvestLaunchService
{
    /** The audit meta's `via` for a fresh install's launch (plan §8.1). */
    public const VIA_INSTALL = 'install';

    /** The audit meta's `via` for the 0 → 1 settings toggle. */
    public const VIA_SETTINGS = 'settings-toggle';

    /** The audit meta's `via` for `bin/general_harvest_launch.php`. */
    public const VIA_CLI = 'cli-launch';

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? db();
    }

    /* ----------------------------------------------------------
     *  The three entry points
     * ---------------------------------------------------------- */

    /**
     * A fresh install's launch: seed the empty queue, arm at `N₀ = 0`,
     * and **never** touch the switch.
     *
     * The installer calls this after `install.sql` has been imported and
     * before it reports success (P26F-B-T1). Any queue row, an invalid
     * ladder or an already-armed board refuses the whole install step
     * (P26F-B-T2): an install never arms over a queue and never arms
     * twice.
     *
     * @param array<string, mixed>|null $actor
     * @return array<string, mixed>
     * @throws GeneralHarvestException
     */
    public function install(string $channel = 'cli', ?array $actor = null): array
    {
        return $this->run(
            false,
            $actor,
            $channel === 'web' ? 'web' : 'cli',
            self::VIA_INSTALL,
            false,
            true
        );
    }

    /**
     * The toggle's step (F-A/F-C): seed if needed, arm, and return. The
     * caller writes `general_harvest_enabled = 1` **last**, inside the
     * same transaction, so a failure before it leaves the stream off.
     *
     * The board must still be unarmed; the controller only calls this on
     * a `0 → 1` transition with an unarmed board (P26F-A-T2). A second
     * caller races into `armed` and writes nothing (P26F-T13).
     *
     * @param array<string, mixed>|null $actor
     * @return array<string, mixed>
     * @throws GeneralHarvestException
     */
    public function enable(?array $actor = null, string $trigger = 'web'): array
    {
        return $this->run(
            false,
            $actor,
            $trigger === 'cli' ? 'cli' : 'web',
            self::VIA_SETTINGS,
            false,
            false
        );
    }

    /**
     * The CLI launch: seed → arm → switch on, one transaction.
     *
     * `--dry-run` computes the same numbers and writes nothing, so the
     * operator sees `N₀`, the baseline rows and the excluded amount
     * before the one irreversible press (plan §8.1, P26F-T8).
     *
     * @param array<string, mixed>|null $actor
     * @return array<string, mixed>
     * @throws GeneralHarvestException
     */
    public function launch(?array $actor = null, string $trigger = 'cli', bool $dryRun = false): array
    {
        return $this->run(
            true,
            $actor,
            $trigger === 'web' ? 'web' : 'cli',
            self::VIA_CLI,
            $dryRun,
            false
        );
    }

    /* ----------------------------------------------------------
     *  Internals
     * ---------------------------------------------------------- */

    /**
     * The one implementation behind all three entry points.
     *
     * The order is fixed: seed (if needed) → arm → the caller's switch.
     * A dry run takes the same decisions and writes nothing. The seed
     * lock is held across the arm, so two operators cannot interleave a
     * seed and an arm (plan §8.1 rule 6); the arm keeps its own lock.
     *
     * @param array<string, mixed>|null $actor
     * @return array<string, mixed>
     * @throws GeneralHarvestException
     */
    private function run(
        bool $writeEnabled,
        ?array $actor,
        string $trigger,
        string $via,
        bool $dryRun,
        bool $installMode
    ): array {
        $queue = new HarvestQueue($this->pdo);
        $board = GeneralHarvestBoard::state($this->pdo);

        /* A launch is one event. Once a baseline exists there is no
         * re-arm — only a business reset re-opens the board. */
        if ($board['armed']) {
            throw GeneralHarvestException::armed($board['armed_at']);
        }

        if ($installMode) {
            $queued = $this->queueCount();

            if ($queued > 0) {
                throw GeneralHarvestException::notEmpty($queued);
            }
        }

        /* A web launch never seeds over a non-empty unseeded queue: the
         * old rows need the CLI's reviewed --force first (P26F-T6). */
        if (!$queue->seeded() && $this->queueCount() > 0) {
            throw GeneralHarvestException::seedBlocked($this->queueCount());
        }

        if ($dryRun) {
            $service = new GeneralHarvestService($this->pdo);

            if ($queue->seeded()) {
                return $this->answer(
                    $service->arm(true, $actor, $trigger, $via),
                    null,
                    true,
                    $this->enabledSetting(),
                    null
                );
            }

            /* An unseeded launch seeds before it arms. The preview must
             * name the queue the seed would create (N0) without writing,
             * so it computes the seed preview first and then asks the arm
             * for the rows/excluded numbers of that hypothetical queue. */
            $seedPreview = $queue->seed(true);

            if (($seedPreview['ok'] ?? false) !== true) {
                throw GeneralHarvestException::state(
                    'The launch could not preview the seed: '
                        . (string) ($seedPreview['message'] ?? 'the seed refused.')
                );
            }

            $n    = (int) ($seedPreview['members'] ?? 0);
            $plan = $service->preview($n);

            $arm = [
                'armed'     => false,
                'dry_run'   => true,
                'n'         => $n,
                'rows'      => $plan['rows'],
                'excluded'  => $plan['excluded'],
                'per_level' => $plan['per_level'],
                'amounts'   => $plan['amounts'],
                'preview'   => $plan['preview'],
                'armed_at'  => null,
                'audit_id'  => null,
            ];

            return $this->answer($arm, $seedPreview, true, $this->enabledSetting(), null);
        }

        if (!$this->acquireSeedLock()) {
            throw GeneralHarvestException::state(
                'Another Harvest seed or launch holds the ' . HarvestQueue::SEED_LOCK
                    . ' lock; nothing was written.'
            );
        }

        $owns = !$this->pdo->inTransaction();

        if ($owns) {
            $this->pdo->beginTransaction();
        }

        try {
            $seedResult = null;

            if (!$queue->seeded()) {
                $seedResult = $queue->seed(false, false, false, $actor);

                if (($seedResult['ok'] ?? false) !== true) {
                    if ((string) ($seedResult['refused'] ?? '') === 'not_empty') {
                        throw GeneralHarvestException::seedBlocked($this->queueCount());
                    }

                    throw GeneralHarvestException::state(
                        'The launch could not seed the queue: '
                            . (string) ($seedResult['message'] ?? 'the seed refused.') . ' Nothing was written.'
                    );
                }

                if (!$queue->seeded()) {
                    throw GeneralHarvestException::unseeded(null);
                }
            }

            if ($installMode && $this->queueCount() > 0) {
                throw GeneralHarvestException::notEmpty($this->queueCount());
            }

            $arm = (new GeneralHarvestService($this->pdo))->arm(false, $actor, $trigger, $via);

            if ($installMode && (int) $arm['n'] !== 0) {
                throw GeneralHarvestException::notEmpty((int) $arm['n']);
            }

            $settingsAudit = null;

            if ($writeEnabled) {
                $this->writeSwitch();

                $settingsAudit = AuditLog::record([
                    'action'       => 'settings.update',
                    'actor_id'     => $actor === null ? null : (int) ($actor['id'] ?? 0),
                    'actor_role'   => $actor === null ? 'system' : (string) ($actor['role'] ?? 'admin'),
                    'subject_type' => 'settings',
                    'subject_id'   => null,
                    'meta'         => [
                        'section' => 'commissions-general-harvest',
                        'changes' => [
                            GeneralHarvestLevel::ENABLED_KEY => ['from' => '0', 'to' => '1'],
                        ],
                        'via' => $via,
                    ],
                ], $this->pdo);
            }

            if ($owns) {
                $this->pdo->commit();
            }

            return $this->answer(
                $arm,
                $seedResult,
                false,
                $writeEnabled ? true : $this->enabledSetting(),
                $settingsAudit
            );
        } catch (Throwable $e) {
            if ($owns && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        } finally {
            $this->releaseSeedLock();
        }
    }

    /**
     * The launch's public shape (plan §8.1): `{ok, refused, reason,
     * seeded, armed, n, rows, excluded, enabled}`. A refusal throws
     * `GeneralHarvestException` with its machine-readable reason, so a
     * caller that needs the array shape catches it and reads `reason`.
     *
     * @param array<string, mixed> $arm
     * @param array<string, mixed>|null $seed
     * @return array<string, mixed>
     */
    private function answer(array $arm, ?array $seed, bool $dryRun, bool $enabled, ?int $settingsAudit): array
    {
        return [
            'ok'                => true,
            'refused'           => null,
            'reason'            => null,
            'dry_run'           => $dryRun,
            'seeded'            => true,
            'seeded_rows'       => (int) ($seed['inserted'] ?? 0),
            'seeded_members'    => (int) ($seed['members'] ?? 0),
            'armed'             => !$dryRun,
            'n'                 => (int) ($arm['n'] ?? 0),
            'rows'              => (int) ($arm['rows'] ?? 0),
            'excluded'          => (float) ($arm['excluded'] ?? 0.0),
            'per_level'         => (array) ($arm['per_level'] ?? []),
            'preview'           => (array) ($arm['preview'] ?? []),
            'enabled'           => $enabled,
            'armed_at'          => $dryRun ? null : ($arm['armed_at'] ?? null),
            'audit_id'          => $dryRun ? null : ($arm['audit_id'] ?? null),
            'settings_audit_id' => $settingsAudit,
        ];
    }

    /** The queue length `N`, read on this service's connection. */
    private function queueCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM harvest_queue')->fetchColumn();
    }

    /** `general_harvest_enabled`, read through this service's connection. */
    private function enabledSetting(): bool
    {
        try {
            $statement = $this->pdo->prepare(
                'SELECT value FROM settings WHERE key_name = ? LIMIT 1'
            );
            $statement->execute([GeneralHarvestLevel::ENABLED_KEY]);
            $value = $statement->fetchColumn();
        } catch (Throwable) {
            return false;
        }

        return in_array(
            strtolower(trim((string) $value)),
            ['1', 'true', 'yes', 'on'],
            true
        );
    }

    /**
     * The caller's last write (plan §8.1 rule 2): the switch goes on only
     * after the arm has committed its baseline inside the same
     * transaction. Written through this connection, never `setting_set()`,
     * so the installer can launch a schema other than the app's own.
     */
    private function writeSwitch(): void
    {
        $this->pdo->prepare(
            'INSERT INTO settings (key_name, value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE value = ?'
        )->execute([GeneralHarvestLevel::ENABLED_KEY, '1', '1']);

        setting_cache_clear();
    }

    /**
     * Take the seed lock for the whole launch. `seed()` itself re-enters
     * the same session lock (MySQL 5.7+ counts it), so the arm cannot
     * land between another operator's seed and this one.
     */
    private function acquireSeedLock(): bool
    {
        try {
            $statement = $this->pdo->prepare('SELECT GET_LOCK(?, ?)');
            $statement->execute([HarvestQueue::SEED_LOCK, HarvestQueue::SEED_LOCK_TIMEOUT]);

            return (int) $statement->fetchColumn() === 1;
        } catch (Throwable) {
            return true;
        }
    }

    /** Release the launch's seed lock (best effort; it dies with the connection). */
    private function releaseSeedLock(): void
    {
        try {
            $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([HarvestQueue::SEED_LOCK]);
        } catch (Throwable) {
            /* nothing to do */
        }
    }
}
