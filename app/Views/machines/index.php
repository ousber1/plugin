<?php /** Parc machines. Variables : $machines, $kwh */
use App\Services\MachineService; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-printer"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Coût horaire complet, maintenance, pannes et utilisation de chaque machine.</p></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('machines/maintenance')) ?>"><i class="bi bi-tools"></i> Maintenance</a>
    <?php if (can('machines.manage')): ?><a class="btn btn-dark" href="<?= e(url('machines/create')) ?>"><i class="bi bi-plus-lg"></i> Nouvelle machine</a><?php endif; ?>
  </div>
</div>
<?php if ($kwh <= 0): ?>
  <div class="alert alert-warning small"><i class="bi bi-lightning-charge"></i> Le prix du kWh n'est pas renseigné : le coût électrique n'est compté que pour les machines dont le coût électrique horaire est saisi.
    <?php if (can('calculator.settings')): ?><a href="<?= e(url('calculator/settings')) ?>">Paramétrer les coûts</a><?php endif; ?></div>
<?php endif; ?>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Machine</th><th>Type</th><th>Statut</th><th class="text-end">Coût horaire complet</th><th class="text-end">Heures (30 j)</th><th class="text-end">Travaux en cours</th><th>Prochaine maintenance</th></tr></thead>
  <tbody>
  <?php if (!$machines): ?><tr><td colspan="7"><div class="hoc-empty"><i class="bi bi-printer"></i>Aucune machine enregistrée.</div></td></tr><?php endif; ?>
  <?php foreach ($machines as $m):
    $late = $m['next_maintenance_at'] && $m['next_maintenance_at'] < date('Y-m-d');
    $soon = $m['next_maintenance_at'] && !$late && $m['next_maintenance_at'] <= date('Y-m-d', strtotime('+7 days')); ?>
    <tr class="<?= $m['is_active'] ? '' : 'opacity-50' ?>">
      <td><a class="fw-semibold text-reset" href="<?= e(url('machines/' . $m['id'])) ?>"><?= e($m['name']) ?></a><div class="small text-body-secondary"><code><?= e($m['code']) ?></code><?= $m['brand'] ? ' · ' . e(trim($m['brand'] . ' ' . $m['model'])) : '' ?></div></td>
      <td class="small"><?= e(MachineService::TYPES[$m['type']] ?? $m['type']) ?></td>
      <td><?= MachineService::badge($m['status']) ?><?php if ($m['down_since']): ?><div class="small text-danger">depuis <?= e(format_date($m['down_since'], true)) ?></div><?php endif; ?></td>
      <td class="text-end"><?php if ($m['hourly']['total'] > 0): ?><span class="fw-semibold"><?= e(money($m['hourly']['total'])) ?></span><span class="small text-body-secondary"> /h</span>
        <?php else: ?><span class="badge text-bg-warning text-dark" title="Coût horaire, électricité et maintenance à 0">À paramétrer</span><?php endif; ?></td>
      <td class="text-end"><?= e(number_fr($m['hours_30'], 1)) ?> h</td>
      <td class="text-end"><?= (int) $m['open_jobs'] ?: '—' ?></td>
      <td><?php if ($m['next_maintenance_at']): ?><span class="<?= $late ? 'text-danger fw-semibold' : ($soon ? 'text-warning-emphasis fw-semibold' : '') ?>"><?= e(format_date($m['next_maintenance_at'])) ?></span><?= $late ? ' <span class="badge text-bg-danger">En retard</span>' : ($soon ? ' <span class="badge text-bg-warning text-dark">Bientôt</span>' : '') ?>
        <?php else: ?><span class="small text-body-secondary">Non planifiée</span><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
