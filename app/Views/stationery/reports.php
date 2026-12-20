<?php
/** Rapports papeterie. @var array $report @var string $kind @var string $from @var string $to @var array $k */
use App\Services\Stationery\StationeryReports;
$title = t('st.reports');
$sub = t('st.reports_sub');
$icon = 'bi-bar-chart-line';
require __DIR__ . '/_head.php';
$q = ['kind' => $kind, 'from' => $from, 'to' => $to];
$moneyCols = ['sales', 'costs', 'profit'];
$fmt = static function (string $col, $v) use ($moneyCols): string {
    if ($v === null || $v === '') return '—';
    if (in_array($col, $moneyCols, true)) return money((float) $v);
    if ($col === 'margin' || $col === 'utilization') return number_format((float) $v, 1, ',', ' ') . ' %';
    if (is_numeric($v) && !preg_match('/^0\d/', (string) $v)) return number_format((float) $v, fmod((float) $v, 1) ? 1 : 0, ',', ' ');
    return (string) $v;
};
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php if (can('stationery.pricing.view')): ?><div class="st-kpis">
  <div class="st-kpi"><small><?= e(t('st.k.total')) ?></small><b><?= (int) $k['total'] ?></b></div>
  <div class="st-kpi"><small><?= e(t('st.k.sales')) ?></small><b class="fs-5"><?= e(money($k['sales'])) ?></b></div>
  <div class="st-kpi"><small><?= e(t('st.k.costs')) ?></small><b class="fs-5"><?= e(money($k['costs'])) ?></b></div>
  <div class="st-kpi"><small><?= e(t('st.k.profit')) ?></small><b class="fs-5"><?= e(money($k['profit'])) ?></b></div>
</div><?php endif; ?>
<form class="st-card d-flex flex-wrap gap-2 align-items-end" method="get" action="<?= e(url('stationery/reports')) ?>"><?= route_field('stationery/reports') ?>
  <div><label class="form-label small"><?= e(t('st.report')) ?></label><select class="form-select" name="kind"><?php foreach (StationeryReports::REPORTS as $r): ?><option value="<?= e($r) ?>" <?= $r === $kind ? 'selected' : '' ?>><?= e(t('st.rep.' . $r)) ?></option><?php endforeach; ?></select></div>
  <div><label class="form-label small"><?= e(t('st.from')) ?></label><input class="form-control" type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label class="form-label small"><?= e(t('st.to')) ?></label><input class="form-control" type="date" name="to" value="<?= e($to) ?>"></div>
  <button class="btn btn-primary"><i class="bi bi-funnel"></i> <?= e(t('st.apply')) ?></button>
  <?php if (can('stationery.export')): ?><div class="ms-auto d-flex gap-2">
    <a class="btn btn-outline-success" href="<?= e(url('stationery/reports', $q + ['format' => 'csv'])) ?>"><i class="bi bi-filetype-csv"></i> CSV</a>
    <a class="btn btn-outline-danger" target="_blank" href="<?= e(url('stationery/reports', $q + ['format' => 'pdf'])) ?>"><i class="bi bi-filetype-pdf"></i> PDF</a></div><?php endif; ?>
</form>
<div class="st-card p-0"><h2 class="p-3 pb-0"><?= e(t('st.rep.' . $kind)) ?> <small class="text-body-secondary fw-normal ms-2"><?= e(format_date($from) . ' → ' . format_date($to)) ?></small></h2>
<div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0 st-report">
  <thead><tr><?php foreach ($report['columns'] as $c => $label): ?><th class="<?= $c === 'label' ? '' : 'num' ?>"><?= e($label) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php foreach ($report['rows'] as $row): ?><tr><?php foreach (array_keys($report['columns']) as $c): ?><td class="<?= $c === 'label' ? '' : 'num' ?>"><?= e($c === 'label' ? (string) $row[$c] : $fmt($c, $row[$c] ?? null)) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
  <?php if (!$report['rows']): ?><tr><td colspan="<?= count($report['columns']) ?>"><div class="st-empty"><i class="bi bi-bar-chart"></i><?= e(t('st.no_data')) ?></div></td></tr><?php endif; ?>
  </tbody>
  <?php if (!empty($report['totals']) && $report['rows']): ?><tfoot class="fw-bold"><tr><?php foreach (array_keys($report['columns']) as $c): ?><td class="<?= $c === 'label' ? '' : 'num' ?>"><?= e($c === 'label' ? t('st.total') : (array_key_exists($c, $report['totals']) ? $fmt($c, $report['totals'][$c]) : '')) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
</table></div></div>
</div>
