<?php
/**
 * En-tête commun SERIAL DESIGNER PRO : titre, navigation du module (12 rubriques), sélecteur de langue.
 * @var string $icon @var string $title @var string $sub @var string $back @var string $actions @var string $active
 */
use App\Core\Lang;

$nav = [
    ['serial', 'dashboard', 'bi-speedometer2', 'serial.view'],
    ['serial/products', 'products', 'bi-tags', 'serial.view'],
    ['serial/designer', 'designer', 'bi-vector-pen', 'serial.design'],
    ['serial/series', 'numbering', 'bi-sort-numeric-down', 'serial.view'],
    ['serial/data', 'data', 'bi-table', 'serial.generate'],
    ['serial/codes', 'codes', 'bi-qr-code', 'serial.view'],
    ['serial/imposition', 'imposition', 'bi-grid-3x3', 'serial.generate'],
    ['serial/batch', 'batch', 'bi-lightning-charge', 'serial.generate'],
    ['serial/verify', 'verify', 'bi-upc-scan', 'serial.verify'],
    ['serial/templates', 'templates', 'bi-collection', 'serial.view'],
    ['serial/batches', 'history', 'bi-clock-history', 'serial.view'],
    ['serial/settings', 'settings', 'bi-gear', 'serial.settings'],
];
?>
<link rel="stylesheet" href="<?= e(asset('css/bon-designer.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/serial.css')) ?>">
<div class="hoc-page-head sr-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi <?= e($icon) ?>"></i> <?= e($title) ?></h1>
    <?php if (!empty($sub)): ?><p class="text-body-secondary mb-0"><?= e($sub) ?></p><?php endif; ?></div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <?= $actions ?? '' ?>
    <form method="post" action="<?= e(url('serial/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('sr.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($back ?? 'serial') ?>">
      <?php foreach (Lang::LOCALES as $loc => $locLabel): ?>
        <button class="btn btn-outline-secondary<?= Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button>
      <?php endforeach; ?>
    </form>
  </div>
</div>
<nav class="bd-nav sr-nav" aria-label="Serial Designer">
  <?php foreach ($nav as [$route, $key, $ic, $perm]): if (!can($perm)) { continue; } ?>
    <a class="bd-nav-item<?= ($active ?? '') === $key ? ' active' : '' ?>" href="<?= e(url($route)) ?>"><i class="bi <?= e($ic) ?>"></i><span><?= e(t('sr.menu.' . $key)) ?></span></a>
  <?php endforeach; ?>
</nav>
