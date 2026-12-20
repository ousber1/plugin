<?php
/** En-tête commun des pages papeterie. @var string $icon @var string $title @var string $sub @var string $actions */
?>
<link rel="stylesheet" href="<?= e(asset('css/stationery.css')) ?>">
<div class="st-head" dir="<?= e(\App\Core\Lang::dir()) ?>">
  <div><h1><i class="bi <?= e($icon ?? 'bi-journal-bookmark') ?>"></i> <?= e($title) ?></h1><?php if (!empty($sub)): ?><p><?= e($sub) ?></p><?php endif; ?></div>
  <div class="st-actions"><?= $actions ?? '' ?>
    <form method="post" action="<?= e(url('stationery/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('st.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e(trim((string) \App\Core\Request::route(), '/')) ?>">
      <?php foreach (\App\Core\Lang::LOCALES as $loc => $locLabel): ?><button class="btn btn-outline-secondary<?= \App\Core\Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button><?php endforeach; ?>
    </form></div>
</div>
<script>window.ST_I18N = <?= json_encode(array_combine(
    ['item', 'qty', 'unit', 'total', 'total_cost', 'suggested', 'final', 'profit', 'k_per_unit', 'k_per_document', 'k_per_copy', 'k_sheets', 'k_hours', 'catalog', 'saved', 'per_sheet', 'sheets'],
    array_map(static fn($k) => t('st.js.' . $k), ['item', 'qty', 'unit', 'total', 'total_cost', 'suggested', 'final', 'profit', 'k_per_unit', 'k_per_document', 'k_per_copy', 'k_sheets', 'k_hours', 'catalog', 'saved', 'per_sheet', 'sheets'])
), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
