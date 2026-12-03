<?php
declare(strict_types=1);

/**
 * Admin settings — the Harvest go-live card.
 *
 * The shared-hosting path for the two one-time jobs that would otherwise
 * need a terminal:
 *
 *   • the Team Harvest queue seed — `new HarvestQueue()->seed(...)`;
 *   • the General Harvest board arm — `new GeneralHarvestService()->arm(...)`.
 *
 * The order is fixed and irreversible: configure → seed → arm → switch the
 * streams on. That is why this card sits OUTSIDE the Commissions form: it
 * is not a settings save, and it must never be submitted with one.
 *
 * Two independent forms, two idempotent buttons. When an action is already
 * done the form still posts, but the controller answers with the recorded
 * state and writes nothing. A press that will actually run needs the typed
 * phrase and the fingerprint rendered here; if the queue or the ladder moved
 * after the page loaded, the fingerprint no longer matches and the request
 * is refused before either service is called.
 *
 * @var array<string, mixed> $harvest_go_live
 */

$goLive = $harvest_go_live ?? [];

if (($goLive['available'] ?? false) !== true) {
    return;
}

$seeded   = (bool) ($goLive['seeded'] ?? false);
$armed    = (bool) ($goLive['armed'] ?? false);
$canRun   = (bool) ($goLive['can_run'] ?? false);
$gapless  = (bool) ($goLive['gapless'] ?? true);

$marker    = (string) ($goLive['marker'] ?? '');
$queue     = (int) ($goLive['queue'] ?? 0);
$queueN    = (int) ($goLive['queue_n'] ?? 0);
$gate      = (int) ($goLive['gate'] ?? 0);
$baselineN = $goLive['baseline_n'] ?? null;
$armedAt   = (string) ($goLive['armed_at'] ?? '');
$settledN  = (int) ($goLive['settled_n'] ?? 0);

$teamOn = (bool) ($goLive['team_enabled'] ?? false);
$ghOn   = (bool) ($goLive['general_enabled'] ?? false);

$seedPreview = is_array($goLive['seed_preview'] ?? null) ? $goLive['seed_preview'] : null;
$seedError   = (string) ($goLive['seed_error'] ?? '');
$seedBlocked = (bool) ($goLive['seed_blocked'] ?? false);

$armPreview = is_array($goLive['arm_preview'] ?? null) ? $goLive['arm_preview'] : null;
$armError   = (string) ($goLive['arm_error'] ?? '');

$seedFingerprint = (string) ($goLive['fingerprint_seed'] ?? '');
$armFingerprint  = (string) ($goLive['fingerprint_arm'] ?? '');

$seedFormAction = url('admin/settings/harvest');
$armBlocked     = !$armed && (!$seeded || !$gapless || $ghOn || $armError !== '');
$stateKey       = $seeded ? ($armed ? 'seeded-armed' : 'seeded') : 'unseeded';

$statusBadge = static function (bool $done, string $on, string $off): string {
    return $done
        ? '<span class="badge bg-label-success">' . e($on) . '</span>'
        : '<span class="badge bg-label-warning">' . e($off) . '</span>';
};
?>
<hr class="my-5" />

<section class="card mb-6 harvest-go-live-card" id="harvest-go-live" data-harvest-go-live
         data-harvest-state="<?= e($stateKey) ?>">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
      <h5 class="mb-1">Harvest go-live</h5>
      <p class="text-body-secondary small mb-0">
        Seed the shared queue and arm the General Harvest board without a terminal.
        The order is fixed: <strong>configure → launch → switch the streams on</strong>.
      </p>
      <p class="text-body-secondary small mb-0 mt-1">
        On a <strong>fresh install</strong> the installer has already seeded and armed the board at
        <code>N&sub0; = 0</code> with the stream off, so this card is then the repair path. After a
        <strong>reset</strong> (or on an upgraded board) it is the required manual cut.
      </p>
    </div>
    <span class="badge bg-label-primary">Superadmin</span>
  </div>
  <div class="card-body">
    <div class="alert alert-info d-flex align-items-start gap-2" role="status">
      <i class="icon-base bx bx-info-circle fs-5"></i>
      <div class="small">
        <strong>Both actions freeze a baseline.</strong>
        Anything already complete at that instant is recorded and <strong>never paid</strong>, and a
        second seed or arm cannot undo it. That is why each press shows a dry run and asks for the
        word below. The stream switches are never changed here.
      </div>
    </div>

<?php if (!$canRun): ?>
    <div class="alert alert-warning d-flex align-items-start gap-2" role="alert">
      <i class="icon-base bx bx-lock-alt fs-5"></i>
      <div class="small">
        Only a <strong>superadmin</strong> can seed or arm. You can read the state and the dry runs
        below, but the buttons are disabled for this account.
      </div>
    </div>
<?php endif; ?>

    <div class="row g-4">
      <!-- Team Harvest queue -->
      <div class="col-12 col-xl-6">
        <h6 class="d-flex flex-wrap align-items-center gap-2">
          <span>1 · Team Harvest queue</span>
          <?= $statusBadge($seeded, 'Seeded', 'Not seeded') ?>
        </h6>
        <dl class="row small mb-3">
          <dt class="col-6 text-body-secondary">Baseline marker</dt>
          <dd class="col-6 mb-1">
            <?= $marker === '' ? '<span class="text-body-secondary">not written</span>' : e(format_datetime($marker)) ?>
          </dd>
          <dt class="col-6 text-body-secondary">Gate at the seed</dt>
          <dd class="col-6 mb-1"><?= number_format($gate) ?> direct member(s)</dd>
          <dt class="col-6 text-body-secondary">Positions recorded</dt>
          <dd class="col-6 mb-1"><?= number_format($queue) ?></dd>
          <dt class="col-6 text-body-secondary">Team Harvest stream</dt>
          <dd class="col-6 mb-1"><?= $teamOn ? 'on' : 'off' ?></dd>
        </dl>

<?php if ($seeded): ?>
        <div class="alert alert-secondary small" data-harvest-done="seed">
          The queue is already seeded. Pressing <strong>Seed the queue</strong> again only reports
          this state; nothing is written.
        </div>
<?php elseif ($seedError !== ''): ?>
        <div class="alert alert-warning small" data-harvest-error="seed"><?= e($seedError) ?></div>
<?php elseif ($seedPreview !== null): ?>
        <div class="alert alert-light border small" data-harvest-preview="seed">
          <div class="fw-medium mb-1">Dry run — what this press would write</div>
          <ul class="mb-0 ps-3">
            <li><?= number_format((int) ($seedPreview['members'] ?? 0)) ?> member(s) hold the gate.</li>
            <li><?= number_format((int) ($seedPreview['queued'] ?? 0)) ?> position(s) already assigned;
              this run would add <?= number_format(max(0, (int) ($seedPreview['members'] ?? 0) - (int) ($seedPreview['skipped'] ?? 0))) ?>.</li>
            <li>Baseline: <?= number_format((int) (($seedPreview['baseline']['levels'] ?? 0))) ?> level(s),
              <?= e(money((float) ($seedPreview['baseline']['amount'] ?? 0))) ?> over
              <?= number_format((int) (($seedPreview['baseline']['members'] ?? 0))) ?> member(s) —
              recorded, never paid.</li>
          </ul>
        </div>
<?php endif; ?>

        <form method="POST" action="<?= e($seedFormAction) ?>" class="mt-3" data-harvest-form="seed">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="seed" />
          <input type="hidden" name="fingerprint" value="<?= e($seedFingerprint) ?>" />
<?php if (!$seeded && !$seedBlocked): ?>
          <label class="form-label small" for="harvest-confirm-seed">Type <code>SEED</code> to confirm</label>
          <input type="text" class="form-control mb-2" id="harvest-confirm-seed" name="confirm"
                 autocomplete="off" autocapitalize="characters" spellcheck="false" />
<?php endif; ?>
          <button type="submit" class="btn btn-primary"
                  <?= (!$canRun || $seedBlocked) ? 'disabled' : '' ?>>
            <i class="icon-base bx bx-list-check me-1"></i> Seed the queue
          </button>
        </form>
      </div>

      <!-- General Harvest board -->
      <div class="col-12 col-xl-6">
        <h6 class="d-flex flex-wrap align-items-center gap-2">
          <span>2 · General Harvest board</span>
          <?= $statusBadge($armed, 'Armed', 'Not armed') ?>
        </h6>
        <dl class="row small mb-3">
          <dt class="col-6 text-body-secondary">Baseline N₀</dt>
          <dd class="col-6 mb-1"><?= $baselineN === null ? '—' : number_format((int) $baselineN) ?></dd>
          <dt class="col-6 text-body-secondary">Armed at</dt>
          <dd class="col-6 mb-1"><?= $armedAt === '' ? '—' : e(format_datetime($armedAt)) ?></dd>
          <dt class="col-6 text-body-secondary">Settled to</dt>
          <dd class="col-6 mb-1"><?= number_format($settledN) ?> position(s)</dd>
          <dt class="col-6 text-body-secondary">Queue</dt>
          <dd class="col-6 mb-1">
            <?= number_format($queueN) ?> position(s)
<?php if (!$gapless): ?>
            <span class="text-danger d-block">not gapless (highest <?= number_format((int) ($goLive['max_id'] ?? 0)) ?>)</span>
<?php endif; ?>
          </dd>
          <dt class="col-6 text-body-secondary">General Harvest stream</dt>
          <dd class="col-6 mb-1"><?= $ghOn ? 'on' : 'off' ?></dd>
        </dl>

<?php if ($armed): ?>
        <div class="alert alert-secondary small" data-harvest-done="arm">
          The board is already armed. Pressing <strong>Arm the board</strong> again only reports
          this state; nothing is written.
        </div>
<?php elseif ($armError !== ''): ?>
        <div class="alert alert-warning small" data-harvest-error="arm"><?= e($armError) ?></div>
<?php elseif ($armPreview !== null): ?>
        <div class="alert alert-light border small" data-harvest-preview="arm">
          <div class="fw-medium mb-1">Dry run — what this press would write</div>
          <div class="mb-1">
            N₀ = <strong><?= number_format((int) ($armPreview['n'] ?? 0)) ?></strong> ·
            <?= number_format((int) ($armPreview['rows'] ?? 0)) ?> baseline row(s) ·
            <strong><?= e(money((float) ($armPreview['excluded'] ?? 0))) ?></strong> excluded
          </div>
<?php
    $perLevel = (array) ($armPreview['per_level'] ?? []);
    $amounts  = (array) ($armPreview['amounts'] ?? []);
    $writing  = array_filter($perLevel, static fn ($count): bool => (int) $count > 0);

    if ($writing === []):
?>
          <div class="text-body-secondary">No block is complete at this N₀, so no baseline row is written.</div>
<?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr>
                  <th scope="col">Level</th>
                  <th scope="col" class="text-end">Rows</th>
                  <th scope="col" class="text-end">Amount each</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($writing as $level => $count): ?>
                <tr>
                  <td>Level <?= (int) $level ?></td>
                  <td class="text-end"><?= number_format((int) $count) ?></td>
                  <td class="text-end"><?= e(money((float) ($amounts[$level] ?? 0))) ?></td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
<?php endif; ?>
        </div>
<?php endif; ?>

        <form method="POST" action="<?= e($seedFormAction) ?>" class="mt-3" data-harvest-form="arm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="arm" />
          <input type="hidden" name="fingerprint" value="<?= e($armFingerprint) ?>" />
<?php if (!$armed && !$armBlocked): ?>
          <label class="form-label small" for="harvest-confirm-arm">Type <code>ARM</code> to confirm</label>
          <input type="text" class="form-control mb-2" id="harvest-confirm-arm" name="confirm"
                 autocomplete="off" autocapitalize="characters" spellcheck="false" />
<?php endif; ?>
          <button type="submit" class="btn btn-primary"
                  <?= (!$canRun || $armBlocked) ? 'disabled' : '' ?>>
            <i class="icon-base bx bx-check-shield me-1"></i> Arm the board
          </button>
        </form>
      </div>
    </div>

    <p class="text-body-secondary small mb-0 mt-4">
      A fresh install runs the launch itself and only links here. After a reset, or on an upgraded
      board, this card is the manual cut; the first enable of the General Harvest stream must never
      happen before the board is armed. The CLI remains the repair path:
      <code>bin/harvest_queue_seed.php --rebuild</code> reports and repairs a counter drift, and
      <code>--force</code> appends missing members to a non-empty queue. Neither option is offered
      here, on purpose.
    </p>
  </div>
</section>
