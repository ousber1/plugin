<?php
/**
 * Messagerie WhatsApp unifiée — 3 colonnes (conversations / discussion / client & POS).
 * Variables : $account, $agents, $me, $tags, $templates, $pollSeconds, $aiEnabled, $openId, $startPhone, $startCustomer
 */
use App\Core\Auth;
use App\Core\Lang;
use App\Services\WhatsApp\WaPhone;

$boot = [
    'urls' => [
        'base' => url('whatsapp'), 'conversations' => url('whatsapp/api/conversations'), 'poll' => url('whatsapp/api/poll'),
        'conv' => url('whatsapp/api/conversations/0'), 'message' => url('whatsapp/api/messages/0'), 'start' => url('whatsapp/api/start'), 'me' => url('whatsapp/api/me'),
        'customers' => url('customers/lookup'), 'customer' => url('customers/0'), 'quotation' => url('quotations/0'), 'invoice' => url('invoices/0'),
        'order' => url('sales-orders/0'), 'production' => url('production/0'), 'sale' => url('sales/0'),
        'newQuotation' => url('quotations/create'), 'settings' => url('whatsapp/settings'),
    ],
    'me' => Auth::id(), 'locale' => Lang::locale(), 'poll' => $pollSeconds, 'ai' => $aiEnabled, 'openId' => $openId,
    'start' => ['phone' => $startPhone, 'customer' => $startCustomer],
    'can' => [
        'reply' => can('whatsapp.reply'), 'assign' => can('whatsapp.assign'), 'manage' => can('whatsapp.manage'),
        'customers' => can('customers.view'), 'customersCreate' => can('customers.create'), 'quotations' => can('quotations.view'),
        'quotationsCreate' => can('quotations.create'), 'convert' => can('quotations.convert'), 'invoices' => can('invoices.view'), 'production' => can('production.view'),
    ],
    'agents' => array_map(static fn($a) => ['id' => (int) $a['id'], 'name' => $a['full_name']], $agents),
    'tags' => array_map(static fn($t) => ['id' => (int) $t['id'], 'name' => $t['name'], 'color' => $t['color']], $tags),
    'templates' => array_map(static fn($t) => ['id' => (int) $t['id'], 'name' => $t['name'], 'language' => $t['language'], 'category' => $t['category'],
        'body' => $t['body_text'], 'params' => (int) $t['param_count']], $templates),
    'statuses' => ['production' => array_map(static fn($s) => $s[0], status_map('production')), 'quotation' => array_map(static fn($s) => $s[0], status_map('quotation')),
        'invoice' => array_map(static fn($s) => $s[0], status_map('invoice')), 'sales_order' => array_map(static fn($s) => $s[0], status_map('sales_order'))],
    'currency' => (string) setting('currency_symbol', 'DH'),
    'T' => Lang::prefixed('wa.'),
];
?>
<link rel="stylesheet" href="<?= e(asset('css/whatsapp.css')) ?>">
<div class="wa-app" id="waApp" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
  <script type="application/json" id="waBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

  <?php if (!$account): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2 mb-2">
      <i class="bi bi-exclamation-triangle"></i>
      <div class="flex-grow-1"><?= e(t('wa.no_account')) ?></div>
      <?php if (can('whatsapp.manage')): ?><a class="btn btn-sm btn-dark" href="<?= e(url('whatsapp/settings')) ?>"><?= e(t('wa.configure')) ?></a><?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="wa-shell" id="waShell" data-view="list">
    <!-- ============ Colonne 1 : conversations ============ -->
    <section class="wa-col wa-list" aria-label="<?= e(t('wa.conversations')) ?>">
      <header class="wa-list-head">
        <div class="d-flex align-items-center gap-2">
          <span class="wa-logo"><i class="bi bi-whatsapp"></i></span>
          <div class="flex-grow-1 min-w-0">
            <div class="fw-bold lh-1"><?= e(t('wa.inbox')) ?></div>
            <div class="small text-body-secondary text-truncate"><?= e($account ? ($account['verified_name'] ?: $account['name']) . ($account['display_phone'] ? ' · ' . $account['display_phone'] : '') : '—') ?></div>
          </div>
          <span class="badge rounded-pill text-bg-success" id="waUnreadTotal" title="<?= e(t('wa.unread')) ?>">0</span>
          <div class="dropdown">
            <button class="btn btn-sm btn-light wa-icon-btn" data-bs-toggle="dropdown" aria-label="<?= e(t('wa.menu')) ?>"><i class="bi bi-three-dots-vertical"></i></button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
              <li><h6 class="dropdown-header"><?= e(t('wa.my_status')) ?></h6></li>
              <li class="px-3 pb-2">
                <div class="form-check form-switch">
                  <input class="form-check-input" type="checkbox" id="waAvailable"<?= (int) $me['is_available'] === 1 ? ' checked' : '' ?>>
                  <label class="form-check-label small" for="waAvailable"><?= e(t('wa.available')) ?></label>
                </div>
                <input class="form-control form-control-sm mt-1" id="waSignature" maxlength="100" placeholder="<?= e(t('wa.signature')) ?>" value="<?= e((string) ($me['signature'] ?? '')) ?>">
              </li>
              <li><hr class="dropdown-divider"></li>
              <?php if (can('whatsapp.analytics')): ?><li><a class="dropdown-item" href="<?= e(url('whatsapp/dashboard')) ?>"><i class="bi bi-graph-up me-2"></i><?= e(t('wa.dashboard')) ?></a></li><?php endif; ?>
              <?php if (can('whatsapp.manage')): ?><li><a class="dropdown-item" href="<?= e(url('whatsapp/settings')) ?>"><i class="bi bi-gear me-2"></i><?= e(t('wa.settings')) ?></a></li><?php endif; ?>
              <li><hr class="dropdown-divider"></li>
              <?php foreach (Lang::LOCALES as $code => $label): ?>
                <li><form method="post" action="<?= e(url('whatsapp/locale')) ?>"><?= csrf_field() ?><input type="hidden" name="locale" value="<?= e($code) ?>">
                  <button class="dropdown-item<?= Lang::locale() === $code ? ' active' : '' ?>"><i class="bi bi-translate me-2"></i><?= e($label) ?></button></form></li>
              <?php endforeach; ?>
              <li><hr class="dropdown-divider"></li>
              <li><span class="dropdown-item-text small text-body-secondary"><kbd>/</kbd> <?= e(t('wa.kb_search')) ?> · <kbd>Alt</kbd>+<kbd>↑↓</kbd> <?= e(t('wa.kb_nav')) ?> · <kbd>Esc</kbd> <?= e(t('wa.kb_back')) ?></span></li>
            </ul>
          </div>
          <?php if (can('whatsapp.reply')): ?>
            <button class="btn btn-sm btn-success wa-icon-btn" id="waNewBtn" title="<?= e(t('wa.new_conversation')) ?>" aria-label="<?= e(t('wa.new_conversation')) ?>"><i class="bi bi-pencil-square"></i></button>
          <?php endif; ?>
        </div>
        <div class="wa-search mt-2">
          <i class="bi bi-search"></i>
          <input type="search" class="form-control form-control-sm" id="waSearch" placeholder="<?= e(t('wa.search')) ?>" autocomplete="off">
        </div>
        <div class="wa-chips mt-2" role="tablist" id="waBoxes">
          <button class="wa-chip active" data-box=""><?= e(t('wa.box_all')) ?></button>
          <button class="wa-chip" data-box="mine"><?= e(t('wa.box_mine')) ?></button>
          <button class="wa-chip" data-box="unassigned"><?= e(t('wa.box_unassigned')) ?></button>
          <button class="wa-chip" data-box="unread"><?= e(t('wa.box_unread')) ?></button>
          <button class="wa-chip" data-box="followup"><?= e(t('wa.box_followup')) ?></button>
        </div>
        <div class="wa-filters mt-2">
          <select class="form-select form-select-sm" id="waFStatus" aria-label="<?= e(t('wa.status')) ?>">
            <option value="active"><?= e(t('wa.st_active')) ?></option>
            <option value="open"><?= e(t('wa.st_open')) ?></option>
            <option value="pending"><?= e(t('wa.st_pending')) ?></option>
            <option value="closed"><?= e(t('wa.st_closed')) ?></option>
            <option value="all"><?= e(t('wa.st_all')) ?></option>
          </select>
          <select class="form-select form-select-sm" id="waFPriority" aria-label="<?= e(t('wa.priority')) ?>">
            <option value=""><?= e(t('wa.priority')) ?></option>
            <?php foreach (['urgent', 'high', 'normal', 'low'] as $p): ?><option value="<?= $p ?>"><?= e(t('wa.pr_' . $p)) ?></option><?php endforeach; ?>
          </select>
          <select class="form-select form-select-sm" id="waFTag" aria-label="<?= e(t('wa.tags')) ?>">
            <option value=""><?= e(t('wa.tags')) ?></option>
            <?php foreach ($tags as $tg): ?><option value="<?= (int) $tg['id'] ?>"><?= e($tg['name']) ?></option><?php endforeach; ?>
          </select>
          <?php if (can('whatsapp.assign')): ?>
          <select class="form-select form-select-sm" id="waFAgent" aria-label="<?= e(t('wa.agent')) ?>">
            <option value=""><?= e(t('wa.agent')) ?></option>
            <?php foreach ($agents as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['full_name']) ?></option><?php endforeach; ?>
          </select>
          <?php endif; ?>
        </div>
      </header>
      <div class="wa-conv-list" id="waConvList" role="listbox" tabindex="0" aria-label="<?= e(t('wa.conversations')) ?>">
        <div class="wa-skel"></div><div class="wa-skel"></div><div class="wa-skel"></div>
      </div>
    </section>

    <!-- ============ Colonne 2 : discussion ============ -->
    <section class="wa-col wa-chat" aria-label="<?= e(t('wa.chat')) ?>">
      <div class="wa-empty" id="waEmpty">
        <div class="wa-empty-art"><i class="bi bi-chat-square-text"></i></div>
        <h2 class="h5 fw-bold mt-3"><?= e(t('wa.empty_title')) ?></h2>
        <p class="text-body-secondary small mb-0"><?= e(t('wa.empty_text')) ?></p>
      </div>
      <div class="wa-chat-inner d-none" id="waChat">
        <header class="wa-chat-head">
          <button class="btn btn-sm btn-light wa-icon-btn wa-only-mobile" id="waBack" aria-label="<?= e(t('wa.back')) ?>"><i class="bi bi-arrow-left wa-flip"></i></button>
          <div class="wa-avatar" id="waChatAvatar"></div>
          <button class="wa-chat-title text-start" id="waChatTitleBtn" title="<?= e(t('wa.customer_info')) ?>">
            <div class="fw-bold text-truncate" id="waChatName"></div>
            <div class="small text-body-secondary text-truncate"><span id="waChatPhone" dir="ltr"></span> <span id="waWindow" class="wa-window"></span></div>
          </button>
          <div class="wa-head-actions">
            <div class="dropdown">
              <button class="btn btn-sm btn-light" data-bs-toggle="dropdown" id="waAssignBtn"><i class="bi bi-person-badge"></i> <span id="waAssignName" class="d-none d-xl-inline"></span></button>
              <ul class="dropdown-menu dropdown-menu-end shadow" id="waAssignMenu"></ul>
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('wa.status')) ?>">
              <button class="btn btn-light" data-status="open" title="<?= e(t('wa.st_open')) ?>"><i class="bi bi-envelope-open"></i></button>
              <button class="btn btn-light" data-status="pending" title="<?= e(t('wa.st_pending')) ?>"><i class="bi bi-hourglass-split"></i></button>
              <button class="btn btn-light" data-status="closed" title="<?= e(t('wa.close')) ?>"><i class="bi bi-check2-circle"></i></button>
            </div>
            <div class="dropdown">
              <button class="btn btn-sm btn-light wa-icon-btn" data-bs-toggle="dropdown" aria-label="<?= e(t('wa.more')) ?>"><i class="bi bi-three-dots-vertical"></i></button>
              <ul class="dropdown-menu dropdown-menu-end shadow">
                <li><h6 class="dropdown-header"><?= e(t('wa.priority')) ?></h6></li>
                <?php foreach (['urgent' => 'danger', 'high' => 'warning', 'normal' => 'secondary', 'low' => 'info'] as $p => $c): ?>
                  <li><button class="dropdown-item" data-priority="<?= $p ?>"><i class="bi bi-flag-fill text-<?= $c ?> me-2"></i><?= e(t('wa.pr_' . $p)) ?></button></li>
                <?php endforeach; ?>
                <li><hr class="dropdown-divider"></li>
                <li><button class="dropdown-item" id="waMarkUnread"><i class="bi bi-envelope me-2"></i><?= e(t('wa.mark_unread')) ?></button></li>
                <li><button class="dropdown-item" id="waFollowBtn"><i class="bi bi-alarm me-2"></i><?= e(t('wa.schedule_followup')) ?></button></li>
                <li><button class="dropdown-item" id="waHistoryBtn"><i class="bi bi-clock-history me-2"></i><?= e(t('wa.history')) ?></button></li>
              </ul>
            </div>
            <button class="btn btn-sm btn-light wa-icon-btn" id="waInfoToggle" aria-label="<?= e(t('wa.customer_info')) ?>" title="<?= e(t('wa.customer_info')) ?>"><i class="bi bi-layout-sidebar-reverse"></i></button>
          </div>
        </header>
        <div class="wa-messages" id="waMessages" aria-live="polite">
          <div class="text-center py-2"><button class="btn btn-sm btn-light d-none" id="waOlder"><?= e(t('wa.older')) ?></button></div>
          <div id="waMsgList"></div>
        </div>
        <div class="wa-ai-bar d-none" id="waAiBar"></div>
        <div class="wa-reply-bar d-none" id="waReplyBar">
          <div class="flex-grow-1 min-w-0"><div class="small fw-semibold text-success"><?= e(t('wa.replying_to')) ?></div><div class="small text-truncate" id="waReplyText"></div></div>
          <button class="btn btn-sm btn-link text-body" id="waReplyCancel" aria-label="<?= e(t('wa.cancel')) ?>"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="wa-window-bar d-none" id="waWindowBar">
          <i class="bi bi-lock"></i>
          <span class="flex-grow-1 small"><?= e(t('wa.window_closed')) ?></span>
          <button class="btn btn-sm btn-success" data-open-template><i class="bi bi-card-text"></i> <?= e(t('wa.send_template')) ?></button>
        </div>
        <?php if (can('whatsapp.reply')): ?>
        <form class="wa-composer" id="waComposer" autocomplete="off">
          <div class="wa-emoji-pop d-none" id="waEmojiPop" role="dialog" aria-label="Emoji"></div>
          <div class="wa-quick-pop d-none" id="waQuickPop"></div>
          <button type="button" class="btn wa-tool" id="waEmojiBtn" title="Emoji" aria-label="Emoji"><i class="bi bi-emoji-smile"></i></button>
          <label class="btn wa-tool mb-0" title="<?= e(t('wa.attach')) ?>" aria-label="<?= e(t('wa.attach')) ?>">
            <i class="bi bi-paperclip"></i><input type="file" id="waFile" class="d-none" accept="image/jpeg,image/png,image/webp,video/mp4,video/3gpp,audio/*,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt">
          </label>
          <button type="button" class="btn wa-tool" data-open-template title="<?= e(t('wa.templates')) ?>" aria-label="<?= e(t('wa.templates')) ?>"><i class="bi bi-card-text"></i></button>
          <?php if ($aiEnabled): ?>
          <button type="button" class="btn wa-tool wa-ai-btn" id="waAiBtn" title="<?= e(t('wa.ai_analyze')) ?>" aria-label="<?= e(t('wa.ai_analyze')) ?>"><i class="bi bi-stars"></i></button>
          <?php endif; ?>
          <textarea class="form-control" id="waText" rows="1" maxlength="4096" placeholder="<?= e(t('wa.type_message')) ?>" aria-label="<?= e(t('wa.type_message')) ?>"></textarea>
          <button type="submit" class="btn btn-success wa-send" id="waSend" aria-label="<?= e(t('wa.send')) ?>"><i class="bi bi-send-fill wa-flip"></i></button>
        </form>
        <div class="wa-file-preview d-none" id="waFilePreview">
          <i class="bi bi-file-earmark fs-4"></i>
          <div class="flex-grow-1 min-w-0"><div class="small fw-semibold text-truncate" id="waFileName"></div>
            <input class="form-control form-control-sm mt-1" id="waCaption" maxlength="1024" placeholder="<?= e(t('wa.caption')) ?>"></div>
          <button class="btn btn-sm btn-light" id="waFileCancel"><?= e(t('wa.cancel')) ?></button>
          <button class="btn btn-sm btn-success" id="waFileSend"><i class="bi bi-send"></i> <?= e(t('wa.send')) ?></button>
        </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- ============ Colonne 3 : client & POS ============ -->
    <aside class="wa-col wa-info" id="waInfo" aria-label="<?= e(t('wa.customer_info')) ?>">
      <header class="wa-info-head">
        <button class="btn btn-sm btn-light wa-icon-btn wa-only-narrow" id="waInfoClose" aria-label="<?= e(t('wa.close')) ?>"><i class="bi bi-x-lg"></i></button>
        <ul class="nav nav-pills nav-fill flex-grow-1 wa-tabs" role="tablist">
          <li class="nav-item"><button class="nav-link active" data-tab="customer"><i class="bi bi-person"></i> <?= e(t('wa.tab_customer')) ?></button></li>
          <li class="nav-item"><button class="nav-link" data-tab="notes"><i class="bi bi-sticky"></i> <?= e(t('wa.tab_notes')) ?> <span class="badge text-bg-secondary d-none" id="waNotesCount"></span></button></li>
        </ul>
      </header>
      <div class="wa-info-body" id="waInfoBody"><div class="text-center text-body-secondary small p-4"><?= e(t('wa.select_conversation')) ?></div></div>
    </aside>
  </div>

  <!-- ============ Modales ============ -->
  <div class="modal fade" id="waTplModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-card-text me-2"></i><?= e(t('wa.send_template')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <p class="small text-body-secondary"><?= e(t('wa.template_help')) ?></p>
      <select class="form-select mb-2" id="waTplSelect"></select>
      <div class="wa-tpl-preview mb-2" id="waTplPreview"></div>
      <div id="waTplParams"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal"><?= e(t('wa.cancel')) ?></button><button class="btn btn-success" id="waTplSend"><i class="bi bi-send"></i> <?= e(t('wa.send')) ?></button></div>
  </div></div></div>

  <div class="modal fade" id="waNewModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i><?= e(t('wa.new_conversation')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <?php if (can('customers.view')): ?>
      <label class="form-label small fw-semibold"><?= e(t('wa.pos_customer')) ?></label>
      <input class="form-control mb-1" id="waNewCustomerQ" placeholder="<?= e(t('wa.search_customer')) ?>">
      <div class="list-group mb-3 wa-lookup" id="waNewCustomerRes"></div>
      <?php endif; ?>
      <label class="form-label small fw-semibold"><?= e(t('wa.or_number')) ?></label>
      <input class="form-control" id="waNewPhone" dir="ltr" placeholder="+212 6 12 34 56 78" inputmode="tel">
      <div class="form-text"><?= e(t('wa.new_help')) ?></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal"><?= e(t('wa.cancel')) ?></button><button class="btn btn-success" id="waNewGo"><?= e(t('wa.open')) ?></button></div>
  </div></div></div>

  <div class="modal fade" id="waFwdModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-forward me-2"></i><?= e(t('wa.forward')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><input class="form-control mb-2" id="waFwdQ" placeholder="<?= e(t('wa.search')) ?>"><div class="list-group" id="waFwdList"></div></div>
  </div></div></div>

  <div class="modal fade" id="waCustModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-person-plus me-2"></i><?= e(t('wa.customer_link')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <?php if (can('customers.view')): ?>
      <label class="form-label small fw-semibold"><?= e(t('wa.link_existing')) ?></label>
      <input class="form-control mb-1" id="waLinkQ" placeholder="<?= e(t('wa.search_customer')) ?>">
      <div class="list-group mb-3 wa-lookup" id="waLinkRes"></div>
      <?php endif; ?>
      <?php if (can('customers.create')): ?>
      <hr><label class="form-label small fw-semibold"><?= e(t('wa.create_customer')) ?></label>
      <form id="waCreateCust" class="row g-2">
        <div class="col-12"><input class="form-control" name="full_name" required maxlength="150" placeholder="<?= e(t('wa.f_name')) ?>"></div>
        <div class="col-12"><input class="form-control" name="company_name" maxlength="190" placeholder="<?= e(t('wa.f_company')) ?>"></div>
        <div class="col-7"><input class="form-control" name="email" type="email" maxlength="190" placeholder="E-mail"></div>
        <div class="col-5"><input class="form-control" name="city" maxlength="100" placeholder="<?= e(t('wa.f_city')) ?>"></div>
        <div class="col-12"><button class="btn btn-success w-100"><i class="bi bi-person-plus"></i> <?= e(t('wa.create_customer')) ?></button></div>
      </form>
      <?php endif; ?>
    </div>
  </div></div></div>

  <div class="modal fade" id="waFollowModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-sm"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-alarm me-2"></i><?= e(t('wa.schedule_followup')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="d-flex flex-wrap gap-1 mb-2">
        <button class="btn btn-sm btn-light" data-fu="2h">+2 h</button><button class="btn btn-sm btn-light" data-fu="1d"><?= e(t('wa.tomorrow')) ?></button>
        <button class="btn btn-sm btn-light" data-fu="3d">+3 j</button><button class="btn btn-sm btn-light" data-fu="7d">+7 j</button>
      </div>
      <input type="datetime-local" class="form-control mb-2" id="waFuDate">
      <input class="form-control" id="waFuNote" maxlength="255" placeholder="<?= e(t('wa.note')) ?>">
    </div>
    <div class="modal-footer"><button class="btn btn-success w-100" id="waFuSave"><?= e(t('wa.save')) ?></button></div>
  </div></div></div>

  <div class="modal fade" id="waHistModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-clock-history me-2"></i><?= e(t('wa.history')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body p-0"><ul class="list-group list-group-flush small" id="waHistList"></ul></div>
  </div></div></div>

  <div class="modal fade" id="waAiModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-stars me-2 text-warning"></i><?= e(t('wa.ai_title')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" id="waAiBody"></div>
    <div class="modal-footer justify-content-between">
      <span class="small text-body-secondary"><i class="bi bi-shield-check"></i> <?= e(t('wa.ai_disclaimer')) ?></span>
      <div class="d-flex gap-2"><button class="btn btn-light" id="waAiUseReply"><i class="bi bi-reply"></i> <?= e(t('wa.ai_use_reply')) ?></button>
        <button class="btn btn-warning" id="waAiQuote"><i class="bi bi-file-earmark-plus"></i> <?= e(t('wa.ai_draft_quote')) ?></button></div>
    </div>
  </div></div></div>

  <div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:1090"><div class="toast align-items-center border-0" id="waToast" role="status"><div class="d-flex"><div class="toast-body" id="waToastBody"></div><button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button></div></div></div>
</div>
<script src="<?= e(asset('js/whatsapp.js')) ?>"></script>
