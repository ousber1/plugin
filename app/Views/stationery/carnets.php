<?php
/** Carnets numérotés et NCR. @var array $rows @var array $types */
$title = t('st.carnets');
$sub = t('st.carnets_sub');
$icon = 'bi-journals';
$actions = can('stationery.pricing.view') ? '<a class="btn btn-outline-primary" href="' . e(url('stationery/calculator')) . '"><i class="bi bi-calculator"></i> ' . e(t('st.calculator')) . '</a>' : '';
require __DIR__ . '/_head.php';
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php if (can('stationery.create')): ?><div class="st-card"><h2><i class="bi bi-plus-lg"></i> <?= e(t('st.carnet_new')) ?></h2><div class="d-flex flex-wrap gap-2">
  <?php foreach ($types as $t): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('stationery/new', ['type' => $t['id']])) ?>"><i class="bi bi-journal-plus"></i> <?= e($t['name']) ?></a><?php endforeach; ?></div></div><?php endif; ?>
<div class="st-card p-0"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
  <thead><tr><th><?= e(t('st.number')) ?></th><th><?= e(t('st.customer')) ?></th><th><?= e(t('st.document')) ?></th><th class="text-end"><?= e(t('st.books')) ?></th><th class="text-end"><?= e(t('st.sets_per_book')) ?></th><th><?= e(t('st.copies')) ?></th><th><?= e(t('st.binding')) ?></th><th><?= e(t('st.range')) ?></th><th><?= e(t('st.status_label')) ?></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><a class="st-num" href="<?= e(url('stationery/designs/' . $r['id'], ['tab' => 'carnet'])) ?>"><?= e($r['number']) ?></a></td><td><?= e($r['customer_name']) ?></td><td><?= e($r['type_name']) ?></td>
    <td class="text-end"><?= (int) $r['books'] ?></td><td class="text-end"><?= (int) $r['sets_per_book'] ?></td><td><?= (int) $r['copies_per_set'] ?><?= (int) $r['ncr'] ? ' NCR' : '' ?></td><td class="small"><?= e(t('st.binding.' . $r['binding'])) ?></td>
    <td class="small st-num"><?= e((string) $r['range_label']) ?></td><td><?php $s = $r['status']; require __DIR__ . '/_status.php'; ?></td></tr><?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="9"><div class="st-empty"><i class="bi bi-journals"></i><?= e(t('st.none')) ?></div></td></tr><?php endif; ?>
  </tbody></table></div></div>
</div>
