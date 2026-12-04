<?php /** Détail commande fournisseur. Variables : $o, $lines, $invoices, $receipts */
use App\Services\PurchaseService as PS;
$canManage = can('purchases.manage');
$receivable = in_array($o['status'], ['draft', 'sent', 'partially_received'], true);
$hasStock = false;
foreach ($lines as $l) { if ($l['item_type'] !== 'free') { $hasStock = true; } }
$activeInvoice = null;
foreach ($invoices as $i) { if ($i['status'] !== 'cancelled') { $activeInvoice = $i; } } ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?> <?= PS::badge(PS::ORDER_STATUSES, $o['status']) ?></h1>
    <p class="text-body-secondary mb-0"><a href="<?= e(url('suppliers/' . $o['supplier_id'])) ?>"><?= e($o['supplier']) ?></a> · commandée le <?= e(format_date($o['order_date'])) ?><?= $o['expected_date'] ? ' · livraison prévue le ' . e(format_date($o['expected_date'])) : '' ?><?= $o['user_name'] ? ' · par ' . e($o['user_name']) : '' ?></p></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('purchases/' . $o['id'] . '/print')) ?>" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Imprimer</a>
    <?php if ($canManage && in_array($o['status'], ['draft', 'sent'], true)): ?><a class="btn btn-outline-secondary" href="<?= e(url('purchases/' . $o['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> Modifier</a><?php endif; ?>
    <?php if ($canManage && $o['status'] === 'draft'): ?><form method="post" action="<?= e(url('purchases/' . $o['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="sent"><button class="btn btn-outline-primary"><i class="bi bi-send"></i> Marquer envoyée</button></form><?php endif; ?>
    <?php if ($canManage && $o['status'] !== 'cancelled'): ?>
      <?php if ($activeInvoice): ?><a class="btn btn-outline-dark" href="<?= e(url('purchases/invoices/' . $activeInvoice['id'])) ?>"><i class="bi bi-file-earmark-check"></i> Facture <?= e($activeInvoice['number']) ?></a>
      <?php else: ?><form method="post" action="<?= e(url('purchases/' . $o['id'] . '/invoice')) ?>"><?= csrf_field() ?><button class="btn btn-dark"><i class="bi bi-file-earmark-plus"></i> Saisir la facture</button></form><?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<div class="row g-4">
  <div class="col-xl-8">
    <form method="post" action="<?= e(url('purchases/' . $o['id'] . '/receive')) ?>" class="card mb-4"><?= csrf_field() ?>
      <div class="card-header fw-semibold d-flex justify-content-between align-items-center"><span>Lignes et réception</span>
        <?php if ($receivable && $canManage && $hasStock): ?><button type="button" class="btn btn-sm btn-outline-secondary" id="fill-all"><i class="bi bi-check2-all"></i> Tout recevoir</button><?php endif; ?></div>
      <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Désignation</th><th class="text-end">Commandé</th><th class="text-end">Reçu</th><th class="text-end">Coût HT</th><th class="text-end">Total HT</th><?php if ($receivable && $canManage): ?><th style="width:9rem">À recevoir</th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($lines as $l): $left = max(0, (float) $l['quantity'] - (float) $l['received_quantity']); ?>
          <tr><td><?= e($l['description']) ?><div class="small text-body-secondary"><?= $l['item_type'] === 'material' ? 'Matière' : ($l['item_type'] === 'product' ? 'Produit' : 'Ligne libre (hors stock)') ?> · TVA <?= e(number_fr($l['tax_rate'], 0)) ?> %</div></td>
            <td class="text-end text-nowrap"><?= e(number_fr($l['quantity'], 3)) ?> <?= e($l['unit'] ?? '') ?></td>
            <td class="text-end text-nowrap <?= $left <= 0 ? 'text-success fw-semibold' : '' ?>"><?= e(number_fr($l['received_quantity'], 3)) ?></td>
            <td class="text-end text-nowrap"><?= e(money($l['unit_cost'])) ?></td><td class="text-end text-nowrap"><?= e(money($l['line_total'])) ?></td>
            <?php if ($receivable && $canManage): ?><td><?php if ($left > 0 && $l['item_type'] !== 'free'): ?><input class="form-control form-control-sm" name="received[<?= (int) $l['id'] ?>]" inputmode="decimal" placeholder="0" data-left="<?= e(number_fr($left, 3)) ?>" aria-label="Quantité reçue"><div class="form-text small">reste <?= e(number_fr($left, 3)) ?></div><?php else: ?><span class="small text-body-secondary">—</span><?php endif; ?></td><?php endif; ?></tr>
        <?php endforeach; ?></tbody>
        <tfoot class="small"><tr><td colspan="4" class="text-end">Total HT</td><td class="text-end fw-semibold"><?= e(money($o['subtotal'])) ?></td><?= $receivable && $canManage ? '<td></td>' : '' ?></tr>
          <tr><td colspan="4" class="text-end">TVA</td><td class="text-end"><?= e(money($o['tax_total'])) ?></td><?= $receivable && $canManage ? '<td></td>' : '' ?></tr>
          <tr class="fs-6"><td colspan="4" class="text-end fw-bold">Total TTC</td><td class="text-end fw-bold"><?= e(money($o['total'])) ?></td><?= $receivable && $canManage ? '<td></td>' : '' ?></tr></tfoot></table></div>
      <?php if ($receivable && $canManage && $hasStock): ?>
        <div class="card-footer d-flex flex-wrap gap-2 align-items-center"><input class="form-control form-control-sm" style="max-width:20rem" name="note" placeholder="N° de bon de livraison (optionnel)" maxlength="100" aria-label="Note de réception">
          <button class="btn btn-sm btn-success"><i class="bi bi-box-arrow-in-down"></i> Enregistrer la réception</button><span class="small text-body-secondary">Entrée en stock au coût HT ; met à jour le coût moyen et l'historique des prix.</span></div>
      <?php endif; ?>
    </form>
    <?php if ($o['notes']): ?><div class="card card-body mb-4 small"><strong>Notes</strong><?= nl2br(e($o['notes'])) ?></div><?php endif; ?>
  </div>
  <div class="col-xl-4">
    <div class="card mb-4"><div class="card-header fw-semibold">Réceptions</div><ul class="list-group list-group-flush small">
      <?php if (!$receipts): ?><li class="list-group-item text-body-secondary">Aucune réception enregistrée.</li><?php endif; ?>
      <?php foreach ($receipts as $r): ?><li class="list-group-item"><div class="d-flex justify-content-between"><span><?= e($r['item']) ?></span><span class="fw-semibold text-success">+<?= e(number_fr($r['quantity'], 3)) ?></span></div>
        <div class="text-body-secondary"><?= e(format_date($r['created_at'], true)) ?><?= $r['full_name'] ? ' · ' . e($r['full_name']) : '' ?> · <?= e(money($r['unit_cost'])) ?>/u</div></li><?php endforeach; ?></ul></div>
    <div class="card mb-4"><div class="card-header fw-semibold">Factures</div><ul class="list-group list-group-flush small">
      <?php if (!$invoices): ?><li class="list-group-item text-body-secondary">Aucune facture.</li><?php endif; ?>
      <?php foreach ($invoices as $i): ?><li class="list-group-item d-flex justify-content-between"><a href="<?= e(url('purchases/invoices/' . $i['id'])) ?>"><?= e($i['number']) ?><?= $i['supplier_invoice_number'] ? ' (' . e($i['supplier_invoice_number']) . ')' : '' ?></a><span><?= PS::badge(PS::INVOICE_STATUSES, $i['status']) ?></span></li><?php endforeach; ?></ul></div>
    <?php if ($canManage && $o['status'] !== 'cancelled' && $o['status'] !== 'received'): ?>
      <div class="card"><div class="card-body d-grid gap-2">
        <?php if ($o['status'] === 'sent'): ?><form method="post" action="<?= e(url('purchases/' . $o['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="draft"><button class="btn btn-sm btn-outline-secondary w-100">Repasser en brouillon</button></form><?php endif; ?>
        <?php if (!$hasStock && in_array($o['status'], ['draft', 'sent'], true)): ?><form method="post" action="<?= e(url('purchases/' . $o['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="received"><button class="btn btn-sm btn-outline-success w-100"><i class="bi bi-check2"></i> Marquer comme reçue (services / frais)</button></form><?php endif; ?>
        <?php if ($o['status'] === 'partially_received'): ?><form method="post" action="<?= e(url('purchases/' . $o['id'] . '/status')) ?>" data-confirm="Clôturer la commande ? Le reliquat ne sera plus attendu."><?= csrf_field() ?><input type="hidden" name="status" value="received"><button class="btn btn-sm btn-outline-secondary w-100">Clôturer (abandonner le reliquat)</button></form><?php endif; ?>
        <?php if (in_array($o['status'], ['draft', 'sent'], true)): ?><form method="post" action="<?= e(url('purchases/' . $o['id'] . '/status')) ?>" data-confirm="Annuler cette commande ?"><?= csrf_field() ?><input type="hidden" name="status" value="cancelled"><button class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-x-circle"></i> Annuler la commande</button></form><?php endif; ?>
      </div></div>
    <?php endif; ?>
  </div>
</div>
<?php if ($receivable && $canManage && $hasStock): ?>
<script>
document.getElementById('fill-all').addEventListener('click', function () {
  document.querySelectorAll('[data-left]').forEach(function (i) { i.value = i.dataset.left; });
});
</script>
<?php endif; ?>
