<?php /** Formulaire retour fournisseur. Variables : $inv, $lines, $suppliers, $invoices */ ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?></h1><p class="text-body-secondary mb-0">Seules les matières et produits suivis en stock peuvent être retournés. Le retour est validé dans un second temps.</p></div>
  <a href="<?= e(url($inv ? 'purchases/invoices/' . $inv['id'] : 'purchases/returns')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<form method="post" action="<?= e(url('purchases/returns')) ?>"><?= csrf_field() ?>
  <div class="card mb-4"><div class="card-body row g-3">
    <div class="col-md-4"><label class="form-label" for="supplier_id">Fournisseur *</label><select class="form-select" id="supplier_id" name="supplier_id" required><option value="">Choisir…</option>
      <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) old('supplier_id', $inv['supplier_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label" for="purchase_invoice_id">Facture concernée</label><select class="form-select" id="purchase_invoice_id" name="purchase_invoice_id"><option value="">Aucune (avoir au crédit du fournisseur)</option>
      <?php foreach ($invoices as $i): ?><option value="<?= (int) $i['id'] ?>" data-supplier="<?= (int) $i['supplier_id'] ?>" <?= (int) old('purchase_invoice_id', $inv['id'] ?? 0) === (int) $i['id'] ? 'selected' : '' ?>><?= e($i['number'] . ($i['supplier_invoice_number'] ? ' (' . $i['supplier_invoice_number'] . ')' : '') . ' — ' . $i['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label" for="return_date">Date</label><input type="date" class="form-control" id="return_date" name="return_date" value="<?= e(old('return_date', date('Y-m-d'))) ?>" required></div>
    <div class="col-12"><label class="form-label" for="reason">Motif *</label><input class="form-control" id="reason" name="reason" value="<?= e(old('reason')) ?>" required maxlength="255" placeholder="Ex. Rouleau vinyle endommagé à la livraison"></div>
  </div></div>
  <?= App\Core\View::partial('purchase_lines', ['lines' => $lines, 'freeLines' => false]) ?>
  <button class="btn btn-dark"><i class="bi bi-check-lg"></i> Enregistrer le retour (brouillon)</button>
</form>
<script>
(function () {
  var sup = document.getElementById('supplier_id'), inv = document.getElementById('purchase_invoice_id');
  function filter() { Array.prototype.forEach.call(inv.options, function (o) { if (o.value) { o.hidden = sup.value && o.dataset.supplier !== sup.value; } }); if (inv.selectedOptions[0] && inv.selectedOptions[0].hidden) { inv.value = ''; } }
  sup.addEventListener('change', filter); filter();
})();
</script>
