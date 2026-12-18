<?php
/** Paramètres du module. @var string $mode @var int $max @var float $safe */
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-gear', 'title' => t('bd.settings'), 'sub' => t('bd.settings_sub'), 'back' => 'bon-designer/settings', 'active' => 'settings']); ?>
<form method="post" action="<?= e(url('bon-designer/settings')) ?>" class="card" style="max-width:720px"><?= csrf_field() ?><div class="card-body row g-3">
  <div class="col-12"><label class="form-label" for="st_mode"><?= e(t('bd.default_mode')) ?></label><select class="form-select" id="st_mode" name="mode">
    <?php foreach (['both', 'original', 'duplicate'] as $m): ?><option value="<?= $m ?>"<?= $mode === $m ? ' selected' : '' ?>><?= e(t('bd.mode.' . $m)) ?></option><?php endforeach; ?></select>
    <div class="form-text"><?= e(t('bd.default_mode_help')) ?></div></div>
  <div class="col-md-6"><label class="form-label" for="st_max"><?= e(t('bd.max_batch_label')) ?></label><input class="form-control" type="number" min="1" max="10000" id="st_max" name="max" value="<?= (int) $max ?>">
    <div class="form-text"><?= e(t('bd.max_batch_help')) ?></div></div>
  <div class="col-md-6"><label class="form-label" for="st_safe"><?= e(t('bd.safe_margin')) ?></label><div class="input-group"><input class="form-control" type="number" min="0" max="20" step="0.5" id="st_safe" name="safe" value="<?= e((string) $safe) ?>"><span class="input-group-text">mm</span></div>
    <div class="form-text"><?= e(t('bd.safe_margin_help')) ?></div></div>
  <div class="col-12"><div class="alert alert-light border small mb-0"><i class="bi bi-printer"></i> <?= e(t('bd.print_settings_tip')) ?></div></div>
</div><div class="card-footer"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('bd.save')) ?></button></div></form>
</div>
