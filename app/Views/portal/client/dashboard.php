<?php
/** Tableau de bord du client. */
use App\Services\Portal\Portal;
?>
<div class="op-title"><div><h1><?= e(t('op.hello', ['name' => (string) $pc['full_name']])) ?></h1><p><?= e(t('op.dashboard_sub')) ?></p></div>
  <a class="btn op-btn-brand" href="<?= e(url('client')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('op.new_order')) ?></a></div>
<div class="op-kpis">
  <a class="op-kpi" href="<?= e(url('client/orders')) ?>"><b><?= (int) $stats['total'] ?></b><small><?= e(t('op.k.total')) ?></small></a>
  <a class="op-kpi" style="--k:#f59e0b" href="<?= e(url('client/orders', ['f' => 'active'])) ?>"><b><?= (int) $stats['pending_quotes'] ?></b><small><?= e(t('op.k.quotes')) ?></small></a>
  <a class="op-kpi" style="--k:#3b82f6" href="<?= e(url('client/orders', ['f' => 'active'])) ?>"><b><?= (int) $stats['in_production'] ?></b><small><?= e(t('op.k.production')) ?></small></a>
  <a class="op-kpi" style="--k:#10b981" href="<?= e(url('client/orders', ['f' => 'active'])) ?>"><b><?= (int) $stats['ready'] ?></b><small><?= e(t('op.k.ready')) ?></small></a>
  <a class="op-kpi" style="--k:#6b7280" href="<?= e(url('client/orders', ['f' => 'done'])) ?>"><b><?= (int) $stats['completed'] ?></b><small><?= e(t('op.k.completed')) ?></small></a>
  <a class="op-kpi" style="--k:#e11d48" href="<?= e(url('client/orders')) ?>"><b class="fs-5"><?= e(Portal::money($stats['outstanding'])) ?></b><small><?= e(t('op.k.outstanding')) ?></small></a>
</div>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="op-card"><h2><i class="bi bi-box-seam"></i> <?= e(t('op.active_orders')) ?></h2>
      <?php if (!$orders): ?><div class="op-empty py-3"><i class="bi bi-inbox"></i><?= e(t('op.no_orders')) ?></div>
      <?php else: foreach ($orders as $o): require __DIR__ . '/_orderrow.php'; endforeach; endif; ?>
      <a class="btn btn-sm btn-link px-0 mt-2" href="<?= e(url('client/orders')) ?>"><?= e(t('op.see_all')) ?> <i class="bi bi-arrow-right"></i></a>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="op-card"><h2><i class="bi bi-bell"></i> <?= e(t('op.notifications')) ?></h2>
      <?php if (!$notifications): ?><p class="op-muted small mb-0"><?= e(t('op.no_notifications')) ?></p><?php endif; ?>
      <ul class="op-events">
        <?php foreach ($notifications as $n): ?><li><a class="text-decoration-none" href="<?= e($n['tracking_token'] ? url('client/orders/' . $n['tracking_token']) : url('client/notifications')) ?>"><strong class="d-block small"><?= e($n['title']) ?></strong></a>
          <time><?= e(format_date($n['created_at'], true)) ?></time></li><?php endforeach; ?>
      </ul>
    </div>
    <div class="op-card"><h2><i class="bi bi-activity"></i> <?= e(t('op.activity')) ?></h2>
      <ul class="op-events">
        <?php foreach ($activity as $a): ?><li><a class="text-decoration-none small" href="<?= e(url('client/orders/' . $a['tracking_token'])) ?>"><strong><?= e($a['number']) ?></strong> — <?= e(Portal::label((string) $a['to_status'])) ?></a>
          <?php if ($a['customer_message']): ?><div class="small op-muted"><?= e($a['customer_message']) ?></div><?php endif; ?><time><?= e(format_date($a['created_at'], true)) ?></time></li><?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
