<?php
/** Statistiques. @var array $stats @var array $top @var string $from @var string $to @var int $profileId @var array $profiles */
$title = t('nfc.menu.analytics');
$sub = t('nfc.analytics_sub');
$icon = 'bi-graph-up';
$actions = '<a class="btn btn-outline-secondary" href="' . e(url('nfc/analytics', ['from' => $from, 'to' => $to, 'profile_id' => $profileId ?: null, 'format' => 'csv'])) . '"><i class="bi bi-filetype-csv"></i> CSV</a>';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<form class="qr-card row g-2 align-items-end" method="get" action="<?= e(url('nfc/analytics')) ?>"><?= route_field('nfc/analytics') ?>
  <div class="col-sm-3"><label class="form-label small"><?= e(t('nfc.from')) ?></label><input class="form-control form-control-sm" type="date" name="from" value="<?= e($from) ?>"></div>
  <div class="col-sm-3"><label class="form-label small"><?= e(t('nfc.to')) ?></label><input class="form-control form-control-sm" type="date" name="to" value="<?= e($to) ?>"></div>
  <div class="col-sm-4"><label class="form-label small"><?= e(t('nfc.profile')) ?></label><select class="form-select form-select-sm" name="profile_id"><option value=""><?= e(t('nfc.all')) ?></option><?php foreach ($profiles as $p): ?><option value="<?= (int) $p['id'] ?>"<?= $profileId === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['number'] . ' — ' . $p['full_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-2"><button class="btn btn-sm btn-primary w-100"><?= e(t('nfc.filter')) ?></button></div>
</form>
<div class="row g-3">
  <div class="col-xl-8"><div class="qr-card"><?php require __DIR__ . '/_stats.php'; ?></div></div>
  <div class="col-xl-4"><div class="qr-card"><h2><i class="bi bi-trophy"></i> <?= e(t('nfc.top_profiles')) ?></h2>
    <table class="table table-sm mb-0"><thead><tr><th><?= e(t('nfc.profile')) ?></th><th><?= e(t('nfc.st.visits')) ?></th><th><?= e(t('nfc.st.clicks')) ?></th></tr></thead><tbody>
    <?php if (!$top): ?><tr><td colspan="3" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
    <?php foreach ($top as $r): ?><tr><td><a href="<?= e(url('nfc/profiles/' . $r['id'])) ?>"><?= e($r['full_name']) ?></a><br><small class="text-secondary"><?= e($r['number']) ?></small></td><td><?= (int) $r['visits'] ?></td><td><?= (int) $r['actions'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
</div>
</div>
