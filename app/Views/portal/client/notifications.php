<div class="op-title"><div><h1><?= e(t('op.notifications')) ?></h1></div></div>
<?php if (!$list): ?><div class="op-card op-empty"><i class="bi bi-bell-slash"></i><?= e(t('op.no_notifications')) ?></div><?php else: ?>
<div class="op-card"><ul class="op-events">
  <?php foreach ($list as $n): ?><li><a class="text-decoration-none" href="<?= e($n['tracking_token'] ? url('client/orders/' . $n['tracking_token']) : '#') ?>"><strong class="d-block"><?= e($n['title']) ?><?= $n['read_at'] === null ? ' <span class="badge text-bg-danger">' . e(t('op.new')) . '</span>' : '' ?></strong></a>
    <div class="small"><?= e($n['body']) ?></div><time><?= e(format_date($n['created_at'], true)) ?></time></li><?php endforeach; ?>
</ul></div><?php endif; ?>
