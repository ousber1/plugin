<?php
/** Bloc de statistiques de scans. @var array $stats (QrScans::stats) */
$okScans = (int) $stats['scans'];
$series = array_map(static fn($r) => ['label' => date('d/m', strtotime($r['date'])), 'value' => $r['scans']], $stats['series']);
?>
<div class="qr-kpis">
  <div class="qr-kpi" style="--k:#1f3a93"><small><i class="bi bi-phone"></i> <?= e(t('qr.k.scans')) ?></small><b><?= number_format($okScans, 0, ',', ' ') ?></b></div>
  <div class="qr-kpi" style="--k:#20c997"><small><i class="bi bi-person"></i> <?= e(t('qr.k.uniques')) ?></small><b><?= number_format((int) $stats['uniques'], 0, ',', ' ') ?></b></div>
  <div class="qr-kpi" style="--k:#6c757d"><small><i class="bi bi-robot"></i> <?= e(t('qr.k.bots')) ?></small><b><?= number_format((int) $stats['bots'], 0, ',', ' ') ?></b></div>
  <div class="qr-kpi" style="--k:#6f42c1"><small><i class="bi bi-calendar3"></i> <?= e(t('qr.k.avg_day')) ?></small><b><?= number_fr(count($series) ? $okScans / count($series) : 0, 1) ?></b></div>
</div>
<div class="qr-card"><h2><i class="bi bi-bar-chart"></i> <?= e(t('qr.daily_scans')) ?> <span class="ms-auto small text-body-secondary fw-normal"><?= e(format_date($stats['from'])) ?> → <?= e(format_date($stats['to'])) ?></span></h2>
  <?php $chartLabel = t('qr.daily_scans'); $chartHeight = 170; require __DIR__ . '/_bars.php'; ?>
</div>
<div class="row g-3">
  <?php if (count($stats['monthly']) > 1): ?>
  <div class="col-lg-12"><div class="qr-card"><h2><i class="bi bi-calendar-month"></i> <?= e(t('qr.monthly_scans')) ?></h2>
    <?php $series = array_map(static fn($r) => ['label' => $r['m'], 'value' => (int) $r['n']], $stats['monthly']); $chartLabel = t('qr.monthly_scans'); $chartHeight = 130; require __DIR__ . '/_bars.php'; ?></div></div>
  <?php endif; ?>
  <div class="col-md-6 col-xl-3"><div class="qr-card"><h2><i class="bi bi-phone"></i> <?= e(t('qr.devices')) ?></h2><?php $items = $stats['devices']; $prefix = 'qr.device.'; require __DIR__ . '/_list.php'; ?></div></div>
  <div class="col-md-6 col-xl-3"><div class="qr-card"><h2><i class="bi bi-cpu"></i> <?= e(t('qr.os')) ?></h2><?php $items = $stats['os']; $prefix = ''; require __DIR__ . '/_list.php'; ?></div></div>
  <div class="col-md-6 col-xl-3"><div class="qr-card"><h2><i class="bi bi-browser-chrome"></i> <?= e(t('qr.browsers')) ?></h2><?php $items = $stats['browsers']; $prefix = ''; require __DIR__ . '/_list.php'; ?></div></div>
  <div class="col-md-6 col-xl-3"><div class="qr-card"><h2><i class="bi bi-box-arrow-in-right"></i> <?= e(t('qr.referrers')) ?></h2><?php $items = $stats['referrers']; $prefix = ''; require __DIR__ . '/_list.php'; ?></div></div>
  <div class="col-md-6"><div class="qr-card"><h2><i class="bi bi-globe2"></i> <?= e(t('qr.countries')) ?></h2><?php $items = $stats['countries']; $prefix = ''; require __DIR__ . '/_list.php'; ?>
    <p class="small text-body-secondary mt-2 mb-0"><?= e(t('qr.country_note')) ?></p></div></div>
  <div class="col-md-6"><div class="qr-card"><h2><i class="bi bi-signpost"></i> <?= e(t('qr.outcomes')) ?></h2><?php $items = $stats['outcomes']; $prefix = 'qr.outcome.'; require __DIR__ . '/_list.php'; ?></div></div>
</div>
<p class="small text-body-secondary"><i class="bi bi-shield-lock"></i> <?= e(t('qr.privacy_note')) ?></p>
