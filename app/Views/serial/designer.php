<?php
/**
 * Concepteur visuel de cartes / billets numérotés (recto / verso, champs dynamiques, QR, codes-barres).
 * @var array $tpl @var array $boot
 */
use App\Core\Lang;
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<link rel="stylesheet" href="<?= e(asset('css/bon-designer.css')) ?>"><link rel="stylesheet" href="<?= e(asset('css/serial.css')) ?>">
<div class="bd-designer sr-designer" id="sd">
  <div class="bd-toolbar">
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('serial/templates')) ?>" title="<?= e(t('sr.menu.templates')) ?>"><i class="bi bi-arrow-left"></i></a>
    <input class="form-control form-control-sm bd-tpl-name" id="sdName" maxlength="150" aria-label="<?= e(t('sr.tpl_name')) ?>">
    <div class="bd-tb-group">
      <button class="btn btn-sm btn-primary" data-act="save" title="Ctrl+S"><i class="bi bi-save"></i> <?= e(t('sr.save')) ?></button>
      <button class="btn btn-sm btn-outline-secondary" data-act="undo" title="Ctrl+Z" aria-label="<?= e(t('sr.undo')) ?>"><i class="bi bi-arrow-counterclockwise"></i></button>
      <button class="btn btn-sm btn-outline-secondary" data-act="redo" title="Ctrl+Y" aria-label="<?= e(t('sr.redo')) ?>"><i class="bi bi-arrow-clockwise"></i></button>
      <button class="btn btn-sm btn-outline-secondary" data-act="dup" title="Ctrl+D" aria-label="<?= e(t('sr.duplicate')) ?>"><i class="bi bi-copy"></i></button>
      <button class="btn btn-sm btn-outline-secondary" data-act="group" title="Ctrl+G" aria-label="<?= e(t('sr.group')) ?>"><i class="bi bi-collection"></i></button>
      <button class="btn btn-sm btn-outline-secondary" data-act="ungroup" title="Ctrl+Shift+G" aria-label="<?= e(t('sr.ungroup')) ?>"><i class="bi bi-grid-1x2"></i></button>
      <button class="btn btn-sm btn-outline-danger" data-act="del" title="Suppr" aria-label="<?= e(t('sr.delete')) ?>"><i class="bi bi-trash"></i></button>
    </div>
    <div class="bd-tb-group">
      <div class="form-check form-switch mb-0 d-flex align-items-center gap-1 small"><input class="form-check-input m-0" type="checkbox" id="sdSample" checked><label class="form-check-label" for="sdSample"><?= e(t('sr.sample_values')) ?></label></div>
      <button class="btn btn-sm btn-outline-secondary" data-act="zoomout" aria-label="Zoom -"><i class="bi bi-zoom-out"></i></button><span class="small align-self-center" id="sdZoom">100 %</span>
      <button class="btn btn-sm btn-outline-secondary" data-act="zoomin" aria-label="Zoom +"><i class="bi bi-zoom-in"></i></button>
    </div>
    <div class="bd-tb-group bd-status">
      <span class="small text-body-secondary align-self-center" id="sdState"></span>
      <button class="btn btn-sm btn-outline-secondary" data-act="check"><i class="bi bi-clipboard-check"></i> <?= e(t('sr.check_layout')) ?></button>
      <button class="btn btn-sm btn-outline-primary" data-act="preview"><i class="bi bi-eye"></i> <?= e(t('sr.preview')) ?></button>
      <button class="btn btn-sm btn-outline-primary" data-act="pdf"><i class="bi bi-filetype-pdf"></i> PDF</button>
      <?php if (can('serial.generate')): ?><button class="btn btn-sm btn-success" data-act="generate"><i class="bi bi-lightning-charge"></i> <?= e(t('sr.generate')) ?></button><?php endif; ?>
    </div>
  </div>

  <aside class="bd-left">
    <ul class="nav nav-pills nav-fill bd-tabs" role="tablist">
      <li class="nav-item"><button class="nav-link active" data-tab="add"><?= e(t('sr.tab.elements')) ?></button></li>
      <li class="nav-item"><button class="nav-link" data-tab="fields"><?= e(t('sr.tab.fields')) ?></button></li>
      <li class="nav-item"><button class="nav-link" data-tab="layers"><?= e(t('sr.tab.layers')) ?></button></li>
    </ul>
    <div data-pane="add">
      <div class="bd-group-title"><?= e(t('sr.grp.basic')) ?></div>
      <div class="bd-tiles">
        <button data-add="text"><i class="bi bi-fonts"></i><?= e(t('sr.el.text')) ?></button>
        <button data-add="image"><i class="bi bi-image"></i><?= e(t('sr.el.image')) ?></button>
        <button data-add="logo"><i class="bi bi-buildings"></i><?= e(t('sr.el.logo')) ?></button>
        <button data-add="rect"><i class="bi bi-square"></i><?= e(t('sr.el.rect')) ?></button>
        <button data-add="ellipse"><i class="bi bi-circle"></i><?= e(t('sr.el.ellipse')) ?></button>
        <button data-add="line"><i class="bi bi-dash-lg"></i><?= e(t('sr.el.line')) ?></button>
        <button data-add="icon"><i class="bi bi-star"></i><?= e(t('sr.el.icon')) ?></button>
      </div>
      <div class="bd-group-title"><?= e(t('sr.grp.dynamic')) ?></div>
      <div class="bd-tiles">
        <button data-add="serial"><i class="bi bi-123"></i><?= e(t('sr.el.serial')) ?></button>
        <button data-add="field"><i class="bi bi-input-cursor-text"></i><?= e(t('sr.el.field')) ?></button>
        <button data-add="qrcode"><i class="bi bi-qr-code"></i><?= e(t('sr.el.qrcode')) ?></button>
        <button data-add="barcode"><i class="bi bi-upc"></i><?= e(t('sr.el.barcode')) ?></button>
        <button data-add="company"><i class="bi bi-telephone"></i><?= e(t('sr.el.company')) ?></button>
        <button data-add="stubserial"><i class="bi bi-scissors"></i><?= e(t('sr.el.stub_serial')) ?></button>
      </div>
      <div class="bd-group-title"><?= e(t('sr.grp.tokens')) ?></div>
      <div class="sr-chipset small" id="sdTokens"></div>
      <div class="bd-hint small"><i class="bi bi-keyboard"></i> <?= e(t('sr.designer_hint')) ?></div>
    </div>
    <div data-pane="fields" hidden><div class="bd-field-list" id="sdFields"></div><button class="btn btn-sm btn-outline-primary w-100" id="sdAddField"><i class="bi bi-plus"></i> <?= e(t('sr.add_field')) ?></button>
      <div class="bd-hint small"><?= e(t('sr.fields_hint')) ?></div></div>
    <div data-pane="layers" hidden><div class="bd-layers" id="sdLayers"></div></div>
  </aside>

  <section class="bd-center">
    <div class="bd-pagebar">
      <div class="btn-group btn-group-sm sr-side-tabs" id="sdSides">
        <button class="btn btn-outline-primary active" data-side="0"><b>1</b> <?= e(t('sr.front')) ?></button>
        <button class="btn btn-outline-primary" data-side="1"><b>2</b> <?= e(t('sr.back')) ?></button>
      </div>
      <span class="small text-body-secondary" id="sdDims"></span>
      <span class="sr-legend ms-auto"><span><i style="background:rgba(220,53,69,.35)"></i><?= e(t('sr.leg.bleed')) ?></span><span><i style="border:1px dashed #dc3545;background:none"></i><?= e(t('sr.leg.safe')) ?></span><span><i style="background:#0d6efd"></i><?= e(t('sr.leg.perf')) ?></span></span>
    </div>
    <div class="bd-stage" id="sdStage"></div>
    <div class="bd-issues" id="sdIssues"></div>
  </section>

  <aside class="bd-right" id="sdProps"></aside>
</div>

<div class="modal fade" id="sdPreviewModal" tabindex="-1"><div class="modal-dialog modal-xl"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><?= e(t('sr.preview')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('sr.close')) ?>"></button></div>
  <div class="modal-body p-0 bd-preview-body"><iframe id="sdFrame" title="PDF"></iframe></div></div></div></div>
<input type="file" id="sdFile" accept="image/png,image/jpeg,image/webp" hidden>
<script>window.SD_BOOT = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>; window.SD_CSRF = <?= json_encode(csrf_token()) ?>;</script>
<script src="<?= e(asset('js/serial-designer.js')) ?>"></script>
</div>
