<?php /** Fiche machine. Variables : $m, $hourly, $dep, $stats, $supplier, $maintenance, $downtimes, $usage, $consumables, $openOrders, $suppliers, $kwh */
use App\Services\MachineService;
$open = array_values(array_filter($downtimes, static fn($d) => $d['ended_at'] === null));
$late = $m['next_maintenance_at'] && $m['next_maintenance_at'] < date('Y-m-d');
$dur = static fn(int $min) => $min >= 1440 ? number_fr($min / 1440, 1) . ' j' : ($min >= 60 ? number_fr($min / 60, 1) . ' h' : $min . ' min'); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($m['name']) ?> <?= MachineService::badge($m['status']) ?></h1>
    <div class="text-body-secondary"><code><?= e($m['code']) ?></code> · <?= e(MachineService::TYPES[$m['type']] ?? $m['type']) ?><?= $m['brand'] ? ' · ' . e(trim($m['brand'] . ' ' . $m['model'])) : '' ?><?= $m['serial_number'] ? ' · S/N ' . e($m['serial_number']) : '' ?></div></div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (can('machines.maintenance')): ?>
      <button class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#maintModal"><i class="bi bi-tools"></i> Intervention</button>
      <?php if ($open): ?>
        <form method="post" action="<?= e(url('machines/' . $m['id'] . '/downtime/end')) ?>"><?= csrf_field() ?><button class="btn btn-success"><i class="bi bi-play-circle"></i> Remettre en service</button></form>
      <?php else: ?>
        <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#downModal"><i class="bi bi-exclamation-octagon"></i> Déclarer un arrêt</button>
      <?php endif; ?>
    <?php endif; ?>
    <?php if (can('production.edit') || can('machines.maintenance')): ?><button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#usageModal"><i class="bi bi-stopwatch"></i> Temps machine</button><?php endif; ?>
    <?php if (can('machines.manage')): ?><a class="btn btn-dark" href="<?= e(url('machines/' . $m['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> Modifier</a><?php endif; ?>
  </div>
</div>

<?php if ($open): ?><div class="alert alert-danger"><i class="bi bi-exclamation-octagon"></i> <strong>Arrêt en cours</strong> depuis le <?= e(format_date($open[0]['started_at'], true)) ?> (<?= e($dur((int) $open[0]['minutes'])) ?>) — <?= e($open[0]['reason']) ?></div><?php endif; ?>
<?php if ($late): ?><div class="alert alert-warning"><i class="bi bi-calendar-x"></i> Maintenance en retard : prévue le <?= e(format_date($m['next_maintenance_at'])) ?>.</div><?php endif; ?>

<form class="d-flex flex-wrap align-items-end gap-2 mb-3" method="get" action="<?= e(url('machines/' . $m['id'])) ?>"><?= route_field('machines/' . $m['id']) ?>
  <div><label class="form-label small mb-0" for="from">Du</label><input type="date" class="form-control form-control-sm" id="from" name="from" value="<?= e($stats['from']) ?>"></div>
  <div><label class="form-label small mb-0" for="to">Au</label><input type="date" class="form-control form-control-sm" id="to" name="to" value="<?= e($stats['to']) ?>"></div>
  <button class="btn btn-sm btn-outline-secondary">Actualiser</button>
</form>
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-2"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Heures de production</div><div class="hoc-kpi-value"><?= e(number_fr($stats['hours'], 1)) ?> h</div><div class="hoc-kpi-sub"><?= e(number_fr($stats['hours_per_day'], 2)) ?> h / jour</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Travaux</div><div class="hoc-kpi-value"><?= (int) $stats['jobs'] ?></div><div class="hoc-kpi-sub">ordres de production</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Coût d'utilisation</div><div class="hoc-kpi-value"><?= e(money($stats['usage_cost'])) ?></div><div class="hoc-kpi-sub">heures × coût horaire</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Maintenance</div><div class="hoc-kpi-value"><?= e(money($stats['maintenance_cost'])) ?></div><div class="hoc-kpi-sub"><?= (int) $stats['maintenance_count'] ?> intervention(s)</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Arrêts</div><div class="hoc-kpi-value"><?= e(number_fr($stats['downtime_hours'], 1)) ?> h</div><div class="hoc-kpi-sub">disponibilité <?= e(number_fr($stats['availability'], 1)) ?> %</div></div></div></div>
  <div class="col-6 col-xl-2"><div class="card hoc-kpi h-100"><div class="card-body"><div class="hoc-kpi-label">Consommables</div><div class="hoc-kpi-value"><?= e(money($stats['consumables_cost'])) ?></div><div class="hoc-kpi-sub"><?= (int) $stats['consumptions'] ?> consommation(s)</div></div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-4"><div class="card h-100"><div class="card-header fw-semibold">Coût horaire complet</div><div class="card-body">
    <div class="hoc-mini"><span>Coût machine</span><span><?= e(money($hourly['hourly'])) ?></span></div>
    <div class="hoc-mini"><span>Électricité<?= (float) $m['electricity_cost_per_hour'] > 0 ? '' : ' <span class="small text-body-secondary">(' . e(number_fr($m['power_kw'], 2)) . ' kW × ' . e(money($kwh)) . ')</span>' ?></span><span><?= e(money($hourly['electricity'])) ?></span></div>
    <div class="hoc-mini"><span>Maintenance</span><span><?= e(money($hourly['maintenance'])) ?></span></div>
    <div class="hoc-mini fw-bold border-top pt-2 mt-1"><span>Total / heure</span><span><?= e(money($hourly['total'])) ?></span></div>
    <?php if ($hourly['total'] <= 0): ?><div class="alert alert-warning small mt-3 mb-0">Aucun coût horaire renseigné : le temps machine ne sera pas valorisé dans le coût réel des travaux.</div><?php endif; ?>
  </div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-header fw-semibold">Amortissement estimé</div><div class="card-body">
    <?php if (!$dep['configured']): ?><p class="small text-body-secondary mb-0">Renseignez le prix d'achat, la valeur résiduelle et la durée d'utilisation pour estimer l'amortissement.</p>
    <?php else: ?>
      <div class="hoc-mini"><span>Prix d'achat</span><span><?= e(money($m['purchase_cost'])) ?></span></div>
      <div class="hoc-mini"><span>Par an / par mois</span><span><?= e(money($dep['per_year'])) ?> / <?= e(money($dep['per_month'])) ?></span></div>
      <?php if ($dep['dated']): ?>
        <div class="hoc-mini"><span>Amorti à date</span><span><?= e(money($dep['accumulated'])) ?> (<?= e(number_fr($dep['percent'], 1)) ?> %)</span></div>
        <div class="progress my-2" role="progressbar" aria-valuenow="<?= e($dep['percent']) ?>" aria-valuemin="0" aria-valuemax="100" style="height:6px"><div class="progress-bar bg-dark" style="width:<?= e(min(100, $dep['percent'])) ?>%"></div></div>
        <div class="hoc-mini fw-bold"><span>Valeur nette estimée</span><span><?= e(money($dep['book_value'])) ?></span></div>
      <?php else: ?><p class="small text-body-secondary mb-0">Ajoutez la date d'achat pour calculer l'amorti à date.</p><?php endif; ?>
    <?php endif; ?>
  </div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-header fw-semibold">Maintenance planifiée</div><div class="card-body">
    <div class="hoc-mini"><span>Fréquence</span><span><?= $m['maintenance_frequency_days'] ? 'tous les ' . (int) $m['maintenance_frequency_days'] . ' jours' : '—' ?></span></div>
    <div class="hoc-mini"><span>Dernière</span><span><?= e($m['last_maintenance_at'] ? format_date($m['last_maintenance_at']) : '—') ?></span></div>
    <div class="hoc-mini"><span>Prochaine</span><span class="<?= $late ? 'text-danger fw-semibold' : '' ?>"><?= e($m['next_maintenance_at'] ? format_date($m['next_maintenance_at']) : 'non planifiée') ?></span></div>
    <?php if ($m['maintenance_notes']): ?><div class="small mt-2" style="white-space:pre-line"><?= e($m['maintenance_notes']) ?></div><?php endif; ?>
    <?php if ($supplier): ?><div class="small text-body-secondary mt-2">Fournisseur : <a href="<?= e(url('suppliers/' . $supplier['id'])) ?>"><?= e($supplier['name']) ?></a></div><?php endif; ?>
  </div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-7"><div class="card h-100"><div class="card-header fw-semibold">Historique de maintenance</div>
    <?php if (!$maintenance): ?><div class="hoc-empty"><i class="bi bi-tools"></i>Aucune intervention enregistrée.</div><?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Type</th><th>Intervention</th><th class="text-end">Coût</th><th class="text-end">Arrêt</th></tr></thead><tbody>
    <?php foreach ($maintenance as $x): ?><tr><td class="small text-nowrap"><?= e(format_date($x['maintenance_date'])) ?></td><td class="small"><?= e(MachineService::MAINTENANCE_TYPES[$x['type']] ?? $x['type']) ?></td>
      <td class="small"><?= e($x['description']) ?><div class="text-body-secondary"><?= e(implode(' · ', array_filter([$x['performed_by'], $x['supplier_name'], $x['next_due_date'] ? 'prochaine : ' . format_date($x['next_due_date']) : null]))) ?></div></td>
      <td class="text-end small"><?= e(money($x['cost'])) ?></td><td class="text-end small"><?= (float) $x['downtime_hours'] ? e(number_fr($x['downtime_hours'], 1)) . ' h' : '—' ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?></div></div>
  <div class="col-xl-5"><div class="card h-100"><div class="card-header fw-semibold">Pannes et arrêts</div>
    <?php if (!$downtimes): ?><div class="hoc-empty"><i class="bi bi-check2-circle"></i>Aucun arrêt enregistré.</div><?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Début</th><th>Durée</th><th>Cause</th></tr></thead><tbody>
    <?php foreach ($downtimes as $d): ?><tr><td class="small text-nowrap"><?= e(format_date($d['started_at'], true)) ?></td>
      <td class="small text-nowrap"><?= e($dur((int) $d['minutes'])) ?><?= $d['ended_at'] ? '' : ' <span class="badge text-bg-danger">en cours</span>' ?></td><td class="small"><?= e($d['reason']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?></div></div>
  <div class="col-xl-7"><div class="card h-100"><div class="card-header fw-semibold">Temps machine enregistré</div>
    <?php if (!$usage): ?><div class="hoc-empty"><i class="bi bi-stopwatch"></i>Aucun temps enregistré. Saisissez-le depuis l'ordre de production ou le bouton « Temps machine ».</div><?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Ordre</th><th class="text-end">Heures</th><th class="text-end">Production</th><th class="text-end">Coût</th><th>Par</th></tr></thead><tbody>
    <?php foreach ($usage as $u): ?><tr><td class="small"><?= e(format_date($u['usage_date'])) ?></td><td class="small"><?= $u['number'] ? '<a href="' . e(url('production/' . $u['production_order_id'])) . '">' . e($u['number']) . '</a>' : '—' ?></td>
      <td class="text-end small"><?= e(number_fr($u['hours'], 2)) ?></td><td class="text-end small"><?= (float) $u['units_produced'] ? e(number_fr($u['units_produced'], 2) . ' ' . $u['output_unit']) : '—' ?></td>
      <td class="text-end small"><?= e(money($u['cost'])) ?></td><td class="small"><?= e($u['full_name'] ?? '—') ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?></div></div>
  <div class="col-xl-5"><div class="card h-100"><div class="card-header fw-semibold">Consommables liés</div>
    <?php if (!$consumables): ?><div class="hoc-empty"><i class="bi bi-layers"></i>Aucun consommable lié. Associez les matières (encres, film, vinyle…) depuis leur fiche matière.</div><?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Matière</th><th class="text-end">Stock</th><th class="text-end">Consommé</th></tr></thead><tbody>
    <?php foreach ($consumables as $c): $low = (float) $c['min_stock'] > 0 && (float) $c['stock_quantity'] <= (float) $c['min_stock']; ?>
      <tr><td class="small"><a class="text-reset" href="<?= e(url('materials/' . $c['id'])) ?>"><?= e($c['name']) ?></a></td>
        <td class="text-end small <?= $low ? 'text-danger fw-semibold' : '' ?>"><?= e(number_fr($c['stock_quantity'], 2) . ' ' . $c['symbol']) ?></td>
        <td class="text-end small"><?= e(number_fr($c['used'], 2) . ' ' . $c['symbol']) ?><div class="text-body-secondary"><?= e(money($c['used_cost'])) ?></div></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?></div></div>
  <?php if (can('machines.manage')): ?><div class="col-12 text-end"><form method="post" action="<?= e(url('machines/' . $m['id'] . '/delete')) ?>" data-confirm="Retirer cette machine du parc ? Son historique est conservé."><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Supprimer</button></form></div><?php endif; ?>
</div>

<?php if (can('machines.maintenance')): ?>
<div class="modal fade" id="maintModal" tabindex="-1" aria-labelledby="maintTitle" aria-hidden="true"><div class="modal-dialog modal-lg"><form class="modal-content" method="post" action="<?= e(url('machines/' . $m['id'] . '/maintenance')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h2 class="modal-title fs-5" id="maintTitle">Enregistrer une intervention</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body row g-3">
    <div class="col-md-4"><label class="form-label" for="mt_type">Type</label><select class="form-select" id="mt_type" name="type"><?php foreach (MachineService::MAINTENANCE_TYPES as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label" for="mt_date">Date</label><input type="date" class="form-control" id="mt_date" name="maintenance_date" value="<?= date('Y-m-d') ?>" required></div>
    <div class="col-md-4"><label class="form-label" for="mt_next">Prochaine échéance</label><input type="date" class="form-control" id="mt_next" name="next_due_date"><div class="form-text"><?= $m['maintenance_frequency_days'] ? 'Vide : date + ' . (int) $m['maintenance_frequency_days'] . ' jours' : 'Optionnel' ?></div></div>
    <div class="col-12"><label class="form-label" for="mt_desc">Travaux réalisés *</label><textarea class="form-control" id="mt_desc" name="description" rows="3" required></textarea></div>
    <div class="col-md-3"><label class="form-label" for="mt_cost">Coût (pièces + main d'œuvre)</label><input class="form-control" id="mt_cost" name="cost" inputmode="decimal" value="0"></div>
    <div class="col-md-3"><label class="form-label" for="mt_down">Arrêt (heures)</label><input class="form-control" id="mt_down" name="downtime_hours" inputmode="decimal" value="0"></div>
    <div class="col-md-3"><label class="form-label" for="mt_by">Intervenant</label><input class="form-control" id="mt_by" name="performed_by" maxlength="150"></div>
    <div class="col-md-3"><label class="form-label" for="mt_sup">Prestataire</label><select class="form-select" id="mt_sup" name="supplier_id"><option value="">—</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <?php if (in_array($m['status'], ['maintenance', 'down'], true)): ?><div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="back_in_service" value="1" id="mt_back" checked><label class="form-check-label" for="mt_back">Remettre la machine en service et clôturer l'arrêt en cours</label></div></div><?php endif; ?>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button><button class="btn btn-dark">Enregistrer</button></div>
</form></div></div>
<div class="modal fade" id="downModal" tabindex="-1" aria-labelledby="downTitle" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= e(url('machines/' . $m['id'] . '/downtime')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h2 class="modal-title fs-5" id="downTitle">Déclarer un arrêt</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body row g-3">
    <div class="col-6"><label class="form-label" for="dt_status">Nature</label><select class="form-select" id="dt_status" name="status"><option value="down">Panne</option><option value="maintenance">Maintenance planifiée</option></select></div>
    <div class="col-6"><label class="form-label" for="dt_start">Début</label><input type="datetime-local" class="form-control" id="dt_start" name="started_at" value="<?= date('Y-m-d\TH:i') ?>"></div>
    <div class="col-12"><label class="form-label" for="dt_reason">Cause *</label><input class="form-control" id="dt_reason" name="reason" maxlength="255" required placeholder="Ex. tête d'impression bouchée, courroie cassée…"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button><button class="btn btn-danger">Déclarer</button></div>
</form></div></div>
<?php endif; ?>
<?php if (can('production.edit') || can('machines.maintenance')): ?>
<div class="modal fade" id="usageModal" tabindex="-1" aria-labelledby="usageTitle" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= e(url('machines/' . $m['id'] . '/usage')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h2 class="modal-title fs-5" id="usageTitle">Temps machine</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body row g-3">
    <div class="col-6"><label class="form-label" for="us_date">Date</label><input type="date" class="form-control" id="us_date" name="usage_date" value="<?= date('Y-m-d') ?>"></div>
    <div class="col-6"><label class="form-label" for="us_hours">Heures</label><input class="form-control" id="us_hours" name="hours" inputmode="decimal" required></div>
    <div class="col-6"><label class="form-label" for="us_units">Quantité produite</label><input class="form-control" id="us_units" name="units_produced" inputmode="decimal"></div>
    <div class="col-6"><label class="form-label" for="us_unit">Unité</label><input class="form-control" id="us_unit" name="output_unit" maxlength="20" placeholder="m², pages, pièces…"></div>
    <div class="col-12"><label class="form-label" for="us_po">Ordre de production</label><select class="form-select" id="us_po" name="production_order_id"><option value="">— Aucun (usage interne) —</option><?php foreach ($openOrders as $o): ?><option value="<?= (int) $o['id'] ?>"><?= e($o['number'] . ' — ' . $o['title']) ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label" for="us_notes">Notes</label><input class="form-control" id="us_notes" name="notes" maxlength="255"></div>
    <div class="col-12 small text-body-secondary">Valorisé à <?= e(money($hourly['total'])) ?> / heure.</div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button><button class="btn btn-dark">Enregistrer</button></div>
</form></div></div>
<?php endif; ?>
