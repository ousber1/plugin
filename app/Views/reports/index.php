<?php /** Centre des rapports. Variables : $groups */ ?>
<div class="hoc-page-head"><div><h1 class="h3 fw-bold mb-1"><i class="bi bi-bar-chart-line"></i> <?= e($title) ?></h1>
  <p class="text-body-secondary mb-0">Filtres par période, client, produit, catégorie, machine, mode de paiement, statut ou opérateur ; export CSV (Excel), impression et PDF.</p></div></div>
<?php if (!$groups): ?><div class="hoc-empty"><i class="bi bi-lock"></i>Aucun rapport autorisé pour votre rôle.</div><?php endif; ?>
<?php foreach ($groups as $group => $reports): ?>
  <h2 class="h6 text-uppercase text-body-secondary fw-bold mt-4 mb-2"><?= e($group) ?></h2>
  <div class="row g-3">
    <?php foreach ($reports as $key => $rep): ?>
      <div class="col-sm-6 col-xl-3"><a class="card h-100 text-reset text-decoration-none hoc-report-card" href="<?= e(url('reports/' . $key)) ?>"><div class="card-body">
        <div class="fs-4 mb-1"><i class="bi <?= e($rep['icon']) ?>"></i></div><div class="fw-semibold"><?= e($rep['title']) ?></div><div class="small text-body-secondary"><?= e($rep['desc']) ?></div></div></a></div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
<?php if (can('expenses.view') || can('customers.view') || can('purchases.view')): ?>
  <h2 class="h6 text-uppercase text-body-secondary fw-bold mt-4 mb-2">Autres analyses</h2>
  <div class="d-flex flex-wrap gap-2">
    <?php if (can('expenses.view')): ?><a class="btn btn-outline-secondary" href="<?= e(url('expenses/analytics')) ?>"><i class="bi bi-graph-up"></i> Analyse des dépenses</a><?php endif; ?>
    <?php if (can('customers.view')): ?><a class="btn btn-outline-secondary" href="<?= e(url('debts/customers')) ?>"><i class="bi bi-person-exclamation"></i> Balance âgée clients</a><?php endif; ?>
    <?php if (can('purchases.view')): ?><a class="btn btn-outline-secondary" href="<?= e(url('debts/suppliers')) ?>"><i class="bi bi-hourglass-split"></i> Balance âgée fournisseurs</a><?php endif; ?>
    <?php if (can('production.view')): ?><a class="btn btn-outline-secondary" href="<?= e(url('production/consumption')) ?>"><i class="bi bi-layers-half"></i> Consommation de matières</a><?php endif; ?>
    <?php if (can('pos.access')): ?><a class="btn btn-outline-secondary" href="<?= e(url('pos/report')) ?>"><i class="bi bi-receipt"></i> Rapport journalier de caisse</a><?php endif; ?>
  </div>
<?php endif; ?>
