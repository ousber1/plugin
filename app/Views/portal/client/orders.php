<div class="op-title"><div><h1><?= e(t('op.my_orders')) ?></h1><p><?= e(t('op.orders_sub')) ?></p></div>
  <a class="btn op-btn-brand" href="<?= e(url('client')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('op.new_order')) ?></a></div>
<div class="op-chips">
  <a class="<?= $filter === null ? 'active' : '' ?>" href="<?= e(url('client/orders')) ?>"><?= e(t('op.all')) ?></a>
  <a class="<?= $filter === 'active' ? 'active' : '' ?>" href="<?= e(url('client/orders', ['f' => 'active'])) ?>"><?= e(t('op.in_progress')) ?></a>
  <a class="<?= $filter === 'done' ? 'active' : '' ?>" href="<?= e(url('client/orders', ['f' => 'done'])) ?>"><?= e(t('op.closed')) ?></a>
</div>
<?php if (!$orders): ?><div class="op-card op-empty"><i class="bi bi-inbox"></i><?= e(t('op.no_orders')) ?></div>
<?php else: foreach ($orders as $o): require __DIR__ . '/_orderrow.php'; endforeach; endif; ?>
