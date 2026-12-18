<?php
/** Portail : lien invalide, expiré ou trop de tentatives. Variables : $state, $proof */
use App\Services\BonDesigner\BonCompany;

$co = BonCompany::profile();
$icon = ['invalid' => 'bi-link-45deg', 'expired' => 'bi-hourglass-bottom', 'limited' => 'bi-shield-exclamation'][$state] ?? 'bi-info-circle';
?>
<div class="cpp-state card border-0 shadow-sm mx-auto">
  <div class="card-body p-4 p-md-5 text-center">
    <div class="cpp-state-icon mb-3"><i class="bi <?= e($icon) ?>"></i></div>
    <h1 class="h4 fw-bold"><?= e(t('cp.portal.' . $state . '_title')) ?></h1>
    <p class="text-body-secondary mb-4"><?= e(t('cp.portal.' . $state . '_text')) ?></p>
    <?php if ($proof && $state === 'expired'): ?><p class="small mb-3"><?= e(t('cp.portal.reference')) ?> : <b><?= e($proof['number']) ?></b></p><?php endif; ?>
    <div class="d-flex flex-wrap justify-content-center gap-2">
      <?php if ($co['whatsapp'] !== ''): ?><a class="btn btn-success" href="https://wa.me/<?= e(preg_replace('/\D/', '', $co['whatsapp'])) ?>" rel="noopener"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif; ?>
      <?php if ($co['phone'] !== ''): ?><a class="btn btn-outline-secondary" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $co['phone'])) ?>"><i class="bi bi-telephone"></i> <span dir="ltr"><?= e($co['phone']) ?></span></a><?php endif; ?>
      <?php if ($co['email'] !== ''): ?><a class="btn btn-outline-secondary" href="mailto:<?= e($co['email']) ?>"><i class="bi bi-envelope"></i> <?= e($co['email']) ?></a><?php endif; ?>
    </div>
  </div>
</div>
