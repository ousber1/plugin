<?php
/** Produits, matières, finitions, puces, fournisseurs. @var array $products @var array $materials @var array $finishings @var array $models @var array $suppliers @var array $posSuppliers @var ?array $edit @var string $tab */
$title = t('nfc.menu.products');
$sub = t('nfc.products_sub');
$icon = 'bi-box2';
require __DIR__ . '/_head.php';
$tabs = ['products' => 'bi-credit-card-2-front', 'materials' => 'bi-layers', 'finishings' => 'bi-stars', 'chips' => 'bi-cpu', 'suppliers' => 'bi-truck'];
$tab = isset($tabs[$tab]) ? $tab : 'products';
if ($edit) { $tab = 'products'; }
$e = $edit ?? ['id' => 0, 'route' => 'ready_made', 'code' => '', 'name' => '', 'name_ar' => '', 'card_material_id' => 0, 'chip_model_id' => 0, 'width_mm' => 85.6, 'height_mm' => 54, 'corner_radius_mm' => 3, 'sides' => 2,
    'print_cost_per_side' => 0, 'assembly_cost' => 0, 'design_cost' => 0, 'programming_minutes' => 1, 'qc_minutes' => 0.5, 'labor_rate_hour' => 60, 'packaging_cost' => 0, 'waste_percent' => 5,
    'hosting_cost_year' => 0, 'other_cost' => 0, 'margin_percent' => 60, 'description' => '', 'is_active' => 1, 'price_tiers' => [], 'default_finishings' => []];
$num = static fn(string $k, string $step = '0.01') => '<div class="col-6 col-md-3"><label class="form-label small">' . e(t('nfc.f.' . $k)) . '</label><input class="form-control form-control-sm" type="number" min="0" step="' . $step . '" name="' . $k . '" value="' . e((string) $e[$k]) . '"></div>';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<ul class="nav nav-tabs mb-3"><?php foreach ($tabs as $tk => $ti): ?><li class="nav-item"><a class="nav-link<?= $tab === $tk ? ' active' : '' ?>" href="<?= e(url('nfc/products', ['tab' => $tk])) ?>"><i class="bi <?= e($ti) ?>"></i> <?= e(t('nfc.ptab.' . $tk)) ?></a></li><?php endforeach; ?></ul>

<?php if ($tab === 'products'): ?>
<div class="qr-card"><div class="table-responsive"><table class="table table-sm align-middle qr-table mb-0"><thead><tr><th><?= e(t('nfc.code')) ?></th><th><?= e(t('nfc.name')) ?></th><th><?= e(t('nfc.route_h')) ?></th><th><?= e(t('nfc.material')) ?></th><th><?= e(t('nfc.chip')) ?></th><th><?= e(t('nfc.size')) ?></th><th><?= e(t('nfc.margin')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($products as $p): ?><tr class="<?= (int) $p['is_active'] ? '' : 'text-secondary' ?>"><td class="qr-mono"><?= e($p['code']) ?></td><td><?= e(nfc_name($p)) ?><br><small class="text-secondary"><?= e($p['pos_code']) ?></small></td><td><?= nfc_route($p['route']) ?></td><td><?= e($p['material_name']) ?></td><td><?= e($p['chip_code']) ?></td><td><?= (float) $p['width_mm'] ?>×<?= (float) $p['height_mm'] ?> mm · <?= (int) $p['sides'] ?> <?= e(t('nfc.sides')) ?></td><td><?= (float) $p['margin_percent'] ?> %</td>
  <td><a class="btn btn-sm btn-outline-primary" href="<?= e(url('nfc/products', ['edit' => $p['id']])) ?>"><i class="bi bi-pencil"></i></a></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="qr-card"><h2><i class="bi bi-<?= $e['id'] ? 'pencil' : 'plus-circle' ?>"></i> <?= e($e['id'] ? t('nfc.edit') . ' ' . $e['name'] : t('nfc.new_product')) ?></h2>
  <form method="post" action="<?= e(url('nfc/products/' . (int) $e['id'])) ?>" class="row g-2"><?= csrf_field() ?>
    <div class="col-md-2"><label class="form-label small"><?= e(t('nfc.code')) ?></label><input class="form-control form-control-sm" name="code" required maxlength="40" value="<?= e($e['code']) ?>"></div>
    <div class="col-md-4"><label class="form-label small"><?= e(t('nfc.name')) ?></label><input class="form-control form-control-sm" name="name" required maxlength="150" value="<?= e($e['name']) ?>"></div>
    <div class="col-md-3"><label class="form-label small"><?= e(t('nfc.name_ar')) ?></label><input class="form-control form-control-sm" name="name_ar" dir="rtl" maxlength="150" value="<?= e($e['name_ar'] ?? '') ?>"></div>
    <div class="col-md-3"><label class="form-label small"><?= e(t('nfc.route_h')) ?></label><select class="form-select form-select-sm" name="route"><?php foreach (['ready_made', 'custom'] as $r): ?><option value="<?= e($r) ?>"<?= $e['route'] === $r ? ' selected' : '' ?>><?= e(t('nfc.route.' . $r)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.material')) ?></label><select class="form-select form-select-sm" name="card_material_id"><?php foreach ($materials as $m): ?><option value="<?= (int) $m['id'] ?>"<?= (int) $e['card_material_id'] === (int) $m['id'] ? ' selected' : '' ?>><?= e($m['name']) ?><?= (int) $m['is_blank_card'] ? ' (' . e(t('nfc.blank')) . ')' : '' ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.chip')) ?></label><select class="form-select form-select-sm" name="chip_model_id"><?php foreach ($models as $m): ?><option value="<?= (int) $m['id'] ?>"<?= (int) $e['chip_model_id'] === (int) $m['id'] ? ' selected' : '' ?>><?= e($m['code'] . ' — ' . $m['name']) ?></option><?php endforeach; ?></select></div>
    <?= $num('width_mm', '0.1') . $num('height_mm', '0.1') . $num('corner_radius_mm', '0.1') ?>
    <div class="col-6 col-md-3"><label class="form-label small"><?= e(t('nfc.f.sides')) ?></label><select class="form-select form-select-sm" name="sides"><option value="1"<?= (int) $e['sides'] === 1 ? ' selected' : '' ?>>1</option><option value="2"<?= (int) $e['sides'] === 2 ? ' selected' : '' ?>>2</option></select></div>
    <?= $num('print_cost_per_side') . $num('assembly_cost') . $num('design_cost') . $num('packaging_cost') . $num('programming_minutes', '0.1') . $num('qc_minutes', '0.1') . $num('labor_rate_hour') . $num('waste_percent', '0.1') . $num('hosting_cost_year') . $num('other_cost') . $num('margin_percent', '0.1') ?>
    <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.price_tiers')) ?></label>
      <?php $tiers = $e['price_tiers'] ?: []; for ($i = 0; $i < 4; $i++): $t = $tiers[$i] ?? ['min_qty' => '', 'discount' => '']; ?>
        <div class="input-group input-group-sm mb-1"><span class="input-group-text">≥</span><input class="form-control" type="number" min="1" name="tiers[<?= $i ?>][min_qty]" value="<?= e((string) $t['min_qty']) ?>"><span class="input-group-text"><?= e(t('nfc.q.discount')) ?></span><input class="form-control" type="number" step="0.1" min="0" max="90" name="tiers[<?= $i ?>][discount]" value="<?= e((string) $t['discount']) ?>"><span class="input-group-text">%</span></div>
      <?php endfor; ?></div>
    <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.finishings')) ?></label><div><?php foreach ($finishings as $f): ?><label class="form-check"><input class="form-check-input" type="checkbox" name="default_finishings[]" value="<?= e($f['code']) ?>"<?= in_array($f['code'], $e['default_finishings'], true) ? ' checked' : '' ?>> <?= e(nfc_name($f)) ?></label><?php endforeach; ?></div></div>
    <div class="col-12"><textarea class="form-control form-control-sm" name="description" rows="2" maxlength="1000" placeholder="<?= e(t('nfc.description')) ?>"><?= e($e['description'] ?? '') ?></textarea></div>
    <div class="col-12 d-flex gap-3 align-items-center"><input type="hidden" name="is_active" value="0"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1"<?= (int) $e['is_active'] ? ' checked' : '' ?>> <?= e(t('nfc.active')) ?></label>
      <button class="btn btn-sm btn-primary"><?= e(t('nfc.save')) ?></button><?php if ($e['id']): ?><a class="btn btn-sm btn-link" href="<?= e(url('nfc/products')) ?>"><?= e(t('nfc.cancel')) ?></a><?php endif; ?></div>
  </form>
  <p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.product_pos_note')) ?></p>
</div>

<?php elseif ($tab === 'materials'): ?>
<div class="qr-card"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th><?= e(t('nfc.code')) ?></th><th><?= e(t('nfc.name')) ?></th><th><?= e(t('nfc.kind')) ?></th><th><?= e(t('nfc.thickness')) ?></th><th><?= e(t('nfc.unit_cost')) ?></th><th><?= e(t('nfc.pos_stock')) ?></th><th><?= e(t('nfc.flags')) ?></th><th></th></tr></thead><tbody>
<?php foreach (array_merge($materials, [['id' => 0, 'code' => '', 'name' => '', 'name_ar' => '', 'kind' => 'pvc', 'thickness_mm' => 0.76, 'unit_cost' => 0, 'is_blank_card' => 0, 'requires_on_metal_chip' => 0, 'is_active' => 1, 'stock_quantity' => null, 'notes' => '']]) as $m): $fid = 'mat' . (int) $m['id']; ?>
  <tr><td><input form="<?= $fid ?>" class="form-control form-control-sm" name="code" value="<?= e($m['code']) ?>" required maxlength="40" style="width:7rem"></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" name="name" value="<?= e($m['name']) ?>" required maxlength="150"><input form="<?= $fid ?>" class="form-control form-control-sm mt-1" dir="rtl" name="name_ar" value="<?= e($m['name_ar'] ?? '') ?>" placeholder="<?= e(t('nfc.name_ar')) ?>"></td>
    <td><select form="<?= $fid ?>" class="form-select form-select-sm" name="kind"><?php foreach (['pvc', 'pvc_transparent', 'wood', 'paper', 'metal', 'other'] as $k): ?><option value="<?= e($k) ?>"<?= $m['kind'] === $k ? ' selected' : '' ?>><?= e(t('nfc.mk.' . $k)) ?></option><?php endforeach; ?></select></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" type="number" step="0.01" min="0" name="thickness_mm" value="<?= e((string) $m['thickness_mm']) ?>" style="width:5.5rem"></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" type="number" step="0.0001" min="0" name="unit_cost" value="<?= e((string) $m['unit_cost']) ?>" style="width:6.5rem"></td>
    <td><?= $m['stock_quantity'] === null ? '—' : number_format((float) $m['stock_quantity'], 0, ',', ' ') ?></td>
    <td class="small"><input form="<?= $fid ?>" type="hidden" name="is_blank_card" value="0"><label class="form-check"><input form="<?= $fid ?>" class="form-check-input" type="checkbox" name="is_blank_card" value="1"<?= (int) $m['is_blank_card'] ? ' checked' : '' ?>> <?= e(t('nfc.blank')) ?></label>
      <input form="<?= $fid ?>" type="hidden" name="requires_on_metal_chip" value="0"><label class="form-check"><input form="<?= $fid ?>" class="form-check-input" type="checkbox" name="requires_on_metal_chip" value="1"<?= (int) $m['requires_on_metal_chip'] ? ' checked' : '' ?>> <?= e(t('nfc.on_metal')) ?></label>
      <input form="<?= $fid ?>" type="hidden" name="is_active" value="0"><label class="form-check"><input form="<?= $fid ?>" class="form-check-input" type="checkbox" name="is_active" value="1"<?= (int) $m['is_active'] ? ' checked' : '' ?>> <?= e(t('nfc.active')) ?></label></td>
    <td><form id="<?= $fid ?>" method="post" action="<?= e(url('nfc/materials/' . (int) $m['id'])) ?>"><?= csrf_field() ?><button class="btn btn-sm <?= $m['id'] ? 'btn-outline-primary' : 'btn-primary' ?>"><i class="bi <?= $m['id'] ? 'bi-check' : 'bi-plus' ?>"></i></button></form></td></tr>
<?php endforeach; ?></tbody></table></div><p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.material_note')) ?></p></div>

<?php elseif ($tab === 'finishings'): ?>
<div class="qr-card"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th><?= e(t('nfc.code')) ?></th><th><?= e(t('nfc.name')) ?></th><th><?= e(t('nfc.route_h')) ?></th><th><?= e(t('nfc.unit_cost')) ?></th><th><?= e(t('nfc.setup_cost')) ?></th><th><?= e(t('nfc.minutes')) ?></th><th><?= e(t('nfc.active')) ?></th><th></th></tr></thead><tbody>
<?php foreach (array_merge($finishings, [['id' => 0, 'code' => '', 'name' => '', 'name_ar' => '', 'applies_to' => 'all', 'unit_cost' => 0, 'setup_cost' => 0, 'minutes_per_unit' => 0, 'is_active' => 1]]) as $f): $fid = 'fin' . (int) $f['id']; ?>
  <tr><td><input form="<?= $fid ?>" class="form-control form-control-sm" name="code" required maxlength="40" value="<?= e($f['code']) ?>" style="width:7rem"></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" name="name" required maxlength="120" value="<?= e($f['name']) ?>"><input form="<?= $fid ?>" class="form-control form-control-sm mt-1" dir="rtl" name="name_ar" value="<?= e($f['name_ar'] ?? '') ?>" placeholder="<?= e(t('nfc.name_ar')) ?>"></td>
    <td><select form="<?= $fid ?>" class="form-select form-select-sm" name="applies_to"><?php foreach (['all', 'ready_made', 'custom'] as $a): ?><option value="<?= e($a) ?>"<?= $f['applies_to'] === $a ? ' selected' : '' ?>><?= e(t('nfc.route.' . ($a === 'all' ? 'any' : $a))) ?></option><?php endforeach; ?></select></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" type="number" step="0.0001" min="0" name="unit_cost" value="<?= e((string) $f['unit_cost']) ?>" style="width:6rem"></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" type="number" step="0.01" min="0" name="setup_cost" value="<?= e((string) $f['setup_cost']) ?>" style="width:6rem"></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" type="number" step="0.01" min="0" name="minutes_per_unit" value="<?= e((string) $f['minutes_per_unit']) ?>" style="width:5rem"></td>
    <td><input form="<?= $fid ?>" type="hidden" name="is_active" value="0"><input form="<?= $fid ?>" class="form-check-input" type="checkbox" name="is_active" value="1"<?= (int) $f['is_active'] ? ' checked' : '' ?>></td>
    <td><form id="<?= $fid ?>" method="post" action="<?= e(url('nfc/finishings/' . (int) $f['id'])) ?>"><?= csrf_field() ?><button class="btn btn-sm <?= $f['id'] ? 'btn-outline-primary' : 'btn-primary' ?>"><i class="bi <?= $f['id'] ? 'bi-check' : 'bi-plus' ?>"></i></button></form></td></tr>
<?php endforeach; ?></tbody></table></div></div>

<?php elseif ($tab === 'chips'): ?>
<div class="qr-card"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th><?= e(t('nfc.code')) ?></th><th>IC</th><th><?= e(t('nfc.memory')) ?></th><th><?= e(t('nfc.pos_stock')) ?></th><th><?= e(t('nfc.registered_avail')) ?></th><th><?= e(t('nfc.unit_cost')) ?></th><th><?= e(t('nfc.min_stock')) ?></th><th><?= e(t('nfc.active')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($models as $m): $fid = 'chip' . (int) $m['id']; ?>
  <tr><td><b><?= e($m['code']) ?></b><br><small class="text-secondary"><?= e($m['name']) ?></small></td><td><?= e(strtoupper($m['ic_type'])) ?></td><td><?= (int) $m['user_memory_bytes'] ?> o</td><td><?= number_format((float) $m['stock_quantity'], 0, ',', ' ') ?></td><td><?= (int) $m['registered_available'] ?></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" type="number" step="0.0001" min="0" name="unit_cost" value="<?= e((string) $m['unit_cost']) ?>" style="width:6.5rem"></td>
    <td><input form="<?= $fid ?>" class="form-control form-control-sm" type="number" min="0" name="min_stock" value="<?= (int) $m['min_stock'] ?>" style="width:6rem"></td>
    <td><input form="<?= $fid ?>" type="hidden" name="is_active" value="0"><input form="<?= $fid ?>" class="form-check-input" type="checkbox" name="is_active" value="1"<?= (int) $m['is_active'] ? ' checked' : '' ?>></td>
    <td><form id="<?= $fid ?>" method="post" action="<?= e(url('nfc/chip-models/' . (int) $m['id'])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"><i class="bi bi-check"></i></button></form></td></tr>
<?php endforeach; ?></tbody></table></div><p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.chip_note')) ?></p></div>

<?php else: ?>
<div class="row g-3"><div class="col-lg-8"><div class="qr-card"><table class="table table-sm mb-0"><thead><tr><th><?= e(t('nfc.supplier')) ?></th><th><?= e(t('nfc.lead_time')) ?></th><th><?= e(t('nfc.moq')) ?></th><th><?= e(t('nfc.notes')) ?></th></tr></thead><tbody>
  <?php if (!$suppliers): ?><tr><td colspan="4" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
  <?php foreach ($suppliers as $s): ?><tr><td><b><?= e($s['name']) ?></b><br><small class="text-secondary"><?= e(trim(($s['phone'] ?? '') . ' ' . ($s['email'] ?? ''))) ?></small></td><td><?= (int) $s['lead_time_days'] ?> j</td><td><?= (int) $s['min_order_qty'] ?></td><td class="small"><?= e($s['notes'] ?? '') ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="col-lg-4"><div class="qr-card"><h2><i class="bi bi-plus-circle"></i> <?= e(t('nfc.link_supplier')) ?></h2>
  <form method="post" action="<?= e(url('nfc/suppliers')) ?>"><?= csrf_field() ?>
    <select class="form-select form-select-sm mb-2" name="supplier_id" required><option value=""><?= e(t('nfc.pos_supplier')) ?></option><?php foreach ($posSuppliers as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select>
    <div class="row g-2 mb-2"><div class="col-6"><input class="form-control form-control-sm" type="number" min="0" name="lead_time_days" placeholder="<?= e(t('nfc.lead_time')) ?>"></div><div class="col-6"><input class="form-control form-control-sm" type="number" min="0" name="min_order_qty" placeholder="<?= e(t('nfc.moq')) ?>"></div></div>
    <input class="form-control form-control-sm mb-2" name="notes" maxlength="300" placeholder="<?= e(t('nfc.notes')) ?>">
    <button class="btn btn-sm btn-primary w-100"><?= e(t('nfc.save')) ?></button></form>
  <p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.supplier_note')) ?></p></div></div></div>
<?php endif; ?>
</div>
