<?php
/** Papiers & formats d'imposition (prix réels, article de stock lié). Variables : $papers, $materials */
use App\Core\Lang;

$fields = static function (array $pa, array $materials, string $sfx): string {
    $v = static fn (string $k, $d = '') => e((string) ($pa[$k] ?? $d));
    $sel = '';
    foreach ($materials as $m) {
        $sel .= '<option value="' . (int) $m['id'] . '"' . ((int) ($pa['material_id'] ?? 0) === (int) $m['id'] ? ' selected' : '') . '>' . e(($m['code'] ? $m['code'] . ' — ' : '') . $m['name'] . ' (' . $m['unit'] . ')') . '</option>';
    }
    $cur = e(setting('currency_symbol', 'DH'));
    return '<div class="row g-2">'
        . '<div class="col-md-6"><label class="form-label small" for="pn' . $sfx . '">' . e(t('imp.name')) . ' *</label><input class="form-control" id="pn' . $sfx . '" name="name" maxlength="120" required value="' . $v('name') . '"></div>'
        . '<div class="col-6 col-md-3"><label class="form-label small" for="pw' . $sfx . '">' . e(t('imp.sheet_w')) . '</label><div class="input-group"><input class="form-control" type="number" step="0.5" min="20" max="3200" id="pw' . $sfx . '" name="sheet_w_mm" required value="' . $v('sheet_w_mm', 320) . '"><span class="input-group-text">mm</span></div></div>'
        . '<div class="col-6 col-md-3"><label class="form-label small" for="ph' . $sfx . '">' . e(t('imp.sheet_h')) . '</label><div class="input-group"><input class="form-control" type="number" step="0.5" min="20" max="3200" id="ph' . $sfx . '" name="sheet_h_mm" required value="' . $v('sheet_h_mm', 450) . '"><span class="input-group-text">mm</span></div></div>'
        . '<div class="col-6 col-md-3"><label class="form-label small" for="pg' . $sfx . '">' . e(t('imp.paper.grammage')) . '</label><div class="input-group"><input class="form-control" type="number" min="0" max="2000" id="pg' . $sfx . '" name="grammage" value="' . $v('grammage') . '"><span class="input-group-text">g/m²</span></div></div>'
        . '<div class="col-6 col-md-3"><label class="form-label small" for="pps' . $sfx . '">' . e(t('imp.paper.price_sheet')) . '</label><div class="input-group"><input class="form-control" type="number" step="0.0001" min="0" id="pps' . $sfx . '" name="price_per_sheet" value="' . $v('price_per_sheet', 0) . '"><span class="input-group-text">' . $cur . '</span></div></div>'
        . '<div class="col-6 col-md-3"><label class="form-label small" for="ppk' . $sfx . '">' . e(t('imp.pack_price')) . '</label><div class="input-group"><input class="form-control" type="number" step="0.01" min="0" id="ppk' . $sfx . '" name="pack_price" value="' . $v('pack_price', 0) . '"><span class="input-group-text">' . $cur . '</span></div></div>'
        . '<div class="col-6 col-md-3"><label class="form-label small" for="pks' . $sfx . '">' . e(t('imp.paper.pack_size')) . '</label><input class="form-control" type="number" min="0" id="pks' . $sfx . '" name="pack_size" value="' . $v('pack_size', 0) . '"></div>'
        . '<div class="col-12 form-text mt-0">' . e(t('imp.paper.price_help')) . '</div>'
        . '<div class="col-6 col-md-3"><label class="form-label small" for="ppr' . $sfx . '">' . e(t('imp.cost.print')) . '</label><div class="input-group"><input class="form-control" type="number" step="0.0001" min="0" id="ppr' . $sfx . '" name="print_cost_per_side" value="' . $v('print_cost_per_side', 0) . '"><span class="input-group-text">' . $cur . '</span></div></div>'
        . '<div class="col-6 col-md-3"><label class="form-label small" for="pin' . $sfx . '">' . e(t('imp.cost.ink')) . '</label><div class="input-group"><input class="form-control" type="number" step="0.0001" min="0" id="pin' . $sfx . '" name="ink_cost_per_side" value="' . $v('ink_cost_per_side', 0) . '"><span class="input-group-text">' . $cur . '</span></div></div>'
        . '<div class="col-md-6"><label class="form-label small" for="pm' . $sfx . '">' . e(t('imp.paper.material')) . '</label><select class="form-select" id="pm' . $sfx . '" name="material_id"><option value="">' . e(t('imp.paper.no_material')) . '</option>' . $sel . '</select></div>'
        . '<div class="col-12 d-flex flex-wrap gap-3">'
        . '<div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" id="pa' . $sfx . '" name="is_active" value="1"' . (!isset($pa['is_active']) || (int) $pa['is_active'] ? ' checked' : '') . '><label class="form-check-label" for="pa' . $sfx . '">' . e(t('imp.paper.active')) . '</label></div>'
        . '<div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="pd' . $sfx . '" name="is_default" value="1"' . ((int) ($pa['is_default'] ?? 0) ? ' checked' : '') . '><label class="form-check-label" for="pd' . $sfx . '">' . e(t('imp.paper.default')) . '</label></div>'
        . '</div></div>';
};
?>
<div dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-file-earmark-ruled"></i> <?= e(t('imp.paper.title')) ?></h1>
    <p class="text-body-secondary mb-0"><?= e(t('imp.paper.help')) ?></p></div>
  <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= e(url('imposition')) ?>"><i class="bi bi-grid-1x2"></i> <?= e(t('imp.projects')) ?></a>
    <button class="btn btn-accent" type="button" data-bs-toggle="collapse" data-bs-target="#paperNew" aria-expanded="false"><i class="bi bi-plus-lg"></i> <?= e(t('imp.paper.new')) ?></button></div>
</div>

<div class="collapse mb-3" id="paperNew"><div class="card"><div class="card-body">
  <form method="post" action="<?= e(url('imposition/papers')) ?>"><?= csrf_field() ?>
    <?= $fields([], $materials, 'n') ?>
    <div class="mt-3"><button class="btn btn-dark"><i class="bi bi-check2"></i> <?= e(t('imp.add')) ?></button></div>
  </form>
</div></div></div>

<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th><?= e(t('imp.name')) ?></th><th><?= e(t('imp.paper.size')) ?></th><th class="text-end"><?= e(t('imp.paper.cost_sheet')) ?></th>
    <th class="text-end"><?= e(t('imp.cost.print')) ?></th><th class="text-end"><?= e(t('imp.cost.ink')) ?></th><th><?= e(t('imp.paper.material')) ?></th><th></th></tr></thead>
  <tbody>
  <?php if (!$papers): ?><tr><td colspan="7"><div class="hoc-empty"><i class="bi bi-file-earmark"></i><?= e(t('imp.paper.empty')) ?></div></td></tr><?php endif; ?>
  <?php foreach ($papers as $pa): ?>
    <tr class="<?= (int) $pa['is_active'] ? '' : 'opacity-50' ?>">
      <td class="fw-semibold"><?= e($pa['name']) ?><?= (int) $pa['is_default'] ? ' <span class="badge text-bg-dark">' . e(t('imp.paper.default')) . '</span>' : '' ?>
        <?= $pa['grammage'] ? '<div class="small text-body-secondary">' . (int) $pa['grammage'] . ' g/m²</div>' : '' ?></td>
      <td class="text-nowrap"><?= e(number_fr((float) $pa['sheet_w_mm'], 1)) ?> × <?= e(number_fr((float) $pa['sheet_h_mm'], 1)) ?></td>
      <td class="text-end text-nowrap<?= (float) $pa['cost_per_sheet'] <= 0 ? ' text-warning-emphasis' : '' ?>"><?= e(money((float) $pa['cost_per_sheet'])) ?>
        <?= (int) $pa['pack_size'] > 0 && (float) $pa['pack_price'] > 0 ? '<div class="small text-body-secondary">' . e(money((float) $pa['pack_price'])) . ' / ' . (int) $pa['pack_size'] . '</div>' : '' ?></td>
      <td class="text-end text-nowrap"><?= e(money((float) $pa['print_cost_per_side'])) ?></td>
      <td class="text-end text-nowrap"><?= e(money((float) $pa['ink_cost_per_side'])) ?></td>
      <td class="small"><?= $pa['material_name'] ? e($pa['material_name']) . '<div class="text-body-secondary">' . e(number_fr((float) $pa['stock_quantity'], 0)) . ' ' . e((string) $pa['unit_code']) . '</div>' : '<span class="text-body-secondary">—</span>' ?></td>
      <td class="text-end"><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#paper<?= (int) $pa['id'] ?>" aria-label="<?= e(t('imp.paper.edit')) ?>"><i class="bi bi-pencil"></i></button></td>
    </tr>
    <tr class="collapse" id="paper<?= (int) $pa['id'] ?>"><td colspan="7" class="bg-body-tertiary">
      <form method="post" action="<?= e(url('imposition/papers/' . $pa['id'])) ?>"><?= csrf_field() ?>
        <?= $fields($pa, $materials, (string) $pa['id']) ?>
        <div class="mt-2"><button class="btn btn-sm btn-dark"><i class="bi bi-check2"></i> <?= e(t('imp.save')) ?></button></div>
      </form>
    </td></tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
</div>
