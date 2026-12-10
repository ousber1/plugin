<?php /** Formulaire commande de cachet. Variables : $s (null = création), $customer */
$S = \App\Services\StampService::class;
$isEdit = $s !== null;
$c = $customer;
// Valeurs par défaut reprises de la fiche client
$defaults = $c ? [
    'legal_name' => \App\Services\CustomerService::displayName($c), 'ice' => $c['ice'], 'rc' => $c['rc'], 'if_number' => $c['if_number'],
    'requester_name' => $c['full_name'], 'requester_cin' => $c['cin'],
    'stamp_type' => $c['company_name'] || $c['rc'] ? 'societe' : 'personnel',
] : [];
$v = static fn(string $k, $d = '') => old($k, $s[$k] ?? ($defaults[$k] ?? $d)); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-patch-check"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Étape 1 : informations du cachet. Étape 2 : justificatifs légaux du client. Étape 3 : validation, puis remise contre CIN.</p></div>
  <a href="<?= e(url($isEdit ? 'stamps/' . $s['id'] : 'stamps')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<?php if (!$c): ?>
  <div class="card"><div class="card-body">
    <label class="form-label fw-semibold" for="stampCustomer">Client *</label>
    <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>" id="stampCustomerBox" style="max-width:32rem">
      <input class="form-control form-control-lg" id="stampCustomer" data-lookup-input placeholder="Rechercher un client (nom, société, téléphone)…" autocomplete="off">
      <input type="hidden" data-lookup-value>
    </div>
    <div class="form-text">Un cachet est toujours rattaché à une fiche client identifiée. <?php if (can('customers.create')): ?><a href="<?= e(url('customers/create')) ?>">Créer un nouveau client</a><?php endif; ?></div>
  </div></div>
  <script>
    document.getElementById('stampCustomerBox').addEventListener('hoc:lookup', function (e) {
      var id = e.detail && (e.detail.id || (e.detail.item && e.detail.item.id));
      if (id) { window.location.href = <?= json_encode(url('stamps/create')) ?> + (<?= json_encode(url('stamps/create')) ?>.indexOf('?') >= 0 ? '&' : '?') + 'customer=' + encodeURIComponent(id); }
    });
  </script>
<?php else: ?>
<form method="post" action="<?= e(url($isEdit ? 'stamps/' . $s['id'] : 'stamps')) ?>"><?= csrf_field() ?>
  <input type="hidden" name="customer_id" value="<?= (int) $c['id'] ?>">
  <div class="row g-4">
    <div class="col-xl-8">
      <div class="card mb-4"><div class="card-header fw-semibold">Cachet</div><div class="card-body row g-3">
        <div class="col-md-8"><label class="form-label" for="stamp_type">Type de cachet *</label><select class="form-select" id="stamp_type" name="stamp_type" required>
          <?php foreach ($S::STAMP_TYPES as $k => [$label, $req]): ?><option value="<?= e($k) ?>" data-req="<?= e(implode(' ou ', array_map([$S, 'docLabel'], $req))) ?>" <?= $v('stamp_type') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
          <div class="form-text" id="stampReq"></div></div>
        <div class="col-md-4"><label class="form-label" for="quantity">Quantité</label><input class="form-control" type="number" min="1" max="999" id="quantity" name="quantity" value="<?= e((string) $v('quantity', 1)) ?>"></div>
        <div class="col-12"><label class="form-label" for="legal_name">Nom / raison sociale sur le cachet *</label><input class="form-control" id="legal_name" name="legal_name" maxlength="190" required value="<?= e($v('legal_name')) ?>"></div>
        <div class="col-12"><label class="form-label" for="stamp_text">Texte du cachet (ligne par ligne)</label><textarea class="form-control font-monospace" id="stamp_text" name="stamp_text" rows="5" maxlength="2000" placeholder="HO CREATIVE SARL&#10;Impression &amp; Publicité&#10;12, Rue …, Casablanca&#10;ICE : 001234567000089 — RC : 123456"><?= e($v('stamp_text')) ?></textarea>
          <div class="form-text">Le texte gravé doit correspondre aux justificatifs (même raison sociale, ICE, RC).</div></div>
      </div></div>
      <div class="card"><div class="card-header fw-semibold">Identité légale</div><div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label" for="ice">ICE</label><input class="form-control" id="ice" name="ice" inputmode="numeric" maxlength="15" value="<?= e($v('ice')) ?>" placeholder="15 chiffres"></div>
        <div class="col-md-6"><label class="form-label" for="rc">RC</label><input class="form-control" id="rc" name="rc" maxlength="30" value="<?= e($v('rc')) ?>"></div>
        <div class="col-md-6"><label class="form-label" for="if_number">Identifiant fiscal</label><input class="form-control" id="if_number" name="if_number" maxlength="20" value="<?= e($v('if_number')) ?>"></div>
        <div class="col-md-6"><label class="form-label" for="ae_number">N° carte d'auto-entrepreneur</label><input class="form-control" id="ae_number" name="ae_number" maxlength="30" value="<?= e($v('ae_number')) ?>"></div>
      </div></div>
    </div>
    <div class="col-xl-4">
      <div class="card mb-4"><div class="card-header fw-semibold">Client</div><div class="card-body">
        <div class="fw-semibold"><?= e(\App\Services\CustomerService::displayName($c)) ?></div>
        <div class="small text-body-secondary"><?= e($c['code']) ?><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?></div>
        <?php if (!$isEdit): ?><a class="small" href="<?= e(url('stamps/create')) ?>">Changer de client</a><?php endif; ?>
      </div></div>
      <div class="card mb-4"><div class="card-header fw-semibold">Personne qui commande</div><div class="card-body row g-3">
        <div class="col-12"><label class="form-label" for="requester_name">Nom complet<?= setting('stamp_require_requester_cin', true) ? ' *' : '' ?></label><input class="form-control" id="requester_name" name="requester_name" maxlength="150" value="<?= e($v('requester_name')) ?>"></div>
        <div class="col-sm-6 col-xl-12"><label class="form-label" for="requester_cin">CIN<?= setting('stamp_require_requester_cin', true) ? ' *' : '' ?></label><input class="form-control text-uppercase" id="requester_cin" name="requester_cin" maxlength="20" value="<?= e($v('requester_cin')) ?>" placeholder="AB123456"></div>
        <div class="col-sm-6 col-xl-12"><label class="form-label" for="requester_quality">Qualité</label><input class="form-control" id="requester_quality" name="requester_quality" maxlength="80" list="qualities" value="<?= e($v('requester_quality')) ?>">
          <datalist id="qualities"><option value="Gérant"><option value="Titulaire"><option value="Associé"><option value="Président"><option value="Mandataire (procuration)"><option value="Employé autorisé"></datalist></div>
        <div class="col-12 small text-body-secondary">Les champs marqués * sont exigés pour valider le cachet.</div>
      </div></div>
      <div class="card mb-4"><div class="card-body"><label class="form-label" for="notes">Notes internes</label><textarea class="form-control" id="notes" name="notes" rows="3" maxlength="2000"><?= e($v('notes')) ?></textarea></div></div>
      <button class="btn btn-dark btn-lg w-100"><i class="bi bi-check-lg"></i> <?= $isEdit ? 'Enregistrer' : 'Enregistrer et ajouter les justificatifs' ?></button>
      <?php if ($isEdit && $s['status'] === 'verified'): ?><div class="small text-warning-emphasis mt-2"><i class="bi bi-info-circle"></i> Modifier le texte ou l'identité annule la validation des justificatifs.</div><?php endif; ?>
    </div>
  </div>
</form>
<script>
  (function () {
    var sel = document.getElementById('stamp_type'), out = document.getElementById('stampReq');
    var f = function () { var r = sel.options[sel.selectedIndex].dataset.req; out.innerHTML = r ? '<i class="bi bi-shield-check"></i> Justificatif obligatoire : <strong>' + r.replace(/[<>&]/g, '') + '</strong>' : 'Aucun justificatif spécifique : la CIN du demandeur suffit.'; };
    sel.addEventListener('change', f); f();
  })();
</script>
<?php endif; ?>
