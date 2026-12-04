<?php
/**
 * Formulaire d'un calculateur (calcul en direct côté serveur).
 * Variables : $slug, $fields, $params, $machines, $materials, $inputs, $copy, $customer
 */
use App\Services\CostCalculator;
$val = static fn(string $k, $d = '') => $inputs[$k] ?? $d;
$num = static fn($v) => $v === '' || $v === null ? '' : rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
$general = static fn(string $k) => (float) ($params['general.' . $k]['value'] ?? 0);
?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi <?= e(CostCalculator::CALCULATORS[$slug][1]) ?>"></i> Calculateur <?= e(CostCalculator::CALCULATORS[$slug][0]) ?></h1>
    <p class="text-body-secondary mb-0"><?= e(CostCalculator::CALCULATORS[$slug][2]) ?></p></div>
  <div class="d-flex flex-wrap gap-2">
    <div class="dropdown"><button class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-calculator"></i> Autre calculateur</button>
      <ul class="dropdown-menu dropdown-menu-end"><?php foreach (CostCalculator::CALCULATORS as $s => [$l, $i]): ?><li><a class="dropdown-item<?= $s === $slug ? ' active' : '' ?>" href="<?= e(url('calculator/' . $s)) ?>"><i class="bi <?= e($i) ?>"></i> <?= e($l) ?></a></li><?php endforeach; ?></ul></div>
    <?php if (can('calculator.settings')): ?><a class="btn btn-outline-secondary" href="<?= e(url('calculator/settings')) ?>#<?= e($slug) ?>"><i class="bi bi-sliders"></i> Paramètres</a><?php endif; ?>
  </div>
</div>

<form id="calcForm" data-compute="<?= e(url('calculator/' . $slug . '/compute')) ?>" data-save="<?= e(url('calculator/' . $slug . '/save')) ?>" autocomplete="off" novalidate>
<div class="row g-3">
  <div class="col-xl-7">
    <div class="card mb-3"><div class="card-header fw-semibold">Travail</div><div class="card-body"><div class="row g-3">
      <?php foreach ($fields as [$key, $label, $type, $opt]): if ($type === 'check') { continue; } $col = $opt['col'] ?? 6; ?>
        <div class="col-sm-<?= (int) $col ?>">
          <label class="form-label" for="f_<?= e($key) ?>"><?= e($label) ?><?= !empty($opt['required']) ? ' *' : '' ?></label>
          <?php if ($type === 'select'): ?>
            <select class="form-select" id="f_<?= e($key) ?>" name="<?= e($key) ?>"><?php foreach ($opt['options'] as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) $val($key) === (string) $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
          <?php else:
            $ph = isset($opt['param']) ? $num($params[$opt['param']]['value'] ?? '') : ''; ?>
            <input class="form-control" type="text" inputmode="decimal" id="f_<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($num($val($key, $opt['default'] ?? ''))) ?>"<?= $ph !== '' && $ph !== '0' ? ' placeholder="' . e($ph) . ' (paramètre)"' : '' ?>>
          <?php endif; ?>
          <?php if (!empty($opt['help'])): ?><div class="form-text"><?= e($opt['help']) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <div class="col-12 d-flex flex-wrap gap-3">
        <?php foreach ($fields as [$key, $label, $type, $opt]): if ($type !== 'check') { continue; } $on = $inputs ? !empty($inputs[$key]) : !empty($opt['default']); ?>
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="f_<?= e($key) ?>" name="<?= e($key) ?>" value="1" <?= $on ? 'checked' : '' ?>><label class="form-check-label" for="f_<?= e($key) ?>"><?= e($label) ?></label></div>
        <?php endforeach; ?>
      </div>
      <?php if ($materials): ?>
        <div class="col-sm-6"><label class="form-label" for="f_material_id">Matière en stock</label>
          <select class="form-select" id="f_material_id" name="material_id"><option value="">— Paramètre par défaut —</option>
            <?php foreach ($materials as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $val('material_id') === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?> (<?= e($m['unit_cost'] > 0 ? money($m['unit_cost']) . '/' . $m['symbol'] : 'coût inconnu') ?>)</option><?php endforeach; ?>
          </select></div>
      <?php endif; ?>
      <?php if ($machines): ?>
        <div class="col-sm-6"><label class="form-label" for="f_machine_id">Machine</label>
          <select class="form-select" id="f_machine_id" name="machine_id"><option value="">— Aucune —</option>
            <?php foreach ($machines as $i => $m): $h = CostCalculator::machineHourly($m, $general('electricity_kwh_price')); ?>
              <option value="<?= (int) $m['id'] ?>" <?= ($inputs ? (int) $val('machine_id') === (int) $m['id'] : $i === 0) ? 'selected' : '' ?>><?= e($m['name']) ?> (<?= e(money($h['total'])) ?>/h)<?= $m['status'] !== 'operational' ? ' — ' . e($m['status'] === 'down' ? 'en panne' : 'en maintenance') : '' ?></option>
            <?php endforeach; ?>
          </select></div>
      <?php endif; ?>
    </div></div></div>

    <div class="card mb-3"><div class="card-header fw-semibold">Main d'œuvre, design et frais</div><div class="card-body"><div class="row g-3">
      <div class="col-sm-4"><label class="form-label" for="f_waste">Gâche (%)</label><input class="form-control" inputmode="decimal" id="f_waste" name="waste_percent" value="<?= e($num($val('waste_percent'))) ?>" placeholder="paramètre"></div>
      <div class="col-sm-4"><label class="form-label" for="f_labor">Main d'œuvre (min)</label><input class="form-control" inputmode="decimal" id="f_labor" name="labor_minutes" value="<?= e($num($val('labor_minutes'))) ?>"></div>
      <div class="col-sm-4"><label class="form-label" for="f_design_h">Design (heures)</label><input class="form-control" inputmode="decimal" id="f_design_h" name="design_hours" value="<?= e($num($val('design_hours'))) ?>"></div>
      <div class="col-sm-4"><label class="form-label" for="f_design_fee">ou forfait design (DH)</label><input class="form-control" inputmode="decimal" id="f_design_fee" name="design_fee" value="<?= e($num($val('design_fee'))) ?>"></div>
      <div class="col-sm-4"><label class="form-label" for="f_inst">Installation (heures)</label><input class="form-control" inputmode="decimal" id="f_inst" name="installation_hours" value="<?= e($num($val('installation_hours'))) ?>"></div>
      <div class="col-sm-4"><label class="form-label" for="f_km">Transport (km)</label><input class="form-control" inputmode="decimal" id="f_km" name="transport_km" value="<?= e($num($val('transport_km'))) ?>"></div>
      <div class="col-sm-8"><label class="form-label" for="f_extra_label">Frais supplémentaires</label><input class="form-control" id="f_extra_label" name="extra_label" maxlength="80" value="<?= e($val('extra_label')) ?>" placeholder="Ex. sous-traitance, cadre, emballage"></div>
      <div class="col-sm-4"><label class="form-label" for="f_extra">Montant (DH)</label><input class="form-control" inputmode="decimal" id="f_extra" name="extra_cost" value="<?= e($num($val('extra_cost'))) ?>"></div>
    </div></div></div>
  </div>

  <div class="col-xl-5">
    <div class="card mb-3 hoc-calc-result" id="calcResult">
      <div class="card-header fw-semibold d-flex justify-content-between align-items-center"><span>Résultat</span><span class="small text-body-secondary" id="calcSummary"></span></div>
      <div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-6"><label class="form-label small mb-1" for="f_margin">Marge sur prix (%)</label><input class="form-control" inputmode="decimal" id="f_margin" name="margin_percent" value="<?= e($num($val('margin_percent', $general('default_margin_percent') ?: ''))) ?>"></div>
          <div class="col-6 d-flex align-items-end"><div class="w-100 small text-body-secondary" id="calcTime">Temps : —</div></div>
        </div>
        <div class="alert alert-danger small d-none" id="calcError"></div>
        <div id="calcLines" class="hoc-calc-lines"><div class="text-body-secondary small">Renseignez les dimensions pour lancer le calcul.</div></div>
        <div class="hoc-calc-totals mt-3">
          <div><span>Coût de revient</span><strong id="tCost">—</strong></div>
          <div><span>Coût unitaire</span><span id="tUnit">—</span></div>
          <div><span>Marge</span><span id="tProfit">—</span></div>
          <div class="hoc-calc-price"><span>Prix de vente HT</span><strong id="tPrice">—</strong></div>
          <div><span>Prix unitaire HT</span><span id="tUnitPrice">—</span></div>
          <div><span>Prix TTC</span><span id="tTtc">—</span></div>
        </div>
        <div id="calcWarnings" class="mt-3"></div>
      </div>
    </div>
    <div class="card"><div class="card-header fw-semibold">Enregistrer</div><div class="card-body"><div class="row g-2">
      <div class="col-12"><label class="form-label" for="f_title">Titre *</label><input class="form-control" id="f_title" name="title" maxlength="190" value="<?= e($copy['title'] ?? '') ?>" placeholder="Ex. Bâche façade 300 × 100 cm"></div>
      <div class="col-12"><label class="form-label">Client</label>
        <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>" id="calcCustomer">
          <input class="form-control" data-lookup-input placeholder="Rechercher un client (facultatif)…" value="<?= e(\App\Controllers\CalculatorController::customerLabel($customer)) ?>">
          <input type="hidden" name="customer_id" data-lookup-value value="<?= e((string) ($customer['id'] ?? '')) ?>">
        </div></div>
      <div class="col-12 d-flex flex-wrap gap-2 mt-2">
        <button type="button" class="btn btn-dark" id="calcSave"><i class="bi bi-save"></i> Enregistrer l'estimation</button>
        <?php if (can('quotations.create')): ?><button type="button" class="btn btn-accent" id="calcQuote"><i class="bi bi-file-earmark-text"></i> Enregistrer et créer le devis</button><?php endif; ?>
      </div>
      <div class="col-12 small" id="calcSaved"></div>
    </div></div></div>
  </div>
</div>
</form>
