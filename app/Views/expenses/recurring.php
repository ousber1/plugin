<?php /** Dépenses récurrentes. Variables : $rows, $edit, $categories, $methods, $suppliers */
use App\Services\ExpenseService;
$x = $edit;
$v = static fn(string $k, $d = '') => old($k, $x[$k] ?? $d); ?>
<div class="hoc-page-head"><div><h1 class="h3 fw-bold mb-1"><i class="bi bi-arrow-repeat"></i> <?= e($title) ?></h1>
  <p class="text-body-secondary mb-0">Loyer, abonnements, salaires… Création automatique à l'échéance (hors espèces) ou rappel pour saisie manuelle.</p></div></div>
<?= App\Core\View::partial('finance_nav', ['active' => 'expenses/recurring']) ?>
<div class="row g-4">
  <div class="col-xl-8"><div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Dépense</th><th>Fréquence</th><th class="text-end">Montant</th><th>Prochaine échéance</th><th></th></tr></thead><tbody>
    <?php if (!$rows): ?><tr><td colspan="5"><div class="hoc-empty"><i class="bi bi-arrow-repeat"></i>Aucune dépense récurrente.</div></td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $late = $r['is_active'] && $r['next_date'] < date('Y-m-d'); ?>
      <tr class="<?= $r['is_active'] ? '' : 'opacity-50' ?>">
        <td><span class="fw-semibold"><?= e($r['description']) ?></span><div class="small"><span class="badge" style="background:<?= e($r['color']) ?>"><?= e($r['category']) ?></span>
          <span class="text-body-secondary"><?= e(implode(' · ', array_filter([$r['supplier'], $r['method'], $r['auto_create'] ? 'Automatique' : 'Rappel', $r['last_date'] ? 'Dernière : ' . format_date($r['last_date']) : null]))) ?></span></div></td>
        <td class="small"><?= e(ExpenseService::FREQUENCIES[$r['frequency']]) ?><?= $r['end_date'] ? '<div class="text-body-secondary">jusqu\'au ' . e(format_date($r['end_date'])) . '</div>' : '' ?></td>
        <td class="text-end fw-semibold"><?= e(money($r['amount'])) ?></td>
        <td><?php if ($r['is_active']): ?><span class="<?= $late ? 'text-danger fw-semibold' : '' ?>"><?= e(format_date($r['next_date'])) ?></span><?= $late ? ' <span class="badge text-bg-danger">Échue</span>' : '' ?><?php else: ?><span class="badge text-bg-secondary">Arrêtée</span><?php endif; ?></td>
        <td class="text-end text-nowrap">
          <?php if ($r['is_active'] && can('expenses.create')): ?>
            <?php if ($r['affects_cash'] || $r['next_date'] > date('Y-m-d')): ?><a class="btn btn-sm btn-dark" href="<?= e(url('expenses/create', ['recurring' => $r['id']])) ?>" title="Saisir l'occurrence"><i class="bi bi-plus-lg"></i> Saisir</a>
            <?php else: ?><form method="post" action="<?= e(url('expenses/recurring/' . $r['id'] . '/generate')) ?>" class="d-inline" data-confirm="Enregistrer <?= e(money($r['amount'])) ?> pour l'échéance du <?= e(format_date($r['next_date'])) ?> ?"><?= csrf_field() ?><button class="btn btn-sm btn-dark"><i class="bi bi-lightning"></i> Enregistrer</button></form><?php endif; ?>
          <?php endif; ?>
          <?php if (can('expenses.edit')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('expenses/recurring', ['edit' => $r['id']])) ?>" title="Modifier"><i class="bi bi-pencil"></i></a>
            <?php if ($r['is_active']): ?><form method="post" action="<?= e(url('expenses/recurring/' . $r['id'] . '/delete')) ?>" class="d-inline" data-confirm="Arrêter cette dépense récurrente ?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="Arrêter"><i class="bi bi-stop-circle"></i></button></form><?php endif; ?><?php endif; ?>
        </td></tr>
    <?php endforeach; ?></tbody></table></div></div></div>
  <?php if (can('expenses.edit')): ?>
  <div class="col-xl-4"><form class="card" method="post" action="<?= e(url('expenses/recurring')) ?>" id="recurring-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($x['id'] ?? 0) ?>">
    <div class="card-header fw-semibold"><?= $x ? 'Modifier la dépense récurrente' : 'Nouvelle dépense récurrente' ?></div><div class="card-body row g-3">
      <div class="col-12"><label class="form-label" for="r-desc">Description *</label><input class="form-control" id="r-desc" name="description" value="<?= e($v('description')) ?>" required maxlength="255" placeholder="Ex. Loyer atelier"></div>
      <div class="col-12"><label class="form-label" for="r-cat">Catégorie *</label><select class="form-select" id="r-cat" name="category_id" required><option value="">Choisir…</option><?php foreach ($categories as $c): if (!$c['is_active']) continue; ?><option value="<?= (int) $c['id'] ?>" <?= (int) $v('category_id') === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-6"><label class="form-label" for="r-amount">Montant TTC *</label><input class="form-control" id="r-amount" name="amount" inputmode="decimal" value="<?= e($v('amount') !== '' ? number_fr($v('amount'), 2) : '') ?>" required></div>
      <div class="col-6"><label class="form-label" for="r-freq">Fréquence</label><select class="form-select" id="r-freq" name="frequency"><?php foreach (ExpenseService::FREQUENCIES as $k => $l): ?><option value="<?= $k ?>" <?= $v('frequency', 'monthly') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-6"><label class="form-label" for="r-next">Prochaine échéance *</label><input type="date" class="form-control" id="r-next" name="next_date" value="<?= e($v('next_date', date('Y-m-d'))) ?>" required></div>
      <div class="col-6"><label class="form-label" for="r-end">Fin (optionnel)</label><input type="date" class="form-control" id="r-end" name="end_date" value="<?= e($v('end_date')) ?>"></div>
      <div class="col-12"><label class="form-label" for="r-method">Mode de paiement</label><select class="form-select" id="r-method" name="payment_method_id"><option value="">—</option><?php foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>" data-cash="<?= (int) $m['affects_cash'] ?>" <?= (int) $v('payment_method_id') === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label" for="r-sup">Fournisseur</label><select class="form-select" id="r-sup" name="supplier_id"><option value="">—</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $v('supplier_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="r-auto" name="auto_create" value="1" <?= (int) $v('auto_create') ? 'checked' : '' ?>><label class="form-check-label" for="r-auto">Créer automatiquement à l'échéance</label></div>
        <div class="form-text">Non disponible pour les espèces (la sortie de caisse doit être faite caisse ouverte) : un rappel est envoyé à la place.</div></div>
      <?php if ($x): ?><div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="r-active" name="is_active" value="1" <?= (int) $v('is_active', 1) ? 'checked' : '' ?>><label class="form-check-label" for="r-active">Active</label></div></div><?php else: ?><input type="hidden" name="is_active" value="1"><?php endif; ?>
      <div class="col-12 d-flex gap-2"><button class="btn btn-dark flex-grow-1"><i class="bi bi-check-lg"></i> Enregistrer</button><?php if ($x): ?><a class="btn btn-outline-secondary" href="<?= e(url('expenses/recurring')) ?>">Annuler</a><?php endif; ?></div>
    </div></form></div>
  <?php endif; ?>
</div>
