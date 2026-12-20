<?php
/** Calculateur de coût (estimation sans création). @var array $types @var array $papers @var array $machines @var float $margin @var float $waste */
use App\Services\Stationery\StationeryCarnet;
$title = t('st.calculator');
$sub = t('st.calculator_sub');
$icon = 'bi-calculator';
require __DIR__ . '/_head.php';
?>
<div class="st row g-3" dir="<?= e(\App\Core\Lang::dir()) ?>" id="stCalc" data-url="<?= e(url('stationery/calculator')) ?>">
  <div class="col-xl-4"><form class="st-card" id="stCalcForm"><?= csrf_field() ?>
    <div class="row g-2">
      <div class="col-12"><label class="form-label small"><?= e(t('st.document')) ?></label><select class="form-select" name="document_type_id">
        <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" data-carnet="<?= (int) $t['is_carnet'] ?>"><?= e($t['category_name'] . ' — ' . $t['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-6" data-single-only><label class="form-label small"><?= e(t('st.qty')) ?></label><input class="form-control" type="number" min="1" name="quantity" value="1000"></div>
      <div class="col-6" data-single-only><label class="form-label small"><?= e(t('st.sides')) ?></label><select class="form-select" name="sides"><option value="1"><?= e(t('st.recto')) ?></option><option value="2"><?= e(t('st.recto_verso')) ?></option></select></div>
      <div class="col-4" data-carnet-only><label class="form-label small"><?= e(t('st.books')) ?></label><input class="form-control" type="number" min="1" name="books" value="10"></div>
      <div class="col-4" data-carnet-only><label class="form-label small"><?= e(t('st.sets_per_book')) ?></label><input class="form-control" type="number" min="1" max="500" name="sets_per_book" value="50"></div>
      <div class="col-4" data-carnet-only><label class="form-label small"><?= e(t('st.copies_per_set')) ?></label><input class="form-control" type="number" min="1" max="6" name="copies_per_set" value="2"></div>
      <div class="col-6" data-carnet-only><label class="form-label small"><?= e(t('st.perforation')) ?></label><select class="form-select" name="perforation"><?php foreach (['line', 'stub', 'none'] as $o): ?><option value="<?= $o ?>"><?= e(t('st.perf.' . $o)) ?></option><?php endforeach; ?></select></div>
      <div class="col-6" data-carnet-only><label class="form-label small"><?= e(t('st.binding')) ?></label><select class="form-select" name="binding"><?php foreach (StationeryCarnet::BINDINGS as $o): ?><option value="<?= $o ?>"><?= e(t('st.binding.' . $o)) ?></option><?php endforeach; ?></select></div>
      <div class="col-6" data-carnet-only><label class="form-label small"><?= e(t('st.cover')) ?></label><select class="form-select" name="cover"><?php foreach (['cardboard', 'printed', 'none'] as $o): ?><option value="<?= $o ?>"><?= e(t('st.cover.' . $o)) ?></option><?php endforeach; ?></select></div>
      <div class="col-6 d-flex align-items-end" data-carnet-only><label class="form-check"><input type="hidden" name="ncr" value="0"><input class="form-check-input" type="checkbox" name="ncr" value="1" checked> <?= e(t('st.ncr')) ?></label></div>
      <div class="col-12"><label class="form-label small"><?= e(t('st.paper')) ?></label><select class="form-select" name="paper_id"><option value=""><?= e(t('st.default')) ?></option><?php foreach ($papers as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label small"><?= e(t('st.machine')) ?></label><select class="form-select" name="machine_id"><option value=""><?= e(t('st.none_short')) ?></option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-6"><label class="form-label small"><?= e(t('st.waste_percent')) ?></label><input class="form-control" type="number" step="0.5" name="waste_percent" value="<?= e((string) $waste) ?>"></div>
      <div class="col-6"><label class="form-label small"><?= e(t('st.margin')) ?></label><input class="form-control" type="number" name="margin" value="<?= e((string) $margin) ?>" <?= can('stationery.pricing.edit') ? '' : 'readonly' ?>></div>
      <div class="col-6"><label class="form-label small"><?= e(t('st.cost.finishing')) ?></label><input class="form-control" type="number" step="0.01" name="finishing_extra" value="0"></div>
      <div class="col-6"><label class="form-label small"><?= e(t('st.cost.outsourcing')) ?></label><input class="form-control" type="number" step="0.01" name="outsourcing" value="0"></div>
      <div class="col-12"><label class="form-check small"><input class="form-check-input" type="checkbox" name="include_design" value="1" checked> <?= e(t('st.include_design')) ?></label></div>
    </div>
    <button class="btn btn-primary mt-2"><i class="bi bi-calculator"></i> <?= e(t('st.calculate')) ?></button>
  </form></div>
  <div class="col-xl-8"><div class="st-card" id="stCalcResult"></div></div>
</div>
<script src="<?= e(asset('js/stationery.js')) ?>"></script>
