<?php
/** Espace client : mes QR codes. @var array $rows @var array $stats @var array $pc */
?>
<link rel="stylesheet" href="<?= e(asset('css/qr.css')) ?>">
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
  <div class="op-card mb-3"><h1 class="h4 fw-bold mb-1"><i class="bi bi-qr-code"></i> <?= e(t('qr.c.title')) ?></h1><p class="text-body-secondary mb-0"><?= e(t('qr.c.sub')) ?></p></div>
  <div class="qr-kpis">
    <div class="qr-kpi"><small><?= e(t('qr.k.total')) ?></small><b><?= count($rows) ?></b></div>
    <div class="qr-kpi" style="--k:#20c997"><small><?= e(t('qr.c.scans_30')) ?></small><b><?= (int) $stats['scans'] ?></b></div>
    <div class="qr-kpi" style="--k:#6f42c1"><small><?= e(t('qr.k.uniques')) ?></small><b><?= (int) $stats['uniques'] ?></b></div>
  </div>
  <div class="op-card p-0"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= e(t('qr.col.name')) ?></th><th><?= e(t('qr.col.type')) ?></th><th><?= e(t('qr.col.status')) ?></th><th class="text-end"><?= e(t('qr.col.scans')) ?></th></tr></thead>
    <tbody><?php if (!$rows): ?><tr><td colspan="4" class="text-body-secondary small"><?= e(t('qr.c.none')) ?></td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?><tr><td><a href="<?= e(url('client/qr/' . $r['id'])) ?>" class="fw-semibold"><?= e($r['name']) ?></a><br><small class="text-body-secondary"><?= e($r['number']) ?></small></td>
      <td><?= e(t('qr.type.' . $r['qr_type'])) ?> · <?= e(t('qr.mode.' . $r['mode'])) ?></td>
      <td><?= $r['ready'] ? '<span class="badge text-bg-success">' . e(t('qr.st.ready')) . '</span>' : '<span class="badge text-bg-secondary">' . e(t('qr.c.in_preparation')) . '</span>' ?></td>
      <td class="text-end"><?= $r['mode'] === 'dynamic' ? (int) $r['scan_count'] : '—' ?></td></tr><?php endforeach; ?></tbody>
  </table></div></div>
</div>
