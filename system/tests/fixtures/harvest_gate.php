<?php
declare(strict_types=1);

/* ==============================================================
 *  General Harvest gate fixtures (Phase 26B, plan §4.2, Appendix A)
 *
 *  Shared by `GeneralHarvestGateTest` (and reusable by 26C–26F) so a paid
 *  activation is built one way and the predicate cases cannot disagree
 *  about what "an active buyer" is.
 *
 *  The rule these fixtures encode (spec §2):
 *
 *      a buyer = an approved activation that carries a package,
 *                with users.package_id and users.activated_at set
 *
 *  `activation()` writes that row and the denormalised user columns the
 *  way `ActivationService::complete()` leaves them — including, for a
 *  second approval, moving `users.activated_at`. That is deliberate: the
 *  predicate reads the **first** approved purchase, so an upgrade cannot
 *  move the qualification instant (P26B-T15).
 *
 *  Rows are written directly, not through the activation forms: 26B
 *  measures the predicate, while P26C-T1 proves the four payment routes
 *  end to end against the real service. Nothing here moves money.
 *
 *  Returns one closure per helper (the harness re-requires a fixture for
 *  every case file, so named functions would collide). The plan's
 *  Appendix A names map as:
 *
 *      test_active_buyer($sponsor, $package)   → activeBuyer()
 *      test_directs($root, $count, $paid)      → directs()
 *      test_paid_late($member)                 → paidLate()
 *      test_suspended_buyer($member)           → suspendedBuyer()
 * ============================================================== */

/** The seeded packages, stable order; the fixtures need two (an upgrade). */
$packageTable = static function (): array {
    static $rows = null;

    if ($rows === null) {
        $rows = db()->query('SELECT id, price FROM packages ORDER BY id')->fetchAll();

        if (count($rows) < 2) {
            fail('The seeded packages are missing; the gate fixtures need two.');
        }
    }

    return $rows;
};

/* --------------------------------------------------------------
 *  Rows
 * -------------------------------------------------------------- */

/** One account. Registration date is fixed and irrelevant, by design. */
$account = static function (
    string $username,
    ?int $sponsorId = null,
    string $role = 'member',
    string $status = 'active',
    int $isActive = 1
): int {
    db()->prepare(
        'INSERT INTO users
           (username, email, password_hash, full_name, role, member_status,
            sponsor_id, referral_code, is_active, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $username,
        $username . '@p26b.test',
        password_hash('P26bMember@123', PASSWORD_BCRYPT),
        ucfirst(str_replace('_', ' ', $username)),
        $role,
        $status,
        $sponsorId,
        strtoupper(bin2hex(random_bytes(4))),
        $isActive,
        '2026-01-01 00:00:00',
    ]);

    return (int) db()->lastInsertId();
};

/** One user row, fresh from the database. */
$row = static function (int $userId): array {
    $statement = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $statement->execute([$userId]);

    return (array) $statement->fetch();
};

/**
 * One activation, and — when approved — the user columns `complete()`
 * leaves behind. A second approved activation for the same member models
 * an upgrade: it rewrites `users.package_id` and `users.activated_at`.
 */
$activation = static function (
    int $userId,
    string $status = 'approved',
    string $at = '2026-09-01 08:00:00',
    string $method = 'code',
    int $packageIndex = 0
) use ($packageTable): int {
    $packages = $packageTable();
    $package  = $packages[$packageIndex] ?? $packages[0];
    $approved = $status === 'approved';

    db()->prepare(
        'INSERT INTO activations
           (user_id, package_id, amount, payment_method, status, reviewed_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $userId,
        (int) $package['id'],
        number_format((float) $package['price'], 2, '.', ''),
        $method,
        $status,
        $approved ? $at : null,
    ]);

    $activationId = (int) db()->lastInsertId();

    if ($approved) {
        db()->prepare(
            "UPDATE users
                SET package_id = ?, member_status = 'active', activated_at = ?
              WHERE id = ?"
        )->execute([(int) $package['id'], $at, $userId]);
    }

    return $activationId;
};

/** A suspended paid member — the permanence proof (P26B-T3/T11). */
$suspend = static function (int $userId): void {
    db()->prepare("UPDATE users SET member_status = 'suspended' WHERE id = ?")->execute([$userId]);
};

/* --------------------------------------------------------------
 *  The plan's Appendix A helpers
 * -------------------------------------------------------------- */

/**
 * `test_active_buyer($sponsor, $package)`: the member, the approved
 * activation and the package columns; returns the user row.
 *
 * @return array<string, mixed>
 */
$activeBuyer = static function (
    ?int $sponsorId = null,
    string $username = '',
    string $at = '2026-09-01 08:00:00',
    string $method = 'code',
    int $packageIndex = 0
) use ($account, $activation, $row): array {
    static $counter = 0;
    $counter++;

    $username = $username !== '' ? $username : 'p26b_buyer_' . $counter;
    $userId   = $account($username, $sponsorId);

    $activation($userId, 'approved', $at, $method, $packageIndex);

    return $row($userId);
};

/**
 * `test_directs($root, $count, $paid)`: direct members, the first
 * `$paid` of them active buyers.
 *
 * @return list<array<string, mixed>>
 */
$directs = static function (
    int $root,
    int $count,
    int $paid = 0,
    string $at = '2026-09-01 08:00:00',
    string $prefix = 'p26b_direct'
) use ($account, $activeBuyer, $row): array {
    $members = [];

    for ($i = 1; $i <= $count; $i++) {
        $name = $prefix . '_' . $i;

        $members[] = $i <= $paid
            ? $activeBuyer($root, $name, $at)
            : $row($account($name, $root));
    }

    return $members;
};

/** `test_paid_late($member)`: a registered free account pays later. */
$paidLate = static function (
    int $userId,
    string $at = '2026-07-01 08:00:00',
    string $method = 'ewallet',
    int $packageIndex = 0
) use ($activation): void {
    $activation($userId, 'approved', $at, $method, $packageIndex);
};

/**
 * `test_suspended_buyer($member)`: paid first, suspended after.
 *
 * @return array<string, mixed>
 */
$suspendedBuyer = static function (
    ?int $sponsorId = null,
    string $username = '',
    string $at = '2026-09-02 08:00:00'
) use ($activeBuyer, $suspend, $row): array {
    $member = $activeBuyer($sponsorId, $username, $at);

    $suspend((int) $member['id']);

    return $row((int) $member['id']);
};

/**
 * Append one queue row directly, for the "no extra position" cases.
 * The live writer in 26C is `qualifyOne()`; 26B has none.
 */
$queue = static function (
    int $userId,
    string $qualifiedAt,
    string $source = 'seed',
    int $directsAt = 3
): int {
    db()->prepare(
        'INSERT INTO harvest_queue
           (user_id, qualified_at, directs_at_qualification, teammates, baseline_n, source)
         VALUES (?, ?, ?, 0, 0, ?)'
    )->execute([$userId, $qualifiedAt, $directsAt, $source]);

    return (int) db()->lastInsertId();
};

/**
 * `test_old_gate_queue($member)`: the row an **old-rule** seed would have
 * written for a member — `source = 'registration'` and the third direct's
 * registration instant rather than the activation instant. 26E's legacy
 * detector must name it; nothing here is live.
 *
 * @param array<string, mixed> $member a row from the gate fixtures
 */
$oldGateQueue = static function (
    array $member,
    ?string $at = null,
    int $directs = 3
) use ($queue, $account, $row): int {
    $userId = (int) $member['id'];

    if ($at === null) {
        $direct = $account('p26_old_direct_' . $userId, $userId);
        $at     = (string) ($row($direct)['created_at'] ?? '2026-01-01 00:00:00');
    }

    return $queue($userId, $at, 'registration', $directs);
};

/** A member's position, or null. */
$position = static fn (int $userId): ?int => (new HarvestQueue())->positionOf($userId);

/** How many positions the queue holds. */
$queueCount = static fn (): int => (int) db()->query('SELECT COUNT(*) FROM harvest_queue')->fetchColumn();

/** Count rows in one table, optionally with a WHERE clause. */
$count = static function (string $table, string $where = ''): int {
    $sql = 'SELECT COUNT(*) FROM ' . $table . ($where === '' ? '' : ' WHERE ' . $where);

    return (int) db()->query($sql)->fetchColumn();
};

/**
 * Start from an empty member tree, the reference gate and an unseeded,
 * unarmed stream. Staff rows stay: the role cases need them.
 */
$clean = static function (): void {
    db()->exec('DELETE FROM general_harvest_awards');
    db()->exec('DELETE FROM harvest_queue');
    db()->exec("DELETE FROM users WHERE role = 'member'");

    foreach ([
        'team_harvest_enabled'         => '0',
        'team_harvest_qualify_directs' => '3',
        'team_harvest_max_levels'      => '10',
        'team_harvest_ledger_since'    => '',
    ] as $key => $value) {
        setting_set($key, $value);
    }

    setting_cache_clear();
    setting_all();
};

return [
    'account'        => $account,
    'activation'     => $activation,
    'row'            => $row,
    'suspend'        => $suspend,
    'activeBuyer'    => $activeBuyer,
    'directs'        => $directs,
    'paidLate'       => $paidLate,
    'suspendedBuyer' => $suspendedBuyer,
    'queue'          => $queue,
    'oldGateQueue'   => $oldGateQueue,
    'position'       => $position,
    'queueCount'     => $queueCount,
    'count'          => $count,
    'clean'          => $clean,
];
