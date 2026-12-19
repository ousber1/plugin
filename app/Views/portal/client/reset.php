<div class="op-auth"><div class="op-card">
  <h1 class="h4 fw-bold mb-1"><?= e($invited ? t('op.invite_title') : t('op.reset')) ?></h1><p class="op-muted small"><?= e($email) ?></p>
  <form method="post" action="<?= e(url('client/reset/' . $token)) ?>"><?= csrf_field() ?>
    <label class="form-label small" for="pw"><?= e(t('op.new_password')) ?></label><input class="form-control mb-2" type="password" id="pw" name="password" required minlength="8" autocomplete="new-password">
    <label class="form-label small" for="pc"><?= e(t('op.password_confirm')) ?></label><input class="form-control mb-2" type="password" id="pc" name="password_confirm" required autocomplete="new-password">
    <small class="op-muted d-block mb-3"><?= e(t('op.password_rules')) ?></small>
    <button class="btn op-btn-brand w-100"><?= e(t('op.save_password')) ?></button>
  </form>
</div></div>
