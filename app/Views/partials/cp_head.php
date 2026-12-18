<?php
/**
 * En-tête commun CLIENT PROOF APPROVAL PRO : titre, navigation du module, sélecteur de langue.
 * @var string $icon @var string $title @var string $sub @var string $back @var string $actions @var string $active
 */
use App\Core\Lang;

$nav = [
    ['proofs', [], 'dashboard', 'bi-speedometer2', 'proofs.view'],
    ['proofs/create', [], 'create', 'bi-plus-circle', 'proofs.manage'],
    ['proofs/list', [], 'list', 'bi-collection', 'proofs.view'],
    ['proofs/list', ['status' => 'waiting'], 'waiting', 'bi-hourglass-split', 'proofs.view'],
    ['proofs/list', ['status' => 'revisions'], 'revisions', 'bi-pencil-square', 'proofs.view'],
    ['proofs/list', ['status' => 'approved'], 'approved', 'bi-check2-circle', 'proofs.view'],
    ['proofs/list', ['status' => 'rejected'], 'rejected', 'bi-x-circle', 'proofs.view'],
    ['proofs/history', [], 'history', 'bi-journal-check', 'proofs.view'],
    ['proofs/settings', [], 'settings', 'bi-gear', 'proofs.settings'],
];
?>
<link rel="stylesheet" href="<?= e(asset('css/proofs.css')) ?>">
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi <?= e($icon ?? 'bi-patch-check') ?>"></i> <?= $title ?></h1>
    <?php if (!empty($sub)): ?><p class="text-body-secondary mb-0"><?= $sub ?></p><?php endif; ?></div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <?= $actions ?? '' ?>
    <form method="post" action="<?= e(url('proofs/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('cp.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($back ?? 'proofs') ?>">
      <?php foreach (Lang::LOCALES as $loc => $locLabel): ?>
        <button class="btn btn-outline-secondary<?= Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button>
      <?php endforeach; ?>
    </form>
  </div>
</div>
<nav class="cp-nav" aria-label="<?= e(t('cp.title')) ?>">
  <?php foreach ($nav as [$route, $q, $key, $ic, $perm]): if (!can($perm)) { continue; } ?>
    <a class="<?= ($active ?? '') === $key ? 'active' : '' ?>" href="<?= e(url($route, $q)) ?>"><i class="bi <?= e($ic) ?>"></i><span><?= e(t('cp.menu.' . $key)) ?></span></a>
  <?php endforeach; ?>
</nav>
