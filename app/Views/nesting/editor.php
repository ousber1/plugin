<?php /** Espace de travail auto nesting. Variables : $p, $boot */
use App\Services\NestingService;
$sticker = $p['type'] === 'sticker';
$can = $boot['can'];
[$stLabel, $stClass] = NestingService::STATUSES[$p['status']];
$num = static fn(string $k, string $label, string $unit = 'cm', string $step = '0.1', string $extra = '') =>
    '<div class="col-6"><label class="form-label small mb-1" for="s_' . $k . '">' . e($label) . '</label><div class="input-group input-group-sm"><input type="number" class="form-control" id="s_' . $k . '" data-setting="' . $k . '" step="' . $step . '" min="0"' . $extra . '><span class="input-group-text">' . e($unit) . '</span></div></div>';
?>
<div class="nest-app" data-type="<?= e($p['type']) ?>">
  <script type="application/json" id="nestBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRESERVE_ZERO_FRACTION) ?></script>

  <!-- Barre d'outils -->
  <div class="nest-toolbar">
    <div class="d-flex align-items-center gap-2 min-w-0 me-auto">
      <span class="nest-type-badge <?= $sticker ? 'is-sticker' : '' ?>"><i class="bi <?= $sticker ? 'bi-scissors' : 'bi-grid-1x2' ?>"></i> <?= $sticker ? 'STICKER' : 'DTF' ?></span>
      <div class="min-w-0"><div class="fw-bold text-truncate lh-sm"><?= e($p['number']) ?> — <?= e($p['name']) ?></div>
        <div class="d-flex gap-2 align-items-center"><span class="badge text-bg-<?= e($stClass) ?>" id="nestStatus"><?= e($stLabel) ?></span><span class="small" id="nestSaveState"></span></div></div>
    </div>
    <div class="btn-group btn-group-sm" role="group" aria-label="Historique">
      <button type="button" class="btn btn-outline-secondary" id="nestUndo" data-act="undo" title="Annuler (Ctrl+Z)"><i class="bi bi-arrow-counterclockwise"></i></button>
      <button type="button" class="btn btn-outline-secondary" id="nestRedo" data-act="redo" title="Rétablir (Ctrl+Y)"><i class="bi bi-arrow-clockwise"></i></button>
    </div>
    <div class="btn-group btn-group-sm" role="group" aria-label="Outils">
      <button type="button" class="btn btn-outline-secondary active" data-act="tool-select" title="Sélection"><i class="bi bi-cursor"></i></button>
      <button type="button" class="btn btn-outline-secondary" data-act="tool-hand" title="Déplacer la vue (Espace)"><i class="bi bi-hand-index"></i></button>
    </div>
    <div class="btn-group btn-group-sm align-items-center" role="group" aria-label="Zoom">
      <button type="button" class="btn btn-outline-secondary" data-act="zoom-out" title="Zoom arrière (-)"><i class="bi bi-zoom-out"></i></button>
      <button type="button" class="btn btn-outline-secondary nest-zoom" data-act="fit" title="Ajuster à la largeur (0)" id="nestZoom">100 %</button>
      <button type="button" class="btn btn-outline-secondary" data-act="zoom-in" title="Zoom avant (+)"><i class="bi bi-zoom-in"></i></button>
      <button type="button" class="btn btn-outline-secondary" data-act="fit-all" title="Tout le rouleau"><i class="bi bi-arrows-angle-contract"></i></button>
    </div>
    <div class="btn-group btn-group-sm" role="group" aria-label="Sélection">
      <button type="button" class="btn btn-outline-secondary" id="nestRotate" data-act="rotate" title="Pivoter 90° (R)"><i class="bi bi-arrow-repeat"></i></button>
      <button type="button" class="btn btn-outline-secondary" id="nestDuplicate" data-act="duplicate" title="Dupliquer (Ctrl+D)"><i class="bi bi-copy"></i></button>
      <button type="button" class="btn btn-outline-secondary" id="nestDelete" data-act="delete" title="Retirer (Suppr)"><i class="bi bi-trash"></i></button>
    </div>
    <?php if ($can['manage']): ?>
      <button type="button" class="btn btn-sm btn-accent fw-semibold" data-act="autonest" id="nestAuto"><i class="bi bi-magic"></i> Imbrication auto</button>
      <button type="button" class="btn btn-sm btn-dark" data-act="save" id="nestSave" title="Ctrl+S"><i class="bi bi-floppy"></i> Enregistrer</button>
    <?php else: ?><button type="button" class="d-none" id="nestSave"></button><?php endif; ?>
    <div class="dropdown">
      <button class="btn btn-sm btn-outline-secondary dropdown-toggle fw-semibold" data-bs-toggle="dropdown" aria-expanded="false" <?= $can['manage'] ? '' : 'disabled' ?>><i class="bi bi-box-arrow-up"></i> Exporter</button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><h6 class="dropdown-header">Impression (taille réelle)</h6></li>
        <li><button class="dropdown-item" data-act="export-pdf"><i class="bi bi-filetype-pdf"></i> PDF<?= $sticker ? ' (impression + découpe)' : '' ?></button></li>
        <li><button class="dropdown-item" data-act="export-png"><i class="bi bi-filetype-png"></i> PNG transparent</button></li>
        <li><button class="dropdown-item" data-act="export-tiff"><i class="bi bi-file-earmark-image"></i> TIFF</button></li>
        <li><button class="dropdown-item" data-act="export-svg"><i class="bi bi-filetype-svg"></i> SVG<?= $sticker ? ' (impression + découpe)' : '' ?></button></li>
        <?php if ($sticker): ?>
          <li><hr class="dropdown-divider"></li><li><h6 class="dropdown-header">Traceur de découpe</h6></li>
          <li><button class="dropdown-item" data-act="export-svg_cut"><i class="bi bi-scissors"></i> SVG découpe seule</button></li>
          <li><button class="dropdown-item" data-act="export-pdf_cut"><i class="bi bi-scissors"></i> PDF découpe seule</button></li>
        <?php endif; ?>
      </ul>
    </div>
    <div class="dropdown">
      <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-label="Plus d'actions"><i class="bi bi-three-dots-vertical"></i></button>
      <ul class="dropdown-menu dropdown-menu-end">
        <?php if ($can['produce']): ?><li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#nestProduceModal"><i class="bi bi-check2-circle"></i> Valider la production…</button></li><?php endif; ?>
        <li><a class="dropdown-item" href="<?= e(url('nesting')) ?>"><i class="bi bi-folder2-open"></i> Projets enregistrés</a></li>
        <?php if ($can['manage']): ?>
          <li><form method="post" action="<?= e(url('nesting/' . $p['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="dropdown-item"><i class="bi bi-files"></i> Dupliquer le projet</button></form></li>
          <li><form method="post" action="<?= e(url('nesting/' . $p['id'] . '/archive')) ?>"><?= csrf_field() ?><button class="dropdown-item"><i class="bi bi-archive"></i> <?= $p['status'] === 'archived' ? 'Restaurer' : 'Archiver' ?></button></form></li>
          <li><hr class="dropdown-divider"></li>
          <li><form method="post" action="<?= e(url('nesting/' . $p['id'] . '/delete')) ?>" data-confirm="Supprimer ce projet d'imbrication ?"><?= csrf_field() ?><button class="dropdown-item text-danger"><i class="bi bi-trash"></i> Supprimer le projet</button></form></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>

  <div class="nest-body">
    <!-- Panneau de gauche : paramètres et visuels -->
    <aside class="nest-left">
      <div class="accordion accordion-flush" id="nestAcc">
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#accRoll">Projet & rouleau</button></h2>
          <div id="accRoll" class="accordion-collapse collapse show"><div class="accordion-body row g-2">
            <div class="col-12"><label class="form-label small mb-1" for="s_name">Nom du projet</label><input class="form-control form-control-sm" id="s_name" data-setting="name" type="text" maxlength="190"></div>
            <div class="col-12"><label class="form-label small mb-1">Client</label>
              <div class="d-flex gap-1"><div class="hoc-lookup flex-grow-1" data-lookup="<?= e(url('customers/lookup')) ?>" id="nestCustomerBox">
                <input class="form-control form-control-sm" data-lookup-input placeholder="Rechercher un client…" autocomplete="off" value="<?= e($boot['customer']['name'] ?? '') ?>" <?= $can['manage'] ? '' : 'disabled' ?> aria-label="Client">
                <input type="hidden" data-lookup-value value="<?= (int) ($boot['customer']['id'] ?? 0) ?>"></div>
                <?php if ($can['manage']): ?><button type="button" class="btn btn-sm btn-outline-secondary" id="nestCustomerClear" title="Retirer le client"><i class="bi bi-x"></i></button><?php endif; ?></div></div>
            <?php if ($boot['productionOrder'] || $boot['sale']): ?>
              <div class="col-12 small">
                <?php if ($boot['productionOrder']): ?><a href="<?= e(url('production/' . $boot['productionOrder']['id'])) ?>"><i class="bi bi-gear-wide-connected"></i> <?= e($boot['productionOrder']['number']) ?></a> · <?php endif; ?>
                <?php if ($boot['sale']): ?><a href="<?= e(url('sales/' . $boot['sale']['id'])) ?>"><i class="bi bi-receipt"></i> <?= e($boot['sale']['number']) ?></a><?php endif; ?>
              </div>
            <?php endif; ?>
            <div class="col-12"><label class="form-label small mb-1" for="nestMaterial">Support</label>
              <select class="form-select form-select-sm" id="nestMaterial" <?= $can['manage'] ? '' : 'disabled' ?>>
                <?php foreach ($boot['materials'] as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $m['id'] === (int) $p['nesting_material_id'] ? 'selected' : '' ?>><?= e($m['name']) ?> — <?= e(number_fr((float) $m['roll_width_cm'], 0)) ?> cm</option><?php endforeach; ?>
              </select></div>
            <?= $num('roll_width_cm', 'Largeur du rouleau', 'cm', '0.1', $sticker ? '' : ' readonly title="DTF : largeur fixe du support"') ?>
            <?= $num('spacing_cm', 'Espacement', 'cm', '0.05') ?>
            <?= $num('margin_left_cm', 'Marge gauche') ?><?= $num('margin_right_cm', 'Marge droite') ?>
            <?= $num('margin_top_cm', 'Marge début') ?><?= $num('margin_bottom_cm', 'Marge fin') ?>
            <?= $num('max_length_cm', 'Longueur max (0 = ∞)', 'cm', '1') ?>
          </div></div>
        </div>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#accNest">Imbrication</button></h2>
          <div id="accNest" class="accordion-collapse collapse show"><div class="accordion-body">
            <label class="form-label small mb-1" for="s_strategy">Mode</label>
            <select class="form-select form-select-sm mb-2" id="s_strategy" data-setting="strategy">
              <?php foreach (NestingService::STRATEGIES as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?>
            </select>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="s_rot" data-setting="allow_rotation"><label class="form-check-label small" for="s_rot">Rotation automatique 0° / 90°</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="s_order" data-setting="keep_order"><label class="form-check-label small" for="s_order">Respecter l'ordre de la liste</label></div>
            <div class="form-text">Rapide : une passe. Équilibré : 25 combinaisons + 2e passe. Maximum : recherche aléatoire supplémentaire (quelques secondes).</div>
          </div></div>
        </div>
        <?php if ($sticker): ?>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#accCut">Découpe</button></h2>
          <div id="accCut" class="accordion-collapse collapse"><div class="accordion-body row g-2">
            <div class="col-12"><label class="form-label small mb-1" for="s_cut">Mode de découpe</label><select class="form-select form-select-sm" id="s_cut" data-setting="cut_mode">
              <?php foreach (NestingService::CUT_MODES as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
            <?= $num('bleed_cm', 'Fond perdu', 'cm', '0.05') ?><?= $num('cut_offset_cm', 'Décalage découpe', 'cm', '0.05') ?>
            <div class="col-12 form-text">Traits en ton direct <strong><?= e($boot['settings']['spotKiss']) ?></strong> (mi-chair) / <strong><?= e($boot['settings']['spotDie']) ?></strong> (pleine chair). Le contour suit la transparence du PNG.</div>
          </div></div>
        </div>
        <?php endif; ?>
        <div class="accordion-item">
          <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#accCost">Coûts & prix</button></h2>
          <div id="accCost" class="accordion-collapse collapse"><div class="accordion-body row g-2">
            <?= $num('cost_per_m', $sticker ? 'Vinyle / mètre' : 'Film DTF / mètre', $boot['settings']['currency'], '0.01') ?>
            <?= $num('ink_cost_per_m2', 'Encre' . ($sticker ? '' : ' + poudre') . ' / m²', $boot['settings']['currency'], '0.01') ?>
            <?= $num('print_cost_per_m', 'Impression / mètre', $boot['settings']['currency'], '0.01') ?>
            <?= $num('extra_cost', 'Frais supplémentaires', $boot['settings']['currency'], '0.01') ?>
            <?= $num('sale_price_per_m', 'Prix de vente / mètre', $boot['settings']['currency'], '0.01') ?>
            <div class="col-6"><label class="form-label small mb-1" for="s_price">Prix imposé</label><div class="input-group input-group-sm"><input type="text" inputmode="decimal" class="form-control" id="s_price" data-setting="sale_price" placeholder="auto"><span class="input-group-text"><?= e($boot['settings']['currency']) ?></span></div></div>
            <?php if ($can['settings']): ?><div class="col-12 small"><a href="<?= e(url('nesting/materials')) ?>"><i class="bi bi-sliders"></i> Supports & tarifs par défaut</a></div><?php endif; ?>
          </div></div>
        </div>
      </div>
      <div class="nest-designs">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <div class="fw-semibold">Visuels</div>
          <?php if ($can['manage']): ?>
          <div class="d-flex gap-1">
            <label class="btn btn-sm btn-dark mb-0" title="PNG, SVG ou PDF"><i class="bi bi-upload"></i> Ajouter<input type="file" id="nestFile" class="d-none" multiple accept=".png,.svg,.pdf,image/png,image/svg+xml,application/pdf"></label>
            <div class="dropdown"><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-label="Autres sources"><i class="bi bi-plus-lg"></i></button>
              <ul class="dropdown-menu dropdown-menu-end">
                <li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#nestSourcesModal"><i class="bi bi-cloud-download"></i> Fichiers de la commande / du client</button></li>
                <li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#nestPlaceholderModal"><i class="bi bi-bounding-box"></i> Gabarit sans fichier</button></li>
              </ul></div>
          </div>
          <?php endif; ?>
        </div>
        <button type="button" class="btn btn-sm btn-outline-danger w-100 mb-2 d-none" id="nestMissingBtn" data-act="missing"></button>
        <div id="nestItems" class="nest-items"></div>
      </div>
    </aside>

    <!-- Aperçu du rouleau -->
    <main class="nest-stage" id="nestStage">
      <canvas id="nestCanvas" tabindex="0" aria-label="Aperçu du rouleau à l'échelle"></canvas>
      <div class="nest-drop"><i class="bi bi-cloud-arrow-up"></i> Déposez vos fichiers PNG, SVG ou PDF</div>
      <div class="nest-warn alert alert-warning py-1 px-2 small d-none" id="nestLayoutWarn"></div>
      <div class="nest-busy d-none" id="nestBusy"><div class="spinner-border spinner-border-sm"></div> <span id="nestBusyText"></span>
        <div class="progress mt-2 d-none" style="height:4px"><div class="progress-bar bg-accent" id="nestBusyBar"></div></div></div>
      <div class="nest-toasts" id="nestToasts" aria-live="polite"></div>
    </main>

    <!-- Propriétés -->
    <aside class="nest-right">
      <div class="fw-semibold mb-2">Propriétés</div>
      <div id="nestProps"></div>
    </aside>
  </div>

  <!-- Statistiques de production -->
  <div class="nest-stats">
    <div class="nest-stat"><span>Visuels</span><strong id="stDesigns">0</strong><small>modèles</small></div>
    <div class="nest-stat" id="stRemainingBox"><span>Exemplaires placés</span><strong id="stCopies">0</strong><small><span id="stRemaining">0</span> restant(s)</small></div>
    <div class="nest-stat"><span>Largeur</span><strong id="stWidth">—</strong><small id="stUsable"></small></div>
    <div class="nest-stat is-key"><span>Longueur utilisée</span><strong id="stLength">—</strong><small id="stLengthCm"></small></div>
    <div class="nest-stat"><span>Surface matière</span><strong id="stArea">—</strong><small id="stPrinted"></small></div>
    <div class="nest-stat"><span>Chute estimée</span><strong id="stWaste">—</strong><small id="stWasteRate"></small></div>
    <div class="nest-stat"><span>Utilisation</span><strong id="stUtil">—</strong><div class="progress mt-1" style="height:4px"><div class="progress-bar" id="stUtilBar"></div></div></div>
    <div class="nest-stat"><span>Coût de production</span><strong id="stCost">—</strong><small id="stPerCopy"></small></div>
    <div class="nest-stat is-key"><span>Prix de vente</span><strong id="stPrice">—</strong><small id="stMargin"></small></div>
  </div>
</div>

<!-- Export -->
<div class="modal fade" id="nestExportModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-box-arrow-up"></i> Export d'impression</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body row g-3">
    <div class="col-md-6"><label class="form-label" for="exFormat">Format</label><select class="form-select" id="exFormat">
      <option value="pdf">PDF<?= $sticker ? ' impression + découpe' : '' ?></option><option value="png">PNG transparent</option><option value="tiff">TIFF</option><option value="svg">SVG<?= $sticker ? ' impression + découpe' : '' ?></option>
      <?php if ($sticker): ?><option value="svg_cut">SVG découpe seule</option><option value="pdf_cut">PDF découpe seule</option><?php endif; ?></select></div>
    <div class="col-md-6"><label class="form-label" for="exScope">Contenu</label><select class="form-select" id="exScope"><option value="all">Tout le rouleau</option><option value="selection">Visuels sélectionnés</option></select></div>
    <div class="col-md-6" id="exDpiRow"><label class="form-label" for="exDpi">Résolution</label><div class="input-group"><input type="number" class="form-control" id="exDpi" min="36" max="1200" step="1" list="dpis"><span class="input-group-text">dpi</span></div>
      <datalist id="dpis"><option value="150"><option value="200"><option value="300"><option value="360"><option value="600"><option value="720"></datalist></div>
    <div class="col-12"><div class="alert alert-light border small mb-0" id="exInfo"></div></div>
    <div class="col-12 form-text">Dimensions physiques exactes, sans mise à l'échelle : 1 cm du projet = 1 cm imprimé. Transparence conservée (PNG, TIFF, PDF).</div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button><button type="button" class="btn btn-dark" id="exGo"><i class="bi bi-download"></i> Exporter</button></div>
</div></div></div>

<!-- Fichiers de la commande -->
<div class="modal fade" id="nestSourcesModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Importer depuis la commande</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body"><p class="small text-body-secondary">Fichiers PNG, SVG et PDF de l'ordre de production lié et de la fiche du client.</p><div class="list-group" id="nestSourcesList"></div></div>
  <div class="modal-footer"><button type="button" class="btn btn-dark" id="nestSourcesImport"><i class="bi bi-download"></i> Importer la sélection</button></div>
</div></div></div>

<!-- Gabarit -->
<div class="modal fade" id="nestPlaceholderModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-sm"><form class="modal-content" id="nestPlaceholderForm">
  <div class="modal-header"><h5 class="modal-title">Gabarit sans fichier</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body row g-2">
    <div class="col-12"><label class="form-label small" for="phName">Nom</label><input class="form-control" id="phName" name="name" maxlength="190" placeholder="Logo poitrine"></div>
    <div class="col-6"><label class="form-label small" for="phW">Largeur (cm)</label><input class="form-control" id="phW" name="width_cm" type="number" step="0.1" min="0.1" required></div>
    <div class="col-6"><label class="form-label small" for="phH">Hauteur (cm)</label><input class="form-control" id="phH" name="height_cm" type="number" step="0.1" min="0.1" required></div>
    <div class="col-6"><label class="form-label small" for="phQ">Quantité</label><input class="form-control" id="phQ" name="quantity" type="number" min="1" max="5000" value="1" required></div>
  </div>
  <div class="modal-footer"><button class="btn btn-dark">Ajouter</button></div>
</form></div></div>

<?php if ($can['produce']): $stats = $boot['stats']; ?>
<!-- Production -->
<div class="modal fade" id="nestProduceModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-check2-circle"></i> Valider la production</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
  <div class="modal-body">
    <p class="small text-body-secondary">Enregistre la production du projet <strong>tel qu'enregistré</strong> : la longueur de support est déduite du stock (matière liée au support), le coût est ajouté à l'ordre de production et une ligne est inscrite dans l'historique.
      Enregistrez vos modifications avant de valider.</p>
    <form method="post" action="<?= e(url('nesting/' . $p['id'] . '/produce')) ?>" class="row g-3" id="nestProduceForm"><?= csrf_field() ?>
      <div class="col-md-6"><label class="form-label" for="prodOrder">Ordre de production</label>
        <select class="form-select" id="prodOrder" name="production_order_id"><option value="">— Aucun (stock seulement) —</option>
          <?php $seen = []; if ($boot['productionOrder']): $seen[$boot['productionOrder']['id']] = 1; ?><option value="<?= (int) $boot['productionOrder']['id'] ?>" selected><?= e($boot['productionOrder']['number'] . ' — ' . $boot['productionOrder']['title']) ?></option><?php endif; ?>
          <?php foreach ($boot['openOrders'] as $o): if (isset($seen[$o['id']])) { continue; } ?><option value="<?= (int) $o['id'] ?>"><?= e($o['number'] . ' — ' . $o['title']) ?></option><?php endforeach; ?>
        </select><div class="form-text">Ordres en cours du client du projet.</div></div>
      <div class="col-md-6"><label class="form-label" for="prodNotes">Note</label><input class="form-control" id="prodNotes" name="notes" maxlength="255" placeholder="Ex. impression du matin, machine 1"></div>
      <?php if ($p['status'] === 'produced'): ?><div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="prodAgain" name="again" value="1" required><label class="form-check-label" for="prodAgain">Ce projet a déjà été produit : je confirme une <strong>réimpression</strong> (nouvelle déduction du stock).</label></div></div><?php endif; ?>
      <div class="col-12"><button class="btn btn-success"><i class="bi bi-check2-circle"></i> Valider la production</button></div>
    </form>
    <?php if ($boot['productions']): ?>
      <hr><div class="fw-semibold mb-2">Productions enregistrées</div>
      <div class="table-responsive"><table class="table table-sm align-middle small">
        <thead><tr><th>Date</th><th>Action</th><th class="text-end">Ex.</th><th class="text-end">Longueur</th><th>Stock</th><th>Ordre</th><th class="text-end">Coût</th><th></th></tr></thead><tbody>
        <?php foreach ($boot['productions'] as $l): ?><tr class="<?= $l['action'] === 'cancelled' ? 'text-body-secondary' : '' ?>">
          <td class="text-nowrap"><?= e(format_date($l['created_at'], true)) ?><div class="text-body-secondary"><?= e($l['user_name'] ?? '') ?></div></td>
          <td><?= $l['action'] === 'produced' ? '<span class="badge text-bg-success">Production #' . (int) $l['id'] . '</span>' : '<span class="badge text-bg-secondary">Annulation</span> ' . e($l['notes'] ?? '') ?></td>
          <td class="text-end"><?= (int) $l['copies'] ?></td><td class="text-end"><?= e(number_fr((float) $l['length_cm'] / 100, 2)) ?> m</td>
          <td><?= $l['material_qty'] !== null ? e(number_fr((float) $l['material_qty'], 3)) : '—' ?></td><td><?= e($l['po_number'] ?? '—') ?></td><td class="text-end"><?= e(money((float) $l['cost'])) ?></td>
          <td><?php if ($l['action'] === 'produced'): ?><form method="post" action="<?= e(url('nesting/' . $p['id'] . '/productions/' . $l['id'] . '/cancel')) ?>" class="d-flex gap-1" data-confirm="Annuler cette production ? La matière est remise en stock."><?= csrf_field() ?>
            <input class="form-control form-control-sm" name="reason" placeholder="Motif" required minlength="3" style="width:8rem" aria-label="Motif"><button class="btn btn-sm btn-outline-danger">Annuler</button></form><?php endif; ?></td>
        </tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </div>
</div></div></div>
<?php endif; ?>
