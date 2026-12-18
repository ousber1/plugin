<?php
/** Bon rempli : choix du modèle, import d'un devis / bon de commande du POS, saisie, numérotation à l'enregistrement. */
use App\Core\Lang;
use App\Core\View;

$seriesFor = null;
foreach ($series as $s) { if ($tpl && (int) $s['template_id'] === (int) $tpl['id']) { $seriesFor = (int) $s['id']; break; } }
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-pencil-square', 'title' => t('bd.fill'), 'sub' => t('bd.fill_sub'), 'back' => 'bon-designer/fill', 'active' => 'fill']); ?>
<div class="card mb-3"><div class="card-body"><form method="get" action="<?= e(url('bon-designer/fill')) ?>" class="row g-2 align-items-end">
  <?php if (!pretty_urls_active()): ?><input type="hidden" name="route" value="bon-designer/fill"><?php endif; ?>
  <div class="col-md-4"><label class="form-label small mb-0" for="q_tpl"><?= e(t('bd.template')) ?></label><select class="form-select" name="template" id="q_tpl" onchange="this.form.submit()">
    <?php foreach ($templates as $tp): ?><option value="<?= (int) $tp['id'] ?>"<?= $tpl && (int) $tpl['id'] === (int) $tp['id'] ? ' selected' : '' ?>><?= e($tp['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label small mb-0" for="q_src"><?= e(t('bd.import_from')) ?></label><select class="form-select" name="source" id="q_src">
    <option value="">—</option><option value="quotation"<?= ($prefill['source']['type'] ?? '') === 'quotation' ? ' selected' : '' ?>><?= e(t('bd.quotation')) ?></option><option value="sales_order"<?= ($prefill['source']['type'] ?? '') === 'sales_order' ? ' selected' : '' ?>><?= e(t('bd.sales_order')) ?></option></select></div>
  <div class="col-md-3"><label class="form-label small mb-0" for="q_sid"><?= e(t('bd.document')) ?></label><select class="form-select" name="source_id" id="q_sid">
    <option value="">—</option>
    <optgroup label="<?= e(t('bd.quotation')) ?>" data-src="quotation"><?php foreach ($quotations as $q): ?><option value="<?= (int) $q['id'] ?>" data-src="quotation"><?= e($q['number'] . ' — ' . $q['full_name']) ?></option><?php endforeach; ?></optgroup>
    <optgroup label="<?= e(t('bd.sales_order')) ?>" data-src="sales_order"><?php foreach ($orders as $o): ?><option value="<?= (int) $o['id'] ?>" data-src="sales_order"><?= e($o['number'] . ' — ' . $o['full_name']) ?></option><?php endforeach; ?></optgroup></select></div>
  <div class="col-md-2"><button class="btn btn-outline-primary w-100"><i class="bi bi-box-arrow-in-down"></i> <?= e(t('bd.import')) ?></button></div>
</form>
<?php if ($prefill): ?><div class="small text-success mt-2"><i class="bi bi-check2-circle"></i> <?= e(t('bd.imported_from', ['number' => $prefill['source']['number']])) ?></div><?php endif; ?>
</div></div>

<?php if ($tpl): ?>
<form method="post" action="<?= e(url('bon-designer/fill')) ?>" class="card"><?= csrf_field() ?>
  <input type="hidden" name="template_id" value="<?= (int) $tpl['id'] ?>">
  <?php if ($prefill): ?><input type="hidden" name="source_type" value="<?= e($prefill['source']['type']) ?>"><input type="hidden" name="source_id" value="<?= (int) $prefill['source']['id'] ?>"><input type="hidden" name="customer_id" value="<?= (int) $prefill['customer_id'] ?>"><?php endif; ?>
  <div class="card-body">
    <?php View::partial('bd_fill_fields', ['tpl' => $tpl, 'table' => $table, 'data' => $prefill ?? ['fields' => (array) old('fields', []), 'customer' => (array) old('customer', []), 'shipping' => (array) old('shipping', []), 'payment' => (array) old('payment', []), 'items' => array_values((array) old('items', [])), 'discount' => old('discount', ''), 'deposit' => old('deposit', '')] + (old('tax_rate', '') !== '' ? ['tax_rate' => old('tax_rate')] : [])]); ?>
  </div>
  <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
    <label class="small" for="f_series"><?= e(t('bd.series')) ?></label>
    <select class="form-select form-select-sm w-auto" name="series_id" id="f_series"><?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $seriesFor === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-primary ms-auto"><i class="bi bi-check2"></i> <?= e(t('bd.save_number')) ?></button>
  </div>
</form>
<?php endif; ?>
</div>
<script>
(() => { const src = document.getElementById('q_src'), sid = document.getElementById('q_sid'); if (!src) return;
  const f = () => sid.querySelectorAll('optgroup').forEach(g => { g.hidden = src.value !== '' && g.dataset.src !== src.value; });
  src.addEventListener('change', () => { sid.value = ''; f(); }); f(); })();
</script>
