<?php
/** Sélecteur de type de QR et modèles. @var array $templates */
use App\Services\Qr\QrPayload;
$title = t('qr.new');
$sub = t('qr.types_sub');
$icon = 'bi-plus-square';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="qr-card"><h2><i class="bi bi-ui-checks-grid"></i> <?= e(t('qr.choose_type')) ?></h2>
  <div class="qr-types">
  <?php foreach (QrPayload::TYPES as $ty => $def): ?>
    <a class="qr-type" href="<?= e(url('qr/new', ['type' => $ty] + array_filter(['customer_id' => (int) ($_GET['customer_id'] ?? 0), 'product_id' => (int) ($_GET['product_id'] ?? 0), 'sales_order_id' => (int) ($_GET['sales_order_id'] ?? 0)]))) ?>">
      <i class="bi <?= e($def['icon']) ?>"></i><b><?= e(t('qr.type.' . $ty)) ?></b><small><?= e(t('qr.type_desc.' . $ty)) ?></small>
      <?php if ($def['dynamic']): ?><span class="badge text-bg-primary"><?= e(t('qr.dynamic_possible')) ?></span><?php endif; ?>
    </a>
  <?php endforeach; ?>
  </div></div>
<div class="qr-card"><h2><i class="bi bi-collection"></i> <?= e(t('qr.start_from_template')) ?></h2>
  <div class="d-flex flex-wrap gap-2">
  <?php foreach ($templates as $tp): ?>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('qr/new', ['template' => $tp['id']])) ?>"><i class="bi <?= e(QrPayload::TYPES[$tp['qr_type']]['icon'] ?? 'bi-qr-code') ?>"></i>
      <?= e(\App\Core\Lang::locale() === 'ar' && $tp['name_ar'] ? $tp['name_ar'] : $tp['name']) ?><?= $tp['customer_name'] ? ' — ' . e($tp['customer_name']) : '' ?></a>
  <?php endforeach; ?>
  </div></div>
<div class="qr-note"><i class="bi bi-info-circle"></i> <?= e(t('qr.static_vs_dynamic')) ?></div>
</div>
