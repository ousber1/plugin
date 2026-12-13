<?php /** Fiche commande de design. Variables : $d, $customer, $revisions, $files, $designers */
use App\Controllers\DesignController as DC;
use App\Controllers\ProductionController as PC;
$closed = in_array($d['status'], ['delivered', 'cancelled'], true);
$manage = can('design.manage');
$over = (int) $d['max_revisions'] > 0 && (int) $d['revisions_count'] >= (int) $d['max_revisions'];
$late = $d['deadline'] && !in_array($d['status'], ['validated', 'delivered', 'cancelled'], true) && $d['deadline'] < date('Y-m-d H:i:s');
$isImg = static fn($m) => in_array($m, ['image/png', 'image/jpeg', 'image/webp'], true);
$steps = ['new', 'in_progress', 'sent_for_validation', 'validated', 'delivered'];
$cur = $d['status'] === 'revision' ? 1 : array_search($d['status'], $steps, true); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($d['number']) ?> <?= DC::badge($d['status']) ?></h1>
    <div class="text-body-secondary"><?= e($d['title']) ?> · <a href="<?= e(url('customers/' . $customer['id'])) ?>"><?= e($customer['company_name'] ?: $customer['name']) ?></a> · <?= e(DC::TYPES[$d['design_type']] ?? '') ?></div></div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($d['production_order_id']): ?><a class="btn btn-outline-secondary" href="<?= e(url('production/' . $d['production_order_id'])) ?>"><i class="bi bi-gear-wide-connected"></i> <?= e($d['po_number']) ?></a><?php endif; ?>
    <?php \App\Core\View::partial('ai_launch', ['source' => 'design', 'id' => (int) $d['id']]); ?>
    <?php if ($manage && !$closed): ?><a class="btn btn-outline-dark" href="<?= e(url('design/' . $d['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> Modifier</a><?php endif; ?>
  </div>
</div>
<?php if ($late): ?><div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle"></i> Échéance dépassée (<?= e(format_date($d['deadline'], true)) ?>).</div><?php endif; ?>
<?php if ($d['status'] === 'revision'): ?><div class="alert alert-warning py-2"><i class="bi bi-arrow-repeat"></i> Le client a demandé une révision : préparez une nouvelle version.</div><?php endif; ?>

<div class="card mb-4"><div class="card-body">
  <ol class="hoc-stepper" aria-label="Avancement">
    <?php foreach ($steps as $i => $s): $state = $d['status'] === 'cancelled' ? '' : ($cur !== false && $i < $cur ? 'done' : ($i === $cur ? 'current' : '')); ?>
      <li class="<?= $state ?>"><span class="hoc-step-btn"><span class="hoc-step-dot"><?= $state === 'done' ? '<i class="bi bi-check"></i>' : $i + 1 ?></span><span class="hoc-step-label"><?= e($s === 'in_progress' && $d['status'] === 'revision' ? 'Révision' : DC::STATUSES[$s][0]) ?></span></span></li>
    <?php endforeach; ?>
  </ol>
  <?php if ($manage && !$closed): ?><div class="d-flex flex-wrap justify-content-center gap-2 mt-3">
    <?php if ($d['status'] === 'new'): ?><form method="post" action="<?= e(url('design/' . $d['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="in_progress"><button class="btn btn-sm btn-primary"><i class="bi bi-play"></i> Démarrer</button></form><?php endif; ?>
    <?php if ($d['status'] === 'validated'): ?><form method="post" action="<?= e(url('design/' . $d['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="delivered"><button class="btn btn-sm btn-success"><i class="bi bi-send-check"></i> Marquer comme livré</button></form><?php endif; ?>
    <form method="post" action="<?= e(url('design/' . $d['id'] . '/status')) ?>" data-confirm="Annuler cette commande de design ?"><?= csrf_field() ?><input type="hidden" name="status" value="cancelled"><button class="btn btn-sm btn-outline-danger">Annuler</button></form>
  </div><?php endif; ?>
</div></div>

<div class="row g-3">
  <div class="col-xl-8">
    <?php if ($manage && !$closed && $d['status'] !== 'validated'): ?>
    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-upload"></i> Envoyer une nouvelle version au client</div><div class="card-body">
      <form method="post" enctype="multipart/form-data" action="<?= e(url('design/' . $d['id'] . '/revisions')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-md-5"><input class="form-control" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.svg,.ai,.eps,.zip" aria-label="Maquette"></div>
        <div class="col-md-5"><input class="form-control" name="designer_comment" placeholder="Commentaire pour le client (modifications apportées…)" maxlength="2000" aria-label="Commentaire"></div>
        <div class="col-md-2 d-grid"><button class="btn btn-dark">Envoyer</button></div>
      </form></div></div>
    <?php endif; ?>
    <?php if ($manage && $d['status'] === 'sent_for_validation'): ?>
    <div class="card mb-3 border-info"><div class="card-header fw-semibold"><i class="bi bi-person-check"></i> Réponse du client</div><div class="card-body">
      <form method="post" action="<?= e(url('design/' . $d['id'] . '/feedback')) ?>"><?= csrf_field() ?>
        <textarea class="form-control mb-2" name="customer_feedback" rows="3" placeholder="Retour du client (obligatoire pour une demande de modification)" aria-label="Retour du client"></textarea>
        <div class="d-flex flex-wrap gap-2">
          <button class="btn btn-success" name="decision" value="validate"><i class="bi bi-check2-circle"></i> Validé par le client</button>
          <button class="btn btn-outline-warning" name="decision" value="revision"><i class="bi bi-arrow-repeat"></i> Modifications demandées</button>
          <span class="small align-self-center <?= $over ? 'text-danger fw-semibold' : 'text-body-secondary' ?>"><?= (int) $d['revisions_count'] ?>/<?= (int) $d['max_revisions'] ?> révision(s) utilisée(s)<?= $over ? ' — forfait atteint' : '' ?></span>
        </div>
      </form></div></div>
    <?php endif; ?>

    <div class="card mb-3"><div class="card-header fw-semibold">Versions et retours</div>
      <?php if (!$revisions): ?><div class="hoc-empty"><i class="bi bi-layers"></i>Aucune version envoyée.</div><?php else: ?>
      <ul class="list-group list-group-flush"><?php foreach ($revisions as $r): ?>
        <li class="list-group-item"><div class="d-flex gap-3">
          <?php if ($r['fid'] && $isImg($r['mime_type'])): ?><a href="<?= e(url('production/files/' . $r['fid'], ['inline' => 1])) ?>" target="_blank" rel="noopener"><img src="<?= e(url('production/files/' . $r['fid'], ['inline' => 1])) ?>" alt="Version <?= (int) $r['revision_number'] ?>" style="width:96px;height:72px;object-fit:cover" class="rounded border" loading="lazy"></a><?php endif; ?>
          <div class="flex-grow-1">
            <div class="d-flex justify-content-between"><strong>Version <?= (int) $r['revision_number'] ?></strong><span class="small text-body-secondary"><?= e(format_date($r['created_at'], true)) ?> · <?= e($r['full_name'] ?? '') ?></span></div>
            <?php if ($r['designer_comment']): ?><div class="small"><?= e($r['designer_comment']) ?></div><?php endif; ?>
            <?php if ($r['fid']): ?><a class="small" href="<?= e(url('production/files/' . $r['fid'])) ?>"><i class="bi bi-download"></i> <?= e($r['original_name']) ?></a><?php endif; ?>
            <?php if ($r['customer_feedback']): ?><div class="small mt-1 p-2 rounded bg-body-tertiary"><i class="bi bi-chat-left-quote"></i> <?= e($r['customer_feedback']) ?></div><?php endif; ?>
          </div></div></li>
      <?php endforeach; ?></ul><?php endif; ?></div>

    <div class="card mb-3"><div class="card-header fw-semibold">Fichiers</div><div class="card-body">
      <?php if ($files): ?><ul class="list-unstyled mb-3"><?php foreach ($files as $f): ?>
        <li class="d-flex justify-content-between align-items-center border-bottom py-1"><span class="small"><i class="bi bi-file-earmark"></i> <a href="<?= e(url('production/files/' . $f['id'])) ?>"><?= e($f['original_name']) ?></a> <span class="text-body-secondary">· <?= e(PC::FILE_TYPES[$f['file_type']] ?? '') ?> · <?= e(number_fr(max(1, $f['file_size'] / 1024), 0)) ?> Ko</span></span>
          <?php if ($manage): ?><form method="post" action="<?= e(url('production/files/' . $f['id'] . '/delete')) ?>" data-confirm="Supprimer ce fichier ?"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" aria-label="Supprimer"><i class="bi bi-trash"></i></button></form><?php endif; ?></li>
      <?php endforeach; ?></ul><?php else: ?><p class="small text-body-secondary">Aucun fichier (brief, logos, photos du client, fichiers finaux…).</p><?php endif; ?>
      <?php if ($manage): ?><form method="post" enctype="multipart/form-data" action="<?= e(url('design/' . $d['id'] . '/files')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-md-6"><input class="form-control form-control-sm" type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.svg,.ai,.eps,.zip" aria-label="Fichier"></div>
        <div class="col-md-4"><select class="form-select form-select-sm" name="file_type" aria-label="Type"><?php foreach (PC::FILE_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $k === 'artwork' ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2 d-grid"><button class="btn btn-sm btn-dark" aria-label="Envoyer"><i class="bi bi-upload"></i></button></div></form><?php endif; ?>
    </div></div>
  </div>
  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-header fw-semibold">Informations</div><div class="card-body">
      <div class="hoc-mini"><span>Designer</span><span><?= e($d['designer'] ?? '—') ?></span></div>
      <div class="hoc-mini"><span>Échéance</span><span class="<?= $late ? 'text-danger fw-semibold' : '' ?>"><?= $d['deadline'] ? e(format_date($d['deadline'], true)) : '—' ?></span></div>
      <div class="hoc-mini"><span>Révisions</span><span class="<?= $over ? 'text-danger fw-semibold' : '' ?>"><?= (int) $d['revisions_count'] ?> / <?= (int) $d['max_revisions'] ?> incluses</span></div>
      <div class="hoc-mini"><span>Tarif HT</span><span><?= e(money($d['fee'])) ?></span></div>
      <?php if ($d['service_name']): ?><div class="hoc-mini"><span>Prestation</span><span><?= e($d['service_name']) ?></span></div><?php endif; ?>
      <?php if ($d['validated_at']): ?><div class="hoc-mini"><span>Validé le</span><span><?= e(format_date($d['validated_at'], true)) ?></span></div><?php endif; ?>
      <?php if ($d['delivered_at']): ?><div class="hoc-mini"><span>Livré le</span><span><?= e(format_date($d['delivered_at'], true)) ?></span></div><?php endif; ?>
      <?php if ($customer['whatsapp'] || $customer['phone']): ?><a class="btn btn-sm btn-outline-success w-100 mt-3" target="_blank" rel="noopener" href="<?= e(whatsapp_link($customer['whatsapp'] ?: $customer['phone'], 'Bonjour, votre maquette ' . $d['number'] . ' est prête pour validation.')) ?>"><i class="bi bi-whatsapp"></i> Prévenir le client</a><?php endif; ?>
    </div></div>
    <?php if ($d['brief']): ?><div class="card mb-3"><div class="card-header fw-semibold">Brief</div><div class="card-body small" style="white-space:pre-line"><?= e($d['brief']) ?></div></div><?php endif; ?>
    <?php if ($manage): ?><div class="text-end"><form method="post" action="<?= e(url('design/' . $d['id'] . '/delete')) ?>" data-confirm="Supprimer cette commande de design ?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Supprimer</button></form></div><?php endif; ?>
  </div>
</div>
