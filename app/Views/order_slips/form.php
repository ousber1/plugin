<?php /** Création d'un bon de retrait. Variables : $src, $defaultDate */
$c = $src['customer'];
$walkIn = (int) $c['is_walk_in'] === 1;
$paid = $src['balance'] <= 0.004; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-bag-check"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Document remis au client quand la commande demande un délai ou qu'un acompte est versé. Les montants viennent du <?= $src['type'] === 'sale' ? 'ticket' : 'de la facture' ?> <strong><?= e($src['number']) ?></strong>.</p></div>
  <a href="<?= e(url($src['type'] === 'sale' ? 'sales/' . $src['id'] : 'invoices/' . $src['id'])) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<form method="post" action="<?= e(url('order-slips')) ?>"><?= csrf_field() ?>
  <input type="hidden" name="<?= $src['type'] === 'sale' ? 'sale_id' : 'invoice_id' ?>" value="<?= (int) $src['id'] ?>">
  <div class="row g-4">
    <div class="col-xl-8">
      <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card card-body h-100"><div class="small text-body-secondary">Prix total TTC</div><div class="fs-3 fw-bold"><?= e(money($src['total'])) ?></div></div></div>
        <div class="col-md-4"><div class="card card-body h-100"><div class="small text-body-secondary">Acompte versé</div><div class="fs-3 fw-bold"><?= e(money($src['paid'])) ?></div>
          <div class="small text-body-secondary"><?= $src['total'] > 0 ? e(number_fr($src['paid'] / $src['total'] * 100, 0)) . ' % du total' : '' ?></div></div></div>
        <div class="col-md-4"><div class="card card-body h-100 <?= $paid ? 'text-bg-success' : 'text-bg-dark' ?>"><div class="small opacity-75"><?= $paid ? 'Payé intégralement' : 'Reste à payer au retrait' ?></div><div class="fs-3 fw-bold"><?= e(money($src['balance'])) ?></div></div></div>
      </div>
      <div class="card"><div class="card-body row g-3">
        <div class="col-md-5"><label class="form-label" for="expected_date">Date de retrait prévue<?= $paid ? ' *' : '' ?></label>
          <input type="date" class="form-control" id="expected_date" name="expected_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e(old('expected_date', $defaultDate)) ?>" <?= $paid ? 'required' : '' ?>>
          <div class="d-flex flex-wrap gap-1 mt-1">
            <?php foreach ([1, 2, 3, 5, 7] as $d): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-days="<?= $d ?>">+<?= $d ?> j</button><?php endforeach; ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-days="">Dès que prêt</button>
          </div></div>
        <div class="col-md-7"><label class="form-label" for="delay_reason">Motif du délai</label><input class="form-control" id="delay_reason" name="delay_reason" maxlength="255" list="reasons" value="<?= e(old('delay_reason')) ?>" placeholder="Ex. impression grand format, séchage, gravure du cachet…">
          <datalist id="reasons"><option value="Travail en cours de réalisation"><option value="Impression grand format"><option value="Gravure / fabrication du cachet"><option value="Validation du BAT par le client"><option value="Matière en commande chez le fournisseur"><option value="Finition (plastification, découpe, montage)"><option value="Séchage"></datalist></div>
        <div class="col-md-6"><label class="form-label" for="contact_name">Nom pour le retrait<?= $walkIn ? ' *' : '' ?></label><input class="form-control" id="contact_name" name="contact_name" maxlength="150" value="<?= e(old('contact_name', $walkIn ? '' : \App\Services\CustomerService::displayName($c))) ?>" <?= $walkIn ? 'required' : '' ?>></div>
        <div class="col-md-6"><label class="form-label" for="contact_phone">Téléphone<?= $walkIn ? ' *' : '' ?></label><input class="form-control" id="contact_phone" name="contact_phone" maxlength="30" inputmode="tel" value="<?= e(old('contact_phone', $walkIn ? '' : (string) ($c['phone'] ?: $c['whatsapp']))) ?>" <?= $walkIn ? 'required' : '' ?>></div>
        <div class="col-12"><label class="form-label" for="description">Travaux commandés (imprimés sur le bon)</label><textarea class="form-control" id="description" name="description" rows="5" maxlength="4000"><?= e(old('description', \App\Services\OrderSlipService::describe($src['lines']))) ?></textarea></div>
        <div class="col-12"><label class="form-label" for="notes">Notes internes (non imprimées)</label><textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"><?= e(old('notes')) ?></textarea></div>
      </div></div>
    </div>
    <div class="col-xl-4">
      <div class="card mb-3"><div class="card-body">
        <div class="small text-body-secondary">Client</div>
        <div class="fw-semibold"><?= $walkIn ? 'Client comptoir' : e(\App\Services\CustomerService::displayName($c)) ?></div>
        <div class="small text-body-secondary"><?= e(($src['type'] === 'sale' ? 'Ticket ' : 'Facture ') . $src['number']) ?> · <?= e(format_date($src['date'])) ?></div>
      </div></div>
      <div class="alert alert-light border small"><i class="bi bi-info-circle"></i> Une <strong>référence BR-</strong> et un <strong>code de retrait</strong> à 6 caractères sont générés automatiquement. Le bon s'imprime en A4 (exemplaire client + exemplaire agence) ou en ticket 80 mm.</div>
      <button class="btn btn-dark btn-lg w-100"><i class="bi bi-printer"></i> Établir et imprimer</button>
    </div>
  </div>
</form>
<script>
  document.querySelectorAll('[data-days]').forEach(function (b) {
    b.addEventListener('click', function () {
      var f = document.getElementById('expected_date');
      if (b.dataset.days === '') { f.value = ''; return; }
      var d = new Date(); d.setDate(d.getDate() + parseInt(b.dataset.days, 10));
      if (d.getDay() === 0) { d.setDate(d.getDate() + 1); } // dimanche → lundi
      f.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    });
  });
</script>
