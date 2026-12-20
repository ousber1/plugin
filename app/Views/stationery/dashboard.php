<?php
/** Tableau de bord papeterie. @var array $k @var array $recent @var array $queue @var array $waiting */
$title = t('st.title');
$sub = t('st.subtitle');
$icon = 'bi-journal-bookmark';
$actions = (can('stationery.create') ? '<a class="btn btn-primary" href="' . e(url('stationery/new')) . '"><i class="bi bi-file-earmark-plus"></i> ' . e(t('st.new')) . '</a>' : '')
    . '<a class="btn btn-outline-primary" href="' . e(url('stationery/templates')) . '"><i class="bi bi-collection"></i> ' . e(t('st.templates')) . '</a>';
require __DIR__ . '/_head.php';
$pricing = can('stationery.pricing.view');
$cards = [
    ['total', 'bi-files', '#1f3a93', (int) $k['total'], url('stationery/designs')],
    ['in_design', 'bi-vector-pen', '#0dcaf0', (int) $k['in_design'], url('stationery/designs', ['status' => 'design'])],
    ['waiting', 'bi-hourglass-split', '#f59e0b', (int) $k['waiting'], url('stationery/approvals')],
    ['approved', 'bi-patch-check', '#3b82f6', (int) $k['approved'], url('stationery/designs', ['status' => 'approved'])],
    ['in_production', 'bi-printer', '#6f42c1', (int) $k['in_production'], url('stationery/production')],
    ['completed', 'bi-check2-circle', '#10b981', (int) $k['completed'], url('stationery/designs', ['status' => 'delivered'])],
    ['requests', 'bi-buildings', '#e11d48', (int) $k['requests'], url('stationery/portal')],
];
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="st-kpis">
  <?php foreach ($cards as [$key, $ic, $col, $n, $href]): ?>
    <a class="st-kpi" style="--k:<?= e($col) ?>" href="<?= e($href) ?>"><small><i class="bi <?= e($ic) ?>"></i> <?= e(t('st.k.' . $key)) ?></small><b><?= number_format($n, 0, ',', ' ') ?></b></a>
  <?php endforeach; ?>
  <?php if ($pricing): ?>
    <a class="st-kpi" style="--k:#198754" href="<?= e(url('stationery/reports')) ?>"><small><i class="bi bi-cash-coin"></i> <?= e(t('st.k.sales')) ?></small><b class="fs-5"><?= e(money($k['sales'])) ?></b></a>
    <a class="st-kpi" style="--k:#6c757d" href="<?= e(url('stationery/reports')) ?>"><small><i class="bi bi-receipt"></i> <?= e(t('st.k.costs')) ?></small><b class="fs-5"><?= e(money($k['costs'])) ?></b></a>
    <a class="st-kpi" style="--k:#0f5132" href="<?= e(url('stationery/reports')) ?>"><small><i class="bi bi-graph-up-arrow"></i> <?= e(t('st.k.profit')) ?></small><b class="fs-5"><?= e(money($k['profit'])) ?></b></a>
  <?php endif; ?>
</div>
<?php if ((int) $k['late'] > 0): ?><div class="alert alert-warning py-2"><i class="bi bi-alarm"></i> <?= e(t('st.k.late', ['n' => (int) $k['late']])) ?></div><?php endif; ?>
<div class="row g-3">
  <div class="col-xl-8">
    <div class="st-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('st.recent')) ?><a class="ms-auto small" href="<?= e(url('stationery/designs')) ?>"><?= e(t('st.see_all')) ?></a></h2>
      <?php $rows = $recent; require __DIR__ . '/_rows.php'; ?></div>
    <div class="st-card"><h2><i class="bi bi-printer"></i> <?= e(t('st.production_queue')) ?><a class="ms-auto small" href="<?= e(url('stationery/production')) ?>"><?= e(t('st.see_all')) ?></a></h2>
      <?php $rows = $queue; require __DIR__ . '/_rows.php'; ?></div>
  </div>
  <div class="col-xl-4">
    <div class="st-card"><h2><i class="bi bi-hourglass-split"></i> <?= e(t('st.k.waiting')) ?></h2>
      <?php if (!$waiting): ?><p class="text-body-secondary small mb-0"><?= e(t('st.none')) ?></p><?php endif; ?>
      <ul class="list-unstyled mb-0">
      <?php foreach ($waiting as $w): ?><li class="py-1 border-bottom"><a class="st-num" href="<?= e(url('stationery/designs/' . $w['id'])) ?>"><?= e($w['number']) ?></a> — <?= e($w['customer_name']) ?><br><small class="text-body-secondary"><?= e($w['title']) ?></small></li><?php endforeach; ?>
      </ul></div>
    <div class="st-card"><h2><i class="bi bi-bar-chart"></i> <?= e(t('st.top_types')) ?></h2>
      <?php $max = max(1, ...array_map(static fn($r) => (int) $r['n'], $k['top_types'] ?: [['n' => 1]])); ?>
      <?php foreach ($k['top_types'] as $r): ?>
        <div class="small d-flex justify-content-between"><span><?= e(\App\Core\Lang::locale() === 'ar' && $r['name_ar'] ? $r['name_ar'] : $r['name']) ?></span><b><?= (int) $r['n'] ?></b></div>
        <div class="progress mb-2" style="height:6px"><div class="progress-bar" style="width:<?= round((int) $r['n'] / $max * 100) ?>%"></div></div>
      <?php endforeach; ?>
      <?php if (!$k['top_types']): ?><p class="text-body-secondary small mb-0"><?= e(t('st.none')) ?></p><?php endif; ?></div>
    <div class="st-card"><h2><i class="bi bi-buildings"></i> <?= e(t('st.top_customers')) ?></h2>
      <?php foreach ($k['top_customers'] as $r): ?>
        <div class="small d-flex justify-content-between py-1 border-bottom"><span><?= e($r['name']) ?> <span class="text-body-secondary">(<?= (int) $r['n'] ?>)</span></span><?php if ($pricing): ?><b><?= e(money($r['sales'])) ?></b><?php endif; ?></div>
      <?php endforeach; ?>
      <?php if (!$k['top_customers']): ?><p class="text-body-secondary small mb-0"><?= e(t('st.none')) ?></p><?php endif; ?></div>
  </div>
</div>
</div>
