<?php
/** Imposition : disposition des copies sur la feuille / le rouleau. @var array $templates @var ?array $tpl @var array $papers @var array $series @var array $boot */
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-grid-3x3', 'title' => t('sr.menu.imposition'), 'sub' => t('sr.imposition_sub'), 'back' => 'serial/imposition', 'active' => 'imposition']); ?>
<?php if (!$tpl): ?><div class="alert alert-light border"><?= e(t('sr.no_template')) ?></div><?php else: ?>
<form id="impForm" class="row g-3" onsubmit="return false"><input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
  <div class="col-lg-4 col-xl-3">
    <div class="card sr-sticky"><div class="card-body vstack gap-2">
      <div><label class="form-label small mb-0"><?= e(t('sr.template')) ?></label><select class="form-select form-select-sm" name="template_id" onchange="location.href=<?= e(json_encode(url('serial/imposition'))) ?>+(<?= e(json_encode(url('serial/imposition'))) ?>.includes('?')?'&':'?')+'template='+this.value">
        <?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>"<?= (int) $t['id'] === (int) $tpl['id'] ? ' selected' : '' ?>><?= e($t['name']) ?> (<?= e(+$t['width_mm'] . '×' . +$t['height_mm']) ?>)</option><?php endforeach; ?></select></div>
      <div class="row g-1"><div class="col-7"><label class="form-label small mb-0"><?= e(t('sr.quantity')) ?></label><input class="form-control form-control-sm" type="number" min="0" max="1000000" name="quantity" value="1000"></div>
        <div class="col-5"><label class="form-label small mb-0"><?= e(t('sr.series')) ?></label><select class="form-select form-select-sm" name="series_id"><option value="">—</option><?php foreach ($series as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div></div>
      <?php View::partial('sr_impose_fields', ['papers' => $papers, 'tpl' => $tpl, 'withExport' => false]); ?>
    </div></div>
  </div>
  <div class="col-lg-8 col-xl-9">
    <div class="card"><div class="card-header d-flex flex-wrap gap-2 align-items-center">
      <span class="fw-semibold me-auto"><i class="bi bi-grid-3x3"></i> <?= e($tpl['name']) ?> · <?= e(+$tpl['w'] . ' × ' . +$tpl['h']) ?> mm<?= $tpl['settings']['bleed'] ? ' · ' . e(t('sr.bleed')) . ' ' . e(+$tpl['settings']['bleed']) . ' mm' : '' ?></span>
      <span class="badge text-bg-warning" id="manualBadge" hidden><i class="bi bi-hand-index"></i> <?= e(t('sr.manual_layout')) ?></span>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="impReset"><i class="bi bi-magic"></i> <?= e(t('sr.auto_layout')) ?></button>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="impProof"><i class="bi bi-filetype-pdf"></i> <?= e(t('sr.sheet_proof')) ?></button>
      <?php if (can('serial.generate')): ?><button type="button" class="btn btn-sm btn-primary" id="impBatch"><i class="bi bi-lightning-charge"></i> <?= e(t('sr.use_for_batch')) ?></button><?php endif; ?>
    </div>
      <div class="card-body"><div class="row g-3">
        <div class="col-xl-8"><div class="sr-sheet-wrap" id="impSheet"></div>
          <div class="sr-legend mt-2"><span><i style="background:#eef7ee;border:1px solid #1f3b73"></i><?= e(t('sr.lg.card')) ?></span><span><i style="background:#e9f0ff;border:1px solid #1f3b73"></i><?= e(t('sr.lg.rotated')) ?></span>
            <span><i style="background:rgba(220,53,69,.2)"></i><?= e(t('sr.bleed')) ?></span><span><i style="border-top:2px dashed #0d6efd;height:0"></i><?= e(t('sr.lg.perf')) ?></span><span><i style="border:1px dashed #9aa0a6"></i><?= e(t('sr.lg.printable')) ?></span></div>
          <div class="small text-body-secondary mt-1"><i class="bi bi-info-circle"></i> <?= e(t('sr.drag_help')) ?></div></div>
        <div class="col-xl-4" id="impInfo"></div>
      </div></div></div>
  </div>
</form>
<script src="<?= e(asset('js/serial-imposition.js')) ?>"></script>
<script>
(() => {
  const boot = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const form = document.getElementById('impForm');
  const ed = SrImpose({ form, host: document.getElementById('impSheet'), info: document.getElementById('impInfo'), urls: boot.urls, i18n: boot.i18n, editable: true,
    resetBtn: document.getElementById('impReset'), proofBtn: document.getElementById('impProof'), manualBadge: document.getElementById('manualBadge') });
  document.getElementById('impBatch')?.addEventListener('click', () => {
    const q = new URLSearchParams(new FormData(form)); q.delete('_csrf'); q.set('template', form.template_id.value);
    if (ed.manualSlots()) q.set('manual_slots', JSON.stringify(ed.manualSlots()));
    try { sessionStorage.setItem('srImpose', q.toString()); } catch { /* stockage indisponible */ }
    location.href = boot.urls.batch + (boot.urls.batch.includes('?') ? '&' : '?') + 'template=' + form.template_id.value + '&impose=1';
  });
})();
</script>
<?php endif; ?>
</div>
