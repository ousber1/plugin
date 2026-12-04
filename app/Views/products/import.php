<?php /** Import CSV du catalogue. Variables : $report, $pendingImages */ ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1">Importer le catalogue</h1><p class="text-body-secondary mb-0">Produits et services depuis un fichier CSV (Excel : « CSV UTF-8 »).</p></div>
  <a href="<?= e(url('products')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<?php \App\Core\View::partial('import_report', ['report' => $report, 'back' => 'products']); ?>
<?php if ($pendingImages > 0): ?>
  <div class="card mb-4 border-primary" id="imgCard" data-url="<?= e(url('products/fetch-images')) ?>">
    <div class="card-body">
      <div class="d-flex flex-wrap align-items-center gap-3">
        <i class="bi bi-images fs-2 text-primary"></i>
        <div class="flex-grow-1">
          <div class="fw-semibold"><span id="imgRemaining"><?= (int) $pendingImages ?></span> image(s) d'articles à récupérer</div>
          <div class="small text-body-secondary">Les photos indiquées dans la colonne « Image URL » sont téléchargées sur votre hébergement par petits lots. Laissez cette page ouverte pendant l'opération.</div>
        </div>
        <button class="btn btn-primary" type="button" id="imgStart"><i class="bi bi-cloud-download"></i> Récupérer les images</button>
      </div>
      <div class="progress mt-3 d-none" id="imgProgress" style="height:10px"><div class="progress-bar progress-bar-striped progress-bar-animated" style="width:0%"></div></div>
      <div class="small mt-2" id="imgStatus"></div>
    </div>
  </div>
  <script>
  (function () {
    var card = document.getElementById('imgCard'), btn = document.getElementById('imgStart'), total = <?= (int) $pendingImages ?>, ok = 0, ko = 0, stop = false;
    function step() {
      if (stop) { return; }
      HOC.fetchJson(card.dataset.url, { method: 'POST' }).then(function (d) {
        ok += d.done; ko += d.failed;
        var pct = total ? Math.round((total - d.remaining) / total * 100) : 100;
        card.querySelector('.progress-bar').style.width = pct + '%';
        document.getElementById('imgRemaining').textContent = d.remaining;
        document.getElementById('imgStatus').textContent = ok + ' image(s) récupérée(s)' + (ko ? ', ' + ko + ' échec(s)' + (d.error ? ' (dernier : ' + d.error + ')' : '') : '') + ' — ' + pct + ' %';
        if (d.remaining > 0 && (d.done + d.failed) > 0) { setTimeout(step, 150); }
        else { btn.disabled = false; btn.innerHTML = '<i class="bi bi-check2"></i> Terminé'; card.querySelector('.progress-bar').classList.remove('progress-bar-animated'); }
      }).catch(function (e) {
        document.getElementById('imgStatus').textContent = 'Interruption : ' + (e.message || 'erreur réseau') + '. Cliquez à nouveau pour reprendre.';
        btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Reprendre';
      });
    }
    btn.addEventListener('click', function () {
      btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Récupération…';
      document.getElementById('imgProgress').classList.remove('d-none'); step();
    });
  })();
  </script>
<?php endif; ?>
<div class="row g-4">
  <div class="col-lg-6"><form method="post" action="<?= e(url('products/import')) ?>" enctype="multipart/form-data" class="card"><div class="card-body"><?= csrf_field() ?>
    <label class="form-label" for="file">Fichier CSV</label><input class="form-control mb-3" type="file" id="file" name="file" accept=".csv,text/csv" required>
    <button class="btn btn-dark"><i class="bi bi-upload"></i> Lancer l'import</button></div></form></div>
  <div class="col-lg-6"><div class="card"><div class="card-body small">
    <p class="fw-semibold mb-2">Règles d'import</p>
    <ul class="mb-3">
      <li>Un <strong>Code</strong> existant met à jour l'article ; sinon il est créé (code automatique si vide).</li>
      <li>Colonnes : Code, Nom, Nom FR, Type, Catégorie, Unité, Prix achat, Coût estimé, Prix vente, Prix minimum, Prix professionnel, Prix gros, Prix contrat, TVA, Code-barres, Suivi stock, Stock, Stock minimum, Description, Actif, Catégorie parente, Image URL.</li>
      <li>Unité : code, nom ou symbole (piece, m2, ml, Mètre carré, m²…). Catégorie : une catégorie inconnue est <strong>créée automatiquement</strong> (sous la « Catégorie parente » si elle est renseignée). TVA : taux (20, 14, 10, 7, 0).</li>
      <li><strong>Stock</strong> : utilisé uniquement comme stock initial d'un nouvel article (mouvement tracé). Le stock d'un article existant n'est jamais écrasé : utilisez un inventaire.</li>
      <li><strong>Image URL</strong> (https) : la photo est téléchargée ensuite, par lots, avec le bouton « Récupérer les images ».</li>
      <li>Nombres acceptés : « 1 250,50 » ou « 1250.50 ».</li>
    </ul>
    <a class="btn btn-sm btn-outline-dark" href="<?= e(url('products/import-template')) ?>"><i class="bi bi-filetype-csv"></i> Télécharger le modèle</a>
  </div></div></div>
</div>
