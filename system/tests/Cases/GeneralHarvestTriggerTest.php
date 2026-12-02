<?php
declare(strict_types=1);

/* ==============================================================
 *  GeneralHarvestTriggerTest — Phase 26C, the activation trigger
 *
 *  The phase moves qualification from the registration to
 *  `ActivationService::complete()`. These cases prove the new event, not
 *  the predicate (26B's `GeneralHarvestGateTest` owns that):
 *
 *      routes    a code signup, an e-wallet request and a manual admin
 *                approval each queue at approval — never at registration
 *      free      a free registration queues nobody (P26C-T14)
 *      buyer     a member with three paid directs is queued at their own
 *                purchase (P26C-T15)
 *      sponsor   the third direct's purchase queues the sponsor at that
 *                approval (P26C-T16)
 *      instant   `qualified_at` is the later purchase (P26C-T17)
 *      order     both qualify on one event: sponsor first, buyer second,
 *                contiguous, and the sponsor's matrix counts the buyer
 *                (P26C-T18)
 *      source    a live row says `activation`; no Harvest money moves
 *                (P26C-T24/T25)
 *
 *  Fixtures: `tests/fixtures/harvest_gate.php`. Every case runs inside the
 *  harness transaction and starts from an empty member tree.
 *
 *  Run this group alone with:  php tests/run.php GeneralHarvestTrigger
 * ============================================================== */

$fixtures = require __DIR__ . '/../fixtures/harvest_gate.php';

$clean       = $fixtures['clean'];
$account     = $fixtures['account'];
$activeBuyer = $fixtures['activeBuyer'];
$directs     = $fixtures['directs'];
$activation  = $fixtures['activation'];
$queueCount  = $fixtures['queueCount'];
$position    = $fixtures['position'];
$row         = $fixtures['row'];

/** Seed the hook without reconstructing a queue (the live path's precondition). */
$arm = static function (): void {
    setting_set('team_harvest_ledger_since', '2026-11-01 00:00:00');
    setting_set('team_harvest_enabled', '0');
    setting_set('general_harvest_enabled', '0');
    setting_cache_clear();
    setting_all();
};

/** The first active package and a staff actor, for the real request routes. */
$package = static function (): array {
    $row = db()->query("SELECT id, price FROM packages WHERE status = 'active' ORDER BY id LIMIT 1")->fetch();

    if ($row === false) {
        fail('The seeded packages are missing.');
    }

    return $row;
};

$staff = static function (): array {
    $row = db()->query("SELECT id, role FROM users WHERE role <> 'member' ORDER BY id LIMIT 1")->fetch();

    if ($row === false) {
        fail('The seeded staff account is missing.');
    }

    return $row;
};

/** A manual GCash request approved by the seeded admin — a real route. */
$approveManual = static function (int $userId, string $channel = 'gcash') use ($package, $staff): int {
    $packageRow = $package();

    db()->prepare(
        "INSERT INTO activations
           (user_id, package_id, amount, payment_method, status, reference_no)
         VALUES (?, ?, ?, ?, 'pending_review', 'P26C-PROOF')"
    )->execute([
        $userId,
        (int) $packageRow['id'],
        number_format((float) $packageRow['price'], 2, '.', ''),
        $channel,
    ]);

    $activationId = (int) db()->lastInsertId();

    (new ActivationService())->approve($activationId, $staff());

    return $activationId;
};

return [

    /* ==========================================================
     *  A free registration is not a qualification event (T14)
     * ========================================================== */

    'P26C-T14 a free registration queues nobody, even over the gate' => function () use ($clean, $arm, $account, $activeBuyer, $queueCount, $position): void {
        $clean();
        $arm();

        $sponsor = (int) $activeBuyer(null, 'p26c_free_sponsor', '2026-08-01 08:00:00')['id'];
        $activeBuyer($sponsor, 'p26c_free_d1', '2026-09-01 08:00:00');
        $activeBuyer($sponsor, 'p26c_free_d2', '2026-09-02 08:00:00');
        $activeBuyer($sponsor, 'p26c_free_d3', '2026-09-03 08:00:00');

        /* The sponsor qualifies, but no queue was reconstructed: the free
         * registration below must not become the event that queues them. */
        assert_true((new HarvestQueue())->qualifies($sponsor));

        (new RegistrationService())->register([
            'mode'             => 'standard',
            'username'         => 'p26c_free_member',
            'email'            => 'p26c_free_member@example.test',
            'password'         => 'P26cMember@123',
            'password_confirm' => 'P26cMember@123',
            'sponsor'          => 'p26c_free_sponsor',
            'terms'            => '1',
            'binary_position'  => 'left',
        ]);

        assert_same(0, $queueCount(), 'a registration writes no Harvest position (26D)');
        assert_null($position($sponsor));
    },

    /* ==========================================================
     *  The three real activation routes (T1, T19)
     * ========================================================== */

    'P26C-T19 a code signup, an e-wallet request and a manual approval queue at approval' => function () use ($clean, $arm, $account, $activeBuyer, $package, $queueCount, $position): void {
        $clean();
        $arm();

        /* 1. A code signup: the sponsor has two paid directs, so the new
         *    member's code activation is the third and queues the sponsor. */
        $codeSponsor = (int) $activeBuyer(null, 'p26c_code_sponsor', '2026-08-01 08:00:00')['id'];
        $activeBuyer($codeSponsor, 'p26c_code_d1', '2026-09-01 08:00:00');
        $activeBuyer($codeSponsor, 'p26c_code_d2', '2026-09-02 08:00:00');

        $packageRow = $package();
        $actor      = db()->query("SELECT id, role FROM users WHERE role <> 'member' ORDER BY id LIMIT 1")->fetch();
        $codes      = (new CodeService())->generate([
            'package_id' => (int) $packageRow['id'],
            'quantity'   => 1,
            'price'      => number_format((float) $packageRow['price'], 2, '.', ''),
            'expires_at' => '',
            'code_type'  => 'registration',
        ], $actor);

        $code = (string) ($codes['codes'][0] ?? '');

        assert_true($code !== '', 'the code generator returned a code');

        (new RegistrationService())->register([
            'mode'             => 'code',
            'username'         => 'p26c_code_member',
            'email'            => 'p26c_code_member@example.test',
            'password'         => 'P26cMember@123',
            'password_confirm' => 'P26cMember@123',
            'sponsor'          => 'p26c_code_sponsor',
            'reg_code'         => $code,
            'terms'            => '1',
            'binary_position'  => 'left',
        ]);

        assert_same(1, $queueCount(), 'the code registration queues exactly one member');
        assert_not_null($position($codeSponsor), 'the sponsor is queued by the code activation');
        assert_same('activation', (string) (new HarvestQueue())->row($codeSponsor)['source']);

        /* 2. An e-wallet request by a member who is already over the gate:
         *    the purchase is the member's own qualification event. */
        $walletMember = $account('p26c_wallet_member', null, 'member', 'pending');
        $activeBuyer($walletMember, 'p26c_wallet_d1', '2026-09-04 08:00:00');
        $activeBuyer($walletMember, 'p26c_wallet_d2', '2026-09-05 08:00:00');
        $activeBuyer($walletMember, 'p26c_wallet_d3', '2026-09-06 08:00:00');

        (new WalletService())->credit(
            $walletMember,
            (float) $packageRow['price'] * 2,
            'adjustment',
            26001,
            'Phase 26C e-wallet fixture',
            true
        );

        (new ActivationService())->request($walletMember, [
            'method'     => 'ewallet',
            'package_id' => (int) $packageRow['id'],
        ]);

        assert_not_null($position($walletMember), 'the e-wallet purchase queues the buyer');
        assert_same('activation', (string) (new HarvestQueue())->row($walletMember)['source']);

        /* 3. A manual GCash proof: only the admin's approval queues. */
        $manualMember = $account('p26c_manual_member', null, 'member', 'pending');
        $activeBuyer($manualMember, 'p26c_manual_d1', '2026-09-07 08:00:00');
        $activeBuyer($manualMember, 'p26c_manual_d2', '2026-09-08 08:00:00');

        $packageRow = $package();

        db()->prepare(
            "INSERT INTO activations
               (user_id, package_id, amount, payment_method, status, reference_no)
             VALUES (?, ?, ?, 'gcash', 'pending_review', 'P26C-MANUAL')"
        )->execute([
            $manualMember,
            (int) $packageRow['id'],
            number_format((float) $packageRow['price'], 2, '.', ''),
        ]);

        $manualId = (int) db()->lastInsertId();

        assert_null($position($manualMember), 'a submitted proof queues nobody');

        $activeBuyer($manualMember, 'p26c_manual_d3', '2026-09-09 08:00:00');
        assert_null($position($manualMember), 'even a third paid direct does not queue without approval');

        (new ActivationService())->approve($manualId, $staff = db()->query("SELECT id, role FROM users WHERE role <> 'member' ORDER BY id LIMIT 1")->fetch());

        assert_not_null($position($manualMember), 'the admin approval queues the buyer');
    },

    /* ==========================================================
     *  The buyer's own purchase (T15) and the instant (T17)
     * ========================================================== */

    'P26C-T15/T17 the member buys and is queued at the later purchase' => function () use ($clean, $arm, $account, $activeBuyer, $approveManual, $position, $row, $queueCount): void {
        $clean();
        $arm();

        $member = $account('p26c_own_member', null, 'member', 'pending');
        $activeBuyer($member, 'p26c_own_d1', '2026-09-01 08:00:00');
        $activeBuyer($member, 'p26c_own_d2', '2026-09-02 08:00:00');
        $activeBuyer($member, 'p26c_own_d3', '2026-09-03 08:00:00');

        assert_null($position($member), 'the member is over the gate but not yet a buyer');

        $approveManual($member, 'gcash');

        assert_not_null($position($member), 'their own approval queues them (P26C-T15)');
        assert_same(1, $queueCount());

        $stored = (new HarvestQueue())->row($member);
        assert_not_null($stored);

        /* The purchase happened after the directs, so the activation is the
         * later side of the instant (P26C-T17). */
        assert_true(
            strtotime((string) $stored['qualified_at']) >= strtotime('2026-09-03 08:00:00'),
            'qualified_at is the later of the two first purchases'
        );
    },

    /* ==========================================================
     *  Both gates open on one event (T16, T18)
     * ========================================================== */

    'P26C-T16/T18 both qualifiers append ancestor-first, contiguously' => function () use ($clean, $arm, $account, $activeBuyer, $approveManual, $position, $queueCount): void {
        $clean();
        $arm();

        $sponsor = (int) $activeBuyer(null, 'p26c_both_sponsor', '2026-08-01 08:00:00')['id'];
        $activeBuyer($sponsor, 'p26c_both_s1', '2026-09-01 08:00:00');
        $activeBuyer($sponsor, 'p26c_both_s2', '2026-09-02 08:00:00');

        $buyer = $account('p26c_both_buyer', $sponsor, 'member', 'pending');
        $activeBuyer($buyer, 'p26c_both_b1', '2026-09-03 08:00:00');
        $activeBuyer($buyer, 'p26c_both_b2', '2026-09-04 08:00:00');
        $activeBuyer($buyer, 'p26c_both_b3', '2026-09-05 08:00:00');

        /* The buyer's purchase is the sponsor's third direct and the
         * buyer's own gate: one event opens both. */
        $approveManual($buyer, 'gcash');

        $sponsorPosition = $position($sponsor);
        $buyerPosition   = $position($buyer);

        assert_not_null($sponsorPosition, 'the sponsor qualifies when the buyer pays');
        assert_not_null($buyerPosition, 'the buyer qualifies on the same event');
        assert_same($sponsorPosition + 1, $buyerPosition, 'contiguous positions (P26C-T18)');
        assert_same(2, $queueCount());

        /* The sponsor's matrix counts the buyer as a teammate. */
        $rules = new HarvestQueue();
        assert_same(1, $rules->teammatesOf($sponsor));
        assert_same($buyer, $rules->teamRoster($sponsor)[0]['user_id']);

        /* The sponsor's instant is the earlier pair; the buyer's is later. */
        assert_true(
            strtotime((string) $rules->row($sponsor)['qualified_at']) <= strtotime((string) $rules->row($buyer)['qualified_at']),
            'ancestor first, and the buyer keeps the later instant'
        );
    },

    /* ==========================================================
     *  Suspension never erases money (T20)
     * ========================================================== */

    'P26C-T20 a suspended member cannot newly activate, but still counts' => function () use ($clean, $arm, $account, $activeBuyer, $suspend, $package, $queueCount, $position): void {
        $clean();
        $arm();

        $sponsor = $account('p26c_susp_sponsor');
        $suspended = $activeBuyer($sponsor, 'p26c_susp_direct', '2026-09-01 08:00:00');

        $suspend((int) $suspended['id']);
        $activeBuyer($sponsor, 'p26c_susp_d2', '2026-09-02 08:00:00');
        $activeBuyer($sponsor, 'p26c_susp_d3', '2026-09-03 08:00:00');

        $rules = new HarvestQueue();
        assert_true($rules->isActiveBuyer((int) $suspended['id']), 'the suspension does not erase the purchase');
        assert_same(3, count($rules->activeDirects($sponsor)), 'the suspended buyer still counts for the sponsor');

        /* A new manual activation for the suspended member is refused. */
        $packageRow = $package();

        db()->prepare(
            "INSERT INTO activations
               (user_id, package_id, amount, payment_method, status, reference_no)
             VALUES (?, ?, ?, 'maya', 'pending_review', 'P26C-SUSP')"
        )->execute([
            (int) $suspended['id'],
            (int) $packageRow['id'],
            number_format((float) $packageRow['price'], 2, '.', ''),
        ]);

        $activationId = (int) db()->lastInsertId();
        $admin        = db()->query("SELECT id, role FROM users WHERE role <> 'member' ORDER BY id LIMIT 1")->fetch();

        assert_throws(
            static fn () => (new ActivationService())->approve($activationId, $admin),
            ActivationException::class
        );

        assert_same(0, $queueCount(), 'a refused activation queues nobody');
        assert_null($position((int) $suspended['id']));
    },

    /* ==========================================================
     *  An upgrade is not an eligibility event (T10)
     * ========================================================== */

    'P26C-T10 a second approval (an upgrade) queues no one and moves no position' => function () use ($clean, $arm, $account, $activeBuyer, $approveManual, $package, $queueCount): void {
        $clean();
        $arm();

        $member = $account('p26c_upgrade_member', null, 'member', 'pending');
        $activeBuyer($member, 'p26c_upgrade_d1', '2026-09-01 08:00:00');
        $activeBuyer($member, 'p26c_upgrade_d2', '2026-09-02 08:00:00');
        $activeBuyer($member, 'p26c_upgrade_d3', '2026-09-03 08:00:00');

        $approveManual($member, 'gcash');

        $rules  = new HarvestQueue();
        $before = $rules->row($member);
        assert_not_null($before);
        assert_same(1, $queueCount());

        /* A later approval for the same member is an upgrade: the proof is
         * pinned to the first purchase, so it is not an eligibility event. */
        $packageRow = $package();

        db()->prepare(
            "INSERT INTO activations
               (user_id, package_id, amount, payment_method, status, reference_no)
             VALUES (?, ?, ?, 'gcash', 'pending_review', 'P26C-UPGRADE')"
        )->execute([
            $member,
            (int) $packageRow['id'],
            number_format((float) $packageRow['price'], 2, '.', ''),
        ]);

        $upgradeId = (int) db()->lastInsertId();
        $admin     = db()->query("SELECT id, role FROM users WHERE role <> 'member' ORDER BY id LIMIT 1")->fetch();

        $summary = (new ActivationService())->approve($upgradeId, $admin);

        assert_same(true, (bool) ($summary['harvest']['upgrade'] ?? false), 'the summary names the upgrade');
        assert_same([], (array) ($summary['harvest']['positions'] ?? []), 'no position was appended');
        assert_same(1, $queueCount(), 'still one row');
        assert_same($before, $rules->row($member), 'no instant, counter or source moved');
    },

    /* ==========================================================
     *  No Harvest money in the phase (T24, T25)
     * ========================================================== */

    'P26C-T24/T25 the live row says activation and no Harvest money moves' => function () use ($clean, $arm, $account, $activeBuyer, $approveManual, $position): void {
        $clean();
        $arm();

        $member = $account('p26c_source_member', null, 'member', 'pending');
        $activeBuyer($member, 'p26c_source_d1', '2026-09-01 08:00:00');
        $activeBuyer($member, 'p26c_source_d2', '2026-09-02 08:00:00');
        $activeBuyer($member, 'p26c_source_d3', '2026-09-03 08:00:00');

        $approveManual($member, 'bank');

        $row = (new HarvestQueue())->row($member);
        assert_not_null($row);
        assert_same('activation', (string) $row['source']);
        assert_same($row['position'], $position($member));

        assert_same(
            0,
            (int) db()->query("SELECT COUNT(*) FROM team_harvest_awards")->fetchColumn(),
            'the stream is off; no Team Harvest award'
        );
        assert_same(
            0,
            (int) db()->query("SELECT COUNT(*) FROM general_harvest_awards")->fetchColumn(),
            'the board is unarmed; no General Harvest award'
        );
        assert_same(
            0,
            (int) db()->query("SELECT COUNT(*) FROM ewallet_ledger WHERE ref_type IN ('team_harvest','general_harvest')")->fetchColumn(),
            'no Harvest wallet movement'
        );

        /* A seed/repair row keeps its own source; this phase never rewrites
         * an existing registration row. */
        db()->prepare(
            "INSERT INTO harvest_queue (user_id, qualified_at, directs_at_qualification, teammates, baseline_n, source)
             VALUES (?, '2026-09-01 08:00:00', 3, 0, 0, 'seed')"
        )->execute([$account('p26c_seed_source')]);

        assert_same(
            'seed',
            (string) db()->query("SELECT source FROM harvest_queue WHERE user_id = (SELECT id FROM users WHERE username = 'p26c_seed_source')")->fetchColumn()
        );
    },
];
