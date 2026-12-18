<?php
declare(strict_types=1);

/* ==============================================================
 *  UplineSupportService — the Upline Support engine (Phase 30C)
 *  (plan §1, §3)
 *
 *  Trigger: one CREDITED package referral commission
 *  (`direct_referral` or `indirect_referral`). The engine takes the
 *  earning upline (`commissions.user_id`) and walks their downline
 *  tree 1..`packages.upline_support_levels`, paying a company-funded
 *  pool at each active level.
 *
 *  Fixed rules:
 *    • pool = rate_pct × triggering commission, rounded half-up to
 *      the centavo in integer centavos
 *    • the pool is split by floor(pool / n); the first `pool mod n`
 *      eligible downlines by lowest user id get one extra centavo
 *    • a downline is eligible when role='member', is_active=1,
 *      member_status='active', package_id IS NOT NULL and has at
 *      least `upline_support_min_directs` active direct members
 *    • no compression: an ineligible downline consumes its level and
 *      the walk continues through it
 *    • no cascade: this service never writes a `commissions` row and
 *      never calls CommissionService::award()
 *    • no backfill: only a commission with a null
 *      `upline_support_processed_at` is processed
 *    • replay safety: the commission stamp, the unique award key and
 *      the wallet idempotency key each stop a second payment
 *    • failure safety: all rows and wallet credits live in the
 *      caller's transaction; a direct call owns its transaction
 *
 *  Phase 30C does not wire this service into CommissionService. It
 *  runs only when called directly (tests and the reconcile command).
 * ============================================================== */

final class UplineSupportService
{
    public const LEVEL_MIN = 1;
    public const LEVEL_MAX = 10;

    /** SQL IN-list chunk size for candidate/direct-count queries. */
    public const CHUNK_SIZE = 500;

    /** Commission types that trigger Upline Support. */
    private const TRIGGER_TYPES = ['direct_referral', 'indirect_referral'];

    /** Savepoint names must be unique when calls nest. */
    private static int $savepointSeq = 0;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? db();
    }

    /* ----------------------------------------------------------
     *  Entry point
     * ---------------------------------------------------------- */

    /**
     * Process one credited package referral commission.
     *
     * Uses the caller's connection and transaction. When called with
     * no active transaction (a direct test call), the service starts
     * one and commits or rolls back the whole pass.
     *
     * @return array{
     *   processed:bool, replayed:bool, total:float,
     *   credited_rows:int, skipped_rows:int,
     *   levels:array<int, array{pool:float, eligible:int, paid:float}>
     * }
     */
    public function onCommissionAward(int $commissionId, ?PDO $pdo = null): array
    {
        $pdo ??= $this->pdo;

        $owns      = !$pdo->inTransaction();
        $savepoint = null;

        if ($owns) {
            $pdo->beginTransaction();
        } else {
            /* Nested caller: keep the pass atomic without rolling back the
             * caller's earlier work. A failure discards every support row,
             * credit and stamp this pass wrote, then the caller handles the
             * exception (and its own retry). */
            $savepoint = 'upline_support_sp_' . (++self::$savepointSeq);
            $pdo->exec('SAVEPOINT ' . $savepoint);
        }

        try {
            $summary = $this->process($commissionId, $pdo);

            if ($owns) {
                $pdo->commit();
            } elseif ($savepoint !== null) {
                $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }

            return $summary;
        } catch (Throwable $e) {
            if ($owns) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } elseif ($savepoint !== null) {
                try {
                    $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                    $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
                } catch (Throwable) {
                    /* The outer transaction is already unusable; let the
                     * original exception surface. */
                }
            }

            throw $e;
        }
    }

    /**
     * The engine proper, inside the already-open transaction.
     *
     * @return array{
     *   processed:bool, replayed:bool, total:float,
     *   credited_rows:int, skipped_rows:int,
     *   levels:array<int, array{pool:float, eligible:int, paid:float}>
     * }
     */
    private function process(int $commissionId, PDO $pdo): array
    {
        /* 1. Lock the commission row. */
        $stmt = $pdo->prepare('SELECT * FROM commissions WHERE id = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([$commissionId]);
        $commission = $stmt->fetch();

        /* 2. Only a credited direct/indirect referral commission runs. */
        if ($commission === false
            || (string) ($commission['status'] ?? '') !== 'credited'
            || !in_array((string) ($commission['type'] ?? ''), self::TRIGGER_TYPES, true)
        ) {
            return $this->emptySummary(false, false);
        }

        /* 3. Replay check: the stamp is the first idempotency guard. */
        if (($commission['upline_support_processed_at'] ?? null) !== null) {
            return $this->summaryFromLedger($commission, $pdo);
        }

        /* 4. Global switch. Off stamps the commission with zero so a
         * later switch-on can never backfill it. */
        if (!$this->settingBool($pdo, 'upline_support_enabled', false)) {
            $this->stamp($pdo, $commissionId, 0);

            return $this->emptySummary(true, false);
        }

        /* 5. Package switch. */
        $packageStmt = $pdo->prepare(
            'SELECT id, name, upline_support_enabled, upline_support_levels,
                    upline_support_min_directs
               FROM packages
              WHERE id = ?
              LIMIT 1'
        );
        $packageStmt->execute([(int) $commission['package_id']]);
        $package = $packageStmt->fetch();

        if ($package === false || (int) ($package['upline_support_enabled'] ?? 0) !== 1) {
            $this->stamp($pdo, $commissionId, 0);

            return $this->emptySummary(true, false);
        }

        /* 6. Ladder: zero-fill 1–10, keep levels 1..levels used. */
        $levelsUsed = max(
            self::LEVEL_MIN,
            min(self::LEVEL_MAX, (int) ($package['upline_support_levels'] ?? 3))
        );
        $minDirects = max(0, min(100, (int) ($package['upline_support_min_directs'] ?? 3)));

        $allRates = Package::uplineSupportLevels((int) $package['id'], $pdo);
        $rates    = [];
        $anyRate  = false;

        for ($level = self::LEVEL_MIN; $level <= $levelsUsed; $level++) {
            $rate = round((float) ($allRates[$level] ?? 0.0), 3);
            $rates[$level] = $rate;

            if ($rate > 0.0) {
                $anyRate = true;
            }
        }

        if (!$anyRate) {
            $this->stamp($pdo, $commissionId, 0);

            return $this->emptySummary(true, false);
        }

        /* 7. Walk the downline tree from the earner for every used level.
         *    Inactive and ineligible members stay in the frontier, so the
         *    walk never compresses and depth is conserved. */
        $earnerId = (int) $commission['user_id'];
        $frontier = [$earnerId];
        $visited  = [$earnerId => true];
        $byLevel  = [];

        for ($level = self::LEVEL_MIN; $level <= $levelsUsed; $level++) {
            if ($frontier === []) {
                break;
            }

            $found = $this->childrenOf($frontier, $pdo);
            $candidates = [];
            $next = [];

            foreach ($found as $member) {
                $memberId = (int) $member['id'];

                if ($memberId <= 0 || isset($visited[$memberId])) {
                    continue;
                }

                $visited[$memberId] = true;
                $candidates[]       = $member;
                $next[]             = $memberId;
            }

            $byLevel[$level] = $candidates;
            $frontier        = $next;
        }

        /* 8. Evaluate and pay each active level. */
        $baseCents      = (int) round((float) $commission['amount'] * 100);
        $earnerUsername = $this->username($earnerId, $pdo);
        $packageName    = (string) ($package['name'] ?? 'Package');

        $totalCents   = 0;
        $creditedRows = 0;
        $skippedRows  = 0;
        $summaryLevels = [];

        for ($level = self::LEVEL_MIN; $level <= $levelsUsed; $level++) {
            $rate      = $rates[$level] ?? 0.0;
            $poolCents = $rate > 0.0 ? self::poolCents($baseCents, $rate) : 0;
            $candidates = $byLevel[$level] ?? [];

            $eligibleCount = 0;
            $paidCents     = 0;

            if ($rate > 0.0 && $candidates !== []) {
                $candidateIds = array_map(static fn (array $m): int => (int) $m['id'], $candidates);
                $directCounts = $this->activeDirectCounts($candidateIds, $pdo);

                /** @var array<int, array{eligible:bool, reason:string}> $decisions */
                $decisions = [];
                $eligible  = [];

                foreach ($candidates as $candidate) {
                    $candidateId = (int) $candidate['id'];
                    $isActive    = (int) ($candidate['is_active'] ?? 0) === 1
                        && (string) ($candidate['member_status'] ?? '') === 'active'
                        && ($candidate['package_id'] ?? null) !== null;

                    if (!$isActive) {
                        $decisions[$candidateId] = ['eligible' => false, 'reason' => 'inactive'];
                        continue;
                    }

                    $hasDirects = (int) ($directCounts[$candidateId] ?? 0);

                    if ($minDirects > 0 && $hasDirects < $minDirects) {
                        $decisions[$candidateId] = [
                            'eligible' => false,
                            'reason'   => 'needs ' . $minDirects . ' active directs (has ' . $hasDirects . ')',
                        ];
                        continue;
                    }

                    $decisions[$candidateId] = ['eligible' => true, 'reason' => ''];
                    $eligible[]              = $candidate;
                }

                $eligibleCount = count($eligible);

                /* A zero pool writes no rows for this level. */
                if ($poolCents > 0) {
                    usort($eligible, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);

                    $ordered = $candidates;
                    usort($ordered, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);

                    $n         = count($eligible);
                    $share     = $n > 0 ? intdiv($poolCents, $n) : 0;
                    $remainder = $n > 0 ? $poolCents % $n : 0;

                    $indexOf = [];

                    foreach ($eligible as $index => $member) {
                        $indexOf[(int) $member['id']] = $index;
                    }

                    foreach ($ordered as $candidate) {
                        $candidateId = (int) $candidate['id'];
                        $decision    = $decisions[$candidateId];
                        $awardBase   = [
                            'source_commission_id' => (int) $commission['id'],
                            'earner_id'            => $earnerId,
                            'user_id'              => $candidateId,
                            'package_id'           => (int) $package['id'],
                            'level'                => $level,
                            'base_amount'          => self::money($baseCents),
                            'rate_pct'             => self::rate($rate),
                            'pool_amount'          => self::money($poolCents),
                        ];

                        if (!$decision['eligible']) {
                            UplineSupportAward::create($awardBase + [
                                'amount' => '0.00',
                                'status' => UplineSupportAward::STATUS_SKIPPED,
                                'reason' => $decision['reason'],
                            ], $pdo);
                            $skippedRows++;
                            continue;
                        }

                        $index      = $indexOf[$candidateId] ?? 0;
                        $shareCents = $share + ($index < $remainder ? 1 : 0);

                        if ($shareCents <= 0) {
                            UplineSupportAward::create($awardBase + [
                                'amount' => '0.00',
                                'status' => UplineSupportAward::STATUS_SKIPPED,
                                'reason' => 'share rounds to zero',
                            ], $pdo);
                            $skippedRows++;
                            continue;
                        }

                        $awardId = UplineSupportAward::create($awardBase + [
                            'amount' => self::money($shareCents),
                            'status' => UplineSupportAward::STATUS_CREDITED,
                            'reason' => null,
                        ], $pdo);

                        $movement = (new WalletService($pdo))->credit(
                            $candidateId,
                            self::money($shareCents),
                            UplineSupportAward::REF_TYPE,
                            $awardId,
                            $this->note($packageName, $level, $earnerUsername),
                            true
                        );

                        $ledgerId = (int) ($movement['ledger_id'] ?? 0);

                        if ($ledgerId <= 0 || !UplineSupportAward::linkLedger($awardId, $ledgerId, $pdo)) {
                            throw new RuntimeException(sprintf(
                                'Upline Support award #%d could not be linked to its wallet movement.',
                                $awardId
                            ));
                        }

                        /* The recipient's own earnings statement reads this
                         * ledger, and their wallet credit has already bumped
                         * their wallet pages; bump the statement too. */
                        Live::touchEarnings($candidateId);

                        $creditedRows++;
                        $paidCents  += $shareCents;
                        $totalCents += $shareCents;
                    }
                }
            }

            $summaryLevels[$level] = [
                'pool'     => round($poolCents / 100, 2),
                'eligible' => $eligibleCount,
                'paid'     => round($paidCents / 100, 2),
            ];
        }

        /* 9. Stamp the commission with the credited total. */
        $this->stamp($pdo, $commissionId, $totalCents);

        /* 10. Summary. */
        return [
            'processed'     => true,
            'replayed'      => false,
            'total'         => round($totalCents / 100, 2),
            'credited_rows' => $creditedRows,
            'skipped_rows'  => $skippedRows,
            'levels'        => $summaryLevels,
        ];
    }

    /* ----------------------------------------------------------
     *  Reconcile
     * ---------------------------------------------------------- */

    /**
     * Prove the award ledger, the wallet credits and the commission
     * stamps agree. Read-only; never repairs.
     *
     * @return array{ok:bool, checked:int, problems:list<string>}
     */
    public function reconcile(): array
    {
        $pdo      = $this->pdo;
        $problems = [];
        $checked  = 0;

        try {
            $checked = (int) $pdo->query('SELECT COUNT(*) FROM upline_support_awards')->fetchColumn();

            /* 1. Sum of credited awards = sum of upline_support credits. */
            $awardCents = (int) round((float) $pdo->query(
                "SELECT COALESCE(SUM(amount), 0)
                   FROM upline_support_awards
                  WHERE status = 'credited'"
            )->fetchColumn() * 100);
            $ledgerCents = (int) round((float) $pdo->query(
                "SELECT COALESCE(SUM(amount), 0)
                   FROM ewallet_ledger
                  WHERE ref_type = 'upline_support' AND type = 'credit'"
            )->fetchColumn() * 100);

            if ($awardCents !== $ledgerCents) {
                $problems[] = sprintf(
                    'credits_total / ledger_total: credited Upline Support awards total %s but upline_support ledger credits total %s.',
                    self::money($awardCents),
                    self::money($ledgerCents)
                );
            }

            /* 2a. Every credited award has its matching ledger credit. */
            $missingStmt = $pdo->query(
                "SELECT a.id, a.user_id, a.amount, a.ledger_id
                   FROM upline_support_awards a
                   LEFT JOIN ewallet_ledger l
                     ON l.id = a.ledger_id
                    AND l.ref_type = 'upline_support'
                    AND l.ref_id = a.id
                    AND l.type = 'credit'
                    AND l.user_id = a.user_id
                    AND l.amount = a.amount
                  WHERE a.status = 'credited'
                    AND l.id IS NULL
                  ORDER BY a.id"
            );

            foreach ($missingStmt->fetchAll() as $row) {
                $problems[] = sprintf(
                    'missing_ledger: credited Upline Support award #%d (user #%d, %s) has no matching upline_support wallet credit.',
                    (int) $row['id'],
                    (int) $row['user_id'],
                    self::money((int) round((float) $row['amount'] * 100))
                );
            }

            /* 2b. Every upline_support ledger credit has its credited award. */
            $orphanStmt = $pdo->query(
                "SELECT l.id, l.user_id, l.ref_id, l.amount
                   FROM ewallet_ledger l
                   LEFT JOIN upline_support_awards a
                     ON a.id = l.ref_id
                    AND a.status = 'credited'
                    AND a.user_id = l.user_id
                    AND a.amount = l.amount
                  WHERE l.ref_type = 'upline_support'
                    AND l.type = 'credit'
                    AND a.id IS NULL
                  ORDER BY l.id"
            );

            foreach ($orphanStmt->fetchAll() as $row) {
                $problems[] = sprintf(
                    'orphan_ledger: upline_support wallet credit #%d (ref #%s, user #%d) has no matching credited award.',
                    (int) $row['id'],
                    $row['ref_id'] === null ? 'NULL' : (string) (int) $row['ref_id'],
                    (int) $row['user_id']
                );
            }

            /* 3. Every credited award's source commission is stamped and
             *    its upline_support_total equals the sum of its credited
             *    awards. */
            $commissionStmt = $pdo->query(
                "SELECT a.source_commission_id,
                        c.upline_support_processed_at,
                        c.upline_support_total,
                        COALESCE((
                            SELECT SUM(a2.amount)
                              FROM upline_support_awards a2
                             WHERE a2.source_commission_id = a.source_commission_id
                               AND a2.status = 'credited'
                        ), 0) AS credited_sum
                   FROM upline_support_awards a
                   JOIN commissions c ON c.id = a.source_commission_id
                  WHERE a.status = 'credited'
                  GROUP BY a.source_commission_id, c.upline_support_processed_at, c.upline_support_total
                  ORDER BY a.source_commission_id"
            );

            foreach ($commissionStmt->fetchAll() as $row) {
                $commissionId = (int) $row['source_commission_id'];

                if (($row['upline_support_processed_at'] ?? null) === null) {
                    $problems[] = sprintf(
                        'unstamped_commission: commission #%d has credited Upline Support awards but no upline_support_processed_at stamp.',
                        $commissionId
                    );
                }

                $stampedCents = (int) round((float) $row['upline_support_total'] * 100);
                $sumCents     = (int) round((float) $row['credited_sum'] * 100);

                if ($stampedCents !== $sumCents) {
                    $problems[] = sprintf(
                        'commission_total: commission #%d upline_support_total %s does not equal its credited Upline Support awards %s.',
                        $commissionId,
                        self::money($stampedCents),
                        self::money($sumCents)
                    );
                }
            }

            /* 4. No award exists for an unstamped commission. */
            $unstampedStmt = $pdo->query(
                "SELECT a.id, a.source_commission_id
                   FROM upline_support_awards a
                   JOIN commissions c ON c.id = a.source_commission_id
                  WHERE c.upline_support_processed_at IS NULL
                  ORDER BY a.id"
            );

            foreach ($unstampedStmt->fetchAll() as $row) {
                $problems[] = sprintf(
                    'unstamped_award: Upline Support award #%d belongs to commission #%d, which is not stamped processed.',
                    (int) $row['id'],
                    (int) $row['source_commission_id']
                );
            }

            /* 5. No credited award has a null or zero ledger_id. */
            $noLedgerStmt = $pdo->query(
                "SELECT id
                   FROM upline_support_awards
                  WHERE status = 'credited'
                    AND (ledger_id IS NULL OR ledger_id = 0)
                  ORDER BY id"
            );

            foreach ($noLedgerStmt->fetchAll() as $row) {
                $problems[] = sprintf(
                    'missing_ledger_id: credited Upline Support award #%d has a null or zero ledger_id.',
                    (int) $row['id']
                );
            }

            /* 6. No duplicate (source commission, user, level). */
            $duplicateStmt = $pdo->query(
                'SELECT source_commission_id, user_id, level, COUNT(*) AS duplicate_count
                   FROM upline_support_awards
                  GROUP BY source_commission_id, user_id, level
                 HAVING COUNT(*) > 1
                  ORDER BY source_commission_id, user_id, level'
            );

            foreach ($duplicateStmt->fetchAll() as $row) {
                $problems[] = sprintf(
                    'duplicate_award: duplicate (source commission #%d, user #%d, level %d) occurs %d times.',
                    (int) $row['source_commission_id'],
                    (int) $row['user_id'],
                    (int) $row['level'],
                    (int) $row['duplicate_count']
                );
            }
        } catch (Throwable $e) {
            $problems[] = 'Upline Support reconcile could not run: ' . $e->getMessage();
        }

        return [
            'ok'       => $problems === [],
            'checked'  => $checked,
            'problems' => $problems,
        ];
    }

    /* ----------------------------------------------------------
     *  Internals
     * ---------------------------------------------------------- */

    /**
     * The one-level downline query. The result is sorted by id; a
     * frontier above CHUNK_SIZE is split so the IN list stays bounded.
     *
     * @param list<int> $frontier
     * @return list<array<string, mixed>>
     */
    private function childrenOf(array $frontier, PDO $pdo): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $frontier),
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return [];
        }

        $members = [];

        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            $marks = implode(', ', array_fill(0, count($chunk), '?'));
            $stmt  = $pdo->prepare(
                "SELECT id, username, is_active, member_status, package_id
                   FROM users
                  WHERE sponsor_id IN (" . $marks . ")
                    AND role = 'member'
                  ORDER BY id ASC"
            );
            $stmt->execute($chunk);

            foreach ($stmt->fetchAll() as $row) {
                $members[] = $row;
            }
        }

        usort($members, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);

        return $members;
    }

    /**
     * Active direct member count for every candidate, in chunked
     * grouped queries. Missing candidates count as zero.
     *
     * @param list<int> $candidateIds
     * @return array<int, int>
     */
    private function activeDirectCounts(array $candidateIds, PDO $pdo): array
    {
        $ids    = array_values(array_unique(array_filter(
            array_map('intval', $candidateIds),
            static fn (int $id): bool => $id > 0
        )));
        $counts = [];

        foreach ($ids as $id) {
            $counts[$id] = 0;
        }

        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            $marks = implode(', ', array_fill(0, count($chunk), '?'));
            $stmt  = $pdo->prepare(
                "SELECT sponsor_id, COUNT(*) AS active_directs
                   FROM users
                  WHERE sponsor_id IN (" . $marks . ")
                    AND role = 'member'
                    AND is_active = 1
                    AND member_status = 'active'
                    AND package_id IS NOT NULL
                  GROUP BY sponsor_id"
            );
            $stmt->execute($chunk);

            foreach ($stmt->fetchAll() as $row) {
                $counts[(int) $row['sponsor_id']] = (int) $row['active_directs'];
            }
        }

        return $counts;
    }

    /** Read the global switch from this connection (never another DB). */
    private function settingBool(PDO $pdo, string $key, bool $default = false): bool
    {
        try {
            $stmt = $pdo->prepare('SELECT value FROM settings WHERE key_name = ? LIMIT 1');
            $stmt->execute([$key]);
            $value = $stmt->fetchColumn();
            $stmt->closeCursor();

            if ($value === false || $value === null) {
                return $default;
            }

            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
        } catch (Throwable) {
            return $default;
        }
    }

    private function username(int $userId, PDO $pdo): string
    {
        $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $value = $stmt->fetchColumn();

        return $value === false ? '' : (string) $value;
    }

    private function stamp(PDO $pdo, int $commissionId, int $totalCents): void
    {
        $pdo->prepare(
            'UPDATE commissions
                SET upline_support_processed_at = NOW(),
                    upline_support_total = ?
              WHERE id = ?'
        )->execute([self::money($totalCents), $commissionId]);
    }

    /**
     * Summary built from an already-processed commission's award rows.
     * Used by the replay path; no money moves.
     *
     * @param array<string, mixed> $commission
     * @return array{
     *   processed:bool, replayed:bool, total:float,
     *   credited_rows:int, skipped_rows:int,
     *   levels:array<int, array{pool:float, eligible:int, paid:float}>
     * }
     */
    private function summaryFromLedger(array $commission, PDO $pdo): array
    {
        $stmt = $pdo->prepare(
            'SELECT level, status, reason, pool_amount, amount
               FROM upline_support_awards
              WHERE source_commission_id = ?
              ORDER BY level ASC, id ASC'
        );
        $stmt->execute([(int) $commission['id']]);

        $creditedRows = 0;
        $skippedRows  = 0;
        $levels       = [];

        foreach ($stmt->fetchAll() as $row) {
            $level  = (int) $row['level'];
            $status = (string) $row['status'];

            $levels[$level] ??= [
                'pool'     => round((float) $row['pool_amount'], 2),
                'eligible' => 0,
                'paid'     => 0.0,
            ];

            if ($status === UplineSupportAward::STATUS_CREDITED) {
                $creditedRows++;
                $levels[$level]['eligible']++;
                $levels[$level]['paid'] = round($levels[$level]['paid'] + (float) $row['amount'], 2);
            } elseif ($status === UplineSupportAward::STATUS_SKIPPED) {
                $skippedRows++;

                if ((string) ($row['reason'] ?? '') === 'share rounds to zero') {
                    $levels[$level]['eligible']++;
                }
            }
        }

        ksort($levels);

        return [
            'processed'     => false,
            'replayed'      => true,
            'total'         => round((float) $commission['upline_support_total'], 2),
            'credited_rows' => $creditedRows,
            'skipped_rows'  => $skippedRows,
            'levels'        => $levels,
        ];
    }

    /** @return array{processed:bool, replayed:bool, total:float, credited_rows:int, skipped_rows:int, levels:array<int, array{pool:float, eligible:int, paid:float}>} */
    private function emptySummary(bool $processed, bool $replayed): array
    {
        return [
            'processed'     => $processed,
            'replayed'      => $replayed,
            'total'         => 0.0,
            'credited_rows' => 0,
            'skipped_rows'  => 0,
            'levels'        => [],
        ];
    }

    /**
     * Pool in integer centavos, rounded half-up (plan §3.3):
     * base_cents × rate_millis / 100000, with 50000 added before intdiv.
     */
    private static function poolCents(int $baseCents, float $ratePercent): int
    {
        $rateMillis = (int) round($ratePercent * 1000);

        return intdiv($baseCents * $rateMillis + 50000, 100000);
    }

    private function note(string $packageName, int $level, string $earnerUsername): string
    {
        $note = 'Upline Support — ' . $packageName . ' (level ' . $level . ')';

        if ($earnerUsername !== '') {
            $note .= ' — from @' . $earnerUsername;
        }

        return mb_substr($note, 0, 255);
    }

    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private static function rate(float $percent): string
    {
        return number_format($percent, 3, '.', '');
    }
}
