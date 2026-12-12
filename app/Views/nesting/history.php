<?php /** Historique de production nesting. Variables : $rows, $totals, $from, $to, $type, $p */
use App\Services\CustomerService;
use App\Services\NestingService;
$t = $totals ?: []; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-clock-history"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Chaque validation de production d'un projet DTF ou sticker : support consommé, déduction du stock, coût imputé à l'ordre de production. Les annulations sont déduites des totaux.</p></div>
</div>
<form class="card card-body mb-3" method="get" action="<?= e(url('nesting/history')) ?>"><?= route_field('nesting/history') ?>
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3"><label class="form-label small" for="hFrom">Du</label><input type="date" class="form-control" id="hFrom" name="from" value="<?= e($from) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label small" for="hTo">Au</label><input type="date" class="form-control" id="hTo" name="to" value="<?= e($to) ?>"></div>
    <div class="col-md-3"><label class="form-label small" for="hType">Type</label><select class="form-select" id="hType" name="type"><option value="">Tous</option>
      <?php foreach (NestingService::TYPES as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><button class="btn btn-dark w-100"><i class="bi bi-funnel"></i> Afficher</button></div>
  </div>
</form>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg"><div class="card card-body h-100"><div class="small text-body-secondary">Productions</div><div class="fs-4 fw-bold"><?= (int) ($t['runs'] ?? 0) ?></div></div></div>
  <div class="col-6 col-lg"><div class="card card-body h-100"><div class="small text-body-secondary">Exemplaires</div><div class="fs-4 fw-bold"><?= e(number_fr((int) ($t['copies'] ?? 0), 0)) ?></div></div></div>
  <div class="col-6 col-lg"><div class="card card-body h-100"><div class="small text-body-secondary">Support consommé</div><div class="fs-4 fw-bold"><?= e(number_fr((float) ($t['length_cm'] ?? 0) / 100, 2)) ?> m</div><div class="small text-body-secondary"><?= e(number_fr((float) ($t['area'] ?? 0), 2)) ?> m²</div></div></div>
  <div class="col-6 col-lg"><div class="card card-body h-100"><div class="small text-body-secondary">Coût de production</div><div class="fs-4 fw-bold"><?= e(money((float) ($t['cost'] ?? 0))) ?></div></div></div>
  <div class="col-12 col-lg"><div class="card card-body h-100"><div class="small text-body-secondary">Valeur de vente estimée</div><div class="fs-4 fw-bold hoc-accent-text"><?= e(money((float) ($t['price'] ?? 0))) ?></div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Date</th><th>Projet</th><th>Client</th><th>Action</th><th class="text-end">Ex.</th><th class="text-end">Longueur</th><th>Stock déduit</th><th>Ordre</th><th class="text-end">Coût</th><th class="text-end">Prix</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="10"><div class="hoc-empty"><i class="bi bi-clock-history"></i>Aucune production sur la période.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): $cancel = $r['action'] === 'cancelled'; ?>
    <tr class="<?= $cancel ? 'text-body-secondary' : '' ?>">
      <td class="text-nowrap"><?= e(format_date($r['created_at'], true)) ?><div class="small text-body-secondary"><?= e($r['user_name'] ?? '') ?></div></td>
      <td><a href="<?= e(url('nesting/' . $r['project_id'])) ?>"><?= e($r['number']) ?></a><div class="small text-body-secondary text-truncate" style="max-width:16rem"><i class="bi <?= e(NestingService::TYPES[$r['type']][1]) ?>"></i> <?= e($r['name']) ?></div></td>
      <td><?= ($r['full_name'] || $r['company_name']) ? e(CustomerService::displayName($r)) : '—' ?></td>
      <td><?= $cancel ? '<span class="badge text-bg-secondary">Annulation</span><div class="small">' . e($r['notes'] ?? '') . '</div>' : '<span class="badge text-bg-success">Production</span>' . ($r['notes'] ? '<div class="small text-body-secondary">' . e($r['notes']) . '</div>' : '') ?></td>
      <td class="text-end"><?= $cancel ? '−' : '' ?><?= (int) $r['copies'] ?></td>
      <td class="text-end text-nowrap"><?= $cancel ? '−' : '' ?><?= e(number_fr((float) $r['length_cm'] / 100, 2)) ?> m</td>
      <td class="small"><?= $r['material_name'] ? e($r['material_name']) . ' : ' . ($cancel ? '+' : '−') . e(number_fr((float) $r['material_qty'], 3)) : '<span class="text-body-secondary">Non lié au stock</span>' ?></td>
      <td><?= $r['production_order_id'] ? '<a href="' . e(url('production/' . $r['production_order_id'])) . '">' . e($r['po_number']) . '</a>' : '—' ?></td>
      <td class="text-end text-nowrap"><?= e(money((float) $r['cost'])) ?></td>
      <td class="text-end text-nowrap"><?= e(money((float) $r['price'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
