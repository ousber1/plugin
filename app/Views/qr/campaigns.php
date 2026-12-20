<?php
/** Campagnes. @var array $rows @var array $all @var array $customers @var string $from @var string $to */
use App\Services\Qr\QrCampaigns;
$title = t('qr.menu.campaigns');
$sub = t('qr.campaigns_sub');
$icon = 'bi-megaphone';
require __DIR__ . '/_head.php';
$byId = array_column($all, null, 'id');
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
  <div class="col-xl-8">
    <form class="qr-card row g-2 align-items-end" method="get" action="<?= e(url('qr/campaigns')) ?>"><?= route_field('qr/campaigns') ?>
      <div class="col-sm-4"><label class="form-label small" for="cf"><?= e(t('qr.from')) ?></label><input class="form-control" type="date" id="cf" name="from" value="<?= e($from) ?>"></div>
      <div class="col-sm-4"><label class="form-label small" for="ct"><?= e(t('qr.to')) ?></label><input class="form-control" type="date" id="ct" name="to" value="<?= e($to) ?>"></div>
      <div class="col-sm-4"><button class="btn btn-outline-primary w-100"><i class="bi bi-funnel"></i> <?= e(t('qr.filter')) ?></button></div>
    </form>
    <div class="qr-card p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th><?= e(t('qr.col.number')) ?></th><th><?= e(t('qr.col.name')) ?></th><th><?= e(t('qr.col.status')) ?></th><th class="text-end">QR</th><th class="text-end"><?= e(t('qr.k.scans')) ?></th><th class="text-end"><?= e(t('qr.k.uniques')) ?></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="6" class="text-body-secondary small"><?= e(t('qr.none')) ?></td></tr><?php endif; ?>
      <?php foreach ($rows as $r): $c = $byId[$r['id']] ?? []; ?>
        <tr><td><a class="qr-num" href="<?= e(url('qr/campaigns/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td>
          <td><?= e($r['name']) ?><br><small class="text-body-secondary"><?= e(t('qr.ctype.' . ($c['campaign_type'] ?? 'other'))) ?><?= !empty($c['customer_name']) ? ' · ' . e($c['customer_name']) : '' ?></small></td>
          <td><?= (int) $r['is_active'] ? '<span class="badge text-bg-success">' . e(t('qr.st.active')) . '</span>' : '<span class="badge text-bg-secondary">' . e(t('qr.st.inactive')) . '</span>' ?></td>
          <td class="text-end"><?= (int) $r['codes'] ?></td><td class="text-end"><?= (int) $r['scans'] ?></td><td class="text-end"><?= (int) $r['uniques'] ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div></div>
  </div>
  <div class="col-xl-4">
    <?php if (can('qr.campaigns.manage')): ?>
    <div class="qr-card"><h2><i class="bi bi-plus-circle"></i> <?= e(t('qr.new_campaign')) ?></h2>
      <?php $c = ['name' => '', 'campaign_type' => 'marketing', 'customer_id' => 0, 'starts_on' => '', 'ends_on' => '', 'is_active' => 1, 'default_destination' => '', 'notes' => '']; $action = url('qr/campaigns'); require __DIR__ . '/_campaign_form.php'; ?>
    </div>
    <?php endif; ?>
    <div class="qr-note"><i class="bi bi-info-circle"></i> <?= e(t('qr.campaign_help')) ?></div>
  </div>
</div>
</div>
