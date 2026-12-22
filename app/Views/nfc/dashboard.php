<?php
/** Tableau de bord NFC. @var array $k @var array $jobs @var array $stock @var array $readers @var array $failures */
$title = t('nfc.title');
$sub = t('nfc.subtitle');
$actions = (can('nfc.create') ? '<a class="btn btn-primary" href="' . e(url('nfc/new')) . '"><i class="bi bi-plus-square"></i> ' . e(t('nfc.new')) . '</a>' : '')
    . (can('nfc.program') ? '<a class="btn btn-outline-primary" href="' . e(url('nfc/station')) . '"><i class="bi bi-cpu"></i> ' . e(t('nfc.menu.station')) . '</a>' : '');
require __DIR__ . '/_head.php';
$cards = [
    ['open', 'bi-kanban', '#1f3a93', $k['open'], url('nfc/jobs')],
    ['late', 'bi-alarm', '#dc3545', $k['late'], url('nfc/jobs')],
    ['cards_month', 'bi-credit-card-2-front', '#198754', $k['cards_month'], url('nfc/jobs', ['status' => 'completed'])],
    ['profiles_active', 'bi-person-badge', '#0d6efd', $k['profiles_active'], url('nfc/profiles', ['status' => 'active'])],
    ['failures_7d', 'bi-x-octagon', '#f59e0b', $k['failures_7d'], url('nfc/station')],
    ['readers_online', 'bi-usb-symbol', '#20c997', $k['readers_online'], url('nfc/hardware')],
];
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php if ($k['demo_allowed']): ?><div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle"></i> <?= e(t('nfc.demo_on')) ?></div><?php endif; ?>
<?php if ($k['suspension_requests']): ?><div class="alert alert-info py-2 small"><i class="bi bi-pause-circle"></i> <?= e(t('nfc.k.suspension_requests', ['n' => $k['suspension_requests']])) ?> <a href="<?= e(url('nfc/portal')) ?>"><?= e(t('nfc.menu.portal')) ?></a></div><?php endif; ?>
<div class="qr-kpis">
  <?php foreach ($cards as [$key, $ic, $col, $n, $href]): ?>
    <a class="qr-kpi" style="--k:<?= e($col) ?>" href="<?= e($href) ?>"><small><i class="bi <?= e($ic) ?>"></i> <?= e(t('nfc.k.' . $key)) ?></small><b><?= number_format((int) $n, 0, ',', ' ') ?></b></a>
  <?php endforeach; ?>
  <?php if (can('nfc.analytics')): ?>
    <div class="qr-kpi" style="--k:#6f42c1"><small><i class="bi bi-cash-coin"></i> <?= e(t('nfc.k.revenue_month')) ?></small><b><?= e(money($k['revenue_month'])) ?></b><small><?= e(t('nfc.k.profit')) ?> : <?= e(money($k['profit_month'])) ?></small></div>
  <?php endif; ?>
</div>
<div class="row g-3">
  <div class="col-xl-8">
    <div class="qr-card"><h2><i class="bi bi-diagram-3"></i> <?= e(t('nfc.pipeline')) ?></h2>
      <div class="nfc-stagebar">
        <?php foreach (['new', 'design', 'approval', 'material_prep', 'printing', 'personalization', 'embedding', 'finishing', 'programming', 'qc', 'ready'] as $s): ?>
          <a href="<?= e(url('nfc/jobs', ['stage' => $s])) ?>"><small><?= e(t('nfc.stage.' . $s)) ?></small><b><?= (int) ($k['stages'][$s]['n'] ?? 0) ?></b><small><?= (int) ($k['stages'][$s]['q'] ?? 0) ?> <?= e(t('nfc.cards')) ?></small></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="qr-card"><h2><i class="bi bi-list-task"></i> <?= e(t('nfc.open_jobs')) ?></h2>
      <?php $rows = $jobs; require __DIR__ . '/_jobs_table.php'; ?>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="qr-card"><h2><i class="bi bi-usb-symbol"></i> <?= e(t('nfc.menu.hardware')) ?></h2>
      <?php if (!$readers): ?><p class="text-secondary small mb-0"><?= e(t('nfc.no_readers')) ?></p><?php endif; ?>
      <?php foreach ($readers as $r): $on = $r['last_seen_at'] && strtotime($r['last_seen_at']) >= time() - 120; ?>
        <div class="nfc-reader"><span class="nfc-dot<?= $on ? ' on' : '' ?>"></span><div class="flex-grow-1"><b><?= e($r['name']) ?></b><?= nfc_demo($r['is_demo']) ?><br><small class="text-secondary"><?= e($r['device_name'] ?: t('nfc.never_seen')) ?></small></div><?= nfc_badge('reader', $r['status']) ?></div>
      <?php endforeach; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-boxes"></i> <?= e(t('nfc.menu.inventory')) ?></h2>
      <table class="table table-sm mb-0"><thead><tr><th><?= e(t('nfc.chip')) ?></th><th><?= e(t('nfc.stock')) ?></th><th><?= e(t('nfc.need')) ?></th></tr></thead><tbody>
      <?php foreach ($stock as $m): ?>
        <tr class="<?= $m['low'] ? 'table-warning' : '' ?>"><td><?= e($m['code']) ?></td><td><?= number_format((float) $m['stock_quantity'], 0, ',', ' ') ?><?= $m['low'] ? ' <i class="bi bi-exclamation-triangle text-warning"></i>' : '' ?></td><td><?= (int) $m['pending_need'] ?></td></tr>
      <?php endforeach; ?></tbody></table>
    </div>
    <div class="qr-card"><h2><i class="bi bi-x-octagon"></i> <?= e(t('nfc.recent_failures')) ?></h2>
      <?php if (!$failures): ?><p class="text-secondary small mb-0"><?= e(t('nfc.none')) ?></p><?php endif; ?>
      <?php foreach ($failures as $l): ?>
        <div class="nfc-issue"><i class="bi bi-x-circle text-danger"></i><div><b><?= e($l['job_number'] ?? '—') ?></b> #<?= (int) $l['unit_no'] ?> · <?= e(t('nfc.err.' . $l['error_code']) !== 'nfc.err.' . $l['error_code'] ? t('nfc.err.' . $l['error_code']) : (string) $l['error_code']) ?><?= nfc_demo($l['is_demo']) ?><br><small class="text-secondary"><?= e(format_date($l['created_at'], true)) ?> · <?= e($l['reader_name']) ?></small></div></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
</div>
