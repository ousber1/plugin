<?php
/** Fiche de campagne. @var array $c @var array $codes @var array $customers @var ?array $stats @var array $top @var array $free @var string $from @var string $to */
$title = $c['number'] . ' — ' . $c['name'];
$sub = t('qr.ctype.' . $c['campaign_type']);
$icon = 'bi-megaphone';
$actions = can('qr.create') ? '<a class="btn btn-primary" href="' . e(url('qr/new', ['campaign_id' => $c['id']])) . '"><i class="bi bi-plus-square"></i> ' . e(t('qr.new')) . '</a>' : '';
if (can('qr.analytics.view')) {
    $actions .= '<a class="btn btn-outline-secondary" href="' . e(url('qr/campaigns/' . $c['id'] . '/report', ['from' => $from, 'to' => $to])) . '"><i class="bi bi-filetype-csv"></i> ' . e(t('qr.csv_report')) . '</a>';
}
require __DIR__ . '/_head.php';
$inCampaign = array_column($codes, 'id');
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
  <div class="col-xl-8">
    <div class="qr-card p-0"><h2 class="p-3 pb-0"><i class="bi bi-qr-code"></i> <?= e(t('qr.campaign_codes', ['n' => count($codes)])) ?></h2><?php $rows = $codes; require __DIR__ . '/_rows.php'; ?></div>
    <?php if ($stats): ?>
      <form class="qr-card row g-2 align-items-end" method="get" action="<?= e(url('qr/campaigns/' . $c['id'])) ?>"><?= route_field('qr/campaigns/' . $c['id']) ?>
        <div class="col-sm-4"><label class="form-label small" for="cf"><?= e(t('qr.from')) ?></label><input class="form-control" type="date" id="cf" name="from" value="<?= e($from) ?>"></div>
        <div class="col-sm-4"><label class="form-label small" for="ct"><?= e(t('qr.to')) ?></label><input class="form-control" type="date" id="ct" name="to" value="<?= e($to) ?>"></div>
        <div class="col-sm-4"><button class="btn btn-outline-primary w-100"><i class="bi bi-funnel"></i> <?= e(t('qr.filter')) ?></button></div>
      </form>
      <?php require __DIR__ . '/_stats.php'; ?>
    <?php endif; ?>
  </div>
  <div class="col-xl-4">
    <?php if (can('qr.campaigns.manage')): ?>
      <div class="qr-card"><h2><i class="bi bi-pencil"></i> <?= e(t('qr.edit')) ?></h2><?php $action = url('qr/campaigns/' . $c['id']); require __DIR__ . '/_campaign_form.php'; ?></div>
      <?php if ($c['default_destination'] && can('qr.dynamic.manage')): ?>
      <div class="qr-card"><h2><i class="bi bi-signpost-split"></i> <?= e(t('qr.apply_destination')) ?></h2><p class="small text-body-secondary"><?= e(t('qr.apply_destination_help')) ?></p>
        <form method="post" action="<?= e(url('qr/campaigns/' . $c['id'] . '/apply')) ?>" onsubmit="return confirm(<?= e(json_encode(t('qr.confirm_apply'))) ?>)"><?= csrf_field() ?><button class="btn btn-outline-primary w-100"><i class="bi bi-arrow-repeat"></i> <?= e(t('qr.apply')) ?></button></form></div>
      <?php endif; ?>
      <div class="qr-card"><h2><i class="bi bi-link"></i> <?= e(t('qr.attach_codes')) ?></h2>
        <form method="post" action="<?= e(url('qr/campaigns/' . $c['id'] . '/attach')) ?>"><?= csrf_field() ?>
          <label class="visually-hidden" for="aq"><?= e(t('qr.attach_codes')) ?></label>
          <select class="form-select mb-2" id="aq" name="qr_ids[]" multiple size="8"><?php foreach ($free as $f): if (in_array($f['id'], $inCampaign, true)) { continue; } ?><option value="<?= (int) $f['id'] ?>"><?= e($f['number'] . ' — ' . $f['name']) ?></option><?php endforeach; ?></select>
          <button class="btn btn-outline-secondary w-100"><?= e(t('qr.attach')) ?></button></form></div>
    <?php endif; ?>
    <?php if ($top): ?><div class="qr-card"><h2><i class="bi bi-trophy"></i> <?= e(t('qr.top')) ?></h2><?php foreach ($top as $r): ?><div class="d-flex justify-content-between small py-1 border-bottom"><a href="<?= e(url('qr/codes/' . $r['id'])) ?>"><?= e($r['name']) ?></a><b><?= (int) $r['scans'] ?></b></div><?php endforeach; ?></div><?php endif; ?>
  </div>
</div>
</div>
