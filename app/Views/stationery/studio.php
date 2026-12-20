<?php
/**
 * Studio de conception (créations et modèles) : canevas vectoriel en millimètres, glisser-déposer, redimensionnement,
 * rotation, alignements, calques, champs dynamiques, recto / verso, règles, grille et repères.
 * @var array $boot
 */
use App\Core\Lang;
$ro = !empty($boot['readonly']);
$ic = static fn(string $i) => '<i class="bi ' . $i . '"></i>';
?>
<link rel="stylesheet" href="<?= e(asset('css/stationery.css')) ?>">
<script type="application/json" id="stBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script type="application/json" id="stText"><?= json_encode([
    'saved' => t('st.saved'), 'saving' => t('st.saving'), 'unsaved' => t('st.unsaved'), 'conflict' => t('st.err.conflict'), 'error' => t('st.err.generic'),
    'readonly' => t('st.readonly'), 'confirm_delete' => t('st.confirm_delete_el'), 'no_issue' => t('st.pf.all_good'), 'template_name' => t('st.template_name_prompt'),
    'new_text' => t('st.el.new_text'), 'heading' => t('st.el.heading'), 'layer' => t('st.el.layer'), 'leave' => t('st.leave_unsaved'),
    'types' => array_combine(['text', 'rect', 'ellipse', 'line', 'image', 'qrcode', 'barcode', 'table'], array_map(static fn($k) => t('st.el.' . $k), ['text', 'rect', 'ellipse', 'line', 'image', 'qrcode', 'barcode', 'table'])),
    'p' => array_combine(['x', 'y', 'w', 'h', 'rot', 'name', 'locked', 'hidden', 'text', 'size', 'font', 'color', 'bold', 'italic', 'upper', 'align', 'valign', 'dir', 'lh', 'pad', 'fit', 'bg', 'border', 'border_w', 'radius', 'fill', 'stroke', 'stroke_w', 'dash', 'orient', 'src', 'fit_img', 'content', 'show_text', 'columns', 'rows', 'row_h', 'header_h', 'header_bg', 'header_color', 'stripe', 'row_lines', 'col_label', 'col_w', 'page', 'format', 'width', 'height', 'orientation', 'portrait', 'landscape', 'bleed', 'safe', 'sides', 'page_numbers', 'crop_marks', 'page_bg', 'qr_content', 'barcode_content', 'align_title', 'distribute', 'group', 'ungroup', 'front', 'back', 'forward', 'backward', 'duplicate', 'delete', 'label', 'label_ar', 'default', 'portal', 'replace_image', 'left', 'center', 'right', 'start', 'top', 'middle', 'bottom', 'auto', 'ltr', 'rtl', 'solid', 'dashed', 'dotted', 'contain', 'cover', 'stretch', 'sans', 'serif', 'mono', 'brand', 'brand2', 'none', 'element', 'selection', 'multi', 'custom', 'add_col', 'remove_col', 'h_line', 'v_line', 'insert_field', 'one_side', 'two_sides'], array_map(static fn($k) => t('st.p.' . $k), ['x', 'y', 'w', 'h', 'rot', 'name', 'locked', 'hidden', 'text', 'size', 'font', 'color', 'bold', 'italic', 'upper', 'align', 'valign', 'dir', 'lh', 'pad', 'fit', 'bg', 'border', 'border_w', 'radius', 'fill', 'stroke', 'stroke_w', 'dash', 'orient', 'src', 'fit_img', 'content', 'show_text', 'columns', 'rows', 'row_h', 'header_h', 'header_bg', 'header_color', 'stripe', 'row_lines', 'col_label', 'col_w', 'page', 'format', 'width', 'height', 'orientation', 'portrait', 'landscape', 'bleed', 'safe', 'sides', 'page_numbers', 'crop_marks', 'page_bg', 'qr_content', 'barcode_content', 'align_title', 'distribute', 'group', 'ungroup', 'front', 'back', 'forward', 'backward', 'duplicate', 'delete', 'label', 'label_ar', 'default', 'portal', 'replace_image', 'left', 'center', 'right', 'start', 'top', 'middle', 'bottom', 'auto', 'ltr', 'rtl', 'solid', 'dashed', 'dotted', 'contain', 'cover', 'stretch', 'sans', 'serif', 'mono', 'brand', 'brand2', 'none', 'element', 'selection', 'multi', 'custom', 'add_col', 'remove_col', 'h_line', 'v_line', 'insert_field', 'one_side', 'two_sides'])),
    'custom_field' => t('st.custom_field'), 'recto' => t('st.recto'), 'verso' => t('st.verso'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<input type="hidden" id="stCsrf" value="<?= e(\App\Core\Csrf::token()) ?>">
<div class="st st-studio" id="stStudio" dir="<?= e(Lang::dir()) ?>">
  <header>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e($boot['urls']['back']) ?>" title="<?= e(t('st.back')) ?>"><?= $ic('bi-arrow-left') ?></a>
    <input class="form-control form-control-sm st-name" id="stName" maxlength="190" aria-label="<?= e(t('st.title_label')) ?>" <?= $ro ? 'readonly' : '' ?>>
    <span class="small text-body-secondary"><?= e((string) $boot['number']) ?> · v<span id="stVer"></span></span>
    <span class="sep"></span>
    <?php if (!$ro): ?>
      <button class="btn btn-sm btn-primary" id="stSave" title="Ctrl+S"><?= $ic('bi-floppy') ?> <?= e(t('st.save')) ?></button>
      <button class="btn btn-sm btn-outline-secondary" id="stUndo" title="Ctrl+Z" aria-label="<?= e(t('st.undo')) ?>"><?= $ic('bi-arrow-counterclockwise') ?></button>
      <button class="btn btn-sm btn-outline-secondary" id="stRedo" title="Ctrl+Y" aria-label="<?= e(t('st.redo')) ?>"><?= $ic('bi-arrow-clockwise') ?></button>
      <span class="sep"></span>
    <?php endif; ?>
    <div class="st-pages btn-group btn-group-sm" id="stPages" role="group"></div>
    <span class="sep"></span>
    <div class="st-zoom"><button class="btn btn-sm btn-outline-secondary" id="stZoomOut" aria-label="Zoom -"><?= $ic('bi-zoom-out') ?></button>
      <span class="small" id="stZoomVal" style="min-width:42px;text-align:center">100%</span>
      <button class="btn btn-sm btn-outline-secondary" id="stZoomIn" aria-label="Zoom +"><?= $ic('bi-zoom-in') ?></button>
      <button class="btn btn-sm btn-outline-secondary" id="stZoomFit" title="<?= e(t('st.fit')) ?>"><?= $ic('bi-arrows-fullscreen') ?></button></div>
    <div class="btn-group btn-group-sm" role="group">
      <input type="checkbox" class="btn-check" id="stGrid" checked><label class="btn btn-outline-secondary" for="stGrid" title="<?= e(t('st.grid')) ?>"><?= $ic('bi-grid-3x3') ?></label>
      <input type="checkbox" class="btn-check" id="stSnap" checked><label class="btn btn-outline-secondary" for="stSnap" title="<?= e(t('st.snap')) ?>"><?= $ic('bi-magnet') ?></label>
      <input type="checkbox" class="btn-check" id="stZones" checked><label class="btn btn-outline-secondary" for="stZones" title="<?= e(t('st.zones')) ?>"><?= $ic('bi-bounding-box') ?></label>
      <input type="checkbox" class="btn-check" id="stValues" checked><label class="btn btn-outline-secondary" for="stValues" title="<?= e(t('st.show_values')) ?>"><?= $ic('bi-braces') ?></label>
    </div>
    <span class="sep"></span>
    <button class="btn btn-sm btn-outline-secondary" id="stPreview"><?= $ic('bi-filetype-pdf') ?> <?= e(t('st.preview_pdf')) ?></button>
    <?php if (!empty($boot['urls']['check'])): ?><button class="btn btn-sm btn-outline-secondary" id="stCheck"><?= $ic('bi-shield-check') ?> <?= e(t('st.check')) ?></button><?php endif; ?>
    <?php if (!empty($boot['urls']['svg'])): ?>
      <div class="dropdown"><button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"><?= $ic('bi-download') ?> <?= e(t('st.export')) ?></button>
        <ul class="dropdown-menu"><li><button class="dropdown-item" data-export="svg">SVG</button></li><li><button class="dropdown-item" data-export="png">PNG 300 dpi</button></li><li><button class="dropdown-item" data-export="jpeg">JPEG 300 dpi</button></li></ul></div>
    <?php endif; ?>
    <?php if (!empty($boot['urls']['template'])): ?><button class="btn btn-sm btn-outline-secondary" id="stAsTemplate"><?= $ic('bi-collection') ?> <?= e(t('st.save_as_template')) ?></button><?php endif; ?>
    <span class="st-state" id="stState" role="status" aria-live="polite"></span>
  </header>

  <aside class="st-left">
    <?php if ($ro): ?><div class="alert alert-warning py-2 small"><?= e(t('st.readonly')) ?></div><?php endif; ?>
    <h4><?= e(t('st.add')) ?></h4>
    <div class="st-tools">
      <button data-add="heading"><?= $ic('bi-type-h1') ?><span><?= e(t('st.el.heading')) ?></span></button>
      <button data-add="text"><?= $ic('bi-fonts') ?><span><?= e(t('st.el.text')) ?></span></button>
      <button data-add="number"><?= $ic('bi-hash') ?><span><?= e(t('st.el.number')) ?></span></button>
      <button data-add="rect"><?= $ic('bi-square') ?><span><?= e(t('st.el.rect')) ?></span></button>
      <button data-add="ellipse"><?= $ic('bi-circle') ?><span><?= e(t('st.el.ellipse')) ?></span></button>
      <button data-add="hline"><?= $ic('bi-dash-lg') ?><span><?= e(t('st.el.hline')) ?></span></button>
      <button data-add="vline"><?= $ic('bi-grip-vertical') ?><span><?= e(t('st.el.vline')) ?></span></button>
      <button data-add="logo"><?= $ic('bi-award') ?><span><?= e(t('st.el.logo')) ?></span></button>
      <button data-add="image"><?= $ic('bi-image') ?><span><?= e(t('st.el.image')) ?></span></button>
      <button data-add="qrcode"><?= $ic('bi-qr-code') ?><span><?= e(t('st.el.qrcode')) ?></span></button>
      <button data-add="barcode"><?= $ic('bi-upc') ?><span><?= e(t('st.el.barcode')) ?></span></button>
      <button data-add="table"><?= $ic('bi-table') ?><span><?= e(t('st.el.table')) ?></span></button>
    </div>
    <input type="file" id="stImageFile" accept="image/png,image/jpeg,image/webp" hidden>
    <h4><?= e(t('st.dynamic_fields')) ?></h4>
    <p class="small text-body-secondary mb-1"><?= e(t('st.fields_help')) ?></p>
    <div class="st-fields" id="stFields"></div>
    <h4><?= e(t('st.custom_fields')) ?></h4>
    <div id="stCustomFields"></div>
    <?php if (!$ro): ?><button class="btn btn-sm btn-outline-secondary w-100 mt-1" id="stAddField"><?= $ic('bi-plus') ?> <?= e(t('st.custom_field_add')) ?></button><?php endif; ?>
    <h4><?= e(t('st.layers')) ?></h4>
    <ul class="st-layers" id="stLayers"></ul>
  </aside>

  <main class="st-stage" id="stStage">
    <div class="st-canvas-wrap" id="stWrap">
      <div class="st-ruler h" id="stRulerH"></div><div class="st-ruler v" id="stRulerV"></div>
      <svg class="st-canvas" id="stCanvas" xmlns="http://www.w3.org/2000/svg"></svg>
    </div>
    <div class="card st-issues-pop" id="stIssues" hidden><div class="card-header py-1 d-flex justify-content-between align-items-center small"><b><?= e(t('st.preflight')) ?></b>
      <button class="btn-close btn-sm" id="stIssuesClose" aria-label="<?= e(t('st.close')) ?>"></button></div><div class="card-body py-2" id="stIssuesBody"></div></div>
  </main>

  <aside class="st-right st-props" id="stProps"></aside>
</div>
<script src="<?= e(asset('js/stationery-studio.js')) ?>"></script>
