<?php
/**
 * Visionneuse d'épreuve (équipe et portail) : barre d'outils, onglets de fichiers, scène annotable.
 * @var array $viewer configuration (voir ProofController::viewerConfig)
 */
$canAnn = !empty($viewer['canAnnotate']);
?>
<div class="pv" data-proof-viewer data-config="<?= e(json_encode($viewer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" tabindex="-1">
  <div class="pv-bar" data-pv-bar role="toolbar" aria-label="<?= e(t('cp.js.toolbar')) ?>">
    <span data-pv-version-wrap><select class="form-select form-select-sm" data-pv-version aria-label="<?= e(t('cp.f.version')) ?>" style="max-width: 13rem"></select></span>
    <span class="sep pv-hide-xs"></span>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-pv-page="-1" title="<?= e(t('cp.js.prev_page')) ?>"><i class="bi bi-chevron-left"></i></button>
    <span data-pv-pagelabel>1 / 1</span>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-pv-page="1" title="<?= e(t('cp.js.next_page')) ?>"><i class="bi bi-chevron-right"></i></button>
    <span class="sep"></span>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-pv-zoom="-1" title="<?= e(t('cp.js.zoom_out')) ?>"><i class="bi bi-zoom-out"></i></button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-pv-zoom="0" title="<?= e(t('cp.js.fit')) ?>"><span data-pv-zoomlabel>100 %</span></button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-pv-zoom="1" title="<?= e(t('cp.js.zoom_in')) ?>"><i class="bi bi-zoom-in"></i></button>
    <?php if ($canAnn): ?>
      <span class="sep"></span>
      <div class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('cp.js.tools')) ?>">
        <button type="button" class="btn btn-outline-secondary active" data-pv-tool="select" title="<?= e(t('cp.js.tool_select')) ?>"><i class="bi bi-hand-index"></i></button>
        <button type="button" class="btn btn-outline-secondary" data-pv-tool="pin" title="<?= e(t('cp.js.tool_pin')) ?>"><i class="bi bi-geo-alt"></i></button>
        <button type="button" class="btn btn-outline-secondary" data-pv-tool="rect" title="<?= e(t('cp.js.tool_rect')) ?>"><i class="bi bi-bounding-box"></i></button>
        <button type="button" class="btn btn-outline-secondary" data-pv-tool="highlight" title="<?= e(t('cp.js.tool_highlight')) ?>"><i class="bi bi-highlighter"></i></button>
        <button type="button" class="btn btn-outline-secondary" data-pv-tool="arrow" title="<?= e(t('cp.js.tool_arrow')) ?>"><i class="bi bi-arrow-up-right"></i></button>
      </div>
      <span class="pv-colors pv-hide-xs" aria-label="<?= e(t('cp.js.color')) ?>">
        <?php foreach (['#e11d48', '#2563eb', '#16a34a', '#9333ea', '#111827'] as $i => $c): ?><button type="button" class="<?= $i === 0 ? 'active' : '' ?>" style="--c: <?= $c ?>" data-pv-color="<?= $c ?>" aria-label="<?= $c ?>"></button><?php endforeach; ?>
      </span>
    <?php endif; ?>
    <span class="ms-auto"></span>
    <label class="form-check form-switch small mb-0 pv-hide-xs" title="<?= e(t('cp.js.show_resolved')) ?>"><input class="form-check-input" type="checkbox" data-pv-resolved checked> <i class="bi bi-chat-square-dots"></i> <span data-pv-anncount>0</span></label>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-pv-compare title="<?= e(t('cp.js.compare')) ?>"><i class="bi bi-layout-split"></i> <span class="d-none d-md-inline"><?= e(t('cp.js.compare')) ?></span></button>
    <a class="btn btn-sm btn-outline-secondary" data-pv-download hidden href="#" title="<?= e(t('cp.js.download')) ?>"><i class="bi bi-download"></i></a>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-pv-fullscreen title="<?= e(t('cp.js.fullscreen')) ?>"><i class="bi bi-arrows-fullscreen"></i></button>
  </div>
  <div class="pv-bar py-1" data-pv-compare-box hidden>
    <span class="small"><i class="bi bi-layout-split"></i> <?= e(t('cp.js.compare_with')) ?></span>
    <select class="form-select form-select-sm" data-pv-compare-version style="max-width: 14rem"></select>
    <div class="btn-group btn-group-sm"><button type="button" class="btn btn-outline-secondary active" data-pv-mode="side"><?= e(t('cp.js.side')) ?></button><button type="button" class="btn btn-outline-secondary" data-pv-mode="slider"><?= e(t('cp.js.curtain')) ?></button></div>
  </div>
  <div class="alert alert-warning rounded-0 border-0 py-1 px-3 mb-0 small" data-pv-old hidden><i class="bi bi-clock-history"></i> <?= e(t('cp.js.old_version')) ?></div>
  <div class="pv-files" data-pv-files hidden></div>
  <div class="pv-status" data-pv-status hidden></div>
  <div class="pv-stage" data-pv-stage></div>
  <div class="pv-hint"><?= e($canAnn ? t('cp.js.hint_annotate') : t('cp.js.hint_view')) ?></div>
</div>
