<?php
/** Espace de travail Smart imposition. Variables : $p, $boot */
use App\Core\Lang;
use App\Services\ImpositionService;

$can = $boot['can'];
$cur = e($boot['settings']['currency']);
$locked = $boot['settings']['locked'];
$dis = $can['manage'] && !$locked ? '' : ' disabled';
$num = static fn (string $k, string $label, string $unit = 'mm', string $step = '0.5', string $col = 'col-6', string $extra = '') =>
    '<div class="' . $col . '"><label class="form-label small mb-1" for="s_' . $k . '">' . e($label) . '</label><div class="input-group input-group-sm"><input type="number" class="form-control" id="s_' . $k
    . '" data-setting="' . $k . '" step="' . $step . '"' . $extra . '><span class="input-group-text">' . $unit . '</span></div></div>';
$chk = static fn (string $k, string $label) => '<div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="s_' . $k . '" data-setting="' . $k . '"><label class="form-check-label small" for="s_' . $k . '">' . e($label) . '</label></div>';
?>
<div class="nest-app imp-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
  <script type="application/json" id="impBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRESERVE_ZERO_FRACTION) ?></script>

  <!-- Actions principales -->
  <div class="nest-toolbar">
    <div class="d-flex align-items-center gap-2 min-w-0 me-auto">
      <span class="nest-type-badge"><i class="bi <?= e(ImpositionService::MODES[$p['mode']][0]) ?>"></i> <?= e(mb_strtoupper(t('imp.mode.' . $p['mode']))) ?></span>
      <div class="min-w-0"><div class="fw-bold text-truncate lh-sm"><?= e($p['number']) ?> — <span id="impTitle"><?= e($p['name']) ?></span></div>
        <div class="d-flex gap-2 align-items-center"><span class="badge text-bg-<?= e(ImpositionService::STATUSES[$p['status']]) ?>" id="impStatus"><?= e(t('imp.status.' . $p['status'])) ?></span><span class="small" id="impSaveState"></span></div></div>
    </div>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('imposition')) ?>#new" title="<?= e(t('imp.new_project')) ?>"><i class="bi bi-plus-lg"></i><span class="d-none d-xxl-inline"> <?= e(t('imp.new_project')) ?></span></a>
    <?php if ($can['manage'] && !$locked): ?>
      <label class="btn btn-sm btn-outline-secondary mb-0" title="PDF, PNG, JPG, TIFF, SVG"><i class="bi bi-upload"></i><span class="d-none d-xl-inline"> <?= e(t('imp.upload')) ?></span>
        <input type="file" id="impFile" class="d-none" multiple accept=".pdf,.png,.jpg,.jpeg,.tif,.tiff,.svg,application/pdf,image/png,image/jpeg,image/tiff,image/svg+xml"></label>
    <?php endif; ?>
    <div class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('imp.history')) ?>">
      <button type="button" class="btn btn-outline-secondary" id="impUndo" data-act="undo" title="<?= e(t('imp.undo')) ?> (Ctrl+Z)"><i class="bi bi-arrow-counterclockwise"></i></button>
      <button type="button" class="btn btn-outline-secondary" id="impRedo" data-act="redo" title="<?= e(t('imp.redo')) ?> (Ctrl+Y)"><i class="bi bi-arrow-clockwise"></i></button>
    </div>
    <div class="btn-group btn-group-sm" role="group" aria-label="Zoom">
      <button type="button" class="btn btn-outline-secondary" data-act="zoom-out" title="<?= e(t('imp.zoom_out')) ?> (-)"><i class="bi bi-zoom-out"></i></button>
      <button type="button" class="btn btn-outline-secondary nest-zoom" data-act="fit" title="<?= e(t('imp.fit')) ?> (0)" id="impZoom">100 %</button>
      <button type="button" class="btn btn-outline-secondary" data-act="zoom-in" title="<?= e(t('imp.zoom_in')) ?> (+)"><i class="bi bi-zoom-in"></i></button>
    </div>
    <?php if ($can['manage'] && !$locked): ?>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="impManual" data-act="manual" aria-pressed="false" title="<?= e(t('imp.manual_help')) ?>"><i class="bi bi-arrows-move"></i><span class="d-none d-lg-inline"> <?= e(t('imp.manual')) ?></span></button>
      <div class="btn-group btn-group-sm">
        <button type="button" class="btn btn-accent fw-semibold" data-act="auto" id="impAuto"><i class="bi bi-magic"></i> <?= e(t('imp.auto')) ?></button>
        <button type="button" class="btn btn-accent dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= e(t('imp.more')) ?>"></button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><button class="dropdown-item" data-act="recalc"><i class="bi bi-arrow-repeat"></i> <?= e(t('imp.recalc')) ?></button></li>
          <li><button class="dropdown-item" data-act="reset"><i class="bi bi-eraser"></i> <?= e(t('imp.reset')) ?></button></li>
        </ul>
      </div>
      <button type="button" class="btn btn-sm btn-dark" data-act="save" id="impSave" title="Ctrl+S"><i class="bi bi-floppy"></i> <?= e(t('imp.save')) ?></button>
    <?php else: ?><button type="button" class="d-none" id="impSave"></button><?php endif; ?>
    <div class="btn-group btn-group-sm">
      <button type="button" class="btn btn-outline-secondary fw-semibold" data-act="export-pdf"<?= $can['manage'] ? '' : ' disabled' ?>><i class="bi bi-filetype-pdf"></i> PDF</button>
      <button type="button" class="btn btn-outline-secondary fw-semibold" data-act="export-svg"<?= $can['manage'] ? '' : ' disabled' ?>><i class="bi bi-filetype-svg"></i> SVG</button>
      <button type="button" class="btn btn-outline-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-label="<?= e(t('imp.export')) ?>"<?= $can['manage'] ? '' : ' disabled' ?>></button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><h6 class="dropdown-header"><?= e(t('imp.export_print')) ?></h6></li>
        <li><button class="dropdown-item" data-act="export-pdf"><i class="bi bi-filetype-pdf"></i> <?= e(t('imp.fmt.pdf')) ?></button></li>
        <li><button class="dropdown-item" data-act="export-png"><i class="bi bi-filetype-png"></i> <?= e(t('imp.fmt.png')) ?></button></li>
        <li><button class="dropdown-item" data-act="export-tiff"><i class="bi bi-file-earmark-image"></i> <?= e(t('imp.fmt.tiff')) ?></button></li>
        <li><button class="dropdown-item" data-act="export-svg"><i class="bi bi-filetype-svg"></i> <?= e(t('imp.fmt.svg')) ?></button></li>
        <li><hr class="dropdown-divider"></li><li><h6 class="dropdown-header"><?= e(t('imp.export_cut')) ?></h6></li>
        <li><button class="dropdown-item" data-act="export-pdf_cut"><i class="bi bi-scissors"></i> <?= e(t('imp.fmt.pdf_cut')) ?></button></li>
        <li><button class="dropdown-item" data-act="export-svg_cut"><i class="bi bi-scissors"></i> <?= e(t('imp.fmt.svg_cut')) ?></button></li>
      </ul>
    </div>
    <div class="dropdown">
      <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-label="<?= e(t('imp.more')) ?>"><i class="bi bi-three-dots-vertical"></i></button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><a class="dropdown-item" href="<?= e(url('imposition')) ?>"><i class="bi bi-folder2-open"></i> <?= e(t('imp.projects')) ?></a></li>
        <?php if ($can['settings']): ?><li><a class="dropdown-item" href="<?= e(url('imposition/papers')) ?>"><i class="bi bi-file-earmark-ruled"></i> <?= e(t('imp.papers')) ?></a></li><?php endif; ?>
        <li><hr class="dropdown-divider"></li>
        <?php foreach (Lang::LOCALES as $code => $label): ?>
          <li><form method="post" action="<?= e(url('imposition/locale')) ?>"><?= csrf_field() ?><input type="hidden" name="locale" value="<?= e($code) ?>"><input type="hidden" name="back" value="imposition/<?= (int) $p['id'] ?>">
            <button class="dropdown-item<?= Lang::locale() === $code ? ' active' : '' ?>" data-guard="1"><i class="bi bi-translate"></i> <?= e($label) ?></button></form></li>
        <?php endforeach; ?>
        <?php if ($can['manage']): ?>
          <li><hr class="dropdown-divider"></li>
          <li><form method="post" action="<?= e(url('imposition/' . $p['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="dropdown-item" data-guard="1"><i class="bi bi-files"></i> <?= e(t('imp.duplicate_project')) ?></button></form></li>
          <li><form method="post" action="<?= e(url('imposition/' . $p['id'] . '/delete')) ?>" data-confirm="<?= e(t('imp.confirm_delete')) ?>"><?= csrf_field() ?><button class="dropdown-item text-danger" data-guard="1"><i class="bi bi-trash"></i> <?= e(t('imp.delete_project')) ?></button></form></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>

  <div class="nest-body">
    <!-- Gauche : visuels -->
    <aside class="nest-left">
      <div class="nest-designs border-0">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <div class="fw-semibold"><?= e(t('imp.designs')) ?> <span class="badge text-bg-secondary" id="impItemCount">0</span></div>
          <?php if ($can['manage'] && !$locked): ?>
          <div class="d-flex gap-1">
            <label class="btn btn-sm btn-dark mb-0" title="PDF, PNG, JPG, TIFF, SVG"><i class="bi bi-upload"></i> <?= e(t('imp.add')) ?><input type="file" id="impFile2" class="d-none" multiple accept=".pdf,.png,.jpg,.jpeg,.tif,.tiff,.svg,application/pdf,image/png,image/jpeg,image/tiff,image/svg+xml"></label>
            <div class="dropdown"><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-label="<?= e(t('imp.more')) ?>"><i class="bi bi-plus-lg"></i></button>
              <ul class="dropdown-menu dropdown-menu-end">
                <li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#impSourcesModal"><i class="bi bi-cloud-download"></i> <?= e(t('imp.order_files')) ?></button></li>
                <li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#impPlaceholderModal"><i class="bi bi-bounding-box"></i> <?= e(t('imp.template_add')) ?></button></li>
              </ul></div>
          </div>
          <?php endif; ?>
        </div>
        <?php if ($boot['line']): $l = $boot['line']; ?>
          <div class="alert alert-light border small py-2 mb-2"><i class="bi bi-link-45deg"></i> <?= e(t('imp.order_line')) ?> : <strong><?= e(mb_strimwidth(strtok((string) $l['description'], "\n"), 0, 60, '…')) ?></strong>
            <?= $l['width'] !== null ? ' — ' . e(number_fr((float) $l['width'], 2)) . ' × ' . e(number_fr((float) $l['height'], 2)) . ' ' . e((string) $l['dimension_unit']) : '' ?> × <?= e(number_fr((float) $l['quantity'], 0)) ?></div>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-danger w-100 mb-2 d-none" id="impMissingBtn" data-act="recalc"></button>
        <div id="impItems" class="nest-items"></div>
        <div id="impItemProps" class="mt-3"></div>
      </div>
    </aside>

    <!-- Centre : feuille -->
    <main class="nest-stage imp-stage" id="impStage">
      <div class="imp-stagebar">
        <div class="imp-tabs" id="impTabs" role="tablist" aria-label="<?= e(t('imp.sheets')) ?>"></div>
        <div class="d-flex gap-1 align-items-center ms-auto flex-wrap">
          <div class="btn-group btn-group-sm d-none" role="group" id="impFaces" aria-label="<?= e(t('imp.duplex')) ?>">
            <button type="button" class="btn btn-outline-secondary active" data-face="front"><?= e(t('imp.front')) ?></button>
            <button type="button" class="btn btn-outline-secondary" data-face="back"><?= e(t('imp.back')) ?></button>
          </div>
          <div class="dropdown"><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="<?= e(t('imp.view')) ?>"><i class="bi bi-eye"></i></button>
            <div class="dropdown-menu dropdown-menu-end p-2 small" style="min-width: 220px">
              <?php foreach (['marks' => 'imp.view.marks', 'bleed' => 'imp.view.bleed', 'cut' => 'imp.view.cut', 'empty' => 'imp.view.empty', 'images' => 'imp.view.images', 'guides' => 'imp.view.guides'] as $v => $lk): ?>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="v_<?= $v ?>" data-view="<?= $v ?>" checked><label class="form-check-label" for="v_<?= $v ?>"><?= e(t($lk)) ?></label></div>
              <?php endforeach; ?>
            </div></div>
        </div>
      </div>
      <canvas id="impCanvas" tabindex="0" aria-label="<?= e(t('imp.canvas')) ?>"></canvas>
      <div class="nest-drop"><i class="bi bi-cloud-arrow-up"></i> <?= e(t('imp.drop')) ?></div>
      <div class="nest-warn alert alert-warning py-1 px-2 small d-none" id="impWarn"></div>
      <div class="nest-busy d-none" id="impBusy"><div class="spinner-border spinner-border-sm"></div> <span id="impBusyText"></span>
        <div class="progress mt-2 d-none" style="height:4px"><div class="progress-bar bg-accent" id="impBusyBar"></div></div></div>
      <div class="nest-toasts" id="impToasts" aria-live="polite"></div>
      <div class="imp-sel small" id="impSelInfo"></div>
    </main>

    <!-- Droite : feuille, imposition, repères, coûts, suivi -->
    <aside class="nest-left nest-right p-0">
      <div class="accordion accordion-flush" id="impAcc">
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#accSheet"><?= e(t('imp.sheet')) ?></button></h2>
          <div id="accSheet" class="accordion-collapse collapse show"><div class="accordion-body row g-2">
            <div class="col-12"><label class="form-label small mb-1" for="impPaper"><?= e(t('imp.paper')) ?></label>
              <select class="form-select form-select-sm" id="impPaper"<?= $dis ?>><option value=""><?= e(t('imp.paper_none')) ?></option>
                <?php foreach ($boot['papers'] as $pa): ?><option value="<?= (int) $pa['id'] ?>"<?= (int) $pa['id'] === (int) $p['paper_id'] ? ' selected' : '' ?>><?= e($pa['name']) ?><?= $pa['grammage'] ? ' — ' . (int) $pa['grammage'] . ' g' : '' ?></option><?php endforeach; ?>
              </select></div>
            <div class="col-12 d-flex flex-wrap gap-1" id="impPresets">
              <?php foreach (ImpositionService::STANDARD_SHEETS as $nm => [$w, $h]): ?><button type="button" class="btn btn-sm btn-outline-secondary py-0" data-preset="<?= $w ?>x<?= $h ?>"<?= $dis ?>><?= e($nm) ?></button><?php endforeach; ?>
              <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-act="swap-sheet" title="<?= e(t('imp.swap')) ?>"<?= $dis ?>><i class="bi bi-phone-landscape"></i></button>
            </div>
            <?= $num('sheet_w_mm', t('imp.sheet_w'), 'mm', '0.5') ?><?= $num('sheet_h_mm', t('imp.sheet_h'), 'mm', '0.5') ?>
            <?= $num('margin_top_mm', t('imp.margin_top')) ?><?= $num('margin_bottom_mm', t('imp.margin_bottom')) ?>
            <?= $num('margin_left_mm', t('imp.margin_left')) ?><?= $num('margin_right_mm', t('imp.margin_right')) ?>
            <?= $num('gutter_mm', t('imp.gutter'), 'mm', '0.5') ?><?= $num('bleed_mm', t('imp.bleed_default'), 'mm', '0.5') ?>
            <div class="col-12 small text-body-secondary" id="impPrintable"></div>
          </div></div>
        </div>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#accImp"><?= e(t('imp.imposition')) ?></button></h2>
          <div id="accImp" class="accordion-collapse collapse show"><div class="accordion-body">
            <label class="form-label small mb-1" for="s_mode"><?= e(t('imp.mode')) ?></label>
            <select class="form-select form-select-sm mb-2" id="s_mode" data-setting="mode">
              <?php foreach (ImpositionService::MODES as $m => $cfg): ?><option value="<?= e($m) ?>"><?= e(t('imp.mode.' . $m)) ?></option><?php endforeach; ?>
            </select>
            <label class="form-label small mb-1" for="s_strategy"><?= e(t('imp.strategy')) ?></label>
            <select class="form-select form-select-sm mb-2" id="s_strategy" data-setting="strategy">
              <?php foreach (['fast', 'balanced', 'max'] as $s): ?><option value="<?= $s ?>"><?= e(t('imp.strategy.' . $s)) ?></option><?php endforeach; ?>
            </select>
            <?= $chk('allow_rotation', t('imp.rotation')) ?>
            <?= $chk('exact_quantities', t('imp.exact')) ?>
            <div class="form-text"><?= e(t('imp.strategy_help')) ?></div>
          </div></div>
        </div>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#accDuplex"><?= e(t('imp.duplex')) ?></button></h2>
          <div id="accDuplex" class="accordion-collapse collapse"><div class="accordion-body row g-2">
            <div class="col-12"><?= $chk('duplex', t('imp.duplex_on')) ?></div>
            <div class="col-12"><label class="form-label small mb-1" for="s_flip"><?= e(t('imp.flip')) ?></label>
              <select class="form-select form-select-sm" id="s_flip" data-setting="flip">
                <?php foreach (['long', 'short', 'none'] as $f): ?><option value="<?= $f ?>"><?= e(t('imp.flip.' . $f)) ?></option><?php endforeach; ?>
              </select></div>
            <?= $num('back_offset_x_mm', t('imp.back_dx'), 'mm', '0.05') ?><?= $num('back_offset_y_mm', t('imp.back_dy'), 'mm', '0.05') ?>
            <div class="col-12 small" id="impDuplexCheck"></div>
          </div></div>
        </div>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#accMarks"><?= e(t('imp.marks')) ?></button></h2>
          <div id="accMarks" class="accordion-collapse collapse"><div class="accordion-body row g-2">
            <div class="col-12">
              <?= $chk('mark_crop', t('imp.mark.crop')) ?><?= $chk('mark_bleed', t('imp.mark.bleed')) ?><?= $chk('mark_registration', t('imp.mark.registration')) ?>
              <?= $chk('mark_colorbar', t('imp.mark.colorbar')) ?><?= $chk('mark_slug', t('imp.mark.slug')) ?><?= $chk('mark_cut_guides', t('imp.mark.guides')) ?>
            </div>
            <?= $num('crop_offset_mm', t('imp.crop_offset'), 'mm', '0.5') ?><?= $num('crop_length_mm', t('imp.crop_length'), 'mm', '0.5') ?>
            <div class="col-12"><label class="form-label small mb-1" for="s_regpos"><?= e(t('imp.reg_position')) ?></label>
              <select class="form-select form-select-sm" id="s_regpos" data-setting="registration_position"><option value="sides"><?= e(t('imp.reg.sides')) ?></option><option value="corners"><?= e(t('imp.reg.corners')) ?></option></select></div>
            <div class="col-12 small text-warning-emphasis" id="impMarkWarn"></div>
          </div></div>
        </div>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#accCut"><?= e(t('imp.cutting')) ?></button></h2>
          <div id="accCut" class="accordion-collapse collapse"><div class="accordion-body row g-2">
            <div class="col-12"><label class="form-label small mb-1" for="s_cut"><?= e(t('imp.cut_mode')) ?></label><select class="form-select form-select-sm" id="s_cut" data-setting="cut_mode">
              <?php foreach (['none', 'kiss', 'die', 'kiss_die'] as $c): ?><option value="<?= $c ?>"><?= e(t('imp.cut.' . $c)) ?></option><?php endforeach; ?></select></div>
            <?= $num('cut_offset_mm', t('imp.cut_offset'), 'mm', '0.1') ?>
            <div class="col-12 form-text"><?= e(t('imp.cut_help', ['kiss' => $boot['settings']['spotKiss'], 'die' => $boot['settings']['spotDie']])) ?></div>
          </div></div>
        </div>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#accCost"><?= e(t('imp.costs')) ?></button></h2>
          <div id="accCost" class="accordion-collapse collapse"><div class="accordion-body row g-2">
            <?= $num('paper_cost_per_sheet', t('imp.cost.paper'), $cur, '0.01') ?><?= $num('print_cost_per_side', t('imp.cost.print'), $cur, '0.01') ?>
            <?= $num('ink_cost_per_side', t('imp.cost.ink'), $cur, '0.01') ?><?= $num('finishing_cost_per_item', t('imp.cost.finishing'), $cur, '0.01') ?>
            <?= $num('setup_cost', t('imp.cost.setup'), $cur, '0.01') ?><?= $num('labor_cost', t('imp.cost.labor'), $cur, '0.01') ?>
            <?= $num('waste_percent', t('imp.cost.waste'), '%', '0.5') ?><?= $num('margin_percent', t('imp.cost.margin'), '%', '0.5') ?>
            <div class="col-12"><label class="form-label small mb-1" for="s_price"><?= e(t('imp.price_forced')) ?></label><div class="input-group input-group-sm"><input type="text" inputmode="decimal" class="form-control" id="s_price" data-setting="sale_price" placeholder="<?= e(t('imp.auto_short')) ?>"><span class="input-group-text"><?= $cur ?></span></div></div>
            <div class="col-12"><table class="table table-sm small mb-0 imp-cost-table" id="impCostTable"></table></div>
            <div class="col-12 small text-warning-emphasis d-none" id="impCostWarn"><i class="bi bi-exclamation-triangle"></i> <?= e(t('imp.cost_zero')) ?>
              <?php if ($can['settings']): ?><a href="<?= e(url('imposition/papers')) ?>"><?= e(t('imp.papers')) ?></a><?php endif; ?></div>
          </div></div>
        </div>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#accFlow"><?= e(t('imp.workflow')) ?></button></h2>
          <div id="accFlow" class="accordion-collapse collapse show"><div class="accordion-body">
            <label class="form-label small mb-1" for="s_name"><?= e(t('imp.name')) ?></label><input class="form-control form-control-sm mb-2" id="s_name" data-setting="name" type="text" maxlength="190">
            <label class="form-label small mb-1"><?= e(t('imp.customer')) ?></label>
            <div class="d-flex gap-1 mb-2"><div class="hoc-lookup flex-grow-1" data-lookup="<?= e(url('customers/lookup')) ?>" id="impCustomerBox">
              <input class="form-control form-control-sm" data-lookup-input placeholder="<?= e(t('imp.customer_search')) ?>" autocomplete="off" value="<?= e($boot['customer']['name'] ?? '') ?>"<?= $dis ?> aria-label="<?= e(t('imp.customer')) ?>">
              <input type="hidden" data-lookup-value value="<?= (int) ($boot['customer']['id'] ?? 0) ?>"></div>
              <?php if ($can['manage'] && !$locked): ?><button type="button" class="btn btn-sm btn-outline-secondary" id="impCustomerClear" title="<?= e(t('imp.remove')) ?>"><i class="bi bi-x"></i></button><?php endif; ?></div>
            <?php if ($boot['productionOrder'] || $boot['sale']): ?>
              <div class="small mb-2">
                <?php if ($boot['productionOrder']): ?><a href="<?= e(url('production/' . $boot['productionOrder']['id'])) ?>"><i class="bi bi-gear-wide-connected"></i> <?= e($boot['productionOrder']['number']) ?></a> <?php endif; ?>
                <?php if ($boot['sale']): ?><a href="<?= e(url('sales/' . $boot['sale']['id'])) ?>"><i class="bi bi-receipt"></i> <?= e($boot['sale']['number']) ?></a><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($p['approved_at']): ?><div class="small text-success mb-2"><i class="bi bi-patch-check"></i> <?= e(t('imp.approved_by', ['user' => $boot['approvedBy'] ?? '—', 'date' => format_date($p['approved_at'], true)])) ?></div><?php endif; ?>
            <?php if ($p['consumed_sheets'] !== null): ?><div class="small text-body-secondary mb-2"><i class="bi bi-box-seam"></i> <?= e(t('imp.consumed', ['n' => (int) $p['consumed_sheets']])) ?></div><?php endif; ?>
            <form method="post" action="<?= e(url('imposition/' . $p['id'] . '/status')) ?>" id="impFlowForm" class="vstack gap-2"><?= csrf_field() ?>
              <input type="hidden" name="action" id="impFlowAction">
              <input class="form-control form-control-sm" name="note" id="impFlowNote" maxlength="200" placeholder="<?= e(t('imp.note')) ?>">
              <div class="d-flex flex-wrap gap-1" id="impFlowButtons"></div>
            </form>
            <?php if ($boot['exports']): ?>
              <div class="small fw-semibold mt-3 mb-1"><?= e(t('imp.export_history')) ?></div>
              <ul class="list-unstyled small mb-0">
                <?php foreach ($boot['exports'] as $x): ?><li class="d-flex justify-content-between gap-2"><span><?= e(strtoupper(str_replace('_', ' ', $x['format']))) ?><?= $x['production_file_id'] ? ' <i class="bi bi-paperclip" title="' . e(t('imp.attached')) . '"></i>' : '' ?> · <?= (int) $x['pages'] ?> p.</span><span class="text-body-secondary"><?= e(format_date($x['created_at'], true)) ?></span></li><?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div></div>
        </div>
      </div>
    </aside>
  </div>

  <!-- Statistiques -->
  <div class="nest-stats imp-stats">
    <div class="nest-stat is-key"><span><?= e(t('imp.st.sheets')) ?></span><strong id="stSheets">0</strong><small id="stSheetsSub"></small></div>
    <div class="nest-stat"><span><?= e(t('imp.st.layouts')) ?></span><strong id="stLayouts">0</strong><small id="stPerSheet"></small></div>
    <div class="nest-stat" id="stCopiesBox"><span><?= e(t('imp.st.copies')) ?></span><strong id="stCopies">0</strong><small id="stCopiesSub"></small></div>
    <div class="nest-stat"><span><?= e(t('imp.st.utilization')) ?></span><strong id="stUtil">—</strong><div class="progress mt-1" style="height:4px"><div class="progress-bar" id="stUtilBar"></div></div></div>
    <div class="nest-stat"><span><?= e(t('imp.st.waste')) ?></span><strong id="stWaste">—</strong><small id="stUnused"></small></div>
    <div class="nest-stat"><span><?= e(t('imp.st.used')) ?></span><strong id="stUsed">—</strong><small id="stPaper"></small></div>
    <div class="nest-stat"><span><?= e(t('imp.st.cost')) ?></span><strong id="stCost">—</strong><small id="stPerItem"></small></div>
    <div class="nest-stat is-key"><span><?= e(t('imp.st.price')) ?></span><strong id="stPrice">—</strong><small id="stMargin"></small></div>
    <div class="nest-stat"><span><?= e(t('imp.st.profit')) ?></span><strong id="stProfit">—</strong><small id="stSides"></small></div>
  </div>
</div>

<!-- Export -->
<div class="modal fade" id="impExportModal" tabindex="-1" aria-hidden="true" dir="<?= e(Lang::dir()) ?>"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-box-arrow-up"></i> <?= e(t('imp.export')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('imp.close')) ?>"></button></div>
  <div class="modal-body row g-3">
    <div class="col-md-6"><label class="form-label" for="exFormat"><?= e(t('imp.format')) ?></label><select class="form-select" id="exFormat">
      <?php foreach (['pdf', 'png', 'tiff', 'svg', 'pdf_cut', 'svg_cut'] as $f): ?><option value="<?= $f ?>"><?= e(t('imp.fmt.' . $f)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label" for="exSheets"><?= e(t('imp.sheets')) ?></label><select class="form-select" id="exSheets"><option value="all"><?= e(t('imp.all_sheets')) ?></option><option value="current"><?= e(t('imp.current_sheet')) ?></option></select></div>
    <div class="col-md-6"><label class="form-label" for="exSide"><?= e(t('imp.side')) ?></label><select class="form-select" id="exSide"><option value="both"><?= e(t('imp.side.both')) ?></option><option value="front"><?= e(t('imp.front')) ?></option><option value="back"><?= e(t('imp.back')) ?></option></select></div>
    <div class="col-md-6" id="exDpiRow"><label class="form-label" for="exDpi"><?= e(t('imp.dpi')) ?></label><div class="input-group"><input type="number" class="form-control" id="exDpi" min="72" max="1200" step="1" list="impDpis"><span class="input-group-text">dpi</span></div>
      <datalist id="impDpis"><option value="150"><option value="300"><option value="400"><option value="600"></datalist></div>
    <div class="col-12">
      <div class="form-check"><input class="form-check-input" type="checkbox" id="exMarks" checked><label class="form-check-label" for="exMarks"><?= e(t('imp.export_marks')) ?></label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="exSelection"><label class="form-check-label" for="exSelection"><?= e(t('imp.export_selection')) ?></label></div>
      <?php if ($boot['productionOrder']): ?><div class="form-check"><input class="form-check-input" type="checkbox" id="exAttach"><label class="form-check-label" for="exAttach"><?= e(t('imp.export_attach', ['number' => $boot['productionOrder']['number']])) ?></label></div><?php endif; ?>
    </div>
    <div class="col-12"><div class="alert alert-light border small mb-0" id="exInfo"></div></div>
    <div class="col-12 form-text"><?= e(t('imp.export_help')) ?></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= e(t('imp.cancel')) ?></button><button type="button" class="btn btn-dark" id="exGo"><i class="bi bi-download"></i> <?= e(t('imp.export')) ?></button></div>
</div></div></div>

<!-- Fichiers de la commande -->
<div class="modal fade" id="impSourcesModal" tabindex="-1" aria-hidden="true" dir="<?= e(Lang::dir()) ?>"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><?= e(t('imp.order_files')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('imp.close')) ?>"></button></div>
  <div class="modal-body"><p class="small text-body-secondary"><?= e(t('imp.order_files_help')) ?></p><div class="list-group" id="impSourcesList"></div></div>
  <div class="modal-footer"><button type="button" class="btn btn-dark" id="impSourcesImport"><i class="bi bi-download"></i> <?= e(t('imp.import_selection')) ?></button></div>
</div></div></div>

<!-- Gabarit -->
<div class="modal fade" id="impPlaceholderModal" tabindex="-1" aria-hidden="true" dir="<?= e(Lang::dir()) ?>"><div class="modal-dialog modal-sm"><form class="modal-content" id="impPlaceholderForm">
  <div class="modal-header"><h5 class="modal-title"><?= e(t('imp.template_add')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('imp.close')) ?>"></button></div>
  <div class="modal-body row g-2">
    <div class="col-12"><label class="form-label small" for="phName"><?= e(t('imp.name')) ?></label><input class="form-control" id="phName" name="name" maxlength="190"></div>
    <div class="col-6"><label class="form-label small" for="phW"><?= e(t('imp.width')) ?> (mm)</label><input class="form-control" id="phW" name="width_mm" type="number" step="0.5" min="1" max="3200" required value="<?= e((string) ImpositionService::MODES[$p['mode']][2][0]) ?>"></div>
    <div class="col-6"><label class="form-label small" for="phH"><?= e(t('imp.height')) ?> (mm)</label><input class="form-control" id="phH" name="height_mm" type="number" step="0.5" min="1" max="3200" required value="<?= e((string) ImpositionService::MODES[$p['mode']][2][1]) ?>"></div>
    <div class="col-6"><label class="form-label small" for="phQ"><?= e(t('imp.quantity')) ?></label><input class="form-control" id="phQ" name="quantity" type="number" min="1" max="1000000" value="100" required></div>
    <div class="col-6"><label class="form-label small" for="phB"><?= e(t('imp.bleed')) ?> (mm)</label><input class="form-control" id="phB" name="bleed_mm" type="number" min="0" max="20" step="0.5" value="<?= e((string) (float) $p['bleed_mm']) ?>"></div>
  </div>
  <div class="modal-footer"><button class="btn btn-dark"><?= e(t('imp.add')) ?></button></div>
</form></div></div>
