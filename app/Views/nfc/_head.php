<?php
/** En-tête commun des pages Cartes NFC. @var string $title @var ?string $sub @var ?string $icon @var ?string $actions */
require_once __DIR__ . '/_fn.php';
?>
<link rel="stylesheet" href="<?= e(asset('css/qr.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/nfc.css')) ?>">
<div class="qr-head" dir="<?= e(\App\Core\Lang::dir()) ?>">
  <div><h1><i class="bi <?= e($icon ?? 'bi-broadcast-pin') ?>"></i> <?= e($title) ?></h1><?php if (!empty($sub)): ?><p><?= e($sub) ?></p><?php endif; ?></div>
  <div class="qr-actions"><?= $actions ?? '' ?>
    <form method="post" action="<?= e(url('nfc/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('nfc.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e(trim((string) \App\Core\Request::route(), '/')) ?>">
      <?php foreach (\App\Core\Lang::LOCALES as $loc => $locLabel): ?><button class="btn btn-outline-secondary<?= \App\Core\Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button><?php endforeach; ?>
    </form></div>
</div>
