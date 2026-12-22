<?php
/** Espace client : modifier un profil. @var array $p @var array $stats @var array $errors @var array $pc */
require_once __DIR__ . '/_fn.php';
?>
<link rel="stylesheet" href="<?= e(asset('css/qr.css')) ?>"><link rel="stylesheet" href="<?= e(asset('css/nfc.css')) ?>">
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
  <div class="op-card mb-3 d-flex flex-wrap justify-content-between gap-2 align-items-center">
    <div><h1 class="h4 fw-bold mb-1"><?= e($p['full_name']) ?> <?= nfc_badge('pstatus', $p['status']) ?></h1><p class="text-body-secondary mb-0 small"><?= e($p['number']) ?> · <span class="qr-mono"><?= e($p['url']) ?></span></p></div>
    <div class="d-flex gap-2"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('client/nfc')) ?>"><i class="bi bi-arrow-left"></i> <?= e(t('nfc.c.back')) ?></a>
      <?php if ($p['status'] === 'active'): ?><a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="<?= e($p['url']) ?>"><i class="bi bi-box-arrow-up-right"></i> <?= e(t('nfc.c.open')) ?></a><?php endif; ?></div>
  </div>
  <div class="qr-note mb-3"><i class="bi bi-info-circle"></i> <?= e(t('nfc.c.edit_note')) ?></div>
  <div class="row g-3">
    <div class="col-lg-8"><div class="op-card"><h2 class="h6 fw-semibold"><i class="bi bi-pencil-square"></i> <?= e(t('nfc.edit_profile')) ?></h2>
      <?php $action = url('client/nfc/' . $p['id']); require __DIR__ . '/_profile_form.php'; ?></div>
      <div class="op-card mt-3"><h2 class="h6 fw-semibold"><i class="bi bi-graph-up"></i> <?= e(t('nfc.c.stats_30')) ?></h2><?php require __DIR__ . '/_stats.php'; ?></div>
    </div>
    <div class="col-lg-4">
      <div class="op-card mb-3"><h2 class="h6 fw-semibold"><i class="bi bi-qr-code"></i> QR</h2>
        <div class="btn-group btn-group-sm w-100"><?php foreach (['png', 'svg', 'pdf'] as $fm): ?><a class="btn btn-outline-primary" href="<?= e(url('client/nfc/' . $p['id'] . '/qr', ['format' => $fm])) ?>"><?= strtoupper($fm) ?></a><?php endforeach; ?></div></div>
      <div class="op-card mb-3"><h2 class="h6 fw-semibold"><i class="bi bi-image"></i> <?= e(t('nfc.media')) ?></h2>
        <?php foreach (['photo', 'cover'] as $mk): ?><form method="post" enctype="multipart/form-data" action="<?= e(url('client/nfc/' . $p['id'] . '/media')) ?>" class="mb-2"><?= csrf_field() ?><input type="hidden" name="kind" value="<?= e($mk) ?>">
          <label class="form-label small"><?= e(t('nfc.media.' . $mk)) ?></label><div class="input-group input-group-sm"><input class="form-control" type="file" name="file" accept="image/jpeg,image/png,image/webp" required><button class="btn btn-outline-primary"><i class="bi bi-upload"></i></button></div></form><?php endforeach; ?></div>
      <?php if ($p['status'] === 'active'): ?>
      <div class="op-card"><h2 class="h6 fw-semibold"><i class="bi bi-pause-circle"></i> <?= e(t('nfc.c.suspend')) ?></h2>
        <?php if ($p['suspension_requested_at']): ?><p class="small mb-0"><?= e(t('nfc.c.suspend_pending')) ?></p><?php else: ?>
        <p class="small text-body-secondary"><?= e(t('nfc.c.suspend_hint')) ?></p>
        <form method="post" action="<?= e(url('client/nfc/' . $p['id'] . '/suspend')) ?>"><?= csrf_field() ?><input class="form-control form-control-sm mb-2" name="reason" maxlength="250" placeholder="<?= e(t('nfc.reason')) ?>">
          <button class="btn btn-sm btn-outline-warning w-100"><?= e(t('nfc.c.suspend_btn')) ?></button></form><?php endif; ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script src="<?= e(asset('js/nfc.js')) ?>"></script>
