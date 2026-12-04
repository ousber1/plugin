<?php /** Détail retour fournisseur. Variables : $r, $lines */
use App\Services\PurchaseService as PS; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?> <?= PS::badge(PS::RETURN_STATUSES, $r['status']) ?></h1>
    <p class="text-body-secondary mb-0"><a href="<?= e(url('suppliers/' . $r['supplier_id'])) ?>"><?= e($r['supplier']) ?></a> · <?= e(format_date($r['return_date'])) ?><?= $r['invoice'] ? ' · facture <a href="' . e(url('purchases/invoices/' . $r['purchase_invoice_id'])) . '">' . e($r['invoice']) . '</a>' : ' · avoir au crédit du fournisseur' ?><?= $r['full_name'] ? ' · ' . e($r['full_name']) : '' ?></p></div>
  <?php if ($r['status'] === 'draft' && can('purchases.manage')): ?><div class="d-flex gap-2">
    <form method="post" action="<?= e(url('purchases/returns/' . $r['id'] . '/cancel')) ?>" data-confirm="Annuler ce retour ?"><?= csrf_field() ?><button class="btn btn-outline-danger"><i class="bi bi-x-circle"></i> Annuler</button></form>
    <form method="post" action="<?= e(url('purchases/returns/' . $r['id'] . '/validate')) ?>" data-confirm="Valider le retour ? Les articles sortiront du stock et l'avoir de <?= e(money($r['total'])) ?> sera déduit de la dette."><?= csrf_field() ?><button class="btn btn-success"><i class="bi bi-check2-circle"></i> Valider le retour</button></form></div><?php endif; ?>
</div>
<div class="card mb-3 card-body"><strong>Motif :</strong> <?= e($r['reason']) ?></div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Article</th><th class="text-end">Quantité</th><th class="text-end">Coût unit. HT</th><th class="text-end">Total TTC</th></tr></thead><tbody>
  <?php foreach ($lines as $l): ?><tr><td><?= e($l['name']) ?></td><td class="text-end"><?= e(number_fr($l['quantity'], 3)) ?> <?= e($l['unit'] ?? '') ?></td><td class="text-end"><?= e(money($l['unit_cost'])) ?></td><td class="text-end"><?= e(money($l['line_total'])) ?></td></tr><?php endforeach; ?></tbody>
  <tfoot><tr class="fs-6"><td colspan="3" class="text-end fw-bold">Avoir total</td><td class="text-end fw-bold"><?= e(money($r['total'])) ?></td></tr></tfoot></table></div></div>
