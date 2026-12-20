<?php
/** Tableau de QR. @var array $rows */
use App\Services\Qr\QrPayload;
?>
<?php if (!$rows): ?><p class="text-body-secondary small m-3"><?= e(t('qr.none')) ?></p><?php else: ?>
<div class="table-responsive"><table class="table table-hover align-middle mb-0 qr-table">
  <thead><tr><th><?= e(t('qr.col.number')) ?></th><th><?= e(t('qr.col.name')) ?></th><th><?= e(t('qr.col.type')) ?></th><th><?= e(t('qr.col.status')) ?></th>
    <th class="d-none d-lg-table-cell"><?= e(t('qr.col.customer')) ?></th><th class="text-end"><?= e(t('qr.col.scans')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a class="qr-num" href="<?= e(url('qr/codes/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td>
      <td><div class="fw-semibold text-truncate" style="max-width:260px"><?= e($r['name']) ?></div><small class="text-body-secondary text-truncate d-block" style="max-width:260px" dir="auto"><?= e($r['summary']) ?></small></td>
      <td><i class="bi <?= e(QrPayload::TYPES[$r['qr_type']]['icon'] ?? 'bi-qr-code') ?>"></i> <?= e(t('qr.type.' . $r['qr_type'])) ?></td>
      <td><?php require __DIR__ . '/_status.php'; ?></td>
      <td class="d-none d-lg-table-cell small"><?= e($r['customer_name'] ?? '—') ?><?php if (!empty($r['campaign_name'])): ?><br><span class="text-body-secondary"><i class="bi bi-megaphone"></i> <?= e($r['campaign_name']) ?></span><?php endif; ?></td>
      <td class="text-end"><?= $r['mode'] === 'dynamic' ? number_format((int) $r['scan_count'], 0, ',', ' ') : '<span class="text-body-secondary">—</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
