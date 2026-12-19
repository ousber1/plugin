<?php
/** Fiche produit + configurateur avec estimation en direct. */
use App\Services\Portal\Portal;

$name = Portal::localized($p, 'name');
$specs = Portal::localized($p, 'artwork_specs');
$v = $edit ?? [];
$val = static fn($fid) => $v['f'][$fid] ?? $v['f'][(string) $fid] ?? null;
?>
<nav class="small mb-2"><a href="<?= e(url('client')) ?>" class="op-muted text-decoration-none"><?= e(t('op.catalogue')) ?></a> <i class="bi bi-chevron-right op-muted"></i>
  <a href="<?= e(url('client/c/' . $p['category_slug'])) ?>" class="op-muted text-decoration-none"><?= e(Portal::localized(['x_fr' => $p['category_fr'], 'x_ar' => $p['category_ar']], 'x')) ?></a></nav>

<form method="post" action="<?= e(url('client/cart')) ?>" class="op-config" id="op-config" data-estimate="<?= e(url('client/estimate')) ?>" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
  <?php if ($edit): ?><input type="hidden" name="key" value="<?= e($edit['key']) ?>"><?php endif; ?>
  <div>
    <div class="op-card mb-3">
      <div class="row g-3">
        <div class="col-md-5">
          <div class="op-gallery"><div class="op-pimg" id="op-main-img"><?php if ($p['images']): ?><img src="<?= e(asset($p['images'][0])) ?>" alt="<?= e($name) ?>"><?php else: ?><i class="bi bi-image"></i><?php endif; ?></div></div>
          <?php if (count($p['images']) > 1): ?><div class="op-thumbs"><?php foreach ($p['images'] as $i => $img): ?><img src="<?= e(asset($img)) ?>" alt="" class="<?= $i === 0 ? 'on' : '' ?>" data-full="<?= e(asset($img)) ?>"><?php endforeach; ?></div><?php endif; ?>
        </div>
        <div class="col-md-7">
          <div class="d-flex justify-content-between gap-2"><h1 class="h3 fw-bold mb-1"><?= e($name) ?></h1>
            <?php if (!empty($pc)): ?><button form="op-fav" class="btn btn-sm btn-outline-danger align-self-start" aria-pressed="<?= $fav ? 'true' : 'false' ?>"><i class="bi <?= $fav ? 'bi-heart-fill' : 'bi-heart' ?>"></i></button><?php endif; ?></div>
          <p class="op-muted mb-2"><?= e(Portal::localized($p, 'summary')) ?></p>
          <div class="d-flex flex-wrap gap-2 small mb-2">
            <span class="badge text-bg-light border"><i class="bi bi-clock"></i> <?= e(t('op.days', ['n' => (int) $p['production_days']])) ?></span>
            <span class="badge text-bg-light border"><i class="bi bi-stack"></i> <?= e(t('op.min_qty', ['n' => (int) $p['min_qty']])) ?></span>
            <?php if ($from !== null): ?><span class="badge text-bg-light border"><?= e(t('op.from')) ?> <?= e(Portal::money($from)) ?> <?= e(t('op.ttc')) ?></span><?php endif; ?>
          </div>
          <?php if (Portal::localized($p, 'description') !== ''): ?><div class="small" style="white-space:pre-line"><?= e(Portal::localized($p, 'description')) ?></div><?php endif; ?>
        </div>
      </div>
    </div>

    <div class="op-card">
      <h2><i class="bi bi-sliders"></i> <?= e(t('op.configure')) ?></h2>
      <?php if ((int) $p['has_dimensions']): ?>
        <div class="row g-2 op-field">
          <div class="col-6"><label for="w"><?= e(t('op.f.width')) ?> (cm) <span class="req">*</span></label>
            <input class="form-control" id="w" name="width" inputmode="decimal" required value="<?= e((string) ($v['width'] ?? ($p['min_width_cm'] ? max(100, (float) $p['min_width_cm']) : 100))) ?>">
            <small class="op-muted"><?= e(t('op.range', ['min' => (float) $p['min_width_cm'], 'max' => (float) $p['max_width_cm']])) ?></small></div>
          <div class="col-6"><label for="h"><?= e(t('op.f.height')) ?> (cm) <span class="req">*</span></label>
            <input class="form-control" id="h" name="height" inputmode="decimal" required value="<?= e((string) ($v['height'] ?? ($p['min_height_cm'] ? max(50, (float) $p['min_height_cm']) : 100))) ?>">
            <small class="op-muted"><?= e(t('op.range', ['min' => (float) $p['min_height_cm'], 'max' => (float) $p['max_height_cm']])) ?></small></div>
        </div>
      <?php endif; ?>
      <div class="op-field">
        <label for="qty"><?= e(t('op.quantity')) ?> <span class="req">*</span></label>
        <div class="op-qty"><button type="button" data-step="-<?= (int) $p['qty_step'] ?>" aria-label="−">−</button>
          <input class="form-control" id="qty" name="qty" type="number" min="<?= (int) $p['min_qty'] ?>" step="<?= (int) $p['qty_step'] ?>" value="<?= (int) ($v['qty'] ?? $p['min_qty']) ?>" required>
          <button type="button" data-step="<?= (int) $p['qty_step'] ?>" aria-label="+">+</button></div>
      </div>
      <?php foreach ($fields as $f):
        $label = Portal::localized(['x_fr' => $f['label_fr'], 'x_ar' => $f['label_ar']], 'x');
        $help = Portal::localized(['x_fr' => $f['help_fr'], 'x_ar' => $f['help_ar']], 'x');
        $cur = $val($f['id']); ?>
        <div class="op-field">
          <?php if (in_array($f['field_type'], ['radio', 'checkbox', 'select'], true)): ?>
            <span class="lbl"><?= e($label) ?><?= (int) $f['is_required'] ? ' <span class="req">*</span>' : '' ?></span>
            <div class="op-choices" role="<?= $f['field_type'] === 'checkbox' ? 'group' : 'radiogroup' ?>" aria-label="<?= e($label) ?>">
              <?php foreach ($f['options'] as $o):
                $checked = $cur !== null ? in_array((string) $o['id'], array_map('strval', (array) $cur), true) : ($f['field_type'] !== 'checkbox' && (int) $o['is_default'] === 1);
                $hint = match ($o['price_mode']) {
                    'fixed' => '+' . Portal::money((float) $o['price_value']), 'per_unit' => '+' . Portal::money((float) $o['price_value']) . ' / ' . t('op.unit'),
                    'per_m2' => '+' . Portal::money((float) $o['price_value']) . ' / m²', 'percent' => ((float) $o['price_value'] > 0 ? '+' : '') . (float) $o['price_value'] . ' %', default => '' }; ?>
                <label class="op-choice"><input type="<?= $f['field_type'] === 'checkbox' ? 'checkbox' : 'radio' ?>" name="f[<?= (int) $f['id'] ?>]<?= $f['field_type'] === 'checkbox' ? '[]' : '' ?>" value="<?= (int) $o['id'] ?>"<?= $checked ? ' checked' : '' ?>>
                  <span><?= e(Portal::localized(['x_fr' => $o['label_fr'], 'x_ar' => $o['label_ar']], 'x')) ?><?php if ($hint !== '' && $p['pricing_mode'] !== 'quote'): ?><small><?= e($hint) ?></small><?php endif; ?></span></label>
              <?php endforeach; ?>
            </div>
          <?php elseif ($f['field_type'] === 'number'): ?>
            <label for="f<?= (int) $f['id'] ?>"><?= e($label) ?><?= (int) $f['is_required'] ? ' <span class="req">*</span>' : '' ?></label>
            <input class="form-control" style="max-width:11rem" type="number" id="f<?= (int) $f['id'] ?>" name="f[<?= (int) $f['id'] ?>]" value="<?= e((string) ($cur ?? $f['min_value'] ?? '')) ?>"
              <?= $f['min_value'] !== null ? 'min="' . (float) $f['min_value'] . '"' : '' ?> <?= $f['max_value'] !== null ? 'max="' . (float) $f['max_value'] . '"' : '' ?>>
          <?php else: ?>
            <label for="f<?= (int) $f['id'] ?>"><?= e($label) ?><?= (int) $f['is_required'] ? ' <span class="req">*</span>' : '' ?></label>
            <?php if ($f['field_type'] === 'textarea'): ?><textarea class="form-control" rows="2" id="f<?= (int) $f['id'] ?>" name="f[<?= (int) $f['id'] ?>]" maxlength="500"><?= e((string) $cur) ?></textarea>
            <?php else: ?><input class="form-control" id="f<?= (int) $f['id'] ?>" name="f[<?= (int) $f['id'] ?>]" maxlength="500" value="<?= e((string) $cur) ?>"><?php endif; ?>
          <?php endif; ?>
          <?php if ($help !== ''): ?><small class="op-muted"><?= e($help) ?></small><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <div class="op-field mb-0">
        <label for="instr"><?= e(t('op.instructions')) ?></label>
        <textarea class="form-control" id="instr" name="instructions" rows="3" maxlength="2000" placeholder="<?= e(t('op.instructions_ph')) ?>"><?= e((string) ($v['instructions'] ?? '')) ?></textarea>
      </div>
    </div>
    <?php if ($specs !== ''): ?><div class="op-specs mt-3"><strong><i class="bi bi-file-earmark-check"></i> <?= e(t('op.artwork_specs')) ?></strong><div class="mt-1"><?= e($specs) ?></div></div><?php endif; ?>
  </div>

  <aside class="op-summary">
    <div class="op-card">
      <div class="small op-muted"><?= e($p['pricing_mode'] === 'quote' ? t('op.on_quote') : t('op.estimate')) ?></div>
      <div class="op-total" id="op-ttc"><?= $p['pricing_mode'] === 'quote' ? '—' : '…' ?></div>
      <div class="small op-muted" id="op-unit"></div>
      <dl id="op-lines"></dl>
      <div class="op-errors text-danger" id="op-errors" role="alert"></div>
      <button class="btn op-btn-brand w-100 btn-lg mt-2" id="op-add"><i class="bi bi-bag-plus"></i> <?= e($edit ? t('op.update_cart') : ($p['pricing_mode'] === 'quote' ? t('op.request_quote') : t('op.add_cart'))) ?></button>
      <p class="small op-muted mt-2 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('op.estimate_note')) ?></p>
    </div>
  </aside>
</form>
<?php if (!empty($pc)): ?><form id="op-fav" method="post" action="<?= e(url('client/favorite/' . $p['id'])) ?>"><?= csrf_field() ?></form><?php endif; ?>
<script>window.OP_I18N = <?= json_encode(['ht' => t('op.ht'), 'tax' => t('op.tax'), 'ttc' => t('op.ttc'), 'base' => t('op.base_price'), 'area' => t('op.area'),
    'unit' => t('op.per_unit'), 'days' => t('op.days_short'), 'error' => t('op.err.network'), 'quote' => t('op.on_quote')], JSON_UNESCAPED_UNICODE) ?>;</script>
