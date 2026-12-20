<?php
declare(strict_types=1);

/* ==============================================================
 *  UplineSupportViewTest — Phase 30E statements, exports and live feed
 *  (plan §4.3, §4.4; P30E-T1 … P30E-T4)
 * ============================================================== */

/** Build an active/inactive member row with the requested links. */
$p30eMember = static function (array $fields = []): array {
    $username = (string) ($fields['username'] ?? ('p30e_' . bin2hex(random_bytes(5))));
    $user     = test_user($username);

    db()->prepare(
        'UPDATE users
            SET role = ?, package_id = ?, sponsor_id = ?, is_active = ?, member_status = ?
          WHERE id = ?'
    )->execute([
        (string) ($fields['role'] ?? 'member'),
        array_key_exists('package_id', $fields) ? $fields['package_id'] : null,
        array_key_exists('sponsor_id', $fields) ? $fields['sponsor_id'] : null,
        (int) ($fields['is_active'] ?? 1),
        (string) ($fields['member_status'] ?? 'active'),
        (int) $user['id'],
    ]);

    $member = Member::find((int) $user['id']);
    assert_not_null($member, 'fixture member exists');

    return $member;
};

/** Configure Package A's Upline Support switches and ladder for one case. */
$p30ePackage = static function (array $options = []): array {
    $package = Package::findBySlug('package-a');
    assert_not_null($package, 'Package A is seeded');

    $packageId = (int) $package['id'];
    $enabled   = (int) ($options['enabled'] ?? 1);
    $levels    = (int) ($options['levels'] ?? 2);
    $minDirect = (int) ($options['min_directs'] ?? 1);
    $rates     = (array) ($options['rates'] ?? [1 => 10.0, 2 => 5.0]);

    db()->prepare(
        'UPDATE packages
            SET upline_support_enabled = ?,
                upline_support_levels = ?,
                upline_support_min_directs = ?
          WHERE id = ?'
    )->execute([$enabled, $levels, $minDirect, $packageId]);

    $upsert = db()->prepare(
        'INSERT INTO package_upline_support_levels (package_id, level, percent)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE percent = ?'
    );

    for ($level = 1; $level <= 10; $level++) {
        $value = number_format((float) ($rates[$level] ?? 0.0), 3, '.', '');
        $upsert->execute([$packageId, $level, $value, $value]);
    }

    $fresh = Package::find($packageId);
    assert_not_null($fresh, 'configured package exists');

    return $fresh;
};

$p30eGlobal = static function (bool $on = true): void {
    setting_set('upline_support_enabled', $on ? '1' : '0');
    setting_cache_clear();
    setting_all();
};

/** Create a fresh earner/child active member. */
$p30eChild = static function (array $parent, array $package, array $options = []) use ($p30eMember): array {
    return $p30eMember($options + [
        'sponsor_id'    => (int) $parent['id'],
        'package_id'    => (int) $package['id'],
        'is_active'     => 1,
        'member_status' => 'active',
        'role'          => 'member',
    ]);
};

/** Create a credited referral commission + its approved activation. */
$p30eCommission = static function (array $earner, array $package, float $amount = 100.0): int {
    $source       = test_user('p30e_src_' . bin2hex(random_bytes(5)));
    $activationId = Activation::create([
        'user_id'        => (int) $source['id'],
        'package_id'     => (int) $package['id'],
        'amount'         => (float) $package['price'],
        'payment_method' => 'code',
        'status'         => 'approved',
    ]);

    return Commission::create([
        'user_id'        => (int) $earner['id'],
        'type'           => 'direct_referral',
        'amount'         => $amount,
        'level'          => 1,
        'source_user_id' => (int) $source['id'],
        'package_id'     => (int) $package['id'],
        'activation_id'  => $activationId,
        'status'         => 'credited',
    ]);
};

/**
 * Build the standard Phase 30E fixture: one earner with a credited level-1
 * downline, a credited level-2 downline and one skipped inactive downline.
 *
 * @return array<string, mixed>
 */
$p30eFixture = static function (bool $run = true) use (
    $p30ePackage,
    $p30eGlobal,
    $p30eMember,
    $p30eChild,
    $p30eCommission
): array {
    $p30eGlobal(true);
    $package = $p30ePackage();
    $earner  = $p30eMember();

    $activeA   = $p30eChild($earner, $package);
    $inactiveC = $p30eChild($earner, $package, ['is_active' => 0]);
    $activeB   = $p30eChild($activeA, $package);
    $p30eChild($activeB, $package); // activeB's required active direct

    $commissionId = $p30eCommission($earner, $package, 100.0);

    if ($run) {
        (new UplineSupportService())->onCommissionAward($commissionId);
    }

    return [
        'package'      => $package,
        'earner'       => $earner,
        'activeA'      => $activeA,
        'activeB'      => $activeB,
        'inactiveC'    => $inactiveC,
        'commissionId' => $commissionId,
    ];
};

/** Render one admin commission page for a query string. */
$adminPage = static function (array $get = []): array {
    $_GET = $get + ['per_page' => '25'];
    $_SERVER['REQUEST_URI'] = '/ecowealth/system/admin/commissions?' . http_build_query($_GET);

    test_signed_in_as(test_user('p30e_admin_' . bin2hex(random_bytes(4)), 'admin'));

    $controller = new AdminCommissionController();
    $data       = $controller->context();

    ob_start();

    try {
        View::page('admin', 'admin/commissions/index', $data + [
            'page_title'  => 'Commissions',
            'current_nav' => 'admin.commissions',
            'page_css'    => [],
            'page_js'     => [],
            'live'        => Live::meta('admin.commissions', 'page'),
        ]);
    } finally {
        $html = (string) ob_get_clean();
    }

    return ['controller' => $controller, 'data' => $data, 'html' => $html];
};

/** Render one member earnings page for a query string. */
$memberPage = static function (int $userId, array $get = []): array {
    $_GET = $get + ['per_page' => '25'];
    $_SERVER['REQUEST_URI'] = '/ecowealth/system/earnings?' . http_build_query($_GET);

    test_signed_in_as(['id' => $userId, 'role' => 'member']);

    $controller = new EarningsController();
    $data       = $controller->context($userId);

    ob_start();

    try {
        View::page('member', 'member/earnings', $data + [
            'page_title'  => 'Earnings',
            'current_nav' => 'earnings',
            'page_css'    => [],
            'page_js'     => [],
            'live'        => Live::meta(Live::earningsSurface($userId), 'page'),
        ]);
    } finally {
        $html = (string) ob_get_clean();
    }

    return ['controller' => $controller, 'data' => $data, 'html' => $html];
};

return [

    /* ---------- P30E-T1: admin ledger ---------------------------- */

    'P30E-T1 admin tab renders credited and skipped rows with totals and filters' => function () use ($p30eFixture, $adminPage): void {
        $fx  = $p30eFixture();
        $tab = $adminPage(['ledger' => 'upline_support']);
        $html = $tab['html'];
        $data = $tab['data'];

        assert_same(AdminCommissionController::TAB_UPLINE_SUPPORT, $data['tab']);
        assert_same('upline_support', $data['tab']);
        assert_same(2, (int) $data['stats']['credited_rows']);
        assert_same(1, (int) $data['stats']['skipped_rows']);
        assert_same(15.0, (float) $data['stats']['credited_total']);
        assert_same(15.0, (float) $data['stats']['this_month']);
        assert_same(2, (int) $data['stats']['recipients']);
        assert_same(7.5, (float) $data['stats']['average']);
        assert_same(15.0, (float) $data['stats']['pool_total']);
        assert_same(3, $data['pager']->total);

        assert_contains('Upline Support ledger', $html);
        assert_contains('Credited total', $html);
        assert_contains('Credited rows', $html);
        assert_contains('Skipped rows', $html);
        assert_contains('Recipients', $html);
        assert_contains('Average', $html);
        assert_contains('Pool total', $html);
        assert_contains('This month', $html);
        assert_contains(money(15.0), $html);
        assert_contains(money(7.5), $html);

        assert_contains('@' . $fx['activeA']['username'], $html, 'credited level-1 row');
        assert_contains('@' . $fx['activeB']['username'], $html, 'credited level-2 row');
        assert_contains('@' . $fx['inactiveC']['username'], $html, 'skipped row');
        assert_contains('@' . $fx['earner']['username'], $html, 'earner column');
        assert_contains('inactive', $html, 'skipped row explains why');
        assert_contains('not paid', $html);
        assert_contains('Skipped', $html);
        assert_contains('Credited', $html);

        assert_contains('href="' . url('admin/commissions?ledger=upline_support') . '"', $html);
        assert_contains('admin/commissions/export?ledger=upline_support', $html);
        assert_contains('name="ledger" value="upline_support"', $html);

        foreach (['upline-support-header', 'upline-support-stats', 'upline-support-rows', 'upline-support-pagination'] as $region) {
            assert_contains('data-live-region="' . $region . '"', $html, $region . ' renders');
        }

        foreach (['name="status"', 'name="level"', 'name="package_id"', 'name="from"', 'name="to"', 'name="q"'] as $field) {
            assert_contains($field, $html, 'the admin filters include ' . $field);
        }
    },

    'P30E-T1 admin filters narrow rows and keep selected values' => function () use ($p30eFixture, $adminPage): void {
        $fx = $p30eFixture();

        $skipped = $adminPage(['ledger' => 'upline_support', 'status' => 'skipped']);
        assert_same(1, $skipped['data']['pager']->total);
        assert_same(1, count($skipped['data']['awards']));
        assert_same('skipped', $skipped['data']['awards'][0]['status']);
        assert_contains('option value="skipped" selected', $skipped['html']);
        assert_contains('@' . $fx['inactiveC']['username'], $skipped['html']);
        assert_not_contains('@' . $fx['activeA']['username'], $skipped['html']);
        assert_contains('Clear filters', $skipped['html']);

        $level = $adminPage(['ledger' => 'upline_support', 'level' => '2']);
        assert_same(1, $level['data']['pager']->total);
        assert_contains('@' . $fx['activeB']['username'], $level['html']);
        assert_not_contains('@' . $fx['inactiveC']['username'], $level['html']);

        $search = $adminPage(['ledger' => 'upline_support', 'q' => (string) $fx['inactiveC']['username']]);
        assert_same(1, $search['data']['pager']->total);
        assert_contains('value="' . e((string) $fx['inactiveC']['username']) . '"', $search['html']);

        $package = $adminPage(['ledger' => 'upline_support', 'package_id' => (string) $fx['package']['id']]);
        assert_same(3, $package['data']['pager']->total);
        assert_contains('value="' . (int) $fx['package']['id'] . '" selected', $package['html']);

        $today = $adminPage([
            'ledger' => 'upline_support',
            'from'   => date('Y-m-d'),
            'to'     => date('Y-m-d'),
        ]);
        assert_same(3, $today['data']['pager']->total);
        assert_contains('value="' . date('Y-m-d') . '"', $today['html']);

        $bogus = $adminPage(['ledger' => 'upline_support', 'status' => 'bogus']);
        assert_same(3, $bogus['data']['pager']->total, 'an unknown status falls back to no filter');
    },

    'P30E-T1 admin CSV export has the 14 documented columns and writes an audit row' => function () use ($p30eFixture, $p30ePackage, $p30eGlobal, $p30eMember, $p30eChild, $p30eCommission): void {
        $fx = $p30eFixture();

        test_signed_in_as(test_user('p30e_csv_admin_' . bin2hex(random_bytes(4)), 'admin'));

        $_GET = ['ledger' => 'upline_support'];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/admin/commissions/export?ledger=upline_support';

        $controller = new AdminCommissionController();
        $export     = $controller->uplineSupportExportPayload();

        assert_same(
            [
                'Date', 'Source commission ID', 'Earner', 'Earner commission type',
                'Earner commission level', 'Base amount', 'Recipient',
                'Recipient level', 'Rate %', 'Pool amount', 'Amount', 'Status',
                'Reason', 'Ledger ID',
            ],
            AdminCommissionController::uplineSupportCsvHeader(),
            'the admin CSV header matches §4.3'
        );
        assert_same(3, count($export['rows']));
        foreach ($export['rows'] as $row) {
            assert_count(14, $row, 'every admin CSV row has 14 columns');
        }

        $byRecipient = [];
        foreach ($export['rows'] as $row) {
            $byRecipient[(string) $row[6]] = $row;
        }

        $rowA = $byRecipient[(string) $fx['activeA']['username']] ?? null;
        $rowB = $byRecipient[(string) $fx['activeB']['username']] ?? null;
        $rowC = $byRecipient[(string) $fx['inactiveC']['username']] ?? null;
        assert_not_null($rowA, 'credited level-1 row is exported');
        assert_not_null($rowB, 'credited level-2 row is exported');
        assert_not_null($rowC, 'skipped row is exported');

        assert_same((string) $fx['commissionId'], $rowA[1], 'CSV carries source commission id');
        assert_same((string) $fx['earner']['username'], $rowA[2]);
        assert_same('direct_referral', $rowA[3]);
        assert_same('1', $rowA[4]);
        assert_same('100.00', $rowA[5]);
        assert_same('1', $rowA[7]);
        assert_same('10.000', $rowA[8]);
        assert_same('10.00', $rowA[9]);
        assert_same('10.00', $rowA[10]);
        assert_same('credited', $rowA[11]);
        assert_same('', $rowA[12]);
        assert_true($rowA[13] !== '', 'credited row carries its ledger id');

        assert_same('2', $rowB[7]);
        assert_same('5.00', $rowB[10]);
        assert_same('credited', $rowB[11]);

        assert_same('0.00', $rowC[10]);
        assert_same('skipped', $rowC[11]);
        assert_same('inactive', $rowC[12]);
        assert_same('', $rowC[13], 'a skipped row has no ledger id');

        $audit = (int) db()->query(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'upline_support.export'"
        )->fetchColumn();
        assert_same(1, $audit, 'one upline_support.export audit row');

        $_GET = ['ledger' => 'upline_support', 'status' => 'skipped'];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/admin/commissions/export?ledger=upline_support&status=skipped';
        $filtered = $controller->uplineSupportExportPayload();

        assert_same(1, count($filtered['rows']));
        assert_same('skipped', $filtered['rows'][0][11]);
        assert_same('inactive', $filtered['rows'][0][12]);
        assert_same('', $filtered['rows'][0][13], 'a skipped row has no ledger id');

        /* The routed export streams the same header and rows; no_exit keeps
         * the test runner alive. */
        $_GET = ['ledger' => 'upline_support'];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/admin/commissions/export?ledger=upline_support';
        ob_start();
        $controller->export(['no_exit' => true]);
        $csv = (string) ob_get_clean();

        $lines = array_values(array_filter(explode("\n", trim($csv))));
        assert_count(4, $lines, 'header plus three data rows');
        $streamedHeader = str_getcsv($lines[0], ',', '"', '\\');
        assert_same(AdminCommissionController::uplineSupportCsvHeader(), $streamedHeader, 'the streamed header matches the model');
        $streamedRow = str_getcsv($lines[1], ',', '"', '\\');
        assert_count(14, $streamedRow, 'each streamed row has 14 columns');
    },

    'P30E-T1 admin live feed has upline-support fragments and escapes names' => function () use ($p30eFixture): void {
        $fx = $p30eFixture();

        db()->prepare('UPDATE users SET username = ? WHERE id = ?')
            ->execute(['<b>p30e_hostile</b>', (int) $fx['inactiveC']['id']]);

        $_GET = ['ledger' => 'upline_support', 'per_page' => '25'];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/admin/commissions?ledger=upline_support';

        test_signed_in_as(test_user('p30e_live_admin_' . bin2hex(random_bytes(4)), 'admin'));

        $controller = new AdminCommissionController();
        $data       = $controller->uplineSupportContext();
        $payload    = $controller->feedPayload(3, '"admin.commissions:3:us"', $data);

        assert_same('admin.commissions', $payload['surface']);
        assert_same(
            ['upline-support-header', 'upline-support-stats', 'upline-support-rows', 'upline-support-pagination'],
            array_keys($payload['fragments'])
        );

        assert_contains('data-live-region="upline-support-header"', $payload['fragments']['upline-support-header']);
        assert_contains('Upline Support ledger', $payload['fragments']['upline-support-header']);
        assert_contains('data-live-region="upline-support-stats"', $payload['fragments']['upline-support-stats']);
        assert_contains('Credited rows', $payload['fragments']['upline-support-stats']);
        assert_contains('Skipped rows', $payload['fragments']['upline-support-stats']);

        $rows = $payload['fragments']['upline-support-rows'];
        assert_contains('data-live-region="upline-support-rows"', $rows);
        assert_contains('&lt;b&gt;p30e_hostile&lt;/b&gt;', $rows, 'hostile username is escaped');
        assert_not_contains('<b>p30e_hostile</b>', $rows);
        assert_not_contains('name="status"', $rows, 'the filter form never travels in a row fragment');
        assert_contains('data-live-region="upline-support-pagination"', $payload['fragments']['upline-support-pagination']);
    },

    /* ---------- P30E-T2: member statement ------------------------ */

    'P30E-T2 member tab shows only own credited awards and totals' => function () use ($p30eFixture, $memberPage): void {
        $fx  = $p30eFixture();
        $page = $memberPage((int) $fx['activeA']['id'], ['ledger' => 'upline_support']);
        $data = $page['data'];
        $html = $page['html'];

        assert_same(EarningsController::TAB_UPLINE_SUPPORT, $data['tab']);
        assert_same(1, (int) $data['totals']['count']);
        assert_same(10.0, (float) $data['totals']['credited']);
        assert_same(10.0, (float) $data['totals']['this_month']);
        assert_not_null($data['totals']['last_at']);
        assert_same(1, $data['pager']->total);
        assert_count(1, $data['awards']);
        assert_same((int) $fx['activeA']['id'], (int) $data['awards'][0]['user_id']);
        assert_same('credited', $data['awards'][0]['status']);

        assert_contains('Upline Support', $html);
        assert_contains('Total credited', $html);
        assert_contains('This month', $html);
        assert_contains('Last award', $html);
        assert_contains(money(10.0), $html);
        assert_contains('Level breakdown', $html);
        assert_same([1, 2], array_keys($data['levels']), 'only non-zero package ladder levels');
        assert_same(0, $data['levels'][2]['count'], 'configured level 2 has no award yet');
        $levelsCard = View::capture('member/earnings/_upline_support', [
            'levels'  => $data['levels'],
            'section' => 'levels',
        ]);
        assert_contains('Level 1', $levelsCard, 'the credited level appears');
        assert_contains('Level 2', $levelsCard, 'a non-zero configured level appears without an award');
        assert_not_contains('Level 3', $levelsCard, 'zero-rate levels stay out of the breakdown');
        assert_not_contains('Level 10', $levelsCard, 'zero-rate levels stay out of the breakdown');
        assert_contains('@' . $fx['earner']['username'], $html);
        assert_contains('Export CSV', $html);
        assert_contains('ref_type=upline_support', $html);
        assert_contains('ref_id=' . (int) $data['awards'][0]['id'], $html);

        assert_not_contains('@' . $fx['inactiveC']['username'], $html, 'skipped/other rows stay out');
        assert_not_contains('@' . $fx['activeB']['username'], $html, 'another recipient stays out');

        foreach ([
            'earnings-upline-support-stats',
            'earnings-upline-support-levels',
            'earnings-upline-support-header',
            'earnings-upline-support-rows',
            'earnings-upline-support-pagination',
        ] as $region) {
            assert_contains('data-live-region="' . $region . '"', $html, $region . ' renders');
        }

        /* ?user_id= cannot widen the statement. */
        $widened = $memberPage((int) $fx['activeA']['id'], [
            'ledger'  => 'upline_support',
            'user_id' => (string) $fx['activeB']['id'],
        ]);
        assert_same((int) $fx['activeA']['id'], (int) $widened['data']['filters']['user_id']);
        assert_count(1, $widened['data']['awards']);

        /* A member with only skipped rows sees an empty statement, but the
         * configured non-zero ladder levels still show with zero totals. */
        $skippedOnly = $memberPage((int) $fx['inactiveC']['id'], ['ledger' => 'upline_support']);
        assert_same(0, (int) $skippedOnly['data']['totals']['count']);
        assert_count(0, $skippedOnly['data']['awards']);
        assert_same([1, 2], array_keys($skippedOnly['data']['levels']), 'configured levels show with no awards');
        $emptyLevelsCard = View::capture('member/earnings/_upline_support', [
            'levels'  => $skippedOnly['data']['levels'],
            'section' => 'levels',
        ]);
        assert_contains('Level 1', $emptyLevelsCard);
        assert_contains('Level 2', $emptyLevelsCard);
        assert_not_contains('Level 3', $emptyLevelsCard);
        assert_not_contains('Level 10', $emptyLevelsCard);
        assert_contains('No Upline Support awards yet', $skippedOnly['html']);
    },

    'P30E-T2 member filters and export URL keep level, dates and search' => function () use ($p30eFixture, $memberPage): void {
        $fx = $p30eFixture();

        $page = $memberPage((int) $fx['activeA']['id'], [
            'ledger' => 'upline_support',
            'level'  => '1',
            'from'   => date('Y-m-d'),
            'to'     => date('Y-m-d'),
            'q'      => (string) $fx['earner']['username'],
        ]);

        assert_same('1', $page['data']['filters']['level']);
        assert_same((int) $fx['activeA']['id'], (int) $page['data']['filters']['user_id']);
        assert_same(1, $page['data']['pager']->total);
        assert_contains('option value="1" selected', $page['html']);
        assert_contains('value="' . date('Y-m-d') . '"', $page['html']);
        assert_contains('value="' . e((string) $fx['earner']['username']) . '"', $page['html']);
        assert_contains('earnings/export?ledger=upline_support', $page['html']);
        assert_contains('level=1', $page['html']);
        assert_contains('Clear filters', $page['html']);

        $none = $memberPage((int) $fx['activeA']['id'], [
            'ledger' => 'upline_support',
            'level'  => '2',
        ]);
        assert_same(0, $none['data']['pager']->total);
        assert_contains('No Upline Support awards match these filters', $none['html']);
        assert_contains('Clear filters', $none['html']);
    },

    'P30E-T2 level breakdown ignores non-zero rates above levels used' => function () use ($p30eFixture, $p30eMember, $memberPage): void {
        $fx        = $p30eFixture();
        $packageId = (int) $fx['package']['id'];

        /* Levels used stays 2; level 3 has a stored non-zero rate. */
        db()->prepare('UPDATE packages SET upline_support_levels = 2 WHERE id = ?')
            ->execute([$packageId]);
        db()->prepare(
            'UPDATE package_upline_support_levels SET percent = 2.000 WHERE package_id = ? AND level = 3'
        )->execute([$packageId]);

        $stmt = db()->prepare(
            'SELECT percent FROM package_upline_support_levels WHERE package_id = ? AND level = 3'
        );
        $stmt->execute([$packageId]);
        assert_same(2.0, (float) $stmt->fetchColumn(), 'level 3 has a non-zero stored rate');

        $withAward = $memberPage((int) $fx['activeA']['id'], ['ledger' => 'upline_support']);
        assert_same([1, 2], array_keys($withAward['data']['levels']), 'awards path keeps only active levels');
        $awardCard = View::capture('member/earnings/_upline_support', [
            'levels'  => $withAward['data']['levels'],
            'section' => 'levels',
        ]);
        assert_contains('Level 1', $awardCard);
        assert_contains('Level 2', $awardCard);
        assert_not_contains('Level 3', $awardCard, 'a non-zero rate above levels used stays out');

        $zero = $p30eMember(['package_id' => $packageId]);
        $noAwards = $memberPage((int) $zero['id'], ['ledger' => 'upline_support']);
        assert_same(0, (int) $noAwards['data']['totals']['count']);
        assert_same([1, 2], array_keys($noAwards['data']['levels']), 'zero-award path keeps only active levels');
        $zeroCard = View::capture('member/earnings/_upline_support', [
            'levels'  => $noAwards['data']['levels'],
            'section' => 'levels',
        ]);
        assert_contains('Level 1', $zeroCard);
        assert_contains('Level 2', $zeroCard);
        assert_not_contains('Level 3', $zeroCard, 'a non-zero rate above levels used stays out');
    },

    'P30E-T2 member CSV has 10 columns, own credited rows only and no audit row' => function () use ($p30eFixture): void {
        $fx = $p30eFixture();

        test_signed_in_as(['id' => (int) $fx['activeA']['id'], 'role' => 'member']);

        $auditBefore = (int) db()->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();

        $_GET = [
            'ledger'  => 'upline_support',
            'user_id' => (string) $fx['activeB']['id'],
            'status'  => 'skipped',
        ];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/earnings/export?ledger=upline_support';

        $controller = new EarningsController();
        $export     = $controller->uplineSupportExportPayload((int) $fx['activeA']['id']);

        assert_same(
            [
                'Date', 'Earner', 'Source commission type', 'Source commission level',
                'Base amount', 'Recipient level', 'Rate %', 'Pool amount', 'Amount',
                'Ledger ID',
            ],
            EarningsController::uplineSupportCsvHeader(),
            'the member CSV header matches §4.4'
        );
        assert_same(1, count($export['rows']), 'only the member own credited row is exported');
        assert_count(10, $export['rows'][0]);
        assert_same((string) $fx['earner']['username'], $export['rows'][0][1]);
        assert_same('direct_referral', $export['rows'][0][2]);
        assert_same('100.00', $export['rows'][0][4], 'the base is the triggering commission');
        assert_same('1', $export['rows'][0][5]);
        assert_same('10.000', $export['rows'][0][6]);
        assert_same('10.00', $export['rows'][0][7]);
        assert_same('10.00', $export['rows'][0][8]);
        assert_true($export['rows'][0][9] !== '', 'credited row carries ledger id');
        $flat = implode("\n", array_map(static fn (array $row): string => implode(',', $row), $export['rows']));
        assert_not_contains((string) $fx['activeB']['username'], $flat);
        assert_not_contains((string) $fx['inactiveC']['username'], $flat);

        $auditAfter = (int) db()->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
        assert_same($auditBefore, $auditAfter, 'a member export writes no audit row');
    },

    'P30E-T2 member live feed fragments and a credited share bumps the recipient surface' => function () use (
        $p30eFixture,
        $memberPage
    ): void {
        $fx = $p30eFixture(false);

        $beforeA = Live::revision(Live::earningsSurface((int) $fx['activeA']['id']));
        $beforeB = Live::revision(Live::earningsSurface((int) $fx['activeB']['id']));
        $beforeC = Live::revision(Live::earningsSurface((int) $fx['inactiveC']['id']));

        test_signed_in_as(['id' => (int) $fx['activeA']['id'], 'role' => 'member']);

        (new UplineSupportService())->onCommissionAward((int) $fx['commissionId']);

        assert_same($beforeA + 1, Live::revision(Live::earningsSurface((int) $fx['activeA']['id'])), 'level-1 recipient refreshes');
        assert_same($beforeB + 1, Live::revision(Live::earningsSurface((int) $fx['activeB']['id'])), 'level-2 recipient refreshes');
        assert_same($beforeC, Live::revision(Live::earningsSurface((int) $fx['inactiveC']['id'])), 'skipped recipient is untouched');

        $beforeReplay = Live::revision(Live::earningsSurface((int) $fx['activeA']['id']));
        (new UplineSupportService())->onCommissionAward((int) $fx['commissionId']);
        assert_same($beforeReplay, Live::revision(Live::earningsSurface((int) $fx['activeA']['id'])), 'a replay bumps nothing');

        $page = $memberPage((int) $fx['activeA']['id'], ['ledger' => 'upline_support']);
        $payload = $page['controller']->feedPayload(7, '"x"', $page['data']);

        assert_same('member.earnings:' . (int) $fx['activeA']['id'], $payload['surface']);
        assert_same(
            [
                'earnings-upline-support-stats',
                'earnings-upline-support-levels',
                'earnings-upline-support-header',
                'earnings-upline-support-rows',
                'earnings-upline-support-pagination',
            ],
            array_keys($payload['fragments'])
        );

        assert_contains('data-live-region="earnings-upline-support-stats"', $payload['fragments']['earnings-upline-support-stats']);
        assert_contains(money(10.0), $payload['fragments']['earnings-upline-support-stats']);
        assert_contains('data-live-region="earnings-upline-support-levels"', $payload['fragments']['earnings-upline-support-levels']);
        assert_contains('Level 1', $payload['fragments']['earnings-upline-support-levels']);
        assert_contains('Level 2', $payload['fragments']['earnings-upline-support-levels']);
        assert_not_contains('Level 3', $payload['fragments']['earnings-upline-support-levels']);
        assert_not_contains('Level 10', $payload['fragments']['earnings-upline-support-levels']);
        assert_contains('data-live-region="earnings-upline-support-header"', $payload['fragments']['earnings-upline-support-header']);
        assert_contains('data-live-region="earnings-upline-support-rows"', $payload['fragments']['earnings-upline-support-rows']);
        assert_contains('data-live-key=', $payload['fragments']['earnings-upline-support-rows']);
        assert_not_contains('name="level"', $payload['fragments']['earnings-upline-support-rows'], 'filter form stays out of the row fragment');
        assert_contains('data-live-region="earnings-upline-support-pagination"', $payload['fragments']['earnings-upline-support-pagination']);
        assert_contains('ledger=upline_support', $payload['meta']['canonical']);
    },

    /* ---------- P30E-T3: wallet labels and icons ----------------- */

    'P30E-T3 Upline Support label and icon render on the wallet statement' => function (): void {
        assert_same('Upline Support', wallet_ref_label('upline_support'));
        assert_same('bx bx-up-arrow-circle', wallet_ref_icon('upline_support'));

        $member = test_user('p30e_wallet_' . bin2hex(random_bytes(4)));
        $id     = (int) $member['id'];

        (new WalletService())->credit($id, '25.50', 'upline_support', 987654, 'Support share');

        $statement = (new WalletService())->statement($id, Wallet::filterDefaults(), 1);

        test_signed_in_as($member);

        ob_start();

        try {
            View::page('member', 'member/wallet', [
                'page_title'      => 'E-wallet',
                'current_nav'     => 'wallet',
                'page_css'        => ['assets/css/wallet.css'],
                'account'         => Wallet::account($id),
                'limits'          => (new TransferService())->usageFor(Wallet::account($id)),
                'ledger'          => $statement['rows'],
                'pager'           => $statement['pager'],
                'totals'          => $statement['totals'],
                'filters'         => Wallet::filterDefaults(),
                'statement_url'   => url('wallet'),
                'statement_title' => 'Statement',
                'show_member'     => false,
            ]);
        } finally {
            $html = (string) ob_get_clean();
        }

        assert_contains('Upline Support', $html);
        assert_contains('bx bx-up-arrow-circle', $html);
        assert_contains('Support share', $html);
    },
];
