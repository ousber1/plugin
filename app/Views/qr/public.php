<?php
/** Page publique d'un QR dynamique (états, mot de passe). @var string $state @var bool $failed @var string $code @var string $name */
$icons = ['not_found' => 'bi-question-circle', 'inactive' => 'bi-pause-circle', 'expired' => 'bi-hourglass-bottom', 'not_started' => 'bi-calendar-event', 'password' => 'bi-shield-lock', 'rate_limited' => 'bi-speedometer'];
?>
<div class="qr-public" dir="<?= e(\App\Core\Lang::dir()) ?>">
  <div class="card shadow-sm"><div class="card-body p-4">
    <i class="bi <?= e($icons[$state] ?? 'bi-qr-code') ?> d-block mb-2" style="font-size:3rem;color:#1f3a93" aria-hidden="true"></i>
    <h1 class="h4"><?= e(t('qr.pub.title.' . $state)) ?></h1>
    <p class="text-body-secondary"><?= e(t('qr.pub.text.' . $state)) ?></p>
    <?php if ($state === 'password'): ?>
      <form method="post" action="<?= e(url('q/' . $code)) ?>" class="text-start"><?= csrf_field() ?>
        <?php if ($failed): ?><div class="alert alert-danger py-2 small" role="alert"><?= e(t('qr.pub.wrong_password')) ?></div><?php endif; ?>
        <label class="form-label" for="qp"><?= e(t('qr.f.password')) ?></label>
        <input class="form-control mb-3" type="password" id="qp" name="password" required autofocus autocomplete="current-password" maxlength="64">
        <button class="btn btn-primary w-100"><?= e(t('qr.pub.continue')) ?></button>
      </form>
    <?php endif; ?>
  </div></div>
  <p class="small text-body-secondary mt-3"><?= e(setting('business_name', 'HO CREATIVE')) ?></p>
</div>
