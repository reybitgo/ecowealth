<?php
declare(strict_types=1);

/* ==============================================================
 *  MemberGenealogyLiveTest — the member's own genealogy page
 *
 *  The page is a per-member surface (`member.genealogy:{id}`) whose
 *  ETag also includes the shared `member.genealogy` team revision.
 *  These cases pin:
 *
 *    · a registration, an activation and a status change bump the
 *      shared revision, so the page ETag moves;
 *    · the feed renders the heading badges, team chain, direct-recruit
 *      count/rows/pagination and the team-by-level card;
 *    · an out-of-range recruits page is clamped and the empty team-chain /
 *      team states render inside their regions;
 *    · the page declares its live surface and regions;
 *    · (Phase 20F) the Team Harvest badge shows the reader's position and
 *      each queued downline member's, and `—` for everyone else.
 * ============================================================== */

$harvest        = require __DIR__ . '/../fixtures/harvest_money.php';
$generalHarvest = require __DIR__ . '/../fixtures/general_harvest.php';

$makeMember = static function (string $username = '', string $role = 'member'): array {
    return test_user(
        $username !== '' ? $username : 'mgl_' . bin2hex(random_bytes(4)),
        $role
    );
};

$packageA = static function (): array {
    $package = Package::findBySlug('package-a');
    assert_not_null($package);

    return $package;
};

return [
    'the genealogy surface is per user and team writes bump the shared revision' => function () use ($makeMember, $packageA): void {
        $sponsor = $makeMember();
        $sponsorId = (int) $sponsor['id'];

        assert_same('member.genealogy:' . $sponsorId, Live::genealogySurface($sponsorId));

        $before = Live::revision(Live::GENEALOGY_TEAM);

        $username = 'mgl_reg_' . bin2hex(random_bytes(4));

        $registration = (new RegistrationService())->register([
            'mode'             => 'pending',
            'username'         => $username,
            'email'            => $username . '@test.local',
            'full_name'        => 'Genealogy Recruit',
            'phone'            => '',
            'password'         => 'Member@1234',
            'password_confirm' => 'Member@1234',
            'sponsor'          => (string) $sponsor['username'],
            'package_id'       => '',
            'reg_code'         => '',
            'terms'            => true,
            'binary_position'  => 'right',
        ], null);

        assert_same($before + 1, Live::revision(Live::GENEALOGY_TEAM), 'registration');

        /* The page ETag embeds the shared revision, so the next poll is a
         * 200 for every open genealogy page. */
        $scopeBefore = Live::scope([], $sponsorId) . '|team:' . $before;
        $scopeAfter  = Live::scope([], $sponsorId) . '|team:' . Live::revision(Live::GENEALOGY_TEAM);
        $etagBefore  = Live::etag(Live::genealogySurface($sponsorId), 0, $scopeBefore);
        $etagAfter   = Live::etag(Live::genealogySurface($sponsorId), 0, $scopeAfter);

        assert_not_same($etagBefore, $etagAfter);

        /* A status change moves the badge on every ancestor's page. */
        $before = Live::revision(Live::GENEALOGY_TEAM);

        Member::setStatus((int) $registration['user_id'], 'suspended');

        assert_same($before + 1, Live::revision(Live::GENEALOGY_TEAM), 'status change');

        /* An activation sets the package/active status shown in the self
         * row and in the ancestors' team lists. */
        $package    = $packageA();
        $activating = $makeMember();
        $activationId = Activation::create([
            'user_id'        => (int) $activating['id'],
            'package_id'     => (int) $package['id'],
            'amount'         => (float) $package['price'],
            'payment_method' => 'code',
            'status'         => 'approved',
        ]);

        $before = Live::revision(Live::GENEALOGY_TEAM);

        (new ActivationService())->complete($activationId);

        assert_same($before + 1, Live::revision(Live::GENEALOGY_TEAM), 'activation');
    },

    'the genealogy feed renders the team chain, recruits and team levels' => function () use ($makeMember): void {
        $juan  = Member::findByUsername('juan');
        $maria = Member::findByUsername('maria');
        assert_not_null($juan);
        assert_not_null($maria);

        $juanId  = (int) $juan['id'];
        $mariaId = (int) $maria['id'];

        test_signed_in_as($juan);

        db()->prepare('UPDATE users SET username = ? WHERE id = ?')
            ->execute(['<script>alert(1)</script>', $mariaId]);

        try {
            $_GET = [];
            $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy';

            $controller = new GenealogyController();
            $payload    = $controller->feedPayload(
                3,
                '"member.genealogy:' . $juanId . ':3:abc"',
                $controller->genealogyContext(Member::find($juanId))
            );

            assert_true($payload['ok']);
            assert_same('member.genealogy:' . $juanId, $payload['surface']);
            assert_same(3, $payload['revision']);
            assert_same(
                [
                    'genealogy-header',
                    'genealogy-team-chain',
                    'genealogy-recruits-count',
                    'genealogy-recruits-rows',
                    'genealogy-recruits-pagination',
                    'genealogy-team',
                ],
                array_keys($payload['fragments'])
            );

            $header     = $payload['fragments']['genealogy-header'];
            $teamChain  = $payload['fragments']['genealogy-team-chain'];
            $count      = $payload['fragments']['genealogy-recruits-count'];
            $rows       = $payload['fragments']['genealogy-recruits-rows'];
            $pagination = $payload['fragments']['genealogy-recruits-pagination'];
            $team       = $payload['fragments']['genealogy-team'];

            assert_contains('data-live-region="genealogy-header"', $header);
            assert_contains('4 in team', $header);
            assert_contains('2 levels', $header);

            assert_contains('data-live-region="genealogy-team-chain"', $teamChain);
            assert_contains('· you', $teamChain);
            assert_contains('Juan Dela Cruz', $teamChain, 'the self row shows the full name');
            assert_contains('L1', $teamChain);
            assert_contains('Direct recruits', $teamChain, 'level 1 is the direct leg');
            assert_contains('L2', $teamChain);
            assert_contains('peter', $teamChain);
            assert_contains('sarah', $teamChain);
            assert_not_contains('admin', $teamChain, 'the team chain never shows the member\'s uplines');

            /* The logged-in member is the first row, above the level rows. */
            $selfPos = strpos($teamChain, 'Juan Dela Cruz');
            $l1Pos   = strpos($teamChain, 'L1');
            assert_true(
                $selfPos !== false && $l1Pos !== false && $selfPos < $l1Pos,
                'the member own row sits above the team chain'
            );

            assert_contains('data-live-region="genealogy-recruits-count"', $count);
            assert_contains('>1<', $count);

            assert_contains('data-live-region="genealogy-recruits-rows"', $rows);
            assert_contains('data-live-key="' . $mariaId . '"', $rows);
            assert_contains('&lt;script&gt;alert(1)&lt;/script&gt;', $rows);
            assert_not_contains('<script>alert(1)</script>', $rows);
            assert_contains('Maria Santos', $rows);
            assert_contains('Package A', $rows);
            assert_contains('Active', $rows);

            assert_contains('data-live-region="genealogy-recruits-pagination"', $pagination);
            assert_contains('Rows per page', $pagination);
            assert_contains('Recruits', $pagination);

            assert_contains('data-live-region="genealogy-team"', $team);
            assert_contains('Level 2', $team);
            assert_contains('peter', $team);
            assert_contains('sarah', $team);
            assert_contains('david', $team);
            assert_contains('Pending', $team);

            /* Each row names the upline that sponsored it: the member,
             * an arrow glyph, then the sponsor. Maria is the sponsor of
             * all three level-2 members and is currently renamed to a
             * script tag, so this also proves the sponsor is escaped and
             * that the ASCII "-->" never reaches the page. */
            assert_contains('team-sponsor-arrow', $team);
            assert_contains('→', $team, 'the arrow is a glyph, not ASCII art');
            assert_contains('sponsored by', $team, 'screen readers hear the relationship');
            assert_contains('&lt;script&gt;alert(1)&lt;/script&gt;', $team, 'the sponsor name is escaped');
            assert_not_contains('<script>alert(1)</script>', $team);
            assert_not_contains('-->', $team);

            assert_same(url('genealogy'), $payload['meta']['canonical']);
        } finally {
            db()->prepare('UPDATE users SET username = ? WHERE id = ?')->execute(['maria', $mariaId]);
        }
    },

    'the genealogy feed clamps the recruits page and renders the empty states' => function () use ($makeMember): void {
        $viewer   = $makeMember();
        $viewerId = (int) $viewer['id'];

        for ($i = 1; $i <= 6; $i++) {
            $recruit = $makeMember('mgl_rec_' . $i . '_' . bin2hex(random_bytes(2)));

            db()->prepare('UPDATE users SET sponsor_id = ? WHERE id = ?')
                ->execute([$viewerId, (int) $recruit['id']]);
        }

        test_signed_in_as($viewer);

        $_GET = ['page' => '99', 'per_page' => '5'];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy?page=99&per_page=5';

        $controller = new GenealogyController();
        $payload    = $controller->feedPayload(
            1,
            '"member.genealogy:' . $viewerId . ':1:def"',
            $controller->genealogyContext(Member::find($viewerId))
        );

        $header = $payload['fragments']['genealogy-header'];
        $teamChain = $payload['fragments']['genealogy-team-chain'];
        $count  = $payload['fragments']['genealogy-recruits-count'];
        $rows   = $payload['fragments']['genealogy-recruits-rows'];
        $team   = $payload['fragments']['genealogy-team'];

        assert_contains('6 in team', $header);
        assert_contains('1 level', $header);
        assert_contains('· you', $teamChain, 'the self row still renders at the top');
        assert_contains('Direct recruits', $teamChain);
        assert_contains('6 members', $teamChain);
        assert_contains('>6<', $count);
        assert_contains('data-live-key=', $rows);
        assert_not_contains('No direct recruits yet', $rows);
        assert_contains('No second-level members yet', $team);

        assert_same(2, $payload['meta']['page']);
        assert_same(2, $payload['meta']['pages']);
        assert_same(6, $payload['meta']['total']);
        assert_contains('page=2', (string) $payload['meta']['canonical']);
        assert_contains('per_page=5', (string) $payload['meta']['canonical']);
    },

    'the team chain shows an empty state for a member with no team' => function () use ($makeMember): void {
        $viewer   = $makeMember();
        $viewerId = (int) $viewer['id'];

        test_signed_in_as($viewer);

        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy';

        $controller = new GenealogyController();
        $payload    = $controller->feedPayload(
            2,
            '"member.genealogy:' . $viewerId . ':2:abc"',
            $controller->genealogyContext(Member::find($viewerId))
        );

        $teamChain = $payload['fragments']['genealogy-team-chain'];

        assert_contains('· you', $teamChain);
        assert_contains('No team yet', $teamChain);
        assert_not_contains('Direct recruits', $teamChain, 'no level rows when the team is empty');
    },

    'the team-by-level cards paginate on their own, ten rows by default' => function () use ($makeMember): void {
        $viewer   = $makeMember();
        $viewerId = (int) $viewer['id'];

        /* One direct recruit, twelve members under them, and a single
         * member at level three: the level-2 card needs two pages while
         * level 3 stays on its only page. */
        $recruit   = $makeMember();
        $recruitId = (int) $recruit['id'];

        db()->prepare('UPDATE users SET sponsor_id = ? WHERE id = ?')
            ->execute([$viewerId, $recruitId]);

        $level2    = [];
        $level2Ids = [];

        for ($i = 1; $i <= 12; $i++) {
            $member = $makeMember('mgl_pg_' . $i . '_' . bin2hex(random_bytes(2)));

            $level2[$i]    = (string) $member['username'];
            $level2Ids[$i] = (int) $member['id'];

            db()->prepare('UPDATE users SET sponsor_id = ? WHERE id = ?')
                ->execute([$recruitId, $level2Ids[$i]]);
        }

        $third         = $makeMember('mgl_pg3_' . bin2hex(random_bytes(3)));
        $thirdUsername = (string) $third['username'];

        db()->prepare('UPDATE users SET sponsor_id = ? WHERE id = ?')
            ->execute([$level2Ids[1], (int) $third['id']]);

        test_signed_in_as($viewer);

        $controller = new GenealogyController();

        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy';

        $team = $controller->feedPayload(
            1,
            '"member.genealogy:' . $viewerId . ':1:abc"',
            $controller->genealogyContext(Member::find($viewerId))
        )['fragments']['genealogy-team'];

        /* The chip counts the whole level; the footer says which slice. */
        assert_contains('12 members', $team);
        assert_contains('Showing 1–10 of 12', $team);
        assert_contains('<option value="10" selected>10</option>', $team, 'ten rows is the default');
        assert_contains('name="level2_per_page"', $team, 'the size control is namespaced to level 2');
        assert_contains('name="level3_per_page"', $team, 'level 3 has its own size control');
        assert_contains($level2[1], $team);
        assert_contains($level2[10], $team);
        assert_not_contains($level2[11], $team, 'the eleventh member waits on page two');
        assert_contains($thirdUsername, $team);
        assert_contains('Showing 1–1 of 1', $team);

        /* Five rows a page, second page: rows 6–10 only, and level 3
         * ignores the level-2 query keys. */
        $_GET = ['level2_page' => '2', 'level2_per_page' => '5'];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy?level2_page=2&level2_per_page=5';

        $team = $controller->feedPayload(
            1,
            '"member.genealogy:' . $viewerId . ':1:def"',
            $controller->genealogyContext(Member::find($viewerId))
        )['fragments']['genealogy-team'];

        assert_contains('Showing 6–10 of 12', $team);
        assert_contains('<option value="5" selected>5</option>', $team);
        assert_contains($level2[6], $team);
        assert_contains($level2[10], $team);
        assert_not_contains($level2[5], $team);
        assert_not_contains($level2[11], $team);
        assert_contains('level2_page=1', $team, 'the pager links back to page one');
        assert_contains($thirdUsername, $team, 'level 3 keeps its own page');

        /* An unoffered size falls back to the default of ten. */
        $_GET = ['level2_per_page' => '7'];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy?level2_per_page=7';

        $team = $controller->feedPayload(
            1,
            '"member.genealogy:' . $viewerId . ':1:ghi"',
            $controller->genealogyContext(Member::find($viewerId))
        )['fragments']['genealogy-team'];

        assert_contains('Showing 1–10 of 12', $team);
        assert_contains('<option value="10" selected>10</option>', $team);
    },

    /* ==========================================================
     *  P20F-T11 — the Harvest position badge
     * ========================================================== */

    'P20F-T11 the badge shows the reader and every queued downline member, and — for the rest' => function () use ($harvest): void {
        $clean   = $harvest['clean'];
        $arm     = $harvest['arm'];
        $account = $harvest['account'];

        $clean();
        $arm();

        $root = $account('mgl_p20f_root');

        $directs = [];

        for ($i = 1; $i <= 3; $i++) {
            $directs[$i] = $account('mgl_p20f_d' . $i, $root);
        }

        (new TeamHarvestService())->onQualified($root);

        /* The first direct qualifies too: three directs of their own. */
        for ($i = 1; $i <= 3; $i++) {
            $account('mgl_p20f_d1_' . $i, $directs[1]);
        }

        (new TeamHarvestService())->onQualified($directs[1]);

        $rootPosition  = (new HarvestQueue())->positionOf($root);
        $childPosition = (new HarvestQueue())->positionOf($directs[1]);

        assert_not_null($rootPosition);
        assert_not_null($childPosition);

        test_signed_in_as(test_user('mgl_p20f_root'));

        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy';

        $controller = new GenealogyController();
        $data       = $controller->genealogyContext(Member::find($root));
        $payload    = $controller->feedPayload(3, '"member.genealogy:' . $root . ':3:x"', $data);

        assert_same($rootPosition, (int) $data['harvest_position'], 'the reader’s own position');
        assert_same($childPosition, (int) ($data['harvest_positions'][$directs[1]] ?? 0), 'the qualified child’s position');
        assert_same(false, isset($data['harvest_positions'][$directs[2]]), 'an unqualified direct has no position');

        $header = $payload['fragments']['genealogy-header'];
        $rows   = $payload['fragments']['genealogy-recruits-rows'];

        assert_contains('Harvest #' . $rootPosition, $header, 'the reader’s badge');

        $qualifiedRow = static function (int $id) use ($rows): string {
            $pattern = '/<tr data-live-key="' . $id . '"(?:(?!<\/tr>).)*?<\/tr>/s';

            return preg_match($pattern, $rows, $m) === 1 ? $m[0] : '';
        };

        assert_contains('#' . $childPosition, $qualifiedRow($directs[1]), 'the queued downline member carries a badge');
        assert_contains('—', $qualifiedRow($directs[2]), 'an unqualified direct reads a dash');
        assert_not_contains('#', $qualifiedRow($directs[2]), 'an unqualified direct carries no position');

        /* The team-by-level card repeats the same badge on every row. */
        $team = $payload['fragments']['genealogy-team'];

        assert_contains('data-live-region="genealogy-team"', $team);
        assert_contains('—', $team, 'the three unqualified level-2 members read a dash');
        assert_not_contains('Team Harvest position', $team, 'none of them is queued');

        /* A member who has not qualified keeps no badge in the heading. */
        test_signed_in_as(test_user('mgl_p20f_d2'));

        $unqualified = $controller->genealogyContext(Member::find($directs[2]));

        assert_same(null, $unqualified['harvest_position']);
        assert_same(false, isset($unqualified['harvest_positions'][$directs[2]]));

        $unqualifiedPayload = $controller->feedPayload(
            4,
            '"member.genealogy:' . $directs[2] . ':4:x"',
            $unqualified
        );

        assert_not_contains('Harvest #', $unqualifiedPayload['fragments']['genealogy-header']);
    },

    'the genealogy page declares its live surface and regions' => function (): void {
        $juan = Member::findByUsername('juan');
        assert_not_null($juan);

        $juanId = (int) $juan['id'];

        test_signed_in_as($juan);

        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy';

        $controller = new GenealogyController();
        $data       = $controller->genealogyContext(Member::find($juanId));

        ob_start();

        try {
            View::page('member', 'member/genealogy', $data + [
                'page_title'  => 'Genealogy',
                'current_nav' => 'genealogy',
                'page_css'    => ['assets/css/membership.css'],
                'page_js'     => ['assets/js/app-table-scroll.js'],
                'live'        => Live::meta(Live::genealogySurface($juanId), 'page'),
            ]);
        } finally {
            $html = (string) ob_get_clean();
        }

        assert_contains('data-live-surface="member.genealogy:' . $juanId . '"', $html);
        assert_contains('data-live-enabled="1"', $html);
        assert_contains('data-live-interval="30000"', $html);
        assert_contains('data-live-region="genealogy-header"', $html);
        assert_contains('data-live-region="genealogy-team-chain"', $html);
        assert_contains('data-live-region="genealogy-recruits-count"', $html);
        assert_contains('data-live-region="genealogy-recruits-rows"', $html);
        assert_contains('data-live-region="genealogy-recruits-pagination"', $html);
        assert_contains('data-live-region="genealogy-team"', $html);
        assert_contains('app-table-scroll.js', $html);
        assert_contains('data-table-scroll-top', $html);
        assert_contains('genealogy-direct-card', $html);
        assert_contains('data-live-status', $html);
        assert_not_contains('data-live-stale', $html, 'the page has no held form region');
        assert_not_contains('data-live-hold', $html);
        assert_contains('id="genealogyReferral"', $html);
        assert_contains('data-copy=', $html);
        assert_contains('Rows per page', $html);
    },

    /* ==========================================================
     *  P21F-T11 — the Harvest badge: position and node
     * ========================================================== */

    'P21F-T11 the badge shows the reader’s position and node and each queued downline member' => function () use ($generalHarvest): void {
        $clean   = $generalHarvest['clean'];
        $seed    = $generalHarvest['seedMarker'];
        $switch  = $generalHarvest['switch'];
        $queue   = $generalHarvest['queue'];
        $arm     = $generalHarvest['arm'];
        $account = $generalHarvest['account'];

        $clean();
        $seed();

        $root    = $account('mgl_gh_root');
        $directs = [];

        for ($i = 1; $i <= 3; $i++) {
            $directs[$i] = $account('mgl_gh_d' . $i, $root);
        }

        /* The second position is a real gate holder: three paid directs of
         * their own (not queued, so the queue stays at two positions). */
        for ($i = 1; $i <= 3; $i++) {
            $account('mgl_gh_d1_leaf' . $i, $directs[1]);
        }

        $queue([$root, $directs[1]]);   /* #1 and #2 */
        $arm();                          /* baseline at N = 2, switch off */
        $switch(true);
        (new GeneralHarvestService())->settle(2);

        test_signed_in_as(test_user('mgl_gh_root'));

        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/ecowealth/system/genealogy';

        $controller = new GenealogyController();
        $data       = $controller->genealogyContext(Member::find($root));
        $payload    = $controller->feedPayload(3, '"member.genealogy:' . $root . ':3:x"', $data);

        assert_same(1, (int) $data['harvest_position'], 'the reader is position #1');
        assert_same(0, (int) $data['harvest_node'], 'the reader is node 0');
        assert_same(2, (int) ($data['harvest_positions'][$directs[1]] ?? 0), 'the queued direct is #2');
        assert_same(false, isset($data['harvest_positions'][$directs[2]]), 'an unqualified direct has no position');

        $header = $payload['fragments']['genealogy-header'];
        $rows   = $payload['fragments']['genealogy-recruits-rows'];

        assert_contains('Harvest #1', $header, 'the reader’s position');
        assert_contains('node 0', $header, 'the reader’s board node');

        $row = static function (int $id) use ($rows): string {
            $pattern = '/<tr data-live-key="' . $id . '"(?:(?!<\/tr>).)*?<\/tr>/s';

            return preg_match($pattern, $rows, $match) === 1 ? $match[0] : '';
        };

        assert_contains('#2', $row($directs[1]), 'the queued downline member carries a position');
        assert_contains('—', $row($directs[2]), 'an unqualified direct reads a dash');
        assert_not_contains('#', $row($directs[2]), 'an unqualified direct carries no position');

        /* A member who has not qualified keeps no badge and no node. */
        $unqualified = $controller->genealogyContext(Member::find($directs[2]));

        assert_same(null, $unqualified['harvest_position']);
        assert_same(null, $unqualified['harvest_node']);

        $unqualifiedPayload = $controller->feedPayload(
            4,
            '"member.genealogy:' . $directs[2] . ':4:x"',
            $unqualified
        );

        assert_not_contains('Harvest #', $unqualifiedPayload['fragments']['genealogy-header']);
    },

    'an unplaced member gets the binary tree page, not a redirect loop' => function () use ($makeMember): void {
        $unplaced = $makeMember('mgl_binary_unplaced_' . bin2hex(random_bytes(3)));
        test_signed_in_as($unplaced);

        /* Binary officially on: the binary page is a destination. With
         * both streams off a direct link falls back to the sponsor tree. */
        setting_set('binary_enabled', '1');
        setting_cache_clear();

        assert_null(BinaryNode::forUser((int) $unplaced['id']), 'the fixture member holds no binary node');

        $_GET['view'] = 'binary';

        ob_start();

        try {
            (new GenealogyController())->index();
        } finally {
            $html = (string) ob_get_clean();
            unset($_GET['view'], $_GET['root'], $_GET['depth']);
        }

        /* The page answers with a next step instead of redirecting the member
         * back to this same URL until the browser gives up
         * (ERR_TOO_MANY_REDIRECTS). */
        assert_contains('You are not in a binary tree yet', $html);
        assert_contains('Open my sponsor genealogy', $html);
        assert_not_contains('Binary placement tree', $html);
        assert_contains('data-live-enabled="0"', $html, 'nothing polls a tree that does not exist yet');
    },

    'a company-tree root of 0 resolves to the company root for an admin' => function () use ($makeMember): void {
        $admin = $makeMember('mgl_binary_admin_' . bin2hex(random_bytes(3)), 'admin');
        test_signed_in_as($admin);

        setting_set('binary_enabled', '1');
        setting_cache_clear();

        $root = BinaryNode::root();
        assert_not_null($root, 'the company root exists');

        $_GET['view']  = 'binary';
        $_GET['root']  = '0';
        $_GET['depth'] = '2';

        ob_start();

        try {
            (new GenealogyController())->index();
        } finally {
            $html = (string) ob_get_clean();
            unset($_GET['view'], $_GET['root'], $_GET['depth']);
        }

        /* "Company tree" is the selector's value 0; the page used to throw
         * that straight into subtree() and bounce. */
        assert_not_contains('This tree is not available', $html);
        assert_contains('data-tree-root="' . (int) $root['user_id'] . '"', $html, 'the company tree, not the viewer row');
        assert_contains('value="0" selected', $html, 'the selector names the company tree');
    },
];
