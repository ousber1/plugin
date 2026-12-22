<?php
/** File de production. @var array $rows @var array $f */
$title = t('nfc.menu.queue');
$sub = t('nfc.queue_sub');
$icon = 'bi-kanban';
$actions = can('nfc.create') ? '<a class="btn btn-primary" href="' . e(url('nfc/new')) . '"><i class="bi bi-plus-square"></i> ' . e(t('nfc.new')) . '</a>' : '';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<form class="qr-card row g-2 align-items-end" method="get" action="<?= e(url('nfc/jobs')) ?>"><?= route_field('nfc/jobs') ?>
  <div class="col-sm-3"><label class="form-label small"><?= e(t('nfc.search')) ?></label><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>"></div>
  <div class="col-sm-2"><label class="form-label small"><?= e(t('nfc.status')) ?></label><select class="form-select form-select-sm" name="status">
    <?php foreach (['open', 'on_hold', 'completed', 'cancelled', 'all'] as $s): ?><option value="<?= e($s) ?>"<?= ($f['status'] ?: 'all') === $s ? ' selected' : '' ?>><?= e(t('nfc.job.' . $s)) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-2"><label class="form-label small"><?= e(t('nfc.stage_h')) ?></label><select class="form-select form-select-sm" name="stage"><option value=""><?= e(t('nfc.all')) ?></option>
    <?php foreach (['new', 'design', 'approval', 'material_prep', 'printing', 'personalization', 'embedding', 'finishing', 'programming', 'qc', 'ready', 'delivered'] as $s): ?><option value="<?= e($s) ?>"<?= $f['stage'] === $s ? ' selected' : '' ?>><?= e(t('nfc.stage.' . $s)) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-2"><label class="form-label small"><?= e(t('nfc.route_h')) ?></label><select class="form-select form-select-sm" name="flow"><option value=""><?= e(t('nfc.all')) ?></option>
    <?php foreach (['ready_made', 'custom'] as $s): ?><option value="<?= e($s) ?>"<?= $f['route'] === $s ? ' selected' : '' ?>><?= e(t('nfc.route.' . $s)) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-2"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-funnel"></i> <?= e(t('nfc.filter')) ?></button></div>
</form>
<div class="qr-card"><?php require __DIR__ . '/_jobs_table.php'; ?></div>
</div>
