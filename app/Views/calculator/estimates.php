<?php /** Estimations enregistrées. Variables : $rows, $calc, $q, $p */ use App\Services\CostCalculator; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1">Estimations enregistrées</h1><p class="text-body-secondary mb-0">Historique des calculs de coûts, transformables en devis.</p></div>
  <a class="btn btn-outline-dark" href="<?= e(url('calculator')) ?>"><i class="bi bi-calculator"></i> Nouveau calcul</a>
</div>
<div class="card">
  <form class="card-body hoc-filters border-bottom" method="get" action="<?= e(url('calculator/estimates')) ?>"><?= route_field('calculator/estimates') ?>
    <div class="flex-grow-1"><label class="form-label small mb-1" for="q">Recherche</label><input class="form-control" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Titre, client…"></div>
    <div><label class="form-label small mb-1" for="calculator">Calculateur</label><select class="form-select" id="calculator" name="calculator"><option value="">Tous</option>
      <?php foreach (CostCalculator::CALCULATORS as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $calc === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div><button class="btn btn-outline-dark"><i class="bi bi-funnel"></i> Filtrer</button></div>
  </form>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Estimation</th><th>Calculateur</th><th>Client</th><th class="text-end">Qté</th><th class="text-end">Coût</th><th class="text-end">Prix HT</th><th class="text-end">Marge</th><th>Devis</th><th>Date</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="9" class="hoc-empty"><i class="bi bi-calculator"></i>Aucune estimation.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr><td><a class="fw-semibold text-decoration-none" href="<?= e(url('calculator/estimates/' . $r['id'])) ?>"><?= e($r['title']) ?></a></td>
        <td><?= e(CostCalculator::CALCULATORS[$r['calculator']][0] ?? $r['calculator']) ?></td><td><?= e($r['customer_name'] ?? '—') ?></td>
        <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $r['quantity'], 3, ',', ' '), '0'), ',')) ?></td>
        <td class="text-end"><?= e(money($r['total_cost'])) ?></td><td class="text-end fw-semibold"><?= e(money($r['selling_price'])) ?></td>
        <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $r['margin_percent'], 2, ',', ''), '0'), ',')) ?> %</td>
        <td><?= $r['quotation_id'] ? '<a href="' . e(url('quotations/' . $r['quotation_id'])) . '">' . e($r['quotation_number']) . '</a>' : '—' ?></td>
        <td class="small"><?= e(format_date($r['created_at'], true)) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php \App\Core\View::partial('pagination', ['p' => $p]); ?>
</div>
