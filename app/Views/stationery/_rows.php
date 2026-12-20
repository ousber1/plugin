<?php
/** Tableau de créations. @var array $rows */
?>
<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
  <thead><tr><th><?= e(t('st.number')) ?></th><th><?= e(t('st.customer')) ?></th><th><?= e(t('st.document')) ?></th><th class="text-end"><?= e(t('st.qty')) ?></th>
    <th><?= e(t('st.status_label')) ?></th><th><?= e(t('st.deadline')) ?></th><?php if (can('stationery.pricing.view')): ?><th class="text-end"><?= e(t('st.price_ht')) ?></th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a class="st-num" href="<?= e(url('stationery/designs/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td>
      <td><?= e($r['customer_name']) ?></td>
      <td><div class="text-truncate" style="max-width:260px"><?= e($r['title']) ?></div><small class="text-body-secondary"><?= e($r['type_name']) ?></small></td>
      <td class="text-end"><?= number_format((int) $r['quantity'], 0, ',', ' ') ?></td>
      <td><?php $s = $r['status']; require __DIR__ . '/_status.php'; ?></td>
      <td><?php if ($r['deadline']): ?><span class="<?= $r['deadline'] < date('Y-m-d') && !in_array($r['status'], ['delivered', 'cancelled'], true) ? 'text-danger fw-semibold' : '' ?>"><?= e(format_date($r['deadline'])) ?></span><?php endif; ?></td>
      <?php if (can('stationery.pricing.view')): ?><td class="text-end"><?= (float) $r['price_ht'] > 0 ? e(money($r['price_ht'])) : '—' ?></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7"><div class="st-empty"><i class="bi bi-inbox"></i><?= e(t('st.none')) ?></div></td></tr><?php endif; ?>
  </tbody></table></div>
