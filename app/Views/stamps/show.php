<?php
/** Fiche d'un cachet. Variables : $s, $customer, $attached, $available, $ok, $problems, $people, $sale */
$S = \App\Services\StampService::class;
[$statusLabel, $statusColor] = $S::STATUSES[$s['status']];
$type = $S::STAMP_TYPES[$s['stamp_type']] ?? [$s['stamp_type'], [], []];
$open = in_array($s['status'], ['pending_docs', 'verified'], true);
$validTypes = array_unique(array_column(array_filter($attached, static fn($d) => !$S::isExpired($d)), 'doc_type'));
$docUrl = static fn(array $d, bool $inline = false) => url('stamps/' . $s['id'] . '/documents/' . $d['id'], $inline ? ['inline' => 1] : []);
$viewable = static fn(array $d) => in_array($d['mime_type'], ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'], true);
?>
<div class="hoc-page-head">
  <div>
    <h1 class="h3 fw-bold mb-1"><i class="bi bi-patch-check"></i> Cachet <?= e($s['number']) ?> <span class="badge text-bg-<?= e($statusColor) ?> fs-6 align-middle"><?= e($statusLabel) ?></span></h1>
    <div class="text-body-secondary"><?= e($type[0]) ?> · <a href="<?= e(url('customers/' . $customer['id'], ['tab' => 'stamps'])) ?>"><?= e(\App\Services\CustomerService::displayName($customer)) ?></a>
      <?= $sale ? ' · Vente <a href="' . e(url('sales/' . $sale['id'])) . '">' . e($sale['number']) . '</a>' : '' ?></div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-dark" target="_blank" href="<?= e(url('stamps/' . $s['id'] . '/print')) ?>"><i class="bi bi-printer"></i> Fiche à faire signer</a>
    <?php if ($open && can('stamps.manage')): ?><a class="btn btn-outline-secondary" href="<?= e(url('stamps/' . $s['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> Modifier</a><?php endif; ?>
  </div>
</div>

<?php if ($s['status'] === 'cancelled'): ?><div class="alert alert-secondary"><i class="bi bi-x-circle"></i> Annulé : <?= e($s['cancel_reason']) ?></div><?php endif; ?>
<?php if ($s['verification_note']): ?><div class="alert alert-danger"><i class="bi bi-exclamation-diamond"></i> <?= e($s['verification_note']) ?> (validé par <?= e($people['verifier'] ?? '—') ?>)</div><?php endif; ?>

<!-- Étapes -->
<div class="card mb-4"><div class="card-body"><div class="row text-center g-3">
  <?php foreach ([
      ['bi-pencil-square', 'Commande', true, format_date($s['created_at'], true) . ' · ' . ($people['creator'] ?? '')],
      ['bi-shield-check', 'Justificatifs validés', in_array($s['status'], ['verified', 'delivered'], true), $s['verified_at'] ? format_date($s['verified_at'], true) . ' · ' . ($people['verifier'] ?? '') : 'En attente'],
      ['bi-box-arrow-right', 'Remis au client', $s['status'] === 'delivered', $s['delivered_at'] ? format_date($s['delivered_at'], true) . ' · ' . $s['delivered_to'] . ' (CIN ' . $s['delivered_cin'] . ')' : 'En attente'],
  ] as $i => [$icon, $label, $done, $detail]): ?>
    <div class="col-md-4"><div class="fs-3 <?= $done ? 'text-success' : 'text-body-tertiary' ?>"><i class="bi <?= $done ? 'bi-check-circle-fill' : $icon ?>"></i></div>
      <div class="fw-semibold"><?= $i + 1 ?>. <?= e($label) ?></div><div class="small text-body-secondary"><?= e($detail) ?></div></div>
  <?php endforeach; ?>
</div></div></div>

<div class="row g-4">
  <div class="col-xl-7">
    <!-- Justificatifs -->
    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold"><i class="bi bi-shield-check"></i> Justificatifs légaux</span>
        <span class="badge text-bg-<?= $ok ? 'success' : 'danger' ?>"><?= $ok ? 'Dossier complet' : 'Dossier incomplet' ?></span></div>
      <div class="card-body border-bottom">
        <ul class="list-unstyled small mb-0">
          <?php foreach ($type[1] ? [$type[1]] : [] as $req): $has = (bool) array_intersect($req, $validTypes); ?>
            <li><i class="bi <?= $has ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?>"></i> <strong>Obligatoire :</strong> <?= e(implode(' ou ', array_map([$S, 'docLabel'], $req))) ?></li>
          <?php endforeach; ?>
          <?php foreach ($type[2] as $rec): $has = in_array($rec, $validTypes, true); ?>
            <li><i class="bi <?= $has ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-tertiary' ?>"></i> Conseillé : <?= e($S::docLabel($rec)) ?></li>
          <?php endforeach; ?>
          <?php if (setting('stamp_require_requester_cin', true)): $has = trim((string) $s['requester_name']) !== '' && trim((string) $s['requester_cin']) !== ''; ?>
            <li><i class="bi <?= $has ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?>"></i> <strong>Obligatoire :</strong> nom et CIN de la personne qui commande<?= $has ? ' — ' . e($s['requester_name']) . ' (' . e($s['requester_cin']) . ')' : '' ?></li>
          <?php endif; ?>
        </ul>
        <?php if (!$ok && $problems && $open): ?><div class="small text-danger mt-2"><?= e(implode(' · ', $problems)) ?></div><?php endif; ?>
      </div>
      <?php if (!$attached): ?><div class="hoc-empty"><i class="bi bi-file-earmark-lock"></i>Aucun justificatif rattaché à ce cachet.</div><?php else: ?>
      <div class="table-responsive"><table class="table align-middle mb-0"><tbody>
        <?php foreach ($attached as $d): $exp = $S::isExpired($d); ?><tr>
          <td><span class="badge text-bg-dark"><?= e($S::docLabel($d['doc_type'])) ?></span>
            <div class="small"><?= e($d['original_name']) ?><?= $d['doc_number'] ? ' · N° ' . e($d['doc_number']) : '' ?></div>
            <?php if ($d['expires_at']): ?><div class="small <?= $exp ? 'text-danger fw-semibold' : 'text-body-secondary' ?>"><?= $exp ? 'Expiré le ' : 'Valable jusqu\'au ' ?><?= e(format_date($d['expires_at'])) ?></div><?php endif; ?></td>
          <td class="small text-body-secondary">Rattaché le <?= e(format_date($d['attached_at'], true)) ?><br><?= e($d['attached_by_name'] ?? '') ?></td>
          <td class="text-end text-nowrap">
            <?php if ($viewable($d)): ?><a class="btn btn-sm btn-outline-dark" target="_blank" href="<?= e($docUrl($d, true)) ?>" title="Voir"><i class="bi bi-eye"></i></a><?php endif; ?>
            <a class="btn btn-sm btn-outline-dark" href="<?= e($docUrl($d)) ?>" title="Télécharger"><i class="bi bi-download"></i></a>
            <?php if ($s['status'] === 'pending_docs' && can('stamps.manage')): ?><form class="d-inline" method="post" action="<?= e(url('stamps/' . $s['id'] . '/documents/' . $d['id'] . '/detach')) ?>" data-confirm="Retirer ce justificatif du cachet ? Il reste dans le dossier du client."><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="Retirer"><i class="bi bi-x-lg"></i></button></form><?php endif; ?>
          </td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>

      <?php if ($open && can('stamps.manage')): ?>
        <?php if ($available): ?>
          <form method="post" action="<?= e(url('stamps/' . $s['id'] . '/attach')) ?>" class="card-body border-top"><?= csrf_field() ?>
            <div class="small fw-semibold mb-2">Justificatifs déjà dans le dossier du client</div>
            <?php foreach ($available as $d): $exp = $S::isExpired($d); ?>
              <div class="form-check"><input class="form-check-input" type="checkbox" name="files[]" value="<?= (int) $d['id'] ?>" id="af<?= (int) $d['id'] ?>" <?= $exp ? 'disabled' : '' ?>>
                <label class="form-check-label small" for="af<?= (int) $d['id'] ?>"><?= e($S::docLabel($d['doc_type'])) ?><?= $d['doc_number'] ? ' · N° ' . e($d['doc_number']) : '' ?> — <?= e($d['original_name']) ?>
                  <?= $exp ? '<span class="text-danger">(expiré)</span>' : '' ?> <span class="text-body-secondary">· <?= e(format_date($d['created_at'])) ?></span></label></div>
            <?php endforeach; ?>
            <button class="btn btn-sm btn-outline-dark mt-2"><i class="bi bi-paperclip"></i> Rattacher la sélection</button>
          </form>
        <?php endif; ?>
        <form method="post" action="<?= e(url('stamps/' . $s['id'] . '/documents')) ?>" enctype="multipart/form-data" class="card-body border-top row g-2 align-items-end"><?= csrf_field() ?>
          <div class="col-12 small fw-semibold">Ajouter un justificatif (scan PDF ou photo)</div>
          <div class="col-md-6"><label class="form-label small" for="doc_type">Type *</label><select class="form-select" id="doc_type" name="doc_type" required>
            <?php $first = $type[1][0] ?? 'cin'; foreach ($S::DOC_TYPES as $k => $label): ?><option value="<?= e($k) ?>" <?= $k === $first ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label small" for="file">Fichier * (PDF, JPG, PNG, WEBP — 10 Mo)</label><input class="form-control" type="file" id="file" name="file" required accept=".pdf,image/*" capture="environment"></div>
          <div class="col-md-5"><label class="form-label small" for="doc_number">N° du document</label><input class="form-control" id="doc_number" name="doc_number" maxlength="60" placeholder="N° RC, n° de carte, n° CIN…"></div>
          <div class="col-md-4"><label class="form-label small" for="expires_at">Valable jusqu'au</label><input class="form-control" type="date" id="expires_at" name="expires_at"></div>
          <div class="col-md-3"><button class="btn btn-dark w-100"><i class="bi bi-upload"></i> Ajouter</button></div>
          <div class="col-12 form-text">Le document est enregistré dans le dossier du client (réutilisable pour ses prochains cachets) et conservé comme preuve : il ne peut plus être supprimé une fois rattaché.</div>
        </form>
      <?php endif; ?>
    </div>

    <!-- Actions -->
    <?php if ($s['status'] === 'pending_docs' && can('stamps.verify')): ?>
      <div class="card mb-4 border-<?= $ok ? 'success' : 'warning' ?>"><div class="card-body">
        <form method="post" action="<?= e(url('stamps/' . $s['id'] . '/verify')) ?>" class="row g-2 align-items-end"><?= csrf_field() ?>
          <div class="col-12"><div class="fw-semibold">Validation des justificatifs</div>
            <div class="small text-body-secondary">Vérifiez que les originaux correspondent aux copies et que le texte du cachet correspond à l'identité légale.</div></div>
          <?php if (!$ok && can('stamps.override')): ?>
            <div class="col-md-8"><label class="form-label small" for="override_reason">Motif de la dérogation (dossier incomplet) *</label><input class="form-control" id="override_reason" name="override_reason" maxlength="255" required placeholder="Ex. originaux présentés, copie envoyée par e-mail demain"></div>
          <?php endif; ?>
          <div class="col-md-4 ms-auto"><button class="btn btn-<?= $ok ? 'success' : 'outline-danger' ?> w-100" <?= $ok || can('stamps.override') ? '' : 'disabled' ?>><i class="bi bi-shield-check"></i> <?= $ok ? 'Valider les justificatifs' : 'Valider par dérogation' ?></button></div>
          <?php if (!$ok && !can('stamps.override')): ?><div class="col-12 small text-danger">Dossier incomplet : ajoutez les justificatifs obligatoires pour pouvoir valider.</div><?php endif; ?>
        </form>
      </div></div>
    <?php endif; ?>
    <?php if ($open && can('stamps.verify') && ($s['status'] === 'verified' || !setting('stamp_require_docs', true))): ?>
      <div class="card mb-4 border-success"><div class="card-body">
        <form method="post" action="<?= e(url('stamps/' . $s['id'] . '/deliver')) ?>" class="row g-2 align-items-end"><?= csrf_field() ?>
          <div class="col-12"><div class="fw-semibold"><i class="bi bi-box-arrow-right"></i> Remise du cachet</div><div class="small text-body-secondary">Contrôlez la CIN de la personne qui récupère le cachet.</div></div>
          <div class="col-md-5"><label class="form-label small" for="delivered_to">Remis à *</label><input class="form-control" id="delivered_to" name="delivered_to" maxlength="150" required value="<?= e($s['requester_name'] ?? '') ?>"></div>
          <div class="col-md-4"><label class="form-label small" for="delivered_cin">CIN *</label><input class="form-control text-uppercase" id="delivered_cin" name="delivered_cin" maxlength="20" required value="<?= e($s['requester_cin'] ?? '') ?>"></div>
          <div class="col-md-3"><button class="btn btn-success w-100"><i class="bi bi-check2-circle"></i> Remis</button></div>
        </form>
      </div></div>
    <?php endif; ?>
  </div>

  <div class="col-xl-5">
    <div class="card mb-4"><div class="card-header fw-semibold">Cachet</div><div class="card-body">
      <dl class="row small mb-0">
        <dt class="col-5">Nom / raison sociale</dt><dd class="col-7 fw-semibold"><?= e($s['legal_name']) ?></dd>
        <dt class="col-5">Quantité</dt><dd class="col-7"><?= (int) $s['quantity'] ?></dd>
        <?php foreach (['ice' => 'ICE', 'rc' => 'RC', 'if_number' => 'IF', 'ae_number' => 'N° auto-entrepreneur'] as $k => $l): if ($s[$k]): ?>
          <dt class="col-5"><?= e($l) ?></dt><dd class="col-7"><?= e($s[$k]) ?></dd><?php endif; endforeach; ?>
        <dt class="col-5">Commandé par</dt><dd class="col-7"><?= e($s['requester_name'] ?: '—') ?><?= $s['requester_cin'] ? ' · CIN ' . e($s['requester_cin']) : '' ?><?= $s['requester_quality'] ? '<br><span class="text-body-secondary">' . e($s['requester_quality']) . '</span>' : '' ?></dd>
      </dl>
      <?php if ($s['stamp_text']): ?><div class="border rounded p-3 mt-3 text-center font-monospace small" style="white-space:pre-line"><?= e($s['stamp_text']) ?></div>
      <?php else: ?><div class="small text-warning-emphasis mt-3"><i class="bi bi-info-circle"></i> Texte du cachet non renseigné.</div><?php endif; ?>
      <?php if ($s['notes']): ?><div class="small text-body-secondary mt-3" style="white-space:pre-line"><?= e($s['notes']) ?></div><?php endif; ?>
    </div></div>

    <div class="card mb-4"><div class="card-header fw-semibold">BAT / empreinte du cachet</div><div class="card-body">
      <?php if ($s['proof_file']): ?>
        <?php if (preg_match('/\.(png|jpg|webp)$/', $s['proof_file'])): ?><img class="img-fluid border rounded mb-2" alt="Empreinte du cachet" src="<?= e(url('stamps/' . $s['id'] . '/proof', ['inline' => 1])) ?>"><?php endif; ?>
        <a class="btn btn-sm btn-outline-dark" target="_blank" href="<?= e(url('stamps/' . $s['id'] . '/proof', ['inline' => 1])) ?>"><i class="bi bi-eye"></i> Ouvrir</a>
      <?php else: ?><div class="small text-body-secondary mb-2">Ajoutez le BAT validé par le client ou une empreinte du cachet fabriqué : il est imprimé sur la fiche signée.</div><?php endif; ?>
      <?php if ($open && can('stamps.manage')): ?>
        <form method="post" action="<?= e(url('stamps/' . $s['id'] . '/proof')) ?>" enctype="multipart/form-data" class="d-flex gap-2 mt-2"><?= csrf_field() ?>
          <input class="form-control form-control-sm" type="file" name="proof" required accept=".pdf,image/*" aria-label="BAT ou empreinte"><button class="btn btn-sm btn-dark text-nowrap"><i class="bi bi-upload"></i> Envoyer</button></form>
      <?php endif; ?>
    </div></div>

    <?php if ($open && can('stamps.manage')): ?>
      <div class="card"><div class="card-body">
        <form method="post" action="<?= e(url('stamps/' . $s['id'] . '/cancel')) ?>" class="d-flex gap-2" data-confirm="Annuler ce cachet ?"><?= csrf_field() ?>
          <input class="form-control form-control-sm" name="reason" maxlength="255" required placeholder="Motif d'annulation" aria-label="Motif d'annulation">
          <button class="btn btn-sm btn-outline-danger text-nowrap"><i class="bi bi-x-circle"></i> Annuler</button></form>
      </div></div>
    <?php endif; ?>
  </div>
</div>
