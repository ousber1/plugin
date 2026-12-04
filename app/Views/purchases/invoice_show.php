<?php /** Détail facture fournisseur. Variables : $inv, $lines, $payments, $returns, $methods, $cashOpen */
use App\Services\PurchaseService as PS;
$open = in_array($inv['status'], ['unpaid', 'partial'], true);
$late = $open && $inv['due_date'] && $inv['due_date'] < date('Y-m-d');
$editable = $inv['status'] !== 'cancelled' && (float) $inv['paid_amount'] <= 0 && (float) $inv['returned_amount'] <= 0 && !(int) $inv['stock_received']; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?> <?= PS::badge(PS::INVOICE_STATUSES, $inv['status']) ?></h1>
    <p class="text-body-secondary mb-0"><a href="<?= e(url('suppliers/' . $inv['supplier_id'])) ?>"><?= e($inv['supplier']) ?></a><?= $inv['supplier_invoice_number'] ? ' · facture n° ' . e($inv['supplier_invoice_number']) : '' ?>
      · du <?= e(format_date($inv['invoice_date'])) ?><?= $inv['order_number'] ? ' · commande <a href="' . e(url('purchases/' . $inv['purchase_order_id'])) . '">' . e($inv['order_number']) . '</a>' : '' ?></p></div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($inv['attachment']): ?><a class="btn btn-outline-secondary" href="<?= e(url('purchases/invoices/' . $inv['id'] . '/attachment', ['inline' => 1])) ?>" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> Justificatif</a><?php endif; ?>
    <?php if (can('purchases.manage') && $editable): ?><a class="btn btn-outline-secondary" href="<?= e(url('purchases/invoices/' . $inv['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> Modifier</a><?php endif; ?>
    <?php if (can('purchases.manage') && $inv['status'] !== 'cancelled'): ?><a class="btn btn-outline-secondary" href="<?= e(url('purchases/returns/create', ['invoice' => $inv['id']])) ?>"><i class="bi bi-arrow-return-left"></i> Retour</a><?php endif; ?>
  </div>
</div>
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Total TTC</div><div class="fs-4 fw-bold"><?= e(money($inv['total'])) ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Payé</div><div class="fs-4 fw-bold text-success"><?= e(money($inv['paid_amount'])) ?></div><?php if ((float) $inv['returned_amount'] > 0): ?><div class="small">+ retours <?= e(money($inv['returned_amount'])) ?></div><?php endif; ?></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Reste à payer</div><div class="fs-4 fw-bold <?= $open ? 'text-danger' : '' ?>"><?= e(money($open ? $inv['due'] : 0)) ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Échéance</div><div class="fs-5 fw-bold <?= $late ? 'text-danger' : '' ?>"><?= e(format_date($inv['due_date'])) ?></div><?= $late ? '<div class="small text-danger">' . (int) ((time() - strtotime($inv['due_date'])) / 86400) . ' jour(s) de retard</div>' : '' ?></div></div>
</div>
<div class="row g-4">
  <div class="col-xl-8">
    <div class="card mb-4"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th>Désignation</th><th class="text-end">Qté</th><th class="text-end">Coût HT</th><th class="text-end">TVA</th><th class="text-end">Total HT</th></tr></thead><tbody>
      <?php foreach ($lines as $l): ?><tr><td><?= e($l['description']) ?></td><td class="text-end text-nowrap"><?= e(number_fr($l['quantity'], 3)) ?> <?= e($l['unit'] ?? '') ?></td><td class="text-end text-nowrap"><?= e(money($l['unit_cost'])) ?></td><td class="text-end"><?= e(number_fr($l['tax_rate'], 0)) ?> %</td><td class="text-end text-nowrap"><?= e(money($l['line_total'])) ?></td></tr><?php endforeach; ?></tbody>
      <tfoot class="small"><tr><td colspan="4" class="text-end">Total HT</td><td class="text-end fw-semibold"><?= e(money($inv['subtotal'])) ?></td></tr><tr><td colspan="4" class="text-end">TVA récupérable</td><td class="text-end"><?= e(money($inv['tax_total'])) ?></td></tr>
        <tr class="fs-6"><td colspan="4" class="text-end fw-bold">Total TTC</td><td class="text-end fw-bold"><?= e(money($inv['total'])) ?></td></tr></tfoot></table></div>
      <?php if ((int) $inv['stock_received']): ?><div class="card-footer small text-success"><i class="bi bi-box-arrow-in-down"></i> Articles entrés en stock à l'enregistrement de cette facture.</div><?php endif; ?></div>
    <div class="card mb-4"><div class="card-header fw-semibold">Règlements</div><div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>N°</th><th>Date</th><th>Mode</th><th>Référence</th><th class="text-end">Montant</th><th></th></tr></thead><tbody>
      <?php if (!$payments): ?><tr><td colspan="6" class="text-body-secondary small p-3">Aucun règlement.</td></tr><?php endif; ?>
      <?php foreach ($payments as $pm): ?><tr class="<?= $pm['status'] === 'cancelled' ? 'text-decoration-line-through text-body-secondary' : '' ?>"><td><?= e($pm['number']) ?></td><td><?= e(format_date($pm['payment_date'])) ?></td><td><?= e($pm['method']) ?></td><td><?= e($pm['reference'] ?? '') ?></td><td class="text-end"><?= e(money($pm['amount'])) ?></td>
        <td class="text-end"><?php if ($pm['status'] === 'valid' && can('purchases.pay')): ?><form method="post" action="<?= e(url('purchases/payments/' . $pm['id'] . '/cancel')) ?>" class="d-inline" data-prompt="Motif de l'annulation du règlement <?= e($pm['number']) ?> :" data-prompt-field="reason"><?= csrf_field() ?><input type="hidden" name="reason"><button class="btn btn-sm btn-link text-danger p-0">Annuler</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
    <?php if ($returns): ?><div class="card mb-4"><div class="card-header fw-semibold">Retours</div><ul class="list-group list-group-flush small">
      <?php foreach ($returns as $r): ?><li class="list-group-item d-flex justify-content-between"><a href="<?= e(url('purchases/returns/' . $r['id'])) ?>"><?= e($r['number']) ?> — <?= e($r['reason']) ?></a><span><?= e(money($r['total'])) ?> <?= PS::badge(PS::RETURN_STATUSES, $r['status']) ?></span></li><?php endforeach; ?></ul></div><?php endif; ?>
  </div>
  <div class="col-xl-4">
    <?php if ($open && can('purchases.pay')): ?>
      <form class="card mb-4" method="post" action="<?= e(url('purchases/payments')) ?>"><?= csrf_field() ?>
        <input type="hidden" name="supplier_id" value="<?= (int) $inv['supplier_id'] ?>"><input type="hidden" name="purchase_invoice_id" value="<?= (int) $inv['id'] ?>"><input type="hidden" name="back" value="purchases/invoices/<?= (int) $inv['id'] ?>">
        <div class="card-header fw-semibold">Enregistrer un règlement</div><div class="card-body row g-2">
          <div class="col-6"><label class="form-label small" for="pay-amount">Montant</label><input class="form-control" id="pay-amount" name="amount" inputmode="decimal" value="<?= e(number_fr($inv['due'], 2)) ?>" required></div>
          <div class="col-6"><label class="form-label small" for="pay-date">Date</label><input type="date" class="form-control" id="pay-date" name="payment_date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
          <div class="col-12"><label class="form-label small" for="pay-method">Mode</label><select class="form-select" id="pay-method" name="payment_method_id" required><?php foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?><?= $m['affects_cash'] ? ($cashOpen ? ' (sortie de caisse)' : ' (caisse fermée)') : '' ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><label class="form-label small" for="pay-ref">Référence (n° chèque, virement…)</label><input class="form-control" id="pay-ref" name="reference" maxlength="100"></div>
          <div class="col-12"><button class="btn btn-dark w-100"><i class="bi bi-cash-coin"></i> Enregistrer le règlement</button></div>
        </div></form>
    <?php endif; ?>
    <div class="card"><div class="card-body small">
      <div><span class="text-body-secondary">Saisie par :</span> <?= e($inv['user_name'] ?? '—') ?>, le <?= e(format_date($inv['created_at'], true)) ?></div>
      <?php if ($inv['notes']): ?><div class="mt-2"><?= nl2br(e($inv['notes'])) ?></div><?php endif; ?>
      <?php if (can('purchases.manage') && $inv['status'] !== 'cancelled'): ?><form class="mt-3" method="post" action="<?= e(url('purchases/invoices/' . $inv['id'] . '/cancel')) ?>" data-confirm="Annuler la facture <?= e($inv['number']) ?> ?<?= (int) $inv['stock_received'] ? ' Les entrées en stock seront contre-passées.' : '' ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-x-circle"></i> Annuler la facture</button></form><?php endif; ?>
    </div></div>
  </div>
</div>
