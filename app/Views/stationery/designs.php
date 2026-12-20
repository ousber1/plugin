<?php
/** Liste des créations. @var array $rows @var array $f @var \App\Core\Paginator $pager @var array $types */
use App\Services\Stationery\StationeryCatalog;
$title = t('st.designs');
$sub = t('st.designs_sub');
$icon = 'bi-vector-pen';
$actions = can('stationery.create') ? '<a class="btn btn-primary" href="' . e(url('stationery/new')) . '"><i class="bi bi-file-earmark-plus"></i> ' . e(t('st.new')) . '</a>' : '';
require __DIR__ . '/_head.php';
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<form class="st-card row g-2 align-items-end" method="get" action="<?= e(url('stationery/designs')) ?>">
  <?= route_field('stationery/designs') ?>
  <div class="col-md-4"><label class="form-label small"><?= e(t('st.search')) ?></label><input class="form-control" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(t('st.search_ph')) ?>"></div>
  <div class="col-md-3"><label class="form-label small"><?= e(t('st.status_label')) ?></label><select class="form-select" name="status"><option value=""><?= e(t('st.all')) ?></option>
    <option value="active" <?= $f['status'] === 'active' ? 'selected' : '' ?>><?= e(t('st.active')) ?></option><option value="production" <?= $f['status'] === 'production' ? 'selected' : '' ?>><?= e(t('st.in_production')) ?></option>
    <?php foreach (StationeryCatalog::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(t('st.status.' . $s)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label small"><?= e(t('st.document')) ?></label><select class="form-select" name="type"><option value="0"><?= e(t('st.all')) ?></option>
    <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) $f['type'] === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><button class="btn btn-outline-primary w-100"><i class="bi bi-funnel"></i> <?= e(t('st.filter')) ?></button></div>
</form>
<div class="st-card p-0"><?php require __DIR__ . '/_rows.php'; ?></div>
<?php \App\Core\View::partial('pagination', ['p' => $pager]); ?>
</div>
