<?php /** Formulaire facture fournisseur. Variables : $inv, $lines, $suppliers */
$isEdit = isset($inv['id']);
$v = static fn(string $k, $d = '') => old($k, $inv[$k] ?? $d);
$fromOrder = $isEdit && $inv['purchase_order_id']; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?></h1><p class="text-body-secondary mb-0"><?= $fromOrder ? 'Facture de la commande ' . e($inv['order_number']) . ' : ajustez les prix ou quantités facturés si besoin.' : 'Montants HT par ligne ; la TVA est calculée par taux.' ?></p></div>
  <a href="<?= e(url($isEdit ? 'purchases/invoices/' . $inv['id'] : 'purchases/invoices')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<form method="post" enctype="multipart/form-data" action="<?= e(url($isEdit ? 'purchases/invoices/' . $inv['id'] : 'purchases/invoices')) ?>"><?= csrf_field() ?>
  <div class="card mb-4"><div class="card-body row g-3">
    <div class="col-md-5"><label class="form-label" for="supplier_id">Fournisseur *</label><select class="form-select" id="supplier_id" name="supplier_id" required <?= $fromOrder ? 'data-locked' : '' ?>><option value="">Choisir…</option>
      <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" data-terms="<?= (int) $s['payment_terms_days'] ?>" <?= (int) $v('supplier_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label" for="supplier_invoice_number">N° facture fournisseur</label><input class="form-control" id="supplier_invoice_number" name="supplier_invoice_number" value="<?= e($v('supplier_invoice_number')) ?>" maxlength="60"></div>
    <div class="col-6 col-md-2"><label class="form-label" for="invoice_date">Date *</label><input type="date" class="form-control" id="invoice_date" name="invoice_date" value="<?= e($v('invoice_date', date('Y-m-d'))) ?>" required></div>
    <div class="col-6 col-md-2"><label class="form-label" for="due_date">Échéance</label><input type="date" class="form-control" id="due_date" name="due_date" value="<?= e($v('due_date')) ?>"><div class="form-text">Vide = délai du fournisseur.</div></div>
    <div class="col-md-6"><label class="form-label" for="attachment">Scan de la facture (PDF, JPG, PNG — 10 Mo)</label><input type="file" class="form-control" id="attachment" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp">
      <?php if ($isEdit && $inv['attachment']): ?><div class="form-text"><a href="<?= e(url('purchases/invoices/' . $inv['id'] . '/attachment', ['inline' => 1])) ?>" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> Justificatif actuel</a> — un nouveau fichier le remplace.</div><?php endif; ?></div>
    <div class="col-md-6"><label class="form-label" for="notes">Notes</label><input class="form-control" id="notes" name="notes" value="<?= e($v('notes')) ?>"></div>
    <?php if (!$isEdit): ?><div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="receive_stock" name="receive_stock" value="1" <?= old('receive_stock') ? 'checked' : '' ?>>
      <label class="form-check-label" for="receive_stock">Achat sans commande : faire entrer les matières / produits en stock à la date de la facture</label></div></div><?php endif; ?>
  </div></div>
  <?= App\Core\View::partial('purchase_lines', ['lines' => $lines]) ?>
  <button class="btn btn-dark"><i class="bi bi-check-lg"></i> Enregistrer la facture</button>
</form>
