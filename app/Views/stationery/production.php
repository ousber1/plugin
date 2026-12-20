<?php
/** File de production papeterie (étapes reliées à l'ordre de production POS). @var array $cols @var array $delivered */
use App\Services\Stationery\StationeryCatalog;
$title = t('st.production_queue');
$sub = t('st.production_sub');
$icon = 'bi-printer';
$actions = '<a class="btn btn-outline-secondary" href="' . e(url('production')) . '"><i class="bi bi-gear-wide-connected"></i> ' . e(t('st.pos_production')) . '</a>';
require __DIR__ . '/_head.php';
$canMove = can('stationery.production.manage');
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="st-kanban">
<?php foreach ($cols as $stage => $items): ?>
  <div class="st-col"><h3><span><?= e(t('st.status.' . $stage)) ?></span><span class="badge text-bg-secondary"><?= count($items) ?></span></h3>
    <?php foreach ($items as $r): ?>
      <div class="st-job">
        <div class="d-flex justify-content-between"><a class="st-num" href="<?= e(url('stationery/designs/' . $r['id'])) ?>"><?= e($r['number']) ?></a>
          <?php if ($r['deadline']): ?><small class="<?= $r['deadline'] < date('Y-m-d') ? 'late' : 'text-body-secondary' ?>"><i class="bi bi-calendar-event"></i> <?= e(format_date($r['deadline'])) ?></small><?php endif; ?></div>
        <div class="fw-semibold"><?= e($r['customer_name']) ?></div>
        <div class="text-body-secondary small"><?= e($r['type_name']) ?> · <?= number_format((int) $r['quantity'], 0, ',', ' ') ?></div>
        <?php if ($canMove && StationeryCatalog::TRANSITIONS[$stage]): ?>
          <form method="post" action="<?= e(url('stationery/designs/' . $r['id'] . '/production')) ?>" class="mt-2 d-flex flex-wrap gap-1"><?= csrf_field() ?><input type="hidden" name="back" value="queue">
            <?php foreach (StationeryCatalog::TRANSITIONS[$stage] as $to): if ($to === 'cancelled') { continue; } ?>
              <button class="btn btn-sm btn-outline-primary" name="to" value="<?= e($to) ?>"><i class="bi bi-arrow-right-short"></i><?= e(t('st.status.' . $to)) ?></button>
            <?php endforeach; ?></form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$items): ?><div class="text-center text-body-secondary small py-3"><?= e(t('st.none')) ?></div><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<div class="st-card mt-3"><h2><i class="bi bi-truck"></i> <?= e(t('st.recently_delivered')) ?></h2><?php $rows = $delivered; require __DIR__ . '/_rows.php'; ?></div>
</div>
