<?php
/** Station de programmation. @var array $readers @var array $jobs @var array $batches @var array $tasks @var array $logs @var bool $demo @var int $preselect */
$title = t('nfc.menu.station');
$sub = t('nfc.station_sub');
$icon = 'bi-cpu';
$actions = can('nfc.hardware') ? '<a class="btn btn-outline-secondary" href="' . e(url('nfc/hardware')) . '"><i class="bi bi-usb-symbol"></i> ' . e(t('nfc.menu.hardware')) . '</a>' : '';
require __DIR__ . '/_head.php';
$progJobs = array_values(array_filter($jobs, static fn($j) => in_array($j['stage'], ['programming', 'qc'], true)));
$data = ['nfc-station' => url('nfc/station/status'), 'cancel-url' => url('nfc/station/0/cancel'), 'never' => t('nfc.never_seen'), 'online' => t('nfc.online'), 'offline' => t('nfc.offline'),
    'no-readers' => t('nfc.no_readers'), 'no-tasks' => t('nfc.no_tasks'), 'failed' => t('nfc.failed'),
    'm_program' => t('nfc.mode.program'), 'm_verify' => t('nfc.mode.verify'), 'm_register' => t('nfc.mode.register')];
foreach (['detect', 'write', 'readback', 'verify', 'register'] as $s) { $data['s_' . $s] = t('nfc.step.' . $s); }
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>" data-<?= implode(' data-', array_map(static fn($k, $v) => e($k) . '="' . e($v) . '"', array_keys($data), $data)) ?>>
<?php if ($demo): ?><div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle"></i> <?= e(t('nfc.demo_on')) ?></div><?php endif; ?>
<div class="qr-note mb-3"><i class="bi bi-shield-check"></i> <?= e(t('nfc.station_rules')) ?></div>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="qr-card"><h2><i class="bi bi-play-circle"></i> <?= e(t('nfc.start_task')) ?></h2>
      <?php if (!$readers): ?><p class="small text-secondary"><?= e(t('nfc.no_readers')) ?> <a href="<?= e(url('nfc/hardware')) ?>"><?= e(t('nfc.menu.hardware')) ?></a></p><?php else: ?>
      <form method="post" action="<?= e(url('nfc/station')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-12"><label class="form-label small"><?= e(t('nfc.reader')) ?></label><select class="form-select form-select-sm" name="reader_id"><?php foreach ($readers as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?><?= (int) $r['is_demo'] ? ' (DEMO)' : '' ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small"><?= e(t('nfc.mode_h')) ?></label><select class="form-select form-select-sm" name="mode"><?php foreach (['program', 'verify', 'register'] as $m): ?><option value="<?= e($m) ?>"><?= e(t('nfc.mode.' . $m)) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small"><?= e(t('nfc.job_h')) ?></label><select class="form-select form-select-sm" name="card_job_id"><option value="">—</option><?php foreach ($progJobs as $j): ?><option value="<?= (int) $j['id'] ?>"<?= $preselect === (int) $j['id'] ? ' selected' : '' ?>><?= e($j['number'] . ' — ' . $j['customer_name']) ?> (<?= (int) $j['done_units'] ?>/<?= (int) $j['quantity'] ?>)</option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small"><?= e(t('nfc.batch_h')) ?></label><select class="form-select form-select-sm" name="batch_id"><option value="">—</option><?php foreach ($batches as $b): if ($b['status'] !== 'open') { continue; } ?><option value="<?= (int) $b['id'] ?>"><?= e($b['number'] . ' · ' . $b['chip_code']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><button class="btn btn-primary w-100"><i class="bi bi-play-fill"></i> <?= e(t('nfc.start')) ?></button></div>
      </form>
      <p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.mode_hint')) ?></p>
      <?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-usb-symbol"></i> <?= e(t('nfc.readers')) ?></h2><div id="nfc-live-readers"></div></div>
  </div>
  <div class="col-lg-8">
    <div class="qr-card"><h2><i class="bi bi-list-task"></i> <?= e(t('nfc.open_tasks')) ?></h2><div id="nfc-live-tasks"><p class="text-secondary small"><?= e(t('nfc.loading')) ?></p></div></div>
    <div class="qr-card"><h2><i class="bi bi-activity"></i> <?= e(t('nfc.live_log')) ?> <small class="text-secondary ms-auto" id="nfc-live-at"></small></h2>
      <div class="table-responsive nfc-log"><table class="table table-sm mb-0"><thead><tr><th><?= e(t('nfc.time')) ?></th><th><?= e(t('nfc.job_h')) ?></th><th><?= e(t('nfc.step')) ?></th><th><?= e(t('nfc.result')) ?></th><th>UID</th><th><?= e(t('nfc.message')) ?></th></tr></thead><tbody id="nfc-live-log"></tbody></table></div>
    </div>
  </div>
</div>
</div>
<script src="<?= e(asset('js/nfc.js')) ?>"></script>
