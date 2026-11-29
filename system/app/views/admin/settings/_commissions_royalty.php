<?php
declare(strict_types=1);

/**
 * Admin settings — the Royalty bonus card body.
 *
 * One card, one form, one save: the hidden `section=commissions-royalty`
 * field limits the save to the two switches, the four rank requirements,
 * the three quotas and the six rates. The saved-ladder table stays
 * read-only and renders what is stored now.
 *
 * @var array<string, mixed> $settings
 * @var list<array<string, mixed>> $royalty_fields
 * @var array<string, array{label:string, hint:string}> $royalty_toggles
 * @var array<string, mixed> $royalty_ladder
 */

$settings       = $settings ?? [];
$royaltyFields  = $royalty_fields ?? [];
$royaltyToggles = $royalty_toggles ?? [];
$royaltyLadder  = $royalty_ladder ?? [];

$value = static function (string $key) use ($settings): string {
    return old($key, (string) ($settings[$key] ?? ''));
};

$checked = static function (string $key) use ($settings): bool {
    return old($key, (string) ($settings[$key] ?? '0')) === '1';
};
?>
                    <div class="card-body" data-live-region="settings-commissions-royalty" data-live-hold="dirty">
                      <p class="text-body-secondary small mb-4">
                        A monthly override on the sponsor tree, paid once per closed calendar month to
                        <strong>Supervisor, Manager and Director</strong> only. Ranks are derived from the tree on every
                        evaluation and never stored: a Leader is 10 direct members, and each rank above it needs the
                        rank below plus 10 more rank holders anywhere in its downline. A member's own paid purchases
                        sit inside group sales and are paid the personal rate again, so they earn
                        <strong>group&nbsp;% + personal&nbsp;%</strong>. Missing the group quota by one centavo pays
                        nothing, including the personal percentage. The stream ships <strong>off</strong>.
                        Leader is not a paying rank.
                      </p>

                      <div class="row g-4">
<?php foreach ($royaltyToggles as $key => $toggle): ?>
<?php $key = (string) $key; ?>
                        <div class="col-12">
                          <div class="form-check form-switch">
                            <input class="form-check-input <?= invalid_class($key) ?>" type="checkbox"
                                   role="switch" name="<?= e($key) ?>" value="1" id="setting-<?= e($key) ?>"
                                   <?= $checked($key) ? 'checked' : '' ?> />
                            <label class="form-check-label" for="setting-<?= e($key) ?>">
                              <?= e((string) $toggle['label']) ?>
                            </label>
                          </div>
                          <p class="text-body-secondary small mb-0 ms-5 ps-2"><?= e((string) $toggle['hint']) ?></p>
<?php if (has_error($key)): ?>
                          <div class="text-danger small mt-1"><?= e(error_for($key)) ?></div>
<?php endif; ?>
                        </div>
<?php endforeach; ?>
                      </div>

<?php foreach (['requirements' => 'Rank requirements', 'quotas' => 'Monthly group quota', 'rates' => 'Payout rates'] as $groupKey => $groupLabel): ?>
<?php $groupFields = array_values(array_filter($royaltyFields, static fn (array $field): bool => (string) ($field['group'] ?? '') === $groupKey)); ?>
<?php if ($groupFields !== []): ?>
                      <h6 class="mt-5 mb-3"><?= e($groupLabel) ?></h6>
                      <div class="row g-6">
<?php foreach ($groupFields as $field): ?>
<?php
    $key  = (string) $field['key'];
    $min  = $field['min'] ?? null;
    $max  = $field['max'] ?? null;
    $step = $field['step'] ?? null;
?>
                        <div class="col-md-6">
                          <label class="form-label" for="setting-<?= e($key) ?>"><?= e((string) $field['label']) ?></label>
                          <div class="input-group">
                            <input type="number"
                                   <?= $min !== null ? 'min="' . e((string) $min) . '" ' : '' ?><?= $max !== null ? 'max="' . e((string) $max) . '" ' : '' ?><?= $step !== null ? 'step="' . e((string) $step) . '" ' : '' ?>
                                   name="<?= e($key) ?>" id="setting-<?= e($key) ?>"
                                   class="form-control <?= invalid_class($key) ?>" value="<?= $value($key) ?>" />
                            <span class="input-group-text"><?= e((string) $field['suffix']) ?></span>
                          </div>
<?php if (has_error($key)): ?>
                          <div class="invalid-feedback d-block"><?= e(error_for($key)) ?></div>
<?php else: ?>
                          <div class="form-text"><?= e((string) $field['hint']) ?></div>
<?php endif; ?>
                        </div>
<?php endforeach; ?>
                      </div>
<?php endif; ?>
<?php endforeach; ?>

<?php if ($royaltyLadder['ranks'] ?? []): ?>
                      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-5 mb-2">
                        <h6 class="mb-0">Saved ladder</h6>
                        <span class="small text-body-secondary">What is stored now; the inputs above are what the next save writes.</span>
                      </div>
                      <div class="table-responsive" data-royalty-ladder>
                        <table class="table table-sm align-middle mb-0">
                          <thead>
                            <tr>
                              <th scope="col">Rank</th>
                              <th scope="col">Requirement</th>
                              <th scope="col" class="text-end">Monthly group quota</th>
                              <th scope="col" class="text-end">Group %</th>
                              <th scope="col" class="text-end">Personal %</th>
                              <th scope="col" class="text-end">Own purchase</th>
                            </tr>
                          </thead>
                          <tbody>
<?php foreach ($royaltyLadder['ranks'] as $row): ?>
<?php $tone = RoyaltyRank::LABELS[(int) $row['level']]['tone'] ?? 'secondary'; ?>
                            <tr data-royalty-rank="<?= e((string) $row['slug']) ?>">
                              <td><span class="badge bg-label-<?= e($tone) ?>"><?= e((string) $row['name']) ?></span></td>
                              <td class="small"><?= e((string) $row['requirement']) ?></td>
                              <td class="text-end"><?= $row['quota'] === null ? '<span class="text-body-secondary">—</span>' : e(money((float) $row['quota'])) ?></td>
                              <td class="text-end"><?= $row['group_pct'] === null ? '<span class="text-body-secondary">—</span>' : e(number_format((float) $row['group_pct'], 3, '.', ',') . '%') ?></td>
                              <td class="text-end"><?= $row['personal_pct'] === null ? '<span class="text-body-secondary">—</span>' : e(number_format((float) $row['personal_pct'], 3, '.', ',') . '%') ?></td>
                              <td class="text-end"><?= $row['own_pct'] === null ? '<span class="text-body-secondary">—</span>' : e(number_format((float) $row['own_pct'], 3, '.', ',') . '%') ?></td>
                            </tr>
<?php endforeach; ?>
                          </tbody>
                        </table>
                      </div>
                      <p class="text-body-secondary small mt-2 mb-0">
                        Own purchase is group&nbsp;% + personal&nbsp;%, the effective rate on a paying member's own paid
                        purchases. Ranks are derived, not stored: a saved change applies from the next close, and a
                        month that is already closed keeps the ladder it was evaluated with.
                      </p>
<?php endif; ?>
                    </div>
