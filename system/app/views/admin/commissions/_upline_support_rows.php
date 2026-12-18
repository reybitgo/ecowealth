<?php
declare(strict_types=1);

/**
 * Admin Upline Support ledger — rows and pagination (Phase 30E, plan §4.3).
 *
 * Credited rows show the paid share and its wallet movement; skipped rows
 * explain in the Reason column why the downline was not paid.
 *
 * @var list<array<string, mixed>> $awards
 * @var array{user_id:int, status:string, level:string, package_id:string, from:string, to:string, q:string} $filters
 * @var Paginator $pager
 * @var string $section 'all', 'rows' or 'pagination'
 */

$section = (string) ($section ?? 'all');
$awards  = $awards ?? [];
$filters = $filters ?? UplineSupportAward::filterDefaults();
$pager   = $pager ?? new Paginator(0, Paginator::perPageFromRequest());

$hasFilters = (string) $filters['status'] !== ''
    || (string) $filters['level'] !== ''
    || (string) $filters['package_id'] !== ''
    || (string) $filters['from'] !== ''
    || (string) $filters['to'] !== ''
    || (string) $filters['q'] !== '';

$ledgerUrl = url('admin/commissions?ledger=upline_support');

$badges = [
    UplineSupportAward::STATUS_SKIPPED => ['Skipped', 'warning'],
];
?>

<?php if (in_array($section, ['all', 'rows'], true)): ?>
                    <tbody data-live-region="upline-support-rows">
<?php if ($awards === []): ?>
                      <tr>
                        <td colspan="12" class="py-0">
<?php
    echo View::partial('empty_state', [
        'icon'  => 'bx bx-up-arrow-circle',
        'title' => $hasFilters ? 'No Upline Support awards match these filters' : 'No Upline Support awards yet',
        'text'  => $hasFilters
            ? 'Try a different status, level, package, date range or search.'
            : 'When an upline earns a package referral commission, eligible downline shares appear here.',
        'action_href'  => $hasFilters ? $ledgerUrl : '',
        'action_label' => $hasFilters ? 'Clear filters' : '',
    ]);
?>
                        </td>
                      </tr>
<?php endif; ?>
<?php foreach ($awards as $award): ?>
<?php
    $id         = (int) $award['id'];
    $userId     = (int) $award['user_id'];
    $earnerId   = (int) $award['earner_id'];
    $status     = (string) $award['status'];
    $isPaid     = $status === UplineSupportAward::STATUS_CREDITED;
    $amount     = (float) $award['amount'];
    $reason     = trim((string) ($award['reason'] ?? ''));
    $ledgerId   = ($award['ledger_id'] ?? null) === null ? null : (int) $award['ledger_id'];
    $createdAt  = (string) ($award['created_at'] ?? '');
    $sourceId   = (int) $award['source_commission_id'];
    $level      = (int) $award['level'];
    $commissionType = (string) ($award['commission_type'] ?? '');
    $sourceLevel    = (int) ($award['commission_level'] ?? 0);
    $packageName    = trim((string) ($award['package_name'] ?? ''));
    $walletUrl  = url('admin/wallets/' . $userId . '?ref_type=upline_support&ref_id=' . $id);
?>
                      <tr data-live-key="<?= $id ?>">
                        <td class="text-nowrap">
<?php if ($createdAt !== ''): ?>
                          <div><?= e(format_date($createdAt)) ?></div>
                          <div class="small text-body-secondary"><?= e(format_time($createdAt)) ?></div>
<?php else: ?>
                          <span class="text-body-secondary small">—</span>
<?php endif; ?>
                        </td>
                        <td>
                          <a href="<?= e(url('admin/members/' . $userId)) ?>" class="text-body fw-medium">
                            @<?= e((string) $award['recipient_username']) ?>
                          </a>
<?php if (trim((string) ($award['recipient_name'] ?? '')) !== ''): ?>
                          <div class="small text-body-secondary"><?= e((string) $award['recipient_name']) ?></div>
<?php endif; ?>
                        </td>
                        <td>
                          <a href="<?= e(url('admin/members/' . $earnerId)) ?>" class="text-body fw-medium">
                            @<?= e((string) $award['earner_username']) ?>
                          </a>
<?php if (trim((string) ($award['earner_name'] ?? '')) !== ''): ?>
                          <div class="small text-body-secondary"><?= e((string) $award['earner_name']) ?></div>
<?php endif; ?>
                        </td>
                        <td>
                          <span class="fw-medium">#<?= $sourceId ?></span>
                          <div class="small text-body-secondary">
                            <?= e(commission_type_label($commissionType)) ?>
<?php if ($sourceLevel > 0): ?> · Level <?= $sourceLevel ?><?php endif; ?>
                          </div>
<?php if ($packageName !== ''): ?>
                          <div class="small text-body-secondary"><?= e($packageName) ?></div>
<?php endif; ?>
                        </td>
                        <td class="text-nowrap fw-medium">Level <?= $level ?></td>
                        <td class="text-end text-nowrap"><?= e(money((float) $award['base_amount'])) ?></td>
                        <td class="text-end text-nowrap"><?= e(number_format((float) $award['rate_pct'], 3, '.', '')) ?>%</td>
                        <td class="text-end text-nowrap"><?= e(money((float) $award['pool_amount'])) ?></td>
                        <td class="text-end text-nowrap fw-semibold <?= $isPaid ? 'commission-amount-credit' : 'text-body-secondary' ?>">
                          <?= e($isPaid ? money($amount, true) : money($amount)) ?>
<?php if (!$isPaid): ?>
                          <div class="small text-body-secondary fw-normal">not paid</div>
<?php endif; ?>
                        </td>
                        <td><?= status_badge($status, $badges) ?></td>
                        <td>
<?php if ($reason !== ''): ?>
                          <span class="small text-body-secondary"><?= e($reason) ?></span>
<?php else: ?>
                          <span class="text-body-secondary">—</span>
<?php endif; ?>
                        </td>
                        <td class="text-end">
<?php if ($ledgerId !== null): ?>
                          <a
                            href="<?= e($walletUrl) ?>"
                            class="btn btn-sm btn-icon btn-label-secondary"
                            title="Open the wallet movement (ledger #<?= $ledgerId ?>)"
                            aria-label="Open the wallet movement"
                          >
                            <i class="icon-base bx bx-wallet"></i>
                          </a>
                          <div class="small text-body-secondary">#<?= $ledgerId ?></div>
<?php else: ?>
                          <span class="text-body-secondary small">—</span>
<?php endif; ?>
                        </td>
                      </tr>
<?php endforeach; ?>
                    </tbody>
<?php endif; ?>

<?php if (in_array($section, ['all', 'pagination'], true)): ?>
                <div class="card-body pt-2" data-live-region="upline-support-pagination">
<?= View::partial('pagination', [
    'pager'       => $pager,
    'pager_label' => 'Upline Support awards',
]) ?>
                </div>
<?php endif; ?>
