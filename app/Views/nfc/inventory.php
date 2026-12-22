<?php
/** Stock de puces. @var array $summary @var array $batches @var array $chips @var array $tx @var array $f @var array $models @var array $suppliers @var array $blanks */
$title = t('nfc.menu.inventory');
$sub = t('nfc.inventory_sub');
$icon = 'bi-boxes';
require __DIR__ . '/_head.php';
$statuses = ['available', 'reserved', 'assigned', 'programmed', 'verified', 'defective', 'blocked'];
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3 mb-1">
  <?php foreach ($summary as $m): ?>
  <div class="col-md-4"><div class="qr-card h-100<?= $m['low'] ? ' border-warning' : '' ?>"><h2><i class="bi bi-cpu"></i> <?= e($m['code']) ?> <small class="text-secondary"><?= e(strtoupper($m['ic_type'])) ?> · <?= (int) $m['user_memory_bytes'] ?> o</small></h2>
    <div class="d-flex justify-content-between"><span><?= e(t('nfc.pos_stock')) ?></span><b><?= number_format((float) $m['stock_quantity'], 0, ',', ' ') ?></b></div>
    <div class="d-flex justify-content-between small"><span><?= e(t('nfc.min_stock')) ?></span><span><?= (int) $m['min_stock'] ?></span></div>
    <div class="d-flex justify-content-between small"><span><?= e(t('nfc.need')) ?></span><span><?= (int) $m['pending_need'] ?></span></div>
    <div class="d-flex flex-wrap gap-1 mt-2"><?php foreach ($m['by_status'] as $s => $n): ?><span class="small"><?= nfc_badge('chip', $s) ?> <?= (int) $n ?></span><?php endforeach; ?></div>
    <?php if ($m['low']): ?><div class="text-warning small mt-2"><i class="bi bi-exclamation-triangle"></i> <?= e(t('nfc.low_stock')) ?></div><?php endif; ?>
  </div></div>
  <?php endforeach; ?>
</div>
<div class="row g-3">
  <div class="col-xl-8">
    <div class="qr-card"><h2><i class="bi bi-box-seam"></i> <?= e(t('nfc.batches')) ?></h2>
      <div class="table-responsive"><table class="table table-sm align-middle qr-table mb-0"><thead><tr><th><?= e(t('nfc.number')) ?></th><th><?= e(t('nfc.chip')) ?></th><th><?= e(t('nfc.form_factor')) ?></th><th><?= e(t('nfc.received')) ?></th><th><?= e(t('nfc.registered')) ?></th><th><?= e(t('nfc.chip.available')) ?></th><th><?= e(t('nfc.unit_cost')) ?></th><th></th></tr></thead><tbody>
      <?php if (!$batches): ?><tr><td colspan="8" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
      <?php foreach ($batches as $b): ?>
        <tr class="<?= (int) $f['batch_id'] === (int) $b['id'] ? 'table-active' : '' ?>"><td><a class="qr-num" href="<?= e(url('nfc/inventory', ['batch_id' => $b['id']])) ?>"><?= e($b['number']) ?></a><br><small class="text-secondary"><?= e(format_date($b['received_at'])) ?> · <?= e($b['supplier_name'] ?? '—') ?></small></td>
          <td><?= e($b['chip_code']) ?></td><td><?= e(t('nfc.ff.' . $b['form_factor'])) ?><?= $b['card_material_name'] ? '<br><small>' . e($b['card_material_name']) . '</small>' : '' ?></td><td><?= (int) $b['quantity_received'] ?></td><td><?= (int) $b['registered'] ?></td><td><?= (int) $b['available'] ?></td><td><?= e(money($b['unit_cost'])) ?></td>
          <td><details><summary class="small"><?= e(t('nfc.add_uids')) ?></summary><form method="post" action="<?= e(url('nfc/inventory/batches/' . $b['id'] . '/uids')) ?>" class="mt-1"><?= csrf_field() ?><textarea class="form-control form-control-sm qr-mono" name="uids" rows="3" placeholder="04A1B2C3D4E5F6&#10;04:11:22:33:44:55:66"></textarea><button class="btn btn-sm btn-outline-primary mt-1"><?= e(t('nfc.import')) ?></button></form></details></td></tr>
      <?php endforeach; ?></tbody></table></div>
    </div>
    <div class="qr-card"><h2><i class="bi bi-cpu"></i> <?= e(t('nfc.chips')) ?></h2>
      <form class="row g-2 mb-2" method="get" action="<?= e(url('nfc/inventory')) ?>"><?= route_field('nfc/inventory') ?>
        <?php if ($f['batch_id']): ?><input type="hidden" name="batch_id" value="<?= (int) $f['batch_id'] ?>"><?php endif; ?>
        <div class="col-sm-5"><input class="form-control form-control-sm qr-mono" name="q" value="<?= e($f['q']) ?>" placeholder="UID"></div>
        <div class="col-sm-4"><select class="form-select form-select-sm" name="status"><option value=""><?= e(t('nfc.all')) ?></option><?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>"<?= $f['status'] === $s ? ' selected' : '' ?>><?= e(t('nfc.chip.' . $s)) ?></option><?php endforeach; ?></select></div>
        <div class="col-sm-3"><button class="btn btn-sm btn-primary w-100"><?= e(t('nfc.filter')) ?></button></div>
      </form>
      <div class="table-responsive nfc-log"><table class="table table-sm align-middle mb-0"><thead><tr><th>UID</th><th><?= e(t('nfc.chip')) ?></th><th><?= e(t('nfc.batch_h')) ?></th><th><?= e(t('nfc.status')) ?></th><th><?= e(t('nfc.via')) ?></th><th></th></tr></thead><tbody>
      <?php if (!$chips): ?><tr><td colspan="6" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
      <?php foreach ($chips as $ch): ?><tr><td class="qr-mono"><?= e($ch['uid']) ?><?= nfc_demo($ch['is_demo']) ?></td><td><?= e($ch['chip_code'] ?? '') ?><?= $ch['detected_model'] ? '<br><small class="text-secondary">' . e($ch['detected_model']) . '</small>' : '' ?></td><td><?= e($ch['batch_number'] ?? '—') ?></td><td><?= nfc_badge('chip', $ch['status']) ?></td><td class="small"><?= e(t('nfc.via.' . $ch['registered_via'])) ?></td>
        <td><form method="post" action="<?= e(url('nfc/inventory/chips/' . $ch['id'] . '/status')) ?>" class="d-flex gap-1"><?= csrf_field() ?>
          <select class="form-select form-select-sm" name="status" style="width:8rem"><?php foreach (['available', 'defective', 'blocked'] as $s): ?><option value="<?= e($s) ?>"<?= $ch['status'] === $s ? ' selected' : '' ?>><?= e(t('nfc.chip.' . $s)) ?></option><?php endforeach; ?></select>
          <input class="form-control form-control-sm" name="note" maxlength="200" placeholder="<?= e(t('nfc.note_opt')) ?>"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-check"></i></button></form></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="qr-card"><h2><i class="bi bi-box-arrow-in-down"></i> <?= e(t('nfc.receive_batch')) ?></h2>
      <form method="post" action="<?= e(url('nfc/inventory/batches')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-12"><label class="form-label small"><?= e(t('nfc.chip')) ?></label><select class="form-select form-select-sm" name="chip_model_id"><?php foreach ($models as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['code'] . ' — ' . $m['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small"><?= e(t('nfc.qty')) ?></label><input class="form-control form-control-sm" type="number" min="1" max="100000" name="quantity_received" required></div>
        <div class="col-6"><label class="form-label small"><?= e(t('nfc.unit_cost')) ?></label><input class="form-control form-control-sm" type="number" step="0.0001" min="0" name="unit_cost" required></div>
        <div class="col-6"><label class="form-label small"><?= e(t('nfc.form_factor')) ?></label><select class="form-select form-select-sm" name="form_factor"><?php foreach (['inlay', 'sticker', 'blank_card', 'coin', 'other'] as $ff): ?><option value="<?= e($ff) ?>"><?= e(t('nfc.ff.' . $ff)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small"><?= e(t('nfc.received')) ?></label><input class="form-control form-control-sm" type="date" name="received_at" value="<?= e(date('Y-m-d')) ?>"></div>
        <div class="col-12"><label class="form-label small"><?= e(t('nfc.blank_material')) ?></label><select class="form-select form-select-sm" name="card_material_id"><option value="">—</option><?php foreach ($blanks as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small"><?= e(t('nfc.supplier')) ?></label><select class="form-select form-select-sm" name="nfc_supplier_id"><option value="">—</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small"><?= e(t('nfc.supplier_lot')) ?></label><input class="form-control form-control-sm" name="supplier_lot" maxlength="80"></div>
        <div class="col-12"><label class="form-label small"><?= e(t('nfc.uids_opt')) ?></label><textarea class="form-control form-control-sm qr-mono" name="uids" rows="3"></textarea></div>
        <div class="col-12"><input class="form-control form-control-sm" name="notes" maxlength="300" placeholder="<?= e(t('nfc.notes')) ?>"></div>
        <div class="col-12"><button class="btn btn-sm btn-primary w-100"><?= e(t('nfc.receive')) ?></button></div>
      </form>
      <p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.receive_hint')) ?></p>
    </div>
    <div class="qr-card"><h2><i class="bi bi-arrow-left-right"></i> <?= e(t('nfc.movements')) ?></h2>
      <div class="nfc-log"><?php foreach ($tx as $t): ?><div class="nfc-issue small"><span class="badge text-bg-light"><?= e(t('nfc.tx.' . $t['kind'])) ?></span><span><?= e($t['chip_code']) ?> <?= (int) $t['quantity'] > 0 ? '+' : '' ?><?= (int) $t['quantity'] ?> <?= $t['uid'] ? '<span class="qr-mono">' . e($t['uid']) . '</span>' : '' ?> <?= e($t['job_number'] ?? '') ?><br><span class="text-secondary"><?= e(format_date($t['created_at'], true)) ?> · <?= e($t['full_name'] ?? '') ?></span></span></div><?php endforeach; ?>
      <?php if (!$tx): ?><p class="small text-secondary mb-0"><?= e(t('nfc.none')) ?></p><?php endif; ?></div>
    </div>
  </div>
</div>
</div>
