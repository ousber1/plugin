<?php /** Règlements fournisseurs. Variables : $rows, $p, $from, $to, $supplier, $method, $suppliers, $methods, $cashOpen, $total, $byMethod */ ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-cash-coin"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Sans facture précisée, un règlement est imputé aux factures les plus anciennes ; le reliquat reste en acompte.</p></div>
  <div class="d-flex gap-2">
    <?php if (can('reports.export')): ?><a class="btn btn-outline-secondary" href="<?= e(url('purchases/payments', current_query(['export' => 1]))) ?>"><i class="bi bi-filetype-csv"></i> Exporter</a><?php endif; ?>
    <?php if (can('purchases.pay')): ?><button class="btn btn-dark" data-bs-toggle="collapse" data-bs-target="#pay-form" aria-expanded="false"><i class="bi bi-plus-lg"></i> Nouveau règlement</button><?php endif; ?></div>
</div>
<?= App\Core\View::partial('purchase_nav', ['active' => 'purchases/payments']) ?>
<?php if (can('purchases.pay')): ?>
<form class="collapse card mb-3<?= old('amount') ? ' show' : '' ?>" id="pay-form" method="post" action="<?= e(url('purchases/payments')) ?>"><?= csrf_field() ?><input type="hidden" name="back" value="purchases/payments">
  <div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small" for="pf-sup">Fournisseur *</label><select class="form-select" id="pf-sup" name="supplier_id" required><option value="">Choisir…</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) old('supplier_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="pf-amount">Montant *</label><input class="form-control" id="pf-amount" name="amount" inputmode="decimal" value="<?= e(old('amount')) ?>" required></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="pf-date">Date</label><input type="date" class="form-control" id="pf-date" name="payment_date" value="<?= e(old('payment_date', date('Y-m-d'))) ?>" max="<?= date('Y-m-d') ?>" required></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="pf-method">Mode *</label><select class="form-select" id="pf-method" name="payment_method_id" required><?php foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) old('payment_method_id') === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?><?= $m['affects_cash'] && !$cashOpen ? ' (caisse fermée)' : '' ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="pf-ref">Référence</label><input class="form-control" id="pf-ref" name="reference" value="<?= e(old('reference')) ?>" maxlength="100"></div>
    <div class="col-md-1"><button class="btn btn-dark w-100" aria-label="Enregistrer"><i class="bi bi-check-lg"></i></button></div>
  </div></form>
<?php endif; ?>
<form class="card card-body mb-3" method="get" action="<?= e(url('purchases/payments')) ?>"><?= route_field('purchases/payments') ?>
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small" for="from">Du</label><input type="date" class="form-control" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="to">Au</label><input type="date" class="form-control" id="to" name="to" value="<?= e($to) ?>"></div>
    <div class="col-md-3"><label class="form-label small" for="supplier">Fournisseur</label><select class="form-select" id="supplier" name="supplier"><option value="">Tous</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $supplier === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small" for="method">Mode</label><select class="form-select" id="method" name="method"><option value="">Tous</option><?php foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $method === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><button class="btn btn-dark w-100"><i class="bi bi-funnel"></i> Filtrer</button></div>
  </div></form>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card card-body h-100"><div class="small text-body-secondary">Total réglé sur la période</div><div class="fs-4 fw-bold"><?= e(money($total)) ?></div></div></div>
  <div class="col-md-8"><div class="card card-body h-100"><div class="small text-body-secondary mb-1">Par mode</div><div class="d-flex flex-wrap gap-3">
    <?php if (!$byMethod): ?><span class="small text-body-secondary">—</span><?php endif; ?>
    <?php foreach ($byMethod as $b): ?><div><div class="small"><?= e($b['name']) ?></div><div class="fw-semibold"><?= e(money($b['total'])) ?></div></div><?php endforeach; ?></div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>N°</th><th>Date</th><th>Fournisseur</th><th>Imputation</th><th>Mode</th><th class="text-end">Montant</th><th></th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="7"><div class="hoc-empty"><i class="bi bi-cash"></i>Aucun règlement sur la période.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): $x = $r['status'] === 'cancelled'; ?>
    <tr class="<?= $x ? 'text-body-secondary' : '' ?>"><td><span class="<?= $x ? 'text-decoration-line-through' : 'fw-semibold' ?>"><?= e($r['number']) ?></span><?= $x ? ' <span class="badge text-bg-secondary">Annulé</span>' : '' ?><?= $r['cash_session_id'] ? ' <i class="bi bi-cash-stack" title="Sortie de caisse"></i>' : '' ?></td>
      <td class="text-nowrap"><?= e(format_date($r['payment_date'])) ?></td><td><a class="text-reset" href="<?= e(url('suppliers/' . $r['supplier_id'])) ?>"><?= e($r['supplier']) ?></a></td>
      <td><?= $r['invoice'] ? '<a href="' . e(url('purchases/invoices/' . $r['purchase_invoice_id'])) . '">' . e($r['invoice']) . '</a>' : '<span class="badge text-bg-info">Acompte</span>' ?></td>
      <td class="small"><?= e($r['method']) ?><?= $r['reference'] ? '<div class="text-body-secondary">' . e($r['reference']) . '</div>' : '' ?></td>
      <td class="text-end fw-semibold text-nowrap"><?= e(money($r['amount'])) ?></td>
      <td class="text-end"><?php if (!$x && can('purchases.pay')): ?><form method="post" action="<?= e(url('purchases/payments/' . $r['id'] . '/cancel')) ?>" data-prompt="Motif de l'annulation du règlement <?= e($r['number']) ?> :" data-prompt-field="reason"><?= csrf_field() ?><input type="hidden" name="reason"><button class="btn btn-sm btn-outline-danger" title="Annuler"><i class="bi bi-x-lg"></i></button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
