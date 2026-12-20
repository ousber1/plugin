<?php
/**
 * Encart « QR codes » des fiches POS (client, produit, commande). @var string $field customer_id | product_id | sales_order_id @var int $id
 */
if (!can('qr.view')) {
    return;
}
try {
    $qrRows = \App\Services\Qr\QrCodes::list([$field => (int) $id], 10);
} catch (\Throwable) {
    return;
}
?>
<div class="card mt-3" id="qr-panel"><div class="card-header fw-semibold d-flex justify-content-between align-items-center">
  <span><i class="bi bi-qr-code"></i> <?= e(t('qr.panel.title')) ?> <span class="badge text-bg-light border"><?= count($qrRows) ?></span></span>
  <span class="d-flex gap-2">
    <?php if ($qrRows): ?><a class="small text-decoration-none" href="<?= e(url('qr/codes', [$field => (int) $id])) ?>"><?= e(t('qr.see_all')) ?></a><?php endif; ?>
    <?php if (can('qr.create')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('qr/new', [$field => (int) $id] + ($field === 'product_id' ? ['type' => 'product'] : []))) ?>"><i class="bi bi-plus"></i> <?= e(t('qr.panel.new')) ?></a><?php endif; ?>
  </span></div>
  <?php if (!$qrRows): ?><div class="card-body small text-body-secondary"><?= e(t('qr.panel.none')) ?></div>
  <?php else: ?><ul class="list-group list-group-flush">
    <?php foreach ($qrRows as $r): ?><li class="list-group-item d-flex justify-content-between align-items-center small">
      <span><a href="<?= e(url('qr/codes/' . $r['id'])) ?>" class="fw-semibold"><?= e($r['number']) ?></a> — <?= e($r['name']) ?> <span class="text-body-secondary">(<?= e(t('qr.type.' . $r['qr_type'])) ?>)</span></span>
      <span><?= $r['ready'] ? '<span class="badge text-bg-success">' . e(t('qr.st.ready')) . '</span>' : '<span class="badge text-bg-warning">' . e(t('qr.st.draft')) . '</span>' ?>
        <?= $r['mode'] === 'dynamic' ? ' <span class="text-body-secondary">' . (int) $r['scan_count'] . ' <i class="bi bi-phone"></i></span>' : '' ?></span></li><?php endforeach; ?>
  </ul><?php endif; ?>
</div>
