<?php
/** Espace client — vue personnel. @var array $requests @var array $edits @var int $accounts @var bool $portalOn */
$title = t('nfc.menu.portal');
$sub = t('nfc.portal_sub');
$icon = 'bi-person-workspace';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php if (!$portalOn): ?><div class="alert alert-warning py-2 small"><?= e(t('nfc.portal_off')) ?></div><?php endif; ?>
<div class="qr-kpis"><div class="qr-kpi" style="--k:#0d6efd"><small><?= e(t('nfc.portal_accounts')) ?></small><b><?= $accounts ?></b></div><div class="qr-kpi" style="--k:#f59e0b"><small><?= e(t('nfc.susp_requests')) ?></small><b><?= count($requests) ?></b></div></div>
<div class="qr-note mb-3"><?= e(t('nfc.portal_rules')) ?> <span class="qr-mono"><?= e(url('client/nfc')) ?></span></div>
<div class="row g-3">
  <div class="col-lg-6"><div class="qr-card"><h2><i class="bi bi-pause-circle"></i> <?= e(t('nfc.susp_requests')) ?></h2>
    <?php if (!$requests): ?><p class="small text-secondary mb-0"><?= e(t('nfc.none')) ?></p><?php endif; ?>
    <?php foreach ($requests as $r): ?><div class="nfc-issue"><i class="bi bi-pause-circle text-warning"></i><div class="flex-grow-1"><a href="<?= e(url('nfc/profiles/' . $r['id'])) ?>"><?= e($r['number'] . ' — ' . $r['full_name']) ?></a><br><small class="text-secondary"><?= e($r['customer_name']) ?> · <?= e(format_date($r['suspension_requested_at'], true)) ?></small></div>
      <form method="post" action="<?= e(url('nfc/profiles/' . $r['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="reason" value="<?= e(t('nfc.customer_request')) ?>"><button class="btn btn-sm btn-warning" name="action" value="suspend"><?= e(t('nfc.suspend')) ?></button></form></div><?php endforeach; ?>
  </div></div>
  <div class="col-lg-6"><div class="qr-card"><h2><i class="bi bi-pencil"></i> <?= e(t('nfc.portal_edits')) ?></h2>
    <div class="nfc-log"><?php foreach ($edits as $v): ?><div class="nfc-issue small"><b><?= e($v['number']) ?></b><span><?= e($v['full_name']) ?> · V<?= (int) $v['version_no'] ?> · <?= e(format_date($v['created_at'], true)) ?><?= $v['summary'] ? '<br>' . e($v['summary']) : '' ?></span></div><?php endforeach; ?>
    <?php if (!$edits): ?><p class="small text-secondary mb-0"><?= e(t('nfc.none')) ?></p><?php endif; ?></div>
  </div></div>
</div>
</div>
