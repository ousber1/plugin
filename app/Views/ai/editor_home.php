<?php
/** Éditeur de design : nouveau document (format) + mises en page récentes. Variables : $rows, $formats */
use App\Core\Lang;
use App\Services\Ai\AiDesign;
?>
<div class="ai-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php \App\Core\View::partial('ai_head', ['icon' => 'bi-vector-pen', 'title' => t('ai.menu.editor'), 'sub' => t('ai.editor.sub'), 'back' => 'ai/editor',
    'actions' => '<a class="btn btn-outline-secondary" href="' . e(url('ai/templates')) . '"><i class="bi bi-collection"></i> ' . e(t('ai.menu.templates')) . '</a>']); ?>
<?php if (can('ai.generate')): ?>
<form class="card card-body mb-4" method="post" action="<?= e(url('ai/projects')) ?>" id="aiNewDoc"><?= csrf_field() ?>
  <input type="hidden" name="open" value="editor"><input type="hidden" name="kind" value="design"><input type="hidden" name="back" value="editor">
  <div class="row g-2 align-items-end mb-3">
    <div class="col-md-4"><label class="form-label small" for="ndTitle"><?= e(t('ai.project_title')) ?></label><input class="form-control" id="ndTitle" name="title" maxlength="190"></div>
    <div class="col-md-4"><label class="form-label small" for="ndCust"><?= e(t('ai.customer')) ?></label>
      <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control" id="ndCust" data-lookup-input autocomplete="off" placeholder="<?= e(t('ai.customer_search')) ?>"><input type="hidden" name="customer_id" data-lookup-value></div></div>
    <div class="col-md-4"><label class="form-label small" for="ndCat"><?= e(t('ai.category')) ?></label><select class="form-select" id="ndCat" name="category"><option value="">—</option>
      <?php foreach (AiDesign::CATEGORIES as $c): ?><option value="<?= e($c) ?>"><?= e(t('ai.cat.' . $c)) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="ai-formats">
    <?php foreach ($formats as $k => [$u, $w, $h]): $r = $w / $h; ?>
      <button class="ai-format" name="format" value="<?= e($k) ?>">
        <span class="ai-format-shape" style="aspect-ratio: <?= e((string) round($r, 4)) ?>; <?= $r >= 1 ? 'width:56px' : 'height:56px' ?>"></span>
        <span class="small fw-semibold"><?= e(t('ai.fmt.' . $k)) ?></span><small class="text-body-secondary"><?= (int) $w ?> × <?= (int) $h ?> <?= e($u) ?></small>
      </button>
    <?php endforeach; ?>
  </div>
  <details class="mt-3"><summary class="small fw-semibold"><?= e(t('ai.custom_size')) ?></summary>
    <div class="row g-2 align-items-end mt-1">
      <div class="col-6 col-md-2"><label class="form-label small" for="ndU"><?= e(t('ai.unit')) ?></label><select class="form-select form-select-sm" id="ndU" name="unit"><option value="mm">mm</option><option value="px">px</option></select></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="ndW"><?= e(t('ai.width')) ?></label><input class="form-control form-control-sm" id="ndW" name="width" type="number" step="0.1" min="10" max="8000" value="210"></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="ndH"><?= e(t('ai.height')) ?></label><input class="form-control form-control-sm" id="ndH" name="height" type="number" step="0.1" min="10" max="8000" value="297"></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="ndB"><?= e(t('ai.bleed')) ?> (mm)</label><input class="form-control form-control-sm" id="ndB" name="bleed_mm" type="number" step="0.5" min="0" max="20" value="3"></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="ndD">DPI</label><input class="form-control form-control-sm" id="ndD" name="dpi" type="number" min="72" max="1200" value="300"></div>
      <div class="col-6 col-md-2 d-grid"><button class="btn btn-sm btn-dark"><?= e(t('ai.create')) ?></button></div>
    </div></details>
</form>
<?php endif; ?>
<h2 class="h5 fw-bold mb-2"><?= e(t('ai.editor.recent')) ?></h2>
<?php if (!$rows): ?><div class="card card-body text-body-secondary"><?= e(t('ai.editor.empty')) ?></div><?php endif; ?>
<div class="ai-grid">
  <?php foreach ($rows as $r): ?>
    <a class="ai-card text-decoration-none" href="<?= e(url('ai/projects/' . $r['id'] . '/editor')) ?>">
      <div class="ai-card-img ai-card-ph"><i class="bi bi-vector-pen"></i><?php if ($r['main_asset_id']): ?><img src="<?= e(url('ai/assets/' . $r['main_asset_id'] . '/file')) ?>" alt="" loading="lazy"><?php endif; ?></div>
      <div class="ai-card-body"><div class="small fw-semibold text-truncate"><?= e($r['title']) ?></div>
        <div class="small text-body-secondary"><?= e($r['number']) ?> · <?= e(number_fr((float) $r['width'], 0)) ?> × <?= e(number_fr((float) $r['height'], 0)) ?> <?= e($r['unit']) ?></div>
        <span class="badge <?= e(AiDesign::statusClass($r['status'])) ?>"><?= e(t('ai.status.' . $r['status'])) ?></span></div>
    </a>
  <?php endforeach; ?>
</div>
</div>
