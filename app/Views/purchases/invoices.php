<?php /** Factures fournisseurs. Variables : $rows, $p, $f, $suppliers, $totals, $overdue */
use App\Services\PurchaseService as PS;
$q = current_query(); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-file-earmark-text"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Factures reçues, échéances et reste à payer. Joignez le scan de chaque facture.</p></div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (can('reports.export')): ?><a class="btn btn-outline-secondary" href="<?= e(url('purchases/invoices/export', $q)) ?>"><i class="bi bi-filetype-csv"></i> Exporter</a><?php endif; ?>
    <?php if (can('purchases.manage')): ?><a class="btn btn-dark" href="<?= e(url('purchases/invoices/create')) ?>"><i class="bi bi-plus-lg"></i> Nouvelle facture</a><?php endif; ?></div>
</div>
<?= App\Core\View::partial('purchase_nav', ['active' => 'purchases/invoices']) ?>
<?php if ((int) $overdue['n'] > 0): ?><div class="alert alert-warning d-flex justify-content-between flex-wrap gap-2"><span><i class="bi bi-exclamation-triangle"></i> <strong><?= (int) $overdue['n'] ?></strong> facture(s) échue(s) non soldée(s) : <strong><?= e(money($overdue['due'])) ?></strong></span>
  <a href="<?= e(url('purchases/invoices', ['status' => 'overdue'])) ?>">Afficher</a></div><?php endif; ?>
<form class="card card-body mb-3" method="get" action="<?= e(url('purchases/invoices')) ?>"><?= route_field('purchases/invoices') ?>
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small" for="from">Du</label><input type="date" class="form-control" id="from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="to">Au</label><input type="date" class="form-control" id="to" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="col-md-3"><label class="form-label small" for="supplier">Fournisseur</label><select class="form-select" id="supplier" name="supplier"><option value="">Tous</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $f['supplier'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small" for="status">Statut</label><select class="form-select" id="status" name="status"><option value="">Tous</option>
      <option value="open" <?= $f['status'] === 'open' ? 'selected' : '' ?>>À payer (toutes dates)</option><option value="overdue" <?= $f['status'] === 'overdue' ? 'selected' : '' ?>>Échues</option>
      <?php foreach (PS::INVOICE_STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="N°, fournisseur"></div>
    <div class="col-md-1"><button class="btn btn-dark w-100" aria-label="Filtrer"><i class="bi bi-funnel"></i></button></div>
  </div></form>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-4"><div class="card card-body"><div class="small text-body-secondary">Factures</div><div class="fs-4 fw-bold"><?= (int) $totals['n'] ?></div></div></div>
  <div class="col-6 col-md-4"><div class="card card-body"><div class="small text-body-secondary">Total facturé TTC</div><div class="fs-4 fw-bold"><?= e(money($totals['total'])) ?></div></div></div>
  <div class="col-md-4"><div class="card card-body"><div class="small text-body-secondary">Reste à payer</div><div class="fs-4 fw-bold text-danger"><?= e(money($totals['due'])) ?></div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>N°</th><th>Fournisseur</th><th>Date</th><th>Échéance</th><th>Statut</th><th class="text-end">Total TTC</th><th class="text-end">Reste dû</th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="7"><div class="hoc-empty"><i class="bi bi-file-earmark"></i>Aucune facture fournisseur.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): $late = in_array($r['status'], ['unpaid', 'partial'], true) && $r['due_date'] && $r['due_date'] < date('Y-m-d'); ?>
    <tr><td><a class="fw-semibold" href="<?= e(url('purchases/invoices/' . $r['id'])) ?>"><?= e($r['number']) ?></a><?= $r['attachment'] ? ' <i class="bi bi-paperclip text-body-secondary" title="Justificatif joint"></i>' : '' ?>
        <?php if ($r['supplier_invoice_number']): ?><div class="small text-body-secondary">Fourn. n° <?= e($r['supplier_invoice_number']) ?></div><?php endif; ?></td>
      <td><?= e($r['supplier']) ?></td><td class="text-nowrap"><?= e(format_date($r['invoice_date'])) ?></td>
      <td class="text-nowrap <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= e(format_date($r['due_date'])) ?><?= $late ? '<div class="small">' . (int) ((time() - strtotime($r['due_date'])) / 86400) . ' j de retard</div>' : '' ?></td>
      <td><?= PS::badge(PS::INVOICE_STATUSES, $r['status']) ?></td><td class="text-end text-nowrap"><?= e(money($r['total'])) ?></td>
      <td class="text-end fw-semibold text-nowrap"><?= in_array($r['status'], ['unpaid', 'partial'], true) ? e(money($r['due'])) : '—' ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
