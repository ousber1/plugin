<?php
/**
 * Saisie des valeurs d'un bon rempli (champs du modèle, blocs client / livraison / paiement, articles).
 * @var array $tpl modèle @var ?array $table propriétés du tableau @var array $data valeurs actuelles
 */
$data = $data ?? [];
$val = static fn(string $k) => $data['fields'][$k] ?? null;
$blocks = [];
$simple = [];
foreach ($tpl['fields'] as $k => $f) {
    if (in_array($f['type'], ['customer', 'shipping', 'payment'], true)) {
        $blocks[] = $f;
    } elseif (!in_array($f['type'], ['signature', 'image', 'qrcode', 'barcode'], true)) {
        $simple[] = $f;
    }
}
$extra = $table ? array_values(array_filter($table['columns'], static fn($c) => $c['type'] === 'text')) : [];
$rows = $data['items'] ?? [];
$nRows = $table ? max(3, min((int) $table['rows'], count($rows) + 2)) : 0;
?>
<?php if ($blocks): ?><div class="row g-3 mb-1">
  <?php foreach ($blocks as $b): ?>
    <div class="col-md-<?= count($blocks) > 2 ? 4 : 6 ?>"><div class="bd-fill-block"><div class="bd-fill-title"><?= e(trim($b['label'], ' :')) ?><?= $b['required'] ? ' *' : '' ?></div>
      <?php foreach ($b['lines'] as $l): ?>
        <div class="mb-2"><label class="form-label small mb-0" for="f_<?= e($b['type'] . '_' . $l['key']) ?>"><?= e(trim($l['label'], ' :')) ?></label>
          <input class="form-control form-control-sm" id="f_<?= e($b['type'] . '_' . $l['key']) ?>" name="<?= e($b['type']) ?>[<?= e($l['key']) ?>]" maxlength="200" dir="auto" value="<?= e((string) ($data[$b['type']][$l['key']] ?? '')) ?>"></div>
      <?php endforeach; ?></div></div>
  <?php endforeach; ?>
</div><?php endif; ?>

<?php if ($simple): ?><div class="row g-3 mb-3">
  <?php foreach ($simple as $f): $k = $f['key']; $v = $val($k) ?? ($f['type'] === 'date' && $f['default'] === 'today' ? date('Y-m-d') : $f['default']); $id = 'ff_' . $k; ?>
    <div class="<?= $f['type'] === 'free_text' ? 'col-12' : 'col-md-4' ?>">
      <?php if ($f['type'] === 'checkbox'): ?>
        <div class="form-check mt-4"><input type="hidden" name="fields[<?= e($k) ?>]" value=""><input class="form-check-input" type="checkbox" id="<?= e($id) ?>" name="fields[<?= e($k) ?>]" value="1"<?= $v ? ' checked' : '' ?>><label class="form-check-label" for="<?= e($id) ?>"><?= e(trim($f['label'], ' :')) ?></label></div>
      <?php else: ?>
        <label class="form-label small mb-0" for="<?= e($id) ?>"><?= e(trim($f['label'], ' :')) ?><?= $f['required'] ? ' *' : '' ?></label>
        <?php if ($f['type'] === 'dropdown'): ?>
          <select class="form-select form-select-sm" id="<?= e($id) ?>" name="fields[<?= e($k) ?>]"<?= $f['required'] ? ' required' : '' ?>><option value="">—</option>
            <?php foreach ($f['options'] as $o): ?><option<?= (string) $v === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
        <?php elseif ($f['type'] === 'free_text'): ?>
          <textarea class="form-control form-control-sm" id="<?= e($id) ?>" name="fields[<?= e($k) ?>]" rows="2" maxlength="2000" dir="auto"<?= $f['required'] ? ' required' : '' ?>><?= e((string) $v) ?></textarea>
        <?php else: ?>
          <input class="form-control form-control-sm" id="<?= e($id) ?>" name="fields[<?= e($k) ?>]" dir="auto" type="<?= $f['type'] === 'date' ? 'date' : ($f['type'] === 'number' ? 'number' : 'text') ?>"<?= $f['type'] === 'number' ? ' step="any"' : ' maxlength="500"' ?> value="<?= e((string) ($f['type'] === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? '' : $v)) ?>"<?= $f['required'] ? ' required' : '' ?>>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div><?php endif; ?>

<?php if ($table): ?>
<div class="table-responsive"><table class="table table-sm align-middle bd-items" data-max="<?= (int) $table['rows'] ?>">
  <thead><tr><th style="width:15%"><?= e(t('bd.col.code')) ?></th><th><?= e(t('bd.col.designation')) ?></th>
    <?php foreach ($extra as $c): ?><th style="width:12%"><?= e($c['label']) ?></th><?php endforeach; ?>
    <th style="width:11%" class="text-end"><?= e(t('bd.col.qty')) ?></th><th style="width:14%" class="text-end"><?= e(t('bd.col.price')) ?></th><th style="width:14%" class="text-end"><?= e(t('bd.col.total')) ?></th><th style="width:2rem"></th></tr></thead>
  <tbody>
  <?php for ($i = 0; $i < $nRows; $i++): $r = $rows[$i] ?? []; ?>
    <tr><td><input class="form-control form-control-sm" name="items[<?= $i ?>][code]" maxlength="40" value="<?= e((string) ($r['code'] ?? '')) ?>"></td>
      <td><input class="form-control form-control-sm" name="items[<?= $i ?>][designation]" maxlength="200" dir="auto" value="<?= e((string) ($r['designation'] ?? '')) ?>"></td>
      <?php foreach ($extra as $c): ?><td><input class="form-control form-control-sm" name="items[<?= $i ?>][<?= e($c['key']) ?>]" maxlength="60" value="<?= e((string) ($r[$c['key']] ?? '')) ?>"></td><?php endforeach; ?>
      <td><input class="form-control form-control-sm text-end" data-qty name="items[<?= $i ?>][qty]" inputmode="decimal" value="<?= e((string) ($r['qty'] ?? '')) ?>"></td>
      <td><input class="form-control form-control-sm text-end" data-price name="items[<?= $i ?>][unit_price]" inputmode="decimal" value="<?= e((string) ($r['unit_price'] ?? '')) ?>"></td>
      <td class="text-end fw-semibold" data-line>—</td><td><button type="button" class="btn btn-sm btn-link text-danger p-0" data-del title="<?= e(t('bd.delete')) ?>"><i class="bi bi-x-lg"></i></button></td></tr>
  <?php endfor; ?>
  </tbody>
</table></div>
<div class="d-flex flex-wrap gap-3 align-items-end justify-content-between">
  <button type="button" class="btn btn-sm btn-outline-secondary" data-add><i class="bi bi-plus-lg"></i> <?= e(t('bd.add_line')) ?> <span class="text-body-secondary">(max <?= (int) $table['rows'] ?>)</span></button>
  <div class="row g-2 bd-fill-totals">
    <?php if ($table['totals']['discount']): ?><div class="col-auto"><label class="form-label small mb-0"><?= e(t('bd.discount')) ?></label><input class="form-control form-control-sm" name="discount" inputmode="decimal" value="<?= e((string) ($data['discount'] ?? '')) ?>"></div><?php endif; ?>
    <?php if ($table['totals']['tax']): ?><div class="col-auto"><label class="form-label small mb-0"><?= e(t('bd.tax_rate')) ?></label><input class="form-control form-control-sm" name="tax_rate" inputmode="decimal" value="<?= e((string) ($data['tax_rate'] ?? $table['totals']['tax_rate'])) ?>"></div><?php endif; ?>
    <?php if ($table['totals']['deposit'] || $table['totals']['balance']): ?><div class="col-auto"><label class="form-label small mb-0"><?= e(t('bd.deposit')) ?></label><input class="form-control form-control-sm" name="deposit" inputmode="decimal" value="<?= e((string) ($data['deposit'] ?? '')) ?>"></div><?php endif; ?>
    <div class="col-auto"><div class="bd-grand"><span><?= e(t('bd.total')) ?></span><b data-grand>0,00</b> <?= e($table['currency']) ?></div></div>
  </div>
</div>
<script>
(() => {
  const tb = document.querySelector('.bd-items'); if (!tb) return;
  const num = (v) => { const n = parseFloat(String(v).replace(/\s/g, '').replace(',', '.')); return isFinite(n) ? n : 0; };
  const fmt = (n) => n.toLocaleString('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  const form = tb.closest('form'); const auto = <?= $table['auto_calc'] ? 'true' : 'false' ?>;
  const calc = () => { let sub = 0; tb.querySelectorAll('tbody tr').forEach(tr => { const q = num(tr.querySelector('[data-qty]').value), p = num(tr.querySelector('[data-price]').value);
      const l = q * p; sub += l; tr.querySelector('[data-line]').textContent = auto && (q || p) ? fmt(l) : '—'; });
    const disc = num(form.discount?.value || 0); const rate = form.tax_rate ? num(form.tax_rate.value) : 0; const ht = Math.max(0, sub - disc);
    form.querySelector('[data-grand]').textContent = fmt(ht + (form.tax_rate ? ht * rate / 100 : 0)); };
  const renumber = () => tb.querySelectorAll('tbody tr').forEach((tr, i) => tr.querySelectorAll('input').forEach(inp => { inp.name = inp.name.replace(/items\[\d+\]/, 'items[' + i + ']'); }));
  form.addEventListener('input', calc);
  form.querySelector('[data-add]')?.addEventListener('click', () => { const rows = tb.querySelectorAll('tbody tr'); if (rows.length >= +tb.dataset.max) return;
    const c = rows[rows.length - 1].cloneNode(true); c.querySelectorAll('input').forEach(i => i.value = ''); tb.tBodies[0].appendChild(c); renumber(); calc(); });
  tb.addEventListener('click', (ev) => { const b = ev.target.closest('[data-del]'); if (!b) return; const rows = tb.querySelectorAll('tbody tr');
    const tr = b.closest('tr'); if (rows.length > 1) tr.remove(); else tr.querySelectorAll('input').forEach(i => i.value = ''); renumber(); calc(); });
  calc();
})();
</script>
<?php endif; ?>
