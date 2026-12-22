<?php
/** Conception des cartes. @var array $rows @var array $waiting */
$title = t('nfc.menu.designer');
$sub = t('nfc.designer_sub');
$icon = 'bi-palette';
$actions = '<a class="btn btn-outline-primary" href="' . e(url('nfc/templates')) . '"><i class="bi bi-grid"></i> ' . e(t('nfc.menu.templates')) . '</a>';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php if ($waiting): ?>
<div class="qr-card"><h2><i class="bi bi-hourglass-split"></i> <?= e(t('nfc.waiting_design')) ?></h2>
  <div class="d-flex flex-wrap gap-2"><?php foreach ($waiting as $w): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('nfc/jobs/' . $w['id'], ['tab' => 'design'])) ?>"><?= e($w['number']) ?> · <?= e($w['customer_name']) ?> (<?= (int) $w['quantity'] ?>)</a><?php endforeach; ?></div>
</div>
<?php endif; ?>
<div class="qr-card"><div class="table-responsive"><table class="table table-hover align-middle qr-table mb-0">
  <thead><tr><th><?= e(t('nfc.number')) ?></th><th><?= e(t('nfc.customer')) ?></th><th><?= e(t('nfc.template')) ?></th><th><?= e(t('nfc.status')) ?></th><th><?= e(t('nfc.proof')) ?></th><th><?= e(t('nfc.check')) ?></th><th></th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
  <?php foreach ($rows as $d): $chk = json_decode((string) ($d['last_check'] ?? 'null'), true); ?>
    <tr><td><a class="qr-num" href="<?= e(url('nfc/jobs/' . $d['card_job_id'], ['tab' => 'design'])) ?>"><?= e($d['job_number']) ?></a><br><small class="text-secondary"><?= e($d['st_number']) ?> · V<?= (int) $d['st_version'] ?></small></td>
      <td><?= e($d['customer_name']) ?></td><td><?= e($d['template_name'] ?? '—') ?></td><td><?= nfc_badge('design', $d['status']) ?></td>
      <td><?= $d['proof_number'] ? e($d['proof_number']) : '—' ?></td>
      <td><?php if (!$chk): ?><span class="text-secondary">—</span><?php elseif ($chk['errors']): ?><span class="text-danger"><i class="bi bi-x-circle"></i> <?= (int) $chk['errors'] ?></span><?php else: ?><span class="text-success"><i class="bi bi-check-circle"></i></span><?php endif; ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('stationery/designs/' . $d['stationery_design_id'])) ?>"><i class="bi bi-brush"></i> <?= e(t('nfc.open_studio')) ?></a></td></tr>
  <?php endforeach; ?>
</tbody></table></div></div>
</div>
