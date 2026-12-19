<div class="op-auth"><div class="op-card">
  <h1 class="h4 fw-bold mb-1"><?= e(t('op.forgot')) ?></h1><p class="op-muted small"><?= e(t('op.forgot_sub')) ?></p>
  <form method="post" action="<?= e(url('client/forgot')) ?>"><?= csrf_field() ?>
    <label class="form-label small" for="em"><?= e(t('op.email')) ?></label><input class="form-control form-control-lg mb-3" type="email" id="em" name="email" required autocomplete="email">
    <button class="btn op-btn-brand w-100"><?= e(t('op.send_link')) ?></button>
  </form>
  <hr><a class="small" href="<?= e(url('client/login')) ?>"><i class="bi bi-arrow-left"></i> <?= e(t('op.back_login')) ?></a>
</div></div>
