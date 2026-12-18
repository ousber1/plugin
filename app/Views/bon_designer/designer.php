<?php
/**
 * Concepteur visuel : canevas A5 exact (148 × 210 mm), pages 1 (original) et 2 (duplicata), éléments, champs, calques, propriétés.
 * @var array $tpl @var array $company @var array $issues @var array $boot
 */
use App\Core\Lang;
?>
<link rel="stylesheet" href="<?= e(asset('css/bon-designer.css')) ?>">
<script type="application/json" id="bdBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<input type="hidden" id="bdCsrf" value="<?= e(\App\Core\Csrf::token()) ?>">
<div class="bd bd-designer" id="bdApp" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
  <header class="bd-toolbar">
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('bon-designer/templates')) ?>" title="<?= e(t('bd.library')) ?>"><i class="bi bi-arrow-left"></i></a>
    <input class="form-control form-control-sm bd-tpl-name" id="tplName" maxlength="150" aria-label="<?= e(t('bd.name')) ?>">
    <span class="bd-ver small text-body-secondary" id="tplVer"></span>
    <div class="bd-tb-group">
      <button class="btn btn-sm btn-primary" id="btnSave" title="Ctrl+S"><i class="bi bi-floppy"></i> <span><?= e(t('bd.save')) ?></span></button>
      <button class="btn btn-sm btn-outline-secondary" id="btnUndo" title="Ctrl+Z" aria-label="<?= e(t('bd.undo')) ?>"><i class="bi bi-arrow-counterclockwise"></i></button>
      <button class="btn btn-sm btn-outline-secondary" id="btnRedo" title="Ctrl+Y" aria-label="<?= e(t('bd.redo')) ?>"><i class="bi bi-arrow-clockwise"></i></button>
      <button class="btn btn-sm btn-outline-secondary" id="btnDupEl" title="Ctrl+D"><i class="bi bi-copy"></i> <span><?= e(t('bd.duplicate_el')) ?></span></button>
      <button class="btn btn-sm btn-outline-secondary" id="btnPreview"><i class="bi bi-eye"></i> <span><?= e(t('bd.preview')) ?></span></button>
      <button class="btn btn-sm btn-outline-secondary" id="btnSync" title="<?= e(t('bd.sync_help')) ?>"><i class="bi bi-arrow-left-right"></i> <span><?= e(t('bd.sync')) ?></span></button>
      <button class="btn btn-sm btn-outline-secondary" id="btnPdf"><i class="bi bi-filetype-pdf"></i> <span><?= e(t('bd.export_pdf')) ?></span></button>
      <form method="post" action="<?= e($boot['urls']['duplicate']) ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('bd.duplicate_tpl')) ?>"><i class="bi bi-files"></i></button></form>
    </div>
    <span class="bd-status small" id="saveState" role="status" aria-live="polite"></span>
  </header>

  <aside class="bd-left">
    <ul class="nav nav-tabs nav-fill bd-tabs" role="tablist">
      <li class="nav-item"><button class="nav-link active" data-tab="elements"><i class="bi bi-plus-square"></i> <?= e(t('bd.tab_elements')) ?></button></li>
      <li class="nav-item"><button class="nav-link" data-tab="fields"><i class="bi bi-input-cursor-text"></i> <?= e(t('bd.tab_fields')) ?></button></li>
      <li class="nav-item"><button class="nav-link" data-tab="layers"><i class="bi bi-layers"></i> <?= e(t('bd.tab_layers')) ?></button></li>
    </ul>
    <div class="bd-tab" data-pane="elements">
      <div class="bd-group-title"><?= e(t('bd.g_text')) ?></div>
      <div class="bd-tiles">
        <button data-add="heading"><i class="bi bi-type-h1"></i><span><?= e(t('bd.add.heading')) ?></span></button>
        <button data-add="text"><i class="bi bi-fonts"></i><span><?= e(t('bd.add.text')) ?></span></button>
        <button data-add="number"><i class="bi bi-hash"></i><span><?= e(t('bd.add.number')) ?></span></button>
        <button data-add="copy"><i class="bi bi-bookmark"></i><span><?= e(t('bd.add.copy')) ?></span></button>
        <button data-add="company"><i class="bi bi-building"></i><span><?= e(t('bd.add.company')) ?></span></button>
        <button data-add="legal"><i class="bi bi-bank"></i><span><?= e(t('bd.add.legal')) ?></span></button>
      </div>
      <div class="bd-group-title"><?= e(t('bd.g_images')) ?></div>
      <div class="bd-tiles">
        <button data-add="logo"><i class="bi bi-award"></i><span><?= e(t('bd.add.logo')) ?></span></button>
        <button data-add="image"><i class="bi bi-image"></i><span><?= e(t('bd.add.image')) ?></span></button>
        <button data-add="icon"><i class="bi bi-star"></i><span><?= e(t('bd.add.icon')) ?></span></button>
      </div>
      <div class="bd-group-title"><?= e(t('bd.g_shapes')) ?></div>
      <div class="bd-tiles">
        <button data-add="rect"><i class="bi bi-square"></i><span><?= e(t('bd.add.rect')) ?></span></button>
        <button data-add="band"><i class="bi bi-distribute-vertical"></i><span><?= e(t('bd.add.band')) ?></span></button>
        <button data-add="ellipse"><i class="bi bi-circle"></i><span><?= e(t('bd.add.ellipse')) ?></span></button>
        <button data-add="hline"><i class="bi bi-dash-lg"></i><span><?= e(t('bd.add.hline')) ?></span></button>
        <button data-add="vline"><i class="bi bi-grip-vertical"></i><span><?= e(t('bd.add.vline')) ?></span></button>
      </div>
      <div class="bd-group-title"><?= e(t('bd.g_tables')) ?></div>
      <div class="bd-tiles">
        <button data-add="table"><i class="bi bi-table"></i><span><?= e(t('bd.add.table')) ?></span></button>
        <button data-add="qrcode"><i class="bi bi-qr-code"></i><span><?= e(t('bd.add.qrcode')) ?></span></button>
        <button data-add="barcode"><i class="bi bi-upc"></i><span><?= e(t('bd.add.barcode')) ?></span></button>
      </div>
      <input type="file" id="imgInput" accept="image/png,image/jpeg,image/webp" hidden>
      <div class="bd-hint small"><i class="bi bi-keyboard"></i> <?= e(t('bd.shortcuts')) ?></div>
    </div>
    <div class="bd-tab" data-pane="fields" hidden>
      <div class="d-flex gap-2 mb-2"><select class="form-select form-select-sm" id="newFieldType" aria-label="<?= e(t('bd.field_type')) ?>"></select><button class="btn btn-sm btn-primary text-nowrap" id="btnAddField"><i class="bi bi-plus-lg"></i> <?= e(t('bd.add_field')) ?></button></div>
      <div id="fieldList" class="bd-field-list"></div>
      <div id="fieldEditor"></div>
    </div>
    <div class="bd-tab" data-pane="layers" hidden><div id="layerList" class="bd-layers"></div></div>
  </aside>

  <main class="bd-center">
    <div class="bd-pagebar">
      <div class="btn-group btn-group-sm bd-pagetabs" role="tablist">
        <button class="btn btn-outline-primary active" data-page="0"><b>1</b> <?= e(t('bd.original')) ?></button>
        <button class="btn btn-outline-primary" data-page="1"><b>2</b> <?= e(t('bd.duplicate')) ?></button>
      </div>
      <div class="bd-zoom btn-group btn-group-sm"><button class="btn btn-outline-secondary" id="zoomOut" aria-label="zoom -"><i class="bi bi-zoom-out"></i></button>
        <button class="btn btn-outline-secondary" id="zoomFit"><span id="zoomVal">100%</span></button><button class="btn btn-outline-secondary" id="zoomIn" aria-label="zoom +"><i class="bi bi-zoom-in"></i></button></div>
      <div class="form-check form-switch small mb-0"><input class="form-check-input" type="checkbox" id="optSample"><label class="form-check-label" for="optSample"><?= e(t('bd.sample_data')) ?></label></div>
      <div class="form-check form-switch small mb-0"><input class="form-check-input" type="checkbox" id="optGuides" checked><label class="form-check-label" for="optGuides"><?= e(t('bd.guides')) ?></label></div>
      <span class="small text-body-secondary ms-auto" id="cursorPos">A5 · 148 × 210 mm</span>
    </div>
    <div class="bd-stage" id="stage"><div class="bd-page" id="page" dir="ltr"></div></div>
    <div class="bd-issues" id="issues"></div>
  </main>

  <aside class="bd-right" id="props"></aside>
</div>

<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-eye"></i> <?= e(t('bd.preview_title')) ?></h5>
    <div class="form-check form-switch ms-3 mb-0"><input class="form-check-input" type="checkbox" id="pvSample"><label class="form-check-label small" for="pvSample"><?= e(t('bd.sample_data')) ?></label></div>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body p-0 bd-preview-body"><iframe id="previewFrame" title="PDF"></iframe></div>
</div></div></div>
