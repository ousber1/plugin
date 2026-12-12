<?php /** Supports d'imbrication et tarifs. Variables : $rows, $stock */
use App\Services\NestingService;
$form = static function (?array $m) use ($stock): string {
    $v = static fn(string $k, $d = '') => e((string) ($m[$k] ?? $d));
    ob_start(); ?>
  <form method="post" action="<?= e(url($m ? 'nesting/materials/' . $m['id'] : 'nesting/materials')) ?>" class="row g-2 align-items-end"><?= csrf_field() ?>
    <div class="col-md-2"><label class="form-label small">Type</label><select class="form-select form-select-sm" name="type">
      <?php foreach (NestingService::TYPES as $k => [$l]): ?><option value="<?= e($k) ?>" <?= ($m['type'] ?? 'dtf') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small">Nom</label><input class="form-control form-control-sm" name="name" required maxlength="120" value="<?= $v('name') ?>"></div>
    <div class="col-6 col-md-1"><label class="form-label small">Largeur (cm)</label><input class="form-control form-control-sm" type="number" step="0.1" min="5" max="500" name="roll_width_cm" required value="<?= $v('roll_width_cm', '100') ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label small">Matière de stock déduite</label><select class="form-select form-select-sm" name="material_id"><option value="">— Aucune —</option>
      <?php foreach ($stock as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) ($m['material_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= e($s['unit']) ?>)</option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-1"><label class="form-label small">Support /m</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="cost_per_m" value="<?= $v('cost_per_m', '0') ?>"></div>
    <div class="col-6 col-md-1"><label class="form-label small">Encre /m²</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="ink_cost_per_m2" value="<?= $v('ink_cost_per_m2', '0') ?>"></div>
    <div class="col-6 col-md-1"><label class="form-label small">Impression /m</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="print_cost_per_m" value="<?= $v('print_cost_per_m', '0') ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small">Prix de vente /m</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="sale_price_per_m" value="<?= $v('sale_price_per_m', '0') ?>"></div>
    <div class="col-6 col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="d<?= (int) ($m['id'] ?? 0) ?>" <?= !empty($m['is_default']) ? 'checked' : '' ?>><label class="form-check-label small" for="d<?= (int) ($m['id'] ?? 0) ?>">Par défaut</label></div>
      <input type="hidden" name="is_active" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="a<?= (int) ($m['id'] ?? 0) ?>" <?= !$m || !empty($m['is_active']) ? 'checked' : '' ?>><label class="form-check-label small" for="a<?= (int) ($m['id'] ?? 0) ?>">Actif</label></div></div>
    <div class="col-6 col-md-2"><button class="btn btn-sm <?= $m ? 'btn-outline-dark' : 'btn-dark' ?> w-100"><?= $m ? 'Enregistrer' : '<i class="bi bi-plus-lg"></i> Ajouter' ?></button></div>
  </form>
<?php return (string) ob_get_clean(); }; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-sliders"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Rouleaux utilisés par l'auto nesting et leurs tarifs par défaut (repris à la création d'un projet, modifiables dans chaque projet).
      Liez une matière de stock en <strong>mètres, m² ou rouleaux</strong> pour que la validation de production déduise la consommation réelle.</p></div>
</div>
<div class="card mb-3"><div class="card-header fw-semibold">Nouveau support</div><div class="card-body"><?= $form(null) ?></div></div>
<div class="card"><div class="card-header fw-semibold">Supports enregistrés</div>
  <div class="list-group list-group-flush">
    <?php foreach ($rows as $m): ?>
      <div class="list-group-item py-3 <?= (int) $m['is_active'] ? '' : 'opacity-75' ?>">
        <div class="small mb-2"><span class="badge text-bg-<?= $m['type'] === 'dtf' ? 'dark' : 'danger' ?>"><?= e(NestingService::TYPES[$m['type']][0]) ?></span>
          <?= (int) $m['is_default'] ? '<span class="badge text-bg-success">Par défaut</span>' : '' ?><?= (int) $m['is_active'] ? '' : '<span class="badge text-bg-secondary">Inactif</span>' ?>
          <?= $m['stock_name'] ? '<span class="text-body-secondary ms-1"><i class="bi bi-box-seam"></i> Stock : ' . e($m['stock_name']) . ' (' . e($m['stock_unit']) . ')</span>' : '<span class="text-warning ms-1"><i class="bi bi-exclamation-triangle"></i> Pas de matière de stock liée</span>' ?></div>
        <?= $form($m) ?>
      </div>
    <?php endforeach; ?>
  </div></div>
