<?php
/** Bibliothèque de modèles. Variables : $rows, $sizes, $cat, $q, $size */
use App\Core\Lang;
use App\Services\Ai\AiDesign;
$gen = can('ai.generate');
?>
<div class="ai-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php \App\Core\View::partial('ai_head', ['icon' => 'bi-collection', 'title' => t('ai.menu.templates'), 'sub' => t('ai.tpl.sub'), 'back' => 'ai/templates']); ?>
<form class="card card-body mb-3" method="get" action="<?= e(url('ai/templates')) ?>"><?= route_field('ai/templates') ?>
  <div class="d-flex flex-wrap gap-1 mb-2">
    <a class="btn btn-sm <?= $cat === '' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('ai/templates')) ?>"><?= e(t('ai.all')) ?></a>
    <?php foreach (AiDesign::CATEGORIES as $c): ?><a class="btn btn-sm <?= $cat === $c ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('ai/templates', ['category' => $c])) ?>"><?= e(t('ai.cat.' . $c)) ?></a><?php endforeach; ?>
  </div>
  <div class="row g-2 align-items-end">
    <input type="hidden" name="category" value="<?= e($cat) ?>">
    <div class="col-md-4"><label class="form-label small" for="tq"><?= e(t('ai.search')) ?></label><input class="form-control" id="tq" name="q" value="<?= e($q) ?>"></div>
    <div class="col-md-3"><label class="form-label small" for="tsz"><?= e(t('ai.tpl.size')) ?></label><select class="form-select" id="tsz" name="size"><option value=""><?= e(t('ai.all')) ?></option>
      <?php foreach ($sizes as $s): $k = (int) $s['w'] . 'x' . (int) $s['h']; ?><option value="<?= e($k) ?>"<?= $size === $k ? ' selected' : '' ?>><?= (int) $s['w'] ?> × <?= (int) $s['h'] ?> <?= e($s['unit']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3 d-flex gap-3">
      <div class="form-check"><input class="form-check-input" type="checkbox" name="fav" value="1" id="tfav"<?= !empty($_GET['fav']) ? ' checked' : '' ?>><label class="form-check-label small" for="tfav"><?= e(t('ai.tpl.favorites')) ?></label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="company" value="1" id="tco"<?= !empty($_GET['company']) ? ' checked' : '' ?>><label class="form-check-label small" for="tco"><?= e(t('ai.tpl.company')) ?></label></div></div>
    <div class="col-md-2 d-grid"><button class="btn btn-outline-dark"><i class="bi bi-funnel"></i> <?= e(t('ai.filter')) ?></button></div>
  </div>
</form>
<?php if (!$rows): ?><div class="card card-body text-body-secondary"><?= e(t('ai.tpl.empty')) ?></div><?php endif; ?>
<div class="ai-grid">
<?php foreach ($rows as $r): ?>
  <div class="ai-card">
    <div class="ai-card-img ai-card-ph"><i class="bi bi-collection"></i><?php if ($r['thumb_path']): ?><img src="<?= e(url('ai/templates/' . $r['id'] . '/thumb')) ?>" alt="" loading="lazy"><?php endif; ?></div>
    <div class="ai-card-body">
      <div class="d-flex justify-content-between gap-1"><span class="small fw-semibold text-truncate"><?= e($r['name']) ?></span>
        <span><?= $r['is_company'] ? '<i class="bi bi-building" title="' . e(t('ai.tpl.company')) . '"></i>' : '' ?><?= $r['is_favorite'] ? ' <i class="bi bi-star-fill text-warning"></i>' : '' ?></span></div>
      <div class="small text-body-secondary"><?= e(t('ai.cat.' . $r['category'])) ?> · <?= e(number_fr((float) $r['width'], 0)) ?> × <?= e(number_fr((float) $r['height'], 0)) ?> <?= e($r['unit']) ?> · <?= e(t('ai.tpl.uses', ['n' => (int) $r['uses']])) ?></div>
      <?php if ($r['tags']): ?><div class="small text-body-secondary text-truncate">#<?= e(str_replace(',', ' #', $r['tags'])) ?></div><?php endif; ?>
      <?php if ($gen): ?>
      <div class="d-flex flex-wrap gap-1 mt-2">
        <form method="post" action="<?= e(url('ai/templates/' . $r['id'] . '/use')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-dark"><i class="bi bi-plus-lg"></i> <?= e(t('ai.tpl.use')) ?></button></form>
        <form method="post" action="<?= e(url('ai/templates/' . $r['id'] . '/favorite')) ?>"><?= csrf_field() ?><input type="hidden" name="category_filter" value="<?= e($cat) ?>"><button class="btn btn-sm btn-outline-secondary" aria-label="<?= e(t('ai.favorite')) ?>" title="<?= e(t('ai.favorite')) ?>"><i class="bi <?= $r['is_favorite'] ? 'bi-star-fill text-warning' : 'bi-star' ?>"></i></button></form>
        <form method="post" action="<?= e(url('ai/templates/' . $r['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" aria-label="<?= e(t('ai.duplicate')) ?>" title="<?= e(t('ai.duplicate')) ?>"><i class="bi bi-copy"></i></button></form>
        <form method="post" action="<?= e(url('ai/templates/' . $r['id'] . '/company')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="<?= e(t('ai.tpl.toggle_company')) ?>" aria-label="<?= e(t('ai.tpl.toggle_company')) ?>"><i class="bi bi-building"></i></button></form>
        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#tren<?= (int) $r['id'] ?>" aria-label="<?= e(t('ai.rename')) ?>" title="<?= e(t('ai.rename')) ?>"><i class="bi bi-pencil"></i></button>
        <form method="post" action="<?= e(url('ai/templates/' . $r['id'] . '/delete')) ?>" data-confirm="<?= e(t('ai.tpl.confirm_delete')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" aria-label="<?= e(t('ai.delete')) ?>" title="<?= e(t('ai.delete')) ?>"><i class="bi bi-trash"></i></button></form>
      </div>
      <form class="collapse mt-2 vstack gap-1" id="tren<?= (int) $r['id'] ?>" method="post" action="<?= e(url('ai/templates/' . $r['id'] . '/rename')) ?>"><?= csrf_field() ?>
        <input class="form-control form-control-sm" name="name" value="<?= e($r['name']) ?>" maxlength="160" required aria-label="<?= e(t('ai.name')) ?>">
        <select class="form-select form-select-sm" name="category" aria-label="<?= e(t('ai.category')) ?>"><?php foreach (AiDesign::CATEGORIES as $c): ?><option value="<?= e($c) ?>"<?= $r['category'] === $c ? ' selected' : '' ?>><?= e(t('ai.cat.' . $c)) ?></option><?php endforeach; ?></select>
        <input class="form-control form-control-sm" name="tags" value="<?= e((string) $r['tags']) ?>" maxlength="255" placeholder="<?= e(t('ai.tpl.tags')) ?>">
        <button class="btn btn-sm btn-outline-dark"><?= e(t('ai.save')) ?></button></form>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
<p class="small text-body-secondary mt-3"><i class="bi bi-info-circle"></i> <?= e(t('ai.tpl.help')) ?></p>
</div>
