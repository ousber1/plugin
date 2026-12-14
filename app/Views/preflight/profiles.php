<?php
/**
 * Profils de contrôle preflight + règles de production.
 * Variables : $profiles, $edit, $new, $usage, $products, $rules
 */
use App\Core\Lang;
use App\Services\Preflight\PreflightService;
use App\Services\Preflight\PreflightText;

$form = $edit ?? ($new ? ['id' => null, 'name' => '', 'code' => '', 'process' => 'digital', 'description' => '', 'min_dpi' => 200, 'recommended_dpi' => 300, 'bleed_mm' => 3,
    'safe_mm' => 3, 'tolerance_mm' => 1, 'color_mode' => 'cmyk', 'rgb_policy' => 'warning', 'spot_policy' => 'warning', 'font_policy' => 'error', 'transparency_policy' => 'warning',
    'overprint_policy' => 'warning', 'require_alpha' => 0, 'vector_required' => 0, 'cut_required' => 0, 'cut_spot_name' => 'CutContour', 'hairline_max_mm' => null, 'min_line_mm' => 0.1,
    'max_pages' => null, 'allowed_types' => 'pdf,png,jpg,tiff,svg', 'max_file_mb' => 100, 'is_active' => 1, 'is_default' => 0, 'sort_order' => 100] : null);
$policies = ['rgb_policy', 'spot_policy', 'font_policy', 'transparency_policy', 'overprint_policy'];
$processes = ['digital', 'eco_solvent', 'dtf', 'laser', 'contour_cut'];
$num = static fn($v) => $v === null ? '' : rtrim(rtrim((string) $v, '0'), '.');
?>
<link rel="stylesheet" href="<?= e(asset('css/preflight.css')) ?>">
<div class="pf" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-sliders"></i> <?= e(t('pf.profiles')) ?></h1>
    <p class="text-body-secondary mb-0"><?= e(t('pf.profiles_help')) ?></p></div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('preflight')) ?>"><i class="bi bi-shield-check"></i> <?= e(t('pf.title')) ?></a>
    <a class="btn btn-primary" href="<?= e(url('preflight/profiles', ['new' => 1])) ?>#form"><i class="bi bi-plus-lg"></i> <?= e(t('pf.profile_new')) ?></a>
  </div>
</div>

<div class="row g-4">
<div class="col-xl-8">
  <div class="pf-profiles">
    <?php foreach ($profiles as $p): ?>
      <div class="pf-profile<?= $p['is_active'] ? '' : ' is-off' ?>">
        <div class="d-flex justify-content-between gap-2"><div><b><?= e($p['name']) ?></b><?= $p['is_default'] ? ' <span class="badge text-bg-primary">' . e(t('pf.p.is_default')) . '</span>' : '' ?>
          <div class="small text-body-secondary"><?= e(t('pf.process.' . $p['process'])) ?> · <code><?= e($p['code']) ?></code></div></div>
          <a class="btn btn-sm btn-outline-secondary align-self-start" href="<?= e(url('preflight/profiles', ['edit' => $p['id']])) ?>#form" aria-label="<?= e(t('pf.profile_edit')) ?>"><i class="bi bi-pencil"></i></a></div>
        <?php if ($p['description']): ?><div class="small"><?= e($p['description']) ?></div><?php endif; ?>
        <div class="pf-profile-specs">
          <span><i class="bi bi-image"></i> <?= (int) $p['min_dpi'] ?>/<?= (int) $p['recommended_dpi'] ?> ppp</span>
          <span><i class="bi bi-bounding-box"></i> <?= e(PreflightText::mm((float) $p['bleed_mm'])) ?> mm</span>
          <span><i class="bi bi-shield"></i> <?= e(PreflightText::mm((float) $p['safe_mm'])) ?> mm</span>
          <span><i class="bi bi-palette"></i> <?= e(t('pf.mode.' . $p['color_mode'])) ?></span>
          <span><i class="bi bi-fonts"></i> <?= e(t('pf.policy.' . $p['font_policy'])) ?></span>
          <?php if ($p['cut_required']): ?><span><i class="bi bi-scissors"></i> <?= e($p['cut_spot_name']) ?></span><?php endif; ?>
          <?php if ($p['require_alpha']): ?><span><i class="bi bi-transparency"></i> alpha</span><?php endif; ?>
          <?php if ($p['vector_required']): ?><span><i class="bi bi-vector-pen"></i> vector</span><?php endif; ?>
          <span><i class="bi bi-file-earmark"></i> <?= e(strtoupper(str_replace(',', ' ', $p['allowed_types']))) ?></span>
        </div>
        <div class="small text-body-secondary mt-auto"><?= e(t('pf.profile_usage', ['jobs' => (int) ($usage[$p['id']] ?? 0), 'products' => (int) ($products[$p['id']] ?? 0)])) ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="col-xl-4">
  <section class="card"><div class="card-body">
    <h2 class="h6 fw-bold"><i class="bi bi-sign-stop"></i> <?= e(t('pf.rules')) ?></h2>
    <form method="post" action="<?= e(url('preflight/rules')) ?>" class="vstack gap-2"><?= csrf_field() ?>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="block" value="1" id="rBlock"<?= $rules['block'] ? ' checked' : '' ?>><label class="form-check-label small" for="rBlock"><?= e(t('pf.rule_block')) ?></label></div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="require" value="1" id="rReq"<?= $rules['require'] ? ' checked' : '' ?>><label class="form-check-label small" for="rReq"><?= e(t('pf.rule_require')) ?></label></div>
      <div><label class="form-label small mb-0" for="rMax"><?= e(t('pf.rule_max')) ?></label><input class="form-control form-control-sm" type="number" min="1" max="2000" name="max" id="rMax" value="<?= (int) $rules['max'] ?>">
        <div class="form-text">PHP : upload_max_filesize = <?= e((string) ini_get('upload_max_filesize')) ?>, post_max_size = <?= e((string) ini_get('post_max_size')) ?></div></div>
      <button class="btn btn-sm btn-primary align-self-start"><?= e(t('pf.save_btn')) ?></button>
    </form>
    <hr>
    <h2 class="h6 fw-bold"><i class="bi bi-cpu"></i> <?= e(t('pf.capabilities')) ?></h2>
    <p class="small mb-0"><?= e(PreflightService::cmykAvailable() ? t('pf.cap_imagick_yes') : t('pf.cap_imagick_no')) ?></p>
  </div></section>
</div>
</div>

<?php if ($form): ?>
<section class="card mt-4" id="form"><div class="card-body">
  <h2 class="h5 fw-bold"><?= e($form['id'] ? t('pf.profile_edit') . ' — ' . $form['name'] : t('pf.profile_new')) ?></h2>
  <form method="post" action="<?= e(url($form['id'] ? 'preflight/profiles/' . $form['id'] : 'preflight/profiles')) ?>"><?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label small" for="fName"><?= e(t('pf.p.name')) ?></label><input class="form-control" id="fName" name="name" required maxlength="120" value="<?= e(old('name', $form['name'])) ?>"></div>
      <?php if (!$form['id']): ?><div class="col-md-2"><label class="form-label small" for="fCode"><?= e(t('pf.p.code')) ?></label><input class="form-control" id="fCode" name="code" maxlength="40" pattern="[a-z0-9_]+" value="<?= e(old('code', $form['code'])) ?>"></div><?php endif; ?>
      <div class="col-md-3"><label class="form-label small" for="fProc"><?= e(t('pf.p.process')) ?></label><select class="form-select" id="fProc" name="process"><?php foreach ($processes as $pr): ?><option value="<?= e($pr) ?>"<?= $form['process'] === $pr ? ' selected' : '' ?>><?= e(t('pf.process.' . $pr)) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><label class="form-label small" for="fMode"><?= e(t('pf.p.color_mode')) ?></label><select class="form-select" id="fMode" name="color_mode"><?php foreach (['cmyk', 'rgb', 'any'] as $m): ?><option value="<?= e($m) ?>"<?= $form['color_mode'] === $m ? ' selected' : '' ?>><?= e(t('pf.mode.' . $m)) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label small" for="fDesc"><?= e(t('pf.p.description')) ?></label><input class="form-control" id="fDesc" name="description" maxlength="255" value="<?= e($form['description'] ?? '') ?>"></div>
      <?php foreach (['min_dpi' => [10, 4800, 1], 'recommended_dpi' => [10, 4800, 1], 'bleed_mm' => [0, 100, .5], 'safe_mm' => [0, 200, .5], 'tolerance_mm' => [0, 50, .1], 'min_line_mm' => [0, 10, .01], 'hairline_max_mm' => [0, 10, .001], 'max_pages' => [1, 9999, 1], 'max_file_mb' => [1, 2000, 1]] as $k => [$mn, $mx, $st]): ?>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small" for="f-<?= e($k) ?>"><?= e(t('pf.p.' . $k)) ?></label><input class="form-control form-control-sm" type="number" id="f-<?= e($k) ?>" name="<?= e($k) ?>" min="<?= $mn ?>" max="<?= $mx ?>" step="<?= $st ?>" value="<?= e($num($form[$k])) ?>"></div>
      <?php endforeach; ?>
      <?php foreach ($policies as $k): ?>
        <div class="col-6 col-md-4 col-xl-2"><label class="form-label small" for="f-<?= e($k) ?>"><?= e(t('pf.p.' . $k)) ?></label><select class="form-select form-select-sm" id="f-<?= e($k) ?>" name="<?= e($k) ?>"><?php foreach (['ignore', 'warning', 'error'] as $pol): ?><option value="<?= e($pol) ?>"<?= $form[$k] === $pol ? ' selected' : '' ?>><?= e(t('pf.policy.' . $pol)) ?></option><?php endforeach; ?></select></div>
      <?php endforeach; ?>
      <div class="col-md-3"><label class="form-label small" for="fCut"><?= e(t('pf.p.cut_spot_name')) ?></label><input class="form-control form-control-sm" id="fCut" name="cut_spot_name" maxlength="60" value="<?= e($form['cut_spot_name']) ?>"></div>
      <div class="col-md-9"><span class="form-label small d-block"><?= e(t('pf.p.allowed_types')) ?></span>
        <?php $types = explode(',', (string) $form['allowed_types']); foreach (PreflightService::TYPES as $ty): ?>
          <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="allowed_types[]" value="<?= e($ty) ?>" id="t-<?= e($ty) ?>"<?= in_array($ty, $types, true) ? ' checked' : '' ?>><label class="form-check-label" for="t-<?= e($ty) ?>"><?= e(strtoupper($ty)) ?></label></div>
        <?php endforeach; ?></div>
      <div class="col-12 d-flex flex-wrap gap-3">
        <?php foreach (['require_alpha', 'vector_required', 'cut_required', 'is_active', 'is_default'] as $k): ?>
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="<?= e($k) ?>" value="1" id="s-<?= e($k) ?>"<?= $form[$k] ? ' checked' : '' ?>><label class="form-check-label" for="s-<?= e($k) ?>"><?= e(t('pf.p.' . $k)) ?></label></div>
        <?php endforeach; ?>
        <input type="hidden" name="sort_order" value="<?= (int) $form['sort_order'] ?>">
      </div>
    </div>
    <div class="d-flex gap-2 mt-3"><button class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= e(t('pf.save_btn')) ?></button>
      <a class="btn btn-outline-secondary" href="<?= e(url('preflight/profiles')) ?>"><?= e(t('pf.cancel')) ?></a></div>
  </form>
</div></section>
<?php endif; ?>
</div>
