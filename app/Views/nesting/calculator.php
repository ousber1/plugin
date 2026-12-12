<?php /** Calculateur matière (imbrication réelle, sans fichiers). Variables : $materials */
$cur = (string) \App\Core\Settings::get('currency_symbol', 'DH'); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-calculator"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Devis express : saisissez les tailles et quantités, le moteur d'imbrication calcule la longueur réelle de rouleau, la chute, le coût et le prix — sans fichier.</p></div>
  <?php if (can('nesting.settings')): ?><a class="btn btn-outline-secondary" href="<?= e(url('nesting/materials')) ?>"><i class="bi bi-sliders"></i> Supports & tarifs</a><?php endif; ?>
</div>
<script type="application/json" id="calcBoot"><?= json_encode(['materials' => $materials, 'currency' => $cur], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<form method="post" action="<?= e(url('nesting/calculator')) ?>" id="calcForm"><?= csrf_field() ?>
<input type="hidden" name="rows" id="calcRows"><input type="hidden" name="name" id="calcName">
<div class="row g-3">
  <div class="col-xl-4">
    <div class="card card-body mb-3">
      <div class="btn-group w-100 mb-3" role="group" aria-label="Type">
        <input type="radio" class="btn-check" name="type" id="cDtf" value="dtf" checked><label class="btn btn-outline-dark" for="cDtf"><i class="bi bi-printer"></i> DTF</label>
        <input type="radio" class="btn-check" name="type" id="cSt" value="sticker"><label class="btn btn-outline-dark" for="cSt"><i class="bi bi-scissors"></i> Sticker / vinyle</label>
      </div>
      <label class="form-label small" for="cMat">Support</label><select class="form-select mb-2" id="cMat" name="nesting_material_id"></select>
      <div class="row g-2">
        <div class="col-6"><label class="form-label small" for="cWidth">Largeur rouleau (cm)</label><input class="form-control" id="cWidth" type="number" step="0.1" min="5"></div>
        <div class="col-6"><label class="form-label small" for="cSpacing">Espacement (cm)</label><input class="form-control" id="cSpacing" type="number" step="0.05" min="0"></div>
        <div class="col-6"><label class="form-label small" for="cMargin">Marges latérales (cm)</label><input class="form-control" id="cMargin" type="number" step="0.1" min="0"></div>
        <div class="col-6 cut-only"><label class="form-label small" for="cBleed">Fond perdu + découpe (cm)</label><input class="form-control" id="cBleed" type="number" step="0.05" min="0" value="0.2"></div>
        <div class="col-6"><label class="form-label small" for="cStrategy">Mode</label><select class="form-select" id="cStrategy"><option value="fast">Rapide</option><option value="balanced" selected>Équilibré</option><option value="max">Maximum</option></select></div>
        <div class="col-6 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="cRotate" checked><label class="form-check-label small" for="cRotate">Rotation 90°</label></div></div>
      </div>
      <hr>
      <div class="row g-2">
        <div class="col-6"><label class="form-label small" for="cCost">Support / m (<?= e($cur) ?>)</label><input class="form-control" id="cCost" type="number" step="0.01" min="0"></div>
        <div class="col-6"><label class="form-label small" for="cInk">Encre / m²</label><input class="form-control" id="cInk" type="number" step="0.01" min="0"></div>
        <div class="col-6"><label class="form-label small" for="cPrint">Impression / m</label><input class="form-control" id="cPrint" type="number" step="0.01" min="0"></div>
        <div class="col-6"><label class="form-label small" for="cExtra">Frais fixes</label><input class="form-control" id="cExtra" type="number" step="0.01" min="0" value="0"></div>
        <div class="col-12"><label class="form-label small" for="cSale">Prix de vente / m</label><input class="form-control" id="cSale" type="number" step="0.01" min="0"></div>
      </div>
    </div>
  </div>
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-header d-flex align-items-center justify-content-between"><span class="fw-semibold">Visuels</span><button type="button" class="btn btn-sm btn-outline-dark" id="cAdd"><i class="bi bi-plus-lg"></i> Ligne</button></div>
      <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Nom</th><th style="width:8rem">Largeur (cm)</th><th style="width:8rem">Hauteur (cm)</th><th style="width:7rem">Quantité</th><th style="width:3rem"></th></tr></thead><tbody id="cBody"></tbody></table></div></div>
    <div class="row g-3 mb-3" id="cResults">
      <?php foreach ([['rLength', 'Longueur de rouleau', true], ['rArea', 'Surface matière'], ['rUtil', 'Utilisation'], ['rWaste', 'Chute'], ['rCost', 'Coût de production'], ['rPer', 'Coût / exemplaire'], ['rPrice', 'Prix de vente', true], ['rMargin', 'Marge']] as $c): ?>
        <div class="col-6 col-md-3"><div class="card card-body h-100 py-2"><div class="small text-body-secondary"><?= e($c[1]) ?></div><div class="fs-5 fw-bold <?= !empty($c[2]) ? 'hoc-accent-text' : '' ?>" id="<?= e($c[0]) ?>">—</div></div></div>
      <?php endforeach; ?>
    </div>
    <div class="card"><div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold">Aperçu de l'imbrication</span><span class="small text-body-secondary" id="cInfo"></span></div>
      <div class="card-body"><canvas id="cCanvas" style="width:100%;height:70px;display:block" aria-label="Aperçu de l'imbrication"></canvas>
        <div class="alert alert-warning small mt-2 mb-0 d-none" id="cWarn"></div></div>
      <?php if (can('nesting.manage')): ?><div class="card-footer d-flex justify-content-end"><button class="btn btn-dark" id="cCreate"><i class="bi bi-box-arrow-in-right"></i> Créer un projet avec ces gabarits</button></div><?php endif; ?>
    </div>
  </div>
</div>
</form>
