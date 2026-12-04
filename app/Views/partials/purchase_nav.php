<?php /** Onglets du module Achats. Variable : $active */
$tabs = [['purchases', 'bi-cart-check', 'Commandes', 'purchases.view'], ['purchases/invoices', 'bi-file-earmark-text', 'Factures fournisseurs', 'purchases.view'],
    ['purchases/payments', 'bi-cash-coin', 'Règlements', 'purchases.view'], ['purchases/returns', 'bi-arrow-return-left', 'Retours', 'purchases.view'],
    ['debts/suppliers', 'bi-hourglass-split', 'Dettes fournisseurs', 'purchases.view']]; ?>
<ul class="nav nav-pills gap-1 mb-3 flex-nowrap overflow-auto">
  <?php foreach ($tabs as [$r, $i, $l, $perm]): if (!can($perm)) { continue; } ?>
    <li class="nav-item"><a class="nav-link text-nowrap <?= $active === $r ? 'active' : '' ?>" href="<?= e(url($r)) ?>"><i class="bi <?= $i ?>"></i> <?= e($l) ?></a></li>
  <?php endforeach; ?>
</ul>
