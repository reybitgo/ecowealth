<?php
declare(strict_types=1);

/**
 * Admin member page — binary placement panel (Phase 22C).
 *
 * Shows the member's binary node facts and an audited empty-subtree move
 * form. Hidden entirely when the member has no node.
 *
 * The facts are one key/value table: every label sits on the same left
 * edge and every value on the same right edge. The move form stacks its
 * fields, because the panel lives in the page's side rail and a
 * three-column form there collapsed into 80–130 px inputs.
 *
 * @var array{node:array<string,mixed>|null, has_node:bool, slots:list<array{side:string, free:bool}>} $binary_placement
 * @var array<string,mixed> $member
 * @var int                 $member_id
 */

/* Binary officially off: the placement panel is hidden with the feature. */
if (!BinaryPlacementService::hasEnabledStream()) {
    return;
}

if (!$binary_placement['has_node']): ?>
                  <div class="card mb-6" data-live-region="member-placement">
                    <div class="card-header"><h5 class="card-title mb-0">Binary placement</h5></div>
                    <div class="card-body">
                      <p class="text-body-secondary small mb-0">
                        This member has no binary node yet. They will be placed
                        at registration or by the backfill tool.
                      </p>
                    </div>
                  </div>
<?php return; endif;

$node   = $binary_placement['node'];
$upline = $node['upline_id'] !== null ? (int) $node['upline_id'] : 0;
$side   = (string) ($node['side'] ?? '');
$depth  = (int) ($node['depth'] ?? 0);
$path   = (string) ($node['path'] ?? '');
$state  = (string) ($node['state'] ?? '');
$placed = (string) ($node['placed_at'] ?? '');
$moves  = (int) ($node['move_count'] ?? 0);
$uplName = '';
$uplUrl  = '';

if ($upline > 0) {
    $uplRow  = Member::find($upline);
    $uplName = $uplRow !== null ? (string) $uplRow['username'] : '#' . $upline;
    $uplUrl  = url('admin/members/' . $upline);
}

$sideLabel  = BinaryNode::SIDE_LABELS[$side] ?? $side;
$stateLabel = BinaryNode::STATUS_LABELS[$state] ?? $state;
$stateBadge = BinaryNode::STATUS_BADGES[$state] ?? 'bg-label-secondary';
?>
                  <div class="card mb-6" data-live-region="member-placement">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <h5 class="card-title mb-0">Binary placement</h5>
                      <span class="badge <?= e($stateBadge) ?>"><?= e($stateLabel) ?></span>
                    </div>
                    <div class="card-body">
                      <table class="table table-sm table-borderless align-middle mb-0">
                        <tbody>
                          <tr>
                            <th scope="row" class="text-body-secondary fw-normal ps-0">Upline</th>
                            <td class="text-end pe-0">
<?php if ($uplUrl !== ''): ?>
                              <a href="<?= e($uplUrl) ?>" class="text-body">@<?= e($uplName) ?></a>
<?php else: ?>
                              <span class="text-body-secondary">—</span>
<?php endif; ?>
                            </td>
                          </tr>
                          <tr>
                            <th scope="row" class="text-body-secondary fw-normal ps-0">Side</th>
                            <td class="text-end pe-0"><?= e($sideLabel) ?></td>
                          </tr>
                          <tr>
                            <th scope="row" class="text-body-secondary fw-normal ps-0">Depth</th>
                            <td class="text-end pe-0"><?= $depth ?></td>
                          </tr>
                          <tr>
                            <th scope="row" class="text-body-secondary fw-normal ps-0">Path</th>
                            <td class="text-end pe-0">
                              <code
                                class="text-body d-inline-block text-truncate align-bottom"
                                style="max-width:11rem"
                                title="<?= e($path) ?>"
                              ><?= e($path) ?></code>
                            </td>
                          </tr>
                          <tr>
                            <th scope="row" class="text-body-secondary fw-normal ps-0">Placed at</th>
                            <td class="text-end pe-0 text-nowrap"><?= e(format_datetime($placed)) ?></td>
                          </tr>
                          <tr>
                            <th scope="row" class="text-body-secondary fw-normal ps-0">Moves</th>
                            <td class="text-end pe-0"><?= $moves ?></td>
                          </tr>
                        </tbody>
                      </table>

                      <hr class="my-4" />

                      <h6 class="mb-1">Move this member</h6>
                      <p class="text-body-secondary small mb-3">
                        Only an empty subtree can be moved. A node that already
                        carries volume or awards is refused.
                      </p>

                      <form
                        method="POST"
                        action="<?= e(url('admin/members/' . $member_id . '/placement')) ?>"
                        data-confirm
                        data-confirm-title="Move this member in the binary tree?"
                        data-confirm-text="Moving an empty subtree is audited. The member keeps their sponsor and package."
                        data-confirm-button="Move"
                      >
                        <?= csrf_field() ?>
                        <div class="mb-3">
                          <label class="form-label" for="placement-upline">New binary upline <?= required_marker() ?></label>
                          <input
                            type="text"
                            id="placement-upline"
                            name="binary_upline"
                            class="form-control"
                            placeholder="Username or referral code"
                            autocomplete="off"
                            required
                          />
                        </div>
                        <fieldset class="mb-3">
                          <legend class="form-label mb-2">Position</legend>
                          <div class="d-flex gap-4">
                            <div class="form-check">
                              <input
                                class="form-check-input"
                                type="radio"
                                name="binary_position"
                                id="placement-side-left"
                                value="left"
                                checked
                              />
                              <label class="form-check-label" for="placement-side-left">Left</label>
                            </div>
                            <div class="form-check">
                              <input
                                class="form-check-input"
                                type="radio"
                                name="binary_position"
                                id="placement-side-right"
                                value="right"
                              />
                              <label class="form-check-label" for="placement-side-right">Right</label>
                            </div>
                          </div>
                        </fieldset>
                        <button type="submit" class="btn btn-label-primary w-100">
                          <i class="icon-base bx bx-move me-1"></i> Move member
                        </button>
                      </form>
                    </div>
                  </div>

<?php unset($node, $slots, $upline, $side, $depth, $path, $state, $placed, $moves, $uplName, $uplRow); ?>
