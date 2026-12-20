<?php
/** En-tête commun des pages QR. @var string $icon @var string $title @var string $sub @var string $actions */
?>
<link rel="stylesheet" href="<?= e(asset('css/qr.css')) ?>">
<div class="qr-head" dir="<?= e(\App\Core\Lang::dir()) ?>">
  <div><h1><i class="bi <?= e($icon ?? 'bi-qr-code') ?>"></i> <?= e($title) ?></h1><?php if (!empty($sub)): ?><p><?= e($sub) ?></p><?php endif; ?></div>
  <div class="qr-actions"><?= $actions ?? '' ?>
    <form method="post" action="<?= e(url('qr/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('qr.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e(trim((string) \App\Core\Request::route(), '/')) ?>">
      <?php foreach (\App\Core\Lang::LOCALES as $loc => $locLabel): ?><button class="btn btn-outline-secondary<?= \App\Core\Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button><?php endforeach; ?>
    </form></div>
</div>
