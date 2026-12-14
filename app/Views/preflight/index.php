<?php
/**
 * Smart File Preflight — tableau de bord : dépôt d'un fichier (glisser-déposer, progression) + liste des contrôles.
 * Variables : $rows, $p, $status, $result, $q, $counts, $resultCounts, $profiles, $prefill, $customerLabel, $orders, $quotations, $maxMb
 */
use App\Controllers\PreflightController;
use App\Core\Lang;
use App\Services\Preflight\PreflightText;

$canInspect = can('preflight.inspect');
$toValidate = (int) ($counts['inspected'] ?? 0);
$cards = [
    ['inspected', 'bi-hourglass-split', 'primary', $toValidate],
    ['fail', 'bi-x-octagon', 'danger', (int) ($resultCounts['fail'] ?? 0)],
    ['correction_requested', 'bi-arrow-repeat', 'warning', (int) ($counts['correction_requested'] ?? 0)],
    ['approved', 'bi-patch-check', 'success', (int) ($counts['approved'] ?? 0)],
];
$profileJson = array_map(static fn($pr) => ['id' => (int) $pr['id'], 'types' => $pr['allowed_types'], 'max' => (int) $pr['max_file_mb'], 'bleed' => (float) $pr['bleed_mm'],
    'dpi' => (int) $pr['min_dpi'], 'desc' => (string) $pr['description']], $profiles);
?>
<link rel="stylesheet" href="<?= e(asset('css/preflight.css')) ?>">
<div class="pf" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-shield-check"></i> <?= e(t('pf.title')) ?></h1>
    <p class="text-body-secondary mb-0"><?= e(t('pf.subtitle')) ?></p></div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <form method="post" action="<?= e(url('preflight/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('pf.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="preflight">
      <?php foreach (Lang::LOCALES as $loc => $locLabel): ?>
        <button class="btn btn-outline-secondary<?= Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button>
      <?php endforeach; ?>
    </form>
    <?php if (can('preflight.settings')): ?><a class="btn btn-outline-secondary" href="<?= e(url('preflight/profiles')) ?>"><i class="bi bi-sliders"></i> <?= e(t('pf.profiles')) ?></a><?php endif; ?>
  </div>
</div>

<div class="pf-stats">
  <?php foreach ($cards as [$key, $icon, $tone, $n]): ?>
    <a class="pf-stat pf-tone-<?= e($tone) ?>" href="<?= e(url('preflight', $key === 'fail' ? ['result' => 'fail'] : ['status' => $key])) ?>">
      <i class="bi <?= e($icon) ?>"></i>
      <span class="pf-stat-n"><?= (int) $n ?></span>
      <span class="pf-stat-l"><?= e($key === 'fail' ? t('pf.result.fail') : t('pf.status.' . $key)) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<div class="row g-4">
<?php if ($canInspect): ?>
<div class="col-xl-4">
  <section class="card pf-new" id="new"><div class="card-body">
    <h2 class="h6 fw-bold mb-3"><i class="bi bi-cloud-arrow-up"></i> <?= e(t('pf.new')) ?></h2>
    <form method="post" action="<?= e(url('preflight')) ?>" enctype="multipart/form-data" id="pfUpload" data-max="<?= (int) $maxMb ?>"
          data-profiles="<?= e(json_encode($profileJson, JSON_UNESCAPED_UNICODE)) ?>" data-i18n="<?= e(json_encode(Lang::prefixed('pf.'), JSON_UNESCAPED_UNICODE)) ?>"><?= csrf_field() ?>
      <label class="pf-drop" id="pfDrop" tabindex="0">
        <input type="file" name="file" id="pfFile" accept=".pdf,.png,.jpg,.jpeg,.tif,.tiff,.svg,application/pdf,image/png,image/jpeg,image/tiff,image/svg+xml" required>
        <i class="bi bi-file-earmark-arrow-up pf-drop-icon"></i>
        <span class="pf-drop-title"><?= e(t('pf.drop')) ?></span>
        <span class="pf-drop-sub"><?= e(t('pf.drop_or')) ?></span>
        <span class="pf-drop-file" id="pfFileName" hidden></span>
        <span class="pf-drop-max"><?= e(t('pf.max_size', ['mb' => $maxMb])) ?></span>
      </label>
      <div class="pf-progress" id="pfProgress" hidden>
        <div class="progress" role="progressbar" aria-label="<?= e(t('pf.uploading', ['pct' => ''])) ?>"><div class="progress-bar progress-bar-striped progress-bar-animated" id="pfBar" style="width:0%"></div></div>
        <div class="small mt-1" id="pfStage"></div>
      </div>
      <div class="vstack gap-2 mt-3">
        <div><label class="form-label small" for="pfProfile"><?= e(t('pf.profile')) ?></label>
          <select class="form-select" name="profile_id" id="pfProfile">
            <?php foreach ($profiles as $pr): ?><option value="<?= (int) $pr['id'] ?>"<?= ((int) $prefill['profile_id'] === (int) $pr['id'] || (!$prefill['profile_id'] && $pr['is_default'])) ? ' selected' : '' ?>><?= e($pr['name']) ?> — <?= (int) $pr['min_dpi'] ?> ppp<?= (float) $pr['bleed_mm'] > 0 ? ', ' . e(PreflightText::mm((float) $pr['bleed_mm'])) . ' mm' : '' ?></option><?php endforeach; ?>
          </select>
          <div class="form-text" id="pfProfileHelp"></div></div>
        <div><label class="form-label small mb-1"><?= e(t('pf.expected')) ?></label>
          <div class="input-group input-group-sm">
            <input class="form-control" type="number" step="0.1" min="1" name="expected_w_mm" id="pfW" placeholder="<?= e(t('pf.width')) ?>" value="<?= e($prefill['expected_w_mm'] ?? '') ?>" aria-label="<?= e(t('pf.width')) ?>">
            <span class="input-group-text">×</span>
            <input class="form-control" type="number" step="0.1" min="1" name="expected_h_mm" id="pfH" placeholder="<?= e(t('pf.height')) ?>" value="<?= e($prefill['expected_h_mm'] ?? '') ?>" aria-label="<?= e(t('pf.height')) ?>">
            <span class="input-group-text">mm</span>
          </div>
          <div class="pf-presets mt-1">
            <?php foreach (['85×55' => [85, 55], '90×55' => [90, 55], 'A6' => [105, 148], 'A5' => [148, 210], 'A4' => [210, 297], 'A3' => [297, 420]] as $lbl => [$pw, $ph]): ?>
              <button type="button" class="btn btn-xs btn-outline-secondary" data-preset="<?= $pw ?>x<?= $ph ?>"><?= e($lbl) ?></button>
            <?php endforeach; ?>
          </div>
          <div class="form-text"><?= e(t('pf.expected_help')) ?></div></div>
        <div><label class="form-label small" for="pfTitle"><?= e(t('pf.job_title')) ?></label>
          <input class="form-control form-control-sm" name="title" id="pfTitle" maxlength="190" placeholder="<?= e(t('pf.job_title_ph')) ?>" value="<?= e($prefill['title'] ?? '') ?>"></div>
        <div><label class="form-label small" for="pfCustomer"><?= e(t('pf.customer')) ?></label>
          <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control form-control-sm" id="pfCustomer" data-lookup-input autocomplete="off" placeholder="<?= e(t('pf.customer_search')) ?>" value="<?= e($customerLabel) ?>"><input type="hidden" name="customer_id" data-lookup-value value="<?= e($prefill['customer_id'] ?? '') ?>"></div></div>
        <div class="row g-2">
          <div class="col-6"><label class="form-label small" for="pfOrder"><?= e(t('pf.production_order')) ?></label>
            <select class="form-select form-select-sm" name="production_order_id" id="pfOrder"><option value=""><?= e(t('pf.none')) ?></option>
              <?php foreach ($orders as $o): ?><option value="<?= (int) $o['id'] ?>"<?= (int) $prefill['production_order_id'] === (int) $o['id'] ? ' selected' : '' ?>><?= e($o['number']) ?> — <?= e(mb_strimwidth($o['title'], 0, 28, '…')) ?></option><?php endforeach; ?>
            </select></div>
          <div class="col-6"><label class="form-label small" for="pfQuote"><?= e(t('pf.quotation')) ?></label>
            <select class="form-select form-select-sm" name="quotation_id" id="pfQuote"><option value=""><?= e(t('pf.none')) ?></option>
              <?php foreach ($quotations as $qq): ?><option value="<?= (int) $qq['id'] ?>"<?= (int) $prefill['quotation_id'] === (int) $qq['id'] ? ' selected' : '' ?>><?= e($qq['number']) ?><?= $qq['title'] ? ' — ' . e(mb_strimwidth($qq['title'], 0, 24, '…')) : '' ?></option><?php endforeach; ?>
            </select></div>
        </div>
        <button class="btn btn-primary w-100 mt-1" id="pfSubmit"><i class="bi bi-shield-check"></i> <?= e(t('pf.start')) ?></button>
      </div>
    </form>
  </div></section>
</div>
<?php endif; ?>

<div class="<?= $canInspect ? 'col-xl-8' : 'col-12' ?>">
  <section class="card"><div class="card-body">
    <form class="pf-filters" method="get" action="<?= e(url('preflight')) ?>">
      <?= route_field('preflight') ?>
      <input class="form-control form-control-sm" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('pf.search_ph')) ?>" aria-label="<?= e(t('pf.search_ph')) ?>">
      <select class="form-select form-select-sm" name="status" aria-label="<?= e(t('pf.col_status')) ?>"><option value=""><?= e(t('pf.col_status')) ?> : <?= e(t('pf.filter_all')) ?></option>
        <?php foreach (PreflightController::STATUS_BADGE as $s => $_): ?><option value="<?= e($s) ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(t('pf.status.' . $s)) ?></option><?php endforeach; ?></select>
      <select class="form-select form-select-sm" name="result" aria-label="<?= e(t('pf.col_result')) ?>"><option value=""><?= e(t('pf.col_result')) ?> : <?= e(t('pf.filter_all')) ?></option>
        <?php foreach (PreflightController::RESULT_BADGE as $s => $_): ?><option value="<?= e($s) ?>"<?= $result === $s ? ' selected' : '' ?>><?= e(t('pf.result.' . $s)) ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm btn-outline-primary"><i class="bi bi-funnel"></i></button>
    </form>
    <?php if (!$rows): ?>
      <div class="pf-empty"><i class="bi bi-shield-check"></i><p><?= e(t('pf.no_jobs')) ?></p></div>
    <?php else: ?>
    <div class="pf-list">
      <?php foreach ($rows as $row): $tone = PreflightController::RESULT_BADGE[$row['result_status']] ?? 'secondary'; ?>
        <a class="pf-row" href="<?= e(url('preflight/' . $row['id'])) ?>">
          <span class="pf-ring pf-tone-<?= e($tone) ?>" style="--v:<?= (int) $row['score'] ?>"><b><?= (int) $row['score'] ?></b></span>
          <span class="pf-row-main">
            <span class="pf-row-title"><span class="text-body-secondary"><?= e($row['number']) ?></span> · <?= e($row['title']) ?></span>
            <span class="pf-row-sub"><i class="bi bi-file-earmark"></i> <?= e(mb_strimwidth((string) $row['original_name'], 0, 40, '…')) ?> <span class="badge text-bg-light border"><?= e(strtoupper((string) $row['file_type'])) ?> · <?= e(t('pf.version', ['n' => $row['version']])) ?></span>
              · <?= e($row['profile_name']) ?></span>
            <span class="pf-row-sub">
              <?php if ($row['full_name']): ?><i class="bi bi-person"></i> <?= e($row['company_name'] ?: $row['full_name']) ?><?php endif; ?>
              <?php if ($row['po_number']): ?> · <i class="bi bi-gear-wide-connected"></i> <?= e($row['po_number']) ?><?php endif; ?>
              <?php if ($row['q_number']): ?> · <i class="bi bi-file-earmark-text"></i> <?= e($row['q_number']) ?><?php endif; ?>
              · <?= e(format_date($row['created_at'], true)) ?></span>
          </span>
          <span class="pf-row-badges">
            <?php if ((int) $row['errors_count']): ?><span class="badge text-bg-danger"><i class="bi bi-x-circle"></i> <?= (int) $row['errors_count'] ?></span><?php endif; ?>
            <?php if ((int) $row['warnings_count']): ?><span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle"></i> <?= (int) $row['warnings_count'] ?></span><?php endif; ?>
            <span class="badge text-bg-<?= e(PreflightController::STATUS_BADGE[$row['status']]) ?>"><?= e(t('pf.status.' . $row['status'])) ?></span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php \App\Core\View::partial('pagination', ['p' => $p]); ?>
    <?php endif; ?>
  </div></section>
</div>
</div>
</div>
