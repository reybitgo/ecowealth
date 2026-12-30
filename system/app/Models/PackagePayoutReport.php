<?php
declare(strict_types=1);

/* ==============================================================
 *  PackagePayoutReport — Phase 31B read-only per-activation model
 *
 *  One row per completed paid package entry:
 *    activations.status = 'approved'
 *    AND activations.commission_processed_at IS NOT NULL
 *
 *  The completion instant is `commission_processed_at`; every date
 *  filter, bucket, and ordering uses it. Stream awards and reversals
 *  are attributed to their activation regardless of the award's own
 *  timestamp:
 *    direct / indirect   commissions.activation_id
 *    Upline Support      upline_support_awards.source_commission_id
 *                        -> commissions.id -> commissions.activation_id
 *    package binary      binary_awards.activation_id
 *                        (source='activation', kind='pair')
 *
 *  Every stream is pre-aggregated independently per activation and
 *  joined by activation id — never flat-joined together, which would
 *  fan out rows and double-count money.
 *
 *  Money is converted to integer centavos before arithmetic. Ratios
 *  are computed from those unrounded centavo sums and rounded half-up
 *  to two decimal places only for the returned display value/label.
 *  A pay-in <= 0 yields a null ratio and the label `n/a`.
 *
 *  Actual committed = direct credited + indirect credited
 *                   + Upline Support credited + binary net.
 *  Binary net = credited + pending + unrecovered voided shortfall
 *             = credited + pending + GREATEST(amount - reversed, 0).
 *  Skipped/due (audit only, never in actual):
 *    skipped commission amounts + unallocated Upline Support pools,
 *    the latter once per distinct (source_commission_id, level).
 *
 *  Phase 31B stores no ceiling snapshot: configured_ceiling and the
 *  ceiling ratio are null placeholders until Phase 31C. Summary
 *  coverage therefore reports every row as missing.
 *
 *  This class only reads. It writes no table, route, view, or schema.
 * ============================================================== */

final class PackagePayoutReport
{
    public const PURCHASE_FIRST   = 'first_purchase';
    public const PURCHASE_UPGRADE = 'upgrade';

    /* ----------------------------------------------------------
     *  Filters
     * ---------------------------------------------------------- */

    /**
     * Canonical filter keys. `from` / `to` are inclusive Y-m-d dates on
     * `commission_processed_at`; `package_id` is a positive integer;
     * `payment_method` is one of Activation::METHODS; `q` searches the
     * member's username, full name, and email.
     *
     * @return array{from:string, to:string, package_id:string, payment_method:string, q:string}
     */
    public static function filterDefaults(): array
    {
        return [
            'from'           => '',
            'to'             => '',
            'package_id'     => '',
            'payment_method' => '',
            'q'              => '',
        ];
    }

    /**
     * Keep only valid filters; anything unknown is ignored rather than
     * breaking the query. A reversed date range is swapped.
     *
     * @param array<string, mixed> $raw
     * @return array{from:string, to:string, package_id:string, payment_method:string, q:string}
     */
    public static function normaliseFilters(array $raw): array
    {
        $filters = self::filterDefaults();

        $from = self::date(self::scalarString($raw['from'] ?? ''));
        $to   = self::date(self::scalarString($raw['to'] ?? ''));

        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $filters['from'] = $from;
        $filters['to']   = $to;

        $package = self::scalarString($raw['package_id'] ?? '');
        if ($package !== '' && ctype_digit($package) && (int) $package > 0) {
            $filters['package_id'] = (string) (int) $package;
        }

        $method = strtolower(self::scalarString($raw['payment_method'] ?? ($raw['method'] ?? '')));
        if (in_array($method, Activation::METHODS, true)) {
            $filters['payment_method'] = $method;
        }

        $filters['q'] = self::scalarString($raw['q'] ?? '');

        return $filters;
    }

    /* ----------------------------------------------------------
     *  Reads
     * ---------------------------------------------------------- */

    /**
     * One page of completed paid package activations, newest completion
     * first (then activation id descending).
     *
     * Returned shape:
     *   rows     list<array> (see mapRow)
     *   total    int
     *   page     int (clamped)
     *   per_page int (clamped by Paginator)
     *   pages    int
     *
     * @param array<string, mixed> $filters
     * @return array{rows:list<array<string, mixed>>, total:int, page:int, per_page:int, pages:int}
     */
    public static function perActivation(array $filters, int $page = 1, int $perPage = 10): array
    {
        $pdo = db();
        $normalised = self::normaliseFilters($filters);
        [$baseSql, $params] = self::filteredSelect($normalised);

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM (' . $baseSql . ') counted');
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pager = new Paginator($total, $perPage, $page);
        $rows  = [];

        if ($pager->total > 0) {
            $sql = $baseSql
                . ' ORDER BY a.commission_processed_at DESC, a.id DESC'
                . ' LIMIT ' . (int) $pager->perPage . ' OFFSET ' . (int) $pager->offset;
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            foreach ($stmt->fetchAll() as $row) {
                $rows[] = self::mapRow($row);
            }
        }

        return [
            'rows'     => $rows,
            'total'    => $pager->total,
            'page'     => $pager->page,
            'per_page' => $pager->perPage,
            'pages'    => $pager->pages,
        ];
    }

    /**
     * Totals across every completed activation matching the filters
     * (not just one page). Derived from the same per-activation read as
     * perActivation(), so the sum of all filtered rows always equals
     * this summary.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public static function summary(array $filters): array
    {
        $pdo = db();
        $normalised = self::normaliseFilters($filters);
        [$baseSql, $params] = self::filteredSelect($normalised);

        $sumColumns = [
            'COALESCE(SUM(pay_in), 0) AS pay_in_total',
            'COALESCE(SUM(direct_credited), 0) AS direct_credited',
            'COALESCE(SUM(direct_skipped), 0) AS direct_skipped',
            'COALESCE(SUM(indirect_credited), 0) AS indirect_credited',
            'COALESCE(SUM(indirect_skipped), 0) AS indirect_skipped',
            'COALESCE(SUM(skipped_commission_count), 0) AS skipped_commission_count',
            'COALESCE(SUM(voided_commission_count), 0) AS voided_commission_count',
            'COALESCE(SUM(upline_support_credited), 0) AS upline_support_credited',
            'COALESCE(SUM(upline_support_skipped_count), 0) AS upline_support_skipped_count',
            'COALESCE(SUM(upline_support_unallocated), 0) AS upline_support_unallocated',
            'COALESCE(SUM(upline_support_pool_total), 0) AS upline_support_pool_total',
            'COALESCE(SUM(binary_points), 0) AS binary_points',
            'COALESCE(SUM(binary_points_placed), 0) AS binary_points_placed',
            'COALESCE(SUM(binary_credited), 0) AS binary_credited',
            'COALESCE(SUM(binary_pending), 0) AS binary_pending',
            'COALESCE(SUM(binary_pending_count), 0) AS binary_pending_count',
            'COALESCE(SUM(binary_credited_count), 0) AS binary_credited_count',
            'COALESCE(SUM(binary_voided_total), 0) AS binary_voided_total',
            'COALESCE(SUM(binary_reversed), 0) AS binary_reversed',
            'COALESCE(SUM(binary_unrecovered), 0) AS binary_unrecovered',
            'COALESCE(SUM(binary_voided_count), 0) AS binary_voided_count',
            'COALESCE(SUM(binary_cancelled_count), 0) AS binary_cancelled_count',
        ];

        $sql = 'SELECT COUNT(*) AS activation_count, '
            . implode(', ', $sumColumns)
            . ' FROM (' . $baseSql . ') totals';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return self::mapSummary($row === false ? [] : $row);
    }

    /**
     * One completed activation header plus per-recipient detail lines
     * for direct, indirect, Upline Support, and package binary. Returns
     * null when the activation does not exist or is not a completed paid
     * package entry.
     *
     * Returned shape:
     *   header => array (same keys as a perActivation row)
     *   lines  => ['direct'=>list, 'indirect'=>list,
     *              'upline_support'=>list, 'binary'=>list]
     *
     * @return array{header:array<string, mixed>, lines:array<string, list<array<string, mixed>>>}|null
     */
    public static function findActivation(int $activationId): ?array
    {
        if ($activationId <= 0) {
            return null;
        }

        $pdo = db();
        [$baseSql, $params] = self::baseSelect([
            "a.status = 'approved'",
            'a.commission_processed_at IS NOT NULL',
            'a.id = ?',
        ], [$activationId]);

        $stmt = $pdo->prepare($baseSql . ' LIMIT 1');
        $stmt->execute($params);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'header' => self::mapRow($row),
            'lines'  => [
                'direct'         => self::commissionLines($pdo, $activationId, 'direct_referral'),
                'indirect'       => self::commissionLines($pdo, $activationId, 'indirect_referral'),
                'upline_support' => self::supportLines($pdo, $activationId),
                'binary'         => self::binaryLines($pdo, $activationId),
            ],
        ];
    }

    /* ----------------------------------------------------------
     *  Query construction
     * ---------------------------------------------------------- */

    /**
     * @param array{from:string, to:string, package_id:string, payment_method:string, q:string} $filters
     * @return array{0:string, 1:list<mixed>}
     */
    private static function filteredSelect(array $filters): array
    {
        return self::baseSelect(...self::whereFor($filters));
    }

    /**
     * @param array{from:string, to:string, package_id:string, payment_method:string, q:string} $filters
     * @return array{0:list<string>, 1:list<mixed>}
     */
    private static function whereFor(array $filters): array
    {
        $where  = ["a.status = 'approved'", 'a.commission_processed_at IS NOT NULL'];
        $params = [];

        if ($filters['from'] !== '') {
            $where[]  = 'a.commission_processed_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }

        if ($filters['to'] !== '') {
            $where[]  = 'a.commission_processed_at < ?';
            $params[] = self::dayAfter($filters['to']) . ' 00:00:00';
        }

        if ($filters['package_id'] !== '') {
            $where[]  = 'a.package_id = ?';
            $params[] = (int) $filters['package_id'];
        }

        if ($filters['payment_method'] !== '') {
            $where[]  = 'a.payment_method = ?';
            $params[] = $filters['payment_method'];
        }

        if ($filters['q'] !== '') {
            $like = '%' . like_escape($filters['q']) . '%';
            $where[]  = '(u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        return [$where, $params];
    }

    /**
     * Base per-activation SELECT: the completed activation joined to one
     * independent, pre-aggregated derived table per stream.
     *
     * @param list<string> $where
     * @param list<mixed> $params
     * @return array{0:string, 1:list<mixed>}
     */
    private static function baseSelect(array $where, array $params): array
    {
        $sql = "SELECT
            a.id AS activation_id,
            a.user_id AS user_id,
            a.package_id AS package_id,
            a.amount AS pay_in,
            a.payment_method AS payment_method,
            a.reference_no AS reference_no,
            a.reviewed_by AS reviewer_id,
            a.reviewed_at AS reviewed_at,
            a.commission_processed_at AS commission_processed_at,
            a.binary_processed_at AS binary_processed_at,
            a.binary_points AS binary_points,
            u.username AS username,
            u.full_name AS member_name,
            u.email AS email,
            p.name AS package_name,
            p.slug AS package_slug,
            r.username AS reviewer_username,
            r.full_name AS reviewer_name,
            fp.first_activation_id AS first_activation_id,
            COALESCE(cm.direct_credited, 0.00) AS direct_credited,
            COALESCE(cm.direct_skipped, 0.00) AS direct_skipped,
            COALESCE(cm.indirect_credited, 0.00) AS indirect_credited,
            COALESCE(cm.indirect_skipped, 0.00) AS indirect_skipped,
            COALESCE(cm.indirect_levels, '') AS indirect_levels,
            COALESCE(cm.indirect_skipped_levels, '') AS indirect_skipped_levels,
            COALESCE(cm.skipped_commission_count, 0) AS skipped_commission_count,
            COALESCE(cm.voided_commission_count, 0) AS voided_commission_count,
            COALESCE(us.support_credited, 0.00) AS upline_support_credited,
            COALESCE(us.support_skipped_count, 0) AS upline_support_skipped_count,
            COALESCE(us.support_unallocated, 0.00) AS upline_support_unallocated,
            COALESCE(us.support_pool_total, 0.00) AS upline_support_pool_total,
            COALESCE(ba.binary_credited, 0.00) AS binary_credited,
            COALESCE(ba.binary_pending, 0.00) AS binary_pending,
            COALESCE(ba.binary_pending_count, 0) AS binary_pending_count,
            COALESCE(ba.binary_credited_count, 0) AS binary_credited_count,
            COALESCE(ba.binary_voided_total, 0.00) AS binary_voided_total,
            COALESCE(ba.binary_reversed, 0.00) AS binary_reversed,
            COALESCE(ba.binary_unrecovered, 0.00) AS binary_unrecovered,
            COALESCE(ba.binary_voided_count, 0) AS binary_voided_count,
            COALESCE(ba.binary_cancelled_count, 0) AS binary_cancelled_count,
            COALESCE(bv.binary_points_placed, 0) AS binary_points_placed
          FROM activations a
          JOIN users u ON u.id = a.user_id
          JOIN packages p ON p.id = a.package_id
          LEFT JOIN users r ON r.id = a.reviewed_by
          LEFT JOIN (
              SELECT a2.user_id AS user_id, MIN(a2.id) AS first_activation_id
                FROM activations a2
               WHERE a2.status = 'approved' AND a2.package_id IS NOT NULL
               GROUP BY a2.user_id
          ) fp ON fp.user_id = a.user_id
          LEFT JOIN (
              SELECT c.activation_id AS activation_id,
                     COALESCE(SUM(CASE WHEN c.status = 'credited' AND c.type = 'direct_referral' THEN c.amount ELSE 0.00 END), 0.00) AS direct_credited,
                     COALESCE(SUM(CASE WHEN c.status = 'skipped' AND c.type = 'direct_referral' THEN c.amount ELSE 0.00 END), 0.00) AS direct_skipped,
                     COALESCE(SUM(CASE WHEN c.status = 'credited' AND c.type = 'indirect_referral' THEN c.amount ELSE 0.00 END), 0.00) AS indirect_credited,
                     COALESCE(SUM(CASE WHEN c.status = 'skipped' AND c.type = 'indirect_referral' THEN c.amount ELSE 0.00 END), 0.00) AS indirect_skipped,
                     GROUP_CONCAT(CASE WHEN c.status = 'credited' AND c.type = 'indirect_referral' THEN c.level END ORDER BY c.level SEPARATOR ',') AS indirect_levels,
                     GROUP_CONCAT(CASE WHEN c.status = 'skipped' AND c.type = 'indirect_referral' THEN c.level END ORDER BY c.level SEPARATOR ',') AS indirect_skipped_levels,
                     COUNT(CASE WHEN c.status = 'skipped' THEN 1 END) AS skipped_commission_count,
                     COUNT(CASE WHEN c.status = 'voided' THEN 1 END) AS voided_commission_count
                FROM commissions c
               GROUP BY c.activation_id
          ) cm ON cm.activation_id = a.id
          LEFT JOIN (
              SELECT pools.activation_id AS activation_id,
                     COALESCE(SUM(pools.credited_amount), 0.00) AS support_credited,
                     COALESCE(SUM(pools.skipped_count), 0) AS support_skipped_count,
                     COALESCE(SUM(GREATEST(pools.pool_amount - pools.credited_amount, 0.00)), 0.00) AS support_unallocated,
                     COALESCE(SUM(pools.pool_amount), 0.00) AS support_pool_total
                FROM (
                    SELECT c.activation_id AS activation_id,
                           usa.source_commission_id AS source_commission_id,
                           usa.level AS level,
                           MAX(usa.pool_amount) AS pool_amount,
                           SUM(CASE WHEN usa.status = 'credited' THEN usa.amount ELSE 0.00 END) AS credited_amount,
                           COUNT(CASE WHEN usa.status = 'skipped' THEN 1 END) AS skipped_count
                      FROM upline_support_awards usa
                      JOIN commissions c ON c.id = usa.source_commission_id
                     WHERE usa.status IN ('credited', 'skipped')
                     GROUP BY c.activation_id, usa.source_commission_id, usa.level
                ) pools
               GROUP BY pools.activation_id
          ) us ON us.activation_id = a.id
          LEFT JOIN (
              SELECT b.activation_id AS activation_id,
                     COALESCE(SUM(CASE WHEN b.status = 'credited' THEN b.amount ELSE 0.00 END), 0.00) AS binary_credited,
                     COALESCE(SUM(CASE WHEN b.status = 'pending' THEN b.amount ELSE 0.00 END), 0.00) AS binary_pending,
                     COUNT(CASE WHEN b.status = 'pending' THEN 1 END) AS binary_pending_count,
                     COUNT(CASE WHEN b.status = 'credited' THEN 1 END) AS binary_credited_count,
                     COALESCE(SUM(CASE WHEN b.status = 'voided' THEN b.amount ELSE 0.00 END), 0.00) AS binary_voided_total,
                     COALESCE(SUM(CASE WHEN b.status = 'voided' THEN b.reversed_amount ELSE 0.00 END), 0.00) AS binary_reversed,
                     COALESCE(SUM(CASE WHEN b.status = 'voided' THEN GREATEST(b.amount - b.reversed_amount, 0.00) ELSE 0.00 END), 0.00) AS binary_unrecovered,
                     COUNT(CASE WHEN b.status = 'voided' THEN 1 END) AS binary_voided_count,
                     COUNT(CASE WHEN b.status = 'cancelled' THEN 1 END) AS binary_cancelled_count
                FROM binary_awards b
               WHERE b.source = 'activation' AND b.kind = 'pair'
               GROUP BY b.activation_id
          ) ba ON ba.activation_id = a.id
          LEFT JOIN (
              SELECT v.activation_id AS activation_id,
                     COALESCE(SUM(v.points), 0) AS binary_points_placed
                FROM binary_volume v
               WHERE v.source = 'activation' AND v.kind = 'team'
               GROUP BY v.activation_id
          ) bv ON bv.activation_id = a.id
          WHERE " . implode(' AND ', $where);

        return [$sql, $params];
    }

    /* ----------------------------------------------------------
     *  Row / summary mapping
     * ---------------------------------------------------------- */

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function mapRow(array $raw): array
    {
        $payIn            = self::toCents($raw['pay_in'] ?? 0);
        $directCredited   = self::toCents($raw['direct_credited'] ?? 0);
        $directSkipped    = self::toCents($raw['direct_skipped'] ?? 0);
        $indirectCredited = self::toCents($raw['indirect_credited'] ?? 0);
        $indirectSkipped  = self::toCents($raw['indirect_skipped'] ?? 0);

        $supportCredited  = self::toCents($raw['upline_support_credited'] ?? 0);
        $supportUnalloc   = self::toCents($raw['upline_support_unallocated'] ?? 0);
        $supportPoolTotal = self::toCents($raw['upline_support_pool_total'] ?? 0);

        $binaryCredited   = self::toCents($raw['binary_credited'] ?? 0);
        $binaryPending    = self::toCents($raw['binary_pending'] ?? 0);
        $binaryVoided     = self::toCents($raw['binary_voided_total'] ?? 0);
        $binaryReversed   = self::toCents($raw['binary_reversed'] ?? 0);
        $binaryShortfall  = self::toCents($raw['binary_unrecovered'] ?? 0);
        $binaryNet        = $binaryCredited + $binaryPending + $binaryShortfall;

        $actual           = $directCredited + $indirectCredited + $supportCredited + $binaryNet;
        $skippedCommission = $directSkipped + $indirectSkipped;
        $skippedDue        = $skippedCommission + $supportUnalloc;

        $ratioHundredths = self::ratioHundredths($actual, $payIn);
        $indirectLevels  = self::levelList($raw['indirect_levels'] ?? '');
        $skippedLevels   = self::levelList($raw['indirect_skipped_levels'] ?? '');
        $firstActivation = (int) ($raw['first_activation_id'] ?? 0);
        $activationId    = (int) ($raw['activation_id'] ?? 0);
        $isFirst         = $activationId > 0 && $activationId === $firstActivation;

        return [
            'activation_id'                  => $activationId,
            'user_id'                        => (int) ($raw['user_id'] ?? 0),
            'username'                       => (string) ($raw['username'] ?? ''),
            'member_name'                    => (string) ($raw['member_name'] ?? ''),
            'email'                          => (string) ($raw['email'] ?? ''),
            'package_id'                     => (int) ($raw['package_id'] ?? 0),
            'package_name'                   => (string) ($raw['package_name'] ?? ''),
            'package_slug'                   => (string) ($raw['package_slug'] ?? ''),
            'payment_method'                 => (string) ($raw['payment_method'] ?? ''),
            'reference_no'                   => $raw['reference_no'] === null ? null : (string) $raw['reference_no'],
            'reviewer_id'                    => $raw['reviewer_id'] === null ? null : (int) $raw['reviewer_id'],
            'reviewer_username'              => $raw['reviewer_username'] === null ? null : (string) $raw['reviewer_username'],
            'reviewer_name'                  => $raw['reviewer_name'] === null ? null : (string) $raw['reviewer_name'],
            'reviewed_at'                    => $raw['reviewed_at'] === null ? null : (string) $raw['reviewed_at'],
            'commission_processed_at'        => (string) ($raw['commission_processed_at'] ?? ''),
            'completion_date'                => substr((string) ($raw['commission_processed_at'] ?? ''), 0, 10),
            'binary_processed_at'            => $raw['binary_processed_at'] === null ? null : (string) $raw['binary_processed_at'],
            'pay_in'                         => self::centsToFloat($payIn),

            'direct_credited'                => self::centsToFloat($directCredited),
            'direct_skipped'                 => self::centsToFloat($directSkipped),
            'indirect_credited'              => self::centsToFloat($indirectCredited),
            'indirect_skipped'               => self::centsToFloat($indirectSkipped),
            'indirect_levels'                => $indirectLevels,
            'indirect_level_count'           => count($indirectLevels),
            'indirect_skipped_levels'        => $skippedLevels,
            'skipped_commission_count'       => (int) ($raw['skipped_commission_count'] ?? 0),
            'voided_commission_count'        => (int) ($raw['voided_commission_count'] ?? 0),

            'upline_support_credited'        => self::centsToFloat($supportCredited),
            'upline_support_skipped_count'   => (int) ($raw['upline_support_skipped_count'] ?? 0),
            'upline_support_unallocated'     => self::centsToFloat($supportUnalloc),
            'upline_support_pool_total'      => self::centsToFloat($supportPoolTotal),

            'binary_points'                  => (int) ($raw['binary_points'] ?? 0),
            'binary_points_placed'           => (int) ($raw['binary_points_placed'] ?? 0),
            'binary_credited'                => self::centsToFloat($binaryCredited),
            'binary_pending'                 => self::centsToFloat($binaryPending),
            'binary_pending_count'           => (int) ($raw['binary_pending_count'] ?? 0),
            'binary_credited_count'          => (int) ($raw['binary_credited_count'] ?? 0),
            'binary_voided_total'            => self::centsToFloat($binaryVoided),
            'binary_reversed'                => self::centsToFloat($binaryReversed),
            'binary_unrecovered'             => self::centsToFloat($binaryShortfall),
            'binary_voided_count'            => (int) ($raw['binary_voided_count'] ?? 0),
            'binary_cancelled_count'         => (int) ($raw['binary_cancelled_count'] ?? 0),
            'binary_net'                     => self::centsToFloat($binaryNet),
            'binary_has_reversal'            => $binaryReversed > 0 || $binaryVoided > 0,

            'actual_committed'               => self::centsToFloat($actual),
            'actual_ratio_pct'               => self::ratioPct($ratioHundredths),
            'actual_ratio_label'             => self::ratioLabel($ratioHundredths),

            /* Phase 31C fills these from the completion snapshot. */
            'configured_ceiling'             => null,
            'ceiling_ratio_pct'              => null,
            'ceiling_ratio_label'            => null,
            'snapshot_basis'                 => null,

            'skipped_commission_due'         => self::centsToFloat($skippedCommission),
            'skipped_due_total'              => self::centsToFloat($skippedDue),

            'purchase_marker'                => $isFirst ? self::PURCHASE_FIRST : self::PURCHASE_UPGRADE,
            'is_first_purchase'              => $isFirst,
        ];
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function mapSummary(array $raw): array
    {
        $count            = (int) ($raw['activation_count'] ?? 0);
        $payIn            = self::toCents($raw['pay_in_total'] ?? 0);
        $directCredited   = self::toCents($raw['direct_credited'] ?? 0);
        $directSkipped    = self::toCents($raw['direct_skipped'] ?? 0);
        $indirectCredited = self::toCents($raw['indirect_credited'] ?? 0);
        $indirectSkipped  = self::toCents($raw['indirect_skipped'] ?? 0);

        $supportCredited  = self::toCents($raw['upline_support_credited'] ?? 0);
        $supportUnalloc   = self::toCents($raw['upline_support_unallocated'] ?? 0);
        $supportPoolTotal = self::toCents($raw['upline_support_pool_total'] ?? 0);

        $binaryCredited   = self::toCents($raw['binary_credited'] ?? 0);
        $binaryPending    = self::toCents($raw['binary_pending'] ?? 0);
        $binaryVoided     = self::toCents($raw['binary_voided_total'] ?? 0);
        $binaryReversed   = self::toCents($raw['binary_reversed'] ?? 0);
        $binaryShortfall  = self::toCents($raw['binary_unrecovered'] ?? 0);
        $binaryNet        = $binaryCredited + $binaryPending + $binaryShortfall;

        $actual           = $directCredited + $indirectCredited + $supportCredited + $binaryNet;
        $skippedCommission = $directSkipped + $indirectSkipped;
        $skippedDue        = $skippedCommission + $supportUnalloc;

        $ratioHundredths = self::ratioHundredths($actual, $payIn);

        return [
            'activation_count'               => $count,
            'pay_in_total'                   => self::centsToFloat($payIn),
            'actual_committed'               => self::centsToFloat($actual),

            'direct_credited'                => self::centsToFloat($directCredited),
            'direct_skipped'                 => self::centsToFloat($directSkipped),
            'indirect_credited'              => self::centsToFloat($indirectCredited),
            'indirect_skipped'               => self::centsToFloat($indirectSkipped),
            'skipped_commission_count'       => (int) ($raw['skipped_commission_count'] ?? 0),
            'voided_commission_count'        => (int) ($raw['voided_commission_count'] ?? 0),

            'upline_support_credited'        => self::centsToFloat($supportCredited),
            'upline_support_skipped_count'   => (int) ($raw['upline_support_skipped_count'] ?? 0),
            'upline_support_unallocated'     => self::centsToFloat($supportUnalloc),
            'upline_support_pool_total'      => self::centsToFloat($supportPoolTotal),

            'binary_points'                  => (int) ($raw['binary_points'] ?? 0),
            'binary_points_placed'           => (int) ($raw['binary_points_placed'] ?? 0),
            'binary_credited'                => self::centsToFloat($binaryCredited),
            'binary_pending'                 => self::centsToFloat($binaryPending),
            'binary_pending_count'           => (int) ($raw['binary_pending_count'] ?? 0),
            'binary_credited_count'          => (int) ($raw['binary_credited_count'] ?? 0),
            'binary_voided_total'            => self::centsToFloat($binaryVoided),
            'binary_reversed'                => self::centsToFloat($binaryReversed),
            'binary_unrecovered'             => self::centsToFloat($binaryShortfall),
            'binary_voided_count'            => (int) ($raw['binary_voided_count'] ?? 0),
            'binary_cancelled_count'         => (int) ($raw['binary_cancelled_count'] ?? 0),
            'binary_net'                     => self::centsToFloat($binaryNet),

            'actual_ratio_pct'               => self::ratioPct($ratioHundredths),
            'actual_ratio_label'             => self::ratioLabel($ratioHundredths),

            /* Phase 31B placeholders: no snapshot exists yet. */
            'configured_ceiling'             => null,
            'ceiling_ratio_pct'              => null,
            'ceiling_ratio_label'            => null,
            'captured_pay_in_total'          => 0.0,
            'ceiling_coverage'               => [
                'captured'                   => 0,
                'backfilled_current_config'  => 0,
                'missing'                    => $count,
                'total'                      => $count,
            ],

            'skipped_commission_due'         => self::centsToFloat($skippedCommission),
            'skipped_due_total'              => self::centsToFloat($skippedDue),
        ];
    }

    /* ----------------------------------------------------------
     *  Detail lines
     * ---------------------------------------------------------- */

    /**
     * @return list<array<string, mixed>>
     */
    private static function commissionLines(PDO $pdo, int $activationId, string $type): array
    {
        $stmt = $pdo->prepare(
            "SELECT c.id AS commission_id, c.type, c.level, c.amount, c.status, c.reason,
                    c.ledger_id, c.created_at,
                    c.user_id AS recipient_id,
                    u.username AS recipient_username,
                    u.full_name AS recipient_name
               FROM commissions c
               JOIN users u ON u.id = c.user_id
              WHERE c.activation_id = ? AND c.type = ?
              ORDER BY c.level ASC, c.id ASC"
        );
        $stmt->execute([$activationId, $type]);

        $lines = [];

        foreach ($stmt->fetchAll() as $row) {
            $lines[] = [
                'id'                 => (int) $row['commission_id'],
                'commission_id'      => (int) $row['commission_id'],
                'type'               => (string) $row['type'],
                'level'              => (int) $row['level'],
                'recipient_id'       => (int) $row['recipient_id'],
                'recipient_username' => (string) $row['recipient_username'],
                'recipient_name'     => (string) $row['recipient_name'],
                'amount'             => self::centsToFloat(self::toCents($row['amount'])),
                'status'             => (string) $row['status'],
                'reason'             => $row['reason'] === null ? null : (string) $row['reason'],
                'ledger_id'          => $row['ledger_id'] === null ? null : (int) $row['ledger_id'],
                'created_at'         => (string) $row['created_at'],
            ];
        }

        return $lines;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function supportLines(PDO $pdo, int $activationId): array
    {
        $stmt = $pdo->prepare(
            "SELECT usa.id AS award_id,
                    usa.source_commission_id, usa.earner_id, usa.user_id AS recipient_id,
                    usa.level, usa.base_amount, usa.rate_pct, usa.pool_amount, usa.amount,
                    usa.status, usa.reason, usa.ledger_id, usa.created_at,
                    c.type AS commission_type, c.level AS commission_level,
                    e.username AS earner_username, e.full_name AS earner_name,
                    r.username AS recipient_username, r.full_name AS recipient_name
               FROM upline_support_awards usa
               JOIN commissions c ON c.id = usa.source_commission_id
               JOIN users e ON e.id = usa.earner_id
               JOIN users r ON r.id = usa.user_id
              WHERE c.activation_id = ?
              ORDER BY usa.level ASC, usa.id ASC"
        );
        $stmt->execute([$activationId]);

        $lines = [];

        foreach ($stmt->fetchAll() as $row) {
            $lines[] = [
                'id'                   => (int) $row['award_id'],
                'award_id'             => (int) $row['award_id'],
                'source_commission_id' => (int) $row['source_commission_id'],
                'commission_type'      => (string) $row['commission_type'],
                'commission_level'     => (int) $row['commission_level'],
                'earner_id'            => (int) $row['earner_id'],
                'earner_username'      => (string) $row['earner_username'],
                'earner_name'          => (string) $row['earner_name'],
                'recipient_id'         => (int) $row['recipient_id'],
                'recipient_username'   => (string) $row['recipient_username'],
                'recipient_name'       => (string) $row['recipient_name'],
                'level'                => (int) $row['level'],
                'base_amount'          => self::centsToFloat(self::toCents($row['base_amount'])),
                'rate_pct'             => (float) $row['rate_pct'],
                'pool_amount'          => self::centsToFloat(self::toCents($row['pool_amount'])),
                'amount'               => self::centsToFloat(self::toCents($row['amount'])),
                'status'               => (string) $row['status'],
                'reason'               => $row['reason'] === null ? null : (string) $row['reason'],
                'ledger_id'            => $row['ledger_id'] === null ? null : (int) $row['ledger_id'],
                'created_at'           => (string) $row['created_at'],
            ];
        }

        return $lines;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function binaryLines(PDO $pdo, int $activationId): array
    {
        $stmt = $pdo->prepare(
            "SELECT b.id AS award_id, b.kind, b.source, b.buyer_id,
                    b.user_id AS recipient_id, b.side, b.points, b.pair_count,
                    b.pair_points, b.rate_pct, b.amount, b.status, b.hold_days,
                    b.ledger_id, b.credited_at, b.reversal_ledger_id,
                    b.reversed_amount, b.paid_at, b.voided_at, b.void_reason,
                    b.created_at,
                    bu.username AS buyer_username, bu.full_name AS buyer_name,
                    ru.username AS recipient_username, ru.full_name AS recipient_name
               FROM binary_awards b
               JOIN users bu ON bu.id = b.buyer_id
               JOIN users ru ON ru.id = b.user_id
              WHERE b.source = 'activation' AND b.kind = 'pair'
                AND b.activation_id = ?
              ORDER BY b.id ASC"
        );
        $stmt->execute([$activationId]);

        $lines = [];

        foreach ($stmt->fetchAll() as $row) {
            $amountCents   = self::toCents($row['amount']);
            $reversedCents = self::toCents($row['reversed_amount']);
            $status        = (string) $row['status'];
            $unrecovered   = $status === 'voided' ? max(0, $amountCents - $reversedCents) : 0;

            $lines[] = [
                'id'                 => (int) $row['award_id'],
                'award_id'           => (int) $row['award_id'],
                'kind'               => (string) $row['kind'],
                'source'             => (string) $row['source'],
                'buyer_id'           => (int) $row['buyer_id'],
                'buyer_username'     => (string) $row['buyer_username'],
                'buyer_name'         => (string) $row['buyer_name'],
                'recipient_id'       => (int) $row['recipient_id'],
                'recipient_username' => (string) $row['recipient_username'],
                'recipient_name'     => (string) $row['recipient_name'],
                'side'               => $row['side'] === null ? null : (string) $row['side'],
                'points'             => (int) $row['points'],
                'pair_count'         => (int) $row['pair_count'],
                'pair_points'        => (int) $row['pair_points'],
                'rate_pct'           => (float) $row['rate_pct'],
                'amount'             => self::centsToFloat($amountCents),
                'status'             => $status,
                'reason'             => $row['void_reason'] === null ? null : (string) $row['void_reason'],
                'reversed_amount'    => self::centsToFloat($reversedCents),
                'unrecovered'        => self::centsToFloat($unrecovered),
                'hold_days'          => (int) $row['hold_days'],
                'ledger_id'          => $row['ledger_id'] === null ? null : (int) $row['ledger_id'],
                'reversal_ledger_id' => $row['reversal_ledger_id'] === null ? null : (int) $row['reversal_ledger_id'],
                'credited_at'        => $row['credited_at'] === null ? null : (string) $row['credited_at'],
                'paid_at'            => (string) $row['paid_at'],
                'voided_at'          => $row['voided_at'] === null ? null : (string) $row['voided_at'],
                'created_at'         => (string) $row['created_at'],
            ];
        }

        return $lines;
    }

    /* ----------------------------------------------------------
     *  Precision / format helpers
     * ---------------------------------------------------------- */

    /** Convert a DECIMAL money string (or number) to exact integer centavos. */
    private static function toCents(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        if (is_float($value)) {
            return (int) round($value * 100);
        }

        $text     = trim((string) $value);
        $negative = str_starts_with($text, '-');
        if ($negative) {
            $text = substr($text, 1);
        }

        if (str_contains($text, '.')) {
            [$whole, $frac] = explode('.', $text, 2);
            $frac = str_pad($frac, 3, '0');
            $cents = ((int) ($whole === '' ? '0' : $whole)) * 100
                + (int) substr($frac, 0, 2)
                + ((int) $frac[2] >= 5 ? 1 : 0);
        } else {
            $cents = (int) $text * 100;
        }

        return $negative ? -$cents : $cents;
    }

    private static function centsToFloat(int $cents): float
    {
        return $cents === 0 ? 0.0 : round($cents / 100, 2);
    }

    /**
     * Hundredths of a percent, rounded half-up from unrounded centavo
     * sums. Null when the denominator (pay-in) is zero or negative.
     */
    private static function ratioHundredths(int $numeratorCents, int $denominatorCents): ?int
    {
        if ($denominatorCents <= 0) {
            return null;
        }

        return intdiv($numeratorCents * 20000 + $denominatorCents, 2 * $denominatorCents);
    }

    private static function ratioPct(?int $hundredths): ?float
    {
        return $hundredths === null ? null : round($hundredths / 100, 2);
    }

    private static function ratioLabel(?int $hundredths): string
    {
        if ($hundredths === null) {
            return 'n/a';
        }

        return intdiv($hundredths, 100)
            . '.' . str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT)
            . '%';
    }

    /** Parse a GROUP_CONCAT of levels into a sorted unique int list. */
    private static function levelList(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $seen = [];

        foreach (explode(',', (string) $value) as $part) {
            $part = trim($part);
            if ($part !== '' && ctype_digit($part) && (int) $part > 0) {
                $seen[(int) $part] = true;
            }
        }

        $levels = array_keys($seen);
        sort($levels, SORT_NUMERIC);

        return $levels;
    }

    private static function scalarString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function date(string $value): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) !== 1
            || !checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return '';
        }

        return $value;
    }

    /** Y-m-d after the given day (the exclusive end of a day window). */
    private static function dayAfter(string $day): string
    {
        $ts = strtotime($day . ' 00:00:00');

        return $ts === false ? $day : date('Y-m-d', strtotime('+1 day', $ts));
    }
}
