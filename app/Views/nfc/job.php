<?php
/**
 * Fiche d'une commande de cartes NFC.
 * @var array $j @var string $tab @var array $units @var ?array $design @var array $designVersions @var array $approvals @var array $templates
 * @var array $product @var array $assembly @var array $checks @var array $deliveries @var array $logs @var array $profiles @var ?string $next
 */
$title = $j['number'];
$sub = $j['customer_name'] . ' · ' . $j['product_name'] . ' · ' . $j['quantity'] . ' ' . t('nfc.cards');
$icon = 'bi-credit-card-2-front';
$actions = '';
if (!$j['sales_order_id'] && $j['status'] === 'open' && can('nfc.create')) {
    $actions .= '<form method="post" action="' . e(url('nfc/jobs/' . $j['id'] . '/order')) . '">' . csrf_field() . '<button class="btn btn-outline-primary"><i class="bi bi-receipt"></i> ' . e(t('nfc.create_order_btn')) . '</button></form>';
}
if (in_array($j['stage'], ['programming', 'qc'], true) && can('nfc.program')) {
    $actions .= '<a class="btn btn-primary" href="' . e(url('nfc/station', ['job' => $j['id']])) . '"><i class="bi bi-cpu"></i> ' . e(t('nfc.menu.station')) . '</a>';
}
require __DIR__ . '/_head.php';
$c = $j['counts'];
$state = \App\Services\Nfc\NfcQuality::state((int) $j['id']);
$tabs = ['overview' => 'bi-info-circle', 'units' => 'bi-credit-card', 'design' => 'bi-palette', 'production' => 'bi-gear', 'qc' => 'bi-clipboard-check', 'delivery' => 'bi-truck', 'logs' => 'bi-journal-text'];
$flow = $j['stages'];
$cur = array_search($j['stage'], $flow, true);
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="nfc-flow"><?= nfc_route($j['route']) ?>
  <?php foreach ($flow as $i => $s): ?><?= $i ? '<i class="bi bi-chevron-right"></i>' : '' ?><span class="<?= $j['status'] === 'open' && $i === $cur ? 'now' : ($cur !== false && $i < $cur || $j['status'] === 'completed' ? 'done' : '') ?>"><?= e(t('nfc.stage.' . $s)) ?></span><?php endforeach; ?>
  <?php if ($j['status'] !== 'open'): ?><?= nfc_badge('job', $j['status']) ?><?php endif; ?>
</div>
<?php if ($c['demo']): ?><div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-octagon"></i> <?= e(t('nfc.demo_units', ['n' => $c['demo']])) ?></div><?php endif; ?>
<ul class="nav nav-tabs mb-3">
  <?php foreach ($tabs as $tk => $ti): ?><li class="nav-item"><a class="nav-link<?= $tab === $tk ? ' active' : '' ?>" href="<?= e(url('nfc/jobs/' . $j['id'], $tk === 'overview' ? [] : ['tab' => $tk])) ?>"><i class="bi <?= e($ti) ?>"></i> <?= e(t('nfc.tab.' . $tk)) ?></a></li><?php endforeach; ?>
</ul>

<?php if ($tab === 'overview'): ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="qr-card"><h2><i class="bi bi-info-circle"></i> <?= e(t('nfc.details')) ?></h2>
      <dl class="row mb-0 small">
        <dt class="col-sm-4"><?= e(t('nfc.customer')) ?></dt><dd class="col-sm-8"><a href="<?= e(url('customers/' . $j['customer_id'])) ?>"><?= e($j['customer_name']) ?></a> <?= e($j['customer_phone'] ?? '') ?></dd>
        <dt class="col-sm-4"><?= e(t('nfc.product')) ?></dt><dd class="col-sm-8"><?= e($j['product_name']) ?> · <?= e($product['chip_code']) ?> (<?= e(strtoupper($product['ic_type'])) ?>) · <?= e($product['material_name']) ?></dd>
        <dt class="col-sm-4"><?= e(t('nfc.profile')) ?></dt><dd class="col-sm-8"><a href="<?= e(url('nfc/profiles/' . $j['profile_id'])) ?>"><?= e($j['profile_number'] . ' — ' . $j['profile_name']) ?></a> <?= nfc_badge('pstatus', $j['profile_status']) ?></dd>
        <dt class="col-sm-4"><?= e(t('nfc.finishings')) ?></dt><dd class="col-sm-8"><?= e($j['finishings'] ? implode(', ', $j['finishings']) : '—') ?></dd>
        <dt class="col-sm-4"><?= e(t('nfc.deadline')) ?></dt><dd class="col-sm-8"><?= e($j['deadline'] ? format_date($j['deadline']) : '—') ?></dd>
        <dt class="col-sm-4"><?= e(t('nfc.pos_links')) ?></dt><dd class="col-sm-8">
          <?= $j['sales_order_id'] ? '<a href="' . e(url('sales-orders/' . $j['sales_order_id'])) . '">' . e($j['so_number']) . '</a>' : '—' ?>
          <?= $j['production_order_id'] ? ' · <a href="' . e(url('production/' . $j['production_order_id'])) . '">' . e($j['po_number']) . '</a> (' . e($j['po_status']) . ')' : '' ?></dd>
        <?php if ($j['notes']): ?><dt class="col-sm-4"><?= e(t('nfc.notes')) ?></dt><dd class="col-sm-8"><?= nl2br(e($j['notes'])) ?></dd><?php endif; ?>
      </dl>
    </div>
    <div class="qr-card"><h2><i class="bi bi-bar-chart-steps"></i> <?= e(t('nfc.units_state')) ?></h2>
      <div class="qr-kpis mb-0">
        <?php foreach (['pending' => '#6c757d', 'verified' => '#0d6efd', 'qc_passed' => '#198754', 'qc_failed' => '#dc3545', 'defective' => '#dc3545', 'delivered' => '#20c997'] as $s => $col): ?>
          <div class="qr-kpi" style="--k:<?= e($col) ?>"><small><?= e(t('nfc.unit.' . $s)) ?></small><b><?= (int) $c[$s] ?></b></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <?php if ($j['status'] === 'open' && can('nfc.production')): ?>
    <div class="qr-card"><h2><i class="bi bi-skip-forward"></i> <?= e(t('nfc.next_stage')) ?></h2>
      <?php if ($next): ?>
        <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/advance')) ?>" class="mb-2"><?= csrf_field() ?><input type="hidden" name="stage" value="<?= e($next) ?>">
          <input class="form-control form-control-sm mb-2" name="note" maxlength="200" placeholder="<?= e(t('nfc.note_opt')) ?>">
          <button class="btn btn-primary w-100"><i class="bi bi-arrow-right-circle"></i> <?= e(t('nfc.go_to', ['s' => t('nfc.stage.' . $next)])) ?></button></form>
      <?php elseif ($j['stage'] === 'ready'): ?><p class="small mb-2"><?= e(t('nfc.ready_hint')) ?> <a href="<?= e(url('nfc/jobs/' . $j['id'], ['tab' => 'delivery'])) ?>"><?= e(t('nfc.tab.delivery')) ?></a></p><?php endif; ?>
      <?php if ($cur > 0): ?>
        <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/advance')) ?>" class="d-flex gap-2"><?= csrf_field() ?>
          <select class="form-select form-select-sm" name="stage"><?php foreach (array_slice($flow, 0, (int) $cur) as $s): ?><option value="<?= e($s) ?>"><?= e(t('nfc.stage.' . $s)) ?></option><?php endforeach; ?></select>
          <input class="form-control form-control-sm" name="note" maxlength="200" placeholder="<?= e(t('nfc.rework_reason')) ?>" required>
          <button class="btn btn-sm btn-outline-warning text-nowrap"><i class="bi bi-arrow-counterclockwise"></i> <?= e(t('nfc.rework')) ?></button></form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($j['cost'] && can('nfc.analytics')): ?>
    <div class="qr-card"><h2><i class="bi bi-calculator"></i> <?= e(t('nfc.costing')) ?></h2>
      <table class="table table-sm nfc-cost mb-0"><tbody>
        <?php foreach ($j['cost']['lines'] as $l): ?><tr><td><?= e(t('nfc.cost.' . $l['key'])) ?><br><small class="text-secondary"><?= e($l['detail']) ?></small></td><td><?= e(money($l['amount'])) ?></td></tr><?php endforeach; ?>
        <tr class="fw-semibold"><td><?= e(t('nfc.q.cost')) ?></td><td><?= e(money($j['cost']['total_cost'])) ?></td></tr>
        <tr class="fw-semibold"><td><?= e(t('nfc.q.price')) ?></td><td><?= e(money($j['cost']['total_price'])) ?></td></tr>
        <tr class="text-success fw-semibold"><td><?= e(t('nfc.q.profit')) ?> (<?= e((string) $j['cost']['gross_margin']) ?> %)</td><td><?= e(money($j['cost']['gross_profit'])) ?></td></tr>
      </tbody></table>
    </div>
    <?php endif; ?>
    <?php if ($j['status'] === 'open' && can('nfc.production')): ?>
    <details class="qr-card"><summary class="text-danger"><i class="bi bi-x-circle"></i> <?= e(t('nfc.cancel_job')) ?></summary>
      <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/cancel')) ?>" class="mt-2"><?= csrf_field() ?>
        <input class="form-control form-control-sm mb-2" name="reason" required maxlength="200" placeholder="<?= e(t('nfc.reason')) ?>">
        <button class="btn btn-sm btn-danger" onclick="return confirm(<?= e(json_encode(t('nfc.confirm'))) ?>)"><?= e(t('nfc.cancel_job')) ?></button></form>
    </details>
    <?php endif; ?>
  </div>
</div>

<?php elseif ($tab === 'units'): ?>
<div class="qr-card"><h2><i class="bi bi-credit-card"></i> <?= e(t('nfc.tab.units')) ?></h2>
  <div class="table-responsive"><table class="table table-sm align-middle qr-table">
    <thead><tr><th>#</th><th><?= e(t('nfc.profile')) ?></th><th>UID</th><th><?= e(t('nfc.status')) ?></th><th><?= e(t('nfc.attempts')) ?></th><th><?= e(t('nfc.qc_missing')) ?></th><th></th></tr></thead><tbody>
    <?php foreach ($units as $u): $miss = \App\Services\Nfc\NfcQuality::missing($u, $state); ?>
      <tr><td><?= (int) $u['unit_no'] ?></td><td><?= e($u['profile_number'] . ' — ' . $u['profile_name']) ?></td><td class="qr-mono"><?= e($u['uid'] ?? '—') ?></td>
        <td><?= nfc_badge('unit', $u['status']) ?><?= nfc_demo($u['is_demo']) ?></td><td><?= (int) $u['attempts'] ?></td>
        <td class="small"><?= in_array($u['status'], ['qc_passed', 'delivered'], true) ? '<i class="bi bi-check-circle text-success"></i>' : e(implode(', ', array_map(static fn($m) => t('nfc.qcm.' . $m), $miss))) ?></td>
        <td class="text-end text-nowrap">
          <?php if (in_array($u['status'], ['programmed', 'verified', 'qc_failed'], true) && can('nfc.program') && $j['status'] === 'open'): ?>
            <form method="post" action="<?= e(url('nfc/units/' . $u['id'] . '/reprogram')) ?>" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('nfc.reprogram')) ?>"><i class="bi bi-arrow-repeat"></i></button></form>
          <?php endif; ?>
          <?php if (!in_array($u['status'], ['defective', 'delivered', 'revoked'], true) && can('nfc.qc') && $j['status'] === 'open'): ?>
            <form method="post" action="<?= e(url('nfc/units/' . $u['id'] . '/defective')) ?>" class="d-inline" onsubmit="const r=prompt(<?= e(json_encode(t('nfc.reason'))) ?>);if(!r)return false;this.reason.value=r;"><?= csrf_field() ?><input type="hidden" name="reason"><button class="btn btn-sm btn-outline-danger" title="<?= e(t('nfc.mark_defective')) ?>"><i class="bi bi-x-octagon"></i></button></form>
          <?php endif; ?>
        </td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php if ($j['status'] === 'open' && can('nfc.profiles') && count($profiles) > 1): ?>
<div class="qr-card"><h2><i class="bi bi-people"></i> <?= e(t('nfc.team_cards')) ?></h2><p class="small text-secondary"><?= e(t('nfc.team_hint')) ?></p>
  <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/profile')) ?>" class="row g-2"><?= csrf_field() ?>
    <div class="col-md-4"><input class="form-control form-control-sm" name="units" placeholder="1, 2, 5" required></div>
    <div class="col-md-5"><select class="form-select form-select-sm" name="profile_id"><?php foreach ($profiles as $p): if ($p['status'] === 'revoked') { continue; } ?><option value="<?= (int) $p['id'] ?>"><?= e($p['number'] . ' — ' . $p['full_name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><button class="btn btn-sm btn-primary w-100"><?= e(t('nfc.assign')) ?></button></div>
  </form></div>
<?php endif; ?>

<?php elseif ($tab === 'design'): ?>
<?php require __DIR__ . '/_job_design.php'; ?>

<?php elseif ($tab === 'production'): ?>
<div class="row g-3">
  <div class="col-lg-5">
    <?php if ($j['status'] === 'open' && can('nfc.production')): ?>
    <div class="qr-card"><h2><i class="bi bi-tools"></i> <?= e(t('nfc.record_step')) ?></h2>
      <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/assembly')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-12"><label class="form-label small"><?= e(t('nfc.stage_h')) ?></label><select class="form-select form-select-sm" name="stage">
          <?php foreach (array_intersect($flow, ['material_prep', 'printing', 'personalization', 'embedding', 'finishing']) as $s): ?><option value="<?= e($s) ?>"<?= $s === $j['stage'] ? ' selected' : '' ?>><?= e(t('nfc.stage.' . $s)) ?></option><?php endforeach; ?></select></div>
        <div class="col-4"><label class="form-label small"><?= e(t('nfc.qty_done')) ?></label><input class="form-control form-control-sm" type="number" min="0" name="qty_done" value="0"></div>
        <div class="col-4"><label class="form-label small"><?= e(t('nfc.qty_defective')) ?></label><input class="form-control form-control-sm" type="number" min="0" name="qty_defective" value="0"></div>
        <div class="col-4"><label class="form-label small"><?= e(t('nfc.waste')) ?></label><input class="form-control form-control-sm" type="number" min="0" name="waste_qty" value="0"></div>
        <div class="col-4"><label class="form-label small"><?= e(t('nfc.minutes')) ?></label><input class="form-control form-control-sm" type="number" min="0" name="minutes" value="0"></div>
        <div class="col-8"><label class="form-label small"><?= e(t('nfc.notes')) ?></label><input class="form-control form-control-sm" name="notes" maxlength="500"></div>
        <div class="col-12"><button class="btn btn-sm btn-primary"><i class="bi bi-plus"></i> <?= e(t('nfc.save')) ?></button></div>
      </form>
      <p class="qr-note small mt-2 mb-0"><?= e(t('nfc.assembly_note')) ?></p>
    </div>
    <?php endif; ?>
    <?php if ($design && $design['approved_version_id']): ?><a class="btn btn-outline-primary w-100 mb-3" href="<?= e(url('nfc/jobs/' . $j['id'] . '/print.pdf')) ?>" target="_blank"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('nfc.print_pdf')) ?></a><?php endif; ?>
  </div>
  <div class="col-lg-7"><div class="qr-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('nfc.history')) ?></h2>
    <table class="table table-sm"><thead><tr><th><?= e(t('nfc.date')) ?></th><th><?= e(t('nfc.stage_h')) ?></th><th><?= e(t('nfc.qty_done')) ?></th><th><?= e(t('nfc.qty_defective')) ?></th><th><?= e(t('nfc.minutes')) ?></th><th><?= e(t('nfc.operator')) ?></th></tr></thead><tbody>
    <?php if (!$assembly): ?><tr><td colspan="6" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
    <?php foreach ($assembly as $a): ?><tr><td><?= e(format_date($a['created_at'], true)) ?></td><td><?= e(t('nfc.stage.' . $a['stage'])) ?></td><td><?= (int) $a['qty_done'] ?></td><td><?= (int) $a['qty_defective'] ?></td><td><?= (int) $a['minutes'] ?></td><td><?= e($a['full_name'] ?? '') ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
</div>

<?php elseif ($tab === 'qc'): ?>
<div class="row g-3">
  <div class="col-lg-5">
    <?php if ($j['status'] === 'open' && can('nfc.qc')): ?>
    <div class="qr-card"><h2><i class="bi bi-phone"></i> <?= e(t('nfc.manual_check')) ?></h2>
      <p class="small text-secondary"><?= e(t('nfc.manual_hint')) ?></p>
      <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/qc')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-6"><select class="form-select form-select-sm" name="check_type"><?php foreach (\App\Services\Nfc\NfcQuality::MANUAL as $t): ?><option value="<?= e($t) ?>"><?= e(t('nfc.qcm.' . $t)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><select class="form-select form-select-sm" name="unit_id"><option value=""><?= e(t('nfc.whole_job')) ?></option><?php foreach ($units as $u): if ((int) $u['is_demo']) { continue; } ?><option value="<?= (int) $u['id'] ?>">#<?= (int) $u['unit_no'] ?> <?= e($u['uid'] ?? '') ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><input class="form-control form-control-sm" name="evidence" maxlength="300" placeholder="<?= e(t('nfc.evidence')) ?>"></div>
        <div class="col-6"><button class="btn btn-sm btn-success w-100" name="result" value="pass"><i class="bi bi-check-lg"></i> <?= e(t('nfc.pass')) ?></button></div>
        <div class="col-6"><button class="btn btn-sm btn-outline-danger w-100" name="result" value="fail"><i class="bi bi-x-lg"></i> <?= e(t('nfc.fail')) ?></button></div>
      </form>
    </div>
    <div class="qr-card"><h2><i class="bi bi-clipboard-check"></i> <?= e(t('nfc.validate_units')) ?></h2>
      <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/qc/pass')) ?>"><?= csrf_field() ?>
        <div class="nfc-log mb-2"><?php foreach ($units as $u): if (!in_array($u['status'], ['verified', 'qc_failed'], true) || (int) $u['is_demo']) { continue; } ?>
          <label class="form-check"><input class="form-check-input" type="checkbox" name="units[]" value="<?= (int) $u['id'] ?>" checked> #<?= (int) $u['unit_no'] ?> <span class="qr-mono"><?= e($u['uid'] ?? '') ?></span></label>
        <?php endforeach; ?></div>
        <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="physical_ok" value="1" required> <?= e(t('nfc.physical_ok')) ?></label>
        <input class="form-control form-control-sm mb-2" name="evidence" maxlength="300" placeholder="<?= e(t('nfc.evidence')) ?>">
        <button class="btn btn-sm btn-success w-100"><?= e(t('nfc.validate_units')) ?></button>
      </form>
    </div>
    <?php endif; ?>
  </div>
  <div class="col-lg-7"><div class="qr-card"><h2><i class="bi bi-list-check"></i> <?= e(t('nfc.history')) ?></h2>
    <div class="table-responsive nfc-log"><table class="table table-sm"><thead><tr><th><?= e(t('nfc.date')) ?></th><th>#</th><th><?= e(t('nfc.check')) ?></th><th><?= e(t('nfc.result')) ?></th><th><?= e(t('nfc.evidence')) ?></th><th><?= e(t('nfc.operator')) ?></th></tr></thead><tbody>
    <?php if (!$checks): ?><tr><td colspan="6" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
    <?php foreach ($checks as $q): ?><tr><td class="text-nowrap"><?= e(format_date($q['created_at'], true)) ?></td><td><?= $q['unit_no'] ? (int) $q['unit_no'] : '—' ?></td><td><?= e(t('nfc.qcm.' . $q['check_type'])) ?><?= (int) $q['is_automatic'] ? ' <i class="bi bi-robot text-secondary" title="' . e(t('nfc.automatic')) . '"></i>' : '' ?></td><td><?= nfc_badge('res', $q['result']) ?></td><td class="small"><?= e($q['evidence'] ?? '') ?></td><td><?= e($q['full_name'] ?? '') ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div></div>
</div>

<?php elseif ($tab === 'delivery'): ?>
<div class="row g-3">
  <div class="col-lg-5">
    <?php if ($j['stage'] === 'ready' && $j['status'] === 'open' && can('nfc.production')): ?>
    <div class="qr-card"><h2><i class="bi bi-truck"></i> <?= e(t('nfc.deliver')) ?></h2>
      <p class="small"><?= e(t('nfc.deliver_count', ['n' => $c['qc_passed']])) ?></p>
      <form method="post" action="<?= e(url('nfc/jobs/' . $j['id'] . '/deliver')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-6"><select class="form-select form-select-sm" name="method"><?php foreach (['pickup', 'courier', 'shipping'] as $m): ?><option value="<?= e($m) ?>"><?= e(t('nfc.method.' . $m)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><input class="form-control form-control-sm" name="recipient" maxlength="150" placeholder="<?= e(t('nfc.recipient')) ?>"></div>
        <div class="col-12"><input class="form-control form-control-sm" name="notes" maxlength="300" placeholder="<?= e(t('nfc.notes')) ?>"></div>
        <input type="hidden" name="activate" value="0">
        <label class="form-check col-12"><input class="form-check-input" type="checkbox" name="activate" value="1" checked> <?= e(t('nfc.activate_profile')) ?></label>
        <?php if ($j['sales_order_id']): ?><label class="form-check col-12"><input class="form-check-input" type="checkbox" name="delivery_note" value="1" checked> <?= e(t('nfc.make_delivery_note')) ?></label><?php endif; ?>
        <div class="col-12"><button class="btn btn-success w-100"><i class="bi bi-check2-all"></i> <?= e(t('nfc.deliver')) ?></button></div>
      </form>
    </div>
    <?php else: ?><div class="qr-note"><?= e(t('nfc.deliver_locked')) ?></div><?php endif; ?>
  </div>
  <div class="col-lg-7"><div class="qr-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('nfc.history')) ?></h2>
    <table class="table table-sm"><thead><tr><th><?= e(t('nfc.date')) ?></th><th><?= e(t('nfc.method_h')) ?></th><th><?= e(t('nfc.qty')) ?></th><th><?= e(t('nfc.delivery_note')) ?></th><th><?= e(t('nfc.operator')) ?></th></tr></thead><tbody>
    <?php if (!$deliveries): ?><tr><td colspan="5" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
    <?php foreach ($deliveries as $d): ?><tr><td><?= e(format_date($d['created_at'], true)) ?></td><td><?= e(t('nfc.method.' . $d['method'])) ?></td><td><?= (int) ($d['quantity'] ?? 0) ?></td><td><?= e($d['delivery_number'] ?? '—') ?></td><td><?= e($d['full_name'] ?? '') ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
</div>

<?php else: ?>
<div class="qr-card"><h2><i class="bi bi-journal-text"></i> <?= e(t('nfc.prog_logs')) ?></h2>
  <div class="table-responsive nfc-log"><table class="table table-sm"><thead><tr><th><?= e(t('nfc.date')) ?></th><th>#</th><th><?= e(t('nfc.step')) ?></th><th><?= e(t('nfc.result')) ?></th><th>UID</th><th><?= e(t('nfc.chip')) ?></th><th><?= e(t('nfc.reader')) ?></th><th><?= e(t('nfc.message')) ?></th></tr></thead><tbody>
  <?php if (!$logs): ?><tr><td colspan="8" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
  <?php foreach ($logs as $l): ?><tr class="<?= $l['result'] === 'failure' ? 'bad' : '' ?>"><td class="text-nowrap"><?= e(format_date($l['created_at'], true)) ?></td><td><?= $l['unit_no'] ? (int) $l['unit_no'] : '—' ?></td><td><?= e(t('nfc.step.' . $l['step'])) ?></td>
    <td><?= nfc_badge('res', $l['result']) ?> <?= e($l['error_code'] ?? '') ?><?= nfc_demo($l['is_demo']) ?></td><td class="qr-mono"><?= e($l['uid'] ?? '') ?></td><td><?= e($l['detected_model'] ?? '') ?></td><td><?= e($l['reader_name']) ?></td><td class="small"><?= e($l['message'] ?? '') ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; ?>
</div>
