<?php
/** En-tête des pages de l'assistant IA (titre, sélecteur de langue). @var string $icon @var string $title @var string $sub @var string $back @var string $actions */
use App\Core\Lang;
?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi <?= e($icon) ?>"></i> <?= e($title) ?></h1>
    <?php if (!empty($sub)): ?><p class="text-body-secondary mb-0"><?= e($sub) ?></p><?php endif; ?></div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <?= $actions ?? '' ?>
    <form method="post" action="<?= e(url('ai/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('ai.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($back ?? 'ai') ?>">
      <?php foreach (Lang::LOCALES as $loc => $locLabel): ?>
        <button class="btn btn-outline-secondary<?= Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button>
      <?php endforeach; ?>
    </form>
  </div>
</div>
