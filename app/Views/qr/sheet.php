<?php
/** Planche de QR avec traits de coupe. @var array $selected @var array $codes */
use App\Services\Qr\QrSheet;
$title = t('qr.menu.sheet');
$sub = t('qr.sheet_sub');
$icon = 'bi-printer';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<form method="post" action="<?= e(url('qr/sheet')) ?>" target="_blank" class="row g-3"><?= csrf_field() ?>
  <div class="col-lg-7"><div class="qr-card"><h2><i class="bi bi-check2-square"></i> <?= e(t('qr.sheet_codes')) ?></h2>
    <?php if (!$codes): ?><p class="small text-body-secondary mb-0"><?= e(t('qr.sheet_none_ready')) ?></p><?php endif; ?>
    <div class="table-responsive" style="max-height:520px"><table class="table table-sm align-middle mb-0">
      <thead><tr><th><?= e(t('qr.col.number')) ?></th><th><?= e(t('qr.col.name')) ?></th><th class="text-end"><?= e(t('qr.f.size_mm')) ?></th><th style="width:110px"><?= e(t('qr.copies')) ?></th></tr></thead>
      <tbody><?php foreach ($codes as $c): ?><tr><td class="qr-num"><?= e($c['number']) ?></td><td><?= e($c['name']) ?></td><td class="text-end"><?= e(number_fr($c['size_mm'], 1)) ?></td>
        <td><label class="visually-hidden" for="cp<?= (int) $c['id'] ?>"><?= e(t('qr.copies')) ?></label><input class="form-control form-control-sm" type="number" min="0" max="5000" id="cp<?= (int) $c['id'] ?>" name="items[<?= (int) $c['id'] ?>]" value="<?= in_array((int) $c['id'], $selected, true) ? 1 : 0 ?>"></td></tr><?php endforeach; ?></tbody>
    </table></div></div></div>
  <div class="col-lg-5"><div class="qr-card"><h2><i class="bi bi-file-earmark"></i> <?= e(t('qr.sheet_layout')) ?></h2>
    <div class="row g-2">
      <div class="col-md-6"><label class="form-label small" for="sp"><?= e(t('qr.paper')) ?></label><select class="form-select" id="sp" name="paper"><?php foreach (array_keys(QrSheet::PAPERS) as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?><option value="custom"><?= e(t('qr.custom')) ?></option></select></div>
      <div class="col-3"><label class="form-label small" for="spw">L (mm)</label><input class="form-control" id="spw" name="paper_w" type="number" value="210"></div>
      <div class="col-3"><label class="form-label small" for="sph">H (mm)</label><input class="form-control" id="sph" name="paper_h" type="number" value="297"></div>
      <div class="col-md-6"><label class="form-label small" for="spr"><?= e(t('qr.preset')) ?></label><select class="form-select" id="spr" name="preset"><?php foreach (QrSheet::PRESETS as $k => [$w, $h]): ?><option value="<?= e($k) ?>" <?= $k === 'sticker_50' ? 'selected' : '' ?>><?= e(t('qr.preset.' . $k)) ?> (<?= e(number_fr($w, 0) . '×' . number_fr($h, 0)) ?> mm)</option><?php endforeach; ?><option value="custom"><?= e(t('qr.custom')) ?></option></select></div>
      <div class="col-2"><label class="form-label small" for="scw">L</label><input class="form-control" id="scw" name="cell_w" type="number" value="50"></div>
      <div class="col-2"><label class="form-label small" for="sch">H</label><input class="form-control" id="sch" name="cell_h" type="number" value="50"></div>
      <div class="col-2"><label class="form-label small" for="scp"><?= e(t('qr.pad')) ?></label><input class="form-control" id="scp" name="cell_pad" type="number" step="0.5" value="3"></div>
      <div class="col-6"><label class="form-label small" for="sg"><?= e(t('qr.gap')) ?> (mm)</label><input class="form-control" id="sg" name="gap" type="number" step="0.5" value="4"></div>
      <div class="col-6"><label class="form-label small" for="sm"><?= e(t('qr.margin')) ?> (mm)</label><input class="form-control" id="sm" name="margin" type="number" value="10"></div>
      <div class="col-12">
        <div class="form-check"><input type="hidden" name="marks" value="0"><input class="form-check-input" type="checkbox" id="smk" name="marks" value="1" checked><label class="form-check-label small" for="smk"><?= e(t('qr.crop_marks')) ?></label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" id="sol" name="outline" value="1"><label class="form-check-label small" for="sol"><?= e(t('qr.cut_outline')) ?></label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" id="slb" name="label" value="1"><label class="form-check-label small" for="slb"><?= e(t('qr.cell_label')) ?></label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" id="sdl" name="download" value="1"><label class="form-check-label small" for="sdl"><?= e(t('qr.download_file')) ?></label></div>
      </div>
      <div class="col-12 form-text"><?= e(t('qr.sheet_rules')) ?></div>
      <div class="col-12"><button class="btn btn-primary w-100" <?= $codes ? '' : 'disabled' ?>><i class="bi bi-file-earmark-pdf"></i> <?= e(t('qr.make_sheet')) ?></button></div>
    </div></div></div>
</form>
</div>
