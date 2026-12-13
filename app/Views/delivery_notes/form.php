<?php /** Générateur de bon de livraison. Variables : $src (document d'origine ou null), $customer, $walkInId, $products */
$c = $customer;
$walkIn = $c && (int) $c['is_walk_in'] === 1;
$oldItems = old('items', null);
$address = trim(implode(', ', array_filter([$c['address'] ?? '', $c['city'] ?? '']))); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-truck"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0"><?= $src ? 'Indiquez les quantités livrées maintenant : le reste pourra être livré avec un autre bon.' : 'Bon saisi à la main, sans document d\'origine.' ?> Le numéro BL- et le QR code de suivi sont générés automatiquement.</p></div>
  <a href="<?= e(url('deliveries')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<?php if (!$c): ?>
  <div class="card card-body">
    <div class="fw-semibold mb-2">1. Client</div>
    <div class="d-flex flex-wrap gap-2 align-items-start">
      <div class="hoc-lookup flex-grow-1" data-lookup="<?= e(url('customers/lookup')) ?>" id="dnCustomerBox" style="max-width:32rem">
        <input class="form-control form-control-lg" data-lookup-input placeholder="Rechercher un client (nom, société, téléphone)…" autocomplete="off" aria-label="Client">
        <input type="hidden" data-lookup-value>
      </div>
      <?php if ($walkInId): ?><a class="btn btn-lg btn-outline-dark" href="<?= e(url('deliveries/create', ['customer' => $walkInId])) ?>"><i class="bi bi-person"></i> Client comptoir</a><?php endif; ?>
    </div>
    <div class="form-text">Pour livrer une facture, un ticket, un bon de commande ou un ordre de production, ouvrez-le et cliquez sur « Bon de livraison » : les lignes et les quantités restantes sont reprises automatiquement.</div>
  </div>
  <script>
    document.getElementById('dnCustomerBox').addEventListener('hoc:lookup', function (e) {
      var id = e.detail && e.detail.item ? e.detail.item.id : (e.detail && e.detail.id);
      if (id) { window.location.href = <?= json_encode(url('deliveries/create')) ?> + (<?= json_encode(url('deliveries/create')) ?>.indexOf('?') >= 0 ? '&' : '?') + 'customer=' + encodeURIComponent(id); }
    });
  </script>
<?php else: ?>
<form method="post" action="<?= e(url('deliveries')) ?>" id="dnForm"><?= csrf_field() ?>
  <?php if ($src): ?><input type="hidden" name="source_type" value="<?= e($src['type']) ?>"><input type="hidden" name="source_id" value="<?= (int) $src['doc']['id'] ?>">
  <?php else: ?><input type="hidden" name="customer_id" value="<?= (int) $c['id'] ?>"><?php endif; ?>
  <div class="row g-4">
    <div class="col-xl-8">
      <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold">Articles livrés</span>
          <?php if ($src): ?><span class="d-flex gap-1"><button type="button" class="btn btn-sm btn-outline-secondary" id="dnAll">Tout le restant</button><button type="button" class="btn btn-sm btn-outline-secondary" id="dnNone">Vider</button></span><?php endif; ?></div>
        <div class="table-responsive"><table class="table align-middle mb-0" id="dnItems">
          <?php if ($src): ?>
          <thead><tr><th>Désignation</th><th class="text-end">Commandé</th><th class="text-end">Déjà livré</th><th style="width:9rem">À livrer</th></tr></thead>
          <tbody>
          <?php foreach ($src['items'] as $i => $it): $val = $oldItems[$i]['quantity'] ?? (float) $it['remaining']; $dec = (float) $it['ordered'] == (int) $it['ordered'] ? 0 : 3; ?>
            <tr class="<?= $it['remaining'] <= 0 ? 'text-body-secondary' : '' ?>">
              <td><?= nl2br(e($it['description'])) ?><?= $it['dimensions'] ? '<div class="small text-body-secondary">' . e($it['dimensions']) . '</div>' : '' ?>
                <input type="hidden" name="items[<?= $i ?>][source_item_id]" value="<?= (int) $it['id'] ?>">
                <input type="hidden" name="items[<?= $i ?>][product_id]" value="<?= (int) $it['product_id'] ?>">
                <input type="hidden" name="items[<?= $i ?>][description]" value="<?= e($it['description']) ?>">
                <input type="hidden" name="items[<?= $i ?>][dimensions]" value="<?= e($it['dimensions'] ?? '') ?>">
                <input type="hidden" name="items[<?= $i ?>][unit]" value="<?= e($it['unit'] ?? '') ?>"></td>
              <td class="text-end text-nowrap"><?= e(number_fr($it['ordered'], $dec)) ?> <?= e($it['unit'] ?? '') ?></td>
              <td class="text-end text-nowrap"><?= (float) $it['delivered'] > 0 ? e(number_fr($it['delivered'], $dec)) : '—' ?></td>
              <td><?php if ($it['remaining'] > 0): ?><input class="form-control form-control-sm text-end" name="items[<?= $i ?>][quantity]" inputmode="decimal" data-max="<?= e((string) $it['remaining']) ?>" value="<?= e((string) $val) ?>" aria-label="Quantité à livrer">
                <div class="small text-body-secondary text-end">reste <?= e(number_fr($it['remaining'], $dec)) ?></div>
                <?php else: ?><span class="badge text-bg-success">Livré</span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <?php else: $rowsData = is_array($oldItems) && $oldItems ? array_values($oldItems) : [['description' => '', 'dimensions' => '', 'unit' => '', 'quantity' => '1']]; ?>
          <thead><tr><th>Désignation *</th><th style="width:9rem">Dimensions</th><th style="width:6rem">Unité</th><th style="width:7rem">Qté *</th><th style="width:3rem"></th></tr></thead>
          <tbody>
          <?php foreach ($rowsData as $i => $it): ?>
            <tr data-row><td><input class="form-control form-control-sm" name="items[<?= $i ?>][description]" list="dnProducts" maxlength="2000" value="<?= e($it['description'] ?? '') ?>" placeholder="Ex. Bâche 3×1 m avec œillets" aria-label="Désignation"></td>
              <td><input class="form-control form-control-sm" name="items[<?= $i ?>][dimensions]" maxlength="60" value="<?= e($it['dimensions'] ?? '') ?>" placeholder="300 × 100 cm" aria-label="Dimensions"></td>
              <td><input class="form-control form-control-sm" name="items[<?= $i ?>][unit]" maxlength="20" value="<?= e($it['unit'] ?? '') ?>" placeholder="pcs" aria-label="Unité"></td>
              <td><input class="form-control form-control-sm text-end" name="items[<?= $i ?>][quantity]" inputmode="decimal" value="<?= e((string) ($it['quantity'] ?? '1')) ?>" aria-label="Quantité"></td>
              <td><button type="button" class="btn btn-sm btn-link text-danger p-0" data-del aria-label="Supprimer la ligne"><i class="bi bi-x-circle"></i></button></td></tr>
          <?php endforeach; ?>
          </tbody>
          <?php endif; ?>
        </table></div>
        <?php if (!$src): ?><div class="card-footer bg-transparent"><button type="button" class="btn btn-sm btn-outline-dark" id="dnAdd"><i class="bi bi-plus-lg"></i> Ajouter une ligne</button></div>
          <datalist id="dnProducts"><?php foreach ($products as $pr): ?><option value="<?= e($pr['name']) ?>"><?php endforeach; ?></datalist><?php endif; ?>
      </div>
      <div class="card"><div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label" for="delivery_date">Date de livraison *</label><input type="date" class="form-control" id="delivery_date" name="delivery_date" required value="<?= e(old('delivery_date', date('Y-m-d'))) ?>"></div>
        <div class="col-md-8"><label class="form-label" for="driver_name">Livreur / transporteur</label><input class="form-control" id="driver_name" name="driver_name" maxlength="150" value="<?= e(old('driver_name')) ?>" list="driver_names" placeholder="Ex. Livreur interne, Amana, CTM…">
          <datalist id="driver_names"><option value="Livreur interne"><option value="Retrait à l'agence"><option value="Amana"><option value="CTM Messagerie"><option value="Coursier"></datalist></div>
        <div class="col-12"><label class="form-label" for="address">Adresse de livraison</label><input class="form-control" id="address" name="address" maxlength="255" value="<?= e(old('address', $walkIn ? '' : $address)) ?>" placeholder="Adresse du client par défaut"></div>
        <div class="col-md-6"><label class="form-label" for="contact_name">Destinataire<?= $walkIn ? ' *' : '' ?></label><input class="form-control" id="contact_name" name="contact_name" maxlength="150" value="<?= e(old('contact_name', $walkIn ? '' : \App\Services\CustomerService::displayName($c))) ?>" <?= $walkIn ? 'required' : '' ?>></div>
        <div class="col-md-6"><label class="form-label" for="contact_phone">Téléphone</label><input class="form-control" id="contact_phone" name="contact_phone" maxlength="30" inputmode="tel" value="<?= e(old('contact_phone', $walkIn ? '' : (string) ($c['phone'] ?? ''))) ?>"></div>
        <div class="col-12"><label class="form-label" for="notes">Observations (imprimées sur le bon)</label><textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"><?= e(old('notes')) ?></textarea></div>
      </div></div>
    </div>
    <div class="col-xl-4">
      <div class="card mb-3"><div class="card-body">
        <div class="small text-body-secondary">Client</div>
        <div class="fw-semibold"><?= $walkIn ? 'Client comptoir' : e(\App\Services\CustomerService::displayName($c)) ?></div>
        <?php if ($src): ?><div class="small mt-2"><i class="bi bi-link-45deg"></i> <?= e($src['label']) ?></div>
        <?php else: ?><a class="small" href="<?= e(url('deliveries/create')) ?>">Changer de client</a><?php endif; ?>
        <?php if (!$walkIn): ?><div class="small mt-2 <?= filter_var((string) ($c['email'] ?? ''), FILTER_VALIDATE_EMAIL) ? 'text-success' : 'text-body-secondary' ?>"><i class="bi bi-envelope"></i>
          <?= filter_var((string) ($c['email'] ?? ''), FILTER_VALIDATE_EMAIL) ? 'Le client sera averti par e-mail à l\'expédition et à la livraison.' : 'Pas d\'e-mail dans la fiche client : aucun avis automatique.' ?></div><?php endif; ?>
      </div></div>
      <button class="btn btn-dark btn-lg w-100"><i class="bi bi-printer"></i> Créer le bon de livraison</button>
    </div>
  </div>
</form>
<script>
  (function () {
    var tb = document.querySelector('#dnItems tbody');
    var all = document.getElementById('dnAll'), none = document.getElementById('dnNone'), add = document.getElementById('dnAdd');
    if (all) { all.addEventListener('click', function () { tb.querySelectorAll('[data-max]').forEach(function (i) { i.value = i.dataset.max; }); }); }
    if (none) { none.addEventListener('click', function () { tb.querySelectorAll('[data-max]').forEach(function (i) { i.value = '0'; }); }); }
    if (add) {
      var n = tb.querySelectorAll('[data-row]').length + 100;
      add.addEventListener('click', function () {
        var tr = tb.querySelector('[data-row]').cloneNode(true), k = n++;
        tr.querySelectorAll('input').forEach(function (i) { i.name = i.name.replace(/items\[\d+\]/, 'items[' + k + ']'); i.value = i.name.indexOf('[quantity]') > 0 ? '1' : ''; });
        tb.appendChild(tr); tr.querySelector('input').focus();
      });
      tb.addEventListener('click', function (e) {
        var b = e.target.closest('[data-del]');
        if (b && tb.querySelectorAll('[data-row]').length > 1) { b.closest('tr').remove(); }
      });
    }
  })();
</script>
<?php endif; ?>
