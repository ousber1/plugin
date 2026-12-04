<?php /** Liste des dépenses. Variables : $f, $p, $expenses, $totals, $byCategory, $due, $categories, $methods, $suppliers, $machines */
$q = current_query(); unset($q['page']); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-receipt-cutoff"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Charges de l'agence avec justificatifs. Les paiements en espèces sortent automatiquement de la caisse ouverte.</p></div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (can('reports.export')): ?><a class="btn btn-outline-secondary" href="<?= e(url('expenses/export', $q)) ?>"><i class="bi bi-filetype-csv"></i> Exporter</a><?php endif; ?>
    <?php if (can('expenses.create')): ?><a class="btn btn-dark" href="<?= e(url('expenses/create')) ?>"><i class="bi bi-plus-lg"></i> Nouvelle dépense</a><?php endif; ?>
  </div>
</div>
<?= App\Core\View::partial('finance_nav', ['active' => 'expenses']) ?>
<?php if ($due): ?>
  <div class="alert alert-info"><div class="fw-semibold mb-1"><i class="bi bi-alarm"></i> Dépenses récurrentes à échéance (7 jours)</div>
    <ul class="mb-0 small"><?php foreach ($due as $r): ?>
      <li><?= e($r['description']) ?> — <?= e(money($r['amount'])) ?> — <span class="<?= $r['next_date'] < date('Y-m-d') ? 'text-danger fw-semibold' : '' ?>"><?= e(format_date($r['next_date'])) ?></span>
        <?php if (can('expenses.create')): ?> · <a href="<?= e(url('expenses/create', ['recurring' => $r['id']])) ?>">Saisir</a><?php endif; ?></li>
    <?php endforeach; ?></ul></div>
<?php endif; ?>
<form class="card card-body mb-3" method="get" action="<?= e(url('expenses')) ?>"><?= route_field('expenses') ?>
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small" for="from">Du</label><input type="date" class="form-control" id="from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="to">Au</label><input type="date" class="form-control" id="to" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="category">Catégorie</label><select class="form-select" id="category" name="category"><option value="">Toutes</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $f['category'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="method">Paiement</label><select class="form-select" id="method" name="method"><option value="">Tous</option><?php foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $f['method'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="supplier">Fournisseur</label><select class="form-select" id="supplier" name="supplier"><option value="">Tous</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $f['supplier'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Libellé, n°, réf."></div>
    <div class="col-12 d-flex flex-wrap gap-2">
      <button class="btn btn-dark btn-sm"><i class="bi bi-funnel"></i> Filtrer</button>
      <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('expenses', ['from' => date('Y-m-d'), 'to' => date('Y-m-d')])) ?>">Aujourd'hui</a>
      <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('expenses')) ?>">Ce mois</a>
      <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('expenses', ['from' => date('Y-m-01', strtotime('first day of last month')), 'to' => date('Y-m-t', strtotime('first day of last month'))])) ?>">Mois dernier</a>
      <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('expenses', ['from' => date('Y-01-01'), 'to' => date('Y-12-31')])) ?>">Cette année</a>
    </div>
  </div>
</form>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Total TTC</div><div class="fs-4 fw-bold"><?= e(money($totals['ttc'])) ?></div><div class="small text-body-secondary"><?= (int) $totals['n'] ?> dépense(s)</div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Total HT (charge)</div><div class="fs-4 fw-bold"><?= e(money($totals['ttc'] - $totals['tax'])) ?></div><div class="small text-body-secondary">TVA récupérable <?= e(money($totals['tax'])) ?></div></div></div>
  <div class="col-lg-6"><div class="card card-body h-100"><div class="small text-body-secondary mb-2">Répartition par catégorie</div>
    <?php if (!$byCategory): ?><div class="small text-body-secondary">Aucune dépense sur la période.</div><?php endif; ?>
    <?php foreach (array_slice($byCategory, 0, 5) as $c): $pct = $totals['ttc'] > 0 ? $c['total'] / $totals['ttc'] * 100 : 0; ?>
      <div class="d-flex justify-content-between small"><span><span class="d-inline-block rounded-circle me-1" style="width:.6rem;height:.6rem;background:<?= e($c['color']) ?>"></span><?= e($c['name']) ?></span><span class="fw-semibold"><?= e(money($c['total'])) ?> <span class="text-body-secondary fw-normal">(<?= e(number_fr($pct, 0)) ?> %)</span></span></div>
      <div class="progress mb-1" style="height:4px"><div class="progress-bar" style="width:<?= round($pct, 1) ?>%;background:<?= e($c['color']) ?>"></div></div>
    <?php endforeach; ?></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Date</th><th>N°</th><th>Description</th><th>Catégorie</th><th>Paiement</th><th class="text-end">TTC</th><th></th></tr></thead>
  <tbody>
  <?php if (!$expenses): ?><tr><td colspan="7"><div class="hoc-empty"><i class="bi bi-receipt"></i>Aucune dépense sur cette période.</div></td></tr><?php endif; ?>
  <?php foreach ($expenses as $x): ?>
    <tr>
      <td class="text-nowrap"><?= e(format_date($x['expense_date'])) ?></td>
      <td class="small"><code><?= e($x['number']) ?></code><?= $x['recurring_expense_id'] ? ' <i class="bi bi-arrow-repeat text-body-secondary" title="Dépense récurrente"></i>' : '' ?></td>
      <td><?= e($x['description']) ?><div class="small text-body-secondary"><?= e(implode(' · ', array_filter([$x['supplier'], $x['machine'] ? 'Machine : ' . $x['machine'] : null, $x['reference'] ? 'Réf. ' . $x['reference'] : null, $x['full_name']]))) ?></div></td>
      <td><span class="badge" style="background:<?= e($x['color']) ?>"><?= e($x['category']) ?></span></td>
      <td class="small"><?= e($x['method'] ?? '—') ?><?= $x['cash_session_id'] ? ' <i class="bi bi-cash-stack text-body-secondary" title="Sortie de caisse"></i>' : '' ?></td>
      <td class="text-end fw-semibold text-nowrap"><?= e(money($x['amount'])) ?><?php if ((float) $x['tax_amount'] > 0): ?><div class="small text-body-secondary fw-normal">dont TVA <?= e(money($x['tax_amount'])) ?></div><?php endif; ?></td>
      <td class="text-end text-nowrap">
        <?php if ($x['attachment']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('expenses/' . $x['id'] . '/attachment', ['inline' => 1])) ?>" target="_blank" rel="noopener" title="Justificatif"><i class="bi bi-paperclip"></i></a><?php endif; ?>
        <?php if (can('expenses.edit')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('expenses/' . $x['id'] . '/edit')) ?>" title="Modifier"><i class="bi bi-pencil"></i></a><?php endif; ?>
        <?php if (can('expenses.delete')): ?><form method="post" action="<?= e(url('expenses/' . $x['id'] . '/delete')) ?>" class="d-inline" data-confirm="Supprimer la dépense <?= e($x['number']) ?> ?<?= $x['cash_session_id'] ? ' La sortie de caisse sera contre-passée.' : '' ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="Supprimer"><i class="bi bi-trash"></i></button></form><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
