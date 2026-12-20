<?php
/** Liste des QR. @var array $rows @var array $f @var \App\Core\Paginator $pager @var array $campaigns */
use App\Services\Qr\QrPayload;
$title = t('qr.menu.codes');
$sub = t('qr.codes_sub');
$icon = 'bi-grid-3x3-gap';
$actions = (can('qr.create') ? '<a class="btn btn-primary" href="' . e(url('qr/new')) . '"><i class="bi bi-plus-square"></i> ' . e(t('qr.new')) . '</a>' : '')
    . (can('qr.export') ? '<a class="btn btn-outline-primary" href="' . e(url('qr/sheet')) . '"><i class="bi bi-printer"></i> ' . e(t('qr.menu.sheet')) . '</a>' : '');
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<form class="qr-card row g-2 align-items-end" method="get" action="<?= e(url('qr/codes')) ?>">
  <?= route_field('qr/codes') ?>
  <div class="col-md-3"><label class="form-label small" for="qf-q"><?= e(t('qr.search')) ?></label><input class="form-control" id="qf-q" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(t('qr.search_ph')) ?>"></div>
  <div class="col-md-2"><label class="form-label small" for="qf-t"><?= e(t('qr.col.type')) ?></label><select class="form-select" id="qf-t" name="type"><option value=""><?= e(t('qr.all')) ?></option>
    <?php foreach (QrPayload::types() as $ty): ?><option value="<?= e($ty) ?>" <?= $f['type'] === $ty ? 'selected' : '' ?>><?= e(t('qr.type.' . $ty)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small" for="qf-m"><?= e(t('qr.mode_label')) ?></label><select class="form-select" id="qf-m" name="mode"><option value=""><?= e(t('qr.all')) ?></option>
    <?php foreach (['static', 'dynamic'] as $m): ?><option value="<?= $m ?>" <?= $f['mode'] === $m ? 'selected' : '' ?>><?= e(t('qr.mode.' . $m)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small" for="qf-s"><?= e(t('qr.col.status')) ?></label><select class="form-select" id="qf-s" name="status"><option value=""><?= e(t('qr.all_active')) ?></option>
    <?php foreach (['ready', 'draft', 'archived'] as $s): ?><option value="<?= $s ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(t('qr.st.' . $s)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small" for="qf-c"><?= e(t('qr.f.campaign_id')) ?></label><select class="form-select" id="qf-c" name="campaign_id"><option value="0"><?= e(t('qr.all')) ?></option>
    <?php foreach ($campaigns as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $f['campaign_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-1"><button class="btn btn-outline-primary w-100" title="<?= e(t('qr.filter')) ?>"><i class="bi bi-funnel"></i><span class="visually-hidden"><?= e(t('qr.filter')) ?></span></button></div>
  <?php foreach (['customer_id', 'product_id', 'sales_order_id', 'bulk_batch_id'] as $k): if ((int) $f[$k]): ?><input type="hidden" name="<?= $k ?>" value="<?= (int) $f[$k] ?>"><?php endif; endforeach; ?>
</form>
<div class="qr-card p-0"><?php require __DIR__ . '/_rows.php'; ?></div>
<?php \App\Core\View::partial('pagination', ['p' => $pager]); ?>
</div>
