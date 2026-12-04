<?php /** Commandes fournisseurs. Variables : $rows, $p, $status, $supplier, $q, $suppliers, $counts */
use App\Services\PurchaseService as PS; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-cart-check"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Commandez, réceptionnez (entrée en stock au coût d'achat), puis enregistrez la facture du fournisseur.</p></div>
  <?php if (can('purchases.manage')): ?><a class="btn btn-dark" href="<?= e(url('purchases/create')) ?>"><i class="bi bi-plus-lg"></i> Nouvelle commande</a><?php endif; ?>
</div>
<?= App\Core\View::partial('purchase_nav', ['active' => 'purchases']) ?>
<form class="card card-body mb-3" method="get" action="<?= e(url('purchases')) ?>"><?= route_field('purchases') ?>
  <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label small" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="N° ou fournisseur"></div>
    <div class="col-md-3"><label class="form-label small" for="supplier">Fournisseur</label><select class="form-select" id="supplier" name="supplier"><option value="">Tous</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $supplier === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small" for="status">Statut</label><select class="form-select" id="status" name="status"><option value="">Tous</option><option value="open" <?= $status === 'open' ? 'selected' : '' ?>>En cours (non soldées)</option>
      <?php foreach (PS::ORDER_STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?> (<?= (int) ($counts[$k] ?? 0) ?>)</option><?php endforeach; ?></select></div>
    <div class="col-md-2"><button class="btn btn-dark w-100"><i class="bi bi-funnel"></i> Filtrer</button></div>
  </div></form>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>N°</th><th>Fournisseur</th><th>Date</th><th>Livraison prévue</th><th>Statut</th><th class="text-end">Total TTC</th><th>Facture</th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="7"><div class="hoc-empty"><i class="bi bi-cart"></i>Aucune commande fournisseur.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $o): $late = $o['expected_date'] && $o['expected_date'] < date('Y-m-d') && in_array($o['status'], ['draft', 'sent', 'partially_received'], true); ?>
    <tr><td><a class="fw-semibold" href="<?= e(url('purchases/' . $o['id'])) ?>"><?= e($o['number']) ?></a><div class="small text-body-secondary"><?= (int) $o['n_items'] ?> ligne(s)</div></td>
      <td><?= e($o['supplier']) ?></td><td class="text-nowrap"><?= e(format_date($o['order_date'])) ?></td>
      <td class="text-nowrap <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= e(format_date($o['expected_date'])) ?><?= $late ? ' <span class="badge text-bg-danger">Retard</span>' : '' ?></td>
      <td><?= PS::badge(PS::ORDER_STATUSES, $o['status']) ?></td><td class="text-end fw-semibold text-nowrap"><?= e(money($o['total'])) ?></td>
      <td><?= $o['invoice_id'] ? '<a href="' . e(url('purchases/invoices/' . $o['invoice_id'])) . '"><i class="bi bi-file-earmark-check"></i> Voir</a>' : '<span class="small text-body-secondary">—</span>' ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
