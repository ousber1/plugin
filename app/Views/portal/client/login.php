<div class="op-auth">
  <div class="op-card">
    <div class="text-center mb-3"><span class="op-mono mx-auto mb-2" style="width:3rem;height:3rem"><i class="bi bi-person"></i></span>
      <h1 class="h4 fw-bold mb-1"><?= e(t('op.login_title')) ?></h1><p class="op-muted small mb-0"><?= e(t('op.login_sub')) ?></p></div>
    <form method="post" action="<?= e(url('client/login')) ?>" novalidate><?= csrf_field() ?>
      <div class="mb-2"><label class="form-label small" for="em"><?= e(t('op.email')) ?></label><input class="form-control form-control-lg" type="email" id="em" name="email" autocomplete="email" required value="<?= e((string) old('email')) ?>"></div>
      <div class="mb-2"><label class="form-label small" for="pw"><?= e(t('op.password')) ?></label><input class="form-control form-control-lg" type="password" id="pw" name="password" autocomplete="current-password" required></div>
      <div class="text-end mb-3"><a class="small" href="<?= e(url('client/forgot')) ?>"><?= e(t('op.forgot')) ?></a></div>
      <button class="btn op-btn-brand btn-lg w-100"><?= e(t('op.login')) ?></button>
    </form>
    <hr><p class="text-center small mb-0"><?= e(t('op.no_account')) ?> <a href="<?= e(url('client/register')) ?>" class="fw-semibold"><?= e(t('op.create_account')) ?></a></p>
  </div>
</div>
