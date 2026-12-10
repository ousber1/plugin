<?php
/** Fiche de commande de cachet à faire signer (impression / PDF). Variables : $s, $customer, $attached, $people, $proof */
$S = \App\Services\StampService::class;
$cell = 'border:0.6px solid #a1a1aa;padding:5px 7px;vertical-align:top';
$lbl = 'width:32%;background:#f4f4f5;font-weight:bold;' . $cell;
?>
<table style="width:100%;margin-bottom:10px"><tr>
  <td style="vertical-align:top"><div class="doc-title">COMMANDE DE CACHET</div>
    <div>N° <strong><?= e($s['number']) ?></strong> du <?= e(format_date($s['created_at'], true)) ?></div>
    <div class="small text-secondary">Statut : <?= e($S::STATUSES[$s['status']][0]) ?></div></td>
  <td style="vertical-align:top;text-align:right"><div class="small text-secondary">Client <?= e($customer['code']) ?></div>
    <div class="fw-bold"><?= e(\App\Services\CustomerService::displayName($customer)) ?></div>
    <div class="small"><?= e(trim(($customer['address'] ?? '') . ' ' . ($customer['city'] ?? ''))) ?></div>
    <div class="small"><?= e($customer['phone'] ?? '') ?></div></td>
</tr></table>

<h2 class="h5">1. Cachet commandé</h2>
<table style="width:100%;border-collapse:collapse;margin-bottom:10px">
  <tr><td style="<?= $lbl ?>">Type</td><td style="<?= $cell ?>"><?= e($S::typeLabel($s['stamp_type'])) ?> — quantité : <?= (int) $s['quantity'] ?></td></tr>
  <tr><td style="<?= $lbl ?>">Nom / raison sociale</td><td style="<?= $cell ?>"><strong><?= e($s['legal_name']) ?></strong></td></tr>
  <tr><td style="<?= $lbl ?>">Identifiants légaux</td><td style="<?= $cell ?>"><?= e(implode(' · ', array_filter([
      $s['ice'] ? 'ICE ' . $s['ice'] : null, $s['rc'] ? 'RC ' . $s['rc'] : null, $s['if_number'] ? 'IF ' . $s['if_number'] : null,
      $s['ae_number'] ? 'Auto-entrepreneur n° ' . $s['ae_number'] : null])) ?: '—') ?></td></tr>
  <tr><td style="<?= $lbl ?>">Texte du cachet</td><td style="<?= $cell ?>;font-family:'DejaVu Sans Mono',monospace;white-space:pre-line"><?= e($s['stamp_text'] ?: '—') ?></td></tr>
  <?php if ($proof): ?><tr><td style="<?= $lbl ?>">BAT / empreinte</td><td style="<?= $cell ?>"><img src="<?= $proof ?>" alt="" style="max-height:120px;max-width:260px"></td></tr><?php endif; ?>
</table>

<h2 class="h5">2. Demandeur</h2>
<table style="width:100%;border-collapse:collapse;margin-bottom:10px">
  <tr><td style="<?= $lbl ?>">Nom et prénom</td><td style="<?= $cell ?>"><?= e($s['requester_name'] ?: '') ?>&nbsp;</td></tr>
  <tr><td style="<?= $lbl ?>">N° CIN</td><td style="<?= $cell ?>"><?= e($s['requester_cin'] ?: '') ?>&nbsp;</td></tr>
  <tr><td style="<?= $lbl ?>">Qualité</td><td style="<?= $cell ?>"><?= e($s['requester_quality'] ?: '') ?>&nbsp;</td></tr>
</table>

<h2 class="h5">3. Justificatifs présentés</h2>
<table style="width:100%;border-collapse:collapse;margin-bottom:10px">
  <tr><th style="<?= $cell ?>;background:#0b0b0c;color:#fff;text-align:left">Document</th><th style="<?= $cell ?>;background:#0b0b0c;color:#fff;text-align:left">N°</th><th style="<?= $cell ?>;background:#0b0b0c;color:#fff;text-align:left">Validité</th><th style="<?= $cell ?>;background:#0b0b0c;color:#fff;text-align:left">Copie enregistrée le</th></tr>
  <?php if (!$attached): ?><tr><td colspan="4" style="<?= $cell ?>;text-align:center" class="text-danger">Aucun justificatif rattaché</td></tr><?php endif; ?>
  <?php foreach ($attached as $d): ?><tr>
    <td style="<?= $cell ?>"><?= e($S::docLabel($d['doc_type'])) ?></td><td style="<?= $cell ?>"><?= e($d['doc_number'] ?: '—') ?></td>
    <td style="<?= $cell ?>"><?= $d['expires_at'] ? e(format_date($d['expires_at'])) . ($S::isExpired($d) ? ' (expiré)' : '') : '—' ?></td><td style="<?= $cell ?>"><?= e(format_date($d['attached_at'], true)) ?></td></tr><?php endforeach; ?>
</table>
<?php if ($s['verified_at']): ?><div class="small">Justificatifs vérifiés le <?= e(format_date($s['verified_at'], true)) ?> par <?= e($people['verifier'] ?? '—') ?><?= $s['verification_note'] ? ' — ' . e($s['verification_note']) : '' ?>.</div><?php endif; ?>

<h2 class="h5">4. Déclaration sur l'honneur</h2>
<div style="border:0.6px solid #a1a1aa;padding:8px;margin-bottom:12px;text-align:justify"><?= nl2br(e((string) setting('stamp_declaration', ''))) ?></div>

<table style="width:100%;border-collapse:collapse;margin-bottom:12px"><tr>
  <td style="<?= $cell ?>;width:50%;height:90px">Signature du demandeur<br><span class="small text-secondary">précédée de la mention « Lu et approuvé »</span><br><br>Fait à <?= e(setting('business_city') ?: '…………') ?>, le ……/……/…………</td>
  <td style="<?= $cell ?>;width:50%;height:90px">Pour <?= e(setting('business_name')) ?><br><span class="small text-secondary">Saisi par <?= e($people['creator'] ?? '—') ?></span></td>
</tr></table>

<h2 class="h5">5. Remise du cachet</h2>
<table style="width:100%;border-collapse:collapse">
  <tr><td style="<?= $lbl ?>">Remis le</td><td style="<?= $cell ?>"><?= $s['delivered_at'] ? e(format_date($s['delivered_at'], true)) : '……/……/………… à ……h……' ?></td></tr>
  <tr><td style="<?= $lbl ?>">Remis à (nom, CIN)</td><td style="<?= $cell ?>"><?= $s['delivered_to'] ? e($s['delivered_to'] . ' — CIN ' . $s['delivered_cin']) : '&nbsp;' ?></td></tr>
  <tr><td style="<?= $lbl ?>;height:60px">Signature de la personne qui récupère le cachet</td><td style="<?= $cell ?>">&nbsp;</td></tr>
</table>
