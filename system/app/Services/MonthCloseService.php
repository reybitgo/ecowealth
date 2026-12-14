<?php
declare(strict_types=1);

/* ==============================================================
 *  MonthCloseService — the manual month close (plan §12)
 *
 *  One press from the admin Settings page runs both month jobs in
 *  the order the schedule uses:
 *
 *      1. the unilevel close — every finished month still open,
 *         oldest first (`UnilevelCycle::close()`);
 *      2. the Royalty close — resume every `evaluated` month, then
 *         close every finished month with no header
 *         (`RoyaltyService::close()`).
 *
 *  Both jobs keep their own `CronLock` name, so a manual press and a
 *  timer run can never overlap: the second caller is told "busy" and
 *  does no work. The two locks are taken one at a time, in that order,
 *  so the unilevel close always finishes before Royalty starts.
 *
 *  A run is bounded (`$limit`, `$maxBatches`). A Royalty month that
 *  reaches the batch ceiling stays `evaluated` and the next press
 *  resumes it; the close never rewrites a closed month, an award or a
 *  snapshot.
 *
 *  This service writes no money of its own. It only calls the two
 *  engines, writes one `CronLog` line per job with `trigger=admin`, and
 *  returns the summary the card and the audit row use. If a job throws,
 *  the exception reaches the caller: the lock is released, the months
 *  already closed stay closed, and the operator can press again.
 * ============================================================== */

final class MonthCloseService
{
    /** Default Royalty payment batch size (the job's own default). */
    public const DEFAULT_LIMIT = 500;

    /** Default number of Royalty payment batches per run. */
    public const DEFAULT_MAX_BATCHES = 20;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? db();
    }

    /**
     * Close every finished month that is still open, unilevel first.
     *
     * @return array{
     *   ok:bool,
     *   skipped:?string,
     *   unilevel:?array{closed:int, periods:list<string>, members:int, qualified:int, award_total:float},
     *   royalty:?array{closed:int, periods:list<string>, paid:int, amount:float, status:?string, paused:bool},
     *   duration_ms:int
     * }
     */
    public function run(
        int $limit = self::DEFAULT_LIMIT,
        int $maxBatches = self::DEFAULT_MAX_BATCHES,
        ?int $actorId = null
    ): array {
        $limit      = max(1, min(5000, $limit));
        $maxBatches = max(1, min(1000, $maxBatches));
        $started    = microtime(true);

        $unilevelLog = new CronLog(null, 'unilevel_month_close');
        $royaltyLog  = new CronLog(null, 'royalty_month_close');

        /* --- Step 1: the unilevel close -------------------------- */

        $unilevelLock = new CronLock('unilevel_month_close');

        if (!$unilevelLock->acquire()) {
            $unilevelLog->write(
                'SKIP',
                'trigger=admin skipped: another run holds ' . $unilevelLock->path()
            );

            return [
                'ok'          => true,
                'skipped'     => 'locked',
                'unilevel'    => null,
                'royalty'     => null,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        }

        $unilevelStarted = microtime(true);

        try {
            $unilevel = [
                'closed'      => 0,
                'periods'     => [],
                'members'     => 0,
                'qualified'   => 0,
                'award_total' => 0.0,
            ];

            foreach (UnilevelCycle::pendingPeriods($this->pdo) as $period) {
                $result = UnilevelCycle::close($period, $actorId, $this->pdo);

                if ((int) $result['closed'] !== 1) {
                    continue;
                }

                $unilevel['closed']++;
                $unilevel['periods'][]     = $period;
                $unilevel['members']      += (int) $result['members'];
                $unilevel['qualified']    += (int) $result['qualified'];
                $unilevel['award_total']  += (float) $result['award_total'];
            }

            $unilevel['award_total'] = round($unilevel['award_total'], 2);

            $unilevelLog->write(
                $unilevel['closed'] > 0 ? 'OK' : 'INFO',
                sprintf(
                    'trigger=admin closed=%d period=%s members=%d qualified=%d award_total=%.2f duration=%dms',
                    $unilevel['closed'],
                    $unilevel['periods'] === [] ? '-' : implode(',', $unilevel['periods']),
                    $unilevel['members'],
                    $unilevel['qualified'],
                    $unilevel['award_total'],
                    (int) round((microtime(true) - $unilevelStarted) * 1000)
                )
            );
        } finally {
            $unilevelLock->release();
        }

        /* --- Step 2: the Royalty close --------------------------- */

        $royaltyLock = new CronLock('royalty_month_close');

        if (!$royaltyLock->acquire()) {
            $royaltyLog->write(
                'SKIP',
                'trigger=admin skipped: another run holds ' . $royaltyLock->path()
            );

            Live::touch(['admin.settings']);

            return [
                'ok'          => true,
                'skipped'     => 'royalty-locked',
                'unilevel'    => $unilevel,
                'royalty'     => null,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        }

        $royaltyStarted = microtime(true);

        try {
            /* Resume first: a month paused by its batch ceiling is paid
             * before a later month is evaluated (plan §12 rule 4). */
            $targets = array_merge(
                RoyaltyPeriod::evaluatedPeriods($this->pdo),
                RoyaltyPeriod::pendingPeriods($this->pdo)
            );

            $targets = array_values(array_unique($targets));
            sort($targets, SORT_STRING);

            $royalty = [
                'closed' => 0,
                'periods' => [],
                'paid'   => 0,
                'amount' => 0.0,
                'status' => null,
                'paused' => false,
            ];

            $service = new RoyaltyService($this->pdo);

            foreach ($targets as $period) {
                $result = $service->close($period, $limit, $maxBatches, $actorId);

                $royalty['closed']++;
                $royalty['periods'][] = $period;
                $royalty['status']    = (string) $result['status'];

                $payment = $result['payment'];

                if (is_array($payment)) {
                    $royalty['paid']   += (int) ($payment['paid'] ?? 0);
                    $royalty['amount'] += (float) ($payment['amount'] ?? 0);

                    if (($payment['resume_required'] ?? false) === true) {
                        $royalty['paused'] = true;
                    }
                }

                if ($royalty['status'] === 'evaluated') {
                    $royalty['paused'] = true;
                }
            }

            $royalty['amount'] = round($royalty['amount'], 2);

            $royaltyLog->write(
                $royalty['closed'] > 0 ? 'OK' : 'INFO',
                sprintf(
                    'trigger=admin closed=%d periods=%s paid=%d amount=%.2f paused=%d duration=%dms',
                    $royalty['closed'],
                    $royalty['periods'] === [] ? '-' : implode(',', $royalty['periods']),
                    $royalty['paid'],
                    $royalty['amount'],
                    $royalty['paused'] ? 1 : 0,
                    (int) round((microtime(true) - $royaltyStarted) * 1000)
                )
            );
        } finally {
            $royaltyLock->release();
        }

        Live::touch(['admin.settings']);

        return [
            'ok'          => true,
            'skipped'     => null,
            'unilevel'    => $unilevel,
            'royalty'     => $royalty,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }

    /**
     * The flash type and message for one run summary.
     *
     * Public and pure so the settings-page tests can pin the wording
     * without going through the controller's redirect.
     *
     * @param array<string, mixed> $summary
     * @return array{0:string, 1:string}
     */
    public static function flashFor(array $summary): array
    {
        $skipped = $summary['skipped'] ?? null;

        if ($skipped === 'locked') {
            return [
                'warning',
                'Another month close is already running. Nothing was changed; press the button again when it finishes.',
            ];
        }

        if ($skipped === 'royalty-locked') {
            return [
                'warning',
                'The unilevel close finished, but another Royalty close is running. Press Run month close again to finish Royalty.',
            ];
        }

        $unilevel = is_array($summary['unilevel'] ?? null) ? $summary['unilevel'] : [];
        $royalty  = is_array($summary['royalty'] ?? null) ? $summary['royalty'] : [];

        $closedUnilevel = (int) ($unilevel['closed'] ?? 0);
        $closedRoyalty  = (int) ($royalty['closed'] ?? 0);
        $paid           = (int) ($royalty['paid'] ?? 0);
        $amount         = (float) ($royalty['amount'] ?? 0);

        if ($closedUnilevel === 0 && $closedRoyalty === 0) {
            return [
                'info',
                'Nothing was open: every finished month is already closed. Nothing was changed.',
            ];
        }

        $message = sprintf(
            'Month close finished: %d unilevel month(s) and %d Royalty month(s) closed',
            $closedUnilevel,
            $closedRoyalty
        );

        if ($paid > 0) {
            $message .= sprintf(', %s paid to %d Royalty award(s)', money($amount), $paid);
        }

        $message .= '.';

        if (($royalty['paused'] ?? false) === true) {
            $message .= ' The Royalty payment stopped at its batch limit; press Run month close again to finish it.';
        }

        return ['success', $message];
    }
}
