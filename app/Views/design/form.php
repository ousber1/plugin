<?php /** Formulaire commande de design. Variables : $d, $customer, $po, $designers, $services */
use App\Controllers\DesignController as DC;
$isEdit = $d !== null;
$v = static fn(string $k, $def = '') => old($k, $d[$k] ?? $def);
$deadline = $v('deadline', $po['deadline'] ?? date('Y-m-d 18:00:00', strtotime('+2 days')));
$deadline = $deadline ? date('Y-m-d\TH:i', strtotime((string) $deadline)) : '';
$back = url($isEdit ? 'design/' . $d['id'] : ($po ? 'production/' . $po['id'] : 'design')); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><?= e($title) ?></h1><?php if ($po): ?><p class="text-body-secondary mb-0">Liée à l'ordre de production <strong><?= e($po['number']) ?></strong> — <?= e($po['title']) ?></p><?php endif; ?></div>
  <a href="<?= e($back) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Retour</a>
</div>
<form method="post" action="<?= e(url($isEdit ? 'design/' . $d['id'] : 'design')) ?>"><?= csrf_field() ?>
  <input type="hidden" name="production_order_id" value="<?= (int) ($po['id'] ?? 0) ?: '' ?>">
  <div class="row g-4">
    <div class="col-xl-8"><div class="card"><div class="card-body row g-3">
      <div class="col-md-6"><label class="form-label">Client *</label><div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>">
        <input class="form-control" type="search" placeholder="Rechercher un client…" autocomplete="off" data-lookup-input required value="<?= $customer ? e($customer['code'] . ' — ' . ($customer['company_name'] ?: $customer['name'])) : '' ?>" aria-label="Client">
        <input type="hidden" name="customer_id" data-lookup-value value="<?= (int) ($customer['id'] ?? old('customer_id', 0)) ?: '' ?>"></div></div>
      <div class="col-md-6"><label class="form-label" for="title">Intitulé *</label><input class="form-control" id="title" name="title" value="<?= e($v('title', $po['title'] ?? '')) ?>" required maxlength="190"></div>
      <div class="col-md-6"><label class="form-label" for="design_type">Type de design</label><select class="form-select" id="design_type" name="design_type"><?php foreach (DC::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $v('design_type', 'other') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label" for="product_id">Prestation facturée</label><select class="form-select" id="product_id" name="product_id"><option value="">—</option><?php foreach ($services as $s): ?><option value="<?= (int) $s['id'] ?>" data-price="<?= e($s['selling_price']) ?>" <?= (int) $v('product_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name'] . ' — ' . money($s['selling_price'])) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label" for="brief">Brief du client</label><textarea class="form-control" id="brief" name="brief" rows="6" placeholder="Objectif, textes, couleurs, références, formats attendus…"><?= e($v('brief')) ?></textarea></div>
    </div></div></div>
    <div class="col-xl-4"><div class="card"><div class="card-body row g-3">
      <div class="col-12"><label class="form-label" for="designer_id">Designer</label><select class="form-select" id="designer_id" name="designer_id"><option value="">— Non assigné —</option><?php foreach ($designers as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $v('designer_id') === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name'] . ' (' . $u['role_name'] . ')') ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label" for="deadline">Échéance</label><input type="datetime-local" class="form-control" id="deadline" name="deadline" value="<?= e($deadline) ?>"></div>
      <div class="col-6"><label class="form-label" for="max_revisions">Révisions incluses</label><input type="number" min="0" max="50" class="form-control" id="max_revisions" name="max_revisions" value="<?= e($v('max_revisions', 3)) ?>"></div>
      <div class="col-6"><label class="form-label" for="fee">Tarif HT</label><input class="form-control" id="fee" name="fee" inputmode="decimal" value="<?= e(number_fr($v('fee', 0), 2)) ?>"></div>
    </div></div></div>
  </div>
  <div class="d-flex justify-content-end gap-2 mt-4"><a href="<?= e($back) ?>" class="btn btn-outline-secondary">Annuler</a><button class="btn btn-dark"><i class="bi bi-check2"></i> Enregistrer</button></div>
</form>
