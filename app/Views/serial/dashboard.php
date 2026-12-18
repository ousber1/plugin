<?php
/** SERIAL DESIGNER PRO — tableau de bord. @var array $stats @var array $statuses @var array $batches @var array $products @var array $scans */
use App\Controllers\SerialController;
use App\Core\Lang;
use App\Core\View;

$actions = (can('serial.generate') ? '<a class="btn btn-primary" href="' . e(url('serial/batch')) . '"><i class="bi bi-lightning-charge"></i> ' . e(t('sr.new_batch')) . '</a>' : '')
    . (can('serial.verify') ? '<a class="btn btn-outline-primary" href="' . e(url('serial/verify')) . '"><i class="bi bi-upc-scan"></i> ' . e(t('sr.menu.verify')) . '</a>' : '');
$cards = [
    ['templates', 'bi-vector-pen', 'primary', (int) $stats['templates'], 'serial/templates'],
    ['series', 'bi-sort-numeric-down', 'info', (int) $stats['series'], 'serial/series'],
    ['batches', 'bi-stack', 'success', (int) $stats['batches'], 'serial/batches'],
    ['active_batches', 'bi-hourglass-split', 'warning', (int) $stats['active_batches'], 'serial/batches'],
    ['records', 'bi-123', 'secondary', (int) $stats['records'], 'serial/batches'],
];
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-123', 'title' => t('sr.title'), 'sub' => t('sr.subtitle'), 'back' => 'serial', 'actions' => $actions, 'active' => 'dashboard']); ?>

<div class="sr-hero">
  <div><h2><?= e(t('sr.hero_title')) ?></h2><p class="text-body-secondary small mb-2"><?= e(t('sr.hero_text')) ?></p>
    <div class="sr-flow">
      <?php foreach ([['bi-vector-pen', 'designer'], ['bi-sort-numeric-down', 'numbering'], ['bi-table', 'data'], ['bi-grid-3x3', 'imposition'], ['bi-lightning-charge', 'batch'], ['bi-upc-scan', 'verify']] as $i => [$ic, $k]): ?>
        <?= $i ? '<i class="bi bi-chevron-right"></i>' : '' ?><span><i class="bi <?= e($ic) ?>"></i> <?= e(t('sr.menu.' . $k)) ?></span>
      <?php endforeach; ?>
    </div></div>
  <div class="sr-ticket" aria-hidden="true"><div><small>HO CREATIVE · GALA 2026</small><b>Ticket VIP</b><span class="bd-num">TKT-2026-000128</span></div><div class="sr-stub">N° 000128</div></div>
</div>

<div class="bd-stats">
  <?php foreach ($cards as [$k, $ic, $tone, $n, $href]): ?>
    <a class="bd-stat bd-tone-<?= e($tone) ?>" href="<?= e(url($href)) ?>"><i class="bi <?= e($ic) ?>"></i><span class="bd-stat-n"><?= number_format($n, 0, ',', ' ') ?></span><span class="bd-stat-l"><?= e(t('sr.stat.' . $k)) ?></span></a>
  <?php endforeach; ?>
</div>

<div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold"><i class="bi bi-shield-check"></i> <?= e(t('sr.status_overview')) ?></span>
  <span class="small text-body-secondary"><?= e(t('sr.scans_today')) ?> : <b><?= (int) $stats['scans_today'] ?></b></span></div>
  <div class="card-body"><div class="sr-status">
    <?php foreach ($statuses as $st => $n): ?>
      <div class="border-start border-4 border-<?= e(SerialController::STATUS_BADGE[$st]) ?> ps-2"><b><?= number_format($n, 0, ',', ' ') ?></b><small><?= e(t('sr.st.' . $st)) ?></small></div>
    <?php endforeach; ?>
  </div></div></div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold"><i class="bi bi-stack"></i> <?= e(t('sr.recent_batches')) ?></span>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('serial/batches')) ?>"><?= e(t('sr.menu.history')) ?></a></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th><?= e(t('sr.batch')) ?></th><th><?= e(t('sr.series')) ?></th><th class="text-end"><?= e(t('sr.quantity')) ?></th><th style="width:28%"><?= e(t('sr.progress')) ?></th></tr></thead><tbody>
        <?php foreach ($batches as $b): $pct = \App\Services\Serial\SerialProduction::progress($b); ?>
          <tr><td><a class="fw-semibold" href="<?= e(url('serial/batches/' . $b['id'])) ?>"><?= e($b['number']) ?></a><div class="small text-body-secondary text-truncate" style="max-width:18rem"><?= e($b['name']) ?></div></td>
            <td class="small"><?= e($b['series_name']) ?></td><td class="text-end"><?= number_format((int) $b['quantity'], 0, ',', ' ') ?></td>
            <td><div class="d-flex align-items-center gap-2"><div class="progress sr-progress flex-grow-1"><div class="progress-bar bg-<?= e(SerialController::BATCH_BADGE[$b['status']]) ?>" style="width:<?= $pct ?>%"></div></div>
              <span class="badge text-bg-<?= e(SerialController::BATCH_BADGE[$b['status']]) ?>"><?= e(t('sr.bs.' . $b['status'])) ?></span></div></td></tr>
        <?php endforeach; ?>
        <?php if (!$batches): ?><tr><td colspan="4" class="text-center text-body-secondary py-4"><?= e(t('sr.no_batch')) ?></td></tr><?php endif; ?>
      </tbody></table></div></div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100"><div class="card-header fw-semibold"><i class="bi bi-upc-scan"></i> <?= e(t('sr.recent_scans')) ?></div>
      <ul class="list-group list-group-flush small">
        <?php foreach ($scans as $s): ?>
          <li class="list-group-item d-flex justify-content-between gap-2"><span><span class="sr-mono"><?= e($s['serial'] ?? ($s['query'] ?? '—')) ?></span><div class="text-body-secondary"><?= e(t('sr.act.' . $s['action'])) ?> · <?= e(t('sr.ch.' . $s['channel'])) ?> · <?= e(date('d/m H:i', strtotime((string) $s['created_at']))) ?></div></span>
            <span class="badge text-bg-<?= $s['result'] === 'ok' ? 'success' : ($s['result'] === 'not_found' ? 'secondary' : 'warning') ?> align-self-start"><?= e(t('sr.res.' . $s['result'])) ?></span></li>
        <?php endforeach; ?>
        <?php if (!$scans): ?><li class="list-group-item text-body-secondary"><?= e(t('sr.no_scan')) ?></li><?php endif; ?>
      </ul></div>
  </div>
  <div class="col-12">
    <div class="card"><div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold"><i class="bi bi-tags"></i> <?= e(t('sr.menu.products')) ?></span>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('serial/products')) ?>"><?= e(t('sr.manage')) ?></a></div>
      <div class="card-body"><div class="bd-presets">
        <?php foreach ($products as $p): ?>
          <div class="bd-preset"><div class="d-flex align-items-center gap-2"><i class="bi <?= e($p['icon']) ?> fs-4 text-primary"></i><div><div class="fw-semibold"><?= e(Lang::locale() === 'ar' && $p['name_ar'] ? $p['name_ar'] : $p['name']) ?></div>
            <small class="text-body-secondary"><?= e(+$p['width_mm'] . ' × ' . +$p['height_mm']) ?> mm<?= (int) $p['double_sided'] ? ' · ' . e(t('sr.duplex')) : '' ?></small></div></div>
            <?php if (can('serial.generate')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('serial/batch', array_filter(['template' => $p['default_template_id']]))) ?>"><i class="bi bi-lightning-charge"></i> <?= e(t('sr.produce')) ?></a><?php endif; ?></div>
        <?php endforeach; ?>
      </div></div></div>
  </div>
</div>
</div>
