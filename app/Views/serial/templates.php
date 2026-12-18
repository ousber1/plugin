<?php
/** Bibliothèque de modèles. @var array $templates @var array $presets @var array $products @var array $sizes @var bool $archived @var int $product */
use App\Core\Lang;
use App\Core\View;

$actions = can('serial.design') ? '<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newTpl"><i class="bi bi-plus-lg"></i> ' . e(t('sr.new_template')) . '</button>'
    . '<button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#importTpl"><i class="bi bi-upload"></i> ' . e(t('sr.import')) . '</button>' : '';
$icons = ['raffle' => 'bi-ticket-perforated', 'event' => 'bi-ticket-detailed', 'membership' => 'bi-person-badge', 'warranty' => 'bi-shield-check', 'coupon' => 'bi-percent', 'voucher' => 'bi-gift',
    'parking' => 'bi-p-square', 'label' => 'bi-upc', 'sticker' => 'bi-tag'];
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-collection', 'title' => t('sr.menu.templates'), 'sub' => t('sr.templates_sub'), 'back' => 'serial/templates', 'actions' => $actions, 'active' => 'templates']); ?>

<?php if (can('serial.design')): ?>
<h2 class="h6 text-uppercase text-body-secondary fw-bold mb-2"><?= e(t('sr.starter_library')) ?></h2>
<div class="bd-presets mb-4">
  <?php foreach ($presets as $code => [$pname, $ptype, $pw, $ph]): ?>
    <form method="post" action="<?= e(url('serial/templates')) ?>" class="bd-preset"><?= csrf_field() ?><input type="hidden" name="preset" value="<?= e($code) ?>">
      <div class="d-flex align-items-center gap-2"><i class="bi <?= e($icons[$code] ?? 'bi-ticket') ?> fs-3 text-primary"></i>
        <div><div class="fw-semibold small"><?= e(t('sr.preset.' . $code)) ?></div><small class="text-body-secondary"><?= e(+$pw . ' × ' . +$ph) ?> mm</small></div></div>
      <button class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg"></i> <?= e(t('sr.use_preset')) ?></button></form>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-2">
  <h2 class="h6 text-uppercase text-body-secondary fw-bold mb-0 me-auto"><?= e($archived ? t('sr.archived_templates') : t('sr.my_templates')) ?></h2>
  <form class="d-flex gap-2" method="get" action="<?= e(url('serial/templates')) ?>"><?php if (!pretty_urls_active()): ?><input type="hidden" name="route" value="serial/templates"><?php endif; ?>
    <select class="form-select form-select-sm" name="product" onchange="this.form.submit()" aria-label="<?= e(t('sr.product_type')) ?>"><option value=""><?= e(t('sr.all_types')) ?></option>
      <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>"<?= $product === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select>
    <?php if ($archived): ?><input type="hidden" name="archived" value="1"><?php endif; ?></form>
  <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('serial/templates', $archived ? [] : ['archived' => 1])) ?>"><i class="bi bi-archive"></i> <?= e($archived ? t('sr.active_templates') : t('sr.archived_templates')) ?></a>
</div>
<div class="row g-3">
  <?php foreach ($templates as $tp): $st = json_decode((string) $tp['settings'], true) ?: []; ?>
    <div class="col-sm-6 col-lg-4 col-xxl-3">
      <div class="card h-100 bd-tpl-card<?= (int) $tp['is_default'] ? ' border-primary' : '' ?>">
        <div class="card-body">
          <div class="d-flex justify-content-between gap-2"><div class="fw-semibold"><?= e($tp['name']) ?></div><?php if ((int) $tp['is_default']): ?><span class="badge text-bg-primary align-self-start"><?= e(t('sr.default')) ?></span><?php endif; ?></div>
          <div class="small text-body-secondary mb-2"><?= e($tp['product_name'] ?? t('sr.no_type')) ?> · v<?= (int) $tp['version'] ?></div>
          <div class="d-flex flex-wrap gap-1">
            <span class="sr-chip"><i class="bi bi-aspect-ratio"></i> <?= e(+$tp['width_mm'] . '×' . +$tp['height_mm']) ?> mm</span>
            <?php if (!empty($st['double'])): ?><span class="sr-chip"><i class="bi bi-layers"></i> <?= e(t('sr.duplex')) ?></span><?php endif; ?>
            <?php if (!empty($st['stub']['enabled'])): ?><span class="sr-chip"><i class="bi bi-scissors"></i> <?= e(t('sr.stub')) ?></span><?php endif; ?>
            <span class="sr-chip"><i class="bi bi-bounding-box"></i> <?= (int) $tp['elements'] ?></span>
            <span class="sr-chip"><i class="bi bi-stack"></i> <?= (int) $tp['batches'] ?> <?= e(t('sr.menu.batches_short')) ?></span>
          </div>
        </div>
        <div class="card-footer d-flex flex-wrap gap-1">
          <?php if (can('serial.design')): ?><a class="btn btn-sm btn-primary" href="<?= e(url('serial/templates/' . $tp['id'])) ?>"><i class="bi bi-vector-pen"></i> <?= e(t('sr.edit')) ?></a><?php endif; ?>
          <?php if (can('serial.generate') && !(int) $tp['is_archived']): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('serial/batch', ['template' => $tp['id']])) ?>" title="<?= e(t('sr.produce')) ?>"><i class="bi bi-lightning-charge"></i></a><?php endif; ?>
          <?php if (can('serial.design')): ?>
            <form method="post" action="<?= e(url('serial/templates/' . $tp['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('sr.duplicate')) ?>"><i class="bi bi-files"></i></button></form>
            <?php if (!(int) $tp['is_default'] && !(int) $tp['is_archived']): ?><form method="post" action="<?= e(url('serial/templates/' . $tp['id'] . '/default')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('sr.set_default')) ?>"><i class="bi bi-star"></i></button></form><?php endif; ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('serial/templates/' . $tp['id'] . '/export')) ?>" title="<?= e(t('sr.export')) ?>"><i class="bi bi-download"></i></a>
            <form method="post" action="<?= e(url('serial/templates/' . $tp['id'] . '/archive')) ?>" class="ms-auto"><?= csrf_field() ?><?php if ((int) $tp['is_archived']): ?><input type="hidden" name="restore" value="1"><?php endif; ?>
              <button class="btn btn-sm btn-outline-<?= (int) $tp['is_archived'] ? 'success' : 'danger' ?>" title="<?= e((int) $tp['is_archived'] ? t('sr.restore') : t('sr.archive')) ?>"><i class="bi bi-<?= (int) $tp['is_archived'] ? 'arrow-counterclockwise' : 'archive' ?>"></i></button></form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (!$templates): ?><div class="col-12"><div class="alert alert-light border text-center"><?= e(t('sr.no_template')) ?></div></div><?php endif; ?>
</div>

<?php if (can('serial.design')): ?>
<div class="modal fade" id="newTpl" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= e(url('serial/templates')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-plus-lg"></i> <?= e(t('sr.new_template')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body vstack gap-2">
    <div><label class="form-label small"><?= e(t('sr.name')) ?></label><input class="form-control" name="name" maxlength="150" required></div>
    <div><label class="form-label small"><?= e(t('sr.product_type')) ?></label><select class="form-select" name="product_id"><option value="">—</option>
      <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?> (<?= e(+$p['width_mm'] . '×' . +$p['height_mm']) ?>)</option><?php endforeach; ?></select></div>
    <div><label class="form-label small"><?= e(t('sr.format')) ?></label><select class="form-select" name="size" id="ntSize">
      <?php foreach ($sizes as $k => [$sl, $sw, $sh]): ?><option value="<?= e($k) ?>"<?= $k === 'cr80' ? ' selected' : '' ?>><?= e($sl) ?> — <?= e(+$sw . ' × ' . +$sh) ?> mm</option><?php endforeach; ?>
      <option value=""><?= e(t('sr.custom_size')) ?></option></select></div>
    <div class="row g-2" id="ntCustom" hidden><div class="col"><label class="form-label small"><?= e(t('sr.width')) ?> (mm)</label><input class="form-control" type="number" step="0.1" min="10" max="450" name="w" value="150"></div>
      <div class="col"><label class="form-label small"><?= e(t('sr.height')) ?> (mm)</label><input class="form-control" type="number" step="0.1" min="10" max="450" name="h" value="55"></div></div>
    <div class="d-flex gap-3"><div class="form-check"><input class="form-check-input" type="radio" name="orientation" value="landscape" id="oL" checked><label class="form-check-label" for="oL"><?= e(t('sr.landscape')) ?></label></div>
      <div class="form-check"><input class="form-check-input" type="radio" name="orientation" value="portrait" id="oP"><label class="form-check-label" for="oP"><?= e(t('sr.portrait')) ?></label></div>
      <div class="form-check form-switch ms-auto"><input class="form-check-input" type="checkbox" name="double" value="1" id="oD"><label class="form-check-label" for="oD"><?= e(t('sr.duplex')) ?></label></div></div>
  </div>
  <div class="modal-footer"><button class="btn btn-primary"><i class="bi bi-vector-pen"></i> <?= e(t('sr.create_open')) ?></button></div>
</form></div></div>
<script>document.getElementById('ntSize').addEventListener('change', (e) => { document.getElementById('ntCustom').hidden = e.target.value !== ''; });</script>
<div class="modal fade" id="importTpl" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="post" enctype="multipart/form-data" action="<?= e(url('serial/templates/import')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-upload"></i> <?= e(t('sr.import')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><input class="form-control" type="file" name="file" accept=".json,application/json" required><div class="form-text"><?= e(t('sr.import_help')) ?></div></div>
  <div class="modal-footer"><button class="btn btn-primary"><?= e(t('sr.import')) ?></button></div>
</form></div></div>
<?php endif; ?>
</div>
