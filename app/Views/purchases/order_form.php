<?php /** Formulaire commande fournisseur. Variables : $o, $lines, $suppliers */
$isEdit = isset($o['id']);
$v = static fn(string $k, $d = '') => old($k, $o[$k] ?? $d); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?></h1><p class="text-body-secondary mb-0">Coûts HT ; le dernier prix connu du fournisseur est proposé automatiquement.</p></div>
  <a href="<?= e(url($isEdit ? 'purchases/' . $o['id'] : 'purchases')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<form method="post" action="<?= e(url($isEdit ? 'purchases/' . $o['id'] : 'purchases')) ?>"><?= csrf_field() ?>
  <div class="card mb-4"><div class="card-body row g-3">
    <div class="col-md-5"><label class="form-label" for="supplier_id">Fournisseur *</label><select class="form-select" id="supplier_id" name="supplier_id" required><option value="">Choisir…</option>
      <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $v('supplier_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
      <?php if (!$isEdit): ?><div class="form-text"><a href="#" id="restock-link">Pré-remplir avec les matières sous le stock minimum de ce fournisseur</a></div><?php endif; ?></div>
    <div class="col-6 col-md-3"><label class="form-label" for="order_date">Date de commande *</label><input type="date" class="form-control" id="order_date" name="order_date" value="<?= e($v('order_date', date('Y-m-d'))) ?>" required></div>
    <div class="col-6 col-md-4"><label class="form-label" for="expected_date">Livraison prévue</label><input type="date" class="form-control" id="expected_date" name="expected_date" value="<?= e($v('expected_date')) ?>"></div>
    <div class="col-12"><label class="form-label" for="notes">Notes / conditions</label><textarea class="form-control" id="notes" name="notes" rows="2"><?= e($v('notes')) ?></textarea></div>
  </div></div>
  <?= App\Core\View::partial('purchase_lines', ['lines' => $lines]) ?>
  <div class="d-flex flex-wrap gap-2"><button class="btn btn-dark"><i class="bi bi-check-lg"></i> Enregistrer</button>
    <?php if (!$isEdit): ?><button class="btn btn-outline-dark" name="send" value="1"><i class="bi bi-send"></i> Enregistrer comme envoyée</button><?php endif; ?></div>
</form>
<?php if (!$isEdit): ?>
<script>
document.getElementById('restock-link').addEventListener('click', function (e) {
  e.preventDefault();
  var s = document.getElementById('supplier_id').value;
  if (!s) { alert('Choisissez d\'abord le fournisseur.'); return; }
  window.location.href = <?= json_encode(url('purchases/create', ['restock' => 1])) ?> + '&supplier=' + encodeURIComponent(s);
});
</script>
<?php endif; ?>
