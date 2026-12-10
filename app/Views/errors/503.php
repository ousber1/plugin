<?php /** Mode maintenance. Variables : $message */ ?>
<div class="text-center py-5">
  <div class="display-4 hoc-accent-text mb-2"><i class="bi bi-tools"></i></div>
  <h2 class="h4 mb-3">Maintenance en cours</h2>
  <p class="text-body-secondary mb-4"><?= e(($message ?? '') !== '' ? $message : 'Le logiciel sera de nouveau disponible dans quelques minutes.') ?></p>
  <div class="d-flex justify-content-center gap-2">
    <a href="<?= e(url('')) ?>" class="btn btn-dark"><i class="bi bi-arrow-clockwise me-1"></i> Réessayer</a>
    <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="btn btn-outline-secondary"><i class="bi bi-box-arrow-right me-1"></i> Se déconnecter</button></form>
  </div>
</div>
