<?php /** Rapport des consommations. Variables : $byMaterial, $byMachine, $rows, $totals, $materials, $machines, $from, $to, $materialId, $machineId */
$showCost = can('products.view_cost'); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-layers"></i> <?= e($title) ?></h1><p class="text-body-secondary mb-0">Matières réellement consommées par la production (saisies et nomenclatures).</p></div>
</div>
<?php \App\Core\View::partial('production_nav', ['active' => 'production/consumption']); ?>
<form class="card card-body py-2 mb-3" method="get" action="<?= e(url('production/consumption')) ?>"><?= route_field('production/consumption') ?>
  <div class="row g-2 align-items-center">
    <div class="col-6 col-md-2"><input type="date" class="form-control form-control-sm" name="from" value="<?= e($from) ?>" aria-label="Du"></div>
    <div class="col-6 col-md-2"><input type="date" class="form-control form-control-sm" name="to" value="<?= e($to) ?>" aria-label="Au"></div>
    <div class="col-md-3"><select class="form-select form-select-sm" name="material" aria-label="Matière"><option value="">Toutes les matières</option><?php foreach ($materials as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $materialId === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><select class="form-select form-select-sm" name="machine" aria-label="Machine"><option value="">Toutes les machines</option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $machineId === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-grid"><button class="btn btn-sm btn-dark">Filtrer</button></div>
  </div>
</form>
<div class="row g-3 mb-4">
  <?php if ($showCost): ?><div class="col-md-4"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Coût des matières</div><div class="hoc-kpi-value"><?= e(money($totals['cost'])) ?></div><div class="hoc-kpi-sub">sur la période</div></div></div></div><?php endif; ?>
  <div class="col-md-4"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Consommations</div><div class="hoc-kpi-value"><?= (int) $totals['n'] ?></div><div class="hoc-kpi-sub">enregistrements</div></div></div></div>
  <div class="col-md-4"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Ordres concernés</div><div class="hoc-kpi-value"><?= (int) $totals['orders'] ?></div><div class="hoc-kpi-sub">ordres de production</div></div></div></div>
</div>
<div class="row g-3 mb-3">
  <div class="col-lg-7"><div class="card h-100"><div class="card-header fw-semibold">Par matière</div>
    <?php if (!$byMaterial): ?><div class="hoc-empty"><i class="bi bi-layers"></i>Aucune consommation sur la période.</div><?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Matière</th><th class="text-end">Quantité</th><?php if ($showCost): ?><th class="text-end">Coût</th><?php endif; ?><th class="text-end">Stock actuel</th></tr></thead><tbody>
    <?php foreach ($byMaterial as $r): ?><tr><td><a class="text-reset" href="<?= e(url('materials/' . $r['id'])) ?>"><?= e($r['name']) ?></a> <span class="small text-body-secondary"><?= (int) $r['n'] ?>×</span></td>
      <td class="text-end"><?= e(number_fr($r['qty'], 2) . ' ' . $r['symbol']) ?></td><?php if ($showCost): ?><td class="text-end"><?= e(money($r['cost'])) ?></td><?php endif; ?>
      <td class="text-end small <?= (float) $r['stock_quantity'] <= 0 ? 'text-danger' : '' ?>"><?= e(number_fr($r['stock_quantity'], 2) . ' ' . $r['symbol']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?></div></div>
  <div class="col-lg-5"><div class="card h-100"><div class="card-header fw-semibold">Par machine</div>
    <?php if (!$byMachine): ?><div class="hoc-empty"><i class="bi bi-printer"></i>Aucune donnée.</div><?php else: ?>
    <ul class="list-group list-group-flush"><?php foreach ($byMachine as $r): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($r['name']) ?> <span class="small text-body-secondary"><?= (int) $r['n'] ?>×</span></span><?= $showCost ? '<span>' . e(money($r['cost'])) . '</span>' : '' ?></li><?php endforeach; ?></ul><?php endif; ?></div></div>
</div>
<div class="card"><div class="card-header fw-semibold">Détail (300 dernières)</div>
  <?php if (!$rows): ?><div class="hoc-empty"><i class="bi bi-list"></i>Aucune ligne.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Matière</th><th class="text-end">Quantité</th><?php if ($showCost): ?><th class="text-end">Coût</th><?php endif; ?><th>Ordre</th><th>Machine</th><th>Par</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td class="small text-nowrap"><?= e(format_date($r['created_at'], true)) ?></td><td class="small"><?= e($r['material_name']) ?></td><td class="text-end small"><?= e(number_fr($r['quantity'], 3) . ' ' . $r['symbol']) ?></td>
    <?php if ($showCost): ?><td class="text-end small"><?= e(money($r['total_cost'])) ?></td><?php endif; ?>
    <td class="small"><?= $r['number'] ? '<a href="' . e(url('production/' . $r['po_id'])) . '">' . e($r['number']) . '</a>' : '—' ?></td><td class="small"><?= e($r['machine_name'] ?? '—') ?></td><td class="small"><?= e($r['full_name'] ?? '—') ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
