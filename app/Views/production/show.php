<?php /** Fiche ordre de production. Variables : $o, $customer, $items, $history, $files, $consumptions, $usage, $designs, $links, $revenue, $materials, $machines, $users */
use App\Services\ProductionService;
use App\Controllers\ProductionController;
$map = status_map('production');
$pri = ProductionService::PRIORITIES;
$flow = ProductionService::FLOW;
$idx = array_search($o['status'], $flow, true);
$nextStatus = $idx !== false && $idx < count($flow) - 1 ? $flow[$idx + 1] : null;
$closed = in_array($o['status'], ['completed', 'cancelled'], true);
$late = !$closed && $o['deadline'] && $o['deadline'] < date('Y-m-d H:i:s');
$canStatus = can('production.status');
$canEdit = can('production.edit');
$matCost = array_sum(array_column($consumptions, 'total_cost'));
$machCost = array_sum(array_column($usage, 'cost'));
$hours = array_sum(array_column($usage, 'hours'));
$isImg = static fn($f) => in_array($f['mime_type'], ['image/png', 'image/jpeg', 'image/webp'], true);
$docLinks = ['quotation' => ['Devis', 'quotations/'], 'sales_order' => ['Bon de commande', 'sales-orders/'], 'invoice' => ['Facture', 'invoices/'], 'sale' => ['Vente', 'sales/']]; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($o['number']) ?> <?= status_badge('production', $o['status']) ?>
      <span class="badge text-bg-<?= e($pri[$o['priority']][1]) ?><?= $o['priority'] === 'high' ? ' text-dark' : '' ?> fs-6"><?= e($pri[$o['priority']][0]) ?></span></h1>
    <div class="text-body-secondary"><?= e($o['title']) ?> · <a href="<?= e(url('customers/' . $customer['id'])) ?>"><?= e($customer['company_name'] ?: $customer['name']) ?></a></div></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-dark" href="<?= e(url('production/' . $o['id'] . '/sheet', ['auto' => 1])) ?>" target="_blank" rel="noopener"><i class="bi bi-qr-code"></i> Fiche de suivi A5</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('production/' . $o['id'] . '/print')) ?>" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Bon de fabrication</a>
    <?php if (can('deliveries.manage') && $o['status'] !== 'cancelled'): ?><a class="btn btn-outline-dark" href="<?= e(url('deliveries/create', ['from' => 'production', 'id' => $o['id']])) ?>"><i class="bi bi-truck"></i> Bon de livraison</a><?php endif; ?>
    <?php if ($canEdit && !$closed): ?><a class="btn btn-outline-dark" href="<?= e(url('production/' . $o['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> Modifier</a><?php endif; ?>
    <?php \App\Core\View::partial('preflight_launch', ['source' => 'production', 'id' => (int) $o['id'], 'files' => $files]); \App\Core\View::partial('imposition_launch', ['source' => 'production', 'id' => (int) $o['id'], 'items' => $items]); \App\Core\View::partial('ai_launch', ['source' => 'production', 'id' => (int) $o['id']]); \App\Core\View::partial('proofs_launch', ['source' => 'production', 'id' => (int) $o['id']]); ?>
    <?php if (can('nesting.view')): $nest = \App\Services\NestingService::linked('production_order_id', (int) $o['id']); ?>
    <div class="dropdown"><button class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-grid-1x2"></i> Auto nesting<?= $nest ? ' <span class="badge text-bg-secondary">' . count($nest) . '</span>' : '' ?></button>
      <ul class="dropdown-menu dropdown-menu-end">
        <?php if (can('nesting.manage')): foreach (['dtf' => ['DTF (rouleau 30 cm)', 'bi-printer'], 'sticker' => ['Sticker / vinyle', 'bi-scissors']] as $nk => [$nl, $ni]): ?>
          <li><form method="post" action="<?= e(url('nesting/from-production/' . $o['id'], ['type' => $nk])) ?>"><?= csrf_field() ?><button class="dropdown-item"><i class="bi <?= $ni ?>"></i> Nouveau projet <?= e($nl) ?></button></form></li>
        <?php endforeach; endif; ?>
        <?php if ($nest): ?><li><hr class="dropdown-divider"></li><li><h6 class="dropdown-header">Projets liés</h6></li>
          <?php foreach ($nest as $np): ?><li><a class="dropdown-item" href="<?= e(url('nesting/' . $np['id'])) ?>"><?= e($np['number']) ?> — <?= e($np['name']) ?> <span class="text-body-secondary small"><?= e(\App\Services\NestingService::STATUSES[$np['status']][0]) ?></span></a></li><?php endforeach; ?>
        <?php endif; ?>
      </ul></div>
    <?php endif; ?>
    <?php if (can('design.manage') && !$closed): ?><a class="btn btn-outline-dark" href="<?= e(url('design/create', ['production' => $o['id']])) ?>"><i class="bi bi-palette"></i> Commande de design</a><?php endif; ?>
  </div>
</div>
<?php if ($late): ?><div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle"></i> Échéance dépassée depuis le <?= e(format_date($o['deadline'], true)) ?>.</div><?php endif; ?>

<div class="card mb-4"><div class="card-body">
  <ol class="hoc-stepper" aria-label="Avancement">
    <?php foreach ($flow as $i => $s): $state = $o['status'] === 'cancelled' ? '' : ($idx !== false && $i < $idx ? 'done' : ($i === $idx ? 'current' : '')); ?>
      <li class="<?= $state ?>"<?= $state === 'current' ? ' aria-current="step"' : '' ?>>
        <?php if ($canStatus && $o['status'] !== $s && !$closed): ?>
          <form method="post" action="<?= e(url('production/' . $o['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="<?= $s ?>"><button class="hoc-step-btn" title="Passer à « <?= e($map[$s][0]) ?> »"><span class="hoc-step-dot"><?= $state === 'done' ? '<i class="bi bi-check"></i>' : $i + 1 ?></span><span class="hoc-step-label"><?= e($map[$s][0]) ?></span></button></form>
        <?php else: ?><span class="hoc-step-btn"><span class="hoc-step-dot"><?= $state === 'done' ? '<i class="bi bi-check"></i>' : $i + 1 ?></span><span class="hoc-step-label"><?= e($map[$s][0]) ?></span></span><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
  <?php if ($canStatus): ?>
  <div class="d-flex flex-wrap gap-2 justify-content-center mt-3">
    <?php if ($nextStatus && !$closed): ?>
      <form method="post" action="<?= e(url('production/' . $o['id'] . '/status')) ?>" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="status" value="<?= $nextStatus ?>">
        <input class="form-control form-control-sm" name="note" placeholder="Note (optionnel)" maxlength="500" aria-label="Note">
        <button class="btn btn-sm btn-success text-nowrap"><i class="bi bi-arrow-right-circle"></i> <?= e($map[$nextStatus][0]) ?></button></form>
    <?php endif; ?>
    <?php if (!$closed): ?>
      <form method="post" action="<?= e(url('production/' . $o['id'] . '/cancel')) ?>" data-confirm="Annuler cet ordre de production ?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle"></i> Annuler l'ordre</button></form>
    <?php elseif ($canEdit): ?>
      <form method="post" action="<?= e(url('production/' . $o['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="production"><input type="hidden" name="note" value="Réouverture"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i> Rouvrir</button></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div></div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-header fw-semibold d-flex justify-content-between">Lignes à produire <span class="small text-body-secondary" id="itemsProgress"><?= count(array_filter($items, static fn($i) => $i['is_done'])) ?>/<?= count($items) ?> terminée(s)</span></div>
      <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th style="width:40px"></th><th>Travail</th><th>Dimensions</th><th class="text-end">Qté</th><th>Matière / machine</th><th>Finition</th></tr></thead><tbody>
      <?php foreach ($items as $it): ?>
        <tr class="<?= $it['is_done'] ? 'text-body-secondary' : '' ?>">
          <td><input class="form-check-input" type="checkbox" <?= $it['is_done'] ? 'checked' : '' ?> <?= $canStatus && !$closed ? '' : 'disabled' ?> data-toggle-item="<?= e(url('production/' . $o['id'] . '/items/' . $it['id'] . '/toggle')) ?>" aria-label="Ligne terminée"></td>
          <td><?= nl2br(e($it['description'])) ?><?= $it['notes'] ? '<div class="small text-body-secondary">' . e($it['notes']) . '</div>' : '' ?></td>
          <td class="small text-nowrap"><?= $it['width'] && $it['height'] ? e(number_fr($it['width'], 1) . ' × ' . number_fr($it['height'], 1) . ' ' . ($it['dimension_unit'] ?: 'cm')) . '<div class="text-body-secondary">' . e(number_fr($it['width'] * $it['height'] / 10000 * $it['quantity'], 2)) . ' m² au total</div>' : '—' ?></td>
          <td class="text-end"><?= e(number_fr($it['quantity'], (float) $it['quantity'] == (int) $it['quantity'] ? 0 : 2)) ?> <?= e($it['unit_symbol'] ?? '') ?></td>
          <td class="small"><?= e($it['material_name'] ?? '—') ?><div class="text-body-secondary"><?= e($it['machine_name'] ?? '') ?></div></td>
          <td class="small"><?= e($it['finishing'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?></tbody></table></div></div>

    <?php if ($o['instructions'] || $o['notes']): ?><div class="card mb-3"><div class="card-body">
      <?php if ($o['instructions']): ?><div class="small text-body-secondary fw-semibold text-uppercase mb-1">Instructions</div><div class="mb-2" style="white-space:pre-line"><?= e($o['instructions']) ?></div><?php endif; ?>
      <?php if ($o['notes']): ?><div class="small text-body-secondary fw-semibold text-uppercase mb-1">Notes</div><div style="white-space:pre-line"><?= e($o['notes']) ?></div><?php endif; ?>
    </div></div><?php endif; ?>

    <div class="card mb-3"><div class="card-header fw-semibold">Fichiers (maquettes, aperçus, BAT)</div><div class="card-body">
      <?php if (!$files): ?><p class="text-body-secondary small">Aucun fichier. Formats acceptés : PDF, JPG, PNG, WEBP, SVG, AI, EPS, ZIP.</p><?php else: ?>
      <div class="row g-2 mb-3"><?php foreach ($files as $f): $u = url('production/files/' . $f['id']); ?>
        <div class="col-6 col-md-4 col-xl-3"><div class="border rounded p-2 h-100 d-flex flex-column">
          <?php if ($isImg($f)): ?><a href="<?= e(url('production/files/' . $f['id'], ['inline' => 1])) ?>" target="_blank" rel="noopener"><img src="<?= e(url('production/files/' . $f['id'], ['inline' => 1])) ?>" alt="<?= e($f['original_name']) ?>" class="img-fluid rounded mb-1" style="max-height:120px;object-fit:contain;width:100%" loading="lazy"></a>
          <?php else: ?><div class="text-center fs-1 text-body-secondary"><i class="bi bi-file-earmark-<?= $f['mime_type'] === 'application/pdf' ? 'pdf' : 'richtext' ?>"></i></div><?php endif; ?>
          <div class="small text-truncate fw-medium" title="<?= e($f['original_name']) ?>"><?= e($f['original_name']) ?></div>
          <div class="small text-body-secondary"><?= e(ProductionController::FILE_TYPES[$f['file_type']] ?? $f['file_type']) ?> · <?= e(number_fr(max(1, $f['file_size'] / 1024), 0)) ?> Ko<?= $f['design_order_id'] ? ' · design' : '' ?></div>
          <div class="mt-auto pt-1 d-flex gap-1">
            <?php if ($f['mime_type'] === 'application/pdf'): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('production/files/' . $f['id'], ['inline' => 1])) ?>" target="_blank" rel="noopener" aria-label="Aperçu"><i class="bi bi-eye"></i></a><?php endif; ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e($u) ?>" aria-label="Télécharger"><i class="bi bi-download"></i></a>
            <?php if ($canEdit && $f['production_order_id']): ?><form method="post" action="<?= e(url('production/files/' . $f['id'] . '/delete')) ?>" data-confirm="Supprimer ce fichier ?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" aria-label="Supprimer"><i class="bi bi-trash"></i></button></form><?php endif; ?>
          </div></div></div>
      <?php endforeach; ?></div><?php endif; ?>
      <?php if ($canStatus || $canEdit): ?>
      <form method="post" enctype="multipart/form-data" action="<?= e(url('production/' . $o['id'] . '/files')) ?>" class="row g-2 align-items-end"><?= csrf_field() ?>
        <div class="col-md-5"><input class="form-control form-control-sm" type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.svg,.ai,.eps,.zip" aria-label="Fichier"></div>
        <div class="col-md-3"><select class="form-select form-select-sm" name="file_type" aria-label="Type de fichier"><?php foreach (ProductionController::FILE_TYPES as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><input class="form-control form-control-sm" name="description" placeholder="Description" maxlength="255" aria-label="Description"></div>
        <div class="col-md-1 d-grid"><button class="btn btn-sm btn-dark" aria-label="Envoyer"><i class="bi bi-upload"></i></button></div>
      </form><?php endif; ?>
    </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">Consommations de matières
      <?php if ($canStatus && !$o['materials_deducted_at']): ?><form method="post" action="<?= e(url('production/' . $o['id'] . '/deduct')) ?>" data-confirm="Déduire du stock les matières prévues par la nomenclature des produits (ou la matière de chaque ligne) ?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-dark"><i class="bi bi-diagram-3"></i> Déduire la nomenclature</button></form>
      <?php elseif ($o['materials_deducted_at']): ?><span class="small text-body-secondary">Nomenclature déduite le <?= e(format_date($o['materials_deducted_at'], true)) ?></span><?php endif; ?></div>
      <?php if ($consumptions): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Matière</th><th class="text-end">Quantité</th><th class="text-end">Coût</th><th>Machine</th><th>Par</th><th></th></tr></thead><tbody>
      <?php foreach ($consumptions as $c): ?><tr><td class="small text-nowrap"><?= e(format_date($c['created_at'], true)) ?></td><td class="small"><?= e($c['material_name']) ?><?= $c['notes'] ? '<div class="text-body-secondary">' . e($c['notes']) . '</div>' : '' ?></td>
        <td class="text-end small"><?= e(number_fr($c['quantity'], 3) . ' ' . $c['symbol']) ?></td><td class="text-end small"><?= e(money($c['total_cost'])) ?></td><td class="small"><?= e($c['machine_name'] ?? '—') ?></td><td class="small"><?= e($c['full_name'] ?? '—') ?></td>
        <td><?php if ($canEdit): ?><form method="post" action="<?= e(url('production/' . $o['id'] . '/consumptions/' . $c['id'] . '/delete')) ?>" data-confirm="Annuler cette consommation et remettre la matière en stock ?"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" aria-label="Annuler"><i class="bi bi-x-circle"></i></button></form><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
      <?php if ($canStatus): ?><div class="card-body border-top">
        <form method="post" action="<?= e(url('production/' . $o['id'] . '/consume')) ?>" class="row g-2 align-items-end"><?= csrf_field() ?>
          <div class="col-md-4"><label class="form-label small mb-0" for="c_mat">Matière</label><select class="form-select form-select-sm" id="c_mat" name="material_id" required><option value="">—</option><?php foreach ($materials as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name'] . ' (' . number_fr($m['stock_quantity'], 2) . ' ' . $m['symbol'] . ')') ?></option><?php endforeach; ?></select></div>
          <div class="col-md-2"><label class="form-label small mb-0" for="c_qty">Quantité</label><input class="form-control form-control-sm" id="c_qty" name="quantity" inputmode="decimal" required></div>
          <div class="col-md-3"><label class="form-label small mb-0" for="c_mach">Machine</label><select class="form-select form-select-sm" id="c_mach" name="machine_id"><option value="">—</option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $o['machine_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-2"><label class="form-label small mb-0" for="c_notes">Note</label><input class="form-control form-control-sm" id="c_notes" name="notes" maxlength="200"></div>
          <div class="col-md-1 d-grid"><button class="btn btn-sm btn-dark" aria-label="Enregistrer la consommation"><i class="bi bi-plus-lg"></i></button></div>
        </form><div class="form-text">La quantité est déduite immédiatement du stock de la matière (mouvement « Consommation »).</div></div><?php endif; ?>
    </div>

    <div class="card mb-3"><div class="card-header fw-semibold">Temps machine</div>
      <?php if ($usage): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Machine</th><th class="text-end">Heures</th><th class="text-end">Production</th><th class="text-end">Coût</th><th>Par</th></tr></thead><tbody>
      <?php foreach ($usage as $u): ?><tr><td class="small"><?= e(format_date($u['usage_date'])) ?></td><td class="small"><a href="<?= e(url('machines/' . $u['machine_id'])) ?>"><?= e($u['machine_name']) ?></a></td><td class="text-end small"><?= e(number_fr($u['hours'], 2)) ?></td>
        <td class="text-end small"><?= (float) $u['units_produced'] ? e(number_fr($u['units_produced'], 2) . ' ' . $u['output_unit']) : '—' ?></td><td class="text-end small"><?= e(money($u['cost'])) ?></td><td class="small"><?= e($u['full_name'] ?? '—') ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
      <?php if ($canStatus && $machines): ?><div class="card-body border-top">
        <form method="post" id="usageForm" action="<?= e(url('machines/' . ((int) $o['machine_id'] ?: (int) $machines[0]['id']) . '/usage')) ?>" data-base="<?= e(url('machines/0/usage')) ?>" class="row g-2 align-items-end"><?= csrf_field() ?>
          <input type="hidden" name="production_order_id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="return" value="production">
          <div class="col-md-3"><label class="form-label small mb-0" for="u_mach">Machine</label><select class="form-select form-select-sm" id="u_mach" data-usage-machine><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $o['machine_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-2"><label class="form-label small mb-0" for="u_date">Date</label><input type="date" class="form-control form-control-sm" id="u_date" name="usage_date" value="<?= date('Y-m-d') ?>"></div>
          <div class="col-md-2"><label class="form-label small mb-0" for="u_h">Heures</label><input class="form-control form-control-sm" id="u_h" name="hours" inputmode="decimal" required></div>
          <div class="col-md-2"><label class="form-label small mb-0" for="u_q">Produit</label><input class="form-control form-control-sm" id="u_q" name="units_produced" inputmode="decimal"></div>
          <div class="col-md-2"><label class="form-label small mb-0" for="u_unit">Unité</label><input class="form-control form-control-sm" id="u_unit" name="output_unit" maxlength="20" placeholder="m², pièces…"></div>
          <div class="col-md-1 d-grid"><button class="btn btn-sm btn-dark" aria-label="Enregistrer le temps machine"><i class="bi bi-plus-lg"></i></button></div>
        </form></div><?php endif; ?>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-header fw-semibold">Informations</div><div class="card-body">
      <div class="hoc-mini"><span>Client</span><span><a href="<?= e(url('customers/' . $customer['id'])) ?>"><?= e($customer['company_name'] ?: $customer['name']) ?></a></span></div>
      <?php if ($customer['phone']): ?><div class="hoc-mini"><span>Téléphone</span><span><a href="tel:<?= e($customer['phone']) ?>"><?= e($customer['phone']) ?></a></span></div><?php endif; ?>
      <div class="hoc-mini"><span>Échéance</span><span class="<?= $late ? 'text-danger fw-semibold' : '' ?>"><?= $o['deadline'] ? e(format_date($o['deadline'], true)) : '—' ?></span></div>
      <div class="hoc-mini"><span>Machine</span><span><?= $o['machine_id'] ? '<a href="' . e(url('machines/' . $o['machine_id'])) . '">' . e($o['machine_name']) . '</a>' : '—' ?></span></div>
      <div class="hoc-mini"><span>Temps estimé</span><span><?= $o['estimated_minutes'] ? e(number_fr($o['estimated_minutes'] / 60, 1)) . ' h' : '—' ?></span></div>
      <div class="hoc-mini"><span>Démarré</span><span><?= $o['started_at'] ? e(format_date($o['started_at'], true)) : '—' ?></span></div>
      <?php if ($o['completed_at']): ?><div class="hoc-mini"><span>Terminé</span><span><?= e(format_date($o['completed_at'], true)) ?></span></div><?php endif; ?>
      <?php foreach ($links as $k => $l): if (!$l) { continue; } ?><div class="hoc-mini"><span><?= e($docLinks[$k][0]) ?></span><span><a href="<?= e(url($docLinks[$k][1] . $l['id'])) ?>"><?= e($l['number'] ?: 'brouillon') ?></a></span></div><?php endforeach; ?>
      <?php if ($canEdit): ?><form method="post" action="<?= e(url('production/' . $o['id'] . '/assign')) ?>" class="mt-3"><?= csrf_field() ?><label class="form-label small mb-1" for="assign">Assigné à</label>
        <div class="input-group input-group-sm"><select class="form-select" id="assign" name="assigned_to"><option value="">— Non assigné —</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $o['assigned_to'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select><button class="btn btn-outline-dark">OK</button></div></form>
      <?php else: ?><div class="hoc-mini"><span>Assigné à</span><span><?= e($o['assignee'] ?? '—') ?></span></div><?php endif; ?>
    </div></div>

    <?php $emailStatus = ['pending' => ['En attente', 'secondary'], 'sent' => ['Envoyé', 'success'], 'failed' => ['Échec', 'danger'], 'skipped' => ['Non envoyé', 'warning']]; ?>
    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-qr-code"></i> Suivi client</div><div class="card-body">
      <div class="input-group input-group-sm mb-2"><input class="form-control" id="trackLink" value="<?= e($trackUrl) ?>" readonly aria-label="Lien de suivi">
        <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('trackLink').value); this.innerHTML='<i class=&quot;bi bi-check2&quot;></i>';" aria-label="Copier le lien"><i class="bi bi-clipboard"></i></button>
        <a class="btn btn-outline-secondary" href="<?= e($trackUrl) ?>" target="_blank" rel="noopener" aria-label="Ouvrir la page de suivi"><i class="bi bi-box-arrow-up-right"></i></a></div>
      <?php $wa = preg_replace('/\D+/', '', (string) ($customer['whatsapp'] ?: $customer['phone'])); if ($wa !== ''): if (str_starts_with($wa, '0')) { $wa = '212' . substr($wa, 1); } ?>
        <a class="btn btn-sm btn-success w-100 mb-2" target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Bonjour, suivez l\'avancement de votre commande ' . $o['number'] . ' : ' . $trackUrl) ?>"><i class="bi bi-whatsapp"></i> Envoyer le suivi par WhatsApp</a><?php endif; ?>
      <?php if ($canStatus): ?><form method="post" action="<?= e(url('production/' . $o['id'] . '/email')) ?>" class="input-group input-group-sm mb-2"><?= csrf_field() ?>
        <input type="email" class="form-control" name="to" value="<?= e($customerEmail ?? '') ?>" placeholder="adresse@client.ma" aria-label="E-mail du client"><button class="btn btn-outline-dark"><i class="bi bi-envelope"></i> Envoyer</button></form><?php endif; ?>
      <div class="form-text mb-2"><?= $customerEmail ? 'Le client est averti automatiquement par e-mail aux étapes choisies (Paramètres › Notifications).' : 'Pas d\'e-mail dans la fiche client : aucun avis automatique.' ?></div>
      <?php if ($emails): ?><ul class="list-unstyled small mb-0"><?php foreach ($emails as $m): [$el, $ec] = $emailStatus[$m['status']]; ?>
        <li class="mb-1"><span class="badge text-bg-<?= e($ec) ?>"><?= e($el) ?></span> <?= e($m['subject']) ?> <span class="text-body-secondary">· <?= e(format_date($m['sent_at'] ?? $m['created_at'], true)) ?></span><?= $m['status'] === 'failed' ? '<div class="text-danger">' . e($m['error']) . '</div>' : '' ?></li>
      <?php endforeach; ?></ul><?php endif; ?>
      <?php if ($deliveries): ?><div class="border-top pt-2 mt-2 small"><div class="fw-semibold mb-1">Bons de livraison</div>
        <?php foreach ($deliveries as $d): ?><div><a href="<?= e(url('deliveries/' . $d['id'])) ?>"><?= e($d['number']) ?></a> · <?= e(format_date($d['delivery_date'])) ?> <?= status_badge('delivery', $d['status']) ?></div><?php endforeach; ?></div><?php endif; ?>
    </div></div>

    <?php if (can('products.view_cost')): ?>
    <div class="card mb-3"><div class="card-header fw-semibold">Coût réel</div><div class="card-body">
      <div class="hoc-mini"><span>Matières</span><span><?= e(money($matCost)) ?></span></div>
      <div class="hoc-mini"><span>Machines (<?= e(number_fr($hours, 1)) ?> h)</span><span><?= e(money($machCost)) ?></span></div>
      <div class="hoc-mini fw-bold border-top pt-2 mt-1"><span>Total</span><span><?= e(money($o['actual_cost'])) ?></span></div>
      <?php if ($revenue !== null): $margin = $revenue - (float) $o['actual_cost']; ?>
        <div class="hoc-mini"><span>Vendu HT</span><span><?= e(money($revenue)) ?></span></div>
        <div class="hoc-mini fw-bold <?= $margin < 0 ? 'text-danger' : 'text-success' ?>"><span>Marge réelle</span><span><?= e(money($margin)) ?><?= $revenue > 0 ? ' (' . e(number_fr($margin / $revenue * 100, 1)) . ' %)' : '' ?></span></div>
      <?php endif; ?>
      <div class="form-text">Main-d'œuvre et design non inclus : seuls les coûts saisis (consommations et temps machine) sont comptés.</div>
    </div></div>
    <?php endif; ?>

    <div class="card mb-3"><div class="card-header fw-semibold">Design</div><div class="card-body">
      <?php if (!$designs): ?><p class="small text-body-secondary mb-0">Aucune commande de design liée.</p><?php endif; ?>
      <?php foreach ($designs as $d): ?><div class="hoc-mini"><span><a href="<?= e(url('design/' . $d['id'])) ?>"><?= e($d['number']) ?></a> <span class="small text-body-secondary"><?= e($d['designer'] ?? '') ?></span></span><span><?= \App\Controllers\DesignController::badge($d['status']) ?></span></div><?php endforeach; ?>
    </div></div>

    <div class="card"><div class="card-header fw-semibold">Historique</div>
      <ul class="list-group list-group-flush small">
      <?php foreach ($history as $h): ?><li class="list-group-item">
        <div class="d-flex justify-content-between gap-2"><span><?= $h['from_status'] ? e($map[$h['from_status']][0] ?? $h['from_status']) . ' → ' : '' ?><strong><?= e($map[$h['to_status']][0] ?? $h['to_status']) ?></strong></span><span class="text-body-secondary text-nowrap"><?= e(format_date($h['created_at'], true)) ?></span></div>
        <?php if ($h['note']): ?><div><?= e($h['note']) ?></div><?php endif; ?><div class="text-body-secondary"><?= e($h['full_name'] ?? 'Système') ?></div></li>
      <?php endforeach; ?></ul></div>
    <?php if (can('production.delete')): ?><div class="text-end mt-3"><form method="post" action="<?= e(url('production/' . $o['id'] . '/delete')) ?>" data-confirm="Supprimer définitivement cet ordre de production ?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Supprimer</button></form></div><?php endif; ?>
  </div>
</div>
