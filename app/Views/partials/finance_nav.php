<?php /** Onglets du module Dépenses. Variable : $active */
$tabs = [
    ['expenses', 'bi-receipt-cutoff', 'Dépenses', 'expenses.view'],
    ['expenses/recurring', 'bi-arrow-repeat', 'Récurrentes', 'expenses.view'],
    ['expenses/analytics', 'bi-graph-up', 'Analyse', 'expenses.view'],
    ['expenses/categories', 'bi-tags', 'Catégories', 'expenses.edit'],
]; ?>
<ul class="nav nav-pills gap-1 flex-nowrap overflow-auto mb-3">
  <?php foreach ($tabs as [$r, $i, $l, $perm]): if (!can($perm)) continue; ?>
    <li class="nav-item"><a class="nav-link text-nowrap<?= $active === $r ? ' active' : '' ?>" href="<?= e(url($r)) ?>"><i class="bi <?= $i ?>"></i> <?= e($l) ?></a></li>
  <?php endforeach; ?>
</ul>
