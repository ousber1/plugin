<?php
/**
 * Détail d'une demande pour le client : frise de suivi, devis (accord / refus / précisions),
 * fichiers (dépôt, versions, avertissements), BAT, paiement, livraison, messages, documents.
 * Seules les informations destinées au client sont affichées (jamais les notes internes).
 */
use App\Services\Portal\Portal;
use App\Services\Portal\PortalFiles;

$money = static fn($v) => Portal::money((float) $v);
$st = (string) $r['status'];
$idx = Portal::timelineIndex($st);
$cancelled = $st === 'cancelled';
$quoteOpen = $quote && in_array($st, ['quote_sent', 'awaiting_approval'], true);
$unreadStaff = count(array_filter($messages, static fn($m) => $m['author_type'] === 'staff' && $m['read_at'] === null));
$tab = in_array($_GET['tab'] ?? '', ['overview', 'quote', 'files', 'proofs', 'payment', 'delivery', 'messages', 'documents'], true) ? $_GET['tab'] : ($quoteOpen ? 'quote' : 'overview');
$stepIcons = ['bi-send', 'bi-receipt', 'bi-check2-square', 'bi-gear-wide-connected', 'bi-box2-heart', 'bi-flag'];
$stepKeys = array_keys(Portal::TIMELINE);
$warnClass = static fn($l) => $l === 'danger' ? 'text-danger' : ($l === 'warning' ? 'text-warning-emphasis' : 'op-muted');
$activeFiles = array_filter($files, static fn($f) => $f['superseded_at'] === null);
?>
<nav class="small mb-2"><a href="<?= e(url('client/orders')) ?>" class="op-muted text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(t('op.my_orders')) ?></a></nav>

<div class="op-card mb-3">
  <div class="d-flex flex-wrap justify-content-between gap-3">
    <div class="min-w-0">
      <div class="op-muted small"><?= e($r['number']) ?> · <?= e(t('op.created_on', ['d' => format_date($r['created_at'], true)])) ?></div>
      <h1 class="h4 fw-bold my-1"><?= e($r['title']) ?></h1>
      <span class="op-status text-bg-<?= Portal::color($st) ?>"><i class="bi bi-circle-fill" style="font-size:.5rem"></i> <?= e(Portal::label($st)) ?></span>
    </div>
    <div class="d-flex align-items-center gap-3">
      <img class="op-qr" src="<?= e((string) $qr) ?>" alt="<?= e(t('op.qr_alt')) ?>">
      <div class="small"><div class="fw-semibold"><?= e(t('op.track_code')) ?></div><a href="<?= e($trackUrl) ?>" class="text-break"><?= e(t('op.public_tracking')) ?></a>
        <?php if ($r['assigned_name']): ?><div class="op-muted mt-1"><i class="bi bi-person-badge"></i> <?= e(t('op.your_contact', ['n' => (string) $r['assigned_name']])) ?></div><?php endif; ?></div>
    </div>
  </div>
  <div class="op-timeline <?= $cancelled ? 'op-cancel' : '' ?> mt-3" role="list" aria-label="<?= e(t('op.progress')) ?>">
    <?php foreach ($stepKeys as $i => $k): ?>
      <div class="op-step <?= !$cancelled && $i < $idx ? 'done' : (!$cancelled && $i === $idx ? 'now' : '') ?>" role="listitem"<?= $i === $idx ? ' aria-current="step"' : '' ?>><i class="bi <?= $stepIcons[$i] ?>"></i><?= e(t('op.tl.' . $k)) ?></div>
    <?php endforeach; ?>
  </div>
  <?php if ($cancelled && $r['cancel_reason']): ?><div class="alert alert-secondary small mb-0"><?= e(t('op.cancel_reason', ['r' => (string) $r['cancel_reason']])) ?></div><?php endif; ?>
  <?php if ($quoteOpen): ?><div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 mb-0"><i class="bi bi-hourglass-split"></i> <?= e(t('op.quote_waiting')) ?>
    <button class="btn btn-sm btn-warning ms-auto" data-tab="quote"><?= e(t('op.see_quote')) ?></button></div><?php endif; ?>
  <?php if ($st === 'awaiting_deposit'): ?><div class="alert alert-danger d-flex flex-wrap align-items-center gap-2 mb-0"><i class="bi bi-wallet2"></i> <?= e(t('op.deposit_waiting', ['a' => $money($pay['deposit_due'])])) ?>
    <button class="btn btn-sm btn-danger ms-auto" data-tab="payment"><?= e(t('op.pay_now')) ?></button></div><?php endif; ?>
  <?php foreach ($proofs as $pf): if (in_array($pf['status'], ['sent', 'viewed', 'under_review', 'resubmitted'], true) && $pf['url']): ?>
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-2 mb-0 mt-2"><i class="bi bi-patch-question"></i> <?= e(t('op.proof_waiting', ['n' => (string) $pf['number']])) ?>
      <a class="btn btn-sm btn-primary ms-auto" href="<?= e($pf['url']) ?>"><?= e(t('op.review_proof')) ?></a></div>
  <?php endif; endforeach; ?>
</div>

<div class="op-tabs" role="tablist">
  <?php foreach ([['overview', 'bi-list-ul'], ['quote', 'bi-receipt'], ['files', 'bi-folder2'], ['proofs', 'bi-patch-check'], ['payment', 'bi-wallet2'], ['delivery', 'bi-truck'], ['messages', 'bi-chat-dots'], ['documents', 'bi-file-earmark-pdf']] as [$k, $i]): ?>
    <button type="button" role="tab" data-tab="<?= $k ?>" class="<?= $tab === $k ? 'active' : '' ?>" aria-selected="<?= $tab === $k ? 'true' : 'false' ?>"><i class="bi <?= $i ?>"></i> <?= e(t('op.tab.' . $k)) ?>
      <?php if ($k === 'messages' && $unreadStaff): ?><span class="badge text-bg-danger"><?= $unreadStaff ?></span><?php endif; ?>
      <?php if ($k === 'files'): ?><span class="badge text-bg-light border"><?= count($activeFiles) ?></span><?php endif; ?></button>
  <?php endforeach; ?>
</div>

<!-- Aperçu -->
<section class="op-pane <?= $tab === 'overview' ? 'active' : '' ?>" data-pane="overview">
  <div class="row g-3">
    <div class="col-lg-7">
      <div class="op-card"><h2><i class="bi bi-boxes"></i> <?= e(t('op.items')) ?></h2>
        <?php foreach ($items as $n => $it): ?>
          <div class="<?= $n ? 'border-top pt-2 mt-2' : '' ?>">
            <div class="d-flex justify-content-between gap-2"><strong><?= e($it['name_ar'] && \App\Core\Lang::locale() === 'ar' ? $it['name_ar'] : $it['label']) ?></strong>
              <span class="text-nowrap"><?= (int) $it['is_quote_only'] ? e(t('op.on_quote')) : e($money((float) $it['estimate_ht'] * (1 + (float) $it['tax_rate'] / 100))) ?></span></div>
            <div class="small op-muted"><?= e(t('op.quantity')) ?> : <?= (int) $it['quantity'] ?><?php if ($it['width_cm']): ?> · <?= e(rtrim(rtrim((string) $it['width_cm'], '0'), '.')) ?> × <?= e(rtrim(rtrim((string) $it['height_cm'], '0'), '.')) ?> cm<?php endif; ?>
              <?php foreach ($it['values'] as $v): ?> · <?= e($v['label']) ?> : <?= e($v['value_text']) ?><?php endforeach; ?></div>
            <?php if ($it['instructions']): ?><div class="small mt-1"><i class="bi bi-chat-left-text"></i> <?= e($it['instructions']) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <div class="border-top mt-2 pt-2 d-flex justify-content-between small"><span><?= e(t('op.estimate_total')) ?><?= $r['delivery_fee'] > 0 ? ' (' . e(t('op.incl_delivery')) . ')' : '' ?></span><strong><?= e($money($r['estimate_ttc'])) ?></strong></div>
        <?php if ($r['customer_notes']): ?><div class="small mt-2 p-2 rounded-3" style="background:var(--bs-tertiary-bg)"><strong><?= e(t('op.notes')) ?> :</strong> <?= e($r['customer_notes']) ?></div><?php endif; ?>
        <?php if (in_array($st, ['submitted', 'awaiting_quote', 'quote_sent', 'awaiting_approval'], true)): ?>
          <button class="btn btn-sm btn-outline-danger mt-3" data-bs-toggle="collapse" data-bs-target="#op-cancel-box"><i class="bi bi-x-circle"></i> <?= e(t('op.cancel_request')) ?></button>
          <form id="op-cancel-box" class="collapse mt-2" method="post" action="<?= e(url('client/orders/' . $r['tracking_token'] . '/cancel')) ?>"><?= csrf_field() ?>
            <textarea class="form-control mb-2" name="reason" rows="2" maxlength="255" placeholder="<?= e(t('op.cancel_reason_ph')) ?>"></textarea>
            <button class="btn btn-sm btn-danger" onclick="return confirm(<?= e(json_encode(t('op.cancel_confirm'))) ?>)"><?= e(t('op.confirm_cancel')) ?></button></form>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="op-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('op.history')) ?></h2>
        <ul class="op-events">
          <?php foreach (array_reverse($history) as $h): ?>
            <li><strong class="small d-block"><?= e(Portal::label((string) $h['to_status'])) ?></strong>
              <?php if ($h['customer_message']): ?><div class="small"><?= e($h['customer_message']) ?></div><?php endif; ?>
              <time><?= e(format_date($h['created_at'], true)) ?></time></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</section>

<!-- Devis -->
<section class="op-pane <?= $tab === 'quote' ? 'active' : '' ?>" data-pane="quote">
  <?php if (!$quote): ?>
    <div class="op-card op-empty"><i class="bi bi-hourglass"></i><?= e(t('op.quote_pending')) ?></div>
  <?php else: ?>
    <div class="op-card">
      <div class="d-flex flex-wrap justify-content-between gap-2 mb-2"><h2 class="mb-0"><i class="bi bi-receipt"></i> <?= e(t('op.quote_n', ['n' => (string) $quote['number']])) ?></h2>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('client/orders/' . $r['tracking_token'] . '/doc/quotation/' . $quote['id'])) ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf"></i> PDF</a></div>
      <div class="small op-muted mb-2"><?= e(t('op.quote_valid', ['d' => format_date($quote['valid_until'])])) ?></div>
      <div class="table-responsive"><table class="table op-table">
        <thead><tr><th><?= e(t('op.designation')) ?></th><th class="text-end"><?= e(t('op.qty_short')) ?></th><th class="text-end"><?= e(t('op.unit_price')) ?></th><th class="text-end"><?= e(t('op.total_ht')) ?></th></tr></thead>
        <tbody><?php foreach ($quoteItems as $qi): ?><tr><td><?= e($qi['description']) ?></td><td class="text-end"><?= e(number_fr((float) $qi['quantity'], (float) $qi['quantity'] == floor((float) $qi['quantity']) ? 0 : 2)) ?></td>
          <td class="text-end text-nowrap"><?= e($money($qi['unit_price'])) ?></td><td class="text-end text-nowrap"><?= e($money($qi['line_total'])) ?></td></tr><?php endforeach; ?></tbody>
        <tfoot class="small">
          <?php if ((float) $quote['discount_total'] > 0): ?><tr><td colspan="3" class="text-end"><?= e(t('op.discount')) ?></td><td class="text-end">−<?= e($money($quote['discount_total'])) ?></td></tr><?php endif; ?>
          <?php $fees = (float) $quote['design_fees'] + (float) $quote['installation_fees'] + (float) $quote['transport_fees']; if ($fees > 0): ?><tr><td colspan="3" class="text-end"><?= e(t('op.fees')) ?></td><td class="text-end"><?= e($money($fees)) ?></td></tr><?php endif; ?>
          <tr><td colspan="3" class="text-end"><?= e(t('op.tax')) ?></td><td class="text-end"><?= e($money($quote['tax_total'])) ?></td></tr>
          <tr class="fs-6"><td colspan="3" class="text-end fw-bold"><?= e(t('op.total_ttc')) ?></td><td class="text-end fw-bold text-nowrap"><?= e($money($quote['total'])) ?></td></tr>
          <?php if ((float) $r['deposit_required'] > 0): ?><tr><td colspan="3" class="text-end"><?= e(t('op.deposit_required')) ?></td><td class="text-end fw-semibold"><?= e($money($r['deposit_required'])) ?></td></tr><?php endif; ?>
        </tfoot>
      </table></div>
      <?php if ($quote['notes']): ?><div class="small mb-2" style="white-space:pre-line"><?= e($quote['notes']) ?></div><?php endif; ?>
      <?php if ($quote['payment_terms']): ?><div class="small op-muted mb-2" style="white-space:pre-line"><?= e($quote['payment_terms']) ?></div><?php endif; ?>

      <?php if ($quoteOpen): ?>
        <div class="row g-3 mt-1">
          <div class="col-lg-6">
            <form method="post" action="<?= e(url('client/orders/' . $r['tracking_token'] . '/quote')) ?>" class="p-3 rounded-4 border border-success-subtle" style="background:color-mix(in srgb, var(--bs-success) 6%, var(--bs-body-bg))"><?= csrf_field() ?>
              <input type="hidden" name="decision" value="accept">
              <h3 class="h6 fw-bold"><i class="bi bi-check2-circle text-success"></i> <?= e(t('op.accept_quote')) ?></h3>
              <label class="form-label small" for="sg"><?= e(t('op.signer')) ?></label><input class="form-control mb-2" id="sg" name="signer" required minlength="3" maxlength="120" value="<?= e((string) $pc['full_name']) ?>">
              <textarea class="form-control mb-2" name="note" rows="2" maxlength="1000" placeholder="<?= e(t('op.optional_comment')) ?>"></textarea>
              <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="agree" value="1" id="ag" required><label class="form-check-label small" for="ag"><?= e(t('op.agree_quote', ['n' => (string) $quote['number'], 'a' => $money($quote['total'])])) ?></label></div>
              <button class="btn btn-success w-100" data-once><i class="bi bi-check2"></i> <?= e(t('op.accept')) ?></button>
            </form>
          </div>
          <div class="col-lg-6">
            <form method="post" action="<?= e(url('client/orders/' . $r['tracking_token'] . '/quote')) ?>" class="p-3 rounded-4 border mb-2"><?= csrf_field() ?>
              <input type="hidden" name="decision" value="clarify">
              <h3 class="h6 fw-bold"><i class="bi bi-question-circle"></i> <?= e(t('op.clarify')) ?></h3>
              <textarea class="form-control mb-2" name="note" rows="2" required minlength="3" maxlength="1000" placeholder="<?= e(t('op.clarify_ph')) ?>"></textarea>
              <button class="btn btn-outline-primary btn-sm"><?= e(t('op.send')) ?></button>
            </form>
            <form method="post" action="<?= e(url('client/orders/' . $r['tracking_token'] . '/quote')) ?>" class="p-3 rounded-4 border"><?= csrf_field() ?>
              <input type="hidden" name="decision" value="reject">
              <h3 class="h6 fw-bold"><i class="bi bi-x-circle text-danger"></i> <?= e(t('op.reject')) ?></h3>
              <textarea class="form-control mb-2" name="note" rows="2" maxlength="1000" placeholder="<?= e(t('op.reject_ph')) ?>"></textarea>
              <button class="btn btn-outline-danger btn-sm" onclick="return confirm(<?= e(json_encode(t('op.reject_confirm'))) ?>)"><?= e(t('op.reject')) ?></button>
            </form>
          </div>
        </div>
      <?php elseif ($r['sales_order_id']): ?>
        <div class="alert alert-success small mb-0"><i class="bi bi-check2-circle"></i> <?= e(t('op.quote_accepted_on', ['d' => format_date($r['quote_decided_at'], true)])) ?></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Fichiers -->
<section class="op-pane <?= $tab === 'files' ? 'active' : '' ?>" data-pane="files">
  <div class="op-card">
    <h2><i class="bi bi-folder2-open"></i> <?= e(t('op.my_files')) ?></h2>
    <p class="small op-muted"><?= e(t('op.files_note')) ?></p>
    <?php if (!$files): ?><p class="op-muted small"><?= e(t('op.no_files')) ?></p><?php endif; ?>
    <div class="row g-2">
      <?php foreach ($files as $f): $old = $f['superseded_at'] !== null; ?>
        <div class="col-md-6">
          <div class="d-flex gap-2 p-2 rounded-3 border <?= $old ? 'opacity-50' : '' ?>">
            <a class="opa-thumb flex-shrink-0 d-grid" href="<?= e(url('client/orders/' . $r['tracking_token'] . '/file/' . $f['id'])) ?>" target="_blank" rel="noopener">
              <?php if (in_array($f['file_type'], ['png', 'jpg'], true)): ?><img src="<?= e(url('client/orders/' . $r['tracking_token'] . '/file/' . $f['id'], ['thumb' => 1])) ?>" alt="" class="opa-thumb"><?php else: ?><span class="fw-bold small text-uppercase m-auto"><?= e($f['file_type']) ?></span><?php endif; ?></a>
            <div class="min-w-0 flex-grow-1 small">
              <div class="fw-semibold text-truncate"><?= e($f['original_name']) ?> <span class="badge text-bg-light border">v<?= (int) $f['version_no'] ?></span><?= $old ? ' <span class="badge text-bg-secondary">' . e(t('op.replaced')) . '</span>' : '' ?></div>
              <div class="op-muted"><?= e($f['item_label'] ?: t('op.whole_order')) ?> · <?= e(number_format($f['file_size'] / 1048576, 1, ',', ' ')) ?> Mo<?php if ($f['width_px']): ?> · <?= (int) $f['width_px'] ?>×<?= (int) $f['height_px'] ?> px<?php endif; ?><?php if ($f['width_mm']): ?> · <?= e(number_fr($f['width_mm'] / 10, 1)) ?>×<?= e(number_fr($f['height_mm'] / 10, 1)) ?> cm<?php endif; ?><?php if ($f['dpi']): ?> · <?= (int) $f['dpi'] ?> dpi<?php endif; ?></div>
              <?php foreach ($f['warnings'] as $w): ?><div class="op-warn <?= $warnClass($w['level']) ?>"><i class="bi bi-exclamation-triangle"></i> <?= e(PortalFiles::warningText($w)) ?></div><?php endforeach; ?>
              <?php if (!$f['warnings'] && !$old): ?><div class="op-warn text-success"><i class="bi bi-check-circle"></i> <?= e(t('op.file_ok')) ?></div><?php endif; ?>
              <?php if ($f['customer_note']): ?><div class="mt-1"><i class="bi bi-chat-left-text"></i> <?= e($f['customer_note']) ?></div><?php endif; ?>
              <?php if (!$old && !in_array($st, ['completed', 'cancelled'], true)): ?>
                <form method="post" enctype="multipart/form-data" action="<?= e(url('client/orders/' . $r['tracking_token'] . '/files')) ?>" class="d-flex gap-1 mt-1"><?= csrf_field() ?>
                  <input type="hidden" name="replaces" value="<?= (int) $f['id'] ?>">
                  <input type="file" name="file" class="form-control form-control-sm" required aria-label="<?= e(t('op.new_version')) ?>">
                  <button class="btn btn-sm btn-outline-secondary text-nowrap"><i class="bi bi-arrow-repeat"></i> <?= e(t('op.new_version')) ?></button></form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (!in_array($st, ['completed', 'cancelled'], true)): ?>
      <form method="post" enctype="multipart/form-data" action="<?= e(url('client/orders/' . $r['tracking_token'] . '/files')) ?>" class="mt-3" id="op-upload" data-max="<?= (int) $maxMb ?>"><?= csrf_field() ?>
        <div class="row g-2">
          <?php foreach ($items as $it): ?>
            <div class="col-md-6"><div class="op-drop" data-drop>
              <input type="file" name="files[<?= (int) $it['id'] ?>][]" multiple accept=".pdf,.ai,.eps,.svg,.psd,.tif,.tiff,.png,.jpg,.jpeg,.zip">
              <i class="bi bi-cloud-arrow-up"></i><div class="fw-semibold small"><?= e($it['label']) ?></div><div class="small op-muted"><?= e(t('op.drop_help', ['mb' => $maxMb])) ?></div>
              <ul class="op-flist"></ul>
              <input class="form-control form-control-sm mt-2" name="file_notes[<?= (int) $it['id'] ?>]" maxlength="500" placeholder="<?= e(t('op.file_note_ph')) ?>" onclick="event.stopPropagation()">
            </div></div>
          <?php endforeach; ?>
        </div>
        <div class="op-progress my-2" hidden><span></span></div>
        <div class="text-danger small" role="alert" data-error></div>
        <button class="btn op-btn-brand mt-2"><i class="bi bi-upload"></i> <?= e(t('op.upload')) ?></button>
      </form>
    <?php endif; ?>
  </div>
</section>

<!-- BAT -->
<section class="op-pane <?= $tab === 'proofs' ? 'active' : '' ?>" data-pane="proofs">
  <div class="op-card">
    <h2><i class="bi bi-patch-check"></i> <?= e(t('op.proofs')) ?></h2>
    <?php if (!$proofs): ?><p class="op-muted small mb-0"><?= e((int) $r['requires_proof'] ? t('op.proof_later') : t('op.no_proof')) ?></p><?php endif; ?>
    <?php foreach ($proofs as $pf): ?>
      <div class="d-flex flex-wrap align-items-center gap-2 p-2 border rounded-3 mb-2">
        <i class="bi bi-file-earmark-image fs-4"></i>
        <div class="flex-grow-1"><strong><?= e($pf['number']) ?></strong> — <?= e($pf['title']) ?><div class="small op-muted"><?= e(t('cp.status.' . $pf['status'])) ?><?= $pf['deadline'] ? ' · ' . e(t('op.before', ['d' => format_date($pf['deadline'], true)])) : '' ?></div></div>
        <?php if ($pf['url']): ?><a class="btn btn-sm op-btn-brand" href="<?= e($pf['url']) ?>"><i class="bi bi-eye"></i> <?= e(in_array($pf['status'], ['approved', 'rejected'], true) ? t('op.open_proof') : t('op.review_proof')) ?></a><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <p class="small op-muted mb-0 mt-2"><i class="bi bi-shield-lock"></i> <?= e(t('op.proof_rule')) ?></p>
  </div>
</section>

<!-- Paiement -->
<section class="op-pane <?= $tab === 'payment' ? 'active' : '' ?>" data-pane="payment">
  <div class="op-card">
    <h2><i class="bi bi-wallet2"></i> <?= e(t('op.payment')) ?> <span class="badge text-bg-<?= ['paid' => 'success', 'deposit_paid' => 'info', 'partial' => 'warning', 'unpaid' => 'danger'][$pay['status']] ?? 'secondary' ?> ms-1"><?= e(t('op.pay.' . $pay['status'])) ?></span></h2>
    <div class="op-pay mb-3">
      <div><small><?= e($pay['is_final'] ? t('op.total_ttc') : t('op.estimate_total')) ?></small><b><?= e($money($pay['total'])) ?></b></div>
      <div><small><?= e(t('op.deposit')) ?></small><b><?= e($money($pay['deposit'])) ?></b></div>
      <div><small><?= e(t('op.paid')) ?></small><b class="text-success"><?= e($money($pay['paid'])) ?></b></div>
      <div><small><?= e(t('op.balance')) ?></small><b><?= e($money(max(0, $pay['balance']))) ?></b></div>
    </div>
    <?php if ($pay['pending'] > 0): ?><div class="alert alert-info small"><i class="bi bi-hourglass-split"></i> <?= e(t('op.pay_pending', ['a' => $money($pay['pending'])])) ?></div><?php endif; ?>
    <?php if ($payments): ?>
      <div class="table-responsive mb-3"><table class="table op-table">
        <thead><tr><th><?= e(t('op.date')) ?></th><th><?= e(t('op.method')) ?></th><th class="text-end"><?= e(t('op.amount')) ?></th><th><?= e(t('op.status')) ?></th></tr></thead>
        <tbody><?php foreach ($payments as $p): ?><tr><td><?= e(format_date($p['created_at'], true)) ?></td><td><?= e(t('op.m.' . $p['method'])) ?><?= $p['reference'] ? ' · ' . e($p['reference']) : '' ?></td>
          <td class="text-end text-nowrap"><?= e($money($p['amount'])) ?></td>
          <td><span class="badge text-bg-<?= ['declared' => 'warning', 'confirmed' => 'success', 'rejected' => 'danger'][$p['status']] ?>"><?= e(t('op.ps.' . $p['status'])) ?></span><?= $p['reject_reason'] ? '<div class="small text-danger">' . e($p['reject_reason']) . '</div>' : '' ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
    <?php if ($r['sales_order_id'] && $pay['balance'] - $pay['pending'] > 0.004 && !$cancelled): ?>
      <div class="row g-3">
        <div class="col-lg-6">
          <div class="p-3 rounded-4 border h-100">
            <h3 class="h6 fw-bold"><i class="bi bi-bank"></i> <?= e(t('op.bank_transfer')) ?></h3>
            <pre class="small mb-2" style="white-space:pre-wrap;font-family:inherit"><?= e($bank) ?></pre>
            <div class="small op-muted"><?= e(t('op.transfer_ref', ['n' => (string) $r['number']])) ?></div>
            <hr><h3 class="h6 fw-bold"><i class="bi bi-shop"></i> <?= e(t('op.pay_shop')) ?></h3><div class="small op-muted"><?= e(t('op.pay_shop_text')) ?></div>
            <?php if (\App\Services\Portal\PortalPayments::onlineAvailable()): ?><hr><button class="btn btn-dark w-100" disabled><?= e(t('op.pay_online')) ?></button><?php endif; ?>
          </div>
        </div>
        <div class="col-lg-6">
          <form method="post" enctype="multipart/form-data" action="<?= e(url('client/orders/' . $r['tracking_token'] . '/pay')) ?>" class="p-3 rounded-4 border h-100"><?= csrf_field() ?>
            <h3 class="h6 fw-bold"><i class="bi bi-upload"></i> <?= e(t('op.declare_payment')) ?></h3>
            <div class="row g-2">
              <div class="col-6"><label class="form-label small" for="am"><?= e(t('op.amount')) ?> (DH)</label><input class="form-control" id="am" name="amount" inputmode="decimal" required value="<?= e(number_format($pay['deposit_due'] > 0 ? $pay['deposit_due'] : max(0, $pay['balance'] - $pay['pending']), 2, '.', '')) ?>"></div>
              <div class="col-6"><label class="form-label small" for="mt"><?= e(t('op.method')) ?></label><select class="form-select" id="mt" name="method"><option value="transfer"><?= e(t('op.m.transfer')) ?></option><option value="cheque"><?= e(t('op.m.cheque')) ?></option></select></div>
              <div class="col-12"><label class="form-label small" for="rf"><?= e(t('op.reference')) ?></label><input class="form-control" id="rf" name="reference" maxlength="100"></div>
              <div class="col-12"><label class="form-label small" for="pf"><?= e(t('op.proof_file')) ?></label><input class="form-control" type="file" id="pf" name="proof" accept=".pdf,.png,.jpg,.jpeg"></div>
              <div class="col-12"><input class="form-control" name="note" maxlength="500" placeholder="<?= e(t('op.optional_comment')) ?>"></div>
            </div>
            <button class="btn op-btn-brand w-100 mt-2" data-once><?= e(t('op.declare')) ?></button>
            <p class="small op-muted mt-2 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('op.declare_note')) ?></p>
          </form>
        </div>
      </div>
    <?php elseif (!$r['sales_order_id']): ?><p class="small op-muted mb-0"><?= e(t('op.pay_after_quote')) ?></p><?php endif; ?>
  </div>
</section>

<!-- Livraison -->
<section class="op-pane <?= $tab === 'delivery' ? 'active' : '' ?>" data-pane="delivery">
  <div class="op-card">
    <h2><i class="bi bi-truck"></i> <?= e(t('op.delivery')) ?></h2>
    <dl class="row small mb-0">
      <dt class="col-sm-4"><?= e(t('op.mode')) ?></dt><dd class="col-sm-8"><?= e(t('op.mode.' . $r['delivery_mode'])) ?><?= $r['delivery_fee'] > 0 ? ' (' . e($money($r['delivery_fee'])) . ')' : '' ?></dd>
      <?php if ($r['delivery_mode'] !== 'pickup'): ?>
        <dt class="col-sm-4"><?= e(t('op.recipient')) ?></dt><dd class="col-sm-8"><?= e($r['recipient']) ?> · <span dir="ltr"><?= e($r['recipient_phone']) ?></span></dd>
        <dt class="col-sm-4"><?= e(t('op.address')) ?></dt><dd class="col-sm-8"><?= e($r['delivery_address']) ?>, <?= e($r['delivery_city']) ?><?= $r['delivery_instructions'] ? '<br><span class="op-muted">' . e($r['delivery_instructions']) . '</span>' : '' ?></dd>
      <?php else: ?>
        <dt class="col-sm-4"><?= e(t('op.pickup_at')) ?></dt><dd class="col-sm-8"><?= e(trim(setting('business_address', '') . ' ' . setting('business_city', '')) ?: '—') ?></dd>
      <?php endif; ?>
      <dt class="col-sm-4"><?= e(t('op.delivery_status')) ?></dt><dd class="col-sm-8"><?= e(t('op.ds.' . $r['delivery_status'])) ?></dd>
      <?php if ($r['carrier'] || $r['carrier_reference']): ?><dt class="col-sm-4"><?= e(t('op.carrier')) ?></dt><dd class="col-sm-8"><?= e(trim($r['carrier'] . ' ' . $r['carrier_reference'])) ?></dd><?php endif; ?>
      <?php if ($r['desired_date']): ?><dt class="col-sm-4"><?= e(t('op.desired_date')) ?></dt><dd class="col-sm-8"><?= e(format_date($r['desired_date'])) ?></dd><?php endif; ?>
    </dl>
  </div>
</section>

<!-- Messages -->
<section class="op-pane <?= $tab === 'messages' ? 'active' : '' ?>" data-pane="messages">
  <div class="op-card">
    <h2><i class="bi bi-chat-dots"></i> <?= e(t('op.messages')) ?></h2>
    <div class="op-msgs mb-3">
      <?php if (!$messages): ?><p class="op-muted small"><?= e(t('op.no_messages')) ?></p><?php endif; ?>
      <?php foreach ($messages as $m): ?><div class="op-msg <?= $m['author_type'] === 'customer' ? 'me' : 'them' ?>"><?= e($m['body']) ?>
        <small><?= e($m['author_type'] === 'staff' ? ($m['user_name'] ?: 'HO CREATIVE') : t('op.you')) ?> · <?= e(format_date($m['created_at'], true)) ?></small></div><?php endforeach; ?>
    </div>
    <?php if (!$cancelled): ?>
    <form method="post" action="<?= e(url('client/orders/' . $r['tracking_token'] . '/message')) ?>" class="d-flex gap-2"><?= csrf_field() ?>
      <textarea class="form-control" name="body" rows="2" required minlength="2" maxlength="4000" placeholder="<?= e(t('op.message_ph')) ?>" aria-label="<?= e(t('op.message_ph')) ?>"></textarea>
      <button class="btn op-btn-brand align-self-end" aria-label="<?= e(t('op.send')) ?>"><i class="bi bi-send"></i></button>
    </form>
    <?php endif; ?>
  </div>
</section>

<!-- Documents -->
<section class="op-pane <?= $tab === 'documents' ? 'active' : '' ?>" data-pane="documents">
  <div class="op-card">
    <h2><i class="bi bi-file-earmark-pdf"></i> <?= e(t('op.documents')) ?></h2>
    <?php if (!$docs): ?><p class="op-muted small mb-0"><?= e(t('op.no_documents')) ?></p><?php endif; ?>
    <?php foreach ($docs as $d): ?>
      <div class="d-flex align-items-center gap-2 p-2 border rounded-3 mb-2">
        <i class="bi bi-file-earmark-pdf fs-4 text-danger"></i>
        <div class="flex-grow-1 small"><strong><?= e(t('op.doc.' . $d['type'])) ?> <?= e($d['number']) ?></strong><div class="op-muted"><?= e(format_date($d['date'])) ?> · <?= e($money($d['amount'])) ?></div></div>
        <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?= e(url('client/orders/' . $r['tracking_token'] . '/doc/' . $d['type'] . '/' . $d['id'])) ?>"><i class="bi bi-eye"></i></a>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('client/orders/' . $r['tracking_token'] . '/doc/' . $d['type'] . '/' . $d['id'], ['dl' => 1])) ?>" aria-label="<?= e(t('op.download')) ?>"><i class="bi bi-download"></i></a>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<script>window.OP_I18N = <?= json_encode(['too_big' => t('op.err.too_big', ['mb' => $maxMb]), 'bad_type' => t('op.err.bad_type'), 'error' => t('op.err.network'),
    'sending' => t('op.sending'), 'remove' => t('op.remove')], JSON_UNESCAPED_UNICODE) ?>;</script>
