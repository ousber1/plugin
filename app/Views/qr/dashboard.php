<?php
/** Tableau de bord QR. @var array $k @var ?array $stats @var array $recent @var array $top @var array $campaigns @var array $templates @var string $baseUrl */
$title = t('qr.title');
$sub = t('qr.subtitle');
$icon = 'bi-qr-code';
$actions = (can('qr.create') ? '<a class="btn btn-primary" href="' . e(url('qr/new')) . '"><i class="bi bi-plus-square"></i> ' . e(t('qr.new')) . '</a>' : '')
    . (can('qr.bulk') ? '<a class="btn btn-outline-primary" href="' . e(url('qr/bulk')) . '"><i class="bi bi-stack"></i> ' . e(t('qr.menu.bulk')) . '</a>' : '');
require __DIR__ . '/_head.php';
$cards = [
    ['total', 'bi-qr-code', '#1f3a93', (int) $k['total'], url('qr/codes')],
    ['ready', 'bi-patch-check', '#198754', (int) $k['ready'], url('qr/codes', ['status' => 'ready'])],
    ['draft', 'bi-exclamation-triangle', '#f59e0b', (int) $k['draft'], url('qr/codes', ['status' => 'draft'])],
    ['dynamic', 'bi-arrow-repeat', '#0d6efd', (int) $k['dynamic'], url('qr/codes', ['mode' => 'dynamic'])],
    ['active', 'bi-broadcast', '#20c997', (int) $k['active'], url('qr/codes', ['mode' => 'dynamic'])],
    ['expired', 'bi-hourglass-bottom', '#6c757d', (int) $k['expired'], url('qr/codes', ['mode' => 'dynamic'])],
    ['scans', 'bi-phone', '#6f42c1', (int) $k['scans'], url(can('qr.analytics.view') ? 'qr/analytics' : 'qr/codes')],
];
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="qr-kpis">
  <?php foreach ($cards as [$key, $ic, $col, $n, $href]): ?>
    <a class="qr-kpi" style="--k:<?= e($col) ?>" href="<?= e($href) ?>"><small><i class="bi <?= e($ic) ?>"></i> <?= e(t('qr.k.' . $key)) ?></small><b><?= number_format($n, 0, ',', ' ') ?></b></a>
  <?php endforeach; ?>
</div>
<?php if ((int) $k['dynamic'] > 0 && $baseUrl === ''): ?>
  <div class="alert alert-info py-2 small"><i class="bi bi-info-circle"></i> <?= e(t('qr.base_url_hint')) ?> <?php if (can('qr.settings')): ?><a href="<?= e(url('qr/settings')) ?>"><?= e(t('qr.menu.settings')) ?></a><?php endif; ?></div>
<?php endif; ?>
<div class="row g-3">
  <div class="col-xl-8">
    <?php if ($stats): ?>
    <div class="qr-card"><h2><i class="bi bi-graph-up"></i> <?= e(t('qr.scans_30d')) ?> <span class="ms-auto small text-body-secondary fw-normal"><?= e(t('qr.scans_uniques', ['n' => $stats['scans'], 'u' => $stats['uniques']])) ?></span></h2>
      <?php $series = array_map(static fn($r) => ['label' => date('d/m', strtotime($r['date'])), 'value' => $r['scans']], $stats['series']); $chartLabel = t('qr.scans_30d'); $chartHeight = 150; require __DIR__ . '/_bars.php'; ?>
    </div>
    <?php endif; ?>
    <div class="qr-card p-0"><h2 class="p-3 pb-0"><i class="bi bi-clock-history"></i> <?= e(t('qr.recent')) ?><a class="ms-auto small" href="<?= e(url('qr/codes')) ?>"><?= e(t('qr.see_all')) ?></a></h2>
      <?php $rows = $recent; require __DIR__ . '/_rows.php'; ?></div>
  </div>
  <div class="col-xl-4">
    <div class="qr-card"><h2><i class="bi bi-shield-check"></i> <?= e(t('qr.how_title')) ?></h2>
      <ol class="small ps-3 mb-0"><li><?= e(t('qr.how1')) ?></li><li><?= e(t('qr.how2')) ?></li><li><?= e(t('qr.how3')) ?></li><li><?= e(t('qr.how4')) ?></li></ol></div>
    <?php if ($top): ?>
    <div class="qr-card"><h2><i class="bi bi-trophy"></i> <?= e(t('qr.top')) ?></h2>
      <?php foreach ($top as $r): ?><div class="d-flex justify-content-between small py-1 border-bottom"><a href="<?= e(url('qr/codes/' . $r['id'])) ?>" class="text-truncate"><?= e($r['name']) ?></a><b><?= (int) $r['scans'] ?></b></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="qr-card"><h2><i class="bi bi-megaphone"></i> <?= e(t('qr.active_campaigns')) ?><a class="ms-auto small" href="<?= e(url('qr/campaigns')) ?>"><?= e(t('qr.see_all')) ?></a></h2>
      <?php if (!$campaigns): ?><p class="small text-body-secondary mb-0"><?= e(t('qr.none')) ?></p><?php endif; ?>
      <?php foreach (array_slice($campaigns, 0, 6) as $c): ?><div class="d-flex justify-content-between small py-1 border-bottom"><a href="<?= e(url('qr/campaigns/' . $c['id'])) ?>"><?= e($c['name']) ?></a><span><?= (int) $c['codes'] ?> QR · <?= (int) $c['scans'] ?> <i class="bi bi-phone"></i></span></div><?php endforeach; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-collection"></i> <?= e(t('qr.menu.templates')) ?><a class="ms-auto small" href="<?= e(url('qr/templates')) ?>"><?= e(t('qr.see_all')) ?></a></h2>
      <div class="d-flex flex-wrap gap-2"><?php foreach ($templates as $tp): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('qr/new', ['template' => $tp['id']])) ?>"><?= e(\App\Core\Lang::locale() === 'ar' && $tp['name_ar'] ? $tp['name_ar'] : $tp['name']) ?></a><?php endforeach; ?></div>
    </div>
  </div>
</div>
</div>
