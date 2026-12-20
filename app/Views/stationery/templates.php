<?php
/** Bibliothèque de modèles. @var array $rows @var array $f @var \App\Core\Paginator $pager @var array $types @var array $families @var array $sectors */
use App\Services\Stationery\StationeryCatalog;
$title = t('st.templates');
$sub = t('st.templates_sub');
$icon = 'bi-collection';
$manage = can('stationery.templates.manage');
$actions = $manage ? '<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#stNewTpl"><i class="bi bi-plus-lg"></i> ' . e(t('st.template_new')) . '</button>'
    . '<button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#stImport"><i class="bi bi-upload"></i> ' . e(t('st.import')) . '</button>' : '';
require __DIR__ . '/_head.php';
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<form class="st-card row g-2 align-items-end" method="get" action="<?= e(url('stationery/templates')) ?>"><?= route_field('stationery/templates') ?>
  <div class="col-md-3"><label class="form-label small"><?= e(t('st.search')) ?></label><input class="form-control" name="q" value="<?= e($f['q']) ?>"></div>
  <div class="col-md-2"><label class="form-label small"><?= e(t('st.family')) ?></label><select class="form-select" name="family"><option value="0"><?= e(t('st.all')) ?></option><?php foreach ($families as $x): ?><option value="<?= (int) $x['id'] ?>" <?= (int) $f['family'] === (int) $x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small"><?= e(t('st.document')) ?></label><select class="form-select" name="type"><option value="0"><?= e(t('st.all')) ?></option><?php foreach ($types as $x): ?><option value="<?= (int) $x['id'] ?>" <?= (int) $f['type'] === (int) $x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small"><?= e(t('st.sector')) ?></label><select class="form-select" name="sector"><option value="0"><?= e(t('st.all')) ?></option><?php foreach ($sectors as $x): ?><option value="<?= (int) $x['id'] ?>" <?= (int) $f['sector'] === (int) $x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-1"><label class="form-label small"><?= e(t('st.format')) ?></label><select class="form-select" name="format"><option value=""><?= e(t('st.all')) ?></option><?php foreach (array_merge(array_keys(StationeryCatalog::FORMATS), ['custom']) as $x): ?><option <?= $f['format'] === $x ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-1"><label class="form-label small"><?= e(t('st.language')) ?></label><select class="form-select" name="language"><option value=""><?= e(t('st.all')) ?></option><?php foreach (['fr', 'ar', 'mixed'] as $x): ?><option value="<?= $x ?>" <?= $f['language'] === $x ? 'selected' : '' ?>><?= e(t('st.lang.' . $x)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-1"><button class="btn btn-outline-primary w-100"><i class="bi bi-funnel"></i></button></div>
  <div class="col-12 d-flex flex-wrap gap-3 small">
    <label class="form-check"><input class="form-check-input" type="checkbox" name="favorites" value="1" <?= $f['favorites'] ? 'checked' : '' ?>> <?= e(t('st.favorites')) ?></label>
    <label class="form-check"><input class="form-check-input" type="checkbox" name="recent" value="1" <?= $f['recent'] ? 'checked' : '' ?>> <?= e(t('st.recently_used')) ?></label>
    <label class="form-check"><input class="form-check-input" type="checkbox" name="archived" value="1" <?= $f['archived'] ? 'checked' : '' ?>> <?= e(t('st.archived')) ?></label>
    <select class="form-select form-select-sm w-auto" name="tier"><option value=""><?= e(t('st.all_tiers')) ?></option><option value="free" <?= $f['tier'] === 'free' ? 'selected' : '' ?>><?= e(t('st.tier.free')) ?></option><option value="premium" <?= $f['tier'] === 'premium' ? 'selected' : '' ?>><?= e(t('st.tier.premium')) ?></option></select>
  </div>
</form>
<div class="st-grid">
<?php foreach ($rows as $r): ?>
  <div class="st-tile">
    <form method="post" action="<?= e(url('stationery/templates/' . $r['id'] . '/favorite')) ?>" class="st-fav"><?= csrf_field() ?><button class="btn btn-sm btn-link p-0" aria-label="<?= e(t('st.favorite')) ?>"><i class="bi <?= $r['is_favorite'] ? 'bi-star-fill text-warning' : 'bi-star' ?>"></i></button></form>
    <a class="st-thumb" href="<?= e(url('stationery/templates/' . $r['id'] . '/studio')) ?>"><img loading="lazy" alt="<?= e($r['name']) ?>" src="<?= e(url('stationery/templates/' . $r['id'] . '/svg')) ?>"></a>
    <h3><?= e($r['name']) ?></h3>
    <div class="st-meta"><?= e($r['type_name']) ?> · <?= e($r['page_format'] === 'custom' ? (float) $r['width_mm'] . '×' . (float) $r['height_mm'] : $r['page_format']) ?> · v<?= (int) $r['version'] ?></div>
    <div class="st-badges">
      <?php if ($r['sector_name']): ?><span class="badge text-bg-light border"><?= e($r['sector_name']) ?></span><?php endif; ?>
      <?php if ($r['customer_name']): ?><span class="badge text-bg-info"><?= e($r['customer_name']) ?></span><?php endif; ?>
      <?php if ((int) $r['is_starter']): ?><span class="badge text-bg-secondary"><?= e(t('st.starter')) ?></span><?php endif; ?>
      <?php if ($r['tier'] === 'premium'): ?><span class="badge text-bg-warning"><?= e(t('st.tier.premium')) ?></span><?php endif; ?>
      <?php if ((int) $r['portal_visible']): ?><span class="badge text-bg-success"><?= e(t('st.portal')) ?></span><?php endif; ?>
      <span class="badge text-bg-light border"><?= e(t('st.lang.' . $r['language'])) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-1 mt-auto">
      <?php if (can('stationery.create')): ?><a class="btn btn-sm btn-primary" href="<?= e(url('stationery/new', ['type' => $r['type_id'] ?? '', 'template' => $r['id']])) ?>"><i class="bi bi-plus"></i> <?= e(t('st.use')) ?></a><?php endif; ?>
      <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(url('stationery/templates/' . $r['id'] . '/preview')) ?>" title="PDF"><i class="bi bi-filetype-pdf"></i></a>
      <?php if ($manage): ?>
        <form method="post" action="<?= e(url('stationery/templates/' . $r['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('st.duplicate')) ?>"><i class="bi bi-files"></i></button></form>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('stationery/templates/' . $r['id'] . '/export')) ?>" title="<?= e(t('st.export')) ?>"><i class="bi bi-download"></i></a>
        <form method="post" action="<?= e(url('stationery/templates/' . $r['id'] . '/archive')) ?>"><?= csrf_field() ?><input type="hidden" name="archived" value="<?= $f['archived'] ? 0 : 1 ?>"><button class="btn btn-sm btn-outline-secondary" title="<?= e($f['archived'] ? t('st.unarchive') : t('st.archive')) ?>"><i class="bi <?= $f['archived'] ? 'bi-box-arrow-up' : 'bi-archive' ?>"></i></button></form>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php if (!$rows): ?><div class="st-card st-empty"><i class="bi bi-collection"></i><?= e(t('st.none')) ?></div><?php endif; ?>
<div class="st-card p-0 mt-3"><?php \App\Core\View::partial('pagination', ['p' => $pager]); ?></div>
</div>
<?php if ($manage): ?>
<div class="modal fade" id="stNewTpl" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= e(url('stationery/templates')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title"><?= e(t('st.template_new')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('st.close')) ?>"></button></div>
  <div class="modal-body row g-2">
    <div class="col-12"><label class="form-label"><?= e(t('st.name')) ?></label><input class="form-control" name="name" required maxlength="150"></div>
    <div class="col-12"><label class="form-label"><?= e(t('st.name_ar')) ?></label><input class="form-control" name="name_ar" dir="rtl" maxlength="150"></div>
    <div class="col-12"><label class="form-label"><?= e(t('st.document')) ?></label><select class="form-select" name="document_type_id" required><?php foreach ($types as $x): ?><option value="<?= (int) $x['id'] ?>"><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label"><?= e(t('st.sector')) ?></label><select class="form-select" name="sector_id"><option value=""><?= e(t('st.none_short')) ?></option><?php foreach ($sectors as $x): ?><option value="<?= (int) $x['id'] ?>"><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label"><?= e(t('st.language')) ?></label><select class="form-select" name="language"><?php foreach (['fr', 'ar', 'mixed'] as $x): ?><option value="<?= $x ?>"><?= e(t('st.lang.' . $x)) ?></option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label"><?= e(t('st.tier')) ?></label><select class="form-select" name="tier"><option value="free"><?= e(t('st.tier.free')) ?></option><option value="premium"><?= e(t('st.tier.premium')) ?></option></select></div>
    <div class="col-6 d-flex align-items-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="portal_visible" value="1"> <?= e(t('st.portal_visible')) ?></label></div>
  </div>
  <div class="modal-footer"><button class="btn btn-primary"><?= e(t('st.create_open')) ?></button></div></form></div></div>
<div class="modal fade" id="stImport" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" enctype="multipart/form-data" action="<?= e(url('stationery/templates/import')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title"><?= e(t('st.import')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('st.close')) ?>"></button></div>
  <div class="modal-body"><input class="form-control" type="file" name="file" accept="application/json,.json" required><p class="small text-body-secondary mt-2 mb-0"><?= e(t('st.import_help')) ?></p></div>
  <div class="modal-footer"><button class="btn btn-primary"><?= e(t('st.import')) ?></button></div></form></div></div>
<?php endif; ?>
