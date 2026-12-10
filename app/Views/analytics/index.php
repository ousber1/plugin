<?php
/** Analyses. Variables : $year, $prev, $isCurrent, $periodLabel, $cur, $old, $newCustomers, $chartYoy, $chartChannels, $channelTotals,
 *  $chartCustomers, $heat, $heatMax, $hours, $days, $up, $down, $trendRange, $topCustomers */
$growth = static function (float $a, float $b): string {
    if (abs($b) < 0.005) {
        return abs($a) < 0.005 ? '<span class="text-body-secondary">—</span>' : '<span class="badge text-bg-success-subtle text-success-emphasis">nouveau</span>';
    }
    $p = ($a - $b) / abs($b) * 100;
    $cls = $p >= 0 ? 'text-success' : 'text-danger';
    return '<span class="fw-semibold ' . $cls . '"><i class="bi bi-arrow-' . ($p >= 0 ? 'up' : 'down') . '-right"></i> ' . e(number_fr(abs($p), 1)) . ' %</span>';
};
$kpis = [
    ['Chiffre d\'affaires HT', money($cur['revenue']), $growth($cur['revenue'], $old['revenue']), 'bi-graph-up-arrow', money($old['revenue'])],
    ['Marge brute', money($cur['margin']) , $growth($cur['margin'], $old['margin']), 'bi-pie-chart', number_fr($cur['marginPct'], 1) . ' % du CA'],
    ['Ventes (tickets + factures)', number_fr($cur['docs'], 0), $growth($cur['docs'], $old['docs']), 'bi-receipt', number_fr($old['docs'], 0)],
    ['Panier moyen HT', money($cur['basket']), $growth($cur['basket'], $old['basket']), 'bi-basket', money($old['basket'])],
    ['Clients actifs', number_fr($cur['customers'], 0), $growth($cur['customers'], $old['customers']), 'bi-people', number_fr($newCustomers, 0) . ' nouveau(x)'],
    ['Résultat estimé', money($cur['margin'] - $cur['expenses']), $growth($cur['margin'] - $cur['expenses'], $old['margin'] - $old['expenses']), 'bi-cash-coin', 'dépenses ' . money($cur['expenses'])],
];
$chTotal = array_sum($channelTotals);
?>
<div class="hoc-page-head">
  <div>
    <h1 class="h3 fw-bold mb-1"><i class="bi bi-graph-up"></i> Analyses</h1>
    <p class="text-body-secondary mb-0">Tendances et comparaison <?= (int) $year ?> / <?= (int) $prev ?><?= $isCurrent ? ' à date égale' : '' ?> · <?= e($periodLabel) ?></p>
  </div>
  <form class="d-flex gap-2 align-items-center" method="get" action="<?= e(url('analytics')) ?>"><?= route_field('analytics') ?>
    <label class="small text-body-secondary" for="a-year">Année</label>
    <select class="form-select" id="a-year" name="year" onchange="this.form.submit()">
      <?php for ($y = (int) date('Y'); $y >= (int) date('Y') - 6; $y--): ?><option <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?>
    </select>
    <noscript><button class="btn btn-dark">OK</button></noscript>
  </form>
</div>

<div class="row g-3 mb-3">
  <?php foreach ($kpis as [$label, $value, $g, $icon, $sub]): ?>
    <div class="col-6 col-lg-4 col-xxl-2">
      <div class="card h-100 hoc-kpi"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div class="hoc-kpi-label"><?= e($label) ?></div><i class="bi <?= e($icon) ?> text-body-secondary"></i>
        </div>
        <div class="hoc-kpi-value hoc-kpi-value-sm" title="<?= e($value) ?>"><?= e($value) ?></div>
        <div class="d-flex flex-wrap justify-content-between gap-1 small"><span><?= $g ?></span><span class="hoc-kpi-sub" title="<?= (int) $prev ?>"><?= e($sub) ?></span></div>
      </div></div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-8">
    <div class="card h-100"><div class="card-body">
      <h2 class="h6 fw-bold mb-3">Chiffre d'affaires HT mensuel — <?= (int) $year ?> comparé à <?= (int) $prev ?></h2>
      <?php App\Core\View::partial('chart', ['id' => 'chYoy', 'cfg' => $chartYoy, 'height' => 300, 'label' => 'Chiffre d\'affaires mensuel']); ?>
    </div></div>
  </div>
  <div class="col-xl-4">
    <div class="card h-100"><div class="card-body">
      <h2 class="h6 fw-bold mb-3">Canaux de vente <?= (int) $year ?></h2>
      <?php foreach (['sale' => ['Point de vente', 'bi-shop'], 'invoice' => ['Factures', 'bi-file-earmark-text'], 'credit_note' => ['Avoirs', 'bi-arrow-counterclockwise']] as $k => [$l, $ic]):
        $v = $channelTotals[$k]; $pct = $chTotal > 0 ? max(0, $v / $chTotal * 100) : 0; ?>
        <div class="mb-3">
          <div class="d-flex justify-content-between small"><span><i class="bi <?= $ic ?>"></i> <?= e($l) ?></span><strong><?= e(money($v)) ?></strong></div>
          <?php if ($k !== 'credit_note'): ?><div class="progress mt-1" role="progressbar" aria-label="<?= e($l) ?>" aria-valuenow="<?= (int) round($pct) ?>" aria-valuemin="0" aria-valuemax="100" style="height:8px"><div class="progress-bar bg-dark" style="width:<?= number_format($pct, 1, '.', '') ?>%"></div></div>
          <div class="small text-body-secondary"><?= e(number_fr($pct, 1)) ?> % du CA net</div><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php App\Core\View::partial('chart', ['id' => 'chChannels', 'cfg' => $chartChannels, 'height' => 170, 'label' => 'Canaux de vente par mois']); ?>
    </div></div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-7">
    <div class="card h-100"><div class="card-body">
      <div class="d-flex justify-content-between align-items-baseline mb-3">
        <h2 class="h6 fw-bold mb-0">Affluence en caisse — jour × heure</h2><span class="small text-body-secondary">nombre de tickets, <?= e($periodLabel) ?></span>
      </div>
      <?php if (!$heat): ?>
        <div class="hoc-empty"><i class="bi bi-calendar3"></i>Aucun ticket de caisse sur la période.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-borderless mb-0 hoc-heat">
            <thead><tr><th></th><?php foreach ($hours as $h): ?><th class="text-center small fw-normal text-body-secondary"><?= $h ?>h</th><?php endforeach; ?><th class="text-end small">Total</th></tr></thead>
            <tbody>
            <?php foreach ($days as $d => $dl): $rowN = 0; ?>
              <tr><th class="small fw-semibold text-nowrap"><?= e(mb_substr($dl, 0, 3)) ?>.</th>
              <?php foreach ($hours as $h): $c = $heat[$d][$h] ?? null; $rowN += $c['n'] ?? 0;
                $a = $c && $heatMax > 0 ? 0.12 + 0.88 * $c['n'] / $heatMax : 0; ?>
                <td class="p-0"><div class="hoc-heat-cell<?= $a > 0.6 ? ' is-hot' : '' ?>" style="--a:<?= number_format($a, 3, '.', '') ?>"
                  title="<?= e($dl . ' ' . $h . 'h – ' . ($c ? $c['n'] . ' ticket(s), ' . money($c['v']) . ' TTC' : 'aucun ticket')) ?>"><?= $c ? (int) $c['n'] : '' ?></div></td>
              <?php endforeach; ?>
              <td class="text-end small fw-semibold"><?= $rowN ?: '–' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <p class="small text-body-secondary mb-0 mt-2"><i class="bi bi-lightbulb"></i> Les cases foncées indiquent les heures de forte affluence : utile pour planifier le personnel en caisse et la production.</p>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-xl-5">
    <div class="card h-100"><div class="card-body">
      <h2 class="h6 fw-bold mb-3">Clients nouveaux et fidèles par mois</h2>
      <?php App\Core\View::partial('chart', ['id' => 'chCustomers', 'cfg' => $chartCustomers, 'height' => 260, 'label' => 'Clients nouveaux et fidèles']); ?>
      <p class="small text-body-secondary mb-0 mt-2">Un client est « nouveau » le mois de son premier achat (ticket nominatif ou facture).</p>
    </div></div>
  </div>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([['Produits en progression', $up, 'text-success', 'bi-graph-up-arrow'], ['Produits en recul', $down, 'text-danger', 'bi-graph-down-arrow']] as [$t, $list, $cls, $ic]): ?>
    <div class="col-lg-6 col-xl-4">
      <div class="card h-100"><div class="card-body">
        <h2 class="h6 fw-bold mb-1"><i class="bi <?= $ic ?> <?= $cls ?>"></i> <?= e($t) ?></h2>
        <p class="small text-body-secondary mb-2">CA HT du <?= e(format_date($trendRange[0])) ?> au <?= e(format_date($trendRange[1])) ?> comparé aux 90 jours précédents</p>
        <?php if (!$list): ?><div class="hoc-empty py-3"><i class="bi bi-dash-circle"></i>Aucun produit.</div><?php else: ?>
          <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Produit</th><th class="text-end">90 j</th><th class="text-end">Évolution</th></tr></thead>
            <tbody><?php foreach ($list as $r): ?>
              <tr><td class="small text-truncate" style="max-width:180px"><a class="link-body-emphasis" href="<?= e(url('products/' . (int) $r['product_id'])) ?>"><?= e($r['name']) ?></a></td>
                <td class="text-end small text-nowrap"><?= e(money($r['recent'])) ?></td>
                <td class="text-end small text-nowrap <?= $cls ?>"><?= $r['delta'] >= 0 ? '+' : '−' ?><?= e(money(abs($r['delta']))) ?><?= $r['pct'] !== null ? '<br><span class="text-body-secondary">' . ($r['pct'] >= 0 ? '+' : '−') . e(number_fr(abs($r['pct']), 0)) . ' %</span>' : '' ?></td></tr>
            <?php endforeach; ?></tbody>
          </table>
        <?php endif; ?>
      </div></div>
    </div>
  <?php endforeach; ?>
  <div class="col-xl-4">
    <div class="card h-100"><div class="card-body">
      <h2 class="h6 fw-bold mb-2"><i class="bi bi-trophy text-warning"></i> Meilleurs clients <?= (int) $year ?></h2>
      <?php if (!$topCustomers): ?><div class="hoc-empty py-3"><i class="bi bi-people"></i>Aucune vente nominative.</div><?php else:
        $topMax = (float) $topCustomers[0]['revenue']; ?>
        <ol class="list-unstyled mb-0">
        <?php foreach ($topCustomers as $i => $c): ?>
          <li class="mb-2">
            <div class="d-flex justify-content-between small gap-2"><a class="link-body-emphasis text-truncate" href="<?= e(url('customers/' . (int) $c['id'])) ?>"><span class="text-body-secondary"><?= $i + 1 ?>.</span> <?= e($c['name']) ?></a><strong class="text-nowrap"><?= e(money($c['revenue'])) ?></strong></div>
            <div class="progress mt-1" style="height:5px" aria-hidden="true"><div class="progress-bar bg-dark" style="width:<?= $topMax > 0 ? number_format((float) $c['revenue'] / $topMax * 100, 1, '.', '') : 0 ?>%"></div></div>
            <div class="small text-body-secondary"><?= (int) $c['docs'] ?> vente(s)</div>
          </li>
        <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </div></div>
  </div>
</div>
<p class="small text-body-secondary"><i class="bi bi-info-circle"></i> Chiffre d'affaires HT net : tickets de caisse non facturés + factures validées − avoirs (même définition que les rapports). Pour le détail, consultez les <a href="<?= e(url('reports')) ?>">rapports</a>.</p>
