<?php
/**
 * Remise à zéro des données d'exploitation.
 * Variables : $groups (ResetService::GROUPS), $counts, $backups
 */
$total = array_sum(array_column($counts, 'rows'));
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1"><i class="bi bi-arrow-counterclockwise text-danger"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Remet à zéro les achats, ventes et transactions — idéal après une période d'essai ou pour démarrer un nouvel exercice.</p>
  </div>
  <a class="btn btn-outline-secondary" href="<?= e(url('system/status')) ?>"><i class="bi bi-activity"></i> État du système</a>
</div>

<div class="alert alert-warning d-flex gap-3">
  <i class="bi bi-shield-exclamation fs-3"></i>
  <div>
    <strong>Opération irréversible depuis l'application.</strong> Les clients, fournisseurs, produits, matières, machines, utilisateurs et paramètres sont <strong>conservés</strong>.
    Une sauvegarde SQL complète des données supprimées est créée automatiquement dans <code>storage/backups/</code> avant l'opération (restaurable via phpMyAdmin).
  </div>
</div>

<form method="post" action="<?= e(url('system/reset')) ?>" id="resetForm" novalidate>
  <?= csrf_field() ?>
  <div class="d-flex flex-wrap gap-2 mb-3">
    <button type="button" class="btn btn-sm btn-outline-dark" data-select="all"><i class="bi bi-check2-all"></i> Tout sélectionner (toutes les transactions)</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-select="none">Tout désélectionner</button>
  </div>
  <div class="row g-3 mb-4">
    <?php foreach ($groups as $key => $g): $c = $counts[$key] ?? ['rows' => 0, 'detail' => []]; ?>
      <div class="col-md-6 col-xl-4">
        <label class="card h-100 hoc-reset-card" for="g_<?= e($key) ?>">
          <div class="card-body">
            <div class="d-flex align-items-start gap-2">
              <input class="form-check-input mt-1" type="checkbox" name="groups[]" value="<?= e($key) ?>" id="g_<?= e($key) ?>">
              <div class="flex-grow-1">
                <div class="fw-semibold"><i class="bi <?= e($g['icon']) ?>"></i> <?= e($g['label']) ?></div>
                <div class="small text-body-secondary"><?= e($g['desc']) ?></div>
              </div>
              <span class="badge <?= $c['rows'] ? 'text-bg-danger' : 'text-bg-light border' ?>"><?= number_format($c['rows'], 0, ',', ' ') ?></span>
            </div>
            <?php if ($c['detail']): ?>
              <div class="small text-body-secondary mt-2 ps-4"><?= e(implode(' · ', array_map(static fn($t, $n) => str_replace('_', ' ', $t) . ' : ' . $n, array_keys($c['detail']), $c['detail']))) ?></div>
            <?php endif; ?>
          </div>
        </label>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card border-danger">
    <div class="card-body">
      <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" name="reset_numbering" value="1" id="reset_numbering" checked>
        <label class="form-check-label" for="reset_numbering">Recommencer la numérotation à 1 pour les documents remis à zéro (ex. TK-<?= date('Y') ?>-00001, FAC-<?= date('Y') ?>-0001)</label>
      </div>
      <div class="row g-3 align-items-end">
        <div class="col-md-5">
          <label class="form-label" for="confirm_text">Tapez <strong>REMISE A ZERO</strong> pour confirmer <span class="text-body-secondary small">(majuscules / accents indifférents)</span></label>
          <input class="form-control" id="confirm_text" name="confirm_text" autocomplete="off" required>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="password">Votre mot de passe</label>
          <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <div class="col-md-3 d-grid">
          <button class="btn btn-danger btn-lg" id="resetBtn"><i class="bi bi-trash3"></i> Remettre à zéro</button>
        </div>
      </div>
      <div class="alert alert-danger small mt-3 mb-0 d-none" id="resetError" role="alert"></div>
      <div class="small text-body-secondary mt-2"><?= number_format($total, 0, ',', ' ') ?> ligne(s) au total dans l'ensemble des catégories.</div>
    </div>
  </div>
</form>

<?php if ($backups): ?>
  <div class="card mt-4">
    <div class="card-header fw-semibold"><i class="bi bi-archive"></i> Sauvegardes créées avant remise à zéro</div>
    <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
      <thead><tr><th>Fichier (storage/backups)</th><th>Taille</th><th>Date</th><th>Par</th></tr></thead>
      <tbody>
      <?php foreach ($backups as $b): ?>
        <tr><td><code><?= e($b['filename']) ?></code></td><td><?= e(number_format($b['file_size'] / 1024, 1, ',', ' ')) ?> Ko</td>
          <td><?= e(format_date($b['created_at'], true)) ?></td><td><?= e($b['full_name'] ?? '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
<?php endif; ?>

<script>
(function () {
  var f = document.getElementById('resetForm'), btn = document.getElementById('resetBtn'), err = document.getElementById('resetError');
  var boxes = f.querySelectorAll('input[name="groups[]"]');
  // « Remise à zéro », « REMISE  A ZERO »… : accents, casse et espaces ignorés
  function norm(t) { return String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim().toUpperCase(); }
  function problems() {
    var p = [];
    if (!Array.prototype.some.call(boxes, function (b) { return b.checked; })) { p.push('cochez au moins une catégorie de données (ou « Tout sélectionner »)'); }
    if (norm(f.confirm_text.value) !== 'REMISE A ZERO') { p.push('tapez REMISE A ZERO dans le champ de confirmation'); }
    if (!f.password.value) { p.push('saisissez votre mot de passe'); }
    return p;
  }
  function refresh() { if (!err.classList.contains('d-none')) { var p = problems(); if (!p.length) { err.classList.add('d-none'); } else { err.textContent = 'Pour continuer : ' + p.join(' ; ') + '.'; } } }
  f.addEventListener('input', refresh); f.addEventListener('change', refresh);
  f.querySelectorAll('[data-select]').forEach(function (b) {
    b.addEventListener('click', function () { boxes.forEach(function (x) { x.checked = b.dataset.select === 'all'; }); refresh(); });
  });
  f.addEventListener('submit', function (e) {
    var p = problems();
    if (p.length) { e.preventDefault(); err.textContent = 'Pour continuer : ' + p.join(' ; ') + '.'; err.classList.remove('d-none'); err.scrollIntoView({ block: 'center', behavior: 'smooth' }); return; }
    var names = Array.prototype.filter.call(boxes, function (b) { return b.checked; })
      .map(function (b) { return '• ' + b.closest('label').querySelector('.fw-semibold').textContent.trim(); });
    if (!confirm('Supprimer définitivement :\n' + names.join('\n') + '\n\nUne sauvegarde sera créée avant. Continuer ?')) { e.preventDefault(); return; }
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Remise à zéro…';
  });
})();
</script>
