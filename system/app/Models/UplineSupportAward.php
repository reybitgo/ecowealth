<?php
declare(strict_types=1);

/* ==============================================================
 *  UplineSupportAward — the Upline Support money ledger (Phase 30C)
 *  (plan §2.3, §3, §4.3, §4.4)
 *
 *  One row per (source commission, recipient, level) decision.
 *  `source_commission_id` is the triggering package referral
 *  commission; `earner_id` is the upline who earned it; `user_id` is
 *  the downline who receives the share; `level` is the downline depth
 *  from the earner (1–10).
 *
 *  Status machine:
 *
 *      credited   the pool share was paid to the recipient's
 *                 withdrawable wallet (ledger_id is set)
 *      skipped    the candidate was ineligible or their share rounded
 *                 to zero (amount 0.00, ledger_id NULL)
 *      voided     reserved for a later reversal; Phase 30C writes none
 *
 *  The unique key (source_commission_id, user_id, level) is the
 *  idempotency anchor. Writes live here and are called by
 *  UplineSupportService only, inside the caller's transaction.
 *
 *  The read API covers the admin ledger (credited and skipped rows,
 *  filters, totals, export rows) and the member statement (credited
 *  rows only, totals, per-level breakdown, export rows). Reads shape
 *  money back to floats; inserts always write exact decimal strings.
 * ============================================================== */

final class UplineSupportAward
{
    public const STATUS_CREDITED = 'credited';
    public const STATUS_SKIPPED  = 'skipped';
    public const STATUS_VOIDED   = 'voided';

    public const STATUSES = [
        self::STATUS_CREDITED,
        self::STATUS_SKIPPED,
        self::STATUS_VOIDED,
    ];

    public const STATUS_LABELS = [
        self::STATUS_CREDITED => 'Credited',
        self::STATUS_SKIPPED  => 'Skipped',
        self::STATUS_VOIDED   => 'Voided',
    ];

    public const LEVEL_MIN = 1;
    public const LEVEL_MAX = 10;

    /** The wallet ledger reference this stream credits. */
    public const REF_TYPE = 'upline_support';

    /**
     * The shared filter shape. `user_id` is used internally for a
     * member-scoped page/export; unknown values fall back to defaults.
     *
     * @var array{user_id:int, status:string, level:string, package_id:string, from:string, to:string, q:string}
     */
    public const FILTER_DEFAULTS = [
        'user_id'    => 0,
        'status'     => '',
        'level'      => '',
        'package_id' => '',
        'from'       => '',
        'to'         => '',
        'q'          => '',
    ];

    /* ----------------------------------------------------------
     *  Reads
     * ---------------------------------------------------------- */

    /** @return array<string, mixed>|null */
    public static function find(int $id, ?PDO $pdo = null): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $pdo  = $pdo ?? db();
        $stmt = $pdo->prepare(self::selectSql() . ' WHERE a.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : self::shape($row);
    }

    /**
     * Every award a triggering commission produced, level then user
     * order. Includes credited, skipped and (future) voided rows.
     *
     * @return list<array<string, mixed>>
     */
    public static function forCommission(int $sourceCommissionId, ?PDO $pdo = null): array
    {
        if ($sourceCommissionId <= 0) {
            return [];
        }

        $pdo  = $pdo ?? db();
        $stmt = $pdo->prepare(
            self::selectSql() . ' WHERE a.source_commission_id = ? ORDER BY a.level ASC, a.user_id ASC, a.id ASC'
        );
        $stmt->execute([$sourceCommissionId]);

        return array_map([self::class, 'shape'], $stmt->fetchAll());
    }

    /**
     * The credited rows of one triggering commission.
     *
     * @return list<array<string, mixed>>
     */
    public static function creditedForCommission(int $sourceCommissionId, ?PDO $pdo = null): array
    {
        return self::forCommissionStatus($sourceCommissionId, self::STATUS_CREDITED, $pdo);
    }

    /**
     * The skipped rows of one triggering commission.
     *
     * @return list<array<string, mixed>>
     */
    public static function skippedForCommission(int $sourceCommissionId, ?PDO $pdo = null): array
    {
        return self::forCommissionStatus($sourceCommissionId, self::STATUS_SKIPPED, $pdo);
    }

    /** @return list<array<string, mixed>> */
    private static function forCommissionStatus(int $sourceCommissionId, string $status, ?PDO $pdo): array
    {
        if ($sourceCommissionId <= 0 || !in_array($status, self::STATUSES, true)) {
            return [];
        }

        $pdo  = $pdo ?? db();
        $stmt = $pdo->prepare(
            self::selectSql()
            . ' WHERE a.source_commission_id = ? AND a.status = ?'
            . ' ORDER BY a.level ASC, a.user_id ASC, a.id ASC'
        );
        $stmt->execute([$sourceCommissionId, $status]);

        return array_map([self::class, 'shape'], $stmt->fetchAll());
    }

    /**
     * The row for one unique-key event, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function forEvent(
        int $sourceCommissionId,
        int $userId,
        int $level,
        ?PDO $pdo = null
    ): ?array {
        if ($sourceCommissionId <= 0 || $userId <= 0 || $level < self::LEVEL_MIN || $level > self::LEVEL_MAX) {
            return null;
        }

        $pdo  = $pdo ?? db();
        $stmt = $pdo->prepare(
            self::selectSql()
            . ' WHERE a.source_commission_id = ? AND a.user_id = ? AND a.level = ? LIMIT 1'
        );
        $stmt->execute([$sourceCommissionId, $userId, $level]);
        $row = $stmt->fetch();

        return $row === false ? null : self::shape($row);
    }

    /**
     * One member's rows, newest first.
     *
     * A member sees only their own credited rows; skipped rows stay in
     * the admin ledger. The optional second argument accepts a filter
     * array or a PDO connection.
     *
     * @param array<string, mixed>|PDO $filtersOrPdo
     * @return list<array<string, mixed>>
     */
    public static function forUser(
        int $userId,
        array|PDO $filtersOrPdo = [],
        ?PDO $pdo = null
    ): array {
        if ($userId <= 0) {
            return [];
        }

        if ($filtersOrPdo instanceof PDO) {
            $pdo     = $filtersOrPdo;
            $filters = [];
        } else {
            $filters = $filtersOrPdo;
        }

        $filters = self::normaliseFilters($filters);
        $pdo     = $pdo ?? db();
        [$where, $params] = self::whereFor($userId, $filters);

        $stmt = $pdo->prepare(
            self::selectSql() . ' WHERE ' . $where . ' ORDER BY a.id DESC'
        );
        $stmt->execute($params);

        return array_map([self::class, 'shape'], $stmt->fetchAll());
    }

    /**
     * Member statement rows. Credited only by default; pass false to
     * include the audit rows (used by an admin member panel).
     *
     * @return list<array<string, mixed>>
     */
    public static function forMember(
        int $userId,
        bool|PDO|null $creditedOrPdo = true,
        ?PDO $pdo = null
    ): array {
        if ($userId <= 0) {
            return [];
        }

        if ($creditedOrPdo instanceof PDO) {
            $pdo      = $creditedOrPdo;
            $credited = true;
        } else {
            $credited = $creditedOrPdo !== false;
        }

        if ($credited) {
            return self::forUser($userId, [], $pdo);
        }

        $pdo  = $pdo ?? db();
        $stmt = $pdo->prepare(self::selectSql() . ' WHERE a.user_id = ? ORDER BY a.id DESC');
        $stmt->execute([$userId]);

        return array_map([self::class, 'shape'], $stmt->fetchAll());
    }

    /**
     * The newest rows across the ledger, for an admin card or a member
     * panel.
     *
     * @return list<array<string, mixed>>
     */
    public static function recent(int $limit = 10, ?PDO $pdo = null): array
    {
        $pdo   = $pdo ?? db();
        $limit = max(1, min(100, $limit));
        $stmt  = $pdo->query(self::selectSql() . ' ORDER BY a.id DESC LIMIT ' . $limit);

        return array_map([self::class, 'shape'], $stmt->fetchAll());
    }

    /**
     * The newest rows for one member (credited only unless asked).
     *
     * @return list<array<string, mixed>>
     */
    public static function recentForUser(
        int $userId,
        int $limit = 10,
        bool $creditedOnly = true,
        ?PDO $pdo = null
    ): array {
        if ($userId <= 0) {
            return [];
        }

        $pdo   = $pdo ?? db();
        $limit = max(1, min(100, $limit));
        $sql   = self::selectSql() . ' WHERE a.user_id = ?';

        if ($creditedOnly) {
            $sql .= " AND a.status = 'credited'";
        }

        $stmt = $pdo->prepare($sql . ' ORDER BY a.id DESC LIMIT ' . $limit);
        $stmt->execute([$userId]);

        return array_map([self::class, 'shape'], $stmt->fetchAll());
    }

    /* ----------------------------------------------------------
     *  Filters, pages and exports
     * ---------------------------------------------------------- */

    /** @return array{user_id:int, status:string, level:string, package_id:string, from:string, to:string, q:string} */
    public static function filterDefaults(): array
    {
        return self::FILTER_DEFAULTS;
    }

    /**
     * Keep only filters the queries understand; an invalid value falls
     * back to "no filter".
     *
     * @param array<string, mixed> $raw
     * @return array{user_id:int, status:string, level:string, package_id:string, from:string, to:string, q:string}
     */
    public static function normaliseFilters(array $raw): array
    {
        $filters = self::FILTER_DEFAULTS;

        $filters['user_id'] = max(0, (int) ($raw['user_id'] ?? 0));

        $status = strtolower(trim((string) ($raw['status'] ?? '')));
        if (in_array($status, self::STATUSES, true)) {
            $filters['status'] = $status;
        }

        $level = trim((string) ($raw['level'] ?? ''));
        if (ctype_digit($level) && (int) $level >= self::LEVEL_MIN && (int) $level <= self::LEVEL_MAX) {
            $filters['level'] = (string) (int) $level;
        }

        $packageId = trim((string) ($raw['package_id'] ?? ''));
        if (ctype_digit($packageId) && (int) $packageId > 0) {
            $filters['package_id'] = (string) (int) $packageId;
        }

        $from = self::date((string) ($raw['from'] ?? ''));
        if ($from !== '') {
            $filters['from'] = $from;
        }

        $to = self::date((string) ($raw['to'] ?? ''));
        if ($to !== '') {
            $filters['to'] = $to;
        }

        $filters['q'] = mb_substr(trim((string) ($raw['q'] ?? '')), 0, 80);

        return $filters;
    }

    /** A valid YYYY-MM-DD date, or '' when the input is not one. */
    private static function date(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
        ) {
            return '';
        }

        return $value;
    }

    /**
     * WHERE clause shared by every read. A non-null `$userId` scopes to
     * that member's credited rows only.
     *
     * @param array{user_id:int, status:string, level:string, package_id:string, from:string, to:string, q:string} $filters
     * @return array{0: string, 1: list<mixed>}
     */
    private static function whereFor(?int $userId, array $filters): array
    {
        $where  = ['1 = 1'];
        $params = [];

        if ($userId !== null) {
            $where[]  = 'a.user_id = ?';
            $params[] = $userId;
            $where[]  = "a.status = 'credited'";

            /* A member scope never widens to skipped/voided rows; an
             * explicit non-credited filter matches nothing. */
            if (($filters['status'] ?? '') !== '' && ($filters['status'] ?? '') !== self::STATUS_CREDITED) {
                $where[] = '1 = 0';
            }
        } else {
            if ((int) ($filters['user_id'] ?? 0) > 0) {
                $where[]  = 'a.user_id = ?';
                $params[] = (int) $filters['user_id'];
            }

            if (($filters['status'] ?? '') !== '') {
                $where[]  = 'a.status = ?';
                $params[] = $filters['status'];
            }
        }

        if (($filters['level'] ?? '') !== '') {
            $where[]  = 'a.level = ?';
            $params[] = (int) $filters['level'];
        }

        if (($filters['package_id'] ?? '') !== '') {
            $where[]  = 'a.package_id = ?';
            $params[] = (int) $filters['package_id'];
        }

        if (($filters['from'] ?? '') !== '') {
            $where[]  = 'a.created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }

        if (($filters['to'] ?? '') !== '') {
            $where[]  = 'a.created_at < ?';
            $params[] = date('Y-m-d', (int) strtotime($filters['to'] . ' +1 day')) . ' 00:00:00';
        }

        $query = trim((string) ($filters['q'] ?? ''));

        if ($query !== '') {
            $like = '%' . like_escape($query) . '%';

            if ($userId === null) {
                $where[] = '(u.username LIKE ? OR u.full_name LIKE ?'
                    . ' OR e.username LIKE ? OR e.full_name LIKE ?'
                    . ' OR s.username LIKE ? OR s.full_name LIKE ?'
                    . ' OR p.name LIKE ? OR c.type LIKE ?'
                    . ' OR CAST(a.source_commission_id AS CHAR) LIKE ?)';
                array_push($params, $like, $like, $like, $like, $like, $like, $like, $like, $like);
            } else {
                $where[] = '(e.username LIKE ? OR e.full_name LIKE ?'
                    . ' OR s.username LIKE ? OR s.full_name LIKE ?'
                    . ' OR c.type LIKE ? OR CAST(a.source_commission_id AS CHAR) LIKE ?)';
                array_push($params, $like, $like, $like, $like, $like, $like);
            }
        }

        return [implode(' AND ', $where), $params];
    }

    /** @param array<string, mixed> $filters */
    public static function countForUser(int $userId, array $filters, ?PDO $pdo = null): int
    {
        return self::countWhere($userId, $filters, $pdo);
    }

    /** @param array<string, mixed> $filters */
    public static function countAdmin(array $filters = [], ?PDO $pdo = null): int
    {
        return self::countWhere(null, $filters, $pdo);
    }

    /** @param array<string, mixed> $filters */
    public static function count(array $filters = [], ?PDO $pdo = null): int
    {
        return self::countWhere(null, $filters, $pdo);
    }

    /** @param array<string, mixed> $filters */
    private static function countWhere(?int $userId, array $filters, ?PDO $pdo): int
    {
        $pdo     = $pdo ?? db();
        $filters = self::normaliseFilters($filters);
        [$where, $params] = self::whereFor($userId, $filters);

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM ' . self::fromSql() . ' WHERE ' . $where
        );
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /** @param array<string, mixed> $filters */
    public static function pageForUser(
        int $userId,
        array $filters,
        Paginator $pager,
        ?PDO $pdo = null
    ): array {
        return self::pageWhere($userId, $filters, $pager, $pdo);
    }

    /** @param array<string, mixed> $filters */
    public static function adminList(array $filters, Paginator $pager, ?PDO $pdo = null): array
    {
        return self::pageWhere(null, $filters, $pager, $pdo);
    }

    /** @param array<string, mixed> $filters */
    public static function select(array $filters, Paginator $pager, ?PDO $pdo = null): array
    {
        return self::pageWhere(null, $filters, $pager, $pdo);
    }

    /** @param array<string, mixed> $filters */
    private static function pageWhere(?int $userId, array $filters, Paginator $pager, ?PDO $pdo): array
    {
        $pdo     = $pdo ?? db();
        $filters = self::normaliseFilters($filters);
        [$where, $params] = self::whereFor($userId, $filters);

        $stmt = $pdo->prepare(
            self::selectSql()
            . ' WHERE ' . $where
            . ' ORDER BY a.id DESC'
            . ' LIMIT ' . (int) $pager->perPage . ' OFFSET ' . (int) $pager->offset
        );
        $stmt->execute($params);

        return array_map([self::class, 'shape'], $stmt->fetchAll());
    }

    /**
     * Every row matching the filters, newest first — the CSV feed.
     *
     * Accepts both calling conventions used by the existing ledgers:
     *   exportRows(?int $userId, array $filters, ?PDO $pdo = null)
     *   exportRows(array $filters = [], ?PDO $pdo = null, ?int $userId = null)
     *
     * A non-null user id scopes to that member's credited rows only.
     *
     * @return list<array<string, mixed>>
     */
    public static function exportRows(
        array|int|null $first = [],
        array|PDO|null $second = null,
        PDO|int|null $third = null
    ): array {
        $userId  = null;
        $filters = [];
        $pdo     = null;

        if (is_array($first)) {
            $filters = $first;

            if ($second instanceof PDO) {
                $pdo = $second;
            }

            if (is_int($third)) {
                $userId = $third;
            }
        } else {
            $userId = is_int($first) ? $first : null;

            if (is_array($second)) {
                $filters = $second;
            } elseif ($second instanceof PDO) {
                $pdo = $second;
            }

            if ($third instanceof PDO) {
                $pdo = $third;
            } elseif (is_int($third)) {
                $userId = $third;
            }
        }

        $pdo     = $pdo ?? db();
        $filters = self::normaliseFilters($filters);

        if ($userId !== null && $userId > 0) {
            $filters['user_id'] = $userId;
        } else {
            $userId = null;
        }

        [$where, $params] = self::whereFor($userId, $filters);

        $stmt = $pdo->prepare(
            self::selectSql() . ' WHERE ' . $where . ' ORDER BY a.id DESC'
        );
        $stmt->execute($params);

        return array_map([self::class, 'shape'], $stmt->fetchAll());
    }

    /* ----------------------------------------------------------
     *  Totals and breakdowns
     * ---------------------------------------------------------- */

    /**
     * One member's credited totals.
     *
     * @return array{count:int, credited:float, this_month:float, last_at:?string}
     */
    public static function totalsForUser(int $userId, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?? db();

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS total_count,
                    COALESCE(SUM(a.amount), 0) AS credited,
                    COALESCE(SUM(CASE WHEN a.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                                      THEN a.amount ELSE 0 END), 0) AS this_month,
                    MAX(a.created_at) AS last_at
               FROM upline_support_awards a
              WHERE a.user_id = ? AND a.status = 'credited'"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch() ?: [];

        return [
            'count'      => (int) ($row['total_count'] ?? 0),
            'credited'   => round((float) ($row['credited'] ?? 0), 2),
            'this_month' => round((float) ($row['this_month'] ?? 0), 2),
            'last_at'    => ($row['last_at'] ?? null) === null ? null : (string) $row['last_at'],
        ];
    }

    /**
     * Alias for callers that name the member scope "member".
     *
     * @return array{count:int, credited:float, this_month:float, last_at:?string}
     */
    public static function totalsForMember(int $userId, ?PDO $pdo = null): array
    {
        return self::totalsForUser($userId, $pdo);
    }

    /**
     * Per-level totals (levels 1–10, always ten rows).
     *
     * `amount` / `count` count credited money and credited rows. `rows`,
     * `skipped` and `credited` expose the audit shape for the admin
     * ledger. A member scope counts that member's credited rows only.
     *
     * @return array<int, array{level:int, amount:float, count:int, credited:int,
     *                          credited_total:float, skipped:int, rows:int}>
     */
    public static function levelBreakdown(?int $userId = null, ?PDO $pdo = null): array
    {
        $pdo    = $pdo ?? db();
        $levels = [];

        for ($level = self::LEVEL_MIN; $level <= self::LEVEL_MAX; $level++) {
            $levels[$level] = [
                'level'          => $level,
                'amount'         => 0.0,
                'count'          => 0,
                'credited'       => 0,
                'credited_total' => 0.0,
                'skipped'        => 0,
                'rows'           => 0,
            ];
        }

        $sql    = "SELECT a.level, a.status, COUNT(*) AS rows_count,
                          COALESCE(SUM(a.amount), 0) AS amount_sum
                     FROM upline_support_awards a
                    WHERE 1 = 1";
        $params = [];

        if ($userId !== null) {
            $sql     .= " AND a.user_id = ? AND a.status = 'credited'";
            $params[] = $userId;
        }

        $stmt = $pdo->prepare($sql . ' GROUP BY a.level, a.status');
        $stmt->execute($params);

        foreach ($stmt->fetchAll() as $row) {
            $level = (int) $row['level'];

            if (!isset($levels[$level])) {
                continue;
            }

            $count  = (int) $row['rows_count'];
            $amount = round((float) $row['amount_sum'], 2);

            $levels[$level]['rows'] += $count;

            if ((string) $row['status'] === self::STATUS_CREDITED) {
                $levels[$level]['amount']         = $amount;
                $levels[$level]['count']          = $count;
                $levels[$level]['credited']       = $count;
                $levels[$level]['credited_total'] = $amount;
            } elseif ((string) $row['status'] === self::STATUS_SKIPPED) {
                $levels[$level]['skipped'] += $count;
            }
        }

        return $levels;
    }

    /**
     * The member statement's level breakdown: levels with a non-zero
     * rate on the Upline Support ladder of a package that produced one
     * of the member's credited awards.
     *
     * With no credited awards yet, it falls back to the enabled
     * packages, then to every configured ladder. A zero-rate level is
     * left out; a configured non-zero level with no award stays in the
     * result with zero totals.
     *
     * @return array<int, array{level:int, amount:float, count:int, credited:int,
     *                          credited_total:float, skipped:int, rows:int}>
     */
    public static function statementLevelsForUser(int $userId, ?PDO $pdo = null): array
    {
        if ($userId <= 0) {
            return [];
        }

        $pdo    = $pdo ?? db();
        $levels = self::levelBreakdown($userId, $pdo);

        $stmt = $pdo->prepare(
            "SELECT DISTINCT l.level
               FROM upline_support_awards a
               JOIN packages p ON p.id = a.package_id
               JOIN package_upline_support_levels l ON l.package_id = a.package_id
              WHERE a.user_id = ?
                AND a.status = 'credited'
                AND l.level <= p.upline_support_levels
                AND l.percent > 0
              ORDER BY l.level ASC"
        );
        $stmt->execute([$userId]);
        $visibleLevels = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        if ($visibleLevels === []) {
            $visibleLevels = array_map('intval', $pdo->query(
                "SELECT DISTINCT l.level
                   FROM packages p
                   JOIN package_upline_support_levels l ON l.package_id = p.id
                  WHERE p.upline_support_enabled = 1
                    AND l.level <= p.upline_support_levels
                    AND l.percent > 0
                  ORDER BY l.level ASC"
            )->fetchAll(PDO::FETCH_COLUMN));
        }

        if ($visibleLevels === []) {
            $visibleLevels = array_map('intval', $pdo->query(
                "SELECT DISTINCT l.level
                   FROM package_upline_support_levels l
                   JOIN packages p ON p.id = l.package_id
                  WHERE l.level <= p.upline_support_levels
                    AND l.percent > 0
                  ORDER BY l.level ASC"
            )->fetchAll(PDO::FETCH_COLUMN));
        }

        $visible = [];
        foreach ($visibleLevels as $level) {
            if (isset($levels[$level])) {
                $visible[$level] = $levels[$level];
            }
        }

        return $visible;
    }

    /**
     * Alias for callers that follow the Team Harvest naming.
     *
     * @return array<int, array{level:int, amount:float, count:int, credited:int,
     *                          credited_total:float, skipped:int, rows:int}>
     */
    public static function byLevel(?int $userId = null, ?PDO $pdo = null): array
    {
        return self::levelBreakdown($userId, $pdo);
    }

    /**
     * Filtered admin totals.
     *
     * @param array<string, mixed> $filters
     * @return array{rows:int, credited:int, credited_rows:int, skipped:int,
     *               skipped_rows:int, credited_total:float, this_month:float,
     *               recipients:int, average:float, pool_total:float, top_level:int}
     */
    public static function totals(array $filters = [], ?PDO $pdo = null): array
    {
        $pdo     = $pdo ?? db();
        $filters = self::normaliseFilters($filters);
        [$where, $params] = self::whereFor(null, $filters);

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS rows_,
                    COUNT(CASE WHEN a.status = 'credited' THEN 1 END) AS credited_rows,
                    COUNT(CASE WHEN a.status = 'skipped' THEN 1 END) AS skipped_rows,
                    COALESCE(SUM(CASE WHEN a.status = 'credited' THEN a.amount ELSE 0 END), 0) AS credited_total,
                    COALESCE(SUM(CASE WHEN a.status = 'credited'
                                       AND a.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                                      THEN a.amount ELSE 0 END), 0) AS this_month,
                    COUNT(DISTINCT CASE WHEN a.status = 'credited' THEN a.user_id END) AS recipients,
                    MAX(CASE WHEN a.status = 'credited' THEN a.level END) AS top_level
               FROM " . self::fromSql() . '
              WHERE ' . $where
        );
        $stmt->execute($params);
        $row = $stmt->fetch() ?: [];

        $credited = round((float) ($row['credited_total'] ?? 0), 2);
        $count    = (int) ($row['credited_rows'] ?? 0);

        $poolStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(p.pool_amount), 0)
               FROM (
                    SELECT DISTINCT a.source_commission_id, a.level, a.pool_amount
                      FROM " . self::fromSql() . "
                     WHERE " . $where . "
                       AND a.status = 'credited'
               ) p"
        );
        $poolStmt->execute($params);
        $poolTotal = round((float) $poolStmt->fetchColumn(), 2);

        return [
            'rows'           => (int) ($row['rows_'] ?? 0),
            'credited'       => $count,
            'credited_rows'  => $count,
            'skipped'        => (int) ($row['skipped_rows'] ?? 0),
            'skipped_rows'   => (int) ($row['skipped_rows'] ?? 0),
            'credited_total' => $credited,
            'this_month'     => round((float) ($row['this_month'] ?? 0), 2),
            'recipients'     => (int) ($row['recipients'] ?? 0),
            'average'        => $count === 0 ? 0.0 : round($credited / $count, 2),
            'pool_total'     => $poolTotal,
            'top_level'      => (int) ($row['top_level'] ?? 0),
        ];
    }

    /**
     * Admin ledger header counters (same shape as totals()).
     *
     * @return array{rows:int, credited:int, credited_rows:int, skipped:int,
     *               skipped_rows:int, credited_total:float, this_month:float,
     *               recipients:int, average:float, pool_total:float, top_level:int}
     */
    public static function stats(?PDO $pdo = null): array
    {
        return self::totals([], $pdo);
    }

    /* ----------------------------------------------------------
     *  CSV rows
     * ---------------------------------------------------------- */

    /** @return list<string> */
    public static function csvHeader(): array
    {
        return [
            'Date', 'Source commission ID', 'Earner', 'Earner commission type',
            'Earner commission level', 'Base amount', 'Recipient',
            'Recipient level', 'Rate %', 'Pool amount', 'Amount', 'Status',
            'Reason', 'Ledger ID',
        ];
    }

    /**
     * The admin export rows in the documented column order.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<int, string>>
     */
    public static function csvRows(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                (string) ($row['created_at'] ?? ''),
                (string) ($row['source_commission_id'] ?? ''),
                (string) ($row['earner_username'] ?? ''),
                (string) ($row['commission_type'] ?? ''),
                (string) ($row['commission_level'] ?? ''),
                number_format((float) ($row['base_amount'] ?? 0), 2, '.', ''),
                (string) ($row['recipient_username'] ?? ''),
                (string) ($row['level'] ?? ''),
                number_format((float) ($row['rate_pct'] ?? 0), 3, '.', ''),
                number_format((float) ($row['pool_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($row['amount'] ?? 0), 2, '.', ''),
                (string) ($row['status'] ?? ''),
                (string) ($row['reason'] ?? ''),
                $row['ledger_id'] === null ? '' : (string) $row['ledger_id'],
            ];
        }

        return $out;
    }

    /** @return list<string> */
    public static function memberCsvHeader(): array
    {
        return [
            'Date', 'Earner', 'Source commission type', 'Source commission level',
            'Base amount', 'Recipient level', 'Rate %', 'Pool amount', 'Amount',
            'Ledger ID',
        ];
    }

    /**
     * The member export rows (credited rows only, already scoped).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<int, string>>
     */
    public static function memberCsvRows(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                (string) ($row['created_at'] ?? ''),
                (string) ($row['earner_username'] ?? ''),
                (string) ($row['commission_type'] ?? ''),
                (string) ($row['commission_level'] ?? ''),
                number_format((float) ($row['base_amount'] ?? 0), 2, '.', ''),
                (string) ($row['level'] ?? ''),
                number_format((float) ($row['rate_pct'] ?? 0), 3, '.', ''),
                number_format((float) ($row['pool_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($row['amount'] ?? 0), 2, '.', ''),
                $row['ledger_id'] === null ? '' : (string) $row['ledger_id'],
            ];
        }

        return $out;
    }

    /* ----------------------------------------------------------
     *  Writes — called by UplineSupportService only
     * ---------------------------------------------------------- */

    /**
     * Insert one award decision inside the caller's transaction.
     *
     * @param array{
     *   source_commission_id:int, earner_id:int, user_id:int,
     *   package_id:int, level:int, base_amount:float|int|string,
     *   rate_pct:float|int|string, pool_amount:float|int|string,
     *   amount:float|int|string, status?:string, reason?:?string,
     *   ledger_id?:?int
     * } $data
     * @return int the new award id
     */
    public static function create(array $data, ?PDO $pdo = null): int
    {
        $pdo = $pdo ?? db();

        foreach (['source_commission_id', 'earner_id', 'user_id', 'package_id'] as $key) {
            if ((int) ($data[$key] ?? 0) <= 0) {
                throw new InvalidArgumentException('An Upline Support award needs a positive ' . $key . '.');
            }
        }

        $level = (int) ($data['level'] ?? 0);

        if ($level < self::LEVEL_MIN || $level > self::LEVEL_MAX) {
            throw new InvalidArgumentException('Upline Support level out of range: ' . $level);
        }

        $status = (string) ($data['status'] ?? self::STATUS_CREDITED);

        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Unknown Upline Support status: ' . $status);
        }

        $baseCents = self::cents($data['base_amount'] ?? 0);
        $poolCents = self::cents($data['pool_amount'] ?? 0);
        $amountCents = self::cents($data['amount'] ?? 0);
        $rateMillis = (int) round((float) ($data['rate_pct'] ?? 0) * 1000);

        if ($baseCents < 0 || $poolCents < 0 || $amountCents < 0) {
            throw new InvalidArgumentException('Upline Support money values cannot be negative.');
        }

        if ($rateMillis < 0 || $rateMillis > 100000) {
            throw new InvalidArgumentException('Upline Support rate out of range.');
        }

        if ($status === self::STATUS_CREDITED && $amountCents <= 0) {
            throw new InvalidArgumentException('A credited Upline Support award must be greater than zero.');
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            $reason = $status === self::STATUS_SKIPPED ? 'not eligible' : '';
        }

        $ledgerId = isset($data['ledger_id']) && (int) $data['ledger_id'] > 0
            ? (int) $data['ledger_id']
            : null;

        $pdo->prepare(
            'INSERT INTO upline_support_awards
               (source_commission_id, earner_id, user_id, package_id, level,
                base_amount, rate_pct, pool_amount, amount, status, reason, ledger_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $data['source_commission_id'],
            (int) $data['earner_id'],
            (int) $data['user_id'],
            (int) $data['package_id'],
            $level,
            self::decimal($baseCents, 2),
            self::decimal($rateMillis, 3),
            self::decimal($poolCents, 2),
            self::decimal($amountCents, 2),
            $status,
            $reason === '' ? null : mb_substr($reason, 0, 120),
            $ledgerId,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Point a credited award at the wallet movement that paid it.
     * Refuses to overwrite an existing link.
     */
    public static function linkLedger(int $awardId, int $ledgerId, ?PDO $pdo = null): bool
    {
        if ($awardId <= 0 || $ledgerId <= 0) {
            return false;
        }

        $pdo  = $pdo ?? db();
        $stmt = $pdo->prepare(
            "UPDATE upline_support_awards
                SET ledger_id = ?
              WHERE id = ? AND status = 'credited' AND ledger_id IS NULL"
        );
        $stmt->execute([$ledgerId, $awardId]);

        return $stmt->rowCount() === 1;
    }

    /* ----------------------------------------------------------
     *  Internals
     * ---------------------------------------------------------- */

    private static function fromSql(): string
    {
        return 'upline_support_awards a
                JOIN users u ON u.id = a.user_id
                JOIN users e ON e.id = a.earner_id
                JOIN packages p ON p.id = a.package_id
                JOIN commissions c ON c.id = a.source_commission_id
                LEFT JOIN users s ON s.id = c.source_user_id
                LEFT JOIN ewallet_ledger l ON l.id = a.ledger_id';
    }

    private static function selectSql(): string
    {
        return 'SELECT a.*,
                       u.username AS recipient_username,
                       u.full_name AS recipient_name,
                       e.username AS earner_username,
                       e.full_name AS earner_name,
                       s.username AS source_username,
                       s.full_name AS source_name,
                       p.name AS package_name,
                       p.slug AS package_slug,
                       c.type AS commission_type,
                       c.level AS commission_level,
                       l.balance_after AS wallet_balance_after,
                       l.withdrawable_after AS wallet_withdrawable_after
                  FROM ' . self::fromSql();
    }

    /**
     * Shape one joined row for pages, totals and CSV feeds.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function shape(array $row): array
    {
        $commissionType  = (string) ($row['commission_type'] ?? $row['earner_commission_type'] ?? '');
        $commissionLevel = (int) ($row['commission_level'] ?? $row['earner_commission_level'] ?? 0);
        $recipientName   = (string) ($row['recipient_username'] ?? $row['username'] ?? '');
        $earnerName      = (string) ($row['earner_username'] ?? '');

        return [
            'id'                         => (int) $row['id'],
            'source_commission_id'       => (int) $row['source_commission_id'],
            'earner_id'                  => (int) $row['earner_id'],
            'user_id'                    => (int) $row['user_id'],
            'package_id'                 => (int) $row['package_id'],
            'level'                      => (int) $row['level'],
            'base_amount'                => round((float) $row['base_amount'], 2),
            'rate_pct'                   => round((float) $row['rate_pct'], 3),
            'pool_amount'                => round((float) $row['pool_amount'], 2),
            'amount'                     => round((float) $row['amount'], 2),
            'status'                     => (string) $row['status'],
            'reason'                     => ($row['reason'] ?? null) === null ? null : (string) $row['reason'],
            'ledger_id'                  => ($row['ledger_id'] ?? null) === null ? null : (int) $row['ledger_id'],
            'created_at'                 => (string) ($row['created_at'] ?? ''),
            'recipient_username'         => $recipientName,
            'recipient_name'             => (string) ($row['recipient_name'] ?? ''),
            'username'                   => $recipientName,
            'earner_username'            => $earnerName,
            'earner_name'                => (string) ($row['earner_name'] ?? ''),
            'source_username'            => (string) ($row['source_username'] ?? ''),
            'source_name'                => (string) ($row['source_name'] ?? ''),
            'package_name'               => (string) ($row['package_name'] ?? ''),
            'package_slug'               => (string) ($row['package_slug'] ?? ''),
            'commission_type'            => $commissionType,
            'commission_level'           => $commissionLevel,
            'earner_commission_type'     => $commissionType,
            'earner_commission_level'    => $commissionLevel,
            'wallet_balance_after'       => ($row['wallet_balance_after'] ?? null) === null
                ? null
                : round((float) $row['wallet_balance_after'], 2),
            'wallet_withdrawable_after'  => ($row['wallet_withdrawable_after'] ?? null) === null
                ? null
                : round((float) $row['wallet_withdrawable_after'], 2),
        ];
    }

    /** Pesos → integer centavos. */
    private static function cents(float|int|string|null $amount): int
    {
        return (int) round(((float) ($amount ?? 0)) * 100);
    }

    /** Integer value scaled by $decimals as an exact decimal string. */
    private static function decimal(int $scaled, int $decimals): string
    {
        $divisor = 10 ** $decimals;
        $sign    = $scaled < 0 ? '-' : '';
        $scaled  = abs($scaled);
        $whole   = intdiv($scaled, $divisor);
        $fraction = $scaled % $divisor;

        if ($decimals === 0) {
            return $sign . (string) $whole;
        }

        return $sign . (string) $whole . '.' . str_pad((string) $fraction, $decimals, '0', STR_PAD_LEFT);
    }
}
