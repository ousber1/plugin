<?php
/**
 * Fiche d'un QR. @var array $q @var ?string $preview @var array $redirects @var array $versions @var array $activity @var ?array $stats
 * @var array $customers @var array $products @var array $orders @var array $items @var array $campaigns @var array $designs
 * @var string $tab @var string $from @var string $to
 */
use App\Services\Qr\QrPayload;

$title = $q['number'] . ' — ' . $q['name'];
$sub = t('qr.type.' . $q['qr_type']) . ' · ' . t('qr.mode.' . $q['mode']);
$icon = QrPayload::TYPES[$q['qr_type']]['icon'] ?? 'bi-qr-code';
$actions = (can('qr.edit') && $q['status'] !== 'archived' ? '<a class="btn btn-primary" href="' . e(url('qr/codes/' . $q['id'] . '/edit')) . '"><i class="bi bi-vector-pen"></i> ' . e(t('qr.edit')) . '</a>' : '');
require __DIR__ . '/_head.php';
$dyn = $q['mode'] === 'dynamic';
$v = $q['verify'];
$tabs = ['overview' => ['bi-card-text', t('qr.tab.overview')]];
if ($dyn) {
    $tabs['dynamic'] = ['bi-arrow-repeat', t('qr.tab.dynamic')];
    if ($stats !== null) {
        $tabs['analytics'] = ['bi-graph-up', t('qr.tab.analytics')];
    }
}
$tabs['links'] = ['bi-diagram-3', t('qr.tab.links')];
$tabs['history'] = ['bi-clock-history', t('qr.tab.history')];
if (!isset($tabs[$tab])) {
    $tab = 'overview';
}
$r = $q;
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="mb-3 d-flex flex-wrap gap-2 align-items-center"><?php require __DIR__ . '/_status.php'; ?>
  <?php if ($q['campaign_name']): ?><a class="badge text-bg-light border text-decoration-none" href="<?= e(url('qr/campaigns/' . $q['campaign_id'])) ?>"><i class="bi bi-megaphone"></i> <?= e($q['campaign_name']) ?></a><?php endif; ?>
  <?php if ($q['batch_number']): ?><a class="badge text-bg-light border text-decoration-none" href="<?= e(url('qr/bulk/' . $q['bulk_batch_id'])) ?>"><i class="bi bi-stack"></i> <?= e($q['batch_number']) ?></a><?php endif; ?>
</div>
<ul class="nav nav-tabs mb-3" role="tablist">
  <?php foreach ($tabs as $k => [$ic, $lbl]): ?><li class="nav-item"><a class="nav-link<?= $tab === $k ? ' active' : '' ?>" href="<?= e(url('qr/codes/' . $q['id'], ['tab' => $k])) ?>"><i class="bi <?= $ic ?>"></i> <?= e($lbl) ?></a></li><?php endforeach; ?>
</ul>

<?php if ($tab === 'overview'): ?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="qr-card"><div class="qr-preview-box"><?= $preview ?: '<span class="text-danger small">' . e(t('qr.err.capacity')) . '</span>' ?></div>
      <div class="qr-dims mt-2"><div><small><?= e(t('qr.dim.qr')) ?></small><b><?= e(number_fr($q['design']['size_mm'], 1)) ?> mm</b></div><div><small><?= e(t('qr.f.ecc')) ?></small><b><?= e($q['design']['ecc']) ?></b></div><div><small><?= e(t('qr.f.dpi')) ?></small><b><?= (int) $q['design']['dpi'] ?></b></div></div>
      <?php if (can('qr.export')): ?>
        <?php if ($q['ready']): ?>
          <div class="btn-group w-100 mb-2">
            <?php foreach (['svg' => 'bi-filetype-svg', 'png' => 'bi-filetype-png', 'pdf' => 'bi-filetype-pdf'] as $fm => $ic): ?><a class="btn btn-success" href="<?= e(url('qr/codes/' . $q['id'] . '/export', ['f' => $fm])) ?>"><i class="bi <?= $ic ?>"></i> <?= strtoupper($fm) ?></a><?php endforeach; ?>
          </div>
          <div class="d-flex gap-2"><a class="btn btn-sm btn-outline-secondary flex-fill" href="<?= e(url('qr/codes/' . $q['id'] . '/export', ['f' => 'pdf', 'marks' => '1'])) ?>"><i class="bi bi-scissors"></i> <?= e(t('qr.pdf_marks')) ?></a>
            <a class="btn btn-sm btn-outline-secondary flex-fill" href="<?= e(url('qr/sheet', ['id' => $q['id']])) ?>"><i class="bi bi-grid-3x3"></i> <?= e(t('qr.menu.sheet')) ?></a></div>
        <?php else: ?>
          <div class="alert alert-warning small py-2 mb-2"><i class="bi bi-exclamation-triangle"></i> <?= e(t('qr.export_blocked')) ?></div>
          <a class="btn btn-sm btn-outline-secondary w-100" href="<?= e(url('qr/codes/' . $q['id'] . '/export', ['f' => 'png', 'draft' => '1'])) ?>"><i class="bi bi-file-earmark-image"></i> <?= e(t('qr.draft_png')) ?></a>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="qr-card"><h2><i class="bi bi-upc-scan"></i> <?= e(t('qr.scan_test')) ?>
      <form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/verify')) ?>" class="ms-auto"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat"></i> <?= e(t('qr.rerun_test')) ?></button></form></h2>
      <div class="qr-verify <?= $q['ready'] ? 'ok' : ($v ? 'ko' : 'none') ?> mb-2">
        <?php if ($q['ready']): ?><i class="bi bi-patch-check-fill text-success"></i> <?= e(t('qr.verify_ok')) ?>
        <?php elseif ($v && $q['verify_status'] !== 'none'): ?><i class="bi bi-x-octagon-fill text-danger"></i> <?= e(t('qr.verify_fail')) ?>
        <?php else: ?><i class="bi bi-hourglass"></i> <?= e(t('qr.verify_pending')) ?><?php endif; ?>
      </div>
      <?php if ($v): ?>
        <dl class="qr-dl">
          <dt><?= e(t('qr.verified_at')) ?></dt><dd><?= e(format_date($q['verified_at'], true)) ?></dd>
          <dt><?= e(t('qr.engine')) ?></dt><dd><?= e($v['decode']['engine'] ?? '—') ?> · <?= (int) ($v['decode']['ms'] ?? 0) ?> ms</dd>
          <dt><?= e(t('qr.passes')) ?></dt><dd><?php foreach ($v['decode']['passes'] ?? [] as $p): ?><span class="badge <?= $p['ok'] ? 'text-bg-success' : 'text-bg-danger' ?> me-1"><?= e(t('qr.pass.' . $p['name'])) ?> (<?= (int) $p['px'] ?> px/module) <?= $p['ok'] ? '✓' : '✗' ?></span><?php endforeach; ?></dd>
          <?php if (!empty($v['errors'])): ?><dt><?= e(t('qr.blocking')) ?></dt><dd><?= e(implode(' · ', array_map(static fn($c) => t('qr.chk.' . $c), $v['errors']))) ?></dd><?php endif; ?>
          <?php if (!empty($v['warnings'])): ?><dt><?= e(t('qr.warnings')) ?></dt><dd><?= e(implode(' · ', array_map(static fn($c) => t('qr.chk.' . $c), $v['warnings']))) ?></dd><?php endif; ?>
        </dl>
      <?php endif; ?>
      <p class="small text-body-secondary mb-0 mt-2"><i class="bi bi-info-circle"></i> <?= e(t('qr.preview_disclaimer')) ?></p>
    </div>
    <div class="qr-card"><h2><i class="bi bi-input-cursor-text"></i> <?= e(t('qr.sec.content')) ?></h2>
      <dl class="qr-dl">
        <dt><?= e(t('qr.summary')) ?></dt><dd dir="auto"><?= e($q['summary']) ?></dd>
        <?php if ($dyn): ?>
          <dt><?= e(t('qr.dynamic_address')) ?></dt><dd><code dir="ltr"><?= e($q['redirect_url']) ?></code></dd>
          <dt><?= e(t('qr.destination')) ?></dt><dd><a href="<?= e($q['destination']) ?>" target="_blank" rel="noopener noreferrer" dir="ltr" class="text-break"><?= e($q['destination']) ?></a></dd>
          <dt><?= e(t('qr.col.scans')) ?></dt><dd><?= number_format((int) $q['scan_count'], 0, ',', ' ') ?><?= $q['last_scan_at'] ? ' · ' . e(t('qr.last_scan')) . ' ' . e(format_date($q['last_scan_at'], true)) : '' ?></dd>
        <?php endif; ?>
        <dt><?= e(t('qr.encoded')) ?></dt><dd><div class="qr-mono" dir="ltr"><?= e($q['payload']) ?></div></dd>
        <dt><?= e(t('qr.created')) ?></dt><dd><?= e(format_date($q['created_at'], true)) ?></dd>
      </dl>
      <?php if ($dyn): ?><div class="qr-note mt-2"><i class="bi bi-wifi"></i> <?= e(t('qr.dynamic_online')) ?></div><?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-lightning"></i> <?= e(t('qr.actions')) ?></h2>
      <div class="d-flex flex-wrap gap-2">
        <?php if (can('qr.create')): ?><form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm"><i class="bi bi-copy"></i> <?= e(t('qr.duplicate')) ?></button></form><?php endif; ?>
        <?php if (can('qr.templates.manage')): ?><button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#qrTplForm"><i class="bi bi-collection"></i> <?= e(t('qr.save_template')) ?></button><?php endif; ?>
        <?php if (can('qr.edit')): ?><form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/archive')) ?>"><?= csrf_field() ?><input type="hidden" name="restore" value="<?= $q['status'] === 'archived' ? '1' : '0' ?>"><button class="btn btn-outline-secondary btn-sm"><i class="bi bi-archive"></i> <?= e(t($q['status'] === 'archived' ? 'qr.restore' : 'qr.archive')) ?></button></form><?php endif; ?>
        <?php if (can('qr.delete')): ?><form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('qr.confirm_delete'))) ?>)"><?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> <?= e(t('qr.delete')) ?></button></form><?php endif; ?>
      </div>
      <?php if (can('qr.templates.manage')): ?>
      <form id="qrTplForm" class="collapse mt-3 row g-2" method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/template')) ?>"><?= csrf_field() ?>
        <div class="col-md-6"><label class="form-label small" for="tpl-name"><?= e(t('qr.template_name')) ?></label><input class="form-control" id="tpl-name" name="name" required maxlength="150" value="<?= e($q['name']) ?>"></div>
        <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="with_customer" value="1" id="tpl-cust" <?= $q['customer_id'] ? 'checked' : '' ?>><label class="form-check-label small" for="tpl-cust"><?= e(t('qr.template_customer')) ?></label></div></div>
        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100"><?= e(t('qr.save')) ?></button></div>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php elseif ($tab === 'dynamic'): ?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="qr-card"><h2><i class="bi bi-signpost-split"></i> <?= e(t('qr.destination')) ?></h2>
      <p class="small text-body-secondary"><?= e(t('qr.destination_help')) ?></p>
      <?php if (can('qr.dynamic.manage')): ?>
      <form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/destination')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-12"><label class="form-label small" for="dst"><?= e(t('qr.new_destination')) ?></label><input class="form-control" id="dst" name="destination" type="url" required dir="ltr" value="<?= e($q['destination']) ?>"></div>
        <div class="col-12"><label class="form-label small" for="dst-note"><?= e(t('qr.note')) ?></label><input class="form-control" id="dst-note" name="note" maxlength="255"></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('qr.update_destination')) ?></button></div>
      </form>
      <?php else: ?><p class="mb-0"><a href="<?= e($q['destination']) ?>" target="_blank" rel="noopener noreferrer" dir="ltr"><?= e($q['destination']) ?></a></p><?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-power"></i> <?= e(t('qr.activation')) ?></h2>
      <p class="mb-2"><?= (int) $q['is_active'] ? '<span class="badge text-bg-success">' . e(t('qr.st.active')) . '</span>' : '<span class="badge text-bg-danger">' . e(t('qr.st.inactive')) . '</span>' ?></p>
      <?php if (can('qr.dynamic.manage')): ?><form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/active')) ?>"><?= csrf_field() ?><input type="hidden" name="on" value="<?= (int) $q['is_active'] ? '0' : '1' ?>">
        <button class="btn <?= (int) $q['is_active'] ? 'btn-outline-danger' : 'btn-success' ?>"><i class="bi bi-power"></i> <?= e(t((int) $q['is_active'] ? 'qr.deactivate' : 'qr.activate')) ?></button></form><?php endif; ?>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="qr-card"><h2><i class="bi bi-calendar-range"></i> <?= e(t('qr.access')) ?></h2>
      <?php if (can('qr.dynamic.manage')): ?>
      <form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/access')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-md-6"><label class="form-label small" for="acc-s"><?= e(t('qr.f.starts_at')) ?></label><input class="form-control" type="datetime-local" id="acc-s" name="starts_at" value="<?= $q['starts_at'] ? e(date('Y-m-d\TH:i', strtotime((string) $q['starts_at']))) : '' ?>"></div>
        <div class="col-md-6"><label class="form-label small" for="acc-e"><?= e(t('qr.f.expires_at')) ?></label><input class="form-control" type="datetime-local" id="acc-e" name="expires_at" value="<?= $q['expires_at'] ? e(date('Y-m-d\TH:i', strtotime((string) $q['expires_at']))) : '' ?>"></div>
        <div class="col-md-8"><label class="form-label small" for="acc-p"><?= e(t('qr.f.password')) ?> <?= $q['password_hash'] ? '<span class="badge text-bg-warning">' . e(t('qr.password_set')) . '</span>' : '' ?></label><input class="form-control" type="password" id="acc-p" name="password" minlength="4" maxlength="64" autocomplete="new-password" placeholder="<?= e(t('qr.password_ph')) ?>"></div>
        <div class="col-md-4 d-flex align-items-end"><?php if ($q['password_hash']): ?><div class="form-check"><input class="form-check-input" type="checkbox" id="acc-c" name="clear_password" value="1"><label class="form-check-label small" for="acc-c"><?= e(t('qr.clear_password')) ?></label></div><?php endif; ?></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-check2"></i> <?= e(t('qr.save')) ?></button></div>
      </form>
      <?php endif; ?>
      <p class="small text-body-secondary mt-2 mb-0"><?= e(t('qr.access_help')) ?></p>
    </div>
    <div class="qr-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('qr.redirect_history')) ?></h2>
      <?php foreach ($redirects as $rd): ?>
        <div class="small py-1 border-bottom"><b><?= e(format_date($rd['created_at'], true)) ?></b> — <?= e($rd['user_name'] ?? '') ?> <?= $rd['note'] ? '(' . e($rd['note']) . ')' : '' ?><br><span class="text-break" dir="ltr"><?= e($rd['destination']) ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php elseif ($tab === 'analytics' && $stats): ?>
<form class="qr-card row g-2 align-items-end" method="get" action="<?= e(url('qr/codes/' . $q['id'])) ?>"><?= route_field('qr/codes/' . $q['id']) ?><input type="hidden" name="tab" value="analytics">
  <div class="col-sm-4"><label class="form-label small" for="af"><?= e(t('qr.from')) ?></label><input class="form-control" type="date" id="af" name="from" value="<?= e($from) ?>"></div>
  <div class="col-sm-4"><label class="form-label small" for="at"><?= e(t('qr.to')) ?></label><input class="form-control" type="date" id="at" name="to" value="<?= e($to) ?>"></div>
  <div class="col-sm-4"><button class="btn btn-outline-primary w-100"><i class="bi bi-funnel"></i> <?= e(t('qr.filter')) ?></button></div>
</form>
<?php require __DIR__ . '/_stats.php'; ?>

<?php elseif ($tab === 'links'): ?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="qr-card"><h2><i class="bi bi-diagram-3"></i> <?= e(t('qr.pos_links')) ?></h2>
      <form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/link')) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-12"><label class="form-label small" for="lk-c"><?= e(t('qr.f.customer_id')) ?></label><select class="form-select" id="lk-c" name="customer_id"><option value="0">—</option><?php foreach ($customers as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $q['customer_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small" for="lk-p"><?= e(t('qr.f.product_id')) ?></label><select class="form-select" id="lk-p" name="product_id"><option value="0">—</option><?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $q['product_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['code'] . ' — ' . $p['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small" for="lk-o"><?= e(t('qr.f.sales_order_id')) ?></label><select class="form-select" id="lk-o" name="sales_order_id"><option value="0">—</option><?php foreach ($orders as $o): ?><option value="<?= (int) $o['id'] ?>" <?= (int) $q['sales_order_id'] === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['number'] . ' — ' . $o['customer_name']) ?></option><?php endforeach; ?></select></div>
        <?php if ($items): ?><div class="col-12"><label class="form-label small" for="lk-i"><?= e(t('qr.f.sales_order_item_id')) ?></label><select class="form-select" id="lk-i" name="sales_order_item_id"><option value="0">—</option><?php foreach ($items as $it): ?><option value="<?= (int) $it['id'] ?>" <?= (int) $q['sales_order_item_id'] === (int) $it['id'] ? 'selected' : '' ?>><?= e($it['description'] . ' × ' . number_fr($it['quantity'], 0)) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <?php if (can('qr.campaigns.manage')): ?><div class="col-12"><label class="form-label small" for="lk-k"><?= e(t('qr.f.campaign_id')) ?></label><select class="form-select" id="lk-k" name="campaign_id"><option value="0">—</option><?php foreach ($campaigns as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $q['campaign_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['number'] . ' — ' . $c['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="col-12"><button class="btn btn-primary" <?= can('qr.edit') ? '' : 'disabled' ?>><i class="bi bi-link"></i> <?= e(t('qr.save_links')) ?></button></div>
      </form>
      <div class="small mt-3 d-flex flex-wrap gap-2">
        <?php if ($q['customer_id'] && can('customers.view')): ?><a href="<?= e(url('customers/' . $q['customer_id'])) ?>"><i class="bi bi-person"></i> <?= e($q['customer_name']) ?></a><?php endif; ?>
        <?php if ($q['product_id'] && can('products.view')): ?><a href="<?= e(url('products/' . $q['product_id'])) ?>"><i class="bi bi-box"></i> <?= e($q['product_name']) ?></a><?php endif; ?>
        <?php if ($q['sales_order_id'] && can('quotations.view')): ?><a href="<?= e(url('sales-orders/' . $q['sales_order_id'])) ?>"><i class="bi bi-receipt"></i> <?= e($q['sales_order_number']) ?></a><?php endif; ?>
        <?php if ($q['production_order_id'] && can('production.view')): ?><a href="<?= e(url('production/' . $q['production_order_id'])) ?>"><i class="bi bi-printer"></i> <?= e($q['production_number']) ?></a><?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="qr-card"><h2><i class="bi bi-printer"></i> <?= e(t('qr.send_production')) ?></h2>
      <?php if ($q['production_order_id']): ?><p class="mb-0"><?= e(t('qr.err.already_production', ['n' => $q['production_number']])) ?></p>
      <?php elseif (!$q['ready']): ?><p class="small text-body-secondary mb-0"><?= e(t('qr.err.not_ready')) ?></p>
      <?php elseif (can('qr.production')): ?>
        <p class="small text-body-secondary"><?= e(t('qr.production_help')) ?></p>
        <form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/production')) ?>" class="row g-2"><?= csrf_field() ?>
          <div class="col-md-4"><label class="form-label small" for="pq"><?= e(t('qr.quantity')) ?></label><input class="form-control" type="number" id="pq" name="quantity" min="1" value="1"></div>
          <div class="col-md-8"><label class="form-label small" for="pd"><?= e(t('qr.due_date')) ?></label><input class="form-control" type="date" id="pd" name="due_date"></div>
          <div class="col-12"><label class="form-label small" for="pn"><?= e(t('qr.note')) ?></label><textarea class="form-control" id="pn" name="notes" rows="2"></textarea></div>
          <div class="col-12"><button class="btn btn-primary"><i class="bi bi-send"></i> <?= e(t('qr.send_production')) ?></button></div>
        </form>
      <?php endif; ?>
    </div>
    <?php if (can('stationery.edit')): ?>
    <div class="qr-card"><h2><i class="bi bi-vector-pen"></i> <?= e(t('qr.insert_design')) ?></h2>
      <?php if (!$q['ready']): ?><p class="small text-body-secondary mb-0"><?= e(t('qr.err.not_ready')) ?></p>
      <?php elseif (!$designs): ?><p class="small text-body-secondary mb-0"><?= e(t('qr.no_designs')) ?></p>
      <?php else: ?>
        <form method="post" action="<?= e(url('qr/codes/' . $q['id'] . '/stationery')) ?>" class="row g-2"><?= csrf_field() ?>
          <div class="col-md-8"><label class="visually-hidden" for="sd"><?= e(t('qr.insert_design')) ?></label><select class="form-select" id="sd" name="design_id"><?php foreach ($designs as $ds): ?><option value="<?= (int) $ds['id'] ?>"><?= e($ds['number'] . ' — ' . $ds['title']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><button class="btn btn-outline-primary w-100"><i class="bi bi-box-arrow-in-down-right"></i> <?= e(t('qr.insert')) ?></button></div>
        </form>
        <p class="small text-body-secondary mt-2 mb-0"><?= e(t('qr.insert_help')) ?></p>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php else: ?>
<div class="row g-3">
  <div class="col-lg-7"><div class="qr-card"><h2><i class="bi bi-journal-text"></i> <?= e(t('qr.activity')) ?></h2>
    <?php if (!$activity): ?><p class="small text-body-secondary mb-0"><?= e(t('qr.none')) ?></p><?php endif; ?>
    <?php foreach ($activity as $a): ?><div class="small py-1 border-bottom"><b><?= e(format_date($a['created_at'], true)) ?></b> · <?= e($a['user_name'] ?? '—') ?> · <span class="badge text-bg-light border"><?= e($a['action']) ?></span><br><?= e($a['details']) ?></div><?php endforeach; ?>
  </div></div>
  <div class="col-lg-5"><div class="qr-card"><h2><i class="bi bi-layers"></i> <?= e(t('qr.versions')) ?></h2>
    <?php foreach ($versions as $ver): $vd = json_decode((string) $ver['design_json'], true) ?: []; ?>
      <div class="small py-1 border-bottom"><b>v<?= (int) $ver['version_no'] ?></b> · <?= e(format_date($ver['created_at'], true)) ?> · <?= e($ver['user_name'] ?? '') ?><br>
        <span class="text-body-secondary"><?= e(t('qr.module.' . ($vd['module'] ?? 'square'))) ?> · ECC <?= e($vd['ecc'] ?? 'M') ?> · <?= e((string) ($vd['size_mm'] ?? '')) ?> mm</span></div>
    <?php endforeach; ?>
  </div></div>
</div>
<?php endif; ?>
</div>
