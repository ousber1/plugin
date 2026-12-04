<?php /** Retours fournisseurs. Variables : $rows, $p */
use App\Services\PurchaseService as PS; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-arrow-return-left"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Marchandise défectueuse ou non conforme renvoyée : sortie de stock et avoir déduit de la dette fournisseur.</p></div>
  <?php if (can('purchases.manage')): ?><a class="btn btn-dark" href="<?= e(url('purchases/returns/create')) ?>"><i class="bi bi-plus-lg"></i> Nouveau retour</a><?php endif; ?>
</div>
<?= App\Core\View::partial('purchase_nav', ['active' => 'purchases/returns']) ?>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>N°</th><th>Date</th><th>Fournisseur</th><th>Motif</th><th>Facture</th><th>Statut</th><th class="text-end">Avoir TTC</th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="7"><div class="hoc-empty"><i class="bi bi-arrow-return-left"></i>Aucun retour fournisseur.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?><tr><td><a class="fw-semibold" href="<?= e(url('purchases/returns/' . $r['id'])) ?>"><?= e($r['number']) ?></a><div class="small text-body-secondary"><?= (int) $r['n_items'] ?> article(s)</div></td>
    <td class="text-nowrap"><?= e(format_date($r['return_date'])) ?></td><td><?= e($r['supplier']) ?></td><td class="small"><?= e($r['reason']) ?></td>
    <td><?= $r['invoice'] ? '<a href="' . e(url('purchases/invoices/' . $r['purchase_invoice_id'])) . '">' . e($r['invoice']) . '</a>' : '—' ?></td>
    <td><?= PS::badge(PS::RETURN_STATUSES, $r['status']) ?></td><td class="text-end fw-semibold text-nowrap"><?= e(money($r['total'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
