<?php /** Analyse des dépenses. Variables : $year, $month, $cats, $matrix, $prev, $daily, $bySupplier, $byMachine */
$months = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];
$used = array_values(array_filter($cats, static fn($c) => isset($matrix[(int) $c['id']])));
$colTotals = array_fill(1, 12, 0.0);
foreach ($matrix as $row) { foreach ($row as $m => $t) { $colTotals[$m] += $t; } }
$yearTotal = array_sum($colTotals);
$prevTotal = array_sum(array_map('floatval', $prev));
$monthsElapsed = $year < (int) date('Y') ? 12 : ($year > (int) date('Y') ? 0 : (int) date('n'));
$cfgYear = ['type' => 'bar', 'stacked' => true, 'labels' => $months, 'datasets' => array_map(static fn($c) => [
    'label' => $c['name'], 'color' => $c['color'], 'data' => array_map(static fn($m) => round($matrix[(int) $c['id']][$m] ?? 0, 2), range(1, 12))], $used)];
$dim = (int) date('t', strtotime($month . '-01'));
$dmap = array_column($daily, 'total', 'd');
$cfgDay = ['type' => 'bar', 'labels' => array_map('strval', range(1, $dim)), 'datasets' => [['label' => 'Dépenses TTC', 'color' => 'series-2',
    'data' => array_map(static fn($d) => round((float) ($dmap[sprintf('%s-%02d', $month, $d)] ?? 0), 2), range(1, $dim))]]]; ?>
<div class="hoc-page-head"><div><h1 class="h3 fw-bold mb-1"><i class="bi bi-graph-up"></i> <?= e($title) ?></h1>
  <p class="text-body-secondary mb-0">Montants TTC par catégorie, mois par mois, avec comparaison à l'année précédente.</p></div>
  <form method="get" action="<?= e(url('expenses/analytics')) ?>" class="d-flex gap-2"><?= route_field('expenses/analytics') ?>
    <select class="form-select" name="year" aria-label="Année" onchange="this.form.submit()"><?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 5; $y--): ?><option <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
    <input type="month" class="form-control" name="month" value="<?= e($month) ?>" aria-label="Mois du détail journalier" onchange="this.form.submit()"></form></div>
<?= App\Core\View::partial('finance_nav', ['active' => 'expenses/analytics']) ?>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Total <?= $year ?></div><div class="fs-4 fw-bold"><?= e(money($yearTotal)) ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Moyenne mensuelle</div><div class="fs-4 fw-bold"><?= e(money($monthsElapsed ? $yearTotal / $monthsElapsed : 0)) ?></div><div class="small text-body-secondary">sur <?= $monthsElapsed ?> mois</div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Total <?= $year - 1 ?></div><div class="fs-4 fw-bold"><?= e(money($prevTotal)) ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary">Plus gros poste</div>
    <?php $top = null; foreach ($used as $c) { $t = array_sum($matrix[(int) $c['id']]); if (!$top || $t > $top[1]) { $top = [$c['name'], $t]; } } ?>
    <div class="fs-5 fw-bold text-truncate"><?= e($top[0] ?? '—') ?></div><div class="small text-body-secondary"><?= $top ? e(money($top[1])) . ' (' . e(number_fr($yearTotal > 0 ? $top[1] / $yearTotal * 100 : 0, 0)) . ' %)' : '' ?></div></div></div>
</div>
<div class="card mb-3"><div class="card-header fw-semibold">Dépenses mensuelles par catégorie — <?= $year ?></div><div class="card-body">
  <?php if (!$used): ?><div class="hoc-empty"><i class="bi bi-bar-chart"></i>Aucune dépense en <?= $year ?>.</div>
  <?php else: ?><?= App\Core\View::partial('chart', ['id' => 'chartYear', 'cfg' => $cfgYear, 'height' => 300, 'label' => 'Dépenses mensuelles par catégorie']) ?><?php endif; ?></div></div>
<?php if ($used): ?>
<div class="card mb-3"><div class="table-responsive"><table class="table table-sm align-middle mb-0 small">
  <thead><tr><th>Catégorie</th><?php foreach ($months as $m): ?><th class="text-end"><?= $m ?></th><?php endforeach; ?><th class="text-end">Total</th><th class="text-end"><?= $year - 1 ?></th><th class="text-end">Évol.</th></tr></thead><tbody>
  <?php foreach ($used as $c): $row = $matrix[(int) $c['id']]; $t = array_sum($row); $pv = (float) ($prev[$c['id']] ?? 0); ?>
    <tr><td class="text-nowrap"><span class="d-inline-block rounded-circle me-1" style="width:.6rem;height:.6rem;background:<?= e($c['color']) ?>"></span><?= e($c['name']) ?></td>
      <?php for ($m = 1; $m <= 12; $m++): ?><td class="text-end text-nowrap"><?= isset($row[$m]) ? e(money($row[$m], false)) : '<span class="text-body-tertiary">—</span>' ?></td><?php endfor; ?>
      <td class="text-end fw-semibold text-nowrap"><?= e(money($t, false)) ?></td><td class="text-end text-nowrap text-body-secondary"><?= $pv ? e(money($pv, false)) : '—' ?></td>
      <td class="text-end text-nowrap"><?= $pv > 0 ? '<span class="' . ($t > $pv ? 'text-danger' : 'text-success') . '">' . ($t > $pv ? '+' : '') . e(number_fr(($t - $pv) / $pv * 100, 0)) . ' %</span>' : '—' ?></td></tr>
  <?php endforeach; ?>
  </tbody><tfoot><tr class="fw-bold"><td>Total</td><?php for ($m = 1; $m <= 12; $m++): ?><td class="text-end text-nowrap"><?= e(money($colTotals[$m], false)) ?></td><?php endfor; ?><td class="text-end text-nowrap"><?= e(money($yearTotal, false)) ?></td><td class="text-end text-nowrap"><?= e(money($prevTotal, false)) ?></td><td></td></tr></tfoot></table></div></div>
<?php endif; ?>
<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header fw-semibold">Dépenses journalières — <?= e(format_date($month . '-01')) ?> au <?= e(format_date($month . '-' . $dim)) ?></div><div class="card-body">
    <?php if (!$daily): ?><div class="hoc-empty"><i class="bi bi-calendar"></i>Aucune dépense ce mois.</div><?php else: ?><?= App\Core\View::partial('chart', ['id' => 'chartDay', 'cfg' => $cfgDay, 'height' => 240, 'label' => 'Dépenses journalières']) ?>
      <div class="small text-body-secondary mt-2">Total du mois : <strong><?= e(money(array_sum(array_column($daily, 'total')))) ?></strong> — <?= (int) array_sum(array_column($daily, 'n')) ?> dépense(s)</div><?php endif; ?></div></div></div>
  <div class="col-lg-3"><div class="card h-100"><div class="card-header fw-semibold">Top fournisseurs</div><ul class="list-group list-group-flush small">
    <?php if (!$bySupplier): ?><li class="list-group-item text-body-secondary">Aucune dépense rattachée à un fournisseur.</li><?php endif; ?>
    <?php foreach ($bySupplier as $s): ?><li class="list-group-item d-flex justify-content-between"><a class="text-reset text-truncate me-2" href="<?= e(url('expenses', ['supplier' => $s['id'], 'from' => $year . '-01-01', 'to' => $year . '-12-31'])) ?>"><?= e($s['name']) ?></a><span class="fw-semibold text-nowrap"><?= e(money($s['total'])) ?></span></li><?php endforeach; ?></ul></div></div>
  <div class="col-lg-3"><div class="card h-100"><div class="card-header fw-semibold">Par machine</div><ul class="list-group list-group-flush small">
    <?php if (!$byMachine): ?><li class="list-group-item text-body-secondary">Aucune dépense rattachée à une machine.</li><?php endif; ?>
    <?php foreach ($byMachine as $m): ?><li class="list-group-item d-flex justify-content-between"><a class="text-reset text-truncate me-2" href="<?= e(url('machines/' . $m['id'])) ?>"><?= e($m['name']) ?></a><span class="fw-semibold text-nowrap"><?= e(money($m['total'])) ?></span></li><?php endforeach; ?></ul></div></div>
</div>
