<?php /** Catégories de dépenses. Variables : $rows */ ?>
<div class="hoc-page-head"><div><h1 class="h3 fw-bold mb-1"><i class="bi bi-tags"></i> <?= e($title) ?></h1>
  <p class="text-body-secondary mb-0">Une catégorie désactivée n'est plus proposée à la saisie ; l'historique est conservé.</p></div></div>
<?= App\Core\View::partial('finance_nav', ['active' => 'expenses/categories']) ?>
<div class="row g-4">
  <div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Catégorie</th><th class="text-end">Dépenses</th><th class="text-end">Total <?= date('Y') ?></th><th>Modifier</th></tr></thead><tbody>
    <?php foreach ($rows as $c): ?>
      <tr class="<?= $c['is_active'] ? '' : 'opacity-50' ?>">
        <td><span class="badge" style="background:<?= e($c['color']) ?>"><?= e($c['name']) ?></span><?= $c['is_active'] ? '' : ' <span class="small text-body-secondary">(inactive)</span>' ?></td>
        <td class="text-end"><?= (int) $c['n'] ?></td><td class="text-end"><?= e(money($c['year_total'])) ?></td>
        <td><form method="post" action="<?= e(url('expenses/categories')) ?>" class="d-flex gap-1 align-items-center"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <input class="form-control form-control-sm" name="name" value="<?= e($c['name']) ?>" maxlength="100" required aria-label="Nom" style="min-width:8rem">
          <input type="color" class="form-control form-control-color form-control-sm" name="color" value="<?= e($c['color']) ?>" aria-label="Couleur">
          <div class="form-check form-switch mb-0" title="Active"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $c['is_active'] ? 'checked' : '' ?> aria-label="Active"></div>
          <button class="btn btn-sm btn-outline-dark" title="Enregistrer"><i class="bi bi-check-lg"></i></button></form></td>
      </tr>
    <?php endforeach; ?></tbody></table></div></div></div>
  <div class="col-lg-4"><form class="card" method="post" action="<?= e(url('expenses/categories')) ?>"><?= csrf_field() ?>
    <div class="card-header fw-semibold">Nouvelle catégorie</div><div class="card-body">
      <label class="form-label" for="cat-name">Nom</label><input class="form-control mb-3" id="cat-name" name="name" maxlength="100" required placeholder="Ex. Sous-traitance">
      <label class="form-label" for="cat-color">Couleur</label><input type="color" class="form-control form-control-color mb-3" id="cat-color" name="color" value="#0d6efd">
      <button class="btn btn-dark w-100"><i class="bi bi-plus-lg"></i> Ajouter</button></div></form></div>
</div>
