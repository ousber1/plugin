<?php /** Balance âgée clients / fournisseurs. Variables : $side, $rows, $totals, $asOf, $q, $overdueOnly */
use App\Services\DebtService;
$isC = $side === 'customers';
$base = $isC ? 'debts/customers' : 'debts/suppliers';
$qs = current_query(); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi <?= $isC ? 'bi-person-exclamation' : 'bi-hourglass-split' ?>"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0"><?= $isC ? 'Montants dus par les clients (factures et tickets à crédit), classés par retard.' : 'Montants dus aux fournisseurs, classés par retard d\'échéance.' ?> Règlements imputés sur les pièces les plus anciennes.</p></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url($base, current_query(['format' => 'print']))) ?>" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Imprimer</a>
    <?php if (can('reports.export')): ?><a class="btn btn-outline-secondary" href="<?= e(url($base, current_query(['format' => 'pdf']))) ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
      <a class="btn btn-outline-secondary" href="<?= e(url($base, current_query(['format' => 'csv']))) ?>"><i class="bi bi-filetype-csv"></i> CSV</a><?php endif; ?>
  </div>
</div>
<ul class="nav nav-pills gap-1 mb-3">
  <?php if (can('customers.view')): ?><li class="nav-item"><a class="nav-link <?= $isC ? 'active' : '' ?>" href="<?= e(url('debts/customers')) ?>"><i class="bi bi-people"></i> Clients</a></li><?php endif; ?>
  <?php if (can('purchases.view')): ?><li class="nav-item"><a class="nav-link <?= !$isC ? 'active' : '' ?>" href="<?= e(url('debts/suppliers')) ?>"><i class="bi bi-truck"></i> Fournisseurs</a></li><?php endif; ?>
</ul>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Total dû</div><div class="fs-4 fw-bold"><?= e(money($totals['balance'])) ?></div><div class="small text-body-secondary"><?= count($rows) ?> <?= $isC ? 'client(s)' : 'fournisseur(s)' ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Dont échu</div><div class="fs-4 fw-bold text-danger"><?= e(money($totals['overdue'])) ?></div><div class="small text-body-secondary"><?= $totals['balance'] > 0 ? e(number_fr($totals['overdue'] / $totals['balance'] * 100, 0)) . ' % du total' : '' ?></div></div></div>
  <div class="col-lg-6"><div class="card card-body h-100"><div class="small text-body-secondary mb-2">Répartition par ancienneté</div>
    <div class="progress" style="height:14px" role="img" aria-label="Répartition par ancienneté">
      <?php $colors = ['current' => 'var(--series-3)', 'd30' => 'var(--series-1)', 'd60' => 'var(--series-6)', 'd90' => 'var(--series-2)', 'd90p' => 'var(--series-5)'];
      foreach (DebtService::BUCKETS as $k => $l): $pct = $totals['balance'] > 0 ? $totals[$k] / $totals['balance'] * 100 : 0; if ($pct <= 0) continue; ?>
        <div class="progress-bar" style="width:<?= round($pct, 2) ?>%;background:<?= $colors[$k] ?>" title="<?= e($l . ' : ' . money($totals[$k])) ?>"></div><?php endforeach; ?></div>
    <div class="d-flex flex-wrap gap-3 mt-2 small"><?php foreach (DebtService::BUCKETS as $k => $l): ?><span><span class="d-inline-block rounded-circle me-1" style="width:.6rem;height:.6rem;background:<?= $colors[$k] ?>"></span><?= e($l) ?> <strong><?= e(money($totals[$k])) ?></strong></span><?php endforeach; ?></div></div></div>
</div>
<form class="card card-body mb-3" method="get" action="<?= e(url($base)) ?>"><?= route_field($base) ?>
  <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label small" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nom ou code"></div>
    <div class="col-6 col-md-3"><label class="form-label small" for="as_of">Situation au</label><input type="date" class="form-control" id="as_of" name="as_of" value="<?= e($asOf) ?>" max="<?= date('Y-m-d') ?>"></div>
    <div class="col-6 col-md-3"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="overdue" name="overdue" value="1" <?= $overdueOnly ? 'checked' : '' ?>><label class="form-check-label" for="overdue">Échus uniquement</label></div></div>
    <div class="col-md-2"><button class="btn btn-dark w-100"><i class="bi bi-funnel"></i> Filtrer</button></div>
  </div></form>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th><?= $isC ? 'Client' : 'Fournisseur' ?></th><?php foreach (DebtService::BUCKETS as $l): ?><th class="text-end"><?= e($l) ?></th><?php endforeach; ?><th class="text-end">Solde dû</th><th></th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="8"><div class="hoc-empty"><i class="bi bi-check2-circle"></i><?= $isC ? 'Aucune créance client.' : 'Aucune dette fournisseur.' ?></div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr><td><a class="fw-semibold text-reset" href="<?= e(url(($isC ? 'customers/' : 'suppliers/') . $r['id'])) ?>"><?= e($r['name']) ?></a>
        <div class="small text-body-secondary"><code><?= e($r['code']) ?></code><?= $r['max_late'] > 0 ? ' · <span class="text-danger">' . (int) $r['max_late'] . ' j de retard max.</span>' : '' ?><?= $r['last_payment'] ? ' · dernier règlement ' . e(format_date($r['last_payment'])) : '' ?>
          <?= $isC && $r['credit_limit'] > 0 && $r['balance'] > $r['credit_limit'] ? ' · <span class="badge text-bg-danger">Plafond dépassé</span>' : '' ?></div>
        <details class="small mt-1"><summary class="text-body-secondary"><?= count($r['open']) ?> pièce(s) ouverte(s)</summary><ul class="mb-0 ps-3">
          <?php foreach ($r['open'] as $o): ?><li><?= e($o['ref']) ?> — <?= e(money($o['left'])) ?> — échéance <?= e(format_date($o['due_date'])) ?><?= $o['late'] ? ' <span class="text-danger">(' . (int) $o['late'] . ' j)</span>' : '' ?></li><?php endforeach; ?></ul></details></td>
      <?php foreach (DebtService::BUCKETS as $k => $_): ?><td class="text-end text-nowrap <?= $k !== 'current' && $r[$k] > 0 ? 'text-danger' : '' ?>"><?= $r[$k] > 0 ? e(money($r[$k], false)) : '<span class="text-body-tertiary">—</span>' ?></td><?php endforeach; ?>
      <td class="text-end fw-bold text-nowrap"><?= e(money($r['balance'])) ?></td>
      <td class="text-end text-nowrap">
        <?php if ($isC): ?>
          <?php if ($r['phone']): ?><a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" title="Relance WhatsApp" href="<?= e(whatsapp_link($r['phone'], 'Bonjour ' . $r['name'] . ', sauf erreur de notre part, votre compte chez ' . setting('business_name') . ' présente un solde de ' . money($r['balance']) . '. Merci de nous contacter pour le règlement.')) ?>"><i class="bi bi-whatsapp"></i></a><?php endif; ?>
          <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('customers/' . $r['id'] . '/statement')) ?>" target="_blank" rel="noopener" title="Relevé"><i class="bi bi-file-earmark-text"></i></a>
          <?php if (can('payments.create')): ?><a class="btn btn-sm btn-dark" href="<?= e(url('payments/create', ['customer' => $r['id']])) ?>" title="Encaisser"><i class="bi bi-cash"></i></a><?php endif; ?>
        <?php else: ?>
          <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('suppliers/' . $r['id'] . '/statement')) ?>" target="_blank" rel="noopener" title="Relevé"><i class="bi bi-file-earmark-text"></i></a>
          <?php if (can('purchases.pay')): ?><a class="btn btn-sm btn-dark" href="<?= e(url('suppliers/' . $r['id'])) ?>" title="Régler"><i class="bi bi-cash-coin"></i></a><?php endif; ?>
        <?php endif; ?></td></tr>
  <?php endforeach; ?></tbody>
  <?php if ($rows): ?><tfoot><tr class="fw-bold"><td>Total</td><?php foreach (DebtService::BUCKETS as $k => $_): ?><td class="text-end text-nowrap"><?= e(money($totals[$k], false)) ?></td><?php endforeach; ?><td class="text-end text-nowrap"><?= e(money($totals['balance'])) ?></td><td></td></tr></tfoot><?php endif; ?>
</table></div></div>
