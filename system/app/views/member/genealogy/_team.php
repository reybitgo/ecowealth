<?php
declare(strict_types=1);

/**
 * Genealogy — the team grouped by level (level 2 and deeper).
 *
 * A live region: a new registration can add a member at any depth, so
 * the whole level grid is replaced while the card header stays static.
 *
 * Each level card paginates on its own (ten rows by default), so one
 * crowded level never pushes the others off the screen and the query keys
 * stay namespaced: ?level3_page=2&level3_per_page=5.
 *
 * Phase 20F adds each member's stored **Harvest position** as a quiet
 * meta fact (`Harvest #12`, or `Harvest —` when they have not qualified).
 * The positions arrive from one `HarvestQueue::map()` pass, so a level
 * card costs the same one select whatever its size.
 *
 * Each row is two deliberate lines: the member on the first, then
 * "sponsor · package · harvest" on the second. The status pill carries the
 * membership *type* — Active associate, Standard member, Pending
 * activation — so a free shopping-only account never reads as an activated
 * associate. The whole row is a Bootstrap tooltip trigger carrying the full
 * identity; the name and meta lines wrap instead of ellipsizing, so the card
 * never hides a member behind a truncation. It uses `data-bs-original-title`
 * rather than `title`, so Bootstrap does not rewrite the live fragment and
 * app.js can re-create the instance after a live swap.
 *
 * @var array<int, list<array<string, mixed>>> $deeper       rows for the current page
 * @var array<int, Paginator>                 $level_pagers one pager per level
 * @var array<int, int>                       $harvest_positions user_id => position
 */

$level_pagers      = $level_pagers ?? [];
$harvest_positions = $harvest_positions ?? [];
?>
              <div data-live-region="genealogy-team">
<?php if ($deeper === []): ?>
                <p class="text-body-secondary small mb-0">
                  No second-level members yet. Your direct recruits' own recruits will show up here.
                </p>
<?php else: ?>
                <div class="row g-4">
<?php foreach ($deeper as $level => $rows): ?>
<?php
    $pager      = $level_pagers[$level] ?? null;
    $levelTotal = $pager !== null ? $pager->total : count($rows);
?>
                  <div class="col-md-6 col-xl-4">
                    <div class="border rounded-3 p-3 h-100 team-level-card" data-pagination-anchor>
                      <div class="team-level-chip">
                        <span class="badge bg-label-primary">Level <?= (int) $level ?></span>
                        <span class="text-body-secondary small"><?= $levelTotal ?> member<?= $levelTotal === 1 ? '' : 's' ?></span>
                      </div>
                      <ul class="list-unstyled mb-0 small">
<?php foreach ($rows as $row): ?>
<?php
    /* The row reads "@member" then "→ @sponsor · Package A · Harvest #12".
     * The arrow is a quiet glyph rather than "-->", and the hidden
     * "sponsored by" gives screen readers the relationship in words. The
     * status pill is the membership type, not the raw account state, so a
     * standard member is never shown as a green "Active" associate. */
    $memberStatus    = (string) $row['member_status'];
    $sponsorUsername = $row['sponsor_username'] ?? null;
    $harvestPosition = $harvest_positions[(int) $row['id']] ?? null;
    $hasPackage      = ($row['package_name'] ?? null) !== null;
    $fullName        = trim((string) ($row['full_name'] ?? ''));

    $tooltipParts = ['@' . (string) $row['username']];

    if ($fullName !== '') {
        $tooltipParts[] = $fullName;
    }

    if ($sponsorUsername !== null) {
        $tooltipParts[] = 'sponsored by @' . (string) $sponsorUsername;
    }

    $tooltipParts[] = $hasPackage ? (string) $row['package_name'] : 'No package';
    $tooltipParts[] = member_type_label($memberStatus, $hasPackage);
    $tooltipParts[] = $harvestPosition === null
        ? 'Not qualified for Team Harvest'
        : 'Team Harvest #' . (int) $harvestPosition;

    $rowTitle = implode(' · ', $tooltipParts);
?>
                        <li
                          class="team-level-row py-1"
                          tabindex="0"
                          data-bs-toggle="tooltip"
                          data-bs-placement="top"
                          data-bs-container="body"
                          data-bs-custom-class="team-level-tooltip"
                          data-bs-original-title="<?= e($rowTitle) ?>"
                        >
                          <div class="team-level-row-name">
                            <span class="fw-medium">@<?= e((string) $row['username']) ?></span>
                          </div>
                          <?= member_type_badge($memberStatus, $hasPackage, false) ?>
                          <div class="team-level-row-meta">
<?php if ($sponsorUsername !== null): ?>
                            <span class="visually-hidden">sponsored by</span>
                            <span class="team-sponsor-arrow" aria-hidden="true">→</span>
                            <span>@<?= e((string) $sponsorUsername) ?></span>
                            <span class="team-level-sep" aria-hidden="true">·</span>
<?php endif; ?>
                            <span><?= $hasPackage ? e((string) $row['package_name']) : 'No package' ?></span>
                            <span class="team-level-harvest" title="<?= $harvestPosition === null ? 'Not qualified for Team Harvest' : 'Team Harvest position' ?>"><span class="team-level-sep" aria-hidden="true">·</span> Harvest <?= $harvestPosition === null ? '—' : '#' . (int) $harvestPosition ?></span>
                          </div>
                        </li>
<?php endforeach; ?>
                      </ul>
<?php if ($pager !== null && $pager->total > 0): ?>
                      <div class="team-level-pagination">
<?= View::partial('pagination', [
    'pager'            => $pager,
    'page_param'       => 'level' . $level . '_page',
    'per_page_param'   => 'level' . $level . '_per_page',
    'pagination_label' => 'Level ' . $level . ' pagination',
]) ?>
                      </div>
<?php endif; ?>
                    </div>
                  </div>
<?php endforeach; ?>
                </div>
<?php endif; ?>
              </div>
