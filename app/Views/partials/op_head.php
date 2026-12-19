<?php
/** En-tête commun des pages d'administration du portail. @var string $title @var string $active @var string $actions */
$menu = [['portal', 'dashboard', 'bi-speedometer2', 'portal.view'], ['portal/requests', 'requests', 'bi-inbox', 'portal.view'], ['portal/payments', 'payments', 'bi-wallet2', 'portal.payments'],
    ['portal/catalogue', 'catalogue', 'bi-grid-3x3-gap', 'portal.settings'], ['portal/customers', 'customers', 'bi-people', 'portal.settings'],
    ['portal/templates', 'templates', 'bi-chat-square-text', 'portal.settings'], ['portal/settings', 'settings', 'bi-gear', 'portal.settings']];
?>
<link rel="stylesheet" href="<?= e(asset('css/portal.css')) ?>">
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <div class="me-auto"><h1 class="h4 fw-bold mb-0"><i class="bi bi-globe2 text-primary"></i> <?= e($title) ?></h1><div class="small text-body-secondary"><?= e(t('op.admin.sub')) ?></div></div>
  <?= $actions ?? '' ?>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('client')) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> <?= e(t('op.admin.open_portal')) ?></a>
</div>
<ul class="nav nav-pills small mb-3 flex-nowrap overflow-auto">
  <?php foreach ($menu as [$route, $k, $icon, $perm]): if (!can($perm)) continue; ?>
    <li class="nav-item"><a class="nav-link text-nowrap <?= ($active ?? '') === $k ? 'active' : '' ?>" href="<?= e(url($route)) ?>"><i class="bi <?= $icon ?>"></i> <?= e(t('op.menu.' . $k)) ?></a></li>
  <?php endforeach; ?>
</ul>
