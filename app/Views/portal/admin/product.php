<?php
/**
 * Fiche produit en ligne + constructeur du configurateur (champs et options tarifées).
 * @var ?array $p @var array $fields @var array $categories @var array $posProducts @var array $profiles @var ?array $preview
 */
$v = static fn(string $k, $d = '') => $p[$k] ?? $d;
$num = static fn($x) => $x === null || $x === '' ? '' : rtrim(rtrim((string) $x, '0'), '.');
$fieldTypes = ['select', 'radio', 'checkbox', 'number', 'text', 'textarea'];
$priceModes = ['none', 'fixed', 'per_unit', 'per_m2', 'percent'];
$del = static fn(string $kind, int $id, int $pid) => '<form method="post" action="' . e(url('portal/catalogue/delete')) . '" class="d-inline">' . csrf_field()
    . '<input type="hidden" name="kind" value="' . $kind . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="portal/products/' . $pid . '">'
    . '<button class="btn btn-sm btn-link text-danger p-0 px-1" onclick="return confirm(' . e(json_encode(t('op.admin.delete_q'))) . ')" aria-label="' . e(t('op.admin.delete')) . '"><i class="bi bi-trash"></i></button></form>';
$mv = static fn(string $kind, int $id, int $dir) => '<form method="post" action="' . e(url('portal/catalogue/move')) . '" class="d-inline">' . csrf_field()
    . '<input type="hidden" name="kind" value="' . $kind . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="dir" value="' . $dir . '">'
    . '<button class="btn btn-sm btn-link p-0 px-1" aria-label="' . e(t($dir < 0 ? 'op.admin.up' : 'op.admin.down')) . '"><i class="bi ' . ($dir < 0 ? 'bi-arrow-up' : 'bi-arrow-down') . '"></i></button></form>';
?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => $p ? $p['name_fr'] : t('op.admin.new_product'), 'active' => 'catalogue',
    'actions' => '<a class="btn btn-sm btn-outline-secondary" href="' . e(url('portal/catalogue')) . '"><i class="bi bi-arrow-left"></i> ' . e(t('op.admin.catalogue')) . '</a>'
        . ($p ? ' <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="' . e(url('client/p/' . $p['slug'])) . '"><i class="bi bi-eye"></i> ' . e(t('op.admin.preview')) . '</a>' : '')]); ?>

<div class="row g-3">
  <div class="col-xl-7">
    <form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('portal/products')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $v('id', 0) ?>">
      <div class="card-header fw-semibold"><i class="bi bi-box"></i> <?= e(t('op.admin.product_info')) ?></div>
      <div class="card-body">
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small" for="nf"><?= e(t('op.admin.name_fr')) ?></label><input class="form-control" id="nf" name="name_fr" required maxlength="150" value="<?= e((string) $v('name_fr')) ?>"></div>
          <div class="col-md-6"><label class="form-label small" for="na"><?= e(t('op.admin.name_ar')) ?></label><input class="form-control" dir="rtl" id="na" name="name_ar" maxlength="150" value="<?= e((string) $v('name_ar')) ?>"></div>
          <div class="col-md-6"><label class="form-label small" for="ct"><?= e(t('op.admin.category')) ?></label><select class="form-select" id="ct" name="category_id" required><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $v('category_id') === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name_fr']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label small" for="sl">Slug (URL)</label><input class="form-control" id="sl" name="slug" maxlength="100" pattern="[a-z0-9\-]*" value="<?= e((string) $v('slug')) ?>" placeholder="<?= e(t('op.admin.auto')) ?>"></div>
          <div class="col-md-6"><label class="form-label small" for="sf"><?= e(t('op.admin.summary_fr')) ?></label><input class="form-control" id="sf" name="summary_fr" maxlength="255" value="<?= e((string) $v('summary_fr')) ?>"></div>
          <div class="col-md-6"><label class="form-label small" for="sa"><?= e(t('op.admin.summary_ar')) ?></label><input class="form-control" dir="rtl" id="sa" name="summary_ar" maxlength="255" value="<?= e((string) $v('summary_ar')) ?>"></div>
          <div class="col-md-6"><label class="form-label small" for="df"><?= e(t('op.admin.desc_fr')) ?></label><textarea class="form-control" id="df" name="description_fr" rows="3"><?= e((string) $v('description_fr')) ?></textarea></div>
          <div class="col-md-6"><label class="form-label small" for="da"><?= e(t('op.admin.desc_ar')) ?></label><textarea class="form-control" dir="rtl" id="da" name="description_ar" rows="3"><?= e((string) $v('description_ar')) ?></textarea></div>
        </div>

        <h3 class="h6 fw-bold mt-4"><i class="bi bi-calculator"></i> <?= e(t('op.admin.pricing')) ?></h3>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small" for="pp"><?= e(t('op.admin.pos_product')) ?></label><select class="form-select" id="pp" name="product_id"><option value=""><?= e(t('op.admin.no_pos_product')) ?></option>
            <?php foreach ($posProducts as $pp): ?><option value="<?= (int) $pp['id'] ?>" <?= (int) $v('product_id') === (int) $pp['id'] ? 'selected' : '' ?>><?= e($pp['code'] . ' — ' . $pp['name'] . ' (' . money((float) $pp['selling_price']) . ($pp['symbol'] ? '/' . $pp['symbol'] : '') . ')') ?></option><?php endforeach; ?></select>
            <div class="form-text"><?= e(t('op.admin.pos_product_help')) ?></div></div>
          <div class="col-6 col-md-3"><label class="form-label small" for="pm"><?= e(t('op.admin.pricing_mode')) ?></label><select class="form-select" id="pm" name="pricing_mode"><option value="auto"><?= e(t('op.admin.pm.auto')) ?></option><option value="quote" <?= $v('pricing_mode') === 'quote' ? 'selected' : '' ?>><?= e(t('op.admin.pm.quote')) ?></option></select></div>
          <div class="col-6 col-md-3"><label class="form-label small" for="pb"><?= e(t('op.admin.price_basis_l')) ?></label><select class="form-select" id="pb" name="price_basis"><option value="unit"><?= e(t('op.admin.price_basis.unit')) ?></option><option value="m2" <?= $v('price_basis') === 'm2' ? 'selected' : '' ?>><?= e(t('op.admin.price_basis.m2')) ?></option></select></div>
          <div class="col-6 col-md-3"><label class="form-label small" for="bp"><?= e(t('op.admin.base_price')) ?></label><input class="form-control" id="bp" name="base_price" inputmode="decimal" value="<?= e($num($v('base_price', '0'))) ?>"></div>
          <div class="col-6 col-md-3"><label class="form-label small" for="tx"><?= e(t('op.tax')) ?> %</label><input class="form-control" id="tx" name="tax_rate" inputmode="decimal" value="<?= e($num($v('tax_rate', '20'))) ?>"></div>
          <div class="col-6 col-md-3"><label class="form-label small" for="mq"><?= e(t('op.admin.min_qty')) ?></label><input class="form-control" type="number" min="1" id="mq" name="min_qty" value="<?= (int) $v('min_qty', 1) ?>"></div>
          <div class="col-6 col-md-3"><label class="form-label small" for="qs"><?= e(t('op.admin.qty_step')) ?></label><input class="form-control" type="number" min="1" id="qs" name="qty_step" value="<?= (int) $v('qty_step', 1) ?>"></div>
        </div>

        <h3 class="h6 fw-bold mt-4"><i class="bi bi-rulers"></i> <?= e(t('op.admin.dimensions')) ?></h3>
        <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="hd" name="has_dimensions" value="1" <?= (int) $v('has_dimensions', 0) ? 'checked' : '' ?>><label class="form-check-label small" for="hd"><?= e(t('op.admin.has_dimensions')) ?></label></div>
        <div class="row g-2">
          <?php foreach (['min_width_cm', 'max_width_cm', 'min_height_cm', 'max_height_cm'] as $k): ?><div class="col-6 col-md-3"><label class="form-label small" for="<?= $k ?>"><?= e(t('op.admin.' . $k)) ?></label><input class="form-control" id="<?= $k ?>" name="<?= $k ?>" inputmode="decimal" value="<?= e($num($v($k, ''))) ?>"></div><?php endforeach; ?>
        </div>

        <h3 class="h6 fw-bold mt-4"><i class="bi bi-gear"></i> <?= e(t('op.admin.production')) ?></h3>
        <div class="row g-2">
          <div class="col-6 col-md-3"><label class="form-label small" for="pd"><?= e(t('op.admin.production_days')) ?></label><input class="form-control" type="number" min="0" id="pd" name="production_days" value="<?= (int) $v('production_days', 3) ?>"></div>
          <div class="col-6 col-md-3"><label class="form-label small" for="pf"><?= e(t('op.admin.preflight_profile')) ?></label><select class="form-select" id="pf" name="preflight_profile_id"><option value="">—</option><?php foreach ($profiles as $pr): ?><option value="<?= (int) $pr['id'] ?>" <?= (int) $v('preflight_profile_id') === (int) $pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6 d-flex flex-wrap gap-3 align-items-end">
            <?php foreach (['requires_artwork' => 1, 'requires_proof' => 1, 'is_featured' => 0, 'is_active' => 1] as $k => $def): ?>
              <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="<?= $k ?>" name="<?= $k ?>" value="1" <?= (int) $v($k, $def) ? 'checked' : '' ?>><label class="form-check-label small" for="<?= $k ?>"><?= e(t('op.admin.' . $k)) ?></label></div>
            <?php endforeach; ?>
          </div>
          <div class="col-md-6"><label class="form-label small" for="af"><?= e(t('op.admin.artwork_specs_fr')) ?></label><input class="form-control" id="af" name="artwork_specs_fr" maxlength="500" value="<?= e((string) $v('artwork_specs_fr')) ?>"></div>
          <div class="col-md-6"><label class="form-label small" for="aa"><?= e(t('op.admin.artwork_specs_ar')) ?></label><input class="form-control" dir="rtl" id="aa" name="artwork_specs_ar" maxlength="500" value="<?= e((string) $v('artwork_specs_ar')) ?>"></div>
        </div>

        <h3 class="h6 fw-bold mt-4"><i class="bi bi-images"></i> <?= e(t('op.admin.images')) ?></h3>
        <div class="d-flex flex-wrap gap-2 mb-2">
          <?php foreach ($p['images'] ?? [] as $img): ?><label class="text-center small"><img class="opa-thumb d-block mb-1" style="width:5rem;height:5rem" src="<?= e(asset($img)) ?>" alt="">
            <input type="checkbox" class="form-check-input" name="remove_images[]" value="<?= e($img) ?>"> <?= e(t('op.remove')) ?></label><?php endforeach; ?>
        </div>
        <input class="form-control" type="file" name="image" accept="image/png,image/jpeg,image/webp" aria-label="<?= e(t('op.admin.add_image')) ?>">
      </div>
      <div class="card-footer"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('op.save')) ?></button></div>
    </form>
  </div>

  <div class="col-xl-5">
    <?php if ($preview): ?>
      <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-eye"></i> <?= e(t('op.admin.price_preview')) ?></div><div class="card-body small">
        <?php if ($preview['quote_only']): ?><span class="badge text-bg-warning"><?= e(t('op.on_quote')) ?></span><?php else: ?>
        <div><?= e(t('op.admin.preview_for', ['q' => $preview['qty'], 'dim' => (int) $p['has_dimensions'] ? $num($preview['width']) . '×' . $num($preview['height']) . ' cm' : '—'])) ?></div>
        <div class="fs-5 fw-bold"><?= e(money($preview['ttc'])) ?> TTC</div><div class="text-body-secondary"><?= e(money($preview['ht'])) ?> HT · <?= e(t('op.admin.source.' . $preview['price_source'])) ?> · <?= e(money($preview['base_unit'])) ?>/<?= $preview['basis'] === 'm2' ? 'm²' : 'u' ?></div><?php endif; ?>
      </div></div>
    <?php endif; ?>

    <div class="card opa-builder"><div class="card-header fw-semibold"><i class="bi bi-ui-checks"></i> <?= e(t('op.admin.configurator')) ?></div><div class="card-body">
      <?php if (!$p): ?><p class="small text-body-secondary mb-0"><?= e(t('op.admin.save_first')) ?></p><?php else: ?>
        <?php foreach ($fields as $f): ?>
          <div class="field">
            <div class="d-flex align-items-center gap-1 mb-1"><strong class="small me-auto"><?= e($f['label_fr']) ?> <span class="badge text-bg-light border"><?= e(t('op.admin.ft.' . $f['field_type'])) ?></span><?= (int) $f['is_required'] ? ' <span class="text-danger">*</span>' : '' ?><?= (int) $f['is_active'] ? '' : ' <span class="badge text-bg-secondary">' . e(t('op.admin.hidden')) . '</span>' ?></strong>
              <?= $mv('field', (int) $f['id'], -1) . $mv('field', (int) $f['id'], 1) ?>
              <button class="btn btn-sm btn-link p-0 px-1" data-bs-toggle="collapse" data-bs-target="#fe<?= (int) $f['id'] ?>" aria-label="<?= e(t('op.admin.edit')) ?>"><i class="bi bi-pencil"></i></button><?= $del('field', (int) $f['id'], (int) $p['id']) ?></div>
            <form class="collapse" id="fe<?= (int) $f['id'] ?>" method="post" action="<?= e(url('portal/products/' . $p['id'] . '/field')) ?>"><?= csrf_field() ?><input type="hidden" name="field_id" value="<?= (int) $f['id'] ?>">
              <?php \App\Core\View::partial('op_field_form', ['f' => $f, 'types' => $fieldTypes]); ?></form>
            <?php if (in_array($f['field_type'], ['select', 'radio', 'checkbox'], true)): ?>
              <ul class="list-unstyled small mb-1">
                <?php foreach ($f['options'] as $o): ?><li class="d-flex align-items-center gap-1 border-top py-1">
                  <span class="me-auto"><?= (int) $o['is_default'] ? '<i class="bi bi-check-circle-fill text-primary"></i> ' : '' ?><?= e($o['label_fr']) ?><?= $o['label_ar'] ? ' <span class="text-body-secondary" dir="rtl">· ' . e($o['label_ar']) . '</span>' : '' ?></span>
                  <span class="text-body-secondary text-nowrap"><?= $o['price_mode'] === 'none' ? '—' : e(($o['price_mode'] === 'percent' ? $num($o['price_value']) . ' %' : money((float) $o['price_value'])) . ' ' . t('op.admin.pmode_short.' . $o['price_mode'])) ?></span>
                  <?= $mv('option', (int) $o['id'], -1) . $mv('option', (int) $o['id'], 1) ?>
                  <button class="btn btn-sm btn-link p-0 px-1" data-bs-toggle="collapse" data-bs-target="#oe<?= (int) $o['id'] ?>" aria-label="<?= e(t('op.admin.edit')) ?>"><i class="bi bi-pencil"></i></button><?= $del('option', (int) $o['id'], (int) $p['id']) ?></li>
                  <li class="collapse" id="oe<?= (int) $o['id'] ?>"><form method="post" action="<?= e(url('portal/products/' . $p['id'] . '/option')) ?>" class="py-1"><?= csrf_field() ?><input type="hidden" name="field_id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="option_id" value="<?= (int) $o['id'] ?>">
                    <?php \App\Core\View::partial('op_option_form', ['o' => $o, 'modes' => $priceModes]); ?></form></li>
                <?php endforeach; ?>
              </ul>
              <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#on<?= (int) $f['id'] ?>"><i class="bi bi-plus"></i> <?= e(t('op.admin.add_option')) ?></button>
              <form class="collapse mt-2" id="on<?= (int) $f['id'] ?>" method="post" action="<?= e(url('portal/products/' . $p['id'] . '/option')) ?>"><?= csrf_field() ?><input type="hidden" name="field_id" value="<?= (int) $f['id'] ?>">
                <?php \App\Core\View::partial('op_option_form', ['o' => ['label_fr' => '', 'label_ar' => '', 'price_mode' => 'none', 'price_value' => 0, 'is_default' => 0, 'is_active' => 1, 'id' => 'n' . $f['id']], 'modes' => $priceModes]); ?></form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <form class="field mt-3 bg-body-tertiary" method="post" action="<?= e(url('portal/products/' . $p['id'] . '/field')) ?>"><?= csrf_field() ?>
          <div class="small fw-semibold mb-2"><i class="bi bi-plus-circle"></i> <?= e(t('op.admin.add_field')) ?></div>
          <?php \App\Core\View::partial('op_field_form', ['f' => ['id' => 'new', 'code' => '', 'label_fr' => '', 'label_ar' => '', 'field_type' => 'select', 'is_required' => 0, 'help_fr' => '', 'help_ar' => '', 'min_value' => null, 'max_value' => null, 'is_active' => 1], 'types' => $fieldTypes]); ?></form>
        <p class="small text-body-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('op.admin.pmode_help')) ?></p>
      <?php endif; ?>
    </div></div>
  </div>
</div>
</div>
