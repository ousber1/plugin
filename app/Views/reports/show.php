<?php /** Rapport. Variables : $key, $icon, $desc, $filters, $f, $period, $r, listes ($customers, $operators, $products, $categories, $expenseCategories, $methods, $machines, $suppliers) */
$has = array_flip($filters);
$route = 'reports/' . $key;
$sel = static function (string $name, string $label, array $items, int $current, string $all = 'Tous'): string {
    $h = '<div class="col-6 col-md-3 col-xl-2"><label class="form-label small" for="f-' . $name . '">' . e($label) . '</label><select class="form-select" id="f-' . $name . '" name="' . $name . '"><option value="">' . e($all) . '</option>';
    foreach ($items as $i) {
        $h .= '<option value="' . (int) $i['id'] . '"' . ($current === (int) $i['id'] ? ' selected' : '') . '>' . e($i['name']) . '</option>';
    }
    return $h . '</select></div>';
};
$choice = static function (string $name, string $label, array $opts, string $current): string {
    $h = '<div class="col-6 col-md-3 col-xl-2"><label class="form-label small" for="f-' . $name . '">' . e($label) . '</label><select class="form-select" id="f-' . $name . '" name="' . $name . '">';
    foreach ($opts as $v => $l) {
        $h .= '<option value="' . e((string) $v) . '"' . ($current === (string) $v ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return $h . '</select></div>';
};
$usesPeriod = !isset($has['year']) && !in_array($key, ['outstanding', 'stock'], true); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi <?= e($icon) ?>"></i> <?= e($title) ?></h1><p class="text-body-secondary mb-0"><?= e($desc) ?></p></div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url($route, current_query(['format' => 'print']))) ?>" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Imprimer</a>
    <?php if (can('reports.export')): ?>
      <a class="btn btn-outline-secondary" href="<?= e(url($route, current_query(['format' => 'pdf']))) ?>"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
      <a class="btn btn-outline-secondary" href="<?= e(url($route, current_query(['format' => 'csv']))) ?>"><i class="bi bi-filetype-csv"></i> CSV / Excel</a>
    <?php endif; ?>
  </div>
</div>
<form class="card card-body mb-3" method="get" action="<?= e(url($route)) ?>"><?= route_field($route) ?>
  <div class="row g-2 align-items-end">
    <?php if ($usesPeriod): ?>
      <div class="col-6 col-md-3 col-xl-2"><label class="form-label small" for="f-from">Du</label><input type="date" class="form-control" id="f-from" name="from" value="<?= e($f['from']) ?>"></div>
      <div class="col-6 col-md-3 col-xl-2"><label class="form-label small" for="f-to">Au</label><input type="date" class="form-control" id="f-to" name="to" value="<?= e($f['to']) ?>"></div>
    <?php endif; ?>
    <?php if (isset($has['year'])): ?><div class="col-6 col-md-3 col-xl-2"><label class="form-label small" for="f-year">Année</label><select class="form-select" id="f-year" name="year"><?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 6; $y--): ?><option <?= $y === $f['year'] ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select></div><?php endif; ?>
    <?= isset($has['group']) ? $choice('group', 'Regrouper par', ['day' => 'Jour', 'week' => 'Semaine', 'month' => 'Mois'], $f['group']) : '' ?>
    <?= isset($has['source']) ? $choice('source', 'Origine', ['' => 'Toutes', 'sale' => 'Tickets de caisse', 'invoice' => 'Factures', 'credit_note' => 'Avoirs'], $f['source']) : '' ?>
    <?= isset($has['dimension']) ? $choice('dimension', 'Analyser par', ['product' => 'Produit', 'category' => 'Catégorie', 'customer' => 'Client'], $f['dimension']) : '' ?>
    <?= isset($has['dimension_purchase']) ? $choice('dimension_purchase', 'Analyser par', ['supplier' => 'Fournisseur', 'material' => 'Matière / article'], $f['dimension_purchase']) : '' ?>
    <?= isset($has['stock_kind']) ? $choice('stock_kind', 'Articles', ['all' => 'Matières et produits', 'material' => 'Matières', 'product' => 'Produits'], $f['stock_kind']) : '' ?>
    <?= isset($has['status']) ? $choice('status', 'Statut', ['' => 'Tous', 'validated' => 'Validée', 'unpaid' => 'Non payée', 'partial' => 'Partielle', 'overdue' => 'En retard'], $f['status']) : '' ?>
    <?= isset($has['customer']) ? $sel('customer', 'Client', $customers, $f['customer']) : '' ?>
    <?= isset($has['product']) ? $sel('product', 'Produit', $products, $f['product']) : '' ?>
    <?= isset($has['category']) ? $sel('category', 'Catégorie', $key === 'expenses' ? $expenseCategories : $categories, $f['category'], 'Toutes') : '' ?>
    <?= isset($has['method']) ? $sel('method', 'Mode de paiement', $methods, $f['method']) : '' ?>
    <?= isset($has['operator']) ? $sel('operator', 'Opérateur', $operators, $f['operator']) : '' ?>
    <?= isset($has['machine']) ? $sel('machine', 'Machine', $machines, $f['machine'], 'Toutes') : '' ?>
    <?= isset($has['supplier']) ? $sel('supplier', 'Fournisseur', $suppliers, $f['supplier']) : '' ?>
    <div class="col-6 col-md-3 col-xl-2"><button class="btn btn-dark w-100"><i class="bi bi-funnel"></i> Appliquer</button></div>
  </div>
  <?php if ($usesPeriod): ?><div class="d-flex flex-wrap gap-2 mt-2 small">
    <?php foreach (['Ce mois' => [date('Y-m-01'), date('Y-m-d')], 'Mois dernier' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
        'Trimestre' => [date('Y-') . str_pad((string) (intdiv((int) date('n') - 1, 3) * 3 + 1), 2, '0', STR_PAD_LEFT) . '-01', date('Y-m-d')], 'Cette année' => [date('Y-01-01'), date('Y-m-d')],
        'Année dernière' => [(date('Y') - 1) . '-01-01', (date('Y') - 1) . '-12-31']] as $l => [$a, $b]): ?>
      <a class="link-secondary" href="<?= e(url($route, current_query(['from' => $a, 'to' => $b]))) ?>"><?= e($l) ?></a>
    <?php endforeach; ?></div><?php endif; ?>
</form>
<?php if ($r['kpis']): ?><div class="row g-3 mb-3"><?php foreach ($r['kpis'] as [$l, $v]): ?>
  <div class="col-6 col-lg"><div class="card card-body h-100"><div class="small text-body-secondary"><?= e($l) ?></div><div class="fs-5 fw-bold text-truncate" title="<?= e($v) ?>"><?= e($v) ?></div></div></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($r['note']): ?><div class="alert alert-light border small"><i class="bi bi-info-circle"></i> <?= e($r['note']) ?></div><?php endif; ?>
<?php if ($r['chart'] && $r['rows']): ?><div class="card mb-3"><div class="card-body"><?= App\Core\View::partial('chart', ['id' => 'reportChart', 'cfg' => $r['chart'], 'height' => !empty($r['chart']['horizontal']) ? max(220, min(12, count($r['rows'])) * 30 + 40) : 300, 'label' => $title]) ?></div></div><?php endif; ?>
<div class="card"><div class="card-header small text-body-secondary"><?= e($period) ?> · <?= count($r['rows']) ?> ligne(s) · montants en DH</div>
  <div class="table-responsive"><?= App\Core\View::partial('report_table', ['r' => $r]) ?></div></div>
