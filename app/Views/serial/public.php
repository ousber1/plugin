<?php /** Vérification publique d'un numéro (QR imprimé) : statut seulement. @var array $pv @var ?string $staffUrl */
$tone = $pv['tone'] ?? 'secondary'; ?>
<div class="sr-public">
  <?php if (!empty($staffUrl)): ?><div class="alert alert-dark d-flex justify-content-between align-items-center gap-2 py-2"><span class="small"><i class="bi bi-person-badge"></i> <?= e(t('sr.staff_connected')) ?></span><a class="btn btn-sm btn-light" href="<?= e($staffUrl) ?>"><?= e(t('sr.open_control')) ?></a></div><?php endif; ?>
  <div class="card shadow-sm"><div class="card-body p-4 text-center">
    <?php if (!empty($pv['limited'])): ?>
      <i class="bi bi-hourglass-split display-4 text-warning"></i><h1 class="h4 mt-2"><?= e(t('sr.too_many')) ?></h1><p class="text-body-secondary mb-0"><?= e(t('sr.try_later')) ?></p>
    <?php elseif (!$pv['found']): ?>
      <i class="bi bi-question-octagon display-4 text-danger"></i><h1 class="h4 mt-2"><?= e(t('sr.public_unknown')) ?></h1><p class="text-body-secondary mb-0"><?= e(t('sr.public_unknown_help')) ?></p>
    <?php else: ?>
      <i class="bi <?= $pv['ok'] ? 'bi-patch-check-fill text-success' : ($tone === 'warning' ? 'bi-exclamation-triangle-fill text-warning' : 'bi-x-octagon-fill text-danger') ?> display-3"></i>
      <div class="small text-uppercase text-body-secondary fw-semibold mt-2" style="letter-spacing:.08em"><?= e($pv['product']) ?></div>
      <div class="fs-3 fw-bold font-monospace my-1"><?= e($pv['serial']) ?></div>
      <span class="badge fs-6 text-bg-<?= e($tone) ?>"><?= e(t('sr.st.' . $pv['status'])) ?></span>
      <?php if ($pv['status_at']): ?><div class="small text-body-secondary mt-2"><?= e(t('sr.used_on')) ?> <?= e(format_date($pv['status_at'], true)) ?></div><?php endif; ?>
      <?php if ($pv['expires_on']): ?><div class="small text-body-secondary mt-1"><?= e(t('sr.valid_until')) ?> <?= e(format_date($pv['expires_on'])) ?></div><?php endif; ?>
      <p class="small text-body-secondary mt-3 mb-0"><?= e($pv['ok'] ? t('sr.public_genuine') : t('sr.public_not_valid')) ?></p>
    <?php endif; ?>
  </div></div>
</div>
