<?php /** Formulaire machine. Variables : $m, $suppliers */
use App\Services\MachineService;
$isEdit = $m !== null;
$v = static fn(string $k, $d = '') => old($k, $m[$k] ?? $d);
$num = static fn($n, int $dec = 2) => $n === null || $n === '' ? '' : number_fr($n, $dec);
$back = url($isEdit ? 'machines/' . $m['id'] : 'machines'); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?></h1><p class="text-body-secondary mb-0">Les coûts saisis alimentent les calculateurs et le coût réel des ordres de production.</p></div>
  <a href="<?= e($back) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<form method="post" action="<?= e(url($isEdit ? 'machines/' . $m['id'] : 'machines')) ?>"><?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-xl-7">
      <div class="card mb-4"><div class="card-header fw-semibold">Identification</div><div class="card-body row g-3">
        <div class="col-md-8"><label class="form-label" for="name">Nom *</label><input class="form-control" id="name" name="name" value="<?= e($v('name')) ?>" required maxlength="150" autofocus></div>
        <div class="col-md-4"><label class="form-label" for="code">Code</label><input class="form-control text-uppercase" id="code" name="code" value="<?= e($v('code')) ?>" maxlength="30" placeholder="Automatique"></div>
        <div class="col-md-6"><label class="form-label" for="type">Type</label><select class="form-select" id="type" name="type"><?php foreach (MachineService::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $v('type', 'other') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label" for="status">Statut</label><select class="form-select" id="status" name="status"><?php foreach (MachineService::STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= $v('status', 'operational') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label" for="brand">Marque</label><input class="form-control" id="brand" name="brand" value="<?= e($v('brand')) ?>" maxlength="100"></div>
        <div class="col-md-4"><label class="form-label" for="model">Modèle</label><input class="form-control" id="model" name="model" value="<?= e($v('model')) ?>" maxlength="100"></div>
        <div class="col-md-4"><label class="form-label" for="serial_number">N° de série</label><input class="form-control" id="serial_number" name="serial_number" value="<?= e($v('serial_number')) ?>" maxlength="100"></div>
        <div class="col-12"><label class="form-label" for="notes">Notes</label><textarea class="form-control" id="notes" name="notes" rows="2"><?= e($v('notes')) ?></textarea></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= (int) $v('is_active', 1) ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Machine active (proposée dans la production et les calculateurs)</label></div></div>
      </div></div>
      <div class="card"><div class="card-header fw-semibold">Achat et amortissement estimé</div><div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label" for="purchase_date">Date d'achat</label><input type="date" class="form-control" id="purchase_date" name="purchase_date" value="<?= e($v('purchase_date')) ?>"></div>
        <div class="col-md-4"><label class="form-label" for="purchase_cost">Prix d'achat HT</label><input class="form-control" id="purchase_cost" name="purchase_cost" inputmode="decimal" value="<?= e($num($v('purchase_cost', 0))) ?>"></div>
        <div class="col-md-4"><label class="form-label" for="salvage_value">Valeur résiduelle</label><input class="form-control" id="salvage_value" name="salvage_value" inputmode="decimal" value="<?= e($num($v('salvage_value', 0))) ?>"></div>
        <div class="col-md-4"><label class="form-label" for="useful_life_years">Durée d'utilisation (ans)</label><input class="form-control" id="useful_life_years" name="useful_life_years" inputmode="decimal" value="<?= e($num($v('useful_life_years', 0))) ?>"></div>
        <div class="col-md-8"><label class="form-label" for="supplier_id">Fournisseur</label><select class="form-select" id="supplier_id" name="supplier_id"><option value="">—</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $v('supplier_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12 form-text mt-0">Amortissement linéaire estimé : (prix d'achat − valeur résiduelle) ÷ durée. Indicatif, ne remplace pas la comptabilité.</div>
      </div></div>
    </div>
    <div class="col-xl-5">
      <div class="card mb-4"><div class="card-header fw-semibold">Coût horaire</div><div class="card-body row g-3">
        <div class="col-6"><label class="form-label" for="hourly_cost">Coût machine / h</label><input class="form-control" id="hourly_cost" name="hourly_cost" inputmode="decimal" value="<?= e($num($v('hourly_cost', 0), 2)) ?>"><div class="form-text">Amortissement, opérateur… hors électricité</div></div>
        <div class="col-6"><label class="form-label" for="maintenance_cost_per_hour">Maintenance / h</label><input class="form-control" id="maintenance_cost_per_hour" name="maintenance_cost_per_hour" inputmode="decimal" value="<?= e($num($v('maintenance_cost_per_hour', 0), 2)) ?>"></div>
        <div class="col-6"><label class="form-label" for="power_kw">Puissance moyenne (kW)</label><input class="form-control" id="power_kw" name="power_kw" inputmode="decimal" value="<?= e($num($v('power_kw', 0), 3)) ?>"></div>
        <div class="col-6"><label class="form-label" for="electricity_cost_per_hour">Électricité / h</label><input class="form-control" id="electricity_cost_per_hour" name="electricity_cost_per_hour" inputmode="decimal" value="<?= e($num($v('electricity_cost_per_hour', 0), 2)) ?>"><div class="form-text">Laissez 0 : calculé avec kW × prix du kWh</div></div>
      </div></div>
      <div class="card"><div class="card-header fw-semibold">Maintenance planifiée</div><div class="card-body row g-3">
        <div class="col-6"><label class="form-label" for="maintenance_frequency_days">Fréquence (jours)</label><input type="number" min="0" max="3650" class="form-control" id="maintenance_frequency_days" name="maintenance_frequency_days" value="<?= e($v('maintenance_frequency_days')) ?>"></div>
        <div class="col-6"><label class="form-label" for="last_maintenance_at">Dernière maintenance</label><input type="date" class="form-control" id="last_maintenance_at" name="last_maintenance_at" value="<?= e($v('last_maintenance_at')) ?>"></div>
        <div class="col-6"><label class="form-label" for="next_maintenance_at">Prochaine maintenance</label><input type="date" class="form-control" id="next_maintenance_at" name="next_maintenance_at" value="<?= e($v('next_maintenance_at')) ?>"><div class="form-text">Vide : dernière + fréquence</div></div>
        <div class="col-12"><label class="form-label" for="maintenance_notes">Consignes de maintenance</label><textarea class="form-control" id="maintenance_notes" name="maintenance_notes" rows="3" placeholder="Ex. nettoyage des têtes chaque semaine, changement des wipers…"><?= e($v('maintenance_notes')) ?></textarea></div>
      </div></div>
    </div>
  </div>
  <div class="d-flex justify-content-end gap-2 mt-4"><a href="<?= e($back) ?>" class="btn btn-outline-secondary">Annuler</a><button class="btn btn-dark"><i class="bi bi-check2"></i> Enregistrer</button></div>
</form>
