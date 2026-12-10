<?php
/** Sauvegardes & tâches planifiées. Variables : $backups, $dirError, $usage, $zip, $gzip, $lastAuto, $autoOn, $frequency, $retention,
 *  $lastRun, $lastReport, $cronUrl, $cronCmd, $uploadMax */
use App\Services\BackupService;

$types = ['manual' => ['Manuelle', 'text-bg-primary'], 'automatic' => ['Automatique', 'text-bg-info'], 'pre_restore' => ['Avant restauration', 'text-bg-warning']];
$formats = ['zip' => 'ZIP (base + fichiers)', 'gz' => 'SQL compressé', 'sql' => 'SQL'];
?>
<div class="hoc-page-head">
  <div>
    <h1 class="h3 fw-bold mb-1"><i class="bi bi-cloud-arrow-up"></i> Sauvegardes &amp; tâches planifiées</h1>
    <p class="text-body-secondary mb-0">Copies complètes de la base de données, restauration et automatisation (cron).</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('settings/backup')) ?>"><i class="bi bi-gear"></i> Réglages</a>
    <?php if (can('data.export')): ?><a class="btn btn-outline-secondary" href="<?= e(url('exports')) ?>"><i class="bi bi-filetype-csv"></i> Export CSV</a><?php endif; ?>
  </div>
</div>

<?php if ($dirError): ?>
  <div class="alert alert-danger"><i class="bi bi-exclamation-octagon"></i> <?= e($dirError) ?></div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card h-100 hoc-kpi"><div class="card-body">
    <div class="hoc-kpi-label">Sauvegardes</div><div class="hoc-kpi-value"><?= count($backups) ?></div><div class="hoc-kpi-sub"><?= e(BackupService::humanSize($usage)) ?> sur le serveur</div>
  </div></div></div>
  <div class="col-6 col-lg-3"><div class="card h-100 hoc-kpi"><div class="card-body">
    <div class="hoc-kpi-label">Dernière sauvegarde</div>
    <div class="hoc-kpi-value fs-6 mt-1"><?= $backups ? e(format_date($backups[0]['created_at'], true)) : '—' ?></div>
    <div class="hoc-kpi-sub"><?= $backups ? e($types[$backups[0]['type']][0] ?? '') : 'aucune pour l\'instant' ?></div>
  </div></div></div>
  <div class="col-6 col-lg-3"><div class="card h-100 hoc-kpi"><div class="card-body">
    <div class="hoc-kpi-label">Sauvegarde automatique</div>
    <div class="hoc-kpi-value fs-6 mt-1"><?= $autoOn ? '<span class="text-success"><i class="bi bi-check-circle-fill"></i> Activée</span>' : '<span class="text-body-secondary"><i class="bi bi-pause-circle"></i> Désactivée</span>' ?></div>
    <div class="hoc-kpi-sub"><?= $frequency === 'weekly' ? 'Hebdomadaire' : 'Quotidienne' ?> · <?= (int) $retention ?> conservée(s)<?= $lastAuto ? ' · dernière ' . e(format_date($lastAuto, true)) : '' ?></div>
  </div></div></div>
  <div class="col-6 col-lg-3"><div class="card h-100 hoc-kpi"><div class="card-body">
    <div class="hoc-kpi-label">Tâches planifiées</div>
    <div class="hoc-kpi-value fs-6 mt-1"><?= $lastRun ? e(format_date($lastRun['at'], true)) : '<span class="text-warning">Jamais exécutées</span>' ?></div>
    <div class="hoc-kpi-sub"><?= $lastRun ? 'via ' . e($lastRun['trigger']) : 'configurez le cron ci-dessous' ?></div>
  </div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-plus-circle"></i> Nouvelle sauvegarde</h2>
      <p class="small text-body-secondary">Copie complète de la base (toutes les tables). Conservez toujours une copie <strong>hors du serveur</strong> (ordinateur, clé USB, cloud).</p>
      <form method="post" action="<?= e(url('backups')) ?>" data-busy="Sauvegarde en cours…"><?= csrf_field() ?>
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" name="with_files" value="1" id="bkFiles" <?= $zip ? 'checked' : 'disabled' ?>>
          <label class="form-check-label" for="bkFiles">Inclure les fichiers envoyés (logos, photos produits, justificatifs)</label>
          <?php if (!$zip): ?><div class="form-text text-warning">Extension PHP « zip » indisponible sur ce serveur : base de données uniquement.</div><?php endif; ?>
        </div>
        <div class="mb-3"><label class="form-label small" for="bkNotes">Note (facultatif)</label>
          <input class="form-control" id="bkNotes" name="notes" maxlength="255" placeholder="Ex. : avant clôture de l'exercice"></div>
        <button class="btn btn-dark"><i class="bi bi-cloud-arrow-up"></i> Créer la sauvegarde</button>
        <span class="small text-body-secondary ms-2">Format : <?= $zip ? 'ZIP' : ($gzip ? 'SQL compressé (.sql.gz)' : 'SQL') ?></span>
      </form>
    </div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-upload"></i> Importer une sauvegarde</h2>
      <p class="small text-body-secondary">Fichier <code>.zip</code>, <code>.sql.gz</code> ou <code>.sql</code> créé par ce logiciel (taille max. du serveur : <?= e($uploadMax) ?>). Il est ajouté à l'historique ; la restauration se fait ensuite depuis la liste.</p>
      <form method="post" action="<?= e(url('backups/import')) ?>" enctype="multipart/form-data" data-busy="Import en cours…"><?= csrf_field() ?>
        <div class="input-group">
          <input class="form-control" type="file" name="backup_file" accept=".zip,.gz,.sql" required aria-label="Fichier de sauvegarde">
          <button class="btn btn-outline-dark"><i class="bi bi-upload"></i> Importer</button>
        </div>
      </form>
    </div></div>
  </div>
</div>

<div class="card mb-3">
  <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
    <h2 class="h6 fw-bold mb-0">Historique des sauvegardes</h2>
    <span class="small text-body-secondary">Fichiers protégés dans <code>storage/backups</code> (inaccessibles depuis le web)</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Date</th><th>Fichier</th><th>Type</th><th class="text-end">Taille</th><th>Par</th><th>Statut</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
      <?php if (!$backups): ?><tr><td colspan="7" class="hoc-empty"><i class="bi bi-cloud"></i>Aucune sauvegarde. Créez la première ci-dessus.</td></tr><?php endif; ?>
      <?php foreach ($backups as $b): [$tl, $tc] = $types[$b['type']] ?? [$b['type'], 'text-bg-secondary']; ?>
        <tr class="<?= $b['exists'] ? '' : 'opacity-50' ?>">
          <td class="text-nowrap small"><?= e(format_date($b['created_at'], true)) ?></td>
          <td class="small"><code><?= e($b['filename']) ?></code>
            <div class="text-body-secondary"><?= e($b['partial'] ? 'Copie partielle (remise à zéro)' : ($formats[$b['format']] ?? '')) ?><?= $b['notes'] ? ' · ' . e($b['notes']) : '' ?></div></td>
          <td><span class="badge <?= $tc ?> hoc-backup-badge"><?= e($tl) ?></span></td>
          <td class="text-end small text-nowrap"><?= e(BackupService::humanSize((int) $b['file_size'])) ?></td>
          <td class="small"><?= e($b['full_name'] ?? 'Système') ?></td>
          <td class="small"><?php if (!$b['exists']): ?><span class="text-danger"><i class="bi bi-x-circle"></i> Fichier absent</span>
            <?php elseif ($b['status'] === 'restored'): ?><span class="text-success"><i class="bi bi-arrow-counterclockwise"></i> Restaurée</span>
            <?php elseif ($b['status'] === 'failed'): ?><span class="text-danger">Échec</span>
            <?php else: ?><span class="text-success"><i class="bi bi-check-circle"></i> OK</span><?php endif; ?></td>
          <td class="text-end text-nowrap">
            <?php if ($b['exists']): ?>
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('backups/' . (int) $b['id'] . '/download')) ?>" title="Télécharger"><i class="bi bi-download"></i><span class="visually-hidden">Télécharger</span></a>
              <?php if (!$b['partial']): ?>
                <button class="btn btn-sm btn-outline-warning" type="button" data-bs-toggle="modal" data-bs-target="#restoreModal"
                  data-restore-url="<?= e(url('backups/' . (int) $b['id'] . '/restore')) ?>" data-restore-name="<?= e($b['filename']) ?>"
                  data-restore-date="<?= e(format_date($b['created_at'], true)) ?>" data-restore-zip="<?= $b['format'] === 'zip' ? '1' : '0' ?>" title="Restaurer"><i class="bi bi-arrow-counterclockwise"></i><span class="visually-hidden">Restaurer</span></button>
              <?php endif; ?>
            <?php endif; ?>
            <form class="d-inline" method="post" action="<?= e(url('backups/' . (int) $b['id'] . '/delete')) ?>" data-confirm="Supprimer définitivement la sauvegarde <?= e($b['filename']) ?> ?"><?= csrf_field() ?>
              <button class="btn btn-sm btn-outline-danger" title="Supprimer"><i class="bi bi-trash"></i><span class="visually-hidden">Supprimer</span></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card mb-3 hoc-cron-box">
  <div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
      <h2 class="h6 fw-bold mb-0"><i class="bi bi-clock-history"></i> Tâches planifiées (cron)</h2>
      <div class="d-flex gap-2">
        <form method="post" action="<?= e(url('backups/run-tasks')) ?>" data-busy="Exécution…"><?= csrf_field() ?><button class="btn btn-sm btn-dark"><i class="bi bi-play-fill"></i> Exécuter maintenant</button></form>
        <form method="post" action="<?= e(url('backups/token')) ?>" data-confirm="Générer une nouvelle URL ? L'ancienne cessera de fonctionner."><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-key"></i> Nouvelle URL</button></form>
      </div>
    </div>
    <p class="small text-body-secondary">Une seule tâche exécute tout : factures et devis échus, alertes de production et de maintenance, dépenses récurrentes, échéances fournisseurs, sauvegarde automatique, envoi des notifications par e-mail et nettoyage des anciens journaux.
      Sans cron, ces vérifications se font quand même, au plus une fois par heure, lors de la visite du tableau de bord.</p>
    <div class="row g-3">
      <div class="col-lg-6">
        <div class="small fw-semibold mb-1">cPanel › Tâches Cron — commande (recommandé, toutes les heures)</div>
        <div class="input-group input-group-sm"><input class="form-control font-monospace" readonly value="<?= e($cronCmd) ?> &gt;/dev/null 2&gt;&amp;1" id="cronCmd" aria-label="Commande cron">
          <button class="btn btn-outline-secondary" type="button" data-copy="#cronCmd"><i class="bi bi-clipboard"></i> Copier</button></div>
        <div class="form-text">Le chemin de PHP peut varier selon l'hébergeur (ex. <code>/usr/local/bin/php</code>, <code>/opt/cpanel/ea-php82/root/usr/bin/php</code>).</div>
      </div>
      <div class="col-lg-6">
        <div class="small fw-semibold mb-1">Ou URL secrète (service de cron externe, wget)</div>
        <div class="input-group input-group-sm"><input class="form-control font-monospace" readonly value="<?= e($cronUrl) ?>" id="cronUrl" aria-label="URL des tâches planifiées">
          <button class="btn btn-outline-secondary" type="button" data-copy="#cronUrl"><i class="bi bi-clipboard"></i> Copier</button></div>
        <div class="form-text">Gardez cette URL secrète. Exemple : <code>wget -q -O /dev/null "<?= e($cronUrl) ?>"</code></div>
      </div>
    </div>
    <?php if ($lastReport): ?>
      <div class="mt-3"><div class="small fw-semibold mb-1">Dernier rapport<?= $lastRun ? ' (' . e(format_date($lastRun['at'], true)) . ', ' . e($lastRun['trigger']) . ')' : '' ?></div>
        <ul class="list-group list-group-flush small">
          <?php foreach ($lastReport as $task => $res): $err = str_starts_with((string) $res, 'ERREUR'); ?>
            <li class="list-group-item d-flex justify-content-between gap-2 px-0"><span><?= e($task) ?></span><span class="<?= $err ? 'text-danger fw-semibold' : 'text-body-secondary' ?> text-end"><?= e((string) $res) ?></span></li>
          <?php endforeach; ?>
        </ul></div>
    <?php endif; ?>
  </div>
</div>

<div class="modal fade" id="restoreModal" tabindex="-1" aria-labelledby="restoreTitle" aria-hidden="true">
  <div class="modal-dialog"><form class="modal-content" method="post" action="" id="restoreForm" data-busy="Restauration en cours… ne fermez pas la page."><?= csrf_field() ?>
    <div class="modal-header"><h2 class="modal-title h5" id="restoreTitle"><i class="bi bi-arrow-counterclockwise"></i> Restaurer une sauvegarde</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
    <div class="modal-body">
      <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle-fill"></i> <strong>Toutes les données actuelles seront remplacées</strong> par celles du <span id="restoreDate"></span>
        (<code id="restoreName"></code>). Une sauvegarde de l'état actuel est créée automatiquement juste avant.</div>
      <div class="form-check mb-3 d-none" id="restoreFilesWrap"><input class="form-check-input" type="checkbox" name="restore_files" value="1" id="restoreFiles" checked>
        <label class="form-check-label" for="restoreFiles">Restaurer aussi les fichiers (logos, photos, justificatifs)</label></div>
      <div class="mb-3"><label class="form-label" for="restorePwd">Votre mot de passe</label><input class="form-control" type="password" name="password" id="restorePwd" required autocomplete="current-password"></div>
      <div><label class="form-label" for="restoreConfirm">Tapez <strong>RESTAURER</strong> pour confirmer</label><input class="form-control" name="confirm_text" id="restoreConfirm" required autocomplete="off" pattern="[Rr][Ee][Ss][Tt][Aa][Uu][Rr][Ee][Rr]"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button><button class="btn btn-warning"><i class="bi bi-arrow-counterclockwise"></i> Restaurer</button></div>
  </form></div>
</div>
<script>
(function () {
  var m = document.getElementById('restoreModal');
  m.addEventListener('show.bs.modal', function (e) {
    var b = e.relatedTarget; if (!b) { return; }
    document.getElementById('restoreForm').action = b.getAttribute('data-restore-url');
    document.getElementById('restoreName').textContent = b.getAttribute('data-restore-name');
    document.getElementById('restoreDate').textContent = b.getAttribute('data-restore-date');
    document.getElementById('restoreFilesWrap').classList.toggle('d-none', b.getAttribute('data-restore-zip') !== '1');
    document.getElementById('restorePwd').value = ''; document.getElementById('restoreConfirm').value = '';
  });
  m.addEventListener('shown.bs.modal', function () { document.getElementById('restorePwd').focus(); });
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.querySelector(btn.getAttribute('data-copy')); input.select();
      var done = function () { btn.innerHTML = '<i class="bi bi-check2"></i> Copié'; setTimeout(function () { btn.innerHTML = '<i class="bi bi-clipboard"></i> Copier'; }, 1500); };
      if (navigator.clipboard) { navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); }); } else { document.execCommand('copy'); done(); }
    });
  });
  document.querySelectorAll('form[data-busy]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (e.defaultPrevented) { return; }
      var btn = f.querySelector('button:not([type="button"])');
      if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + f.getAttribute('data-busy'); }
    });
  });
})();
</script>
