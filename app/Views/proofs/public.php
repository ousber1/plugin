<?php
/**
 * Portail client (sans compte) : aperçu annotable, commentaires, version, échéance,
 * approbation en deux étapes, demande de modifications, refus, OTP, certificat.
 */
use App\Core\Lang;
use App\Services\Proof\ProofService;

$p = $pr;
$status = $p['status'];
$canDecide = $open && $current && $otpOk;
$late = $p['deadline'] && strtotime((string) $p['deadline']) < time();
$customerName = ProofService::customerLabel($p);
$byParent = [];
foreach ($comments as $c) {
    $byParent[(int) ($c['parent_id'] ?? 0)][] = $c;
}
$annNo = [];
$counter = [];
foreach ($comments as $c) {
    if ($c['annotation_id'] && !$c['parent_id']) {
        $counter[(int) $c['version_id']] = ($counter[(int) $c['version_id']] ?? 0) + 1;
        $annNo[(int) $c['annotation_id']] = $counter[(int) $c['version_id']];
    }
}
$steps = ['sent', 'under_review', 'approved'];
$stepIdx = match (true) {
    $status === 'approved' => 3,
    in_array($status, ['under_review', 'changes_requested', 'revision_in_progress', 'rejected'], true) => 2,
    default => 1,
};
$curComments = array_filter($byParent[0] ?? [], static fn($c) => $current && (int) $c['version_id'] === (int) $current['id']);
$oldComments = array_filter($byParent[0] ?? [], static fn($c) => !$current || (int) $c['version_id'] !== (int) $current['id']);
$renderComment = static function (array $c) use ($byParent, $annNo, $open, $slug): void { ?>
  <article class="cp-comment <?= e($c['author_type']) ?><?= $c['status'] === 'resolved' ? ' resolved' : '' ?>" id="cpc-<?= (int) $c['id'] ?>">
    <div class="h"><span><?php if (isset($annNo[(int) $c['annotation_id']])): ?><a href="#" class="cp-num text-decoration-none" style="--pv-c: <?= e($c['a_color'] ?: '#e11d48') ?>" data-cp-focus="<?= (int) $c['annotation_id'] ?>" title="<?= e(t('cp.show_on_artwork')) ?>"><?= (int) $annNo[(int) $c['annotation_id']] ?></a> <?php endif; ?>
      <b><?= e($c['author_type'] === 'staff' ? t('cp.portal.team') : ($c['author_name'] ?: t('cp.customer'))) ?></b>
      <?= $c['status'] === 'resolved' ? '<span class="badge text-bg-success">' . e(t('cp.portal.resolved')) . '</span>' : '' ?></span>
      <span>V<?= (int) $c['version_no'] ?> · <?= e(format_date($c['created_at'], true)) ?></span></div>
    <div class="body"><?= e($c['body']) ?></div>
    <?php if (!empty($byParent[(int) $c['id']])): ?><div class="replies">
      <?php foreach ($byParent[(int) $c['id']] as $rp): ?><div class="cp-comment <?= e($rp['author_type']) ?>" id="cpc-<?= (int) $rp['id'] ?>"><div class="h"><b><?= e($rp['author_type'] === 'staff' ? t('cp.portal.team') : ($rp['author_name'] ?: t('cp.customer'))) ?></b><span><?= e(format_date($rp['created_at'], true)) ?></span></div><div class="body"><?= e($rp['body']) ?></div></div><?php endforeach; ?>
    </div><?php endif; ?>
    <?php if ($open): ?>
      <a href="#" class="small" data-bs-toggle="collapse" data-bs-target="#cpr-<?= (int) $c['id'] ?>"><?= e(t('cp.reply')) ?></a>
      <form id="cpr-<?= (int) $c['id'] ?>" class="collapse mt-1" method="post" action="<?= e(url('bat/' . $slug . '/comment')) ?>"><?= csrf_field() ?>
        <input type="hidden" name="parent_id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="name" value="" data-cp-name-sync>
        <textarea class="form-control form-control-sm" name="body" rows="2" required maxlength="3000" aria-label="<?= e(t('cp.reply')) ?>"></textarea>
        <button class="btn btn-sm btn-primary mt-1"><?= e(t('cp.send_reply')) ?></button>
      </form>
    <?php endif; ?>
  </article>
<?php };
?>
<div class="cpp" dir="<?= e(Lang::dir()) ?>">
  <div class="cpp-title">
    <div class="min-w-0">
      <div class="small text-body-secondary text-uppercase fw-semibold"><?= e(t('cp.portal.title')) ?> · <?= e(t('cp.cat.' . $p['category'])) ?></div>
      <h1 class="text-break"><?= e($p['title']) ?></h1>
      <div class="cpp-meta mt-1">
        <span><?= e(t('cp.f.customer')) ?> : <b><?= e($customerName) ?></b></span>
        <span><?= e(t('cp.portal.reference')) ?> : <b dir="ltr"><?= e($p['number']) ?></b></span>
        <?php if ($p['sales_order_number'] || $p['production_number']): ?><span><?= e(t('cp.portal.order')) ?> : <b dir="ltr"><?= e($p['sales_order_number'] ?: $p['production_number']) ?></b></span><?php endif; ?>
        <?php if ($current): ?><span><?= e(t('cp.f.version')) ?> : <b>V<?= (int) $current['version_no'] ?></b></span><?php endif; ?>
        <?php if ($p['deadline'] && $open): ?><span class="<?= $late ? 'text-danger fw-semibold' : '' ?>"><i class="bi bi-alarm"></i> <?= e(t('cp.portal.deadline')) ?> : <b><?= e(format_date($p['deadline'], true)) ?></b></span><?php endif; ?>
      </div>
    </div>
    <ol class="cpp-steps" style="min-width: min(100%, 22rem)">
      <?php foreach ($steps as $i => $s): ?><li class="<?= $i + 1 < $stepIdx ? 'done' : ($i + 1 === $stepIdx ? 'now' : '') ?>"><?= e(t('cp.portal.step.' . $s)) ?></li><?php endforeach; ?>
    </ol>
  </div>

  <?php if ($status === 'approved' && $approval): ?>
    <div class="cpp-approved d-flex flex-wrap gap-3 align-items-center justify-content-between mb-3">
      <div class="d-flex gap-3 align-items-center"><i class="bi bi-patch-check-fill text-success fs-1"></i>
        <div><b class="fs-5"><?= e(t('cp.portal.approved_title')) ?></b><br><span class="small"><?= e(t('cp.portal.approved_by', ['name' => $approval['reviewer_name'], 'date' => format_date($approval['created_at'], true)])) ?></span></div></div>
      <a class="btn btn-success" href="<?= e(url('bat/' . $slug . '/certificate')) ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('cp.portal.certificate')) ?> <?= e($approval['certificate_no']) ?></a>
    </div>
  <?php elseif (!$open && $lastDecision && in_array($status, ['changes_requested', 'revision_in_progress', 'rejected'], true)): ?>
    <div class="alert alert-<?= $status === 'rejected' ? 'danger' : 'warning' ?> d-flex gap-2"><i class="bi <?= $status === 'rejected' ? 'bi-x-octagon' : 'bi-pencil-square' ?> fs-4"></i>
      <div><b><?= e(t('cp.portal.state.' . $status)) ?></b><br><span class="small"><?= e(t('cp.portal.decided_by', ['name' => $lastDecision['reviewer_name'], 'date' => format_date($lastDecision['created_at'], true)])) ?></span>
        <?php if ($lastDecision['comment']): ?><div class="small fst-italic mt-1">« <?= e($lastDecision['comment']) ?> »</div><?php endif; ?></div></div>
  <?php elseif ($status === 'cancelled'): ?>
    <div class="alert alert-secondary"><?= e(t('cp.portal.state.cancelled')) ?></div>
  <?php elseif (!$current): ?>
    <div class="alert alert-info"><?= e(t('cp.portal.state.preparing')) ?></div>
  <?php endif; ?>

  <div class="cpp-grid">
    <div class="d-flex flex-column gap-3 min-w-0">
      <?php \App\Core\View::partial('proof_viewer', ['viewer' => $viewer]); ?>
      <?php if ($current && $current['note']): ?>
        <div class="cpp-card"><h2><i class="bi bi-megaphone"></i> <?= e(t('cp.portal.whats_new', ['n' => $current['version_no']])) ?></h2><div class="small"><?= nl2br(e($current['note'])) ?></div></div>
      <?php endif; ?>
      <?php if ($oldComments): ?>
        <details class="cpp-card"><summary class="fw-semibold small"><i class="bi bi-clock-history"></i> <?= e(t('cp.portal.old_comments', ['n' => count($oldComments)])) ?></summary>
          <div class="cp-comments mt-2"><?php foreach ($oldComments as $c) { $renderComment($c); } ?></div></details>
      <?php endif; ?>
    </div>

    <aside class="cpp-actions">
      <?php if ($p['instructions']): ?>
        <div class="cpp-card"><h2><i class="bi bi-info-circle"></i> <?= e(t('cp.portal.instructions')) ?></h2><div class="small"><?= nl2br(e($p['instructions'])) ?></div></div>
      <?php endif; ?>

      <?php if ($open && $current && !$otpOk): ?>
        <div class="cpp-card border-warning"><h2><i class="bi bi-shield-lock"></i> <?= e(t('cp.portal.otp_title')) ?></h2>
          <p class="small text-body-secondary"><?= e(t('cp.portal.otp_text')) ?></p>
          <?php if ($otpChannels): ?>
            <form method="post" action="<?= e(url('bat/' . $slug . '/otp/send')) ?>" class="d-flex flex-wrap gap-1 mb-2"><?= csrf_field() ?>
              <?php foreach ($otpChannels as $ch => $masked): ?><button class="btn btn-sm btn-outline-primary" name="channel" value="<?= e($ch) ?>"><i class="bi <?= $ch === 'email' ? 'bi-envelope' : 'bi-whatsapp' ?>"></i> <span dir="ltr"><?= e($masked) ?></span></button><?php endforeach; ?>
            </form>
            <form method="post" action="<?= e(url('bat/' . $slug . '/otp/verify')) ?>" class="input-group input-group-sm"><?= csrf_field() ?>
              <input class="form-control text-center font-monospace" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" placeholder="000000" aria-label="<?= e(t('cp.portal.otp_code')) ?>">
              <button class="btn btn-primary"><?= e(t('cp.portal.otp_verify')) ?></button></form>
          <?php else: ?>
            <div class="alert alert-warning small mb-0"><?= e(t('cp.portal.otp_none')) ?></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($open && $current): ?>
        <div class="cpp-card">
          <h2><i class="bi bi-person-check"></i> <?= e(t('cp.portal.your_decision')) ?></h2>
          <label class="form-label small mb-1" for="cpName"><?= e(t('cp.portal.your_name')) ?></label>
          <input id="cpName" class="form-control form-control-sm mb-2" data-cp-name value="<?= e($name) ?>" maxlength="120" autocomplete="name">
          <div class="cpp-decide d-grid gap-2">
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#cpdApprove" <?= $canDecide ? '' : 'disabled' ?>><i class="bi bi-check2-circle"></i><span><?= e(t('cp.portal.approve')) ?><small><?= e(t('cp.portal.approve_sub')) ?></small></span></button>
            <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#cpdChanges" <?= $canDecide ? '' : 'disabled' ?>><i class="bi bi-pencil-square"></i><span><?= e(t('cp.portal.changes')) ?><small><?= e(t('cp.portal.changes_sub')) ?></small></span></button>
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cpdReject" <?= $canDecide ? '' : 'disabled' ?>><i class="bi bi-x-circle"></i><span><?= e(t('cp.portal.reject')) ?><small><?= e(t('cp.portal.reject_sub')) ?></small></span></button>
          </div>
          <p class="small text-body-secondary mt-2 mb-0"><i class="bi bi-hand-index"></i> <?= e(t('cp.portal.annotate_hint')) ?></p>
        </div>
      <?php endif; ?>

      <div class="cpp-card">
        <h2><i class="bi bi-chat-square-text"></i> <?= e(t('cp.portal.comments')) ?> <span class="badge text-bg-secondary"><?= count($curComments) ?></span></h2>
        <div class="cp-comments"><?php foreach ($curComments as $c) { $renderComment($c); } ?>
          <?php if (!$curComments): ?><p class="small text-body-secondary mb-0"><?= e(t('cp.portal.no_comments')) ?></p><?php endif; ?></div>
        <?php if ($open && $current): ?>
          <form method="post" action="<?= e(url('bat/' . $slug . '/comment')) ?>" class="mt-2 border-top pt-2"><?= csrf_field() ?>
            <input type="hidden" name="name" value="" data-cp-name-sync>
            <textarea class="form-control form-control-sm" name="body" rows="3" required maxlength="3000" placeholder="<?= e(t('cp.portal.comment_ph')) ?>" aria-label="<?= e(t('cp.portal.comments')) ?>"></textarea>
            <button class="btn btn-sm btn-outline-primary mt-1 w-100"><i class="bi bi-send"></i> <?= e(t('cp.portal.add_comment')) ?></button>
          </form>
        <?php endif; ?>
      </div>

      <?php if ($versions): ?>
        <details class="cpp-card"><summary class="fw-semibold small"><i class="bi bi-stack"></i> <?= e(t('cp.portal.versions')) ?> (<?= count($versions) ?>)</summary>
          <ul class="list-unstyled small mt-2 mb-0">
            <?php foreach (array_reverse($versions) as $v): ?><li class="mb-1"><b>V<?= (int) $v['version_no'] ?></b> — <?= e(t('cp.vstatus.' . $v['status'])) ?> · <?= e(format_date($v['sent_at'] ?: $v['locked_at'], true)) ?>
              <div class="cp-hash" title="SHA-256"><?= e(substr((string) $v['checksum'], 0, 24)) ?>…</div></li><?php endforeach; ?>
          </ul></details>
      <?php endif; ?>
    </aside>
  </div>
</div>

<?php if ($canDecide): ?>
<!-- Approbation : étape 1 (relecture de la déclaration) → étape 2 (confirmation finale) -->
<div class="modal fade" id="cpdApprove" tabindex="-1" aria-labelledby="cpdApproveT" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="<?= e(url('bat/' . $slug . '/decision')) ?>" data-cp-approve><?= csrf_field() ?>
  <input type="hidden" name="decision" value="approved"><input type="hidden" name="version_id" value="<?= (int) $current['id'] ?>">
  <input type="hidden" name="statement" value="<?= e($statement) ?>"><input type="hidden" name="confirm" value="0" data-cp-confirm>
  <div class="modal-header"><h2 class="modal-title h5" id="cpdApproveT"><i class="bi bi-check2-circle text-success"></i> <?= e(t('cp.portal.approve_title', ['n' => $current['version_no']])) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('cp.js.cancel')) ?>"></button></div>
  <div class="modal-body">
    <div data-step="1">
      <p class="small"><?= e(t('cp.portal.approve_intro')) ?></p>
      <div class="cpp-statement mb-2"><?= e($statement) ?></div>
      <input class="form-control mb-2" name="name" required minlength="2" maxlength="120" placeholder="<?= e(t('cp.portal.your_name')) ?>" data-cp-name-sync autocomplete="name">
      <input class="form-control mb-2" name="contact" maxlength="190" placeholder="<?= e(t('cp.portal.contact_ph')) ?>">
      <textarea class="form-control mb-2" name="comment" rows="2" maxlength="2000" placeholder="<?= e(t('cp.portal.comment_optional')) ?>"></textarea>
      <label class="form-check"><input class="form-check-input" type="checkbox" data-cp-agree> <?= e(t('cp.portal.agree')) ?></label>
    </div>
    <div data-step="2" hidden>
      <div class="text-center py-2"><i class="bi bi-exclamation-triangle text-warning" style="font-size: 2.6rem"></i>
        <p class="fw-semibold mb-1"><?= e(t('cp.portal.final_title')) ?></p><p class="small text-body-secondary"><?= e(t('cp.portal.final_text', ['n' => $current['version_no']])) ?></p></div>
    </div>
  </div>
  <div class="modal-footer">
    <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(t('cp.js.cancel')) ?></button>
    <button type="button" class="btn btn-success" data-next disabled><?= e(t('cp.portal.continue')) ?> <i class="bi bi-arrow-right"></i></button>
    <button class="btn btn-success" data-final hidden><i class="bi bi-patch-check"></i> <?= e(t('cp.portal.final_submit')) ?></button>
  </div>
</form></div></div>
<?php foreach (['changes_requested' => ['cpdChanges', 'bi-pencil-square text-warning', 'btn-warning'], 'rejected' => ['cpdReject', 'bi-x-circle text-danger', 'btn-danger']] as $d => [$mid, $ic, $btn]): ?>
<div class="modal fade" id="<?= $mid ?>" tabindex="-1" aria-labelledby="<?= $mid ?>T" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="<?= e(url('bat/' . $slug . '/decision')) ?>"><?= csrf_field() ?>
  <input type="hidden" name="decision" value="<?= $d ?>"><input type="hidden" name="version_id" value="<?= (int) $current['id'] ?>"><input type="hidden" name="confirm" value="1">
  <div class="modal-header"><h2 class="modal-title h5" id="<?= $mid ?>T"><i class="bi <?= $ic ?>"></i> <?= e(t('cp.portal.' . $d . '_title')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('cp.js.cancel')) ?>"></button></div>
  <div class="modal-body">
    <p class="small text-body-secondary"><?= e(t('cp.portal.' . $d . '_intro')) ?></p>
    <input class="form-control mb-2" name="name" required minlength="2" maxlength="120" placeholder="<?= e(t('cp.portal.your_name')) ?>" data-cp-name-sync autocomplete="name">
    <textarea class="form-control" name="comment" rows="4" maxlength="2000" <?= $curComments ? '' : 'required' ?> placeholder="<?= e(t('cp.portal.' . $d . '_ph')) ?>"></textarea>
    <?php if ($curComments): ?><div class="form-text"><?= e(t('cp.portal.notes_included', ['n' => count($curComments)])) ?></div><?php endif; ?>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(t('cp.js.cancel')) ?></button><button class="btn <?= $btn ?>"><?= e(t('cp.portal.' . $d . '_submit')) ?></button></div>
</form></div></div>
<?php endforeach; ?>
<?php endif; ?>
<script src="<?= e(asset('js/proof-viewer.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var nameInput = document.querySelector('[data-cp-name]');
  var sync = function () { document.querySelectorAll('[data-cp-name-sync]').forEach(function (i) { if (nameInput && nameInput.value.trim()) { i.value = nameInput.value.trim(); } }); };
  if (nameInput) {
    nameInput.addEventListener('input', function () { try { sessionStorage.setItem('cp-name', nameInput.value.trim()); } catch (x) {} sync(); });
  }
  document.querySelectorAll('.modal').forEach(function (m) { m.addEventListener('show.bs.modal', sync); });
  document.querySelectorAll('form[action$="/comment"]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      sync();
      var n = f.querySelector('[name=name]');
      if (n && !n.value.trim()) { ev.preventDefault(); if (nameInput) { nameInput.classList.add('is-invalid'); nameInput.focus(); } }
    });
  });
  var ap = document.querySelector('[data-cp-approve]');
  if (ap) {
    var agree = ap.querySelector('[data-cp-agree]'), next = ap.querySelector('[data-next]'), fin = ap.querySelector('[data-final]');
    var nm = ap.querySelector('[name=name]');
    var upd = function () { next.disabled = !(agree.checked && nm.value.trim().length >= 2); };
    agree.addEventListener('change', upd); nm.addEventListener('input', upd);
    next.addEventListener('click', function () {
      if (!ap.reportValidity()) { return; }
      ap.querySelector('[data-step="1"]').hidden = true; ap.querySelector('[data-step="2"]').hidden = false;
      next.hidden = true; fin.hidden = false; ap.querySelector('[data-cp-confirm]').value = '1';
    });
    ap.closest('.modal').addEventListener('hidden.bs.modal', function () {
      ap.querySelector('[data-step="1"]').hidden = false; ap.querySelector('[data-step="2"]').hidden = true;
      next.hidden = false; fin.hidden = true; ap.querySelector('[data-cp-confirm]').value = '0';
    });
    ap.addEventListener('shown.bs.modal', upd);
    ap.closest('.modal').addEventListener('shown.bs.modal', upd);
  }
});
</script>
