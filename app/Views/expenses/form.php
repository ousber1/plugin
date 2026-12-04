<?php /** Formulaire dépense. Variables : $e, $recurring, $cashOpen, $categories, $methods, $suppliers, $machines */
$isEdit = $e !== null;
$r = $recurring;
$v = static fn(string $k, $d = '') => old($k, $e[$k] ?? $d);
$num = static fn($n) => $n === null || $n === '' ? '' : number_fr($n, 2);
$defaults = $r ? ['category_id' => $r['category_id'], 'supplier_id' => $r['supplier_id'], 'amount' => $r['amount'], 'payment_method_id' => $r['payment_method_id'],
    'description' => $r['description'] . ' — ' . format_date($r['next_date']), 'expense_date' => min($r['next_date'], date('Y-m-d'))] : [];
$d = static fn(string $k, $def = '') => $v($k, $defaults[$k] ?? $def); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?></h1><p class="text-body-secondary mb-0">Montant TTC payé ; la TVA récupérable est déduite de la charge dans les rapports.</p></div>
  <a href="<?= e(url('expenses')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<form method="post" enctype="multipart/form-data" action="<?= e(url($isEdit ? 'expenses/' . $e['id'] : 'expenses')) ?>" id="expense-form"><?= csrf_field() ?>
  <?php if ($r): ?><input type="hidden" name="recurring_expense_id" value="<?= (int) $r['id'] ?>"><?php elseif ($isEdit && $e['recurring_expense_id']): ?><input type="hidden" name="recurring_expense_id" value="<?= (int) $e['recurring_expense_id'] ?>"><?php endif; ?>
  <div class="row g-4">
    <div class="col-xl-8"><div class="card"><div class="card-body row g-3">
      <div class="col-md-4"><label class="form-label" for="expense_date">Date *</label><input type="date" class="form-control" id="expense_date" name="expense_date" value="<?= e($d('expense_date', date('Y-m-d'))) ?>" required></div>
      <div class="col-md-8"><label class="form-label" for="category_id">Catégorie *</label><select class="form-select" id="category_id" name="category_id" required><option value="">Choisir…</option>
        <?php foreach ($categories as $c): if (!$c['is_active'] && (int) $d('category_id') !== (int) $c['id']) continue; ?><option value="<?= (int) $c['id'] ?>" <?= (int) $d('category_id') === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label" for="description">Description *</label><input class="form-control" id="description" name="description" value="<?= e($d('description')) ?>" required maxlength="500" placeholder="Ex. Facture électricité novembre"></div>
      <div class="col-12"><div class="btn-group btn-group-sm" role="group" aria-label="Mode de saisie">
        <input type="radio" class="btn-check" name="amount_mode" id="mode_ttc" value="ttc" checked><label class="btn btn-outline-secondary" for="mode_ttc">Saisir le TTC</label>
        <input type="radio" class="btn-check" name="amount_mode" id="mode_ht" value="ht"><label class="btn btn-outline-secondary" for="mode_ht">Saisir le HT + taux</label></div></div>
      <div class="col-md-4"><label class="form-label" for="amount"><span data-mode-label>Montant TTC</span> (DH) *</label><input class="form-control" id="amount" name="amount" inputmode="decimal" value="<?= e($num($d('amount'))) ?>" required></div>
      <div class="col-md-4" data-ttc-only><label class="form-label" for="tax_amount">dont TVA récupérable</label><input class="form-control" id="tax_amount" name="tax_amount" inputmode="decimal" value="<?= e($num($d('tax_amount', 0))) ?>"><div class="form-text">0 si pas de facture avec TVA.</div></div>
      <div class="col-md-4 d-none" data-ht-only><label class="form-label" for="tax_rate">Taux de TVA</label><select class="form-select" id="tax_rate" name="tax_rate"><?php foreach ([20, 14, 10, 7, 0] as $t): ?><option value="<?= $t ?>"><?= $t ?> %</option><?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label" for="payment_method_id">Mode de paiement</label><select class="form-select" id="payment_method_id" name="payment_method_id"><option value="">—</option>
        <?php foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>" data-cash="<?= (int) $m['affects_cash'] ?>" <?= (int) $d('payment_method_id') === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><div class="alert alert-<?= $cashOpen ? 'info' : 'warning' ?> small py-2 mb-0 d-none" data-cash-note><i class="bi bi-cash-stack"></i>
        <?= $cashOpen ? 'Paiement en espèces : le montant sera enregistré comme sortie de la caisse ouverte.' : 'Aucune caisse ouverte : ouvrez la caisse pour un paiement en espèces, ou choisissez un autre mode.' ?></div></div>
      <div class="col-md-6"><label class="form-label" for="reference">Référence (n° facture, chèque…)</label><input class="form-control" id="reference" name="reference" value="<?= e($v('reference')) ?>" maxlength="100"></div>
      <div class="col-md-6"><label class="form-label" for="attachment">Justificatif (PDF, JPG, PNG — 10 Mo)</label><input type="file" class="form-control" id="attachment" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp">
        <?php if ($isEdit && $e['attachment']): ?><div class="form-text"><a href="<?= e(url('expenses/' . $e['id'] . '/attachment', ['inline' => 1])) ?>" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> Justificatif actuel</a> — un nouveau fichier le remplace.</div><?php endif; ?></div>
    </div></div></div>
    <div class="col-xl-4"><div class="card"><div class="card-header fw-semibold">Rattachement (optionnel)</div><div class="card-body row g-3">
      <div class="col-12"><label class="form-label" for="supplier_id">Fournisseur</label><select class="form-select" id="supplier_id" name="supplier_id"><option value="">—</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $d('supplier_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label" for="machine_id">Machine</label><select class="form-select" id="machine_id" name="machine_id"><option value="">—</option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $v('machine_id') === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select><div class="form-text">Pour suivre les dépenses d'entretien par machine.</div></div>
    </div></div></div>
  </div>
  <div class="d-flex flex-wrap gap-2 mt-4">
    <button class="btn btn-dark"><i class="bi bi-check-lg"></i> Enregistrer</button>
    <?php if (!$isEdit): ?><button class="btn btn-outline-dark" name="again" value="1"><i class="bi bi-plus-lg"></i> Enregistrer et saisir une autre</button><?php endif; ?>
  </div>
</form>
<script>
(function () {
  var f = document.getElementById('expense-form');
  function sync() {
    var ht = document.getElementById('mode_ht').checked;
    f.querySelector('[data-mode-label]').textContent = ht ? 'Montant HT' : 'Montant TTC';
    f.querySelector('[data-ttc-only]').classList.toggle('d-none', ht);
    f.querySelector('[data-ht-only]').classList.toggle('d-none', !ht);
    var opt = document.getElementById('payment_method_id').selectedOptions[0];
    f.querySelector('[data-cash-note]').classList.toggle('d-none', !(opt && opt.dataset.cash === '1'));
  }
  f.addEventListener('change', sync); sync();
})();
</script>
