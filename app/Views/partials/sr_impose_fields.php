<?php
/**
 * Champs d'imposition et de finition (page Imposition et générateur de lots).
 * @var array $papers @var ?array $tpl @var bool $withExport
 */
$st = $tpl['settings'] ?? [];
$def = (int) setting('serial_default_paper_id', 0);
?>
<div class="vstack gap-2 small">
  <div class="btn-group btn-group-sm w-100" role="group">
    <input type="radio" class="btn-check" name="paper_kind" value="sheet" id="pkS" checked><label class="btn btn-outline-secondary" for="pkS"><i class="bi bi-file-earmark"></i> <?= e(t('sr.sheet')) ?></label>
    <input type="radio" class="btn-check" name="paper_kind" value="roll" id="pkR"><label class="btn btn-outline-secondary" for="pkR"><i class="bi bi-receipt-cutoff"></i> <?= e(t('sr.roll')) ?></label>
  </div>
  <div data-pk="sheet"><label class="form-label mb-0"><?= e(t('sr.paper')) ?></label><select class="form-select form-select-sm" name="paper_id">
    <?php foreach ($papers as $p): ?><option value="<?= $p['id'] ?>"<?= ($def ? $def === $p['id'] : $p['default']) ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
    <option value="0"><?= e(t('sr.custom_sheet')) ?></option></select></div>
  <div class="row g-1" data-custom>
    <div class="col-6"><label class="form-label mb-0"><?= e(t('sr.width')) ?> (mm)</label><input class="form-control form-control-sm" type="number" step="0.5" min="20" max="3200" name="paper_w" value="320"></div>
    <div class="col-6"><label class="form-label mb-0" data-l-sheet><?= e(t('sr.height')) ?> (mm)</label><label class="form-label mb-0" data-l-roll hidden><?= e(t('sr.page_length')) ?> (mm)</label><input class="form-control form-control-sm" type="number" step="0.5" min="20" max="5000" name="paper_h" value="450"></div>
  </div>
  <div class="row g-1">
    <?php foreach (['margin_top' => 'mt', 'margin_right' => 'mr', 'margin_bottom' => 'mb', 'margin_left' => 'ml'] as $k => $s): ?>
      <div class="col-3"><label class="form-label mb-0" title="<?= e(t('sr.' . $k)) ?>"><?= e(t('sr.m_' . $s)) ?></label><input class="form-control form-control-sm" type="number" step="0.5" min="0" max="100" name="<?= $k ?>" value="8"></div>
    <?php endforeach; ?>
  </div>
  <div class="row g-1">
    <div class="col-4"><label class="form-label mb-0"><?= e(t('sr.gutter_x')) ?></label><input class="form-control form-control-sm" type="number" step="0.5" min="0" max="100" name="gutter_x" value="4"></div>
    <div class="col-4"><label class="form-label mb-0"><?= e(t('sr.gutter_y')) ?></label><input class="form-control form-control-sm" type="number" step="0.5" min="0" max="100" name="gutter_y" value="4"></div>
    <div class="col-4"><label class="form-label mb-0"><?= e(t('sr.rotation')) ?></label><select class="form-select form-select-sm" name="rotation"><option value="auto"><?= e(t('sr.rot.auto')) ?></option><option value="none"><?= e(t('sr.rot.none')) ?></option><option value="force"><?= e(t('sr.rot.force')) ?></option></select></div>
  </div>
  <div class="row g-1">
    <div class="col-3"><label class="form-label mb-0"><?= e(t('sr.rows')) ?></label><input class="form-control form-control-sm" type="number" min="0" max="200" name="rows" value="0" title="<?= e(t('sr.auto_zero')) ?>"></div>
    <div class="col-3"><label class="form-label mb-0"><?= e(t('sr.cols')) ?></label><input class="form-control form-control-sm" type="number" min="0" max="200" name="cols" value="0" title="<?= e(t('sr.auto_zero')) ?>"></div>
    <div class="col-6"><label class="form-label mb-0"><?= e(t('sr.order')) ?></label><select class="form-select form-select-sm" name="order"><option value="rows"><?= e(t('sr.ord.rows')) ?></option><option value="columns"><?= e(t('sr.ord.columns')) ?></option><option value="cut_stack"><?= e(t('sr.ord.cut_stack')) ?></option></select></div>
  </div>
  <?php if (!empty($st['double'])): ?>
    <div><label class="form-label mb-0"><?= e(t('sr.duplex_flip')) ?></label><select class="form-select form-select-sm" name="duplex"><option value="long"><?= e(t('sr.flip.long')) ?></option><option value="short"><?= e(t('sr.flip.short')) ?></option></select></div>
  <?php endif; ?>
  <hr class="my-1">
  <div class="fw-semibold"><i class="bi bi-scissors"></i> <?= e(t('sr.finishing')) ?></div>
  <div class="row g-1">
    <div class="col-6"><label class="form-label mb-0"><?= e(t('sr.cut')) ?></label><select class="form-select form-select-sm" name="cut">
      <?php foreach (['straight', 'kiss', 'die', 'none'] as $c): ?><option value="<?= $c ?>"<?= ($c === 'die' && ($st['radius'] ?? 0) > 0) || ($c === 'straight' && !($st['radius'] ?? 0)) ? ' selected' : '' ?>><?= e(t('sr.cut.' . $c)) ?></option><?php endforeach; ?></select></div>
    <div class="col-3"><label class="form-label mb-0"><?= e(t('sr.corner_radius')) ?></label><input class="form-control form-control-sm" type="number" step="0.5" min="0" max="30" name="corner_radius" value="<?= e((string) +($st['radius'] ?? 0)) ?>"></div>
    <div class="col-3"><label class="form-label mb-0"><?= e(t('sr.cut_offset')) ?></label><input class="form-control form-control-sm" type="number" step="0.1" min="-5" max="10" name="cut_offset" value="0"></div>
    <div class="col-6"><label class="form-label mb-0"><?= e(t('sr.fold')) ?></label><select class="form-select form-select-sm" name="fold"><option value="none"><?= e(t('sr.fold.none')) ?></option><option value="h"<?= ($st['fold'] ?? '') === 'h' ? ' selected' : '' ?>><?= e(t('sr.fold.h')) ?></option><option value="v"<?= ($st['fold'] ?? '') === 'v' ? ' selected' : '' ?>><?= e(t('sr.fold.v')) ?></option></select></div>
    <div class="col-6"><label class="form-label mb-0"><?= e(t('sr.lamination')) ?></label><select class="form-select form-select-sm" name="lamination"><?php foreach (['none', 'gloss', 'matte', 'soft'] as $l): ?><option value="<?= $l ?>"><?= e(t('sr.lam.' . $l)) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="d-flex flex-wrap gap-3">
    <?php foreach (['perforation' => true, 'marks' => true, 'reg' => false, 'slug' => true, 'cutlines' => true] as $k => $on): ?>
      <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="<?= $k ?>" value="1" id="f_<?= $k ?>"<?= $on ? ' checked' : '' ?>><label class="form-check-label" for="f_<?= $k ?>"><?= e(t('sr.opt.' . $k)) ?></label></div>
    <?php endforeach; ?>
  </div>
  <?php if (!empty($withExport)): ?>
    <hr class="my-1">
    <div class="fw-semibold"><i class="bi bi-filetype-pdf"></i> <?= e(t('sr.export_mode')) ?></div>
    <div class="sr-card-sel">
      <label><input type="radio" name="export" value="sheets" checked><span><i class="bi bi-grid-3x3"></i><b><?= e(t('sr.exp.sheets')) ?></b><small><?= e(t('sr.exp.sheets_help')) ?></small></span></label>
      <label><input type="radio" name="export" value="individual"><span><i class="bi bi-files"></i><b><?= e(t('sr.exp.individual')) ?></b><small><?= e(t('sr.exp.individual_help')) ?></small></span></label>
    </div>
  <?php endif; ?>
</div>
<script>
(() => {
  const root = document.currentScript.previousElementSibling, f = root.closest('form');
  const sync = () => {
    const roll = f.querySelector('[name=paper_kind]:checked').value === 'roll';
    root.querySelector('[data-pk=sheet]').hidden = roll;
    const custom = roll || f.paper_id.value === '0';
    root.querySelector('[data-custom]').hidden = !custom;
    root.querySelector('[data-l-sheet]').hidden = roll; root.querySelector('[data-l-roll]').hidden = !roll;
    if (roll && +f.paper_h.value < 300) f.paper_h.value = 1000;
  };
  f.addEventListener('change', (e) => { if (['paper_kind', 'paper_id'].includes(e.target.name)) sync(); });
  sync();
})();
</script>
