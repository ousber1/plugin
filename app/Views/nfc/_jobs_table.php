<?php /** @var array $rows */ ?>
<div class="table-responsive"><table class="table table-hover align-middle qr-table mb-0">
<thead><tr><th><?= e(t('nfc.number')) ?></th><th><?= e(t('nfc.customer')) ?></th><th><?= e(t('nfc.product')) ?></th><th><?= e(t('nfc.qty')) ?></th><th><?= e(t('nfc.stage_h')) ?></th><th><?= e(t('nfc.progress')) ?></th><th><?= e(t('nfc.deadline')) ?></th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
<?php foreach ($rows as $j): $pct = (int) $j['quantity'] > 0 ? min(100, (int) round((int) $j['done_units'] / (int) $j['quantity'] * 100)) : 0; ?>
  <tr>
    <td><a class="qr-num" href="<?= e(url('nfc/jobs/' . $j['id'])) ?>"><?= e($j['number']) ?></a><br><?= nfc_route($j['route']) ?></td>
    <td><?= e($j['customer_name']) ?><?php if ($j['so_number']): ?><br><small class="text-secondary"><?= e($j['so_number']) ?></small><?php endif; ?></td>
    <td><?= e($j['product_name']) ?></td>
    <td><?= (int) $j['quantity'] ?></td>
    <td><?= $j['status'] === 'open' ? nfc_stage($j['stage']) : nfc_badge('job', $j['status']) ?></td>
    <td><div class="nfc-progress" title="<?= (int) $j['done_units'] ?>/<?= (int) $j['quantity'] ?>"><div style="width:<?= $pct ?>%"></div></div><small class="text-secondary"><?= (int) $j['done_units'] ?>/<?= (int) $j['quantity'] ?></small></td>
    <td class="<?= $j['deadline'] && $j['deadline'] < date('Y-m-d') && $j['status'] === 'open' ? 'text-danger fw-semibold' : '' ?>"><?= e($j['deadline'] ? format_date($j['deadline']) : '—') ?></td>
  </tr>
<?php endforeach; ?>
</tbody></table></div>
