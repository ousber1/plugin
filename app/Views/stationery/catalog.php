<?php
/** Catalogue des documents. @var array $families @var array $sectors @var array $types @var array $counts @var array $products */
use App\Core\Lang;
$title = t('st.catalog');
$sub = t('st.catalog_sub');
$icon = 'bi-grid-1x2';
$actions = can('stationery.create') ? '<a class="btn btn-primary" href="' . e(url('stationery/new')) . '"><i class="bi bi-file-earmark-plus"></i> ' . e(t('st.new')) . '</a>' : '';
require __DIR__ . '/_head.php';
$ar = Lang::locale() === 'ar';
$manage = can('stationery.templates.manage');
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php foreach ($families as $f): $list = array_filter($types, static fn($t) => (int) $t['category_id'] === (int) $f['id']); ?>
  <div class="st-card"><h2><i class="bi <?= e($f['icon']) ?>"></i> <?= e($ar && $f['name_ar'] ? $f['name_ar'] : $f['name']) ?> <span class="badge text-bg-secondary"><?= count($list) ?></span></h2>
    <?php if ($f['code'] === 'medical'): ?><div class="st-medical mb-2"><i class="bi bi-shield-exclamation"></i> <?= e(t('st.medical_rule')) ?></div><?php endif; ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th><?= e(t('st.document')) ?></th><th><?= e(t('st.format')) ?></th><th><?= e(t('st.options')) ?></th><th class="text-end"><?= e(t('st.default_qty')) ?></th><th><?= e(t('st.pos_product')) ?></th><th class="text-end"><?= e(t('st.templates')) ?></th><th></th></tr></thead><tbody>
    <?php foreach ($list as $t): ?>
      <tr class="<?= (int) $t['is_active'] ? '' : 'opacity-50' ?>">
        <td><b><?= e($t['name']) ?></b><?php if ($t['name_ar']): ?><div class="small text-body-secondary" dir="rtl"><?= e($t['name_ar']) ?></div><?php endif; ?></td>
        <td><?= e($t['page_format'] === 'custom' ? (float) $t['width_mm'] . '×' . (float) $t['height_mm'] . ' mm' : $t['page_format']) ?><?= (int) $t['sides'] === 2 ? ' · R/V' : '' ?></td>
        <td class="small"><?= (int) $t['is_numbered'] ? '<span class="badge text-bg-info">' . e(t('st.numbered')) . '</span> ' : '' ?><?= (int) $t['is_carnet'] ? '<span class="badge text-bg-primary">' . e(t('st.carnet')) . '</span> ' : '' ?><?= (int) $t['is_medical'] ? '<span class="badge text-bg-danger">' . e(t('st.medical')) . '</span>' : '' ?></td>
        <td class="text-end"><?= number_format((int) $t['default_qty'], 0, ',', ' ') ?></td>
        <td class="small"><?php if ($manage): ?>
          <form method="post" action="<?= e(url('stationery/catalog/' . $t['id'])) ?>" class="d-flex gap-1"><?= csrf_field() ?>
            <select class="form-select form-select-sm" name="product_id" style="max-width:220px"><option value=""><?= e(t('st.none_short')) ?></option>
              <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $t['product_id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select>
            <input type="hidden" name="default_qty" value="<?= (int) $t['default_qty'] ?>"><input type="hidden" name="is_active" value="<?= (int) $t['is_active'] ?>">
            <button class="btn btn-sm btn-outline-secondary" title="<?= e(t('st.save')) ?>"><i class="bi bi-check2"></i></button></form>
          <?php else: ?><?= e((string) ($t['product_name'] ?? '')) ?><?php endif; ?></td>
        <td class="text-end"><a href="<?= e(url('stationery/templates', ['type' => $t['id']])) ?>"><?= (int) ($counts[(int) $t['id']] ?? 0) ?></a></td>
        <td class="text-end"><?php if (can('stationery.create') && (int) $t['is_active']): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('stationery/new', ['type' => $t['id']])) ?>"><i class="bi bi-plus"></i></a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody></table></div></div>
<?php endforeach; ?>
<div class="st-card"><h2><i class="bi bi-diagram-3"></i> <?= e(t('st.sectors')) ?></h2>
  <div class="d-flex flex-wrap gap-2"><?php foreach ($sectors as $s): ?><a class="st-type" style="width:auto" href="<?= e(url('stationery/templates', ['sector' => $s['id']])) ?>"><i class="bi <?= e($s['icon']) ?>"></i><span><?= e($ar && $s['name_ar'] ? $s['name_ar'] : $s['name']) ?></span></a><?php endforeach; ?></div>
  <p class="small text-body-secondary mt-2 mb-0"><?= e(t('st.starter_notice')) ?></p></div>
</div>
