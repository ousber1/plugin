<?php /** Bon de fabrication imprimable. Variables : $o, $customer, $items, $files */
$pri = \App\Services\ProductionService::PRIORITIES; ?>
<div class="d-flex justify-content-between align-items-end mb-3">
  <div><div class="doc-title">BON DE <span class="doc-accent">FABRICATION</span></div><div><?= e($o['title']) ?></div></div>
  <div class="text-end"><div class="fs-4 fw-bold"><?= e($o['number']) ?></div><div class="small">Imprimé le <?= e(format_date(date('Y-m-d H:i:s'), true)) ?></div></div>
</div>
<table class="table table-bordered table-sm mb-3"><tbody>
  <tr><th style="width:20%">Client</th><td><?= e($customer['company_name'] ?: $customer['name']) ?><?= $customer['phone'] ? ' · ' . e($customer['phone']) : '' ?></td>
      <th style="width:20%">Échéance</th><td class="fw-bold"><?= $o['deadline'] ? e(format_date($o['deadline'], true)) : '—' ?></td></tr>
  <tr><th>Priorité</th><td><?= e($pri[$o['priority']][0]) ?></td><th>Statut</th><td><?= e(status_map('production')[$o['status']][0]) ?></td></tr>
  <tr><th>Assigné à</th><td><?= e($o['assignee'] ?? '—') ?></td><th>Machine</th><td><?= e($o['machine_name'] ?? '—') ?></td></tr>
</tbody></table>
<table class="table table-bordered table-sm">
  <thead><tr><th style="width:30px">✓</th><th>Travail</th><th>Dimensions</th><th class="text-end">Qté</th><th>Matière</th><th>Machine</th><th>Finition</th></tr></thead>
  <tbody><?php foreach ($items as $it): ?>
    <tr><td class="text-center"><?= $it['is_done'] ? '✓' : '☐' ?></td><td><?= nl2br(e($it['description'])) ?><?= $it['notes'] ? '<br><small>' . e($it['notes']) . '</small>' : '' ?></td>
      <td class="text-nowrap"><?= $it['width'] && $it['height'] ? e(number_fr($it['width'], 1) . ' × ' . number_fr($it['height'], 1) . ' cm') : '—' ?></td>
      <td class="text-end"><?= e(number_fr($it['quantity'], (float) $it['quantity'] == (int) $it['quantity'] ? 0 : 2)) ?></td>
      <td><?= e($it['material_name'] ?? '—') ?></td><td><?= e($it['machine_name'] ?? '—') ?></td><td><?= e($it['finishing'] ?? '—') ?></td></tr>
  <?php endforeach; ?></tbody>
</table>
<?php if ($o['instructions']): ?><h6 class="fw-bold mt-3">Instructions</h6><div class="border rounded p-2" style="white-space:pre-line"><?= e($o['instructions']) ?></div><?php endif; ?>
<?php if ($files): ?><h6 class="fw-bold mt-3">Fichiers</h6><ul class="mb-0"><?php foreach ($files as $f): ?><li><?= e($f['original_name']) ?></li><?php endforeach; ?></ul><?php endif; ?>
<div class="row mt-5 text-center small">
  <div class="col">Opérateur<div class="border-bottom mt-5"></div></div>
  <div class="col">Contrôle qualité<div class="border-bottom mt-5"></div></div>
  <div class="col">Livré le<div class="border-bottom mt-5"></div></div>
</div>
