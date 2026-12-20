<?php
/** Réglages papeterie : taux de coût, options, polices. @var array $vals @var array $papers @var array $fonts */
$title = t('st.settings');
$sub = t('st.settings_sub');
$icon = 'bi-sliders';
require __DIR__ . '/_head.php';
$edit = can('stationery.pricing.edit');
$groups = [
    'st.set.pricing' => ['st_margin_percent' => '%', 'st_waste_percent' => '%', 'st_design_fee' => 'DH', 'st_labor_hour' => 'DH/h', 'st_minutes_per_100_sheets' => 'min'],
    'st.set.finishing' => ['st_cut_cost_per_sheet' => 'DH', 'st_perforation_per_sheet' => 'DH', 'st_numbering_per_set' => 'DH', 'st_ncr_sheet_cost' => 'DH', 'st_packaging_per_100' => 'DH'],
    'st.set.carnet' => ['st_cover_cost' => 'DH', 'st_lamination_cost' => 'DH', 'st_binding_glued_head' => 'DH', 'st_binding_stapled' => 'DH', 'st_binding_stitched' => 'DH', 'st_binding_wire' => 'DH'],
];
?>
<div class="st row g-3" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="col-xl-8"><form class="st-card" method="post" action="<?= e(url('stationery/settings')) ?>"><?= csrf_field() ?><fieldset <?= $edit ? '' : 'disabled' ?>>
  <?php foreach ($groups as $g => $keys): ?><h2 class="<?= $g === 'st.set.pricing' ? '' : 'mt-3' ?>"><?= e(t($g)) ?></h2><div class="row g-2">
    <?php foreach ($keys as $k => $unit): ?><div class="col-sm-6 col-lg-4"><label class="form-label small"><?= e(t('st.set.' . $k)) ?></label><div class="input-group input-group-sm"><input class="form-control" type="number" step="0.01" min="0" name="<?= $k ?>" value="<?= e((string) $vals[$k]) ?>"><span class="input-group-text"><?= e($unit) ?></span></div></div><?php endforeach; ?>
  </div><?php endforeach; ?>
  <h2 class="mt-3"><?= e(t('st.set.general')) ?></h2><div class="row g-2">
    <div class="col-sm-6"><label class="form-label small"><?= e(t('st.set.st_default_paper_id')) ?></label><select class="form-select form-select-sm" name="st_default_paper_id"><?php foreach ($papers as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $vals['st_default_paper_id'] ? 'selected' : '' ?>><?= e($p['name'] . ' — ' . money($p['price_per_sheet'])) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-6"><label class="form-label small"><?= e(t('st.set.st_proof_days')) ?></label><input class="form-control form-control-sm" type="number" min="1" max="90" name="st_proof_days" value="<?= (int) $vals['st_proof_days'] ?>"></div>
    <?php foreach (\App\Controllers\StationeryAdminController::FLAGS as $f): ?><div class="col-12"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="<?= $f ?>" value="1" <?= $vals[$f] ? 'checked' : '' ?>> <?= e(t('st.set.' . $f)) ?></label></div><?php endforeach; ?>
  </div>
  <p class="small text-body-secondary mt-2"><?= e(t('st.set.help')) ?></p>
  <button class="btn btn-primary"><i class="bi bi-floppy"></i> <?= e(t('st.save')) ?></button>
</fieldset></form></div>
<div class="col-xl-4"><div class="st-card"><h2><i class="bi bi-fonts"></i> <?= e(t('st.fonts')) ?></h2>
  <?php foreach ($fonts as $f): ?><div class="d-flex justify-content-between align-items-center border-bottom py-1"><span><?= e($f['name']) ?> <small class="text-body-secondary"><?= (int) $f['supports_ar'] ? '· عربي' : '' ?></small></span>
    <form method="post" action="<?= e(url('stationery/fonts/' . $f['id'] . '/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('st.delete_confirm'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger"><i class="bi bi-trash"></i></button></form></div><?php endforeach; ?>
  <?php if (!$fonts): ?><div class="small text-body-secondary mb-2"><?= e(t('st.no_fonts')) ?></div><?php endif; ?>
  <form class="mt-2" method="post" enctype="multipart/form-data" action="<?= e(url('stationery/fonts')) ?>"><?= csrf_field() ?>
    <input class="form-control form-control-sm mb-2" name="name" maxlength="80" placeholder="<?= e(t('st.font_name')) ?>">
    <input class="form-control form-control-sm mb-2" type="file" name="font" accept=".ttf,font/ttf" required>
    <button class="btn btn-sm btn-outline-primary"><i class="bi bi-upload"></i> <?= e(t('st.font_upload')) ?></button>
    <div class="form-text"><?= e(t('st.font_help')) ?></div></form></div></div>
</div>
