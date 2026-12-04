<?php
/** Accueil des calculateurs. Variables : $recent, $missing */
use App\Services\CostCalculator;
$missingBy = array_column($missing, 'n', 'calculator');
?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1">Calculateurs de coûts</h1><p class="text-body-secondary mb-0">Coût de revient, temps de production et prix de vente conseillé de chaque travail d'impression.</p></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-dark" href="<?= e(url('calculator/estimates')) ?>"><i class="bi bi-clock-history"></i> Estimations</a>
    <?php if (can('calculator.settings')): ?><a class="btn btn-outline-secondary" href="<?= e(url('calculator/settings')) ?>"><i class="bi bi-sliders"></i> Paramètres de coûts</a><?php endif; ?>
  </div>
</div>
<?php if (array_sum($missingBy) > 0): ?>
  <div class="alert alert-warning d-flex gap-3 align-items-center">
    <i class="bi bi-exclamation-triangle fs-4"></i>
    <div class="flex-grow-1"><strong><?= (int) array_sum($missingBy) ?> paramètre(s) de coût à renseigner.</strong> Les calculs restent possibles, mais les postes non renseignés comptent pour 0 : saisissez vos prix d'achat réels et vos consommations mesurées.</div>
    <?php if (can('calculator.settings')): ?><a class="btn btn-sm btn-dark" href="<?= e(url('calculator/settings')) ?>">Compléter</a><?php endif; ?>
  </div>
<?php endif; ?>
<div class="row g-3 mb-4">
  <?php foreach (CostCalculator::CALCULATORS as $slug => [$label, $icon, $desc]): ?>
    <div class="col-sm-6 col-xl-4">
      <a class="card h-100 text-reset text-decoration-none hoc-calc-card" href="<?= e(url('calculator/' . $slug)) ?>">
        <div class="card-body d-flex gap-3">
          <div class="hoc-calc-icon"><i class="bi <?= e($icon) ?>"></i></div>
          <div><div class="fw-bold fs-5"><?= e($label) ?></div><div class="small text-body-secondary"><?= e($desc) ?></div>
            <?php if (!empty($missingBy[$slug])): ?><span class="badge text-bg-warning text-dark mt-2"><?= (int) $missingBy[$slug] ?> paramètre(s) à saisir</span><?php endif; ?></div>
        </div>
      </a>
    </div>
  <?php endforeach; ?>
</div>
<div class="card">
  <div class="card-header fw-semibold d-flex justify-content-between"><span>Dernières estimations</span><a class="small" href="<?= e(url('calculator/estimates')) ?>">Tout voir</a></div>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Estimation</th><th>Calculateur</th><th>Client</th><th class="text-end">Coût</th><th class="text-end">Prix HT</th><th>Date</th></tr></thead>
    <tbody>
    <?php if (!$recent): ?><tr><td colspan="6" class="hoc-empty"><i class="bi bi-calculator"></i>Aucune estimation enregistrée.</td></tr><?php endif; ?>
    <?php foreach ($recent as $r): ?>
      <tr><td><a class="fw-semibold text-decoration-none" href="<?= e(url('calculator/estimates/' . $r['id'])) ?>"><?= e($r['title']) ?></a></td>
        <td><?= e(CostCalculator::CALCULATORS[$r['calculator']][0] ?? $r['calculator']) ?></td><td><?= e($r['customer_name'] ?? '—') ?></td>
        <td class="text-end"><?= e(money($r['total_cost'])) ?></td><td class="text-end fw-semibold"><?= e(money($r['selling_price'])) ?></td>
        <td class="small"><?= e(format_date($r['created_at'], true)) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
