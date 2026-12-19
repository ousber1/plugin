<?php
/**
 * Fiche d'une demande en ligne (équipe) : statut, devis, production, fichiers, BAT, paiements,
 * livraison, messages, notifications envoyées et historique interne.
 */
use App\Services\Portal\Portal;
use App\Services\Portal\PortalFiles;

$st = (string) $r['status'];
$closed = in_array($st, ['completed', 'cancelled'], true);
$tab = in_array($_GET['tab'] ?? '', ['items', 'files', 'payment', 'delivery', 'messages', 'history', 'notifications'], true) ? $_GET['tab'] : 'items';
$unread = count(array_filter($messages, static fn($m) => $m['author_type'] === 'customer' && $m['read_at'] === null));
$warn = static fn($l) => $l === 'danger' ? 'text-danger' : ($l === 'warning' ? 'text-warning-emphasis' : 'text-body-secondary');
$proofOk = !(int) $r['requires_proof'] || (bool) array_filter($proofs, static fn($p) => $p['status'] === 'approved');
?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => $r['number'], 'active' => 'requests',
    'actions' => '<a class="btn btn-sm btn-outline-secondary" href="' . e(url('portal/requests')) . '"><i class="bi bi-arrow-left"></i> ' . e(t('op.admin.requests')) . '</a>']); ?>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body">
      <div class="d-flex flex-wrap gap-2 align-items-start">
        <div class="me-auto">
          <h2 class="h5 fw-bold mb-1"><?= e($r['title']) ?></h2>
          <span class="badge text-bg-<?= Portal::color($st) ?> fs-6"><?= e(Portal::label($st)) ?></span>
          <?php if ((int) $r['needs_design']): ?><span class="badge text-bg-light border"><i class="bi bi-brush"></i> <?= e(t('op.needs_design')) ?></span><?php endif; ?>
          <?php if ((int) $r['requires_proof']): ?><span class="badge <?= $proofOk ? 'text-bg-success' : 'text-bg-warning' ?>"><i class="bi bi-patch-check"></i> <?= e(t($proofOk ? 'op.admin.proof_ok' : 'op.admin.proof_required')) ?></span><?php endif; ?>
          <div class="small text-body-secondary mt-1"><?= e(format_date($r['created_at'], true)) ?><?= $r['desired_date'] ? ' · ' . e(t('op.desired_date')) . ' : ' . e(format_date($r['desired_date'])) : '' ?> · IP <?= e((string) $r['ip_address']) ?></div>
        </div>
        <div class="text-end"><div class="small text-body-secondary"><?= e(t('op.estimate_total')) ?></div><div class="fs-5 fw-bold"><?= e(money((float) $r['estimate_ttc'])) ?></div>
          <?php if ($quote): ?><div class="small"><?= e(t('op.admin.quote')) ?> <a href="<?= e(url('quotations/' . $quote['id'])) ?>"><?= e($quote['number']) ?></a> : <b><?= e(money((float) $quote['total'])) ?></b></div><?php endif; ?></div>
      </div>
      <div class="opa-flow mt-3">
        <?php $idx = Portal::timelineIndex($st); foreach (array_keys(Portal::TIMELINE) as $i => $k): ?><span class="<?= $st !== 'cancelled' && $i <= $idx ? 'on' : '' ?>"><?= e(t('op.tl.' . $k)) ?></span><?php endforeach; ?>
      </div>
      <div class="d-flex flex-wrap gap-2 mt-3 small">
        <?php if ($so): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('sales-orders/' . $so['id'])) ?>"><i class="bi bi-cart-check"></i> <?= e($so['number']) ?></a><?php endif; ?>
        <?php if ($po): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('production/' . $po['id'])) ?>"><i class="bi bi-gear-wide-connected"></i> <?= e($po['number']) ?></a><?php endif; ?>
        <?php if ($r['delivery_id']): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('deliveries/' . $r['delivery_id'])) ?>"><i class="bi bi-truck"></i> <?= e(t('op.delivery')) ?></a><?php endif; ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('customers/' . $r['customer_id'])) ?>"><i class="bi bi-person"></i> <?= e(t('op.customer')) ?></a>
        <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?= e(url('client/suivi/' . $r['tracking_token'])) ?>"><i class="bi bi-qr-code"></i> <?= e(t('op.public_tracking')) ?></a>
      </div>
    </div></div>

    <ul class="nav nav-tabs mb-0" role="tablist">
      <?php foreach (['items' => 'bi-boxes', 'files' => 'bi-folder2', 'payment' => 'bi-wallet2', 'delivery' => 'bi-truck', 'messages' => 'bi-chat-dots', 'history' => 'bi-clock-history', 'notifications' => 'bi-bell'] as $k => $i): ?>
        <li class="nav-item"><button class="nav-link <?= $tab === $k ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#t-<?= $k ?>" type="button" role="tab"><i class="bi <?= $i ?>"></i> <?= e(t('op.atab.' . $k)) ?>
          <?php if ($k === 'messages' && $unread): ?><span class="badge text-bg-danger"><?= $unread ?></span><?php endif; ?>
          <?php if ($k === 'files'): ?><span class="badge text-bg-light border"><?= count(array_filter($files, static fn($f) => $f['superseded_at'] === null)) ?></span><?php endif; ?></button></li>
      <?php endforeach; ?>
    </ul>
    <div class="tab-content card border-top-0 rounded-top-0 mb-3"><div class="card-body">

      <div class="tab-pane fade <?= $tab === 'items' ? 'show active' : '' ?>" id="t-items" role="tabpanel">
        <?php foreach ($items as $n => $it): ?>
          <div class="<?= $n ? 'border-top pt-3 mt-3' : '' ?>">
            <div class="d-flex gap-2"><strong class="me-auto"><?= e($it['label']) ?></strong><span class="text-nowrap"><?= (int) $it['is_quote_only'] ? '<span class="badge text-bg-warning">' . e(t('op.on_quote')) . '</span>' : e(money((float) $it['estimate_ht'])) . ' HT' ?></span></div>
            <div class="small text-body-secondary"><?= e(t('op.quantity')) ?> : <b><?= (int) $it['quantity'] ?></b><?php if ($it['width_cm']): ?> · <?= e((string) (float) $it['width_cm']) ?> × <?= e((string) (float) $it['height_cm']) ?> cm<?php endif; ?></div>
            <?php if ($it['values']): ?><ul class="small mb-1"><?php foreach ($it['values'] as $v): ?><li><?= e($v['label']) ?> : <b><?= e($v['value_text']) ?></b><?= (float) $v['price_effect'] ? ' <span class="text-body-secondary">(+' . e(money((float) $v['price_effect'])) . ')</span>' : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($it['instructions']): ?><div class="small p-2 rounded bg-body-tertiary"><i class="bi bi-chat-left-text"></i> <?= e($it['instructions']) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if ($r['customer_notes']): ?><div class="alert alert-light border small mt-3 mb-0"><strong><?= e(t('op.notes')) ?> :</strong> <?= e($r['customer_notes']) ?></div><?php endif; ?>
      </div>

      <div class="tab-pane fade <?= $tab === 'files' ? 'show active' : '' ?>" id="t-files" role="tabpanel">
        <?php if (!$files): ?><p class="text-body-secondary small"><?= e(t('op.no_files')) ?></p><?php endif; ?>
        <?php foreach ($files as $f): $old = $f['superseded_at'] !== null; ?>
          <div class="d-flex gap-2 py-2 border-bottom <?= $old ? 'opacity-50' : '' ?>">
            <a class="opa-thumb flex-shrink-0" href="<?= e(url('portal/requests/' . $r['id'] . '/file/' . $f['id'])) ?>" target="_blank" rel="noopener">
              <?php if (in_array($f['file_type'], ['png', 'jpg'], true)): ?><img class="opa-thumb" src="<?= e(url('portal/requests/' . $r['id'] . '/file/' . $f['id'], ['thumb' => 1])) ?>" alt=""><?php else: ?><span class="small fw-bold text-uppercase"><?= e($f['file_type']) ?></span><?php endif; ?></a>
            <div class="flex-grow-1 min-w-0 small">
              <div class="fw-semibold text-truncate"><?= e($f['original_name']) ?> <span class="badge text-bg-light border">v<?= (int) $f['version_no'] ?></span>
                <span class="badge <?= (int) $f['uploaded_by_customer'] ? 'text-bg-info' : 'text-bg-secondary' ?>"><?= e((int) $f['uploaded_by_customer'] ? t('op.customer') : ($f['uploader'] ?: t('op.admin.team'))) ?></span></div>
              <div class="text-body-secondary"><?= e($f['item_label'] ?: t('op.whole_order')) ?> · <?= e(number_format($f['file_size'] / 1048576, 2, ',', ' ')) ?> Mo<?= $f['width_px'] ? ' · ' . (int) $f['width_px'] . '×' . (int) $f['height_px'] . ' px' : '' ?><?= $f['dpi'] ? ' · ' . (int) $f['dpi'] . ' dpi' : '' ?><?= $f['color_mode'] ? ' · ' . e((string) $f['color_mode']) : '' ?> · sha256 <code><?= e(substr((string) $f['sha256'], 0, 12)) ?></code></div>
              <?php foreach ($f['warnings'] as $w): ?><div class="<?= $warn($w['level']) ?>"><i class="bi bi-exclamation-triangle"></i> <?= e(PortalFiles::warningText($w)) ?></div><?php endforeach; ?>
              <?php if ($f['customer_note']): ?><div><i class="bi bi-chat-left-text"></i> <?= e($f['customer_note']) ?></div><?php endif; ?>
              <form class="d-flex gap-1 mt-1" method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/files/' . $f['id'] . '/note')) ?>"><?= csrf_field() ?>
                <input class="form-control form-control-sm" name="designer_note" maxlength="500" value="<?= e((string) $f['designer_note']) ?>" placeholder="<?= e(t('op.admin.designer_note')) ?>" aria-label="<?= e(t('op.admin.designer_note')) ?>">
                <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-check2"></i></button></form>
            </div>
            <a class="btn btn-sm btn-outline-secondary align-self-start" href="<?= e(url('portal/requests/' . $r['id'] . '/file/' . $f['id'], ['dl' => 1])) ?>" aria-label="<?= e(t('op.download')) ?>"><i class="bi bi-download"></i></a>
          </div>
        <?php endforeach; ?>
        <form class="row g-2 mt-2" method="post" enctype="multipart/form-data" action="<?= e(url('portal/requests/' . $r['id'] . '/files')) ?>"><?= csrf_field() ?>
          <div class="col-md-4"><select class="form-select form-select-sm" name="item_id" aria-label="<?= e(t('op.items')) ?>"><option value=""><?= e(t('op.whole_order')) ?></option><?php foreach ($items as $it): ?><option value="<?= (int) $it['id'] ?>"><?= e($it['label']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><input class="form-control form-control-sm" type="file" name="file" required aria-label="<?= e(t('op.file')) ?>"></div>
          <div class="col-md-3"><input class="form-control form-control-sm" name="note" maxlength="500" placeholder="<?= e(t('op.notes')) ?>"></div>
          <div class="col-md-1"><button class="btn btn-sm btn-primary w-100" aria-label="<?= e(t('op.upload')) ?>"><i class="bi bi-upload"></i></button></div>
        </form>
      </div>

      <div class="tab-pane fade <?= $tab === 'payment' ? 'show active' : '' ?>" id="t-payment" role="tabpanel">
        <div class="opa-kpis">
          <div style="--k:var(--bs-secondary)"><b><?= e(money($pay['total'])) ?></b><small><?= e($pay['is_final'] ? t('op.total_ttc') : t('op.estimate_total')) ?></small></div>
          <div style="--k:var(--bs-warning)"><b><?= e(money($pay['deposit'])) ?></b><small><?= e(t('op.deposit')) ?></small></div>
          <div style="--k:var(--bs-success)"><b><?= e(money($pay['paid'])) ?></b><small><?= e(t('op.paid')) ?></small></div>
          <div style="--k:var(--bs-danger)"><b><?= e(money(max(0, $pay['balance']))) ?></b><small><?= e(t('op.balance')) ?></small></div>
          <div style="--k:var(--bs-info)"><b><?= e(money($pay['pending'])) ?></b><small><?= e(t('op.admin.to_verify')) ?></small></div>
        </div>
        <table class="table table-sm small align-middle">
          <thead><tr><th><?= e(t('op.date')) ?></th><th><?= e(t('op.method')) ?></th><th class="text-end"><?= e(t('op.amount')) ?></th><th><?= e(t('op.status')) ?></th><th></th></tr></thead>
          <tbody><?php foreach ($payments as $p): ?><tr>
            <td><?= e(format_date($p['created_at'], true)) ?><div class="text-body-secondary"><?= e(t('op.src.' . $p['source'])) ?></div></td>
            <td><?= e(t('op.m.' . $p['method'])) ?><?= $p['reference'] ? '<div class="text-body-secondary">' . e($p['reference']) . '</div>' : '' ?></td>
            <td class="text-end fw-semibold"><?= e(money((float) $p['amount'])) ?></td>
            <td><span class="badge text-bg-<?= ['declared' => 'warning', 'confirmed' => 'success', 'rejected' => 'danger'][$p['status']] ?>"><?= e(t('op.ps.' . $p['status'])) ?></span>
              <?= $p['payment_number'] ? '<div><a href="' . e(url('payments/' . $p['payment_id'])) . '">' . e($p['payment_number']) . '</a></div>' : '' ?><?= $p['verifier'] ? '<div class="text-body-secondary">' . e($p['verifier']) . '</div>' : '' ?></td>
            <td class="text-end"><?php if ($p['proof_stored']): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?= e(url('portal/payments/' . $p['id'] . '/proof')) ?>"><i class="bi bi-receipt"></i></a><?php endif; ?>
              <?php if ($p['status'] === 'declared' && can('portal.payments')): ?><a class="btn btn-sm btn-primary" href="<?= e(url('portal/payments')) ?>"><?= e(t('op.admin.verify')) ?></a><?php endif; ?></td></tr><?php endforeach; ?>
          <?php if (!$payments): ?><tr><td colspan="5" class="text-body-secondary"><?= e(t('op.admin.no_payments')) ?></td></tr><?php endif; ?></tbody>
        </table>
        <?php if ($so && can('portal.payments') && !$closed): ?>
          <form class="row g-2 align-items-end p-2 rounded bg-body-tertiary" method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/payment')) ?>"><?= csrf_field() ?>
            <div class="col-12 small fw-semibold"><i class="bi bi-cash-coin"></i> <?= e(t('op.admin.record_payment')) ?></div>
            <div class="col-6 col-md-3"><label class="form-label small" for="pa"><?= e(t('op.amount')) ?></label><input class="form-control form-control-sm" id="pa" name="amount" inputmode="decimal" required value="<?= e(number_format(max(0, $pay['deposit_due'] ?: $pay['balance']), 2, '.', '')) ?>"></div>
            <div class="col-6 col-md-3"><label class="form-label small" for="pm"><?= e(t('op.method')) ?></label><select class="form-select form-select-sm" id="pm" name="method_id"><?php foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-6 col-md-2"><label class="form-label small" for="pd"><?= e(t('op.date')) ?></label><input class="form-control form-control-sm" type="date" id="pd" name="date" value="<?= date('Y-m-d') ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small" for="pr"><?= e(t('op.reference')) ?></label><input class="form-control form-control-sm" id="pr" name="reference" maxlength="100"></div>
            <div class="col-md-2"><button class="btn btn-sm btn-success w-100"><?= e(t('op.admin.record')) ?></button></div>
            <div class="col-12 small text-body-secondary"><?= e(t('op.admin.record_note')) ?></div>
          </form>
        <?php elseif (!$so): ?><p class="small text-body-secondary mb-0"><?= e(t('op.pay_after_quote')) ?></p><?php endif; ?>
      </div>

      <div class="tab-pane fade <?= $tab === 'delivery' ? 'show active' : '' ?>" id="t-delivery" role="tabpanel">
        <dl class="row small">
          <dt class="col-sm-3"><?= e(t('op.mode')) ?></dt><dd class="col-sm-9"><?= e(t('op.mode.' . $r['delivery_mode'])) ?><?= (float) $r['delivery_fee'] ? ' · ' . e(money((float) $r['delivery_fee'])) : '' ?></dd>
          <?php if ($r['delivery_mode'] !== 'pickup'): ?>
            <dt class="col-sm-3"><?= e(t('op.recipient')) ?></dt><dd class="col-sm-9"><?= e($r['recipient']) ?> · <span dir="ltr"><?= e($r['recipient_phone']) ?></span></dd>
            <dt class="col-sm-3"><?= e(t('op.address')) ?></dt><dd class="col-sm-9"><?= e($r['delivery_address']) ?>, <?= e($r['delivery_city']) ?><?= $r['delivery_instructions'] ? '<br>' . e($r['delivery_instructions']) : '' ?></dd>
          <?php endif; ?>
        </dl>
        <form class="row g-2 align-items-end" method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/delivery')) ?>"><?= csrf_field() ?>
          <div class="col-md-4"><label class="form-label small" for="ds"><?= e(t('op.delivery_status')) ?></label><select class="form-select form-select-sm" id="ds" name="delivery_status">
            <?php foreach (['none', 'preparing', 'shipped', 'delivered', 'failed'] as $s): ?><option value="<?= $s ?>" <?= $r['delivery_status'] === $s ? 'selected' : '' ?>><?= e(t('op.ds.' . $s)) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-3"><label class="form-label small" for="cr"><?= e(t('op.carrier')) ?></label><input class="form-control form-control-sm" id="cr" name="carrier" maxlength="80" value="<?= e((string) $r['carrier']) ?>"></div>
          <div class="col-md-3"><label class="form-label small" for="crf"><?= e(t('op.admin.tracking_no')) ?></label><input class="form-control form-control-sm" id="crf" name="carrier_reference" maxlength="80" value="<?= e((string) $r['carrier_reference']) ?>"></div>
          <div class="col-md-2"><button class="btn btn-sm btn-primary w-100"><?= e(t('op.save')) ?></button></div>
        </form>
        <p class="small text-body-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('op.admin.delivery_note')) ?></p>
      </div>

      <div class="tab-pane fade <?= $tab === 'messages' ? 'show active' : '' ?>" id="t-messages" role="tabpanel">
        <div class="op-msgs mb-3">
          <?php if (!$messages): ?><p class="text-body-secondary small"><?= e(t('op.no_messages')) ?></p><?php endif; ?>
          <?php foreach ($messages as $m): ?><div class="op-msg <?= $m['author_type'] === 'staff' ? 'me' : 'them' ?>"><?= e($m['body']) ?><small><?= e($m['author_type'] === 'staff' ? ($m['user_name'] ?: 'HO CREATIVE') : ($r['company_name'] ?: $r['full_name'])) ?> · <?= e(format_date($m['created_at'], true)) ?></small></div><?php endforeach; ?>
        </div>
        <form class="d-flex gap-2" method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/message')) ?>"><?= csrf_field() ?>
          <textarea class="form-control" name="body" rows="2" required minlength="2" maxlength="4000" placeholder="<?= e(t('op.admin.reply_ph')) ?>" aria-label="<?= e(t('op.admin.reply_ph')) ?>"></textarea>
          <button class="btn btn-primary align-self-end" aria-label="<?= e(t('op.send')) ?>"><i class="bi bi-send"></i></button></form>
      </div>

      <div class="tab-pane fade <?= $tab === 'history' ? 'show active' : '' ?>" id="t-history" role="tabpanel">
        <ul class="op-events mb-0"><?php foreach (array_reverse($history) as $h): ?><li>
          <strong class="small d-block"><?= $h['from_status'] ? e(Portal::label($h['from_status'])) . ' → ' : '' ?><?= e(Portal::label($h['to_status'])) ?></strong>
          <div class="small text-body-secondary"><?= e(t('op.actor.' . $h['actor_type'])) ?><?= $h['user_name'] ? ' · ' . e($h['user_name']) : '' ?></div>
          <?php if ($h['internal_note']): ?><div class="small"><i class="bi bi-lock"></i> <?= e($h['internal_note']) ?></div><?php endif; ?>
          <?php if ($h['customer_message']): ?><div class="small"><i class="bi bi-chat"></i> <?= e($h['customer_message']) ?></div><?php endif; ?>
          <time><?= e(format_date($h['created_at'], true)) ?></time></li><?php endforeach; ?></ul>
      </div>

      <div class="tab-pane fade <?= $tab === 'notifications' ? 'show active' : '' ?>" id="t-notifications" role="tabpanel">
        <div class="table-responsive"><table class="table table-sm small mb-0">
          <thead><tr><th><?= e(t('op.date')) ?></th><th><?= e(t('op.admin.event')) ?></th><th><?= e(t('op.admin.channel')) ?></th><th><?= e(t('op.status')) ?></th><th><?= e(t('op.admin.result')) ?></th></tr></thead>
          <tbody><?php foreach ($notifications as $n): ?><tr><td class="text-nowrap"><?= e(format_date($n['created_at'], true)) ?></td><td><?= e($n['title']) ?><div class="text-body-secondary"><?= e($n['event']) ?></div></td>
            <td><i class="bi <?= ['inapp' => 'bi-bell', 'email' => 'bi-envelope', 'whatsapp' => 'bi-whatsapp'][$n['channel']] ?>"></i> <?= e($n['channel']) ?></td>
            <td><span class="badge text-bg-<?= ['sent' => 'success', 'queued' => 'info', 'failed' => 'danger', 'skipped' => 'secondary', 'covered' => 'light border'][$n['status']] ?>"><?= e(t('op.ns.' . $n['status'])) ?></span></td>
            <td class="text-body-secondary"><?= e((string) $n['result']) ?></td></tr><?php endforeach; ?>
          <?php if (!$notifications): ?><tr><td colspan="5" class="text-body-secondary">—</td></tr><?php endif; ?></tbody></table></div>
      </div>
    </div></div>
  </div>

  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-person-circle"></i> <?= e(t('op.customer')) ?></div><div class="card-body small">
      <div class="fw-semibold"><?= e($r['company_name'] ?: $r['full_name']) ?></div><?php if ($r['company_name']): ?><div><?= e($r['full_name']) ?></div><?php endif; ?>
      <div dir="ltr" class="text-body-secondary"><?= e($r['phone']) ?> · <?= e($r['portal_email']) ?></div>
      <div class="text-body-secondary"><?= e(t('op.language')) ?> : <?= e($r['portal_lang'] === 'ar' ? 'العربية' : 'Français') ?><?= $pc ? ' · ' . e(t('op.admin.account_' . $pc['status'])) : '' ?></div>
    </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-lightning-charge"></i> <?= e(t('op.admin.next_step')) ?></div><div class="card-body">
      <?php if (!$quote && !$closed): ?>
        <p class="small text-body-secondary"><?= e(t('op.admin.step_quote')) ?></p>
        <form method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/quote')) ?>"><?= csrf_field() ?><button class="btn btn-primary w-100"><i class="bi bi-receipt"></i> <?= e(t('op.admin.create_quote')) ?></button></form>
      <?php elseif ($quote && in_array($quote['status'], ['draft', 'sent'], true) && !$r['sales_order_id'] && !$closed): ?>
        <p class="small text-body-secondary mb-2"><?= e(t('op.admin.step_send', ['n' => $quote['number'], 'a' => money((float) $quote['total'])])) ?></p>
        <a class="btn btn-sm btn-outline-secondary w-100 mb-2" href="<?= e(url('quotations/' . $quote['id'] . '/edit')) ?>"><i class="bi bi-pencil"></i> <?= e(t('op.admin.edit_quote')) ?></a>
        <form method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/send-quote')) ?>"><?= csrf_field() ?>
          <label class="form-label small" for="dp"><?= e(t('op.admin.deposit_percent')) ?></label>
          <div class="input-group input-group-sm mb-2"><input class="form-control" type="number" id="dp" name="deposit_percent" min="0" max="100" value="<?= (int) $depositDefault ?>"><span class="input-group-text">%</span></div>
          <textarea class="form-control form-control-sm mb-2" name="message" rows="2" maxlength="500" placeholder="<?= e(t('op.admin.quote_msg_ph')) ?>"></textarea>
          <button class="btn btn-primary w-100"><i class="bi bi-send"></i> <?= e(t($st === 'quote_sent' || $st === 'awaiting_approval' ? 'op.admin.resend_quote' : 'op.admin.send_quote')) ?></button></form>
      <?php elseif ($r['sales_order_id'] && !$r['production_order_id'] && !$closed): ?>
        <p class="small text-body-secondary mb-2"><?= e(t('op.admin.step_production')) ?></p>
        <form method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/production')) ?>"><?= csrf_field() ?>
          <?php if ($pay['deposit_due'] > 0.004): ?><div class="alert alert-warning small py-2"><?= e(t('op.admin.deposit_missing', ['a' => money($pay['deposit_due'])])) ?></div>
            <div class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="override" value="1" id="ov"><label class="form-check-label" for="ov"><?= e(t('op.admin.override_deposit')) ?></label></div><?php endif; ?>
          <button class="btn btn-primary w-100"><i class="bi bi-gear-wide-connected"></i> <?= e(t('op.admin.start_production')) ?></button></form>
      <?php elseif ($po): ?>
        <p class="small mb-2"><?= e(t('op.admin.step_follow', ['n' => $po['number']])) ?></p><a class="btn btn-outline-primary w-100" href="<?= e(url('production/' . $po['id'])) ?>"><?= e(t('op.admin.open_production')) ?></a>
        <?php if ((int) $r['requires_proof'] && !$proofOk): ?><a class="btn btn-outline-warning w-100 mt-2" href="<?= e(url('proofs/create', ['production' => $po['id']])) ?>"><i class="bi bi-patch-check"></i> <?= e(t('op.admin.create_proof')) ?></a><?php endif; ?>
      <?php else: ?><p class="small text-body-secondary mb-0"><?= e(t('op.admin.step_none')) ?></p><?php endif; ?>
    </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-arrow-left-right"></i> <?= e(t('op.admin.change_status')) ?></div><div class="card-body">
      <form method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/status')) ?>"><?= csrf_field() ?>
        <select class="form-select form-select-sm mb-2" name="status" aria-label="<?= e(t('op.status')) ?>"><?php foreach (Portal::STATUSES as $s): ?><option value="<?= $s ?>" <?= $s === $st ? 'selected' : '' ?>><?= e(Portal::label($s)) ?></option><?php endforeach; ?></select>
        <input class="form-control form-control-sm mb-2" name="customer_message" maxlength="500" placeholder="<?= e(t('op.admin.customer_msg_ph')) ?>">
        <input class="form-control form-control-sm mb-2" name="internal_note" maxlength="500" placeholder="<?= e(t('op.admin.internal_note_ph')) ?>">
        <button class="btn btn-sm btn-outline-primary w-100"><?= e(t('op.admin.apply')) ?></button>
        <div class="small text-body-secondary mt-1"><?= e(t('op.admin.status_note')) ?></div>
      </form>
    </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold"><i class="bi bi-person-badge"></i> <?= e(t('op.admin.assignment')) ?></div><div class="card-body">
      <form method="post" action="<?= e(url('portal/requests/' . $r['id'] . '/assign')) ?>"><?= csrf_field() ?>
        <select class="form-select form-select-sm mb-2" name="assigned_to" aria-label="<?= e(t('op.admin.assigned')) ?>"><option value="">—</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $r['assigned_to'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select>
        <textarea class="form-control form-control-sm mb-2" name="internal_notes" rows="3" maxlength="2000" placeholder="<?= e(t('op.admin.internal_notes')) ?>"><?= e((string) $r['internal_notes']) ?></textarea>
        <button class="btn btn-sm btn-outline-primary w-100"><?= e(t('op.save')) ?></button></form>
    </div></div>

    <div class="card"><div class="card-header fw-semibold"><i class="bi bi-patch-check"></i> <?= e(t('op.proofs')) ?></div><ul class="list-group list-group-flush small">
      <?php foreach ($proofs as $pf): ?><li class="list-group-item d-flex gap-2"><a class="me-auto" href="<?= e(url('proofs/' . $pf['id'])) ?>"><?= e($pf['number']) ?></a><span class="badge text-bg-light border"><?= e(t('cp.status.' . $pf['status'])) ?></span></li><?php endforeach; ?>
      <?php if (!$proofs): ?><li class="list-group-item text-body-secondary"><?= e((int) $r['requires_proof'] ? t('op.admin.proof_none_required') : t('op.no_proof')) ?></li><?php endif; ?></ul></div>
  </div>
</div>
</div>
