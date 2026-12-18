<?php
/**
 * Éditeur d'épreuve : informations, fichiers et versions (gauche), aperçu annoté (centre),
 * statut, décisions, commentaires, avis et historique (droite).
 */
use App\Core\Lang;
use App\Services\Proof\ProofService;

$p = $pr;
$canManage = can('proofs.manage');
$status = $p['status'];
$closed = in_array($status, ['cancelled'], true);
$waiting = in_array($status, ProofService::WAITING, true);
$current = null;
foreach ($versions as $v) {
    if ((int) $v['id'] === (int) $p['current_version_id']) {
        $current = $v;
    }
}
$flow = ['draft', 'proof_generated', 'sent', 'viewed', 'under_review', 'approved'];
$reached = ['draft' => 0, 'proof_generated' => 1, 'sent' => 2, 'resubmitted' => 2, 'viewed' => 3, 'under_review' => 4, 'changes_requested' => 4, 'revision_in_progress' => 4, 'approved' => 5, 'rejected' => 4, 'expired' => 2, 'cancelled' => 0][$status] ?? 0;
$late = $p['deadline'] && strtotime((string) $p['deadline']) < time() && in_array($status, ProofService::OPEN, true);
$customerName = ProofService::customerLabel($p);
$byParent = [];
foreach ($comments as $c) {
    $byParent[(int) ($c['parent_id'] ?? 0)][] = $c;
}
$annNo = [];
foreach ($comments as $c) {
    if ($c['annotation_id']) {
        $annNo[(int) $c['version_id']] = ($annNo[(int) $c['version_id']] ?? 0) + 1;
        $annNo['a' . $c['annotation_id']] = $annNo[(int) $c['version_id']];
    }
}
$actions = '';
if ($link) {
    $actions .= '<a class="btn btn-outline-dark" href="' . e($link) . '" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> ' . e(t('cp.open_portal')) . '</a>';
}
?>
<div class="cp" dir="<?= e(Lang::dir()) ?>">
<?php \App\Core\View::partial('cp_head', ['icon' => 'bi-patch-check', 'title' => e($p['number']) . ' <span class="badge fs-6 align-middle text-bg-' . e(ProofService::STATUS_TONE[$status]) . '">' . e(t('cp.status.' . $status)) . '</span>',
    'sub' => e($p['title']) . ' · ' . e($customerName), 'active' => '', 'back' => 'proofs/' . $p['id'], 'actions' => $actions]); ?>

<ol class="cp-steps" aria-label="<?= e(t('cp.f.status')) ?>">
  <?php foreach ($flow as $i => $s):
      $cls = $i < $reached ? 'done' : ($i === $reached ? 'now' : '');
      $label = t('cp.status.' . $s);
      if ($i === 4 && in_array($status, ['changes_requested', 'revision_in_progress', 'rejected'], true)) { $label = t('cp.status.' . $status); $cls = $status === 'rejected' ? 'bad' : 'now'; }
      if ($i === 2 && in_array($status, ['resubmitted', 'expired'], true)) { $label = t('cp.status.' . $status); $cls = $status === 'expired' ? 'bad' : 'now'; }
  ?><li class="<?= $cls ?>"><?= e($label) ?></li><?php endforeach; ?>
</ol>

<div class="cp-editor">
  <!-- ============================================================ GAUCHE -->
  <div class="cp-side cp-left">
    <details class="cp-panel" open><summary><i class="bi bi-receipt"></i> <?= e(t('cp.panel.order')) ?></summary><div class="cp-pbody">
      <dl class="cp-dl">
        <dt><?= e(t('cp.f.customer')) ?></dt><dd><a href="<?= e(url('customers/' . $p['customer_id'])) ?>"><?= e($customerName) ?></a><?php if ($p['company_name'] && $p['customer_name']): ?><br><span class="small text-body-secondary"><?= e($p['customer_name']) ?></span><?php endif; ?></dd>
        <dt><?= e(t('cp.f.contact')) ?></dt><dd class="small"><?= e(implode(' · ', array_filter([$p['customer_whatsapp'] ?: $p['customer_phone'], $p['customer_email']])) ?: '—') ?></dd>
        <?php if ($p['production_order_id']): ?><dt><?= e(t('cp.f.production')) ?></dt><dd><a href="<?= e(url('production/' . $p['production_order_id'])) ?>"><?= e($p['production_number']) ?></a> <?= status_badge('production', (string) $p['production_status']) ?></dd><?php endif; ?>
        <?php if ($p['sales_order_id']): ?><dt><?= e(t('cp.f.sales_order')) ?></dt><dd><a href="<?= e(url('sales-orders/' . $p['sales_order_id'])) ?>"><?= e($p['sales_order_number']) ?></a></dd><?php endif; ?>
        <dt><?= e(t('cp.f.category')) ?></dt><dd><?= e(t('cp.cat.' . $p['category'])) ?></dd>
        <dt><?= e(t('cp.f.designer')) ?></dt><dd><?= e($p['designer_name'] ?: '—') ?></dd>
        <dt><?= e(t('cp.f.deadline')) ?></dt><dd class="<?= $late ? 'cp-late' : '' ?>"><?= $p['deadline'] ? e(format_date($p['deadline'], true)) : '—' ?></dd>
        <dt><?= e(t('cp.f.created')) ?></dt><dd class="small"><?= e(format_date($p['created_at'], true)) ?> · <?= e($p['creator_name'] ?: '—') ?></dd>
        <dt><?= e(t('cp.f.portal')) ?></dt><dd class="small"><?= e($p['lang'] === 'ar' ? 'العربية' : 'Français') ?> · <?= $p['allow_download'] ? e(t('cp.download_on')) : e(t('cp.download_off')) ?><?= $p['require_otp'] ? ' · OTP' : '' ?></dd>
      </dl>
      <?php if ($p['instructions']): ?><div class="small mt-2 p-2 rounded bg-body-tertiary"><b><?= e(t('cp.f.instructions')) ?></b><br><?= nl2br(e($p['instructions'])) ?></div><?php endif; ?>
      <?php if ($p['internal_notes']): ?><div class="small mt-2 p-2 rounded border border-warning-subtle"><b><i class="bi bi-lock"></i> <?= e(t('cp.f.internal_notes')) ?></b><br><?= nl2br(e($p['internal_notes'])) ?></div><?php endif; ?>
      <?php if ($canManage && !$closed): ?>
        <button class="btn btn-sm btn-outline-secondary w-100 mt-2" type="button" data-bs-toggle="collapse" data-bs-target="#cpEdit"><i class="bi bi-pencil"></i> <?= e(t('cp.edit_details')) ?></button>
        <form id="cpEdit" class="collapse mt-2" method="post" action="<?= e(url('proofs/' . $p['id'])) ?>"><?= csrf_field() ?>
          <input class="form-control form-control-sm mb-1" name="title" value="<?= e($p['title']) ?>" required maxlength="190" aria-label="<?= e(t('cp.f.project')) ?>">
          <select class="form-select form-select-sm mb-1" name="category" aria-label="<?= e(t('cp.f.category')) ?>"><?php foreach (ProofService::CATEGORIES as $c): ?><option value="<?= $c ?>"<?= $p['category'] === $c ? ' selected' : '' ?>><?= e(t('cp.cat.' . $c)) ?></option><?php endforeach; ?></select>
          <label class="small"><?= e(t('cp.f.deadline')) ?></label><input type="datetime-local" class="form-control form-control-sm mb-1" name="deadline" value="<?= $p['deadline'] ? e(date('Y-m-d\TH:i', strtotime((string) $p['deadline']))) : '' ?>">
          <select class="form-select form-select-sm mb-1" name="designer_id" aria-label="<?= e(t('cp.f.designer')) ?>"><option value="">—</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $p['designer_id'] === (int) $u['id'] ? ' selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select>
          <textarea class="form-control form-control-sm mb-1" name="instructions" rows="3" placeholder="<?= e(t('cp.f.instructions')) ?>"><?= e($p['instructions']) ?></textarea>
          <textarea class="form-control form-control-sm mb-1" name="internal_notes" rows="2" placeholder="<?= e(t('cp.f.internal_notes')) ?>"><?= e($p['internal_notes']) ?></textarea>
          <select class="form-select form-select-sm mb-1" name="lang" aria-label="<?= e(t('cp.f.lang')) ?>"><option value="fr">Français</option><option value="ar"<?= $p['lang'] === 'ar' ? ' selected' : '' ?>>العربية</option></select>
          <label class="form-check form-switch small"><input class="form-check-input" type="checkbox" name="allow_download" value="1"<?= $p['allow_download'] ? ' checked' : '' ?>> <?= e(t('cp.f.allow_download')) ?></label>
          <label class="form-check form-switch small"><input class="form-check-input" type="checkbox" name="require_otp" value="1"<?= $p['require_otp'] ? ' checked' : '' ?>> <?= e(t('cp.f.require_otp')) ?></label>
          <button class="btn btn-sm btn-primary w-100 mt-1"><?= e(t('cp.save')) ?></button>
        </form>
      <?php endif; ?>
    </div></details>

    <section class="cp-panel"><h3><i class="bi bi-images"></i> <?= e(t('cp.panel.files')) ?></h3><div class="cp-pbody">
      <?php if ($draft): ?>
        <div class="small mb-2"><span class="badge text-bg-secondary"><?= e(t('cp.draft')) ?></span> <b>V<?= (int) $draft['version_no'] ?></b> — <?= e(t('cp.draft_help')) ?></div>
        <ul class="cp-files mb-2">
          <?php foreach ($draftFiles as $i => $f): ?>
            <li><span class="ic"><?php if ($f['thumb_path']): ?><img alt="" src="<?= e(url('proofs/' . $p['id'] . '/thumb/' . $f['id'])) ?>"><?php else: ?><i class="bi <?= $f['file_type'] === 'pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image' ?>"></i><?php endif; ?></span>
              <span class="min-w-0"><span class="n d-block" title="<?= e($f['original_name']) ?>"><?= e($f['original_name']) ?></span><span class="text-body-secondary"><?= strtoupper(e($f['file_type'])) ?> · <?= e(number_format($f['size_bytes'] / 1048576, 2, ',', ' ')) ?> Mo<?= $f['page_count'] > 1 ? ' · ' . (int) $f['page_count'] . ' p.' : '' ?></span></span>
              <?php if ($canManage): ?><span class="d-flex gap-1">
                <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/files/' . $f['id'] . '/move')) ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="-1"><button class="btn btn-sm btn-light px-1" <?= $i === 0 ? 'disabled' : '' ?> title="<?= e(t('cp.move_up')) ?>"><i class="bi bi-arrow-up"></i></button></form>
                <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/files/' . $f['id'] . '/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('cp.confirm_remove'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-light px-1 text-danger" title="<?= e(t('cp.remove')) ?>"><i class="bi bi-trash"></i></button></form>
              </span><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($canManage): ?>
          <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/files')) ?>" enctype="multipart/form-data" data-cp-upload><?= csrf_field() ?>
            <label class="cp-drop d-block" data-cp-drop><i class="bi bi-cloud-arrow-up fs-4 d-block"></i><?= e(t('cp.drop')) ?><br><span class="text-body-secondary"><?= e(t('cp.formats', ['mb' => $maxMb])) ?></span>
              <input type="file" name="files[]" multiple accept=".pdf,.png,.jpg,.jpeg,.tif,.tiff,.svg" class="d-none" data-cp-input></label>
            <?php if ($prodFiles): ?><details class="small mt-2"><summary><?= e(t('cp.create.from_order')) ?></summary>
              <?php foreach ($prodFiles as $pf): ?><label class="form-check"><input class="form-check-input" type="checkbox" name="production_files[]" value="<?= (int) $pf['id'] ?>"> <?= e($pf['original_name']) ?></label><?php endforeach; ?>
              <button class="btn btn-sm btn-outline-secondary mt-1"><?= e(t('cp.add_files')) ?></button></details><?php endif; ?>
          </form>
          <?php if ($draftFiles): ?>
            <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/publish')) ?>" class="mt-3 border-top pt-2"><?= csrf_field() ?>
              <label class="form-label small fw-semibold"><?= e(t('cp.version_note')) ?></label>
              <textarea class="form-control form-control-sm mb-1" name="note" rows="2" maxlength="4000" placeholder="<?= e(t('cp.version_note_ph')) ?>"></textarea>
              <?php if ($status === 'approved'): ?>
                <div class="alert alert-warning small py-1 px-2 mb-1"><i class="bi bi-exclamation-triangle"></i> <?= e(t('cp.replace_approved_warn')) ?></div>
                <input class="form-control form-control-sm mb-1" name="reason" required minlength="5" maxlength="500" placeholder="<?= e(t('cp.reason')) ?>">
              <?php endif; ?>
              <label class="form-check small"><input class="form-check-input" type="checkbox" name="send_now" value="1" checked> <?= e(t('cp.publish_and_send')) ?></label>
              <button class="btn btn-success btn-sm w-100 mt-1"><i class="bi bi-lock"></i> <?= e(t('cp.publish', ['n' => $draft['version_no']])) ?></button>
              <div class="form-text"><?= e(t('cp.publish_help')) ?></div>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      <?php else: ?>
        <p class="small text-body-secondary mb-2"><?= e(t('cp.no_draft')) ?></p>
        <?php if ($canManage && !$closed): ?><form method="post" action="<?= e(url('proofs/' . $p['id'] . '/draft')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-plus-lg"></i> <?= e(t('cp.new_version')) ?></button></form><?php endif; ?>
      <?php endif; ?>
    </div></section>

    <section class="cp-panel"><h3><i class="bi bi-stack"></i> <?= e(t('cp.panel.versions')) ?></h3><div class="cp-pbody">
      <ul class="cp-versions">
        <?php foreach ($versions as $v): $tone = ['draft' => 'secondary', 'current' => 'primary', 'superseded' => 'light', 'approved' => 'success', 'rejected' => 'danger'][$v['status']]; ?>
          <li><a class="<?= $viewVersion && (int) $viewVersion['id'] === (int) $v['id'] ? 'active' : '' ?>" href="<?= e(url('proofs/' . $p['id'], ['v' => $v['id']])) ?>">
            <span><b>V<?= (int) $v['version_no'] ?></b> <span class="text-body-secondary"><?= e(mb_strimwidth($v['label'], 0, 26, '…')) ?></span><br><span class="small text-body-secondary"><?= (int) $v['file_count'] ?> <?= e(t('cp.files')) ?> · <?= e(format_date($v['locked_at'] ?: $v['created_at'], true)) ?></span></span>
            <span class="badge text-bg-<?= $tone ?> border"><?= e(t('cp.vstatus.' . $v['status'])) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </div></section>
  </div>

  <!-- ============================================================ CENTRE -->
  <div class="cp-center d-flex flex-column gap-3 min-w-0">
    <?php \App\Core\View::partial('proof_viewer', ['viewer' => $viewer]); ?>
    <?php if ($viewVersion): ?>
      <section class="cp-panel"><h3><i class="bi bi-info-circle"></i> <?= e(t('cp.panel.version_details')) ?> — V<?= (int) $viewVersion['version_no'] ?></h3><div class="cp-pbody">
        <dl class="cp-dl">
          <dt><?= e(t('cp.f.label')) ?></dt><dd><?= e($viewVersion['label']) ?></dd>
          <dt><?= e(t('cp.f.status')) ?></dt><dd><?= e(t('cp.vstatus.' . $viewVersion['status'])) ?></dd>
          <?php if ($viewVersion['note']): ?><dt><?= e(t('cp.version_note')) ?></dt><dd><?= nl2br(e($viewVersion['note'])) ?></dd><?php endif; ?>
          <dt><?= e(t('cp.f.author')) ?></dt><dd><?= e($viewVersion['author'] ?: '—') ?></dd>
          <?php if ($viewVersion['sent_at']): ?><dt><?= e(t('cp.f.sent')) ?></dt><dd><?= e(format_date($viewVersion['sent_at'], true)) ?></dd><?php endif; ?>
          <dt>SHA-256</dt><dd class="cp-hash"><?= e($viewVersion['checksum'] ?: t('cp.not_locked')) ?></dd>
          <?php if ($current && (int) $current['id'] === (int) $viewVersion['id']): ?>
            <dt><?= e(t('cp.integrity')) ?></dt><dd><?= $integrity ? '<span class="text-danger"><i class="bi bi-x-octagon"></i> ' . e(implode(' ; ', $integrity)) . '</span>' : '<span class="text-success"><i class="bi bi-shield-check"></i> ' . e(t('cp.integrity_ok')) . '</span>' ?></dd>
          <?php endif; ?>
        </dl>
      </div></section>
    <?php endif; ?>
  </div>

  <!-- ============================================================ DROITE -->
  <div class="cp-side cp-right">
    <section class="cp-panel"><h3><i class="bi bi-flag"></i> <?= e(t('cp.panel.status')) ?></h3><div class="cp-pbody">
      <?php if ($p['production_order_id']): ?>
        <?php if ($clears && $p['override_version_id'] && $status !== 'approved'): ?>
          <div class="cp-gate ov mb-2"><i class="bi bi-shield-exclamation"></i><div><b><?= e(t('cp.gate.override')) ?></b><br><?= e($p['override_name']) ?> · <?= e(format_date($p['override_at'], true)) ?><br><i><?= e($p['override_reason']) ?></i></div></div>
        <?php elseif ($clears): ?>
          <div class="cp-gate ok mb-2"><i class="bi bi-unlock"></i><div><b><?= e(t('cp.gate.ok')) ?></b><br><?= e(t('cp.gate.ok_help')) ?></div></div>
        <?php else: ?>
          <div class="cp-gate no mb-2"><i class="bi bi-lock"></i><div><b><?= e(t('cp.gate.blocked')) ?></b><br><?= e(t('cp.gate.blocked_help')) ?></div></div>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($link): ?>
        <div class="input-group input-group-sm mb-2"><input class="form-control" readonly value="<?= e($link) ?>" aria-label="<?= e(t('cp.link')) ?>"><button class="btn btn-outline-secondary" type="button" data-cp-copy="<?= e($link) ?>" title="<?= e(t('cp.copy')) ?>"><i class="bi bi-clipboard"></i></button></div>
      <?php endif; ?>
      <?php if ($canManage && !$closed): ?>
        <div class="d-grid gap-1">
          <?php if ($current && in_array($status, ['proof_generated', 'expired'], true)): ?>
            <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/send')) ?>"><?= csrf_field() ?><button class="btn btn-primary btn-sm w-100"><i class="bi bi-send"></i> <?= e(t('cp.send')) ?></button></form>
          <?php elseif ($waiting): ?>
            <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/remind')) ?>"><?= csrf_field() ?><button class="btn btn-outline-primary btn-sm w-100"><i class="bi bi-bell"></i> <?= e(t('cp.remind_now')) ?></button></form>
          <?php endif; ?>
          <?php if (in_array($status, ['changes_requested', 'rejected'], true)): ?>
            <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/revision')) ?>"><?= csrf_field() ?><button class="btn btn-warning btn-sm w-100"><i class="bi bi-pencil-square"></i> <?= e(t('cp.start_revision')) ?></button></form>
          <?php endif; ?>
          <?php if ($current): ?>
            <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/link')) ?>" class="d-flex gap-1"><?= csrf_field() ?>
              <select class="form-select form-select-sm" name="days" aria-label="<?= e(t('cp.link_days')) ?>"><?php foreach ([3, 7, 14, 30, 60] as $d): ?><option value="<?= $d ?>"<?= $d === (int) setting('proof_link_days', 14) ? ' selected' : '' ?>><?= e(t('cp.days', ['n' => $d])) ?></option><?php endforeach; ?></select>
              <button class="btn btn-outline-secondary btn-sm text-nowrap"><i class="bi bi-link-45deg"></i> <?= e($link ? t('cp.new_link') : t('cp.create_link')) ?></button></form>
          <?php endif; ?>
          <?php if ($link): ?><form method="post" action="<?= e(url('proofs/' . $p['id'] . '/revoke')) ?>" onsubmit="return confirm(<?= e(json_encode(t('cp.confirm_revoke'))) ?>)"><?= csrf_field() ?><button class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-slash-circle"></i> <?= e(t('cp.revoke')) ?></button></form><?php endif; ?>
        </div>
        <?php if ($current && in_array($status, array_merge(ProofService::WAITING, ['proof_generated']), true)): ?>
          <details class="mt-2"><summary class="small fw-semibold"><i class="bi bi-telephone"></i> <?= e(t('cp.record_title')) ?></summary>
            <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/record-decision')) ?>" class="mt-2"><?= csrf_field() ?>
              <div class="form-text mb-1"><?= e(t('cp.record_help')) ?></div>
              <select class="form-select form-select-sm mb-1" name="decision" aria-label="<?= e(t('cp.f.decision')) ?>"><?php foreach (['approved', 'changes_requested', 'rejected'] as $d): ?><option value="<?= $d ?>"><?= e(t('cp.decision.' . $d)) ?></option><?php endforeach; ?></select>
              <input class="form-control form-control-sm mb-1" name="name" required minlength="2" placeholder="<?= e(t('cp.f.reviewer')) ?>" value="<?= e($p['customer_name']) ?>">
              <input class="form-control form-control-sm mb-1" name="contact" placeholder="<?= e(t('cp.f.contact')) ?>" value="<?= e($p['customer_whatsapp'] ?: $p['customer_phone']) ?>">
              <textarea class="form-control form-control-sm mb-1" name="comment" rows="2" placeholder="<?= e(t('cp.f.comment')) ?>"></textarea>
              <label class="form-check small"><input class="form-check-input" type="checkbox" name="confirm" value="1"> <?= e(t('cp.record_confirm')) ?></label>
              <div class="cpp-statement small my-1"><?= e($statement) ?></div>
              <button class="btn btn-sm btn-dark w-100"><?= e(t('cp.record_submit')) ?></button>
            </form></details>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (can('proofs.override') && $p['production_order_id'] && $current && !$closed): ?>
        <details class="mt-2"><summary class="small fw-semibold text-warning-emphasis"><i class="bi bi-shield-exclamation"></i> <?= e(t('cp.override_title')) ?></summary>
          <?php if ($p['override_version_id'] && (int) $p['override_version_id'] === (int) $p['current_version_id']): ?>
            <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/override/revoke')) ?>" class="mt-2"><?= csrf_field() ?><button class="btn btn-sm btn-outline-warning w-100"><?= e(t('cp.override_revoke')) ?></button></form>
          <?php else: ?>
            <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/override')) ?>" class="mt-2" onsubmit="return confirm(<?= e(json_encode(t('cp.override_confirm'))) ?>)"><?= csrf_field() ?>
              <div class="form-text mb-1"><?= e(t('cp.override_help')) ?></div>
              <textarea class="form-control form-control-sm mb-1" name="reason" rows="2" required minlength="10" maxlength="500" placeholder="<?= e(t('cp.override_reason')) ?>"></textarea>
              <button class="btn btn-sm btn-warning w-100"><?= e(t('cp.override_submit')) ?></button></form>
          <?php endif; ?>
        </details>
      <?php endif; ?>
      <?php if ($canManage && !$closed && $status !== 'approved'): ?>
        <details class="mt-2"><summary class="small text-danger"><i class="bi bi-x-circle"></i> <?= e(t('cp.cancel_title')) ?></summary>
          <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/cancel')) ?>" class="mt-2"><?= csrf_field() ?>
            <input class="form-control form-control-sm mb-1" name="reason" required placeholder="<?= e(t('cp.reason')) ?>"><button class="btn btn-sm btn-outline-danger w-100"><?= e(t('cp.cancel_submit')) ?></button></form></details>
      <?php endif; ?>
    </div></section>

    <section class="cp-panel"><h3><i class="bi bi-chat-square-text"></i> <?= e(t('cp.panel.comments')) ?> <span class="badge text-bg-secondary"><?= count($comments) ?></span></h3><div class="cp-pbody">
      <div class="cp-comments">
        <?php foreach ($byParent[0] ?? [] as $c):
            $kind = $c['is_internal'] ? 'internal' : $c['author_type'];
            $num = $c['annotation_id'] ? ($annNo['a' . $c['annotation_id']] ?? '•') : null; ?>
          <article class="cp-comment <?= e($kind) ?><?= $c['status'] === 'resolved' ? ' resolved' : '' ?>" id="cpc-<?= (int) $c['id'] ?>">
            <div class="h"><span><?php if ($num): ?><a href="#" class="cp-num text-decoration-none" style="--pv-c: <?= e($c['a_color'] ?: '#e11d48') ?>" data-cp-focus="<?= (int) $c['annotation_id'] ?>" title="<?= e(t('cp.show_on_artwork')) ?>"><?= e((string) $num) ?></a> <?php endif; ?>
              <b><?= e($c['author_type'] === 'staff' ? ($c['user_name'] ?: $c['author_name']) : ($c['author_name'] ?: t('cp.customer'))) ?></b>
              <?= $c['is_internal'] ? '<span class="badge text-bg-secondary">' . e(t('cp.internal')) . '</span>' : '' ?></span>
              <span>V<?= (int) $c['version_no'] ?> · <?= e(format_date($c['created_at'], true)) ?></span></div>
            <div class="body"><?= e($c['body']) ?></div>
            <?php if (!empty($byParent[(int) $c['id']])): ?><div class="replies">
              <?php foreach ($byParent[(int) $c['id']] as $rp): ?><div class="cp-comment <?= e($rp['is_internal'] ? 'internal' : $rp['author_type']) ?>" id="cpc-<?= (int) $rp['id'] ?>"><div class="h"><b><?= e($rp['author_type'] === 'staff' ? ($rp['user_name'] ?: $rp['author_name']) : ($rp['author_name'] ?: t('cp.customer'))) ?></b><span><?= e(format_date($rp['created_at'], true)) ?></span></div><div class="body"><?= e($rp['body']) ?></div></div><?php endforeach; ?>
            </div><?php endif; ?>
            <?php if ($canManage): ?>
              <div class="d-flex gap-2 mt-1 small">
                <a href="#" data-bs-toggle="collapse" data-bs-target="#cpr-<?= (int) $c['id'] ?>"><?= e(t('cp.reply')) ?></a>
                <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/comments/' . $c['id'] . '/resolve')) ?>"><?= csrf_field() ?><?php if ($c['status'] === 'resolved'): ?><input type="hidden" name="open" value="1"><?php endif; ?>
                  <button class="btn btn-link btn-sm p-0 small"><?= e($c['status'] === 'resolved' ? t('cp.reopen') : t('cp.resolve')) ?></button></form>
              </div>
              <form id="cpr-<?= (int) $c['id'] ?>" class="collapse mt-1" method="post" action="<?= e(url('proofs/' . $p['id'] . '/comments')) ?>"><?= csrf_field() ?>
                <input type="hidden" name="parent_id" value="<?= (int) $c['id'] ?>">
                <textarea class="form-control form-control-sm" name="body" rows="2" required maxlength="3000" aria-label="<?= e(t('cp.reply')) ?>"></textarea>
                <div class="d-flex justify-content-between align-items-center mt-1"><?php if (!$c['is_internal']): ?><label class="form-check small"><input class="form-check-input" type="checkbox" name="internal" value="1"> <?= e(t('cp.internal')) ?></label><?php else: ?><input type="hidden" name="internal" value="1"><span></span><?php endif; ?>
                  <button class="btn btn-sm btn-primary"><?= e(t('cp.send_reply')) ?></button></div>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
        <?php if (!$comments): ?><p class="small text-body-secondary mb-0"><?= e(t('cp.no_comments')) ?></p><?php endif; ?>
      </div>
      <?php if ($canManage && $current): ?>
        <form method="post" action="<?= e(url('proofs/' . $p['id'] . '/comments')) ?>" class="mt-2 border-top pt-2"><?= csrf_field() ?>
          <textarea class="form-control form-control-sm" name="body" rows="2" required maxlength="3000" placeholder="<?= e(t('cp.comment_ph')) ?>"></textarea>
          <div class="d-flex justify-content-between align-items-center mt-1"><label class="form-check small"><input class="form-check-input" type="checkbox" name="internal" value="1" checked> <?= e(t('cp.internal')) ?></label>
            <button class="btn btn-sm btn-outline-primary"><?= e(t('cp.add_comment')) ?></button></div>
        </form>
      <?php endif; ?>
    </div></section>

    <?php if ($approvals): ?>
    <section class="cp-panel"><h3><i class="bi bi-award"></i> <?= e(t('cp.panel.decisions')) ?></h3><div class="cp-pbody d-flex flex-column gap-2">
      <?php foreach ($approvals as $a): ?>
        <div class="small border rounded p-2">
          <div class="d-flex justify-content-between"><span class="badge text-bg-<?= $a['decision'] === 'approved' ? 'success' : ($a['decision'] === 'rejected' ? 'danger' : 'warning') ?>"><?= e(t('cp.decision.' . $a['decision'])) ?> · V<?= (int) $a['version_no'] ?></span><span class="text-body-secondary"><?= e(format_date($a['created_at'], true)) ?></span></div>
          <div class="mt-1"><b><?= e($a['reviewer_name']) ?></b> · <?= e(t('cp.method.' . $a['method'])) ?><?= $a['recorded_name'] ? ' (' . e($a['recorded_name']) . ')' : '' ?></div>
          <?php if ($a['comment']): ?><div class="text-body-secondary fst-italic">« <?= e(mb_strimwidth($a['comment'], 0, 220, '…')) ?> »</div><?php endif; ?>
          <?php if ($a['certificate_no']): ?><a class="btn btn-sm btn-outline-success mt-1" target="_blank" rel="noopener" href="<?= e(url('proofs/' . $p['id'] . '/certificate/' . $a['id'])) ?>"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('cp.certificate')) ?> <?= e($a['certificate_no']) ?></a><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div></section>
    <?php endif; ?>

    <details class="cp-panel"><summary><i class="bi bi-bell"></i> <?= e(t('cp.panel.notifications')) ?> <span class="badge text-bg-secondary"><?= count($notifications) ?></span></summary><div class="cp-pbody">
      <?php if (!$notifications): ?><p class="small text-body-secondary mb-0"><?= e(t('cp.none')) ?></p><?php endif; ?>
      <ul class="list-unstyled small mb-2">
        <?php foreach (array_slice($notifications, 0, 25) as $n): ?>
          <li class="mb-1"><i class="bi <?= ['whatsapp' => 'bi-whatsapp text-success', 'email' => 'bi-envelope', 'internal' => 'bi-bell'][$n['channel']] ?>"></i> <b><?= e(t('cp.event.' . $n['event'])) ?></b>
            <span class="badge text-bg-<?= in_array($n['status'], ['sent', 'queued'], true) ? 'success' : ($n['status'] === 'failed' ? 'danger' : 'light') ?> border"><?= e(t('cp.nstatus.' . $n['status'])) ?></span>
            <br><span class="text-body-secondary"><?= e(format_date($n['created_at'], true)) ?><?= $n['detail'] ? ' · ' . e($n['detail']) : '' ?></span></li>
        <?php endforeach; ?>
      </ul>
      <div class="small fw-semibold"><?= e(t('cp.reminders')) ?></div>
      <ul class="list-unstyled small mb-0">
        <?php foreach ($reminders as $r): ?><li><span class="badge text-bg-<?= ['pending' => 'primary', 'sent' => 'success', 'cancelled' => 'light', 'skipped' => 'light'][$r['status']] ?> border"><?= e(t('cp.rstatus.' . $r['status'])) ?></span> <?= e(t('cp.rkind.' . preg_replace('/_\d+$/', '', $r['kind']), ['h' => preg_replace('/\D/', '', $r['kind'])])) ?> · V<?= (int) $r['version_no'] ?> · <?= e(format_date($r['due_at'], true)) ?></li><?php endforeach; ?>
        <?php if (!$reminders): ?><li class="text-body-secondary"><?= e(t('cp.none')) ?></li><?php endif; ?>
      </ul>
    </div></details>

    <details class="cp-panel"><summary><i class="bi bi-clock-history"></i> <?= e(t('cp.panel.timeline')) ?></summary><div class="cp-pbody">
      <div class="small mb-2 <?= $chain['ok'] ? 'text-success' : 'text-danger' ?>"><i class="bi <?= $chain['ok'] ? 'bi-shield-check' : 'bi-shield-x' ?>"></i> <?= e($chain['ok'] ? t('cp.chain_ok', ['n' => $chain['count']]) : t('cp.chain_broken', ['id' => $chain['broken_at']])) ?></div>
      <ul class="cp-timeline">
        <?php foreach ($timeline as $ev):
            $c = str_starts_with($ev['action'], 'decision_approved') ? 'var(--bs-success)' : (str_starts_with($ev['action'], 'decision_') || $ev['action'] === 'override' ? 'var(--bs-warning)' : ($ev['actor_type'] === 'customer' ? 'var(--bs-info)' : 'var(--bs-secondary)')); ?>
          <li style="--t: <?= $c ?>"><time><?= e(format_date($ev['created_at'], true)) ?> · <?= e($ev['actor_type'] === 'staff' ? ($ev['user_name'] ?: $ev['actor_name'] ?: '—') : ($ev['actor_type'] === 'customer' ? ($ev['actor_name'] ?: t('cp.customer')) : t('cp.system'))) ?></time>
            <b><?= e(t('cp.audit.' . $ev['action'])) ?></b><?php if ($ev['details']): ?><div class="text-body-secondary"><?= e(mb_strimwidth($ev['details'], 0, 260, '…')) ?></div><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </div></details>

    <details class="cp-panel"><summary><i class="bi bi-key"></i> <?= e(t('cp.panel.links')) ?></summary><div class="cp-pbody">
      <ul class="list-unstyled small mb-0">
        <?php foreach ($tokens as $tk): $active = !$tk['revoked_at'] && strtotime((string) $tk['expires_at']) > time(); ?>
          <li class="mb-1"><span class="font-monospace"><?= e($tk['token_hint']) ?>…</span> <span class="badge text-bg-<?= $active ? 'success' : 'light' ?> border"><?= e($active ? t('cp.link_active') : ($tk['revoked_at'] ? t('cp.link_revoked_s') : t('cp.link_expired'))) ?></span>
            <br><span class="text-body-secondary"><?= e(t('cp.link_until', ['d' => format_date($tk['expires_at'], true)])) ?> · <?= (int) $tk['use_count'] ?> <?= e(t('cp.views')) ?><?= $tk['otp_verified_at'] ? ' · OTP ✓' : '' ?></span></li>
        <?php endforeach; ?>
        <?php if (!$tokens): ?><li class="text-body-secondary"><?= e(t('cp.none')) ?></li><?php endif; ?>
      </ul>
    </div></details>
  </div>
</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-cp-upload]').forEach(function (form) {
    var drop = form.querySelector('[data-cp-drop]'), input = form.querySelector('[data-cp-input]');
    input.addEventListener('change', function () { if (input.files.length) { drop.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + input.files.length + ' …'; form.submit(); } });
    ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) { if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change')); } });
  });
});
</script>
