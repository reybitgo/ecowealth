<?php
declare(strict_types=1);

/**
 * Admin member directory — rows.
 *
 * Each row is keyed by user id so the client patches only the members that
 * changed; links and the status button carry data-live-focus so focus
 * survives a replacement.
 *
 * Phase 20E: the `Harvest` column reads `harvest_position` — `harvest_queue.id`
 * joined into the list query — and prints `#N` for a queued member and `—`
 * for everyone else. It never recomputes a position from a count (Rule 5).
 *
 * Phase 21E: the `General Harvest` column prints the member's credited levels
 * out of the ten that pay, and each cell's title says what the pair counts
 * (UX-23) — the ten come from `GeneralHarvestLevel::LEVEL_MAX`, never a
 * literal typed into the view.
 *
 * @var list<array<string, mixed>> $members
 * @var array{q:string, status:string, package:string, harvest:string, board:string, placement:string} $filters
 */

/* The header and this empty row both come from one column list (UX-21). */
$columns = count(AdminMemberController::DIRECTORY_COLUMNS);

/* UX-22: "has filters" is derived from the model's own filter defaults, so
 * a filter added to the form cannot be left out of this empty state. */
$hasFilters = false;

foreach (Member::filterDefaults() as $key => $default) {
    if ((string) ($filters[$key] ?? $default) !== (string) $default) {
        $hasFilters = true;
        break;
    }
}
?>
                    <tbody data-live-region="member-rows">
<?php if ($members === []): ?>
                      <tr>
                        <td colspan="<?= $columns ?>" class="py-0">
<?php
    echo View::partial('empty_state', [
        'icon'         => 'bx bx-group',
        'title'        => $hasFilters ? 'No members match these filters' : 'No members yet',
        'text'         => $hasFilters
            ? 'Try a different search, or clear a filter to see more members.'
            : 'Members appear here as soon as they register.',
        'action_href'  => $hasFilters ? 'admin/members' : '',
        'action_label' => $hasFilters ? 'Clear filters' : '',
    ]);
?>
                        </td>
                      </tr>
<?php endif; ?>
<?php foreach ($members as $row): ?>
<?php
    $id          = (int) $row['id'];
    $rowStatus   = (string) $row['member_status'];
    $isSuspended = $rowStatus === 'suspended';
    $rankLevel   = $row['rank_level'] ?? null;
    $rankName    = (string) ($row['rank_name'] ?? '');
    $rankTone    = $rankLevel === null ? '' : (RoyaltyRank::LABELS[(int) $rankLevel]['tone'] ?? 'secondary');
    $position    = $row['harvest_position'] ?? null;
    $teammates   = (int) ($row['harvest_teammates'] ?? 0);
    $ghLevels    = (int) ($row['gh_credited_levels'] ?? 0);
    $ghMax       = GeneralHarvestLevel::LEVEL_MAX;
?>
                      <tr data-live-key="<?= $id ?>">
                        <td>
                          <div class="d-flex align-items-center gap-2">
                            <span class="member-row-avatar"><?= e(initials((string) $row['username'])) ?></span>
                            <div class="min-w-0">
                              <a
                                href="<?= e(url('admin/members/' . $id)) ?>"
                                class="text-body fw-medium"
                                data-live-focus="member"
                              >
                                @<?= e((string) $row['username']) ?>
                              </a>
                              <div class="member-meta text-truncate">
                                <?= e(trim((string) ($row['full_name'] ?? '')) !== '' ? (string) $row['full_name'] : (string) $row['email']) ?>
                              </div>
                            </div>
                          </div>
                        </td>
                        <td>
                          <?= $row['package_name'] === null
                              ? '<span class="text-body-secondary">—</span>'
                              : e((string) $row['package_name']) ?>
                        </td>
                        <td>
                          <?= $row['sponsor_username'] === null
                              ? '<span class="text-body-secondary">company</span>'
                              : e('@' . (string) $row['sponsor_username']) ?>
                        </td>
                        <td><?= member_type_badge($rowStatus, $row['package_name'] !== null) ?></td>
                        <td>
                          <?php if ($rankLevel === null): ?>
                          <span class="text-body-secondary">—</span>
                          <?php else: ?>
                          <span class="badge bg-label-<?= e($rankTone) ?>"><?= e($rankName) ?></span>
                          <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                          <?php if ($position === null): ?>
                          <span class="text-body-secondary" title="Not in the Team Harvest queue">—</span>
                          <?php else: ?>
                          <a
                            href="<?= e(url('admin/members/' . $id)) ?>"
                            class="badge bg-label-primary text-decoration-none"
                            title="<?= $teammates ?> qualified teammate<?= $teammates === 1 ? '' : 's' ?>"
                          >#<?= (int) $position ?></a>
                          <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                          <?php if ($ghLevels === 0): ?>
                          <span class="text-body-secondary" title="No General Harvest levels credited">—</span>
                          <?php else: ?>
                          <span
                            class="badge bg-label-success"
                            title="<?= $ghLevels ?> of <?= $ghMax ?> General Harvest levels credited"
                          >
                            <?= $ghLevels ?> / <?= $ghMax ?>
                          </span>
                          <?php endif; ?>
                        </td>
                        <td class="text-end member-wallet-cell">
                          <?= e(money((float) $row['ewallet_balance'])) ?>
                          <small><?= e(money((float) $row['withdrawable_balance'])) ?> withdrawable</small>
                        </td>
                        <td class="text-nowrap">
                          <span class="member-meta"><?= e(format_datetime((string) $row['created_at'])) ?></span>
                        </td>
                        <td class="text-end">
                          <div class="member-row-actions d-inline-flex align-items-center gap-1">
                            <a
                              href="<?= e(url('admin/members/' . $id)) ?>"
                              class="btn btn-sm btn-icon btn-label-primary"
                              title="View member"
                              aria-label="View @<?= e((string) $row['username']) ?>"
                              data-live-focus="view"
                            ><i class="icon-base bx bx-show"></i></a>

                            <form
                              method="POST"
                              action="<?= e(url('admin/members/' . $id . '/status')) ?>"
                              class="d-inline"
                              data-confirm
                              data-confirm-title="<?= $isSuspended ? 'Restore this member?' : 'Suspend this member?' ?>"
                              data-confirm-text="<?= $isSuspended
                                  ? 'The account can sign in and use the member portal again.'
                                  : 'The member is signed out and cannot sign in until restored.' ?>"
                              data-confirm-button="<?= $isSuspended ? 'Restore' : 'Suspend' ?>"
                              data-confirm-tone="<?= $isSuspended ? '' : 'danger' ?>"
                            >
                              <?= csrf_field() ?>
                              <input type="hidden" name="action" value="<?= $isSuspended ? 'restore' : 'suspend' ?>" />
                              <button
                                type="submit"
                                class="btn btn-sm btn-icon btn-label-<?= $isSuspended ? 'success' : 'danger' ?>"
                                title="<?= $isSuspended ? 'Restore' : 'Suspend' ?>"
                                aria-label="<?= $isSuspended ? 'Restore' : 'Suspend' ?> @<?= e((string) $row['username']) ?>"
                                data-live-focus="status"
                              ><i class="icon-base bx <?= $isSuspended ? 'bx-play-circle' : 'bx-block' ?>"></i></button>
                            </form>
                          </div>
                        </td>
                      </tr>
<?php endforeach; ?>
                    </tbody>
