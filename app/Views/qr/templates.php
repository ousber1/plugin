<?php
/** Bibliothèque de modèles QR. @var array $rows @var array $previews */
$title = t('qr.menu.templates');
$sub = t('qr.templates_sub');
$icon = 'bi-collection';
require __DIR__ . '/_head.php';
$ar = \App\Core\Lang::locale() === 'ar';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
<?php foreach ($rows as $tp): ?>
  <div class="col-sm-6 col-lg-4 col-xxl-3"><div class="qr-tpl">
    <div class="qr-tpl-img"><?= $previews[$tp['id']] ?? '<i class="bi bi-qr-code fs-1 text-body-secondary"></i>' ?></div>
    <div class="qr-tpl-body">
      <b><?= e($ar && $tp['name_ar'] ? $tp['name_ar'] : $tp['name']) ?></b>
      <small class="text-body-secondary"><?= e(t('qr.type.' . $tp['qr_type'])) ?> · <?= e(t('qr.mode.' . $tp['mode'])) ?><?= (int) $tp['is_system'] ? ' · ' . e(t('qr.system')) : '' ?><?= $tp['customer_name'] ? ' · ' . e($tp['customer_name']) : '' ?></small>
      <?php if ($tp['description']): ?><small><?= e($tp['description']) ?></small><?php endif; ?>
      <small class="text-body-secondary"><?= e(t('qr.uses', ['n' => (int) $tp['uses']])) ?></small>
      <div class="d-flex gap-2 mt-auto pt-2">
        <?php if (can('qr.create')): ?><a class="btn btn-sm btn-primary flex-fill" href="<?= e(url('qr/new', ['template' => $tp['id']])) ?>"><i class="bi bi-plus-square"></i> <?= e(t('qr.use_template')) ?></a><?php endif; ?>
        <?php if (!(int) $tp['is_system'] && can('qr.templates.manage')): ?><form method="post" action="<?= e(url('qr/templates/' . $tp['id'] . '/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('qr.confirm_delete'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="<?= e(t('qr.delete')) ?>"><i class="bi bi-trash"></i><span class="visually-hidden"><?= e(t('qr.delete')) ?></span></button></form><?php endif; ?>
      </div>
    </div></div></div>
<?php endforeach; ?>
</div>
<p class="small text-body-secondary mt-3"><i class="bi bi-info-circle"></i> <?= e(t('qr.templates_help')) ?></p>
</div>
