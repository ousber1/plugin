<?php
/** Statistiques globales des QR dynamiques. @var array $stats @var array $top @var array $comparison @var array $k @var array $campaigns @var int $campaignId @var string $from @var string $to @var bool $trusted */
$title = t('qr.menu.analytics');
$sub = t('qr.analytics_sub');
$icon = 'bi-graph-up';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<form class="qr-card row g-2 align-items-end" method="get" action="<?= e(url('qr/analytics')) ?>"><?= route_field('qr/analytics') ?>
  <div class="col-sm-3"><label class="form-label small" for="af"><?= e(t('qr.from')) ?></label><input class="form-control" type="date" id="af" name="from" value="<?= e($from) ?>"></div>
  <div class="col-sm-3"><label class="form-label small" for="at"><?= e(t('qr.to')) ?></label><input class="form-control" type="date" id="at" name="to" value="<?= e($to) ?>"></div>
  <div class="col-sm-4"><label class="form-label small" for="ac"><?= e(t('qr.f.campaign_id')) ?></label><select class="form-select" id="ac" name="campaign_id"><option value="0"><?= e(t('qr.all')) ?></option><?php foreach ($campaigns as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $campaignId === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-2"><button class="btn btn-outline-primary w-100"><i class="bi bi-funnel"></i> <?= e(t('qr.filter')) ?></button></div>
</form>
<div class="qr-kpis">
  <a class="qr-kpi" style="--k:#0d6efd" href="<?= e(url('qr/codes', ['mode' => 'dynamic'])) ?>"><small><i class="bi bi-arrow-repeat"></i> <?= e(t('qr.k.dynamic')) ?></small><b><?= (int) $k['dynamic'] ?></b></a>
  <div class="qr-kpi" style="--k:#20c997"><small><i class="bi bi-broadcast"></i> <?= e(t('qr.k.active')) ?></small><b><?= (int) $k['active'] ?></b></div>
  <div class="qr-kpi" style="--k:#6c757d"><small><i class="bi bi-hourglass-bottom"></i> <?= e(t('qr.k.expired')) ?></small><b><?= (int) $k['expired'] ?></b></div>
  <div class="qr-kpi" style="--k:#dc3545"><small><i class="bi bi-power"></i> <?= e(t('qr.k.inactive')) ?></small><b><?= (int) $k['inactive'] ?></b></div>
</div>
<?php require __DIR__ . '/_stats.php'; ?>
<div class="row g-3">
  <div class="col-lg-6"><div class="qr-card p-0"><h2 class="p-3 pb-0"><i class="bi bi-trophy"></i> <?= e(t('qr.top')) ?></h2>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th><?= e(t('qr.col.name')) ?></th><th class="text-end"><?= e(t('qr.k.scans')) ?></th><th class="text-end"><?= e(t('qr.k.uniques')) ?></th></tr></thead>
      <tbody><?php if (!$top): ?><tr><td colspan="3" class="small text-body-secondary"><?= e(t('qr.no_data')) ?></td></tr><?php endif; ?>
      <?php foreach ($top as $r): ?><tr><td><a href="<?= e(url('qr/codes/' . $r['id'], ['tab' => 'analytics'])) ?>"><?= e($r['number']) ?></a> — <?= e($r['name']) ?></td><td class="text-end"><?= (int) $r['scans'] ?></td><td class="text-end"><?= (int) $r['uniques'] ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
  <div class="col-lg-6"><div class="qr-card p-0"><h2 class="p-3 pb-0"><i class="bi bi-megaphone"></i> <?= e(t('qr.campaign_comparison')) ?></h2>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th><?= e(t('qr.col.name')) ?></th><th class="text-end">QR</th><th class="text-end"><?= e(t('qr.k.scans')) ?></th><th class="text-end"><?= e(t('qr.k.uniques')) ?></th></tr></thead>
      <tbody><?php if (!$comparison): ?><tr><td colspan="4" class="small text-body-secondary"><?= e(t('qr.no_data')) ?></td></tr><?php endif; ?>
      <?php foreach ($comparison as $r): ?><tr><td><a href="<?= e(url('qr/campaigns/' . $r['id'])) ?>"><?= e($r['name']) ?></a></td><td class="text-end"><?= (int) $r['codes'] ?></td><td class="text-end"><?= (int) $r['scans'] ?></td><td class="text-end"><?= (int) $r['uniques'] ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
</div>
<?php if (!$trusted): ?><p class="small text-body-secondary"><i class="bi bi-globe2"></i> <?= e(t('qr.country_disabled')) ?></p><?php endif; ?>
</div>
