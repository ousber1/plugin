<?php
/** Espace client : mes cartes NFC. @var array $rows @var array $jobs @var array $stats @var array $pc */
require_once __DIR__ . '/_fn.php';
?>
<link rel="stylesheet" href="<?= e(asset('css/qr.css')) ?>"><link rel="stylesheet" href="<?= e(asset('css/nfc.css')) ?>">
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
  <div class="op-card mb-3"><h1 class="h4 fw-bold mb-1"><i class="bi bi-broadcast-pin"></i> <?= e(t('nfc.c.title')) ?></h1><p class="text-body-secondary mb-0"><?= e(t('nfc.c.sub')) ?></p></div>
  <div class="qr-kpis">
    <div class="qr-kpi"><small><?= e(t('nfc.c.profiles')) ?></small><b><?= count($rows) ?></b></div>
    <div class="qr-kpi" style="--k:#20c997"><small><?= e(t('nfc.c.visits_30')) ?></small><b><?= (int) $stats['visits'] ?></b></div>
    <div class="qr-kpi" style="--k:#6f42c1"><small><?= e(t('nfc.st.vcards')) ?></small><b><?= (int) $stats['vcards'] ?></b></div>
  </div>
  <div class="op-card p-0 mb-3"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= e(t('nfc.profile')) ?></th><th><?= e(t('nfc.status')) ?></th><th class="text-end"><?= e(t('nfc.visits_30')) ?></th></tr></thead>
    <tbody><?php if (!$rows): ?><tr><td colspan="3" class="text-body-secondary small"><?= e(t('nfc.c.none')) ?></td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?><tr><td><a class="fw-semibold" href="<?= e(url('client/nfc/' . $r['id'])) ?>"><?= e($r['full_name']) ?></a><br><small class="text-body-secondary"><?= e($r['number']) ?><?= $r['company'] ? ' · ' . e($r['company']) : '' ?></small></td>
      <td><?= nfc_badge('pstatus', $r['status']) ?></td><td class="text-end"><?= (int) $r['visits_30'] ?></td></tr><?php endforeach; ?></tbody>
  </table></div></div>
  <?php if ($jobs): ?>
  <div class="op-card p-0"><div class="p-3 pb-0 fw-semibold"><i class="bi bi-box-seam"></i> <?= e(t('nfc.c.orders')) ?></div><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= e(t('nfc.number')) ?></th><th><?= e(t('nfc.product')) ?></th><th><?= e(t('nfc.qty')) ?></th><th><?= e(t('nfc.stage_h')) ?></th></tr></thead><tbody>
    <?php foreach ($jobs as $j): ?><tr><td><?= e($j['number']) ?><br><small class="text-body-secondary"><?= e(format_date($j['created_at'])) ?></small></td><td><?= e($j['product']) ?></td><td><?= (int) $j['quantity'] ?></td><td><?= nfc_stage($j['stage']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
  <?php endif; ?>
</div>
