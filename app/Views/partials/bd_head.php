<?php
/**
 * En-tête commun BON DESIGNER PRO : titre, navigation du module, sélecteur de langue.
 * @var string $icon @var string $title @var string $sub @var string $back @var string $actions @var string $active
 */
use App\Core\Lang;

$nav = [
    ['bon-designer', 'dashboard', 'bi-speedometer2', 'bon.view'],
    ['bon-designer/company', 'company', 'bi-building', 'bon.settings'],
    ['bon-designer/templates', 'designer', 'bi-vector-pen', 'bon.design'],
    ['bon-designer/series', 'numbering', 'bi-123', 'bon.settings'],
    ['bon-designer/batch', 'batch', 'bi-stack', 'bon.generate'],
    ['bon-designer/fill', 'fill', 'bi-pencil-square', 'bon.generate'],
    ['bon-designer/documents', 'export', 'bi-file-earmark-pdf', 'bon.view'],
    ['bon-designer/history', 'history', 'bi-printer', 'bon.view'],
    ['bon-designer/settings', 'settings', 'bi-gear', 'bon.settings'],
];
?>
<link rel="stylesheet" href="<?= e(asset('css/bon-designer.css')) ?>">
<div class="hoc-page-head bd-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi <?= e($icon) ?>"></i> <?= e($title) ?></h1>
    <?php if (!empty($sub)): ?><p class="text-body-secondary mb-0"><?= e($sub) ?></p><?php endif; ?></div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <?= $actions ?? '' ?>
    <form method="post" action="<?= e(url('bon-designer/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('bd.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($back ?? 'bon-designer') ?>">
      <?php foreach (Lang::LOCALES as $loc => $locLabel): ?>
        <button class="btn btn-outline-secondary<?= Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button>
      <?php endforeach; ?>
    </form>
  </div>
</div>
<nav class="bd-nav" aria-label="Bon Designer">
  <?php foreach ($nav as [$route, $key, $ic, $perm]): if (!can($perm)) { continue; } ?>
    <a class="bd-nav-item<?= ($active ?? '') === $key ? ' active' : '' ?>" href="<?= e(url($route)) ?>"><i class="bi <?= e($ic) ?>"></i><span><?= e(t('bd.menu.' . $key)) ?></span></a>
  <?php endforeach; ?>
</nav>
