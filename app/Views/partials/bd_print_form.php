<?php
/**
 * Options d'impression d'une sélection de bons (POST vers bon-designer/print).
 * @var array $hidden champs cachés (log, series/from/to, ids[]) @var string $defaultMode @var int $docs @var string $formId (optionnel)
 */
$docs = (int) ($docs ?? 0);
$formId ??= 'printForm';
?>
<form method="post" action="<?= e(url('bon-designer/print')) ?>" target="_blank" class="bd-print-form" id="<?= e($formId) ?>"><?= csrf_field() ?>
  <?php foreach ($hidden as $k => $v): foreach ((array) $v as $vv): ?><input type="hidden" name="<?= e(is_array($v) ? $k . '[]' : $k) ?>" value="<?= e((string) $vv) ?>"><?php endforeach; endforeach; ?>
  <div class="bd-modes" role="radiogroup" aria-label="<?= e(t('bd.print_mode')) ?>">
    <?php foreach (['both' => ['bi-files', 2], 'original' => ['bi-file-earmark', 1], 'duplicate' => ['bi-file-earmark-break', 1]] as $m => [$ic, $mult]): ?>
      <label class="bd-mode"><input type="radio" name="mode" value="<?= e($m) ?>"<?= $defaultMode === $m ? ' checked' : '' ?>>
        <span><i class="bi <?= e($ic) ?>"></i><b><?= e(t('bd.mode.' . $m)) ?></b><small data-mult="<?= $mult ?>"><?= $docs ? number_format($docs * $mult, 0, ',', ' ') . ' ' . e(t('bd.pages_a5')) : e(t('bd.mode_help.' . $m)) ?></small></span></label>
    <?php endforeach; ?>
  </div>
  <details class="bd-impose mt-2"><summary class="small"><?= e(t('bd.impose_title')) ?></summary>
    <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="impose" value="a4_2up" id="<?= e($formId) ?>_imp"><label class="form-check-label small" for="<?= e($formId) ?>_imp"><?= e(t('bd.impose_a4')) ?></label></div>
  </details>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <button class="btn btn-primary" name="dl" value="0"><i class="bi bi-printer"></i> <?= e(t('bd.print')) ?></button>
    <button class="btn btn-outline-primary" name="dl" value="1"><i class="bi bi-download"></i> <?= e(t('bd.download_pdf')) ?></button>
  </div>
  <div class="small text-body-secondary mt-2"><i class="bi bi-info-circle"></i> <?= e(t('bd.print_tip')) ?></div>
</form>
