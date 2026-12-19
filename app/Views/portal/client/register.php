<div class="op-auth" style="max-width:34rem">
  <div class="op-card">
    <h1 class="h4 fw-bold mb-1 text-center"><?= e(t('op.register_title')) ?></h1><p class="op-muted small text-center"><?= e(t('op.register_sub')) ?></p>
    <?php if (!$open): ?><div class="alert alert-warning"><?= e(t('op.err.registration_closed')) ?></div><?php else: ?>
    <form method="post" action="<?= e(url('client/register')) ?>" novalidate><?= csrf_field() ?>
      <div class="row g-2">
        <div class="col-sm-6"><label class="form-label small" for="fn"><?= e(t('op.full_name')) ?> *</label><input class="form-control" id="fn" name="full_name" autocomplete="name" required maxlength="150" value="<?= e((string) old('full_name')) ?>"></div>
        <div class="col-sm-6"><label class="form-label small" for="cn"><?= e(t('op.company')) ?></label><input class="form-control" id="cn" name="company_name" autocomplete="organization" maxlength="150" value="<?= e((string) old('company_name')) ?>"></div>
        <div class="col-sm-6"><label class="form-label small" for="ph"><?= e(t('op.phone')) ?> *</label><input class="form-control" id="ph" name="phone" inputmode="tel" autocomplete="tel" required value="<?= e((string) old('phone')) ?>"></div>
        <div class="col-sm-6"><label class="form-label small" for="em"><?= e(t('op.email')) ?> *</label><input class="form-control" type="email" id="em" name="email" autocomplete="email" required value="<?= e((string) old('email')) ?>"></div>
        <div class="col-sm-6"><label class="form-label small" for="pw"><?= e(t('op.password')) ?> *</label><input class="form-control" type="password" id="pw" name="password" autocomplete="new-password" required minlength="8"></div>
        <div class="col-sm-6"><label class="form-label small" for="pc"><?= e(t('op.password_confirm')) ?> *</label><input class="form-control" type="password" id="pc" name="password_confirm" autocomplete="new-password" required></div>
        <div class="col-12"><small class="op-muted"><?= e(t('op.password_rules')) ?></small></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="tm" name="terms" value="1" required><label class="form-check-label small" for="tm"><?= e(t('op.terms')) ?></label></div></div>
      </div>
      <button class="btn op-btn-brand btn-lg w-100 mt-3"><?= e(t('op.create_account')) ?></button>
    </form>
    <?php endif; ?>
    <hr><p class="text-center small mb-0"><?= e(t('op.have_account')) ?> <a href="<?= e(url('client/login')) ?>" class="fw-semibold"><?= e(t('op.login')) ?></a></p>
  </div>
</div>
