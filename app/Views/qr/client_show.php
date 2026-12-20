<?php
/** Espace client : un QR. @var array $q @var ?string $svg @var ?array $stats */
?>
<link rel="stylesheet" href="<?= e(asset('css/qr.css')) ?>">
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
  <p><a href="<?= e(url('client/qr')) ?>"><i class="bi bi-arrow-left"></i> <?= e(t('qr.c.title')) ?></a></p>
  <div class="row g-3">
    <div class="col-md-4"><div class="op-card"><div class="qr-preview-box"><?= $svg ?? '' ?></div>
      <?php if ($q['ready']): ?><div class="btn-group w-100 mt-3"><?php foreach (['png', 'svg', 'pdf'] as $fm): ?><a class="btn btn-outline-primary btn-sm" href="<?= e(url('client/qr/' . $q['id'] . '/export', ['f' => $fm])) ?>"><?= strtoupper($fm) ?></a><?php endforeach; ?></div>
      <?php else: ?><p class="small text-body-secondary mt-2 mb-0"><?= e(t('qr.c.in_preparation')) ?></p><?php endif; ?></div></div>
    <div class="col-md-8"><div class="op-card"><h1 class="h5 fw-bold"><?= e($q['name']) ?></h1>
      <dl class="qr-dl"><dt><?= e(t('qr.col.type')) ?></dt><dd><?= e(t('qr.type.' . $q['qr_type'])) ?> · <?= e(t('qr.mode.' . $q['mode'])) ?></dd>
        <dt><?= e(t('qr.summary')) ?></dt><dd dir="auto"><?= e($q['summary']) ?></dd>
        <dt><?= e(t('qr.dim.qr')) ?></dt><dd><?= e(number_fr($q['design']['size_mm'], 1)) ?> mm</dd>
        <?php if ($q['mode'] === 'dynamic'): ?><dt><?= e(t('qr.col.scans')) ?></dt><dd><?= (int) $q['scan_count'] ?></dd><?php endif; ?></dl></div>
      <?php if ($stats): ?><div class="op-card mt-3"><h2 class="h6"><?= e(t('qr.c.scans_90')) ?> — <?= (int) $stats['scans'] ?> (<?= e(t('qr.k.uniques')) ?> : <?= (int) $stats['uniques'] ?>)</h2>
        <?php $series = array_map(static fn($r) => ['label' => date('d/m', strtotime($r['date'])), 'value' => $r['scans']], $stats['series']); $chartLabel = t('qr.daily_scans'); $chartHeight = 140; require __DIR__ . '/_bars.php'; ?>
        <p class="small text-body-secondary mt-2 mb-0"><?= e(t('qr.privacy_note')) ?></p></div><?php endif; ?>
    </div>
  </div>
</div>
