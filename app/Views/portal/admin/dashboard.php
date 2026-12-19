<?php
/** Tableau de bord du portail. @var array $k @var array $latest @var array $byStatus @var array $top */
use App\Services\Portal\Portal;

$cards = [['new_orders', 'portal/requests', [], '--bs-primary'], ['pending_requests', 'portal/requests', ['status' => 'new'], '--bs-warning'],
    ['awaiting_approval', 'portal/requests', ['status' => 'approval'], '--bs-info'], ['awaiting_payment', 'portal/requests', ['status' => 'payment'], '--bs-danger'],
    ['in_production', 'portal/requests', ['status' => 'production'], '--bs-primary'], ['ready', 'portal/requests', ['status' => 'ready'], '--bs-success'],
    ['payments_to_verify', 'portal/payments', [], '--bs-danger'], ['unread_messages', 'portal/requests', [], '--bs-info'], ['accounts', 'portal/customers', [], '--bs-secondary']];
$maxStatus = max(1, ...array_map('intval', array_column($byStatus, 'n') ?: [1]));
?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => t('op.admin.title'), 'active' => 'dashboard',
    'actions' => '<div class="btn-group btn-group-sm">' . implode('', array_map(static fn($d) => '<a class="btn btn-outline-primary ' . ($k['days'] === $d ? 'active' : '') . '" href="' . e(url('portal', ['days' => $d])) . '">' . $d . ' j</a>', [7, 30, 90, 365])) . '</div>']); ?>
<div class="opa-kpis">
  <?php foreach ($cards as [$key, $route, $q, $c]): ?><a href="<?= e(url($route, $q)) ?>" style="--k: var(<?= $c ?>)"><b><?= (int) $k[$key] ?></b><small><?= e(t('op.k.' . $key, ['d' => $k['days']])) ?></small></a><?php endforeach; ?>
</div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary"><?= e(t('op.k.online_sales', ['d' => $k['days']])) ?></div><div class="fs-3 fw-bold text-success"><?= e(money($k['online_sales'])) ?></div></div></div></div>
  <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary"><?= e(t('op.k.avg_order')) ?></div><div class="fs-3 fw-bold"><?= e(money($k['avg_order'])) ?></div></div></div></div>
  <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary"><?= e(t('op.k.conversion')) ?></div><div class="fs-3 fw-bold"><?= e(number_format($k['conversion'], 1, ',', ' ')) ?> %</div>
    <div class="small text-body-secondary"><?= e(t('op.k.conversion_detail', ['c' => $k['converted'], 'q' => $k['quoted']])) ?></div></div></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-7"><div class="card"><div class="card-header fw-semibold d-flex"><span class="me-auto"><?= e(t('op.admin.latest')) ?></span><a class="small" href="<?= e(url('portal/requests')) ?>"><?= e(t('op.see_all')) ?></a></div>
    <div class="table-responsive"><table class="table table-hover table-sm align-middle mb-0">
      <tbody><?php foreach ($latest as $r): ?><tr><td><a class="fw-semibold" href="<?= e(url('portal/requests/' . $r['id'])) ?>"><?= e($r['number']) ?></a><div class="small text-body-secondary text-truncate" style="max-width:16rem"><?= e($r['title']) ?></div></td>
        <td class="small"><?= e($r['company_name'] ?: $r['full_name']) ?></td><td><span class="badge text-bg-<?= Portal::color($r['status']) ?>"><?= e(Portal::label($r['status'])) ?></span></td>
        <td class="small text-nowrap text-end"><?= e(format_date($r['created_at'], true)) ?></td></tr><?php endforeach; ?>
      <?php if (!$latest): ?><tr><td class="text-center text-body-secondary py-4"><?= e(t('op.admin.no_requests')) ?></td></tr><?php endif; ?></tbody></table></div></div></div>
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-header fw-semibold"><?= e(t('op.admin.by_status')) ?></div><div class="card-body small">
      <?php foreach ($byStatus as $s): ?><div class="d-flex align-items-center gap-2 mb-1"><span style="width:9.5rem" class="text-truncate"><?= e(Portal::label($s['status'])) ?></span>
        <div class="progress flex-grow-1" style="height:.5rem"><div class="progress-bar bg-<?= Portal::color($s['status']) ?>" style="width:<?= round($s['n'] / $maxStatus * 100) ?>%"></div></div><b><?= (int) $s['n'] ?></b></div><?php endforeach; ?>
      <?php if (!$byStatus): ?><span class="text-body-secondary">—</span><?php endif; ?></div></div>
    <div class="card"><div class="card-header fw-semibold"><?= e(t('op.admin.top_products', ['d' => $k['days']])) ?></div><ul class="list-group list-group-flush small">
      <?php foreach ($top as $tp): ?><li class="list-group-item d-flex"><span class="me-auto"><?= e($tp['label']) ?></span><span class="text-body-secondary me-2"><?= (int) $tp['n'] ?>×</span><b><?= e(money((float) $tp['ht'])) ?> HT</b></li><?php endforeach; ?>
      <?php if (!$top): ?><li class="list-group-item text-body-secondary">—</li><?php endif; ?></ul></div>
  </div>
</div>
</div>
