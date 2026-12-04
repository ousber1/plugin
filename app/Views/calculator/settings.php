<?php
/** Paramètres de coûts. Variables : $groups, $materials, $machines, $kwh */
use App\Services\CostCalculator;
$titles = ['general' => ['Paramètres généraux', 'bi-gear']] + array_map(static fn($c) => [$c[0], $c[1]], CostCalculator::CALCULATORS);
$num = static fn($v) => rtrim(rtrim(number_format((float) $v, 4, ',', ''), '0'), ',');
?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1">Paramètres de coûts</h1><p class="text-body-secondary mb-0">Vos prix d'achat et consommations mesurées. Aucune valeur n'est préremplie : un paramètre à 0 n'est pas compté et il est signalé dans les calculs.</p></div>
  <a class="btn btn-outline-dark" href="<?= e(url('calculator')) ?>"><i class="bi bi-calculator"></i> Calculateurs</a>
</div>
<form method="post" action="<?= e(url('calculator/settings')) ?>">
  <?= csrf_field() ?>
  <div class="row g-3">
    <?php foreach ($groups as $calc => $rows): ?>
      <div class="col-xl-6" id="<?= e($calc) ?>">
        <div class="card h-100"><div class="card-header fw-semibold"><i class="bi <?= e($titles[$calc][1] ?? 'bi-sliders') ?>"></i> <?= e($titles[$calc][0] ?? $calc) ?></div>
          <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Paramètre</th><th style="width:140px">Valeur</th><th>Matière liée (coût du stock)</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $linkable = str_contains($r['param_key'], 'price') || str_contains($r['param_key'], 'paper') || str_contains($r['param_key'], 'cost_sheet'); ?>
              <tr class="<?= (float) $r['value'] <= 0 && !$r['material_id'] ? 'table-warning' : '' ?>">
                <td><label for="v<?= (int) $r['id'] ?>" class="small"><?= e($r['label']) ?></label></td>
                <td><div class="input-group input-group-sm"><input class="form-control text-end" inputmode="decimal" id="v<?= (int) $r['id'] ?>" name="value[<?= (int) $r['id'] ?>]" value="<?= e($num($r['value'])) ?>">
                  <span class="input-group-text"><?= e($r['unit_label'] ?? '') ?></span></div></td>
                <td><?php if ($linkable): ?>
                  <select class="form-select form-select-sm" name="material[<?= (int) $r['id'] ?>]" aria-label="Matière liée"><option value="">—</option>
                    <?php foreach ($materials as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $r['material_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?><?= $m['unit_cost'] > 0 ? ' (' . e(money($m['unit_cost'])) . '/' . e($m['symbol']) . ')' : '' ?></option><?php endforeach; ?>
                  </select>
                <?php else: ?><span class="text-body-secondary small">—</span><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody></table></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="d-flex justify-content-end mt-3 hoc-sticky-actions"><button class="btn btn-dark btn-lg"><i class="bi bi-save"></i> Enregistrer les paramètres</button></div>
</form>

<div class="card mt-4">
  <div class="card-header fw-semibold d-flex justify-content-between"><span><i class="bi bi-cpu"></i> Coûts horaires des machines</span><?php if (can('machines.manage')): ?><a class="small" href="<?= e(url('machines')) ?>">Gérer les machines</a><?php endif; ?></div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Machine</th><th class="text-end">Horaire</th><th class="text-end">Électricité</th><th class="text-end">Maintenance</th><th class="text-end">Total / h</th></tr></thead>
    <tbody>
    <?php foreach ($machines as $m): $h = CostCalculator::machineHourly($m, $kwh); ?>
      <tr class="<?= $h['total'] <= 0 ? 'table-warning' : '' ?>"><td><a href="<?= e(url('machines/' . $m['id'])) ?>"><?= e($m['code']) ?> — <?= e($m['name']) ?></a></td>
        <td class="text-end"><?= e(money($h['hourly'])) ?></td><td class="text-end"><?= e(money($h['electricity'])) ?></td><td class="text-end"><?= e(money($h['maintenance'])) ?></td><td class="text-end fw-semibold"><?= e(money($h['total'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <div class="card-footer small text-body-secondary">Électricité = puissance (kW) × prix du kWh si aucun coût électrique n'est saisi sur la fiche machine.</div>
</div>
