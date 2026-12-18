<?php
/** Bibliothèque : modèles prédéfinis (9 types de bons), modèles de l'entreprise, import / export. @var array $presets @var array $templates @var bool $archived */
use App\Core\Lang;
use App\Core\View;

$actions = '<button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#importModal"><i class="bi bi-upload"></i> ' . e(t('bd.import')) . '</button>';
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-collection', 'title' => t('bd.library'), 'sub' => t('bd.library_sub'), 'back' => 'bon-designer/templates', 'actions' => $actions, 'active' => 'designer']); ?>

<h2 class="h6 text-uppercase text-body-secondary fw-bold mb-2"><?= e(t('bd.new_from_preset')) ?></h2>
<div class="bd-presets mb-4">
  <?php foreach ($presets as $pr): ?>
    <form method="post" action="<?= e(url('bon-designer/templates')) ?>" class="bd-preset"><?= csrf_field() ?>
      <input type="hidden" name="preset" value="<?= e($pr['code']) ?>">
      <div class="bd-preset-thumb" aria-hidden="true"><span class="p1"><b><?= e($pr['prefix']) ?></b></span><span class="p2"><b><?= e($pr['prefix']) ?></b></span></div>
      <div class="bd-preset-body"><div class="fw-semibold"><?= e($pr['name']) ?></div><div class="small text-body-secondary" dir="rtl"><?= e($pr['name_ar']) ?></div></div>
      <button class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> <?= e(t('bd.create')) ?></button>
    </form>
  <?php endforeach; ?>
</div>

<div class="d-flex justify-content-between align-items-center mb-2">
  <h2 class="h6 text-uppercase text-body-secondary fw-bold mb-0"><?= e($archived ? t('bd.archived_templates') : t('bd.my_templates')) ?></h2>
  <a class="btn btn-sm btn-link" href="<?= e(url('bon-designer/templates', $archived ? [] : ['archived' => 1])) ?>"><?= e($archived ? t('bd.show_active') : t('bd.show_archived')) ?></a>
</div>
<div class="row g-3">
  <?php foreach ($templates as $tp): ?>
    <div class="col-sm-6 col-xl-4"><div class="card h-100 bd-tpl-card">
      <div class="card-body">
        <div class="d-flex justify-content-between gap-2"><a class="fw-bold stretched-link-not text-decoration-none" href="<?= e(url('bon-designer/templates/' . $tp['id'])) ?>"><?= e($tp['name']) ?></a><span class="badge text-bg-light border">v<?= (int) $tp['version'] ?></span></div>
        <div class="small text-body-secondary mt-1"><?= e(t('bd.type.' . $tp['doc_type'])) ?> · A5 · 2 pages · <?= (int) $tp['elements'] ?> <?= e(t('bd.elements')) ?></div>
        <div class="small text-body-secondary"><?= (int) $tp['documents'] ?> <?= e(t('bd.forms_generated')) ?> · <?= e(date('d/m/Y H:i', strtotime((string) ($tp['updated_at'] ?? $tp['created_at'])))) ?></div>
      </div>
      <div class="card-footer d-flex flex-wrap gap-1">
        <a class="btn btn-sm btn-primary" href="<?= e(url('bon-designer/templates/' . $tp['id'])) ?>"><i class="bi bi-vector-pen"></i> <?= e(t('bd.edit')) ?></a>
        <form method="post" action="<?= e(url('bon-designer/templates/' . $tp['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('bd.duplicate_tpl')) ?>"><i class="bi bi-copy"></i></button></form>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('bon-designer/templates/' . $tp['id'] . '/export')) ?>" title="<?= e(t('bd.export_json')) ?>"><i class="bi bi-download"></i></a>
        <?php if ($archived): ?>
          <form method="post" action="<?= e(url('bon-designer/templates/' . $tp['id'] . '/restore')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-success" title="<?= e(t('bd.restore')) ?>"><i class="bi bi-arrow-counterclockwise"></i></button></form>
        <?php else: ?>
          <form method="post" action="<?= e(url('bon-designer/templates/' . $tp['id'] . '/archive')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('bd.archive')) ?>"><i class="bi bi-archive"></i></button></form>
        <?php endif; ?>
        <?php if (!(int) $tp['documents']): ?>
          <form method="post" action="<?= e(url('bon-designer/templates/' . $tp['id'] . '/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('bd.confirm_delete'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="<?= e(t('bd.delete')) ?>"><i class="bi bi-trash"></i></button></form>
        <?php endif; ?>
      </div>
    </div></div>
  <?php endforeach; ?>
  <?php if (!$templates): ?><div class="col-12"><div class="alert alert-light border"><?= e(t('bd.no_templates')) ?></div></div><?php endif; ?>
</div>

<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="post" enctype="multipart/form-data" action="<?= e(url('bon-designer/templates/import')) ?>"><?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title"><?= e(t('bd.import')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><input class="form-control" type="file" name="file" accept="application/json,.json" required><div class="form-text"><?= e(t('bd.import_help')) ?></div></div>
  <div class="modal-footer"><button class="btn btn-primary"><i class="bi bi-upload"></i> <?= e(t('bd.import')) ?></button></div>
</form></div></div>
</div>
