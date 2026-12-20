<?php
/** Lots de QR. @var array $rows @var array $customers @var array $campaigns @var array $types @var int $max */
use App\Services\Qr\QrBulk;
$title = t('qr.menu.bulk');
$sub = t('qr.bulk_sub', ['max' => number_format($max, 0, ',', ' ')]);
$icon = 'bi-stack';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
  <div class="col-xl-5"><div class="qr-card"><h2><i class="bi bi-upload"></i> <?= e(t('qr.bulk_new')) ?></h2>
    <form method="post" action="<?= e(url('qr/bulk')) ?>" enctype="multipart/form-data" class="row g-2" id="bulkForm"><?= csrf_field() ?>
      <div class="col-12"><label class="form-label small" for="bn"><?= e(t('qr.col.name')) ?></label><input class="form-control" id="bn" name="name" maxlength="150"></div>
      <div class="col-md-6"><label class="form-label small" for="bs"><?= e(t('qr.source')) ?></label><select class="form-select" id="bs" name="source"><?php foreach (QrBulk::SOURCES as $s): ?><option value="<?= $s ?>" <?= $s === 'csv' ? 'selected' : '' ?>><?= e(t('qr.src.' . $s)) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label small" for="bt"><?= e(t('qr.col.type')) ?></label><select class="form-select" id="bt" name="qr_type"><?php foreach ($types as $ty => $def): ?><option value="<?= e($ty) ?>"><?= e(t('qr.type.' . $ty)) ?></option><?php endforeach; ?></select></div>
      <div class="col-12" data-src="csv xlsx"><label class="form-label small" for="bf"><?= e(t('qr.file')) ?></label><input class="form-control" type="file" id="bf" name="file" accept=".csv,.txt,.xlsx"><div class="form-text"><?= e(t('qr.file_help')) ?></div></div>
      <div class="col-12" data-src="manual" hidden><label class="form-label small" for="bx"><?= e(t('qr.manual_rows')) ?></label><textarea class="form-control qr-mono" id="bx" name="text" rows="6" dir="ltr" placeholder="name;url&#10;Affiche A;https://example.com/a&#10;Affiche B;https://example.com/b"></textarea></div>
      <div class="col-12" data-src="products customers orders" hidden><label class="form-label small" for="bi"><?= e(t('qr.pos_ids')) ?></label><input class="form-control" id="bi" name="ids" dir="ltr" placeholder="12, 15, 18"><div class="form-text"><?= e(t('qr.pos_ids_help')) ?></div></div>
      <fieldset class="col-12"><legend class="form-label small mb-1"><?= e(t('qr.mode_label')) ?></legend>
        <div class="btn-group w-100" role="group"><input type="radio" class="btn-check" name="mode" id="bm-s" value="static" checked><label class="btn btn-outline-primary" for="bm-s"><?= e(t('qr.mode.static')) ?></label>
          <?php if (can('qr.dynamic.manage')): ?><input type="radio" class="btn-check" name="mode" id="bm-d" value="dynamic"><label class="btn btn-outline-primary" for="bm-d"><?= e(t('qr.mode.dynamic')) ?></label><?php endif; ?></div></fieldset>
      <div class="col-md-6"><label class="form-label small" for="bc"><?= e(t('qr.f.customer_id')) ?></label><select class="form-select" id="bc" name="customer_id"><option value="0">—</option><?php foreach ($customers as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label small" for="bk"><?= e(t('qr.f.campaign_id')) ?></label><select class="form-select" id="bk" name="campaign_id"><option value="0">—</option><?php foreach ($campaigns as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><button class="btn btn-primary w-100"><i class="bi bi-table"></i> <?= e(t('qr.import_preview')) ?></button></div>
    </form></div>
    <div class="qr-note"><i class="bi bi-info-circle"></i> <?= e(t('qr.bulk_help')) ?></div>
  </div>
  <div class="col-xl-7"><div class="qr-card p-0"><h2 class="p-3 pb-0"><i class="bi bi-clock-history"></i> <?= e(t('qr.bulk_history')) ?></h2>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th><?= e(t('qr.col.number')) ?></th><th><?= e(t('qr.col.name')) ?></th><th><?= e(t('qr.col.status')) ?></th><th class="text-end"><?= e(t('qr.rows')) ?></th><th class="text-end"><?= e(t('qr.generated')) ?></th></tr></thead>
      <tbody><?php if (!$rows): ?><tr><td colspan="5" class="small text-body-secondary"><?= e(t('qr.none')) ?></td></tr><?php endif; ?>
      <?php foreach ($rows as $b): ?><tr><td><a class="qr-num" href="<?= e(url('qr/bulk/' . $b['id'])) ?>"><?= e($b['number']) ?></a></td><td><?= e($b['name']) ?><br><small class="text-body-secondary"><?= e(t('qr.src.' . $b['source'])) ?> · <?= e(t('qr.type.' . $b['qr_type'])) ?> · <?= e(t('qr.mode.' . $b['mode'])) ?></small></td>
        <td><span class="badge text-bg-light border"><?= e(t('qr.bulk.st.' . $b['status'])) ?></span></td><td class="text-end"><?= (int) $b['total_rows'] ?></td><td class="text-end"><?= (int) $b['generated_rows'] ?> <small class="text-success" title="<?= e(t('qr.verified')) ?>">(<?= (int) $b['verified_rows'] ?> ✓)</small></td></tr><?php endforeach; ?>
      </tbody></table></div></div></div>
</div>
</div>
<script>
(function () {
  const sel = document.getElementById('bs');
  const sync = () => document.querySelectorAll('#bulkForm [data-src]').forEach((el) => { const on = el.dataset.src.split(' ').includes(sel.value); el.hidden = !on; el.querySelectorAll('input,textarea').forEach((i) => { i.disabled = !on; }); });
  sel.addEventListener('change', sync); sync();
})();
</script>
