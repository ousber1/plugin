<?php
/**
 * Configuration WhatsApp. Variables : $tab, $accounts, $edit, $webhookUrl, $templates, $automations, $variables, $tags, $agents, $events, $hours
 * Les secrets ne sont jamais affichés : seuls les indicateurs « configuré » le sont.
 */
use App\Core\Lang;

$tabs = ['account' => ['bi-plug', t('wa.s_account')], 'templates' => ['bi-card-text', t('wa.templates')], 'automations' => ['bi-robot', t('wa.s_automations')],
    'agents' => ['bi-people', t('wa.s_agents')], 'tags' => ['bi-tags', t('wa.tags')], 'general' => ['bi-sliders', t('wa.s_general')], 'events' => ['bi-broadcast', t('wa.s_events')]];
$tab = isset($tabs[$tab]) ? $tab : 'account';
$days = [1 => t('wa.d1'), 2 => t('wa.d2'), 3 => t('wa.d3'), 4 => t('wa.d4'), 5 => t('wa.d5'), 6 => t('wa.d6'), 7 => t('wa.d7')];
$approved = array_values(array_filter($templates, static fn($t) => $t['status'] === 'APPROVED'));
?>
<link rel="stylesheet" href="<?= e(asset('css/whatsapp.css')) ?>">
<div dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <div class="flex-grow-1">
    <h1 class="h4 fw-bold mb-0"><i class="bi bi-whatsapp text-success"></i> <?= e(t('wa.settings')) ?></h1>
    <div class="small text-body-secondary"><?= e(t('wa.s_sub')) ?></div>
  </div>
  <a class="btn btn-sm btn-success" href="<?= e(url('whatsapp')) ?>"><i class="bi bi-chat-dots"></i> <?= e(t('wa.inbox')) ?></a>
</div>
<ul class="nav nav-pills mb-3 flex-nowrap overflow-auto">
  <?php foreach ($tabs as $k => [$icon, $label]): ?>
    <li class="nav-item"><a class="nav-link text-nowrap<?= $tab === $k ? ' active' : '' ?>" href="<?= e(url('whatsapp/settings', ['tab' => $k])) ?>"><i class="bi <?= $icon ?>"></i> <?= e($label) ?></a></li>
  <?php endforeach; ?>
</ul>

<?php if ($tab === 'account'): ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm"><div class="card-body">
      <h2 class="h6 fw-bold"><?= e($edit ? t('wa.s_edit_account') : t('wa.s_new_account')) ?></h2>
      <form method="post" action="<?= e(url('whatsapp/settings/account')) ?>" class="row g-2" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <div class="col-md-6"><label class="form-label small fw-semibold"><?= e(t('wa.s_name')) ?></label><input class="form-control" name="name" required maxlength="100" value="<?= e(old('name', $edit['name'] ?? 'HO CREATIVE')) ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold"><?= e(t('wa.s_api_version')) ?></label><input class="form-control" name="api_version" required pattern="v\d{2}\.\d" value="<?= e(old('api_version', $edit['api_version'] ?? 'v21.0')) ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Phone Number ID</label><input class="form-control" name="phone_number_id" required inputmode="numeric" dir="ltr" value="<?= e(old('phone_number_id', $edit['phone_number_id'] ?? '')) ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">WhatsApp Business Account ID (WABA)</label><input class="form-control" name="waba_id" required inputmode="numeric" dir="ltr" value="<?= e(old('waba_id', $edit['waba_id'] ?? '')) ?>"></div>
        <div class="col-12"><label class="form-label small fw-semibold"><?= e(t('wa.s_token')) ?> <?= !empty($edit['has_token']) ? '<span class="badge text-bg-success">' . e(t('wa.s_configured')) . '</span>' : '' ?></label>
          <input class="form-control font-monospace" type="password" name="access_token" dir="ltr" autocomplete="new-password" placeholder="<?= e(!empty($edit['has_token']) ? t('wa.s_keep') : 'EAAG…') ?>"<?= $edit ? '' : ' required' ?>>
          <div class="form-text"><?= e(t('wa.s_token_help')) ?></div></div>
        <div class="col-12"><label class="form-label small fw-semibold"><?= e(t('wa.s_app_secret')) ?> <?= !empty($edit['has_secret']) ? '<span class="badge text-bg-success">' . e(t('wa.s_configured')) . '</span>' : '<span class="badge text-bg-danger">' . e(t('wa.s_required_webhook')) . '</span>' ?></label>
          <input class="form-control font-monospace" type="password" name="app_secret" dir="ltr" autocomplete="new-password" placeholder="<?= e(!empty($edit['has_secret']) ? t('wa.s_keep') : '') ?>">
          <div class="form-text"><?= e(t('wa.s_secret_help')) ?></div></div>
        <div class="col-md-6"><label class="form-label small fw-semibold"><?= e(t('wa.s_verify_token')) ?></label>
          <input class="form-control font-monospace" name="verify_token" dir="ltr" pattern="[A-Za-z0-9_\-]{12,64}" value="<?= e(old('verify_token', $edit['verify_token'] ?? '')) ?>" placeholder="<?= e(t('wa.s_auto')) ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold"><?= e(t('wa.s_graph_url')) ?></label>
          <input class="form-control font-monospace" name="graph_base_url" dir="ltr" value="<?= e(old('graph_base_url', $edit['graph_base_url'] ?? 'https://graph.facebook.com')) ?>"></div>
        <div class="col-12 d-flex gap-3">
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="accActive"<?= !$edit || $edit['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="accActive"><?= e(t('wa.s_active')) ?></label></div>
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="accDefault"<?= !$edit || $edit['is_default'] ? ' checked' : '' ?>><label class="form-check-label" for="accDefault"><?= e(t('wa.s_default')) ?></label></div>
        </div>
        <div class="col-12"><button class="btn btn-success"><i class="bi bi-save"></i> <?= e(t('wa.save')) ?></button>
          <?php if ($edit): ?><a class="btn btn-light" href="<?= e(url('whatsapp/settings', ['tab' => 'account', 'account' => 0])) ?>"><?= e(t('wa.s_add_number')) ?></a><?php endif; ?></div>
      </form>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-link-45deg"></i> <?= e(t('wa.s_webhook')) ?></h2>
      <label class="form-label small"><?= e(t('wa.s_callback')) ?></label>
      <div class="input-group input-group-sm mb-2"><input class="form-control font-monospace" readonly dir="ltr" value="<?= e($webhookUrl) ?>" id="whUrl"><button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('whUrl').value)"><i class="bi bi-clipboard"></i></button></div>
      <?php if ($edit): ?>
      <label class="form-label small"><?= e(t('wa.s_verify_token')) ?></label>
      <div class="input-group input-group-sm mb-2"><input class="form-control font-monospace" readonly dir="ltr" value="<?= e($edit['verify_token']) ?>" id="whTok"><button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('whTok').value)"><i class="bi bi-clipboard"></i></button></div>
      <?php endif; ?>
      <ol class="small ps-3 mb-0 text-body-secondary"><li><?= e(t('wa.s_step1')) ?></li><li><?= e(t('wa.s_step2')) ?></li><li><?= e(t('wa.s_step3')) ?></li><li><?= e(t('wa.s_step4')) ?></li></ol>
    </div></div>
    <?php foreach ($accounts as $a): ?>
    <div class="card border-0 shadow-sm mb-2"><div class="card-body">
      <div class="d-flex align-items-center gap-2">
        <span class="wa-logo"><i class="bi bi-whatsapp"></i></span>
        <div class="flex-grow-1 min-w-0"><div class="fw-semibold text-truncate"><?= e($a['verified_name'] ?: $a['name']) ?> <?= $a['is_default'] ? '<span class="badge text-bg-dark">' . e(t('wa.s_default_short')) . '</span>' : '' ?> <?= $a['is_active'] ? '' : '<span class="badge text-bg-secondary">' . e(t('wa.s_inactive')) . '</span>' ?></div>
          <div class="small text-body-secondary" dir="ltr"><?= e($a['display_phone'] ?: ('ID ' . $a['phone_number_id'])) ?></div></div>
        <a class="btn btn-sm btn-light" href="<?= e(url('whatsapp/settings', ['tab' => 'account', 'account' => $a['id']])) ?>"><i class="bi bi-pencil"></i></a>
      </div>
      <div class="small mt-2">
        <?php if ($a['last_check_at']): ?>
          <span class="<?= $a['last_check_ok'] ? 'text-success' : 'text-danger' ?>"><i class="bi bi-<?= $a['last_check_ok'] ? 'check-circle' : 'x-circle' ?>"></i> <?= e(t('wa.s_last_check')) ?> <?= e(date('d/m/Y H:i', strtotime($a['last_check_at']))) ?></span>
          <?php if (!$a['last_check_ok'] && $a['last_error']): ?><div class="text-danger"><?= e($a['last_error']) ?></div><?php endif; ?>
        <?php else: ?><span class="text-body-secondary"><?= e(t('wa.s_never_checked')) ?></span><?php endif; ?>
        <div class="text-body-secondary"><?= e(t('wa.s_last_webhook')) ?> <?= $a['last_webhook_at'] ? e(date('d/m/Y H:i', strtotime($a['last_webhook_at']))) : '—' ?></div>
      </div>
      <div class="d-flex gap-2 mt-2">
        <form method="post" action="<?= e(url('whatsapp/settings/account/' . $a['id'] . '/test')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-success"><i class="bi bi-plug"></i> <?= e(t('wa.s_test')) ?></button></form>
        <form method="post" action="<?= e(url('whatsapp/settings/account/' . $a['id'] . '/templates')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat"></i> <?= e(t('wa.s_sync')) ?></button></form>
      </div>
    </div></div>
    <?php endforeach; ?>
  </div>
</div>

<?php elseif ($tab === 'templates'): ?>
<div class="card border-0 shadow-sm"><div class="card-body">
  <div class="d-flex align-items-center mb-2"><h2 class="h6 fw-bold mb-0 flex-grow-1"><?= e(t('wa.templates')) ?> (<?= count($templates) ?>)</h2>
    <?php if ($accounts): ?><form method="post" action="<?= e(url('whatsapp/settings/account/' . $accounts[0]['id'] . '/templates')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-primary"><i class="bi bi-arrow-repeat"></i> <?= e(t('wa.s_sync')) ?></button></form><?php endif; ?></div>
  <p class="small text-body-secondary"><?= e(t('wa.s_tpl_help')) ?></p>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr class="small text-body-secondary"><th><?= e(t('wa.s_name')) ?></th><th><?= e(t('wa.s_lang')) ?></th><th><?= e(t('wa.s_category')) ?></th><th><?= e(t('wa.status')) ?></th><th><?= e(t('wa.s_body')) ?></th><th class="text-end">{{n}}</th></tr></thead>
    <tbody>
      <?php foreach ($templates as $tp): ?>
        <tr><td class="fw-semibold font-monospace small"><?= e($tp['name']) ?></td><td><?= e($tp['language']) ?></td><td class="small"><?= e($tp['category']) ?></td>
          <td><span class="badge <?= $tp['status'] === 'APPROVED' ? 'text-bg-success' : ($tp['status'] === 'REJECTED' || $tp['status'] === 'DELETED' ? 'text-bg-danger' : 'text-bg-warning') ?>"><?= e($tp['status']) ?></span></td>
          <td class="small" style="max-width:420px"><?= nl2br(e(mb_strimwidth((string) $tp['body_text'], 0, 220, '…'))) ?></td><td class="text-end"><?= (int) $tp['param_count'] ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$templates): ?><tr><td colspan="6" class="text-center text-body-secondary small py-4"><?= e(t('wa.no_templates')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div></div>

<?php elseif ($tab === 'automations'): ?>
<div class="alert alert-info small"><i class="bi bi-shield-check"></i> <?= e(t('wa.s_auto_policy')) ?></div>
<div class="row g-3">
  <?php foreach ($automations as $au):
      $isReply = in_array($au['code'], ['welcome', 'business_hours'], true);
      $isInternal = $au['code'] === 'new_customer';
      $hasDelay = in_array($au['code'], ['quotation_followup', 'payment_reminder', 'feedback'], true); ?>
  <div class="col-xl-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <form method="post" action="<?= e(url('whatsapp/settings/automations/' . $au['code'])) ?>">
      <?= csrf_field() ?>
      <div class="d-flex align-items-center gap-2 mb-2">
        <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="is_enabled" value="1" id="au<?= $au['id'] ?>"<?= $au['is_enabled'] ? ' checked' : '' ?>></div>
        <label class="fw-semibold flex-grow-1" for="au<?= $au['id'] ?>"><?= e(t('wa.au_' . $au['code'])) ?></label>
        <span class="badge <?= $isReply ? 'text-bg-light border' : ($isInternal ? 'text-bg-secondary' : 'text-bg-primary') ?>"><?= e($isReply ? t('wa.au_type_reply') : ($isInternal ? t('wa.au_type_internal') : t('wa.au_type_business'))) ?></span>
      </div>
      <div class="small text-body-secondary mb-2"><?= e(t('wa.au_help_' . $au['code'])) ?></div>
      <?php if (!$isInternal): ?>
        <label class="form-label small fw-semibold"><?= e($isReply ? t('wa.au_text') : t('wa.au_text_window')) ?></label>
        <textarea class="form-control form-control-sm mb-2" name="message_text" rows="2" maxlength="2000"><?= e((string) $au['message_text']) ?></textarea>
        <?php if (!$isReply): ?>
          <div class="row g-2">
            <div class="col-md-7"><label class="form-label small fw-semibold"><?= e(t('wa.au_template')) ?></label>
              <select class="form-select form-select-sm" name="template"><option value="">—</option>
                <?php foreach ($approved as $tp): $v = $tp['name'] . '|' . $tp['language']; ?>
                  <option value="<?= e($v) ?>"<?= $au['template_name'] === $tp['name'] && $au['template_language'] === $tp['language'] ? ' selected' : '' ?>><?= e($tp['name'] . ' (' . $tp['language'] . ') — ' . $tp['param_count'] . ' var.') ?></option>
                <?php endforeach; ?>
              </select></div>
            <div class="col-md-5"><label class="form-label small fw-semibold"><?= e(t('wa.au_params')) ?></label>
              <input class="form-control form-control-sm font-monospace" name="template_params" value="<?= e((string) $au['template_params']) ?>" placeholder="customer_name,number"></div>
          </div>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($hasDelay): ?>
        <div class="input-group input-group-sm mt-2" style="max-width:240px"><span class="input-group-text"><?= e(t('wa.au_delay')) ?></span><input class="form-control" type="number" name="delay_days" min="0" max="60" value="<?= (int) $au['delay_days'] ?>"><span class="input-group-text"><?= e(t('wa.days')) ?></span></div>
      <?php endif; ?>
      <div class="d-flex align-items-center mt-2"><span class="small text-body-secondary flex-grow-1"><?= $au['last_run_at'] ? e(t('wa.au_last') . ' ' . date('d/m/Y H:i', strtotime($au['last_run_at']))) : '' ?></span>
        <button class="btn btn-sm btn-success"><?= e(t('wa.save')) ?></button></div>
    </form>
  </div></div></div>
  <?php endforeach; ?>
</div>
<div class="card border-0 shadow-sm mt-3"><div class="card-body small">
  <strong><?= e(t('wa.au_variables')) ?></strong>
  <?php foreach ($variables as $k => $label): ?><span class="badge text-bg-light border font-monospace ms-1">{<?= e($k) ?>}</span> <?= e($label) ?><?php endforeach; ?>
</div></div>

<?php elseif ($tab === 'agents'): ?>
<form method="post" action="<?= e(url('whatsapp/settings/agents')) ?>" class="card border-0 shadow-sm"><div class="card-body">
  <?= csrf_field() ?>
  <p class="small text-body-secondary"><?= e(t('wa.s_agents_help')) ?></p>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr class="small text-body-secondary"><th><?= e(t('wa.agent')) ?></th><th><?= e(t('wa.s_role')) ?></th><th class="text-center"><?= e(t('wa.available')) ?></th><th class="text-center"><?= e(t('wa.s_auto_assign')) ?></th><th><?= e(t('wa.s_max_open')) ?></th><th class="text-end"><?= e(t('wa.open_now')) ?></th><th><?= e(t('wa.s_last_seen')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($agents as $ag): $avail = $ag['is_available'] === null ? 1 : (int) $ag['is_available']; $auto = $ag['auto_assign'] === null ? 1 : (int) $ag['auto_assign']; ?>
      <tr><td class="fw-semibold"><?= e($ag['full_name']) ?></td><td class="small"><?= e($ag['role']) ?></td>
        <td class="text-center"><input class="form-check-input" type="checkbox" name="agents[<?= (int) $ag['id'] ?>][is_available]" value="1"<?= $avail ? ' checked' : '' ?>></td>
        <td class="text-center"><input class="form-check-input" type="checkbox" name="agents[<?= (int) $ag['id'] ?>][auto_assign]" value="1"<?= $auto ? ' checked' : '' ?>></td>
        <td style="max-width:90px"><input class="form-control form-control-sm" type="number" min="1" max="500" name="agents[<?= (int) $ag['id'] ?>][max_open]" value="<?= (int) ($ag['max_open'] ?? 30) ?>"></td>
        <td class="text-end"><?= (int) $ag['open_count'] ?></td><td class="small text-body-secondary"><?= $ag['last_seen_at'] ? e(date('d/m H:i', strtotime($ag['last_seen_at']))) : '—' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <button class="btn btn-success"><?= e(t('wa.save')) ?></button>
</div></form>

<?php elseif ($tab === 'tags'): ?>
<div class="row g-3">
  <div class="col-lg-5"><form method="post" action="<?= e(url('whatsapp/settings/tags')) ?>" class="card border-0 shadow-sm"><div class="card-body">
    <?= csrf_field() ?>
    <h2 class="h6 fw-bold"><?= e(t('wa.s_new_tag')) ?></h2>
    <div class="input-group"><input type="color" class="form-control form-control-color" name="color" value="#0d6efd"><input class="form-control" name="name" required maxlength="50" placeholder="<?= e(t('wa.s_name')) ?>"><button class="btn btn-success"><?= e(t('wa.add')) ?></button></div>
  </div></form></div>
  <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
    <?php foreach ($tags as $tg): ?>
      <div class="d-flex align-items-center gap-2 py-1 border-bottom">
        <span class="wa-tag" style="--c:<?= e($tg['color']) ?>"><?= e($tg['name']) ?></span><span class="small text-body-secondary flex-grow-1"><?= (int) $tg['uses'] ?> <?= e(t('wa.conversations')) ?></span>
        <form method="post" action="<?= e(url('whatsapp/settings/tags/' . $tg['id'] . '/delete')) ?>" onsubmit="return confirm('<?= e(t('wa.confirm_delete')) ?>')"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger"><i class="bi bi-trash"></i></button></form>
      </div>
    <?php endforeach; ?>
  </div></div></div>
</div>

<?php elseif ($tab === 'general'): ?>
<form method="post" action="<?= e(url('whatsapp/settings/general')) ?>" class="row g-3">
  <?= csrf_field() ?>
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h6 fw-bold"><?= e(t('wa.s_options')) ?></h2>
    <?php foreach (['wa_auto_assign' => [true, 's_opt_assign'], 'wa_inbound_consent' => [false, 's_opt_consent'], 'wa_ai_enabled' => [true, 's_opt_ai']] as $k => [$def, $lbl]): ?>
      <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="<?= $k ?>" value="1" id="<?= $k ?>"<?= setting($k, $def) ? ' checked' : '' ?>><label class="form-check-label" for="<?= $k ?>"><?= e(t('wa.' . $lbl)) ?></label></div>
    <?php endforeach; ?>
    <input type="hidden" name="wa_enabled" value="1">
    <div class="row g-2 mt-1">
      <div class="col-sm-4"><label class="form-label small fw-semibold"><?= e(t('wa.s_poll')) ?></label><div class="input-group input-group-sm"><input class="form-control" type="number" min="3" max="60" name="wa_poll_seconds" value="<?= (int) setting('wa_poll_seconds', 5) ?>"><span class="input-group-text">s</span></div></div>
      <div class="col-sm-4"><label class="form-label small fw-semibold"><?= e(t('wa.s_media_max')) ?></label><div class="input-group input-group-sm"><input class="form-control" type="number" min="1" max="100" name="wa_media_max_mb" value="<?= (int) setting('wa_media_max_mb', 16) ?>"><span class="input-group-text">Mo</span></div></div>
      <div class="col-sm-4"><label class="form-label small fw-semibold"><?= e(t('wa.s_retention')) ?></label><div class="input-group input-group-sm"><input class="form-control" type="number" min="3" max="365" name="wa_event_retention_days" value="<?= (int) setting('wa_event_retention_days', 30) ?>"><span class="input-group-text"><?= e(t('wa.days')) ?></span></div></div>
    </div>
  </div></div></div>
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h6 fw-bold"><?= e(t('wa.s_hours')) ?></h2>
    <p class="small text-body-secondary"><?= e(t('wa.s_hours_help')) ?></p>
    <?php foreach ($days as $d => $label): $h = $hours[(string) $d] ?? null; ?>
      <div class="d-flex align-items-center gap-2 mb-1"><span class="small fw-semibold" style="width:90px"><?= e($label) ?></span>
        <input type="time" class="form-control form-control-sm" name="open_<?= $d ?>" value="<?= e($h[0] ?? '') ?>"><span>→</span><input type="time" class="form-control form-control-sm" name="close_<?= $d ?>" value="<?= e($h[1] ?? '') ?>"></div>
    <?php endforeach; ?>
    <div class="form-text"><?= e(t('wa.s_closed_day')) ?></div>
  </div></div></div>
  <div class="col-12"><button class="btn btn-success"><i class="bi bi-save"></i> <?= e(t('wa.save')) ?></button></div>
</form>

<?php else: ?>
<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h6 fw-bold"><?= e(t('wa.s_events')) ?></h2>
  <p class="small text-body-secondary"><?= e(t('wa.s_events_help')) ?></p>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr class="small text-body-secondary"><th>#</th><th><?= e(t('wa.s_received')) ?></th><th><?= e(t('wa.status')) ?></th><th><?= e(t('wa.s_attempts')) ?></th><th><?= e(t('wa.s_size')) ?></th><th><?= e(t('wa.error')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($events as $ev): ?>
      <tr><td><?= (int) $ev['id'] ?></td><td class="small"><?= e(date('d/m/Y H:i:s', strtotime($ev['created_at']))) ?></td>
        <td><span class="badge <?= ['processed' => 'text-bg-success', 'failed' => 'text-bg-danger', 'ignored' => 'text-bg-secondary', 'received' => 'text-bg-warning'][$ev['status']] ?>"><?= e($ev['status']) ?></span></td>
        <td><?= (int) $ev['attempts'] ?></td><td class="small"><?= number_format((int) $ev['size'] / 1024, 1, ',', ' ') ?> Ko</td><td class="small text-danger"><?= e((string) $ev['error']) ?></td>
        <td class="text-end"><?php if ($ev['status'] === 'failed'): ?><form method="post" action="<?= e(url('whatsapp/settings/events/' . $ev['id'] . '/retry')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary py-0"><?= e(t('wa.retry')) ?></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$events): ?><tr><td colspan="7" class="text-center text-body-secondary small py-4"><?= e(t('wa.s_no_events')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div></div>
<?php endif; ?>
</div>
