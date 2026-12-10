<div class="text-center py-5">
  <div class="display-1 fw-bold hoc-accent-text">500</div>
  <h2 class="h4 mb-3">Erreur interne</h2>
  <p class="text-body-secondary mb-4">Une erreur inattendue est survenue. Elle a été enregistrée dans le journal technique.</p>
  <?php if (!empty($errorRef)): ?><p class="small text-body-secondary mb-3">Référence de l'erreur : <strong class="font-monospace"><?= e($errorRef) ?></strong></p><?php endif; ?>
  <?php if (!empty($debugMessage)): ?>
    <p class="small fw-semibold mb-1 text-start">Détail technique (visible uniquement par les administrateurs) :</p>
    <pre class="text-start small bg-body-tertiary p-3 rounded"><?= e($debugMessage) ?></pre>
  <?php endif; ?>
  <?php if (!empty($debugMessage)): ?><a href="<?= e(url('system/status')) ?>#diagnostic" class="btn btn-outline-dark me-2"><i class="bi bi-heart-pulse me-1"></i> Diagnostic</a><?php endif; ?>
  <a href="<?= e(url('')) ?>" class="btn btn-dark"><i class="bi bi-house me-1"></i> Retour à l'accueil</a>
</div>
