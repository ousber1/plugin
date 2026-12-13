<?php
/**
 * Éditeur de design (Fabric.js) : calques modifiables, dimensions physiques, fond perdu et zone de sécurité,
 * contrôle d'impression, exports PDF / PNG / TIFF / SVG à la taille réelle, versions et validation client.
 * Variables : $p, $boot
 */
use App\Core\Lang;
use App\Services\Ai\AiDesign;

$gen = can('ai.generate');
$locked = (bool) $p['locked_at'];
$ro = !$gen || $locked;
$fonts = ['Montserrat', 'Poppins', 'Roboto', 'Open Sans', 'Lato', 'Oswald', 'Raleway', 'Playfair Display', 'Merriweather', 'Bebas Neue', 'Great Vibes', 'Dancing Script', 'Lobster', 'Cinzel',
    'Cairo', 'Tajawal', 'Amiri', 'Noto Kufi Arabic', 'Noto Naskh Arabic', 'Reem Kufi', 'El Messiri', 'Changa', 'Lalezar', 'Aref Ruqaa'];
$boot['fonts'] = $fonts;
$boot['readonly'] = $ro;
?>
<div class="nest-app ai-editor" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<script type="application/json" id="aiBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php $single = ['Bebas Neue', 'Great Vibes', 'Lobster', 'Lalezar']; ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?<?= e(implode('&', array_map(static fn ($f) => 'family=' . str_replace(' ', '+', $f) . (in_array($f, $single, true) ? '' : ':wght@400;700'), $fonts))) ?>&display=swap">
<div class="nest-toolbar">
  <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('ai/projects/' . $p['id'])) ?>" title="<?= e(t('ai.back_project')) ?>" aria-label="<?= e(t('ai.back_project')) ?>"><i class="bi bi-arrow-left"></i></a>
  <span class="nest-type-badge"><i class="bi bi-vector-pen"></i> <?= e($p['number']) ?></span>
  <span class="fw-semibold text-truncate" style="max-width: 22ch" title="<?= e($p['title']) ?>"><?= e($p['title']) ?></span>
  <span class="small text-body-secondary" id="edDims"></span>
  <?php if ($locked): ?><span class="badge text-bg-success"><i class="bi bi-lock-fill"></i> <?= e(t('ai.locked')) ?></span><?php endif; ?>
  <span class="vr mx-1"></span>
  <button class="btn btn-sm btn-outline-secondary" id="edUndo" title="<?= e(t('ai.ed.undo')) ?> (Ctrl+Z)" aria-label="<?= e(t('ai.ed.undo')) ?>" disabled><i class="bi bi-arrow-counterclockwise"></i></button>
  <button class="btn btn-sm btn-outline-secondary" id="edRedo" title="<?= e(t('ai.ed.redo')) ?> (Ctrl+Y)" aria-label="<?= e(t('ai.ed.redo')) ?>" disabled><i class="bi bi-arrow-clockwise"></i></button>
  <span class="vr mx-1"></span>
  <button class="btn btn-sm btn-outline-secondary" id="edZoomOut" aria-label="<?= e(t('ai.ed.zoom_out')) ?>"><i class="bi bi-zoom-out"></i></button>
  <button class="btn btn-sm btn-outline-secondary nest-zoom" id="edZoomFit" title="<?= e(t('ai.ed.fit')) ?>">100 %</button>
  <button class="btn btn-sm btn-outline-secondary" id="edZoomIn" aria-label="<?= e(t('ai.ed.zoom_in')) ?>"><i class="bi bi-zoom-in"></i></button>
  <div class="form-check form-switch m-0 ms-1"><input class="form-check-input" type="checkbox" id="edGuides" checked><label class="form-check-label small" for="edGuides"><?= e(t('ai.ed.guides')) ?></label></div>
  <span class="ms-auto d-flex flex-wrap gap-1 align-items-center">
    <span class="badge" id="edPreflightBadge" role="status"></span>
    <span class="small text-body-secondary" id="edSaveState"></span>
    <?php if (!$ro): ?><button class="btn btn-sm btn-outline-dark" id="edSave"><i class="bi bi-save"></i> <?= e(t('ai.save')) ?></button><?php endif; ?>
    <button class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#edExportModal"><i class="bi bi-download"></i> <?= e(t('ai.ed.export')) ?></button>
    <div class="dropdown"><button class="btn btn-sm btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-three-dots"></i></button>
      <ul class="dropdown-menu dropdown-menu-end">
        <?php if ($gen && !$locked): ?><li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#edVersionModal"><i class="bi bi-layers"></i> <?= e(t('ai.ed.new_version')) ?></button></li><?php endif; ?>
        <?php if ($gen): ?><li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#edTemplateModal"><i class="bi bi-collection"></i> <?= e(t('ai.ed.save_template')) ?></button></li>
        <li><form method="post" action="<?= e(url('ai/projects/' . $p['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="dropdown-item"><i class="bi bi-copy"></i> <?= e(t('ai.ed.duplicate_project')) ?></button></form></li><?php endif; ?>
        <?php if (can('ai.approve')): ?><li><button class="dropdown-item" id="edToProduction"><i class="bi bi-printer"></i> <?= e(t('ai.ed.to_production')) ?></button></li><?php endif; ?>
        <li><a class="dropdown-item" href="<?= e(url('ai/projects/' . $p['id'])) ?>#versions"><i class="bi bi-person-check"></i> <?= e(t('ai.menu.approvals')) ?></a></li>
      </ul></div>
  </span>
</div>

<div class="nest-body ai-ed-body">
  <!-- Gauche : éléments et calques -->
  <aside class="nest-left p-2">
    <ul class="nav nav-pills nav-fill small mb-2" role="tablist">
      <li class="nav-item" role="presentation"><button class="nav-link active py-1" data-bs-toggle="pill" data-bs-target="#edTabAdd" type="button" role="tab"><?= e(t('ai.ed.elements')) ?></button></li>
      <li class="nav-item" role="presentation"><button class="nav-link py-1" data-bs-toggle="pill" data-bs-target="#edTabLayers" type="button" role="tab"><?= e(t('ai.ed.layers')) ?></button></li>
    </ul>
    <div class="tab-content">
      <div class="tab-pane show active" id="edTabAdd" role="tabpanel">
        <div class="small fw-semibold mb-1"><?= e(t('ai.ed.text')) ?></div>
        <div class="vstack gap-1 mb-3">
          <button class="btn btn-sm btn-outline-dark text-start" data-add="heading"<?= $ro ? ' disabled' : '' ?>><i class="bi bi-type-h1"></i> <?= e(t('ai.ed.add_heading')) ?></button>
          <button class="btn btn-sm btn-outline-dark text-start" data-add="body"<?= $ro ? ' disabled' : '' ?>><i class="bi bi-text-paragraph"></i> <?= e(t('ai.ed.add_body')) ?></button>
          <button class="btn btn-sm btn-outline-dark text-start" data-add="arabic"<?= $ro ? ' disabled' : '' ?>><i class="bi bi-translate"></i> <?= e(t('ai.ed.add_arabic')) ?></button>
        </div>
        <div class="small fw-semibold mb-1"><?= e(t('ai.ed.shapes')) ?></div>
        <div class="d-flex flex-wrap gap-1 mb-3">
          <?php foreach (['rect' => 'bi-square', 'roundrect' => 'bi-app', 'circle' => 'bi-circle', 'triangle' => 'bi-triangle', 'line' => 'bi-slash-lg', 'star' => 'bi-star'] as $k => $ic): ?>
            <button class="btn btn-sm btn-outline-dark" data-add="<?= e($k) ?>" title="<?= e(t('ai.ed.shape_' . $k)) ?>" aria-label="<?= e(t('ai.ed.shape_' . $k)) ?>"<?= $ro ? ' disabled' : '' ?>><i class="bi <?= e($ic) ?>"></i></button>
          <?php endforeach; ?>
        </div>
        <div class="small fw-semibold mb-1"><?= e(t('ai.ed.images')) ?></div>
        <?php if (!$ro): ?><input class="form-control form-control-sm mb-2" type="file" id="edUpload" accept="image/png,image/jpeg,image/webp,image/svg+xml" aria-label="<?= e(t('ai.upload')) ?>"><?php endif; ?>
        <div class="ai-mini-grid" id="edAssets"></div>
        <div class="small text-body-secondary mt-2"><?= e(t('ai.ed.assets_help')) ?></div>
        <?php if ($gen): ?><a class="btn btn-sm btn-outline-secondary w-100 mt-2" href="<?= e(url('ai/generator', ['project' => $p['id']])) ?>"><i class="bi bi-magic"></i> <?= e(t('ai.ed.generate_more')) ?></a><?php endif; ?>
      </div>
      <div class="tab-pane" id="edTabLayers" role="tabpanel"><div class="vstack gap-1" id="edLayers"></div></div>
    </div>
  </aside>

  <!-- Centre : plan de travail -->
  <main class="ai-ed-stage" id="edStage"><canvas id="edCanvas"></canvas></main>

  <!-- Droite : propriétés -->
  <aside class="nest-right">
    <div id="edProps"></div>
    <hr>
    <div class="d-flex justify-content-between align-items-center"><h2 class="h6 fw-bold mb-0"><i class="bi bi-clipboard-check"></i> <?= e(t('ai.ed.preflight')) ?></h2><button class="btn btn-sm btn-link p-0" id="edPreflightRun"><?= e(t('ai.ed.check')) ?></button></div>
    <ul class="list-unstyled small mt-2 mb-0" id="edPreflight"></ul>
  </aside>
</div>
</div>

<!-- Export -->
<div class="modal fade" id="edExportModal" tabindex="-1" aria-hidden="true" dir="<?= e(Lang::dir()) ?>"><div class="modal-dialog"><form class="modal-content" id="edExportForm">
  <div class="modal-header"><h5 class="modal-title"><?= e(t('ai.ed.export')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('ai.close')) ?>"></button></div>
  <div class="modal-body row g-2">
    <div class="col-6"><label class="form-label small" for="exFmt"><?= e(t('ai.ed.format')) ?></label><select class="form-select" id="exFmt">
      <option value="pdf">PDF (<?= e(t('ai.ed.print_ready')) ?>)</option><option value="png">PNG</option><option value="tiff">TIFF</option><option value="jpg">JPG</option><option value="svg">SVG</option></select></div>
    <div class="col-6"><label class="form-label small" for="exDpi"><?= e(t('ai.ed.resolution')) ?></label><select class="form-select" id="exDpi"><option>72</option><option>150</option><option>200</option><option selected>300</option><option>400</option><option>600</option></select></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="exBleed" checked><label class="form-check-label small" for="exBleed"><?= e(t('ai.ed.with_bleed')) ?></label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="exMarks"><label class="form-check-label small" for="exMarks"><?= e(t('ai.ed.crop_marks')) ?></label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="exTransparent"><label class="form-check-label small" for="exTransparent"><?= e(t('ai.ed.transparent')) ?></label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="exSelection"><label class="form-check-label small" for="exSelection"><?= e(t('ai.ed.selection_only')) ?></label></div></div>
    <div class="col-12 small text-body-secondary" id="exInfo"></div>
    <div class="col-12"><div class="progress d-none" id="exProgress" role="progressbar" aria-label="<?= e(t('ai.ed.export')) ?>" style="height:6px"><div class="progress-bar bg-dark" style="width:0"></div></div></div>
    <div class="col-12 form-text"><?= e(t('ai.ed.export_help')) ?></div>
  </div>
  <div class="modal-footer"><button class="btn btn-dark" id="exGo"><i class="bi bi-download"></i> <?= e(t('ai.download')) ?></button></div>
</form></div></div>

<!-- Version -->
<div class="modal fade" id="edVersionModal" tabindex="-1" aria-hidden="true" dir="<?= e(Lang::dir()) ?>"><div class="modal-dialog"><form class="modal-content" id="edVersionForm">
  <div class="modal-header"><h5 class="modal-title"><?= e(t('ai.ed.new_version')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('ai.close')) ?>"></button></div>
  <div class="modal-body"><p class="small"><?= e(t('ai.ed.version_help')) ?></p>
    <label class="form-label small" for="vNote"><?= e(t('ai.ed.version_note')) ?></label><textarea class="form-control" id="vNote" rows="2" maxlength="1000"></textarea></div>
  <div class="modal-footer"><button class="btn btn-dark"><i class="bi bi-layers"></i> <?= e(t('ai.ed.create_version')) ?></button></div>
</form></div></div>

<!-- Modèle -->
<div class="modal fade" id="edTemplateModal" tabindex="-1" aria-hidden="true" dir="<?= e(Lang::dir()) ?>"><div class="modal-dialog"><form class="modal-content" id="edTemplateForm">
  <div class="modal-header"><h5 class="modal-title"><?= e(t('ai.ed.save_template')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('ai.close')) ?>"></button></div>
  <div class="modal-body row g-2">
    <div class="col-12"><label class="form-label small" for="tName"><?= e(t('ai.name')) ?></label><input class="form-control" id="tName" name="name" maxlength="160" value="<?= e($p['title']) ?>" required></div>
    <div class="col-6"><label class="form-label small" for="tCat"><?= e(t('ai.category')) ?></label><select class="form-select" id="tCat" name="category"><?php foreach (AiDesign::CATEGORIES as $c): ?><option value="<?= e($c) ?>"<?= $p['category'] === $c ? ' selected' : '' ?>><?= e(t('ai.cat.' . $c)) ?></option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label small" for="tTags"><?= e(t('ai.tpl.tags')) ?></label><input class="form-control" id="tTags" name="tags" maxlength="255"></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="tCompany" name="is_company" value="1"><label class="form-check-label small" for="tCompany"><?= e(t('ai.tpl.company')) ?></label></div></div>
  </div>
  <div class="modal-footer"><button class="btn btn-dark"><i class="bi bi-collection"></i> <?= e(t('ai.save')) ?></button></div>
</form></div></div>
