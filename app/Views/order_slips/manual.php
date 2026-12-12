<?php /** Bon de retrait manuel (sans ticket ni facture). Variables : $customer (null = à choisir), $walkInId, $methods, $defaultDate */
$c = $customer;
$walkIn = $c && (int) $c['is_walk_in'] === 1;
$cashId = 0;
foreach ($methods as $m) { if ((int) $m['affects_cash'] === 1) { $cashId = (int) $m['id']; break; } } ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-bag-plus"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Pour une commande sans ticket ni facture : saisissez le prix total et l'acompte reçu. La référence BR- et le code de retrait sont générés automatiquement.</p></div>
  <a href="<?= e(url('order-slips')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<?php if (!$c): ?>
  <div class="card card-body">
    <div class="fw-semibold mb-2">1. Client</div>
    <div class="d-flex flex-wrap gap-2 align-items-start">
      <div class="hoc-lookup flex-grow-1" data-lookup="<?= e(url('customers/lookup')) ?>" id="slipCustomerBox" style="max-width:32rem">
        <input class="form-control form-control-lg" data-lookup-input placeholder="Rechercher un client (nom, société, téléphone)…" autocomplete="off" aria-label="Client">
        <input type="hidden" data-lookup-value>
      </div>
      <?php if ($walkInId): ?><a class="btn btn-lg btn-outline-dark" href="<?= e(url('order-slips/create', ['manual' => 1, 'customer' => $walkInId])) ?>"><i class="bi bi-person"></i> Client comptoir</a><?php endif; ?>
    </div>
    <?php if (can('customers.create')): ?><div class="form-text"><a href="<?= e(url('customers/create')) ?>">Créer un nouveau client</a></div><?php endif; ?>
  </div>
  <script>
    document.getElementById('slipCustomerBox').addEventListener('hoc:lookup', function (e) {
      var id = e.detail && e.detail.item ? e.detail.item.id : (e.detail && e.detail.id);
      if (id) { window.location.href = <?= json_encode(url('order-slips/create', ['manual' => 1])) ?> + '&customer=' + encodeURIComponent(id); }
    });
  </script>
<?php else: ?>
<form method="post" action="<?= e(url('order-slips')) ?>" id="manualSlip"><?= csrf_field() ?>
  <input type="hidden" name="manual" value="1"><input type="hidden" name="customer_id" value="<?= (int) $c['id'] ?>">
  <div class="row g-4">
    <div class="col-xl-8">
      <div class="card mb-4"><div class="card-body row g-3 align-items-end">
        <div class="col-md-4"><label class="form-label fw-semibold" for="total">Prix total TTC *</label>
          <div class="input-group input-group-lg"><input class="form-control fw-bold" id="total" name="total" inputmode="decimal" required value="<?= e(old('total')) ?>" placeholder="0,00"><span class="input-group-text">DH</span></div></div>
        <div class="col-md-4"><label class="form-label fw-semibold" for="deposit">Acompte reçu</label>
          <div class="input-group input-group-lg"><input class="form-control fw-bold" id="deposit" name="deposit" inputmode="decimal" value="<?= e(old('deposit', '0')) ?>"><span class="input-group-text">DH</span></div>
          <div class="d-flex flex-wrap gap-1 mt-1"><?php foreach ([30, 50, 100] as $pct): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-pct="<?= $pct ?>"><?= $pct ?> %</button><?php endforeach; ?></div></div>
        <div class="col-md-4"><div class="card card-body text-bg-dark py-2" id="balanceBox"><div class="small opacity-75" id="balanceLabel">Reste à payer au retrait</div><div class="fs-3 fw-bold" id="balance">0,00 DH</div></div></div>
        <div class="col-md-6" id="methodRow"><label class="form-label" for="deposit_method_id">Mode de paiement de l'acompte</label>
          <select class="form-select" id="deposit_method_id" name="deposit_method_id">
            <?php foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) old('deposit_method_id', $cashId) === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
          </select><div class="form-text">Les espèces sont enregistrées dans la caisse ouverte.</div></div>
      </div></div>
      <div class="card"><div class="card-body row g-3">
        <div class="col-12"><label class="form-label" for="description">Travaux commandés * (imprimés sur le bon)</label><textarea class="form-control" id="description" name="description" rows="4" maxlength="4000" required placeholder="Ex. 1 × Bâche 3×1 m, œillets tous les 50 cm"><?= e(old('description')) ?></textarea></div>
        <div class="col-md-5"><label class="form-label" for="expected_date">Date de retrait prévue</label>
          <input type="date" class="form-control" id="expected_date" name="expected_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e(old('expected_date', $defaultDate)) ?>">
          <div class="d-flex flex-wrap gap-1 mt-1">
            <?php foreach ([1, 2, 3, 5, 7] as $d): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-days="<?= $d ?>">+<?= $d ?> j</button><?php endforeach; ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-days="">Dès que prêt</button>
          </div></div>
        <div class="col-md-7"><label class="form-label" for="delay_reason">Motif du délai</label><input class="form-control" id="delay_reason" name="delay_reason" maxlength="255" list="reasons" value="<?= e(old('delay_reason')) ?>" placeholder="Ex. impression grand format, séchage, gravure du cachet…">
          <datalist id="reasons"><option value="Travail en cours de réalisation"><option value="Impression grand format"><option value="Gravure / fabrication du cachet"><option value="Validation du BAT par le client"><option value="Matière en commande chez le fournisseur"><option value="Finition (plastification, découpe, montage)"><option value="Séchage"></datalist></div>
        <div class="col-md-6"><label class="form-label" for="contact_name">Nom pour le retrait<?= $walkIn ? ' *' : '' ?></label><input class="form-control" id="contact_name" name="contact_name" maxlength="150" value="<?= e(old('contact_name', $walkIn ? '' : \App\Services\CustomerService::displayName($c))) ?>" <?= $walkIn ? 'required' : '' ?>></div>
        <div class="col-md-6"><label class="form-label" for="contact_phone">Téléphone<?= $walkIn ? ' *' : '' ?></label><input class="form-control" id="contact_phone" name="contact_phone" maxlength="30" inputmode="tel" value="<?= e(old('contact_phone', $walkIn ? '' : (string) ($c['phone'] ?: $c['whatsapp']))) ?>" <?= $walkIn ? 'required' : '' ?>></div>
        <div class="col-12"><label class="form-label" for="notes">Notes internes (non imprimées)</label><textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"><?= e(old('notes')) ?></textarea></div>
      </div></div>
    </div>
    <div class="col-xl-4">
      <div class="card mb-3"><div class="card-body">
        <div class="small text-body-secondary">Client</div>
        <div class="fw-semibold"><?= $walkIn ? 'Client comptoir' : e(\App\Services\CustomerService::displayName($c)) ?></div>
        <a class="small" href="<?= e(url('order-slips/create', ['manual' => 1])) ?>">Changer de client</a>
      </div></div>
      <div class="alert alert-light border small"><i class="bi bi-info-circle"></i> Bon <strong>manuel</strong> : il n'est rattaché à aucun ticket ni facture. L'acompte et le solde sont encaissés sur le bon (le solde au moment du retrait). Pour une vente déjà enregistrée, établissez plutôt le bon depuis le ticket ou la facture.</div>
      <button class="btn btn-dark btn-lg w-100"><i class="bi bi-printer"></i> Établir et imprimer</button>
    </div>
  </div>
</form>
<script>
  (function () {
    var t = document.getElementById('total'), d = document.getElementById('deposit');
    var num = function (el) { var v = parseFloat(String(el.value).replace(/\s/g, '').replace(',', '.')); return isNaN(v) ? 0 : v; };
    var fmt = function (v) { return v.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/ /g, ' ') + ' DH'; };
    var refresh = function () {
      var rest = Math.max(0, num(t) - num(d)), box = document.getElementById('balanceBox');
      document.getElementById('balance').textContent = fmt(rest);
      var paid = num(t) > 0 && rest <= 0.004;
      box.classList.toggle('text-bg-dark', !paid); box.classList.toggle('text-bg-success', paid);
      document.getElementById('balanceLabel').textContent = paid ? 'Payé intégralement' : 'Reste à payer au retrait';
      document.getElementById('methodRow').style.opacity = num(d) > 0 ? 1 : .5;
    };
    t.addEventListener('input', refresh); d.addEventListener('input', refresh);
    document.querySelectorAll('[data-pct]').forEach(function (b) {
      b.addEventListener('click', function () { d.value = (Math.round(num(t) * parseInt(b.dataset.pct, 10)) / 100).toFixed(2).replace('.', ','); refresh(); });
    });
    document.querySelectorAll('[data-days]').forEach(function (b) {
      b.addEventListener('click', function () {
        var f = document.getElementById('expected_date');
        if (b.dataset.days === '') { f.value = ''; return; }
        var x = new Date(); x.setDate(x.getDate() + parseInt(b.dataset.days, 10));
        if (x.getDay() === 0) { x.setDate(x.getDate() + 1); }
        f.value = x.getFullYear() + '-' + String(x.getMonth() + 1).padStart(2, '0') + '-' + String(x.getDate()).padStart(2, '0');
      });
    });
    refresh();
  })();
</script>
<?php endif; ?>
