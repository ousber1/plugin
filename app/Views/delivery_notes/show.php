<?php /** Fiche d'un bon de livraison. Variables : $dn, $customer, $items, $refs, $qr, $trackUrl, $emails, $people, $customerEmail */
[$sl, $sc] = status_map('delivery')[$dn['status']];
$walkIn = (int) $customer['is_walk_in'] === 1;
$open = in_array($dn['status'], ['to_prepare', 'ready', 'in_delivery'], true);
$ready = in_array($dn['status'], ['to_prepare', 'ready'], true);
$qty = static fn($v) => number_fr($v, (float) $v == (int) $v ? 0 : 3);
$emailStatus = ['pending' => ['En attente', 'secondary'], 'sent' => ['Envoyé', 'success'], 'failed' => ['Échec', 'danger'], 'skipped' => ['Non envoyé', 'warning']]; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-truck"></i> Bon de livraison <?= e($dn['number']) ?> <span class="badge text-bg-<?= e($sc) ?> align-middle fs-6"><?= e($sl) ?></span></h1>
    <p class="text-body-secondary mb-0"><?= $walkIn ? e($dn['contact_name'] ?: 'Client comptoir') : '<a href="' . e(url('customers/' . $customer['id'])) . '">' . e(\App\Services\CustomerService::displayName($customer)) . '</a>' ?> · livraison du <?= e(format_date($dn['delivery_date'])) ?><?= $refs ? ' · ' . e(implode(' · ', $refs)) : '' ?></p></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-dark" href="<?= e(url('deliveries/' . $dn['id'] . '/print', ['format' => 'a4', 'auto' => 1])) ?>" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Imprimer A4</a>
    <a class="btn btn-outline-dark" href="<?= e(url('deliveries/' . $dn['id'] . '/print', ['format' => 'a5', 'auto' => 1])) ?>" target="_blank" rel="noopener"><i class="bi bi-printer"></i> A5</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('deliveries/' . $dn['id'] . '/print', ['format' => 'a4', 'pdf' => 1, 'download' => 1])) ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
  </div>
</div>
<?php if (\App\Core\Request::get('print')): ?><script>window.addEventListener('load', function () { window.open(<?= json_encode(url('deliveries/' . $dn['id'] . '/print', ['format' => 'a4', 'auto' => 1])) ?>, '_blank'); });</script><?php endif; ?>
<div class="row g-4">
  <div class="col-xl-8">
    <?php if ($open && can('deliveries.manage')): ?>
    <div class="card mb-4 border-dark"><div class="card-body">
      <div class="row g-3">
        <?php if ($ready): ?>
        <form class="col-md-5" method="post" action="<?= e(url('deliveries/' . $dn['id'] . '/ship')) ?>"><?= csrf_field() ?>
          <label class="form-label fw-semibold" for="driver_name">1. Départ en livraison</label>
          <div class="input-group"><input class="form-control" id="driver_name" name="driver_name" maxlength="150" value="<?= e($dn['driver_name'] ?? '') ?>" placeholder="Livreur"><button class="btn btn-primary"><i class="bi bi-truck"></i> Expédier</button></div>
          <div class="form-text">Facultatif. L'ordre de production lié passe en « Livraison ».</div>
        </form>
        <?php endif; ?>
        <form class="col-md-<?= $ready ? '7' : '12' ?>" method="post" action="<?= e(url('deliveries/' . $dn['id'] . '/deliver')) ?>"><?= csrf_field() ?>
          <label class="form-label fw-semibold" for="recipient_name"><?= $ready ? '2. ' : '' ?>Confirmer la livraison</label>
          <div class="input-group"><input class="form-control" id="recipient_name" name="recipient_name" required minlength="2" maxlength="150" placeholder="Nom de la personne qui réceptionne">
            <input type="datetime-local" class="form-control" name="delivered_at" value="<?= e(date('Y-m-d\TH:i')) ?>" max="<?= e(date('Y-m-d\TH:i', time() + 300)) ?>" aria-label="Date de réception" style="max-width:13rem">
            <button class="btn btn-success"><i class="bi bi-check2-circle"></i> Livré</button></div>
          <div class="form-text">Faites signer le bon imprimé. Le client reçoit le bon en PDF par e-mail<?= $customerEmail ? '' : ' (pas d\'adresse e-mail dans sa fiche)' ?>.</div>
        </form>
      </div>
    </div></div>
    <?php endif; ?>
    <div class="card mb-4"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th>#</th><th>Désignation</th><th>Dimensions</th><th class="text-end">Commandé</th><th class="text-end">Livré</th></tr></thead>
      <tbody><?php foreach ($items as $i => $it): ?>
        <tr><td><?= $i + 1 ?></td><td><?= nl2br(e($it['description'])) ?></td><td class="text-nowrap"><?= e($it['dimensions'] ?? '—') ?></td>
          <td class="text-end text-body-secondary"><?= $it['ordered_quantity'] !== null ? e($qty($it['ordered_quantity'])) : '—' ?></td>
          <td class="text-end fw-semibold text-nowrap"><?= e($qty($it['quantity'])) ?> <?= e($it['unit'] ?? '') ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div></div>
    <div class="card"><div class="card-header fw-semibold"><i class="bi bi-envelope"></i> E-mails au client</div>
      <div class="card-body">
        <?php if (can('deliveries.manage') && $dn['status'] !== 'cancelled'): ?>
        <form class="d-flex flex-wrap gap-2 mb-3" method="post" action="<?= e(url('deliveries/' . $dn['id'] . '/email')) ?>"><?= csrf_field() ?>
          <input type="email" class="form-control" name="to" style="max-width:22rem" value="<?= e($customerEmail ?? '') ?>" placeholder="adresse@client.ma" aria-label="Adresse e-mail">
          <button class="btn btn-outline-dark"><i class="bi bi-send"></i> Envoyer le bon (PDF)</button>
        </form>
        <?php endif; ?>
        <?php if (!$emails): ?><div class="text-body-secondary small">Aucun e-mail envoyé pour ce bon.</div><?php else: ?>
        <ul class="list-unstyled small mb-0"><?php foreach ($emails as $m): [$el, $ec] = $emailStatus[$m['status']]; ?>
          <li class="mb-1"><span class="badge text-bg-<?= e($ec) ?>"><?= e($el) ?></span> <?= e($m['subject']) ?> → <?= e($m['to_email']) ?> <span class="text-body-secondary">· <?= e(format_date($m['sent_at'] ?? $m['created_at'], true)) ?></span><?= $m['status'] === 'failed' ? '<div class="text-danger">' . e($m['error']) . '</div>' : '' ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
      </div></div>
  </div>
  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-body text-center">
      <?php if ($qr): ?><img src="<?= e($qr) ?>" alt="QR de suivi" style="width:150px;height:150px"><?php endif; ?>
      <div class="small text-body-secondary mt-1">QR imprimé sur le bon : le client suit sa livraison.</div>
      <div class="input-group input-group-sm mt-2"><input class="form-control" value="<?= e($trackUrl) ?>" readonly aria-label="Lien de suivi" id="trackLink">
        <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('trackLink').value); this.innerHTML='<i class=&quot;bi bi-check2&quot;></i>';" aria-label="Copier"><i class="bi bi-clipboard"></i></button>
        <a class="btn btn-outline-secondary" href="<?= e($trackUrl) ?>" target="_blank" rel="noopener" aria-label="Ouvrir"><i class="bi bi-box-arrow-up-right"></i></a></div>
      <?php $wa = preg_replace('/\D+/', '', (string) ($dn['contact_phone'] ?: ($customer['whatsapp'] ?? ''))); if ($wa !== ''): if (str_starts_with($wa, '0')) { $wa = '212' . substr($wa, 1); } ?>
        <a class="btn btn-sm btn-success w-100 mt-2" target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Bonjour, votre bon de livraison ' . $dn['number'] . ' — suivi : ' . $trackUrl) ?>"><i class="bi bi-whatsapp"></i> Envoyer le suivi par WhatsApp</a><?php endif; ?>
    </div></div>
    <div class="card mb-3"><div class="card-body small">
      <div class="mb-1"><span class="text-body-secondary">Adresse :</span> <?= e($dn['address'] ?: '—') ?></div>
      <div class="mb-1"><span class="text-body-secondary">Destinataire :</span> <?= e($dn['contact_name'] ?: '—') ?> <?= $dn['contact_phone'] ? '· ' . e($dn['contact_phone']) : '' ?></div>
      <div class="mb-1"><span class="text-body-secondary">Livreur :</span> <?= e($dn['driver_name'] ?: '—') ?></div>
      <div class="mb-1"><span class="text-body-secondary">Établi par :</span> <?= e($people['creator'] ?? '—') ?> le <?= e(format_date($dn['created_at'], true)) ?></div>
      <?php if ($dn['shipped_at']): ?><div class="mb-1"><span class="text-body-secondary">Expédié :</span> <?= e(format_date($dn['shipped_at'], true)) ?></div><?php endif; ?>
      <?php if ($dn['status'] === 'delivered'): ?><div class="mb-1 text-success fw-semibold">Reçu par <?= e($dn['recipient_name']) ?> le <?= e(format_date($dn['delivered_at'], true)) ?><?= $people['deliverer'] ? ' (saisi par ' . e($people['deliverer']) . ')' : '' ?></div><?php endif; ?>
      <?php if ($dn['status'] === 'cancelled'): ?><div class="text-danger">Annulé : <?= e($dn['cancel_reason']) ?></div><?php endif; ?>
      <?php if ($dn['notes']): ?><div class="mt-2" style="white-space:pre-line"><?= e($dn['notes']) ?></div><?php endif; ?>
      <?php if ($dn['production_order_id']): ?><div class="mt-2"><a href="<?= e(url('production/' . $dn['production_order_id'])) ?>"><i class="bi bi-gear-wide-connected"></i> Ordre de production lié</a></div><?php endif; ?>
    </div></div>
    <?php if ($dn['status'] !== 'cancelled' && can('deliveries.cancel') && ($dn['status'] !== 'delivered' || \App\Core\Auth::isAdmin())): ?>
    <form method="post" action="<?= e(url('deliveries/' . $dn['id'] . '/cancel')) ?>" class="card card-body" data-confirm="Annuler ce bon de livraison ? Les quantités redeviennent à livrer."><?= csrf_field() ?>
      <label class="form-label small" for="reason">Annuler le bon</label>
      <div class="input-group input-group-sm"><input class="form-control" id="reason" name="reason" required minlength="3" maxlength="255" placeholder="Motif"><button class="btn btn-outline-danger"><i class="bi bi-x-circle"></i> Annuler</button></div>
    </form><?php endif; ?>
  </div>
</div>
