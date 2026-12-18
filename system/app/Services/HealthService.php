<?php
declare(strict_types=1);

/* ==============================================================
 *  HealthService — the admin "health" widget's data (plan §6.8,
 *  §7 Phase 15)
 *
 *  Aggregates the four service reconciliations (wallets,
 *  commissions, transfers, payouts) and adds the invariants the
 *  plan lists but no single service owns:
 *
 *    4. SUM(shop_orders.total) = SUM(shop_order_items.line_total)
 *    5. available_stock >= 0 for every product
 *    6. no commission row without its activation; no approved
 *       activation left unprocessed
 *
 *  Read-only: nothing here repairs anything. A mismatch means money
 *  or stock was written outside its service and needs a human.
 *
 *  Each section is independently guarded, so one failing query never
 *  hides the other checks from the operator.
 * ============================================================== */

final class HealthService
{
    /** Largest number of example rows a section lists. */
    public const DETAIL_LIMIT = 5;

    /** An evaluated Royalty month older than this is reported as a warning. */
    public const ROYALTY_STALE_HOURS = 48;

    /**
     * Run every check.
     *
     * @return array{
     *   ok: bool,
     *   checked_at: string,
     *   totals: array{checks:int, failing:int},
     *   sections: list<array{
     *     key:string, label:string, ok:bool, summary:string,
     *     details:list<string>, href:string
     *   }>
     * }
     */
    public function checks(): array
    {
        $sections = [
            $this->wallets(),
            $this->commissions(),
            $this->awards(),
            $this->uplineSupport(),
            $this->royalty(),
            $this->transfers(),
            $this->payouts(),
            $this->orders(),
            $this->stock(),
            $this->binaryReadiness(),
            $this->binaryPoints(),
            $this->binaryEscrow(),
            $this->binaryRelease(),
            $this->binaryPackageReadiness(),
            $this->binaryPackageEscrow(),
            $this->binaryPackageTotals(),
        ];

        $failing = 0;

        foreach ($sections as $section) {
            if (!$section['ok']) {
                $failing++;
            }
        }

        return [
            'ok'         => $failing === 0,
            'checked_at' => date('Y-m-d H:i:s'),
            'totals'     => ['checks' => count($sections), 'failing' => $failing],
            'sections'   => $sections,
        ];
    }

    /** Just the pass/fail flag, for a dashboard badge. */
    public function ok(): bool
    {
        try {
            return $this->checks()['ok'];
        } catch (Throwable $e) {
            error_log('[ecowealth] health check failed: ' . $e->getMessage());

            return false;
        }
    }

    /* ----------------------------------------------------------
     *  Money services
     * ---------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function wallets(): array
    {
        try {
            $result = (new WalletService())->reconcile();
            $problems = count($result['mismatches'] ?? []) + count($result['violations'] ?? []);
            $details  = [];

            foreach (array_slice($result['mismatches'] ?? [], 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf(
                    'Account #%d @%s: ledger %s vs wallet %s',
                    (int) ($row['user_id'] ?? 0),
                    (string) ($row['username'] ?? '?'),
                    self::money($row['expected'] ?? null),
                    self::money($row['actual'] ?? null)
                );
            }

            foreach (array_slice($result['violations'] ?? [], 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf(
                    'Account #%d @%s: %s (total %s / withdrawable %s)',
                    (int) ($row['user_id'] ?? 0),
                    (string) ($row['username'] ?? '?'),
                    (string) ($row['reason'] ?? 'invariant broken'),
                    self::money($row['balance'] ?? null),
                    self::money($row['withdrawable'] ?? null)
                );
            }

            return $this->section(
                'wallets',
                'Wallet balances',
                $problems === 0,
                $problems === 0
                    ? sprintf('%d accounts reconcile against the ledger on both buckets', (int) ($result['checked'] ?? 0))
                    : sprintf('%d wallet problem(s) across %d accounts', $problems, (int) ($result['checked'] ?? 0)),
                $details,
                'admin/wallets'
            );
        } catch (Throwable $e) {
            return $this->failed('wallets', 'Wallet balances', $e);
        }
    }

    /** @return array<string, mixed> */
    private function commissions(): array
    {
        try {
            $result  = (new CommissionService())->reconcile();
            $problems = count($result['mismatches'] ?? []);
            $details  = [];

            foreach (array_slice($result['mismatches'] ?? [], 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf('[%s] %s', (string) ($row['kind'] ?? 'mismatch'), (string) ($row['message'] ?? ''));
            }

            return $this->section(
                'commissions',
                'Commission ledger',
                $problems === 0,
                $problems === 0
                    ? sprintf(
                        '%d credited award(s) (%s) match the ledger; %d skipped',
                        (int) ($result['credited_rows'] ?? 0),
                        self::money($result['credited_total'] ?? null),
                        (int) ($result['skipped_rows'] ?? 0)
                    )
                    : sprintf('%d commission problem(s)', $problems),
                $details,
                'admin/commissions'
            );
        } catch (Throwable $e) {
            return $this->failed('commissions', 'Commission ledger', $e);
        }
    }

    /** @return array<string, mixed> */
    private function transfers(): array
    {
        try {
            $result   = (new TransferService())->reconcile();
            $problems = count($result['mismatches'] ?? []);
            $details  = [];

            foreach (array_slice($result['mismatches'] ?? [], 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf('Transfer #%d: %s', (int) ($row['transfer_id'] ?? 0), (string) ($row['message'] ?? ''));
            }

            if (($result['orphans'] ?? 0) > 0) {
                $details[] = sprintf('%d orphan transfer ledger leg(s)', (int) $result['orphans']);
            }

            return $this->section(
                'transfers',
                'Member transfers',
                $problems === 0,
                $problems === 0
                    ? sprintf('%d transfer(s) carry their sender, recipient and fee legs', (int) ($result['checked'] ?? 0))
                    : sprintf('%d transfer problem(s)', $problems),
                $details,
                'admin/wallets?tab=transfers'
            );
        } catch (Throwable $e) {
            return $this->failed('transfers', 'Member transfers', $e);
        }
    }

    /** @return array<string, mixed> */
    private function payouts(): array
    {
        try {
            $result   = (new PayoutService())->reconcile();
            $problems = count($result['mismatches'] ?? []);
            $details  = [];

            foreach (array_slice($result['mismatches'] ?? [], 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf('Payout #%d: %s', (int) ($row['payout_id'] ?? 0), (string) ($row['message'] ?? ''));
            }

            if (($result['orphans'] ?? 0) > 0) {
                $details[] = sprintf('%d orphan payout ledger leg(s)', (int) $result['orphans']);
            }

            return $this->section(
                'payouts',
                'Withdrawal holds',
                $problems === 0,
                $problems === 0
                    ? sprintf(
                        '%d request(s) checked; %s currently held by open requests',
                        (int) ($result['checked'] ?? 0),
                        self::money($result['held'] ?? null)
                    )
                    : sprintf('%d payout problem(s)', $problems),
                $details,
                'admin/payouts'
            );
        } catch (Throwable $e) {
            return $this->failed('payouts', 'Withdrawal holds', $e);
        }
    }

    /* ----------------------------------------------------------
     *  Invariants no single service owns
     * ---------------------------------------------------------- */

    /**
     * Every order's total equals the sum of its lines (plan §6.8 #4).
     *
     * @return array<string, mixed>
     */
    private function orders(): array
    {
        try {
            $stmt = db()->query(
                'SELECT o.id, o.order_no, o.total, COALESCE(SUM(i.line_total), 0) AS items_total
                   FROM shop_orders o
                   LEFT JOIN shop_order_items i ON i.order_id = o.id
                  GROUP BY o.id, o.order_no, o.total
                 HAVING ABS(o.total - COALESCE(SUM(i.line_total), 0)) > 0.005
                  ORDER BY o.id'
            );

            $rows    = $stmt->fetchAll();
            $details = [];

            foreach (array_slice($rows, 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf(
                    'Order %s: total %s vs lines %s',
                    (string) $row['order_no'],
                    self::money($row['total']),
                    self::money($row['items_total'])
                );
            }

            $orders = (int) db()->query('SELECT COUNT(*) FROM shop_orders')->fetchColumn();

            return $this->section(
                'orders',
                'Order totals',
                $rows === [],
                $rows === []
                    ? sprintf('%d order(s) reconcile with their line items', $orders)
                    : sprintf('%d order(s) whose total differs from their lines', count($rows)),
                $details,
                'admin/orders'
            );
        } catch (Throwable $e) {
            return $this->failed('orders', 'Order totals', $e);
        }
    }

    /**
     * No product may be oversold: held quantity must not exceed stock
     * (plan §6.8 #5, §5.1).
     *
     * @return array<string, mixed>
     */
    private function stock(): array
    {
        try {
            $stmt = db()->query(
                "SELECT p.id, p.name, p.sku, p.stock,
                        COALESCE(SUM(CASE WHEN o.status NOT IN ('cancelled', 'completed')
                                          THEN oi.quantity ELSE 0 END), 0) AS held
                   FROM products p
                   LEFT JOIN shop_order_items oi
                     ON oi.product_id = p.id AND oi.reservation_state IN ('reserved', 'committed')
                   LEFT JOIN shop_orders o ON o.id = oi.order_id
                  GROUP BY p.id, p.name, p.sku, p.stock
                 HAVING held > p.stock
                  ORDER BY p.id"
            );

            $rows    = $stmt->fetchAll();
            $details = [];

            foreach (array_slice($rows, 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf(
                    '%s: %d on hand, %d held',
                    (string) $row['name'],
                    (int) $row['stock'],
                    (int) $row['held']
                );
            }

            $products = (int) db()->query('SELECT COUNT(*) FROM products')->fetchColumn();

            return $this->section(
                'stock',
                'Stock availability',
                $rows === [],
                $rows === []
                    ? sprintf('%d product(s) hold no more stock than they have', $products)
                    : sprintf('%d product(s) committed beyond their stock', count($rows)),
                $details,
                'admin/products'
            );
        } catch (Throwable $e) {
            return $this->failed('stock', 'Stock availability', $e);
        }
    }

    /**
     * Commission award integrity (plan §6.8 #6): an award always
     * points at a real activation, a credited award always points at
     * its wallet movement, and an approved activation is always
     * stamped as processed.
     *
     * @return array<string, mixed>
     */
    private function awards(): array
    {
        try {
            $details = [];

            $orphans = db()->query(
                'SELECT c.id, c.user_id
                   FROM commissions c
                   LEFT JOIN activations a ON a.id = c.activation_id
                  WHERE a.id IS NULL
                  ORDER BY c.id'
            )->fetchAll();

            foreach (array_slice($orphans, 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf('Award #%d has no activation', (int) $row['id']);
            }

            $unlinked = db()->query(
                "SELECT c.id
                   FROM commissions c
                   LEFT JOIN ewallet_ledger l
                     ON l.id = c.ledger_id AND l.ref_type = 'commission'
                  WHERE c.status = 'credited' AND l.id IS NULL
                  ORDER BY c.id"
            )->fetchAll();

            foreach (array_slice($unlinked, 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf('Award #%d is credited but has no commission ledger row', (int) $row['id']);
            }

            $unprocessed = db()->query(
                "SELECT id, user_id
                   FROM activations
                  WHERE status = 'approved' AND commission_processed_at IS NULL
                  ORDER BY id"
            )->fetchAll();

            foreach (array_slice($unprocessed, 0, self::DETAIL_LIMIT) as $row) {
                $details[] = sprintf(
                    'Activation #%d is approved but its commissions were never processed',
                    (int) $row['id']
                );
            }

            $problems = count($orphans) + count($unlinked) + count($unprocessed);

            return $this->section(
                'awards',
                'Award integrity',
                $problems === 0,
                $problems === 0
                    ? 'Every award points at its activation and ledger row; every approved activation is processed'
                    : sprintf(
                        '%d problem(s): %d orphan award(s), %d unlinked credit(s), %d unprocessed activation(s)',
                        $problems,
                        count($orphans),
                        count($unlinked),
                        count($unprocessed)
                    ),
                $details,
                'admin/commissions'
            );
        } catch (Throwable $e) {
            return $this->failed('awards', 'Award integrity', $e);
        }
    }

    /* ----------------------------------------------------------
     *  Upline Support stream (Phase 30F)
     * ---------------------------------------------------------- */

    /**
     * Upline Support housekeeping: both tables exist, the global switch
     * setting exists, and the award ledger reconciles against the wallet
     * and the commission stamps. Read-only, never repairs.
     *
     * @return array<string, mixed>
     */
    private function uplineSupport(): array
    {
        try {
            $tables = db()->query(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME IN ('package_upline_support_levels', 'upline_support_awards')"
            )->fetchAll(PDO::FETCH_COLUMN);

            $missing = array_values(array_diff(
                ['package_upline_support_levels', 'upline_support_awards'],
                array_map('strval', $tables)
            ));

            if ($missing !== []) {
                return $this->section(
                    'upline_support',
                    'Upline Support stream',
                    false,
                    'The Upline Support table(s) ' . implode(', ', $missing) . ' are missing',
                    ['Apply migration 033_upline_support.sql, then reload this page.'],
                    'admin/commissions?ledger=upline_support'
                );
            }

            $setting = db()->query(
                "SELECT value FROM settings WHERE key_name = 'upline_support_enabled' LIMIT 1"
            )->fetchColumn();

            if ($setting === false) {
                return $this->section(
                    'upline_support',
                    'Upline Support stream',
                    false,
                    'The upline_support_enabled setting is missing',
                    ['Apply migration 033_upline_support.sql, then reload this page.'],
                    'admin/commissions?ledger=upline_support'
                );
            }

            $enabled  = in_array(strtolower(trim((string) $setting)), ['1', 'true', 'yes', 'on'], true);
            $result   = (new UplineSupportService())->reconcile();
            $problems = count($result['problems'] ?? []);
            $details  = [];

            foreach (array_slice($result['problems'] ?? [], 0, self::DETAIL_LIMIT) as $problem) {
                $details[] = (string) $problem;
            }

            $summary = sprintf(
                'Upline Support is %s · %d award row(s) checked',
                $enabled ? 'on' : 'off',
                (int) ($result['checked'] ?? 0)
            );

            if ($problems > 0) {
                $summary .= ' — ' . $problems . ' problem(s)';
            }

            return $this->section(
                'upline_support',
                'Upline Support stream',
                $problems === 0,
                $summary,
                $details,
                'admin/commissions?ledger=upline_support'
            );
        } catch (Throwable $e) {
            return $this->failed('upline_support', 'Upline Support stream', $e);
        }
    }

    /* ----------------------------------------------------------
     *  Royalty stream (Phase 19F)
     * ---------------------------------------------------------- */

    /**
     * The Royalty month close's housekeeping (plan §9 Phase 19F): both
     * tables exist, the sixteen settings are present, and no evaluated
     * month has waited for its payment for more than 48 hours.
     *
     * A stale evaluated period is a **warning, not a failure**: the next
     * scheduled run pays it, and the money engine's own reconcile (the
     * wallet check) is the hard test. The section stays green but states
     * the warning in its summary and details.
     *
     * @return array<string, mixed>
     */
    private function royalty(): array
    {
        try {
            $tables = db()->query(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME IN ('royalty_periods', 'royalty_awards')"
            )->fetchAll(PDO::FETCH_COLUMN);

            $missing = array_values(array_diff(RoyaltyOps::TABLES, array_map('strval', $tables)));

            if ($missing !== []) {
                return $this->section(
                    'royalty',
                    'Royalty stream',
                    false,
                    'The Royalty table(s) ' . implode(', ', $missing) . ' are missing',
                    ['Apply migration 023_royalty_bonus.sql, then reload this page.'],
                    'admin/commissions?ledger=royalty'
                );
            }

            $present = array_map('strval', db()->query(
                "SELECT key_name FROM settings WHERE key_name LIKE 'royalty\\_%'"
            )->fetchAll(PDO::FETCH_COLUMN));

            $absent = array_values(array_diff(RoyaltyOps::SETTING_KEYS, $present));

            if ($absent !== []) {
                return $this->section(
                    'royalty',
                    'Royalty stream',
                    false,
                    count($absent) . ' Royalty setting(s) are missing',
                    [implode(', ', $absent)],
                    'admin/settings#settings-commissions-royalty'
                );
            }

            $ops     = RoyaltyOps::snapshot();
            $details = [];
            $stale   = 0;

            foreach ($ops['evaluated'] as $row) {
                if ($row['age_hours'] !== null && $row['age_hours'] >= self::ROYALTY_STALE_HOURS) {
                    $stale++;
                    $details[] = sprintf(
                        '%s has been evaluated for %d h with %d award(s) still unpaid',
                        $row['period'],
                        $row['age_hours'],
                        $row['pending']
                    );
                }
            }

            $summary = sprintf(
                '%d closed month(s) · %s paid all time · %d evaluated month(s) awaiting payment',
                (int) ($ops['counts']['periods'] ?? 0),
                self::money($ops['counts']['paid_all_time'] ?? 0),
                count($ops['evaluated'])
            );

            if ($stale > 0) {
                $summary .= ' — ' . $stale . ' older than ' . self::ROYALTY_STALE_HOURS
                    . ' h (warning: the scheduled close has not paid them)';
            }

            return $this->section(
                'royalty',
                'Royalty stream',
                true,
                $summary,
                $details,
                'admin/commissions?ledger=royalty'
            );
        } catch (Throwable $e) {
            return $this->failed('royalty', 'Royalty stream', $e);
        }
    }

    /* ----------------------------------------------------------
     *  Product binary stream (Phase 22H)
     * ---------------------------------------------------------- */

    /**
     * Readiness: is the master switch on, do flagged products earn points,
     * and does every member have a node? Read-only, never changes a setting.
     *
     * @return array<string, mixed>
     */
    private function binaryReadiness(): array
    {
        try {
            $streamOn = BinaryService::enabled();
            $zeroPv   = (int) db()->query(
                'SELECT COUNT(*) FROM products WHERE binary_enabled = 1 AND pv = 0'
            )->fetchColumn();
            $unplaced = (int) db()->query(
                "SELECT COUNT(*) FROM users u
                  WHERE u.role = 'member'
                    AND NOT EXISTS (SELECT 1 FROM binary_nodes n WHERE n.user_id = u.id)"
            )->fetchColumn();

            $details = [];
            $warn    = false;

            if (!$streamOn) {
                $warn = true;
                $details[] = 'The master switch is off (Settings → Commissions → Product binary). Turn it on before any order pays.';
            }
            if ($zeroPv > 0) {
                $warn = true;
                $details[] = sprintf(
                    '%d product(s) are flagged for the binary but earn 0 points — set a P.V. or switch them off.',
                    $zeroPv
                );
            }
            if ($unplaced > 0) {
                $warn = true;
                $details[] = sprintf(
                    '%d member(s) have no node — place them in the tree so their purchases can pair.',
                    $unplaced
                );
            }

            if (!$streamOn) {
                $summary = 'warn: Product binary is off — nothing is paid.';
            } elseif ($warn) {
                $summary = 'warn: stream is on, but ' . count($details) . ' item(s) need attention.';
            } else {
                $summary = 'pass: stream on; flagged products earn points and every member has a node.';
            }

            return $this->section(
                'binary_readiness',
                'Product binary readiness',
                true,
                $summary,
                $details,
                'admin/reports'
            );
        } catch (Throwable $e) {
            return $this->failed('binary_readiness', 'Product binary readiness', $e);
        }
    }

    /**
     * Points: does every cached node balance equal the append-only ledger?
     * Delegates to `BinaryService::audit()`; never repairs.
     *
     * @return array<string, mixed>
     */
    private function binaryPoints(): array
    {
        try {
            $audit  = (new BinaryService())->audit();
            $drifts = (array) ($audit['drifts'] ?? []);
            $ok     = (bool) ($audit['ok'] ?? false) && $drifts === [];

            if ($ok) {
                $summary = 'pass: every cached node balance equals the append-only ledger.';
                $details = [];
            } else {
                $summary = 'fail: ' . count($drifts) . ' point drift(s) — run `bin/binary_audit.php --fix` to recompute the caches.';
                $details = [];
                foreach (array_slice($drifts, 0, self::DETAIL_LIMIT) as $drift) {
                    $details[] = sprintf(
                        '[%s] %s',
                        (string) ($drift['kind'] ?? 'drift'),
                        (string) ($drift['message'] ?? '')
                    );
                }
            }

            return $this->section(
                'binary_points',
                'Product binary points',
                $ok,
                $summary,
                $details,
                'admin/reports'
            );
        } catch (Throwable $e) {
            return $this->failed('binary_points', 'Product binary points', $e);
        }
    }

    /**
     * Escrow: how many pending binary awards exist, how much they are worth
     * and how old the oldest one is. Read-only; the release job pays them.
     *
     * @return array<string, mixed>
     */
    private function binaryEscrow(): array
    {
        try {
            if (!BinaryAward::tableExists(db())) {
                return $this->section(
                    'binary_escrow',
                    'Product binary escrow',
                    true,
                    'pass: no binary awards table yet (the money engine is not installed).',
                    [],
                    'admin/commissions?ledger=product_binary'
                );
            }

            $row = db()->query(
                "SELECT COUNT(*) AS pending_count,
                        COALESCE(SUM(amount), 0) AS pending_total,
                        MIN(created_at) AS oldest_pending
                   FROM binary_awards
                  WHERE status = 'pending'"
            )->fetch() ?: [];

            $pending = (int) ($row['pending_count'] ?? 0);
            $total   = round((float) ($row['pending_total'] ?? 0), 2);
            $oldest  = (string) ($row['oldest_pending'] ?? '');
            $age     = '—';

            if ($oldest !== '') {
                $age = round((time() - (int) strtotime($oldest)) / 86400, 1) . ' day(s)';
            }

            $details = [];

            if ($pending === 0) {
                $summary = 'pass: no pending binary awards — nothing owed to wallets yet.';
            } else {
                $summary = sprintf(
                    'warn: %d pending binary award(s) worth ' . ECO_CURRENCY_SYMBOL . '%s, oldest %s — run the release job (`bin/unilevel_release.php --stream=binary`) after delivery + hold.',
                    $pending,
                    number_format($total, 2, '.', ','),
                    $age
                );
                $details[] = sprintf(
                    '%d pending award(s) totalling ' . ECO_CURRENCY_SYMBOL . '%s are earned but not yet credited; the oldest is %s old.',
                    $pending,
                    number_format($total, 2, '.', ','),
                    $age
                );
            }

            return $this->section(
                'binary_escrow',
                'Product binary escrow',
                true,
                $summary,
                $details,
                'admin/commissions?ledger=product_binary'
            );
        } catch (Throwable $e) {
            return $this->failed('binary_escrow', 'Product binary escrow', $e);
        }
    }

    /**
     * Release job: what the last `unilevel_release` run did for the binary
     * stream, read from the monthly cron log. Read-only.
     *
     * @return array<string, mixed>
     */
    private function binaryRelease(): array
    {
        try {
            $log = new CronLog(null, 'unilevel_release');
            $line = $log->latestLine();

            if ($line === null) {
                return $this->section(
                    'binary_release_job',
                    'Product binary release job',
                    true,
                    'warn: the release job has not written a log line yet — schedule `bin/unilevel_release.php` (hourly at :20) or run it by hand.',
                    ['Run `php bin/unilevel_release.php --doctor` to verify the lock, the log folder and the switches.'],
                    'admin/reports'
                );
            }

            $isBinary = str_contains($line, 'stream=binary');
            $isError  = str_contains($line, '[ERROR') || preg_match('/errors=([1-9][0-9]*)/', $line) === 1;

            if ($isError) {
                return $this->section(
                    'binary_release_job',
                    'Product binary release job',
                    false,
                    'fail: the last release run logged an error — read the monthly log and fix the cause.',
                    ['Pending awards stay pending and are retried on the next run; do not hand-edit award rows.'],
                    'admin/reports'
                );
            }

            if (!$isBinary) {
                return $this->section(
                    'binary_release_job',
                    'Product binary release job',
                    true,
                    'warn: the last run was `stream=unilevel` only — binary awards are not being released by the schedule.',
                    ['Run `php bin/unilevel_release.php --stream=binary --dry-run` to preview the due binary awards.'],
                    'admin/reports'
                );
            }

            $released = '0';
            if (preg_match('/released_awards=([0-9]+)/', $line, $m)) {
                $released = $m[1];
            }

            return $this->section(
                'binary_release_job',
                'Product binary release job',
                true,
                sprintf('pass: the last release run ran `stream=binary` and credited %s award(s).', $released),
                [],
                'admin/reports'
            );
        } catch (Throwable $e) {
            return $this->failed('binary_release_job', 'Product binary release job', $e);
        }
    }

    /* ----------------------------------------------------------
     *  Package binary stream (Phase 23)
     * ---------------------------------------------------------- */

    /**
     * Package readiness: is the master switch on, are flagged packages
     * earning points, and does every flagged package have points?
     * Read-only, never changes a setting.
     *
     * @return array<string, mixed>
     */
    private function binaryPackageReadiness(): array
    {
        try {
            $streamOn  = PackageBinaryService::enabled();
            $requires  = PackageBinaryService::requiresPackage();
            $zeroPv    = (int) db()->query(
                'SELECT COUNT(*) FROM packages WHERE binary_enabled = 1 AND binary_points = 0'
            )->fetchColumn();
            $flagged   = (int) db()->query(
                'SELECT COUNT(*) FROM packages WHERE binary_enabled = 1'
            )->fetchColumn();

            $details = [];
            $warn    = false;

            if (!$streamOn) {
                $warn = true;
                $details[] = 'The package binary master switch is off (Settings → Commissions → Package binary). Turn it on before any package activation pays.';
            }
            if ($zeroPv > 0) {
                $warn = true;
                $details[] = sprintf(
                    '%d package(s) are flagged for the binary but earn 0 points — set binary_points or switch them off.',
                    $zeroPv
                );
            }

            if (!$streamOn) {
                $summary = 'warn: Package binary is off — no package activation pays.';
            } elseif ($warn) {
                $summary = 'warn: package stream is on, but ' . count($details) . ' item(s) need attention.';
            } else {
                $qualified = $requires ? $flagged : $flagged;
                $summary = sprintf(
                    'pass: package stream on; %d package(s) flagged and earning.',
                    $qualified
                );
            }

            return $this->section(
                'binary_package_readiness',
                'Package binary readiness',
                true,
                $summary,
                $details,
                'admin/packages'
            );
        } catch (Throwable $e) {
            return $this->failed('binary_package_readiness', 'Package binary readiness', $e);
        }
    }

    /**
     * Package escrow: how many pending package awards exist. Package awards
     * are `credited` at creation (immediate credit), so a pending package
     * award is a failure, not a warning. Read-only.
     *
     * @return array<string, mixed>
     */
    private function binaryPackageEscrow(): array
    {
        try {
            if (!BinaryAward::tableExists(db())) {
                return $this->section(
                    'binary_package_escrow',
                    'Package binary escrow',
                    true,
                    'pass: no binary awards table yet (the money engine is not installed).',
                    [],
                    'admin/commissions?ledger=binary'
                );
            }

            $row = db()->query(
                "SELECT COUNT(*) AS pending_count,
                        COALESCE(SUM(amount), 0) AS pending_total
                   FROM binary_awards
                  WHERE source = 'activation' AND status = 'pending'"
            )->fetch() ?: [];

            $pending = (int) ($row['pending_count'] ?? 0);
            $total   = round((float) ($row['pending_total'] ?? 0), 2);

            $details = [];

            if ($pending === 0) {
                $summary = 'pass: no pending package awards — package money is credited immediately.';
            } else {
                $summary = sprintf(
                    'fail: %d pending package award(s) worth ' . ECO_CURRENCY_SYMBOL . '%s — package awards are never pending; reverse or re-stamp the activation.',
                    $pending,
                    number_format($total, 2, '.', ',')
                );
                $details[] = sprintf(
                    '%d pending package award(s) totalling ' . ECO_CURRENCY_SYMBOL . '%s exist; they must not be paid by a release job and must be corrected.',
                    $pending,
                    number_format($total, 2, '.', ',')
                );
            }

            return $this->section(
                'binary_package_escrow',
                'Package binary escrow',
                $pending === 0,
                $summary,
                $details,
                'admin/commissions?ledger=binary'
            );
        } catch (Throwable $e) {
            return $this->failed('binary_package_escrow', 'Package binary escrow', $e);
        }
    }

    /**
     * Package totals: does every stamped activation's binary_total equal the
     * sum of its live credited pair awards? Delegates to BinaryService::audit()
     * INV-P4; never repairs.
     *
     * @return array<string, mixed>
     */
    private function binaryPackageTotals(): array
    {
        try {
            $audit  = (new BinaryService())->audit();
            $drifts = (array) ($audit['drifts'] ?? []);

            $totalDrifts = array_values(array_filter($drifts, static function (array $d): bool {
                return (string) ($d['kind'] ?? '') === 'package_total_mismatch';
            }));

            $ok = $totalDrifts === [];

            if ($ok) {
                $summary = 'pass: every stamped package activation\'s binary_total matches its live pair awards.';
                $details = [];
            } else {
                $summary = 'fail: ' . count($totalDrifts) . ' package activation total(s) disagree with their live awards — run `bin/binary_audit.php --check` to see the drifts.';
                $details = [];
                foreach (array_slice($totalDrifts, 0, self::DETAIL_LIMIT) as $drift) {
                    $details[] = sprintf(
                        '[%s] %s',
                        (string) ($drift['kind'] ?? 'drift'),
                        (string) ($drift['message'] ?? '')
                    );
                }
            }

            return $this->section(
                'binary_package_totals',
                'Package binary totals',
                $ok,
                $summary,
                $details,
                'admin/reports'
            );
        } catch (Throwable $e) {
            return $this->failed('binary_package_totals', 'Package binary totals', $e);
        }
    }

    /* ----------------------------------------------------------
     *  Shape helpers
     * ---------------------------------------------------------- */

    /**
     * @param list<string> $details
     * @return array<string, mixed>
     */
    private function section(
        string $key,
        string $label,
        bool $ok,
        string $summary,
        array $details,
        string $href
    ): array {
        return [
            'key'     => $key,
            'label'   => $label,
            'ok'      => $ok,
            'summary' => $summary,
            'details' => $details,
            'href'    => $href,
        ];
    }

    /** @return array<string, mixed> */
    private function failed(string $key, string $label, Throwable $e): array
    {
        error_log(sprintf('[ecowealth] health check %s failed: %s', $key, $e->getMessage()));

        return [
            'key'     => $key,
            'label'   => $label,
            'ok'      => false,
            'summary' => 'The check could not run: ' . $e->getMessage(),
            'details' => [],
            'href'    => '',
        ];
    }

    private static function money(mixed $value): string
    {
        return $value === null ? '—' : number_format((float) $value, 2, '.', ',');
    }
}
