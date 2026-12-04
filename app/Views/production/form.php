<?php /** Formulaire d'ordre de production. Variables : $o, $items, $customer, $users, $machines, $materials */
use App\Services\ProductionService;
$isEdit = $o !== null;
$v = static fn(string $k, $d = '') => old($k, $o[$k] ?? $d);
$oldItems = old('items', null);
$rows = is_array($oldItems) ? array_values($oldItems) : ($items ?: [['description' => '', 'quantity' => 1]]);
$deadline = $v('deadline', date('Y-m-d 18:00:00', strtotime('+' . (int) setting('default_deadline_days', 3) . ' days')));
$deadline = $deadline ? date('Y-m-d\TH:i', strtotime((string) $deadline)) : '';
$num = static fn($n, int $d = 2) => $n === null || $n === '' ? '' : rtrim(rtrim(number_format((float) str_replace(',', '.', (string) $n), $d, '.', ''), '0'), '.');
$back = url($isEdit ? 'production/' . $o['id'] : 'production');
$row = static function ($i, array $it) use ($materials, $machines, $num): string {
    ob_start(); ?>
    <tr data-row>
      <td style="min-width:240px">
        <div class="hoc-lookup mb-1" data-lookup="<?= e(url('products/lookup')) ?>"><input class="form-control form-control-sm" type="search" placeholder="Produit du catalogue (optionnel)" autocomplete="off" data-lookup-input value="<?= e($it['product_code'] ?? '') ?>" aria-label="Produit">
          <input type="hidden" name="items[<?= $i ?>][product_id]" data-lookup-value value="<?= e($it['product_id'] ?? '') ?>"></div>
        <textarea class="form-control form-control-sm" name="items[<?= $i ?>][description]" rows="2" placeholder="Description du travail *" data-desc aria-label="Description"><?= e($it['description'] ?? '') ?></textarea>
      </td>
      <td style="width:90px"><input class="form-control form-control-sm" name="items[<?= $i ?>][width]" inputmode="decimal" value="<?= e($num($it['width'] ?? '')) ?>" placeholder="L cm" aria-label="Largeur (cm)"></td>
      <td style="width:90px"><input class="form-control form-control-sm" name="items[<?= $i ?>][height]" inputmode="decimal" value="<?= e($num($it['height'] ?? '')) ?>" placeholder="H cm" aria-label="Hauteur (cm)"></td>
      <td style="width:80px"><input class="form-control form-control-sm" name="items[<?= $i ?>][quantity]" inputmode="decimal" value="<?= e($num($it['quantity'] ?? 1, 3)) ?>" aria-label="Quantité"></td>
      <td style="min-width:150px"><select class="form-select form-select-sm mb-1" name="items[<?= $i ?>][material_id]" aria-label="Matière"><option value="">— Matière —</option><?php foreach ($materials as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) ($it['material_id'] ?? 0) === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select>
        <select class="form-select form-select-sm" name="items[<?= $i ?>][machine_id]" aria-label="Machine"><option value="">— Machine —</option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) ($it['machine_id'] ?? 0) === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></td>
      <td style="min-width:150px"><input class="form-control form-control-sm mb-1" name="items[<?= $i ?>][finishing]" value="<?= e($it['finishing'] ?? '') ?>" placeholder="Finition (œillets, lamination…)" maxlength="255" aria-label="Finition">
        <input class="form-control form-control-sm" name="items[<?= $i ?>][notes]" value="<?= e($it['notes'] ?? '') ?>" placeholder="Note" maxlength="500" aria-label="Note"></td>
      <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove aria-label="Retirer la ligne"><i class="bi bi-x-lg"></i></button></td>
    </tr>
    <?php return (string) ob_get_clean();
}; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?></h1><p class="text-body-secondary mb-0">Dimensions en centimètres. Les matières et machines servent aux consommations automatiques.</p></div>
  <a href="<?= e($back) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<form method="post" action="<?= e(url($isEdit ? 'production/' . $o['id'] : 'production')) ?>" id="prodForm"><?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-xl-8"><div class="card"><div class="card-body row g-3">
      <div class="col-md-6"><label class="form-label">Client *</label><div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>">
        <input class="form-control" type="search" placeholder="Rechercher un client…" autocomplete="off" data-lookup-input required value="<?= $customer ? e($customer['code'] . ' — ' . ($customer['company_name'] ?: $customer['name'])) : '' ?>" aria-label="Client">
        <input type="hidden" name="customer_id" data-lookup-value value="<?= (int) ($customer['id'] ?? old('customer_id', 0)) ?: '' ?>"></div></div>
      <div class="col-md-6"><label class="form-label" for="title">Intitulé du travail *</label><input class="form-control" id="title" name="title" value="<?= e($v('title')) ?>" required maxlength="190" placeholder="Ex. Bâche façade 4×1 m + 200 flyers"></div>
      <div class="col-12"><label class="form-label" for="instructions">Instructions de fabrication</label><textarea class="form-control" id="instructions" name="instructions" rows="3" placeholder="Couleurs, sens, fond perdu, conditionnement…"><?= e($v('instructions')) ?></textarea></div>
      <div class="col-12"><label class="form-label" for="notes">Notes internes</label><textarea class="form-control" id="notes" name="notes" rows="2"><?= e($v('notes')) ?></textarea></div>
    </div></div></div>
    <div class="col-xl-4"><div class="card"><div class="card-body row g-3">
      <div class="col-12"><label class="form-label" for="deadline">Échéance</label><input type="datetime-local" class="form-control" id="deadline" name="deadline" value="<?= e($deadline) ?>"></div>
      <div class="col-6"><label class="form-label" for="priority">Priorité</label><select class="form-select" id="priority" name="priority"><?php foreach (ProductionService::PRIORITIES as $k => [$l]): ?><option value="<?= $k ?>" <?= $v('priority', 'normal') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-6"><label class="form-label" for="estimated_minutes">Temps estimé (min)</label><input type="number" min="0" class="form-control" id="estimated_minutes" name="estimated_minutes" value="<?= e($v('estimated_minutes')) ?>"></div>
      <div class="col-12"><label class="form-label" for="assigned_to">Assigné à</label><select class="form-select" id="assigned_to" name="assigned_to"><option value="">— Non assigné —</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $v('assigned_to') === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name'] . ' (' . $u['role_name'] . ')') ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label" for="machine_id">Machine principale</label><select class="form-select" id="machine_id" name="machine_id"><option value="">—</option><?php foreach ($machines as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $v('machine_id') === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?><?= $m['status'] !== 'operational' ? ' (indisponible)' : '' ?></option><?php endforeach; ?></select></div>
    </div></div></div>
    <div class="col-12"><div class="card"><div class="card-header fw-semibold d-flex justify-content-between align-items-center">Lignes à produire <button type="button" class="btn btn-sm btn-outline-dark" id="addRow"><i class="bi bi-plus-lg"></i> Ajouter une ligne</button></div>
      <div class="table-responsive"><table class="table align-top mb-0"><thead><tr><th>Travail</th><th>Largeur</th><th>Hauteur</th><th>Qté</th><th>Matière / machine</th><th>Finition / note</th><th></th></tr></thead>
        <tbody id="rows"><?php foreach ($rows as $i => $it) { echo $row($i, $it); } ?></tbody></table></div>
      <template id="rowTpl"><?= $row('__i__', ['quantity' => 1]) ?></template>
    </div></div>
  </div>
  <div class="d-flex justify-content-end gap-2 mt-4"><a href="<?= e($back) ?>" class="btn btn-outline-secondary">Annuler</a><button class="btn btn-dark"><i class="bi bi-check2"></i> Enregistrer</button></div>
</form>
