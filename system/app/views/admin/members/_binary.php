<?php
declare(strict_types=1);

/**
 * Admin member page — the Product Binary panel (22E).
 *
 * Read-only. Shows this member's node facts, the cached point balances,
 * the pair and points-matched lifetime counts, the pairs used today
 * against the daily cap, the blocked nodes in their subtree (with
 * reasons), and the recent volume and award rows. Every number traces to
 * a `binary_nodes`, `binary_volume` or `binary_awards` row — nothing here
 * is derived from a cache that the audit cannot explain.
 *
 * The panel is rendered in its own full-width row on the member page: the
 * resource-split and detail tables need the room, and a narrow rail made
 * them bleed past the card edge. The member's own node is shown (upline,
 * side) because that is the admin's job; the tree itself is not rendered
 * here — the *Open in tree* link opens the binary explorer rooted at this
 * member.
 *
 * @var array{
 *   node:array<string,mixed>|null,
 *   has_node:bool,
 *   totals:array<string,mixed>,
 *   awards:list<array<string,mixed>>,
 *   volume:list<array<string,mixed>>,
 *   blocked:list<array<string,mixed>>,
 *   pairs_today:int,
 *   daily_cap:int,
 * } $binary
 * @var array<string,mixed> $member
 * @var int                 $member_id
 *
 * Source split (plan 23D): product vs package points/pairs/earnings,
 * computed from the volume and award rows already loaded; qualification
 * state from the member's package.
 */

/* Binary officially off: the panel is hidden with the feature. */
if (!BinaryPlacementService::hasEnabledStream()) {
    return;
}

if (!$binary['has_node']): ?>
                  <div class="card" data-live-region="member-binary">
                    <div class="card-header"><h5 class="card-title mb-0">Product binary</h5></div>
                    <div class="card-body">
                      <p class="text-body-secondary small mb-0">
                        <strong>Not placed in the binary tree.</strong> This member has no binary node,
                        so no points can roll up to them and they cannot earn a pair.
                      </p>
                      <p class="text-body-secondary small mt-2 mb-0">
                        Members are placed when they register, or by the binary backfill for accounts
                        that predate the tree.
                      </p>
                      <a
                        href="<?= e(url('admin/members?placement=no-node')) ?>"
                        class="btn btn-sm btn-label-primary mt-3"
                      >
                        <i class="icon-base bx bx-list-ul me-1"></i> See unplaced members
                      </a>
                    </div>
                  </div>
<?php return; endif;

$node      = $binary['node'];
$totals    = $binary['totals'];
$awards    = $binary['awards'];
$volume    = $binary['volume'];
$blocked   = $binary['blocked'];
$pairsToday= (int) ($binary['pairs_today'] ?? 0);
$dailyCap  = (int) ($binary['daily_cap'] ?? 0);

$uplineId   = (int) ($node['upline_id'] ?? 0);
$side       = (string) ($node['side'] ?? '');
$depth      = (int) ($node['depth'] ?? 0);
$path       = (string) ($node['path'] ?? '');
$state      = (string) ($node['state'] ?? '');
$placedAt   = (string) ($node['placed_at'] ?? '');
$placedById = (int) ($node['placed_by'] ?? 0);
$moves      = (int) ($node['move_count'] ?? 0);
$leftPts    = (int) ($totals['left_points'] ?? 0);
$rightPts   = (int) ($totals['right_points'] ?? 0);
$personal   = (int) ($totals['personal_points'] ?? 0);
$pairsPaid  = (int) ($totals['pairs_paid'] ?? 0);
$matched    = (int) ($totals['points_matched'] ?? 0);

$uplName = '';
$uplUrl  = '';
if ($uplineId > 0) {
    $uplRow  = Member::find($uplineId);
    $uplName = $uplRow !== null ? (string) $uplRow['username'] : '#' . $uplineId;
    $uplUrl  = url('admin/members/' . $uplineId);
}

$placedByName = '';
if ($placedById > 0) {
    $pbRow = Member::find($placedById);
    $placedByName = $pbRow !== null ? (string) ($pbRow['full_name'] ?? $pbRow['username']) : '#' . $placedById;
}

/* ---- Source split: product vs package (plan 23D) ---- */
$productPoints = 0;
$packagePoints = 0;
$productPairs  = 0;
$packagePairs  = 0;
$productEarned = 0.0;
$packageEarned = 0.0;

foreach ($volume as $vrow) {
    if ((string) ($vrow['kind'] ?? '') !== 'team') {
        continue;
    }
    $points = (int) ($vrow['points'] ?? 0);
    if ($points <= 0) {
        continue;
    }
    if ((string) ($vrow['source'] ?? '') === 'activation') {
        $packagePoints += $points;
    } else {
        $productPoints += $points;
    }
}

foreach ($awards as $arow) {
    if ((string) ($arow['kind'] ?? '') !== 'pair') {
        continue;
    }
    $status = (string) ($arow['status'] ?? '');
    if (!in_array($status, ['pending', 'credited'], true)) {
        continue;
    }
    $amount = (float) ($arow['amount'] ?? 0);
    if ((string) ($arow['source'] ?? '') === 'activation') {
        $packagePairs += (int) ($arow['pair_count'] ?? 0);
        $packageEarned = round($packageEarned + $amount, 2);
    } else {
        $productPairs  += (int) ($arow['pair_count'] ?? 0);
        $productEarned = round($productEarned + $amount, 2);
    }
}

$totalPoints = $productPoints + $packagePoints;
$totalPairs  = $productPairs + $packagePairs;
$totalEarned = round($productEarned + $packageEarned, 2);

/* Qualification: does this member hold a binary-enabled package? */
$memberPackageId = (int) ($member['package_id'] ?? 0);
$qualified       = $memberPackageId > 0 && Package::binaryEnabled($memberPackageId);
$qualifiedLabel  = $qualified
    ? 'Binary package — earns package pairs'
    : 'No binary package — package activations place no points here';

$pointTiles = [
    ['label' => 'Left points',     'value' => number_format($leftPts, 0, '.', '') . ' pts'],
    ['label' => 'Right points',    'value' => number_format($rightPts, 0, '.', '') . ' pts'],
    ['label' => 'Personal points', 'value' => number_format($personal, 0, '.', '') . ' pts'],
    ['label' => 'Points matched',  'value' => number_format($matched, 0, '.', '') . ' pts'],
];

$pairTiles = [
    ['label' => 'Pairs paid',  'value' => (string) $pairsPaid],
    ['label' => 'Pairs today', 'value' => (string) $pairsToday],
    ['label' => 'Daily cap',   'value' => $dailyCap > 0 ? (string) $dailyCap : 'Unlimited'],
    ['label' => 'Room today',  'value' => $dailyCap > 0 ? (string) max(0, $dailyCap - $pairsToday) : 'Unlimited'],
];

$sideLabel    = BinaryNode::SIDE_LABELS[$side] ?? $side;
$stateLabel   = BinaryNode::STATUS_LABELS[$state] ?? $state;
$stateBadge   = BinaryNode::STATUS_BADGES[$state] ?? 'bg-label-secondary';
?>
                  <div class="card" data-live-region="member-binary">
                    <div class="card-header d-flex flex-wrap align-items-start justify-content-between gap-3">
                      <div class="me-auto">
                        <h5 class="card-title mb-1">Product binary</h5>
                        <p class="text-body-secondary small mb-0">
<?php if ($uplUrl !== ''): ?>
                          Placed under
                          <a href="<?= e($uplUrl) ?>" class="text-body">@<?= e($uplName) ?></a>
                          on the <?= e(strtolower($sideLabel)) ?> side at depth <?= $depth ?>.
<?php else: ?>
                          Company root node.
<?php endif; ?>
                          Points and pairs credited to this node.
                        </p>
                      </div>
                      <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge <?= e($stateBadge) ?>"><?= e($stateLabel) ?></span>
                        <a
                          href="<?= e(url('genealogy?view=binary&root=' . (int) $member['id'])) ?>"
                          class="btn btn-sm btn-label-primary"
                        >
                          <i class="icon-base bx bx-git-branch me-1"></i> Open in tree
                        </a>
                      </div>
                    </div>
                    <div class="card-body">
                      <div class="row g-3 mb-3">
<?php foreach ($pointTiles as $tile): ?>
                        <div class="col-6 col-md-3">
                          <div class="status-tile">
                            <div class="status-tile-label"><?= e($tile['label']) ?></div>
                            <div class="status-tile-value"><?= e($tile['value']) ?></div>
                          </div>
                        </div>
<?php endforeach; ?>
                      </div>

                      <div class="row g-3 mb-4">
<?php foreach ($pairTiles as $tile): ?>
                        <div class="col-6 col-md-3">
                          <div class="status-tile">
                            <div class="status-tile-label"><?= e($tile['label']) ?></div>
                            <div class="status-tile-value"><?= e($tile['value']) ?></div>
                          </div>
                        </div>
<?php endforeach; ?>
                      </div>

                      <div class="row g-4">
                        <div class="col-lg-5">
                          <h6 class="mb-2">Product vs package</h6>
                          <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                              <thead>
                                <tr>
                                  <th scope="col">Source</th>
                                  <th scope="col" class="text-end">Points</th>
                                  <th scope="col" class="text-end">Pairs</th>
                                  <th scope="col" class="text-end">Earned</th>
                                </tr>
                              </thead>
                              <tbody>
                                <tr>
                                  <th scope="row" class="fw-normal">Product</th>
                                  <td class="text-end text-nowrap"><?= e(number_format($productPoints, 0, '.', '')) ?></td>
                                  <td class="text-end text-nowrap"><?= $productPairs ?></td>
                                  <td class="text-end text-nowrap"><?= e(money($productEarned)) ?></td>
                                </tr>
                                <tr>
                                  <th scope="row" class="fw-normal">Package</th>
                                  <td class="text-end text-nowrap"><?= e(number_format($packagePoints, 0, '.', '')) ?></td>
                                  <td class="text-end text-nowrap"><?= $packagePairs ?></td>
                                  <td class="text-end text-nowrap"><?= e(money($packageEarned)) ?></td>
                                </tr>
                              </tbody>
                              <tfoot>
                                <tr class="fw-semibold">
                                  <th scope="row">Total</th>
                                  <td class="text-end text-nowrap"><?= e(number_format($totalPoints, 0, '.', '')) ?></td>
                                  <td class="text-end text-nowrap"><?= $totalPairs ?></td>
                                  <td class="text-end text-nowrap"><?= e(money($totalEarned)) ?></td>
                                </tr>
                              </tfoot>
                            </table>
                          </div>
                          <div class="d-flex align-items-start gap-2 mt-3">
                            <i class="icon-base bx <?= $qualified ? 'bx-check-circle text-success' : 'bx-info-circle text-body-secondary' ?>"></i>
                            <span class="small text-body-secondary"><?= e($qualifiedLabel) ?>.</span>
                          </div>
                        </div>

                        <div class="col-lg-7">
                          <h6 class="mb-2">Blocked pairs <span class="text-body-secondary small fw-normal">· this subtree</span></h6>
<?php if ($blocked === []): ?>
                          <p class="text-body-secondary small mb-0">
                            No pair is blocked in this member's subtree. A pair is blocked when one
                            side has no matching points yet.
                          </p>
<?php else: ?>
                          <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                              <thead>
                                <tr>
                                  <th scope="col">Member</th>
                                  <th scope="col">Side</th>
                                  <th scope="col" class="text-end">Left</th>
                                  <th scope="col" class="text-end">Right</th>
                                  <th scope="col">Reason</th>
                                </tr>
                              </thead>
                              <tbody>
<?php foreach ($blocked as $row): ?>
                                <tr>
                                  <td class="text-nowrap">
                                    <a href="<?= e(url('admin/members/' . (int) ($row['user_id'] ?? 0))) ?>" class="text-body">
                                      @<?= e((string) ($row['username'] ?? '')) ?>
                                    </a>
                                    <span class="small text-body-secondary d-block">#<?= (int) ($row['user_id'] ?? 0) ?></span>
                                  </td>
                                  <td class="text-nowrap"><?= e(BinaryNode::SIDE_LABELS[(string) ($row['side'] ?? '')] ?? $row['side'] ?? '—') ?></td>
                                  <td class="text-end text-nowrap"><?= e(number_format((int) ($row['left_points'] ?? 0), 0, '.', '')) ?></td>
                                  <td class="text-end text-nowrap"><?= e(number_format((int) ($row['right_points'] ?? 0), 0, '.', '')) ?></td>
                                  <td class="text-body-secondary small"><?= e((string) ($row['reason'] ?? '')) ?></td>
                                </tr>
<?php endforeach; ?>
                              </tbody>
                            </table>
                          </div>
<?php endif; ?>
                        </div>
                      </div>

                      <div class="row g-4 mt-2">
                        <div class="col-lg-6">
                          <h6 class="mb-2">Recent volume</h6>
                          <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                              <thead>
                                <tr>
                                  <th scope="col" class="text-nowrap">When</th>
                                  <th scope="col">Side</th>
                                  <th scope="col">Kind</th>
                                  <th scope="col" class="text-end">Points</th>
                                  <th scope="col">Source</th>
                                  <th scope="col" class="text-end">Order</th>
                                </tr>
                              </thead>
                              <tbody>
<?php if ($volume === []): ?>
                                <tr>
                                  <td colspan="6" class="py-0">
<?php
    echo View::partial('empty_state', [
        'compact' => true,
        'icon'    => 'bx bx-transfer',
        'title'   => 'No volume rows yet',
        'text'    => 'Binary volume appears once an order or activation places points.',
    ]);
?>
                                  </td>
                                </tr>
<?php else: ?>
<?php foreach (array_slice($volume, 0, 8) as $row): ?>
                                <tr>
                                  <td class="text-nowrap small">
                                    <?= e(format_datetime((string) ($row['created_at'] ?? ''))) ?>
                                  </td>
                                  <td class="text-nowrap small">
                                    <?= e(BinaryNode::SIDE_LABELS[(string) ($row['side'] ?? '')] ?? $row['side'] ?? '—') ?>
                                  </td>
                                  <td class="text-nowrap small">
                                    <?= e(ucfirst((string) ($row['kind'] ?? ''))) ?>
                                  </td>
                                  <td class="text-end text-nowrap small fw-semibold">
                                    <?= e(number_format((int) ($row['points'] ?? 0), 0, '.', '')) ?> pts
                                  </td>
                                  <td class="text-nowrap small">
                                    <?= e((string) ($row['source'] ?? 'order') === 'activation' ? 'Package' : 'Product') ?>
                                  </td>
                                  <td class="text-end text-body-secondary small">
                                    #<?= (int) ($row['order_id'] ?? 0) ?>
                                  </td>
                                </tr>
<?php endforeach; ?>
<?php endif; ?>
                              </tbody>
                            </table>
                          </div>
                        </div>
                        <div class="col-lg-6">
                          <h6 class="mb-2">Recent awards</h6>
                          <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                              <thead>
                                <tr>
                                  <th scope="col" class="text-nowrap">When</th>
                                  <th scope="col">Kind</th>
                                  <th scope="col" class="text-end">Amount</th>
                                  <th scope="col">Status</th>
                                  <th scope="col">Source</th>
                                  <th scope="col" class="text-end">Order</th>
                                </tr>
                              </thead>
                              <tbody>
<?php if ($awards === []): ?>
                                <tr>
                                  <td colspan="6" class="py-0">
<?php
    echo View::partial('empty_state', [
        'compact' => true,
        'icon'    => 'bx bx-award',
        'title'   => 'No award rows yet',
        'text'    => 'Binary awards appear once left and right volume match.',
    ]);
?>
                                  </td>
                                </tr>
<?php else: ?>
<?php foreach (array_slice($awards, 0, 8) as $row): ?>
<?php
    $awardStatus = (string) ($row['status'] ?? '');
    $amount      = (float) ($row['amount'] ?? 0);
?>
                                <tr>
                                  <td class="text-nowrap small">
                                    <?= e(format_datetime((string) ($row['created_at'] ?? ''))) ?>
                                  </td>
                                  <td class="text-nowrap small">
                                    <?= e(ucfirst((string) ($row['kind'] ?? ''))) ?>
                                  </td>
                                  <td class="text-end text-nowrap small fw-semibold">
                                    <?= e(money($amount)) ?>
                                  </td>
                                  <td class="text-nowrap small">
                                    <?= status_badge($awardStatus, BinaryAward::STATUS_BADGES) ?>
                                  </td>
                                  <td class="text-nowrap small">
                                    <?= e((string) ($row['source'] ?? 'order') === 'activation' ? 'Package' : 'Product') ?>
                                  </td>
                                  <td class="text-end text-body-secondary small">
                                    #<?= (int) ($row['order_id'] ?? 0) ?>
                                  </td>
                                </tr>
<?php endforeach; ?>
<?php endif; ?>
                              </tbody>
                            </table>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>

<?php unset($node, $totals, $awards, $volume, $blocked, $uplineId, $side, $depth, $path, $state, $placedAt, $placedById, $moves, $leftPts, $rightPts, $personal, $pairsPaid, $matched, $uplName, $uplRow, $placedByName, $pbRow, $pairsToday, $dailyCap); ?>
