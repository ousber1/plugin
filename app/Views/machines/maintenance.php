<?php /** Maintenance globale. Variables : $due, $unplanned, $down, $history, $totals, $machines, $from, $to, $machineId */
use App\Services\MachineService;
$late = array_filter($due, static fn($d) => (int) $d['days_left'] < 0);
$soon = array_filter($due, static fn($d) => (int) $d['days_left'] >= 0 && (int) $d['days_left'] <= 30); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-tools"></i> <?= e($title) ?></h1><p class="text-body-secondary mb-0">Échéances, arrêts en cours et historique des interventions.</p></div>
  <a class="btn btn-outline-secondary" href="<?= e(url('machines')) ?>"><i class="bi bi-printer"></i> Machines</a>
</div>
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">En retard</div><div class="hoc-kpi-value <?= $late ? 'text-danger' : '' ?>"><?= count($late) ?></div><div class="hoc-kpi-sub">maintenance(s) dépassée(s)</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Sous 30 jours</div><div class="hoc-kpi-value"><?= count($soon) ?></div><div class="hoc-kpi-sub">à planifier</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Machines à l'arrêt</div><div class="hoc-kpi-value <?= $down ? 'text-danger' : '' ?>"><?= count($down) ?></div><div class="hoc-kpi-sub">pannes / maintenances en cours</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Coût sur la période</div><div class="hoc-kpi-value"><?= e(money($totals['cost'])) ?></div><div class="hoc-kpi-sub"><?= (int) $totals['n'] ?> intervention(s) · <?= e(number_fr($totals['downtime'], 1)) ?> h d'arrêt</div></div></div></div>
</div>
<div class="row g-3 mb-4">
  <div class="col-lg-7"><div class="card h-100"><div class="card-header fw-semibold">Échéancier</div>
    <?php if (!$due && !$unplanned): ?><div class="hoc-empty"><i class="bi bi-calendar"></i>Aucune machine.</div><?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Machine</th><th>Dernière</th><th>Prochaine</th><th></th></tr></thead><tbody>
    <?php foreach ($due as $d): $dl = (int) $d['days_left']; ?>
      <tr><td><a class="text-reset fw-semibold" href="<?= e(url('machines/' . $d['id'])) ?>"><?= e($d['name']) ?></a> <?= MachineService::badge($d['status']) ?></td>
        <td class="small"><?= e($d['last_maintenance_at'] ? format_date($d['last_maintenance_at']) : '—') ?></td>
        <td class="small <?= $dl < 0 ? 'text-danger fw-semibold' : '' ?>"><?= e(format_date($d['next_maintenance_at'])) ?></td>
        <td class="small text-end"><?= $dl < 0 ? '<span class="badge text-bg-danger">' . abs($dl) . ' j de retard</span>' : ($dl <= 7 ? '<span class="badge text-bg-warning text-dark">dans ' . $dl . ' j</span>' : 'dans ' . $dl . ' j') ?></td></tr>
    <?php endforeach; foreach ($unplanned as $u): ?>
      <tr class="text-body-secondary"><td><a class="text-reset" href="<?= e(url('machines/' . $u['id'])) ?>"><?= e($u['name']) ?></a></td><td colspan="3" class="small">Maintenance non planifiée — renseignez une fréquence dans la fiche machine.</td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?></div></div>
  <div class="col-lg-5"><div class="card h-100"><div class="card-header fw-semibold">Arrêts en cours</div>
    <?php if (!$down): ?><div class="hoc-empty"><i class="bi bi-check2-circle"></i>Toutes les machines sont en service.</div><?php else: ?>
    <ul class="list-group list-group-flush"><?php foreach ($down as $d): ?>
      <li class="list-group-item"><a class="fw-semibold" href="<?= e(url('machines/' . $d['machine_id'])) ?>"><?= e($d['name']) ?></a> <?= MachineService::badge($d['status']) ?>
        <div class="small"><?= e($d['reason']) ?></div><div class="small text-body-secondary">depuis le <?= e(format_date($d['started_at'], true)) ?> (<?= e(number_fr($d['minutes'] / 60, 1)) ?> h)</div></li>
    <?php endforeach; ?></ul><?php endif; ?></div></div>
</div>
<div class="card"><div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">Historique des interventions
  <form class="d-flex flex-wrap gap-2" method="get" action="<?= e(url('machines/maintenance')) ?>"><?= route_field('machines/maintenance') ?>
    <select class="form-select form-select-sm w-auto" name="machine" aria-label="Machine"><option value="">Toutes les machines</option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $machineId === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select>
    <input type="date" class="form-control form-control-sm w-auto" name="from" value="<?= e($from) ?>" aria-label="Du">
    <input type="date" class="form-control form-control-sm w-auto" name="to" value="<?= e($to) ?>" aria-label="Au">
    <button class="btn btn-sm btn-outline-secondary">Filtrer</button></form></div>
  <?php if (!$history): ?><div class="hoc-empty"><i class="bi bi-tools"></i>Aucune intervention sur la période.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Machine</th><th>Type</th><th>Intervention</th><th class="text-end">Coût</th><th class="text-end">Arrêt</th><th>Saisi par</th></tr></thead><tbody>
  <?php foreach ($history as $h): ?><tr><td class="small text-nowrap"><?= e(format_date($h['maintenance_date'])) ?></td><td class="small"><a href="<?= e(url('machines/' . $h['machine_id'])) ?>"><?= e($h['machine_name']) ?></a></td>
    <td class="small"><?= e(MachineService::MAINTENANCE_TYPES[$h['type']] ?? $h['type']) ?></td><td class="small"><?= e($h['description']) ?></td>
    <td class="text-end small"><?= e(money($h['cost'])) ?></td><td class="text-end small"><?= (float) $h['downtime_hours'] ? e(number_fr($h['downtime_hours'], 1)) . ' h' : '—' ?></td><td class="small"><?= e($h['full_name'] ?? '—') ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
