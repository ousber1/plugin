<?php
/**
 * Smart File Preflight — espace d'inspection d'un dossier.
 * Variables : $job, $r, $analysis, $profile, $isCurrent, $issues, $versions, $history, $corrections, $profiles, $blocking,
 *             $orders, $quotations, $customer, $maxMb, $config
 */
use App\Controllers\PreflightController;
use App\Core\Lang;
use App\Services\Preflight\PreflightService;
use App\Services\Preflight\PreflightText;

$tone = PreflightController::RESULT_BADGE[$r['status']];
$by = ['error' => [], 'warning' => [], 'info' => [], 'pass' => []];
foreach ($issues as $i) {
    $by[$i['severity']][] = $i;
}
$fixable = array_values(array_unique(array_filter(array_column($issues, 'fixable'))));
$type = $r['file_type'];
$open = !in_array($job['status'], ['cancelled'], true);
$canInspect = can('preflight.inspect') && $open && $isCurrent;
$canDecide = can('preflight.approve') && $open && $isCurrent;
$fixes = match (true) {
    $type === 'pdf' => ['bleed_mirror', 'set_boxes', 'bleed_scale'],
    in_array($type, ['png', 'jpg'], true) => ['bleed_mirror', 'set_dpi', 'grayscale', 'convert_cmyk'],
    $type === 'tiff' => ['convert_cmyk'],
    default => [],
};
usort($fixes, static fn($a, $b) => (int) !in_array($a, $fixable, true) <=> (int) !in_array($b, $fixable, true));
$name = $customer ? ($customer['company_name'] ?: $customer['full_name']) : '';
$company = (string) setting('company_name', 'HO CREATIVE');
$msgCorrection = t('pf.msg_correction', ['name' => $name, 'file' => $r['original_name'], 'number' => $job['number'], 'note' => (string) $job['decision_note'], 'issues' => PreflightText::summary($issues), 'company' => $company]);
$msgApproved = t('pf.msg_approved', ['name' => $name, 'file' => $r['original_name'], 'number' => $job['number'], 'company' => $company]);
$icon = ['error' => 'bi-x-circle-fill', 'warning' => 'bi-exclamation-triangle-fill', 'info' => 'bi-info-circle-fill', 'pass' => 'bi-check-circle-fill'];
$sevTone = ['error' => 'danger', 'warning' => 'warning', 'info' => 'info', 'pass' => 'success'];
?>
<link rel="stylesheet" href="<?= e(asset('css/preflight.css')) ?>">
<div class="pf pf-show" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>" id="pfShow" data-config="<?= e(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">

<div class="hoc-page-head">
  <div class="d-flex align-items-center gap-3">
    <span class="pf-ring pf-ring-lg pf-tone-<?= e($tone) ?>" style="--v:<?= (int) $r['score'] ?>" title="<?= e(t('pf.score')) ?>"><b><?= (int) $r['score'] ?></b></span>
    <div>
      <h1 class="h4 fw-bold mb-1"><?= e($job['title']) ?></h1>
      <div class="d-flex flex-wrap gap-2 align-items-center small">
        <span class="text-body-secondary"><?= e($job['number']) ?></span>
        <span class="badge text-bg-<?= e($tone) ?>"><?= e(t('pf.result.' . $r['status'])) ?></span>
        <span class="badge text-bg-<?= e(PreflightController::STATUS_BADGE[$job['status']]) ?>"><?= e(t('pf.status.' . $job['status'])) ?></span>
        <?php if ($job['override_errors']): ?><span class="badge text-bg-dark"><i class="bi bi-shield-exclamation"></i> <?= e(t('pf.override_badge')) ?></span><?php endif; ?>
        <span class="text-body-secondary"><i class="bi bi-sliders"></i> <?= e($job['profile_name']) ?></span>
      </div>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <form method="post" action="<?= e(url('preflight/locale')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('pf.language')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="back" value="preflight/<?= (int) $job['id'] ?>">
      <?php foreach (Lang::LOCALES as $loc => $locLabel): ?><button class="btn btn-outline-secondary<?= Lang::locale() === $loc ? ' active' : '' ?>" name="locale" value="<?= e($loc) ?>"><?= e($locLabel) ?></button><?php endforeach; ?>
    </form>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('preflight/' . $job['id'] . '/file/' . $r['id'], ['dl' => 1])) ?>"><i class="bi bi-download"></i> <?= e(t('pf.download')) ?></a>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('preflight/' . $job['id'] . '/report', ['v' => $r['id']])) ?>"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('pf.report')) ?></a>
    <?php if ($canInspect): ?>
      <form method="post" action="<?= e(url('preflight/' . $job['id'] . '/reinspect')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> <?= e(t('pf.reinspect')) ?></button></form>
      <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#pfReplace" aria-expanded="false"><i class="bi bi-upload"></i> <?= e(t('pf.replace')) ?></button>
    <?php endif; ?>
  </div>
</div>

<?php if (!$isCurrent): ?>
  <div class="alert alert-secondary d-flex justify-content-between align-items-center"><span><i class="bi bi-clock-history"></i> <?= e(t('pf.versions')) ?> : <?= e(t('pf.version', ['n' => $r['version']])) ?></span>
    <a class="btn btn-sm btn-outline-dark" href="<?= e(url('preflight/' . $job['id'])) ?>"><?= e(t('pf.version', ['n' => $versions[0]['version'] ?? ''])) ?> →</a></div>
<?php endif; ?>
<?php if ($blocking && $isCurrent): ?>
  <div class="alert alert-danger"><i class="bi bi-sign-stop"></i> <?= e(t('pf.production_blocked', ['number' => $job['production_number']])) ?></div>
<?php endif; ?>

<?php if ($canInspect): ?>
<div class="collapse mb-3" id="pfReplace"><div class="card card-body">
  <form method="post" action="<?= e(url('preflight/' . $job['id'] . '/replace')) ?>" enctype="multipart/form-data" id="pfUpload" data-max="<?= (int) $maxMb ?>" data-i18n="<?= e(json_encode(Lang::prefixed('pf.'), JSON_UNESCAPED_UNICODE)) ?>"><?= csrf_field() ?>
    <label class="pf-drop pf-drop-sm" id="pfDrop" tabindex="0">
      <input type="file" name="file" id="pfFile" accept=".pdf,.png,.jpg,.jpeg,.tif,.tiff,.svg" required>
      <i class="bi bi-arrow-repeat pf-drop-icon"></i><span class="pf-drop-title"><?= e(t('pf.drop_replace')) ?></span>
      <span class="pf-drop-sub"><?= e(t('pf.drop_or')) ?> · <?= e(t('pf.max_size', ['mb' => $maxMb])) ?></span><span class="pf-drop-file" id="pfFileName" hidden></span>
    </label>
    <div class="pf-progress" id="pfProgress" hidden><div class="progress"><div class="progress-bar progress-bar-striped progress-bar-animated" id="pfBar" style="width:0%"></div></div><div class="small mt-1" id="pfStage"></div></div>
    <button class="btn btn-primary btn-sm mt-2" id="pfSubmit"><i class="bi bi-shield-check"></i> <?= e(t('pf.start')) ?></button>
  </form>
</div></div>
<?php endif; ?>

<div class="pf-summary">
  <div class="pf-sum pf-tone-danger"><i class="bi bi-x-octagon"></i><b><?= (int) $r['errors_count'] ?></b><span><?= e(t('pf.errors')) ?></span></div>
  <div class="pf-sum pf-tone-warning"><i class="bi bi-exclamation-triangle"></i><b><?= (int) $r['warnings_count'] ?></b><span><?= e(t('pf.warnings')) ?></span></div>
  <div class="pf-sum pf-tone-success"><i class="bi bi-check2-circle"></i><b><?= (int) $r['passed_count'] ?></b><span><?= e(t('pf.passed')) ?></span></div>
  <div class="pf-sum pf-tone-info"><i class="bi bi-rulers"></i><b><?= e(PreflightText::mm($r['width_mm'] !== null ? (float) $r['width_mm'] : null)) ?> × <?= e(PreflightText::mm($r['height_mm'] !== null ? (float) $r['height_mm'] : null)) ?></b><span>mm · <?= (int) $r['page_count'] ?> <?= e(t('pf.pages')) ?></span></div>
</div>

<div class="row g-4">
  <!-- Aperçu -->
  <div class="col-lg-7">
    <section class="card pf-preview-card">
      <div class="pf-toolbar">
        <div class="btn-group btn-group-sm">
          <button class="btn btn-outline-secondary" type="button" data-pf-zoom="-1" title="<?= e(t('pf.zoom_out')) ?>" aria-label="<?= e(t('pf.zoom_out')) ?>"><i class="bi bi-zoom-out"></i></button>
          <button class="btn btn-outline-secondary" type="button" data-pf-zoom="0" title="<?= e(t('pf.fit')) ?>"><i class="bi bi-arrows-fullscreen"></i></button>
          <button class="btn btn-outline-secondary" type="button" data-pf-zoom="1" title="<?= e(t('pf.zoom_in')) ?>" aria-label="<?= e(t('pf.zoom_in')) ?>"><i class="bi bi-zoom-in"></i></button>
        </div>
        <?php if ($type === 'pdf' && (int) $r['page_count'] > 1): ?>
        <div class="btn-group btn-group-sm" role="group">
          <button class="btn btn-outline-secondary" type="button" data-pf-page="-1" aria-label="<?= e(t('pf.page')) ?> −"><i class="bi bi-chevron-left"></i></button>
          <span class="btn btn-outline-secondary disabled" id="pfPageLbl">1 / <?= (int) $r['page_count'] ?></span>
          <button class="btn btn-outline-secondary" type="button" data-pf-page="1" aria-label="<?= e(t('pf.page')) ?> +"><i class="bi bi-chevron-right"></i></button>
        </div>
        <?php endif; ?>
        <div class="pf-legend">
          <label><input type="checkbox" data-pf-overlay="trim" checked> <span class="pf-key pf-key-trim"></span><?= e(t('pf.overlay_trim')) ?></label>
          <label><input type="checkbox" data-pf-overlay="bleed" checked> <span class="pf-key pf-key-bleed"></span><?= e(t('pf.overlay_bleed')) ?></label>
          <label><input type="checkbox" data-pf-overlay="safe" checked> <span class="pf-key pf-key-safe"></span><?= e(t('pf.overlay_safe')) ?></label>
        </div>
      </div>
      <div class="pf-stage" id="pfStageView"><div class="pf-stage-msg" id="pfStageMsg"><span class="spinner-border spinner-border-sm"></span> <?= e(t('pf.preview_loading')) ?></div>
        <div class="pf-canvas-wrap" id="pfCanvasWrap" hidden><canvas id="pfCanvas"></canvas><svg class="pf-overlay" id="pfOverlay" aria-hidden="true"></svg></div>
      </div>
      <div class="pf-preview-foot small text-body-secondary"><i class="bi bi-file-earmark"></i> <?= e($r['original_name']) ?> · <?= e(strtoupper($type)) ?> · <?= e(PreflightText::size((int) $r['file_size'])) ?>
        · <?= e(t('pf.inspected_by', ['name' => $r['inspected_by_name'] ?? '—', 'date' => format_date($r['inspected_at'], true), 'ms' => $r['duration_ms']])) ?></div>
    </section>

    <!-- Informations techniques -->
    <section class="card mt-4"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-cpu"></i> <?= e(t('pf.file_info')) ?></h2>
      <dl class="pf-dl">
        <dt><?= e(t('pf.file_type')) ?></dt><dd><?= e(strtoupper($type)) ?><?= !empty($analysis['version']) ? ' ' . e($analysis['version']) : '' ?><?= !empty($analysis['pdfx']) ? ' · ' . e($analysis['pdfx']) : '' ?></dd>
        <dt><?= e(t('pf.file_size')) ?></dt><dd><?= e(PreflightText::size((int) $r['file_size'])) ?></dd>
        <dt><?= e(t('pf.dimensions')) ?></dt><dd><?= e(PreflightText::mm($r['width_mm'] !== null ? (float) $r['width_mm'] : null)) ?> × <?= e(PreflightText::mm($r['height_mm'] !== null ? (float) $r['height_mm'] : null)) ?> mm<?php if ($r['width_mm'] && $r['height_mm']): ?> · <?= e(t('pf.orientation.' . ((float) $r['width_mm'] > (float) $r['height_mm'] ? 'landscape' : ((float) $r['width_mm'] < (float) $r['height_mm'] ? 'portrait' : 'square')))) ?><?php endif; ?>
          <?php if (!empty($analysis['width'])): ?> · <?= (int) $analysis['width'] ?> × <?= (int) $analysis['height'] ?> px<?= !empty($analysis['dpi_x']) ? ' · ' . (int) $analysis['dpi_x'] . ' ppp' : '' ?><?php endif; ?></dd>
        <dt><?= e(t('pf.pages')) ?></dt><dd><?= (int) $r['page_count'] ?></dd>
        <?php if (!empty($analysis['color']) || !empty($analysis['colors'])): ?><dt><?= e(t('pf.color_mode')) ?></dt><dd><?= e(strtoupper(implode(', ', (array) ($analysis['colors'] ?? $analysis['color'])))) ?><?= !empty($analysis['icc']) ? ' · ICC ' . e($analysis['icc']) : '' ?><?= !empty($analysis['output_intent']['condition']) ? ' · ' . e($analysis['output_intent']['condition']) : '' ?></dd><?php endif; ?>
        <?php if (!empty($analysis['spots'])): ?><dt><?= e(t('pf.spots')) ?></dt><dd><?= e(implode(', ', array_column($analysis['spots'], 'name'))) ?></dd><?php endif; ?>
        <?php if (!empty($analysis['meta']['producer']) || !empty($analysis['meta']['creator'])): ?><dt><?= e(t('pf.producer')) ?></dt><dd><?= e(trim(($analysis['meta']['creator'] ?? '') . ' / ' . ($analysis['meta']['producer'] ?? ''), ' /')) ?></dd><?php endif; ?>
        <dt><?= e(t('pf.sha')) ?></dt><dd class="text-break font-monospace small"><?= e($r['sha256']) ?></dd>
      </dl>
      <?php if (!empty($analysis['fonts'])): ?>
        <h3 class="h6 mt-3"><?= e(t('pf.fonts')) ?></h3>
        <div class="table-responsive"><table class="table table-sm small mb-0"><tbody>
          <?php foreach (array_slice($analysis['fonts'], 0, 40) as $f): ?><tr><td><?= e($f['name']) ?></td><td class="text-body-secondary"><?= e($f['subtype']) ?></td>
            <td><?= $f['embedded'] ? '<span class="text-success"><i class="bi bi-check-lg"></i> ' . e(t('pf.embedded')) . ($f['subset'] ? ' · ' . e(t('pf.subset')) : '') . '</span>' : '<span class="text-danger fw-semibold"><i class="bi bi-x-lg"></i> ' . e(t('pf.not_embedded')) . '</span>' ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
      <?php $imgs = array_values(array_filter($analysis['images'] ?? [], static fn($im) => empty($im['mask']))); if ($imgs): ?>
        <h3 class="h6 mt-3"><?= e(t('pf.images')) ?></h3>
        <div class="table-responsive"><table class="table table-sm small mb-0"><tbody>
          <?php foreach (array_slice($imgs, 0, 40) as $im): $pl = $im['placements'][0] ?? null; $ppi = $pl ? (int) round(min($pl['ppi_x'], $pl['ppi_y'])) : null; ?>
            <tr><td><?= e($im['name']) ?></td><td><?= (int) $im['width'] ?> × <?= (int) $im['height'] ?> px</td><td><?= e(strtoupper((string) $im['color'])) ?></td>
              <td class="<?= $ppi !== null && $ppi < (int) ($profile['min_dpi'] ?? 0) ? 'text-danger fw-semibold' : '' ?>"><?= $ppi !== null ? $ppi . ' ppp' : '—' ?><?= $pl ? ' · ' . e(PreflightText::mm($pl['w_mm'])) . ' × ' . e(PreflightText::mm($pl['h_mm'])) . ' mm' : '' ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div></section>
  </div>

  <!-- Anomalies, corrections, décision -->
  <div class="col-lg-5">
    <section class="card"><div class="card-body">
      <h2 class="h6 fw-bold mb-3"><i class="bi bi-list-check"></i> <?= e(t('pf.issues')) ?></h2>
      <?php if (!$by['error'] && !$by['warning']): ?><div class="alert alert-success py-2 small"><i class="bi bi-patch-check"></i> <?= e(t('pf.no_issues')) ?></div><?php endif; ?>
      <ul class="pf-issues">
        <?php foreach (['error', 'warning', 'info'] as $sev): foreach ($by[$sev] as $i): $hint = $sev !== 'info' ? PreflightText::hint($i['code']) : null; ?>
          <li class="pf-issue pf-issue-<?= e($sev) ?>"<?= $i['page'] ? ' data-page="' . (int) $i['page'] . '"' : '' ?>>
            <i class="bi <?= e($icon[$sev]) ?> text-<?= e($sevTone[$sev]) ?>"></i>
            <div><span class="pf-issue-cat"><?= e(t('pf.cat.' . $i['category'])) ?><?= $i['page'] ? ' · ' . e(t('pf.page_n', ['n' => $i['page']])) : '' ?></span>
              <span class="pf-issue-text"><?= e(PreflightText::issue($i)) ?></span>
              <?php if ($hint): ?><span class="pf-issue-hint"><?= e($hint) ?></span><?php endif; ?>
              <?php if ($i['fixable'] && $canInspect): ?><a class="pf-issue-fix" href="#fix-<?= e($i['fixable']) ?>"><i class="bi bi-magic"></i> <?= e(t('pf.fixable')) ?></a><?php endif; ?></div>
          </li>
        <?php endforeach; endforeach; ?>
      </ul>
      <?php if ($by['pass']): ?>
        <details class="pf-passed"><summary><?= e(t('pf.show_passed')) ?> (<?= count($by['pass']) ?>)</summary>
          <ul class="pf-issues"><?php foreach ($by['pass'] as $i): ?><li class="pf-issue pf-issue-pass"><i class="bi bi-check-circle-fill text-success"></i><div><span class="pf-issue-cat"><?= e(t('pf.cat.' . $i['category'])) ?></span><span class="pf-issue-text"><?= e(PreflightText::issue($i)) ?></span></div></li><?php endforeach; ?></ul>
        </details>
      <?php endif; ?>
    </div></section>

    <?php if ($canInspect && $fixes): ?>
    <section class="card mt-4" id="pfFixes"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-magic"></i> <?= e(t('pf.corrections')) ?></h2>
      <p class="small text-body-secondary"><i class="bi bi-shield-lock"></i> <?= e(t('pf.fix.original_safe')) ?></p>
      <div class="vstack gap-2">
        <?php foreach ($fixes as $fx): $suggested = in_array($fx, $fixable, true); $confirm = in_array($fx, PreflightService::NEEDS_CONFIRM, true); ?>
          <form method="post" action="<?= e(url('preflight/' . $job['id'] . '/correct')) ?>" class="pf-fix<?= $suggested ? ' pf-fix-suggested' : '' ?>" id="fix-<?= e($fx) ?>" data-pf-fix><?= csrf_field() ?>
            <input type="hidden" name="type" value="<?= e($fx) ?>">
            <div class="pf-fix-head"><span class="fw-semibold"><?= e(t('pf.fix.' . $fx)) ?></span><?php if ($suggested): ?><span class="badge text-bg-primary"><i class="bi bi-stars"></i></span><?php endif; ?></div>
            <p class="small text-body-secondary mb-2"><?= e(t('pf.fix.' . $fx . '_help')) ?><?= $fx === 'convert_cmyk' ? ' ' . e(PreflightService::cmykAvailable() ? t('pf.cap_imagick_yes') : t('pf.cap_imagick_no')) : '' ?></p>
            <div class="d-flex flex-wrap gap-2 align-items-end">
              <?php if (in_array($fx, ['bleed_mirror', 'bleed_scale', 'set_boxes'], true)): ?>
                <div><label class="form-label small mb-0" for="b-<?= e($fx) ?>"><?= e(t('pf.fix.bleed_mm')) ?></label><input class="form-control form-control-sm pf-num" type="number" step="0.5" min="0.5" max="50" id="b-<?= e($fx) ?>" name="bleed_mm" value="<?= e((string) max(0.5, (float) ($profile['bleed_mm'] ?? 3) ?: 3)) ?>"></div>
              <?php elseif ($fx === 'set_dpi'): ?>
                <div><label class="form-label small mb-0" for="d-<?= e($fx) ?>"><?= e(t('pf.fix.dpi')) ?></label><input class="form-control form-control-sm pf-num" type="number" min="10" max="4800" id="d-<?= e($fx) ?>" name="dpi" placeholder="auto"></div>
              <?php endif; ?>
              <?php if ($confirm): ?><div class="form-check small"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="c-<?= e($fx) ?>" required><label class="form-check-label" for="c-<?= e($fx) ?>"><?= e(t('pf.fix.confirm_colors')) ?></label></div><?php endif; ?>
              <button class="btn btn-sm <?= $suggested ? 'btn-primary' : 'btn-outline-primary' ?> ms-auto"><i class="bi bi-magic"></i> <?= e(t('pf.fix.apply')) ?></button>
            </div>
          </form>
        <?php endforeach; ?>
      </div>
    </div></section>
    <?php endif; ?>

    <!-- Décision -->
    <section class="card mt-4" id="pfDecision"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-clipboard-check"></i> <?= e(t('pf.decision')) ?></h2>
      <?php if ($job['approved_at'] && $job['status'] !== 'inspected'): ?>
        <p class="small mb-2"><span class="badge text-bg-<?= e(PreflightController::STATUS_BADGE[$job['status']]) ?>"><?= e(t('pf.status.' . $job['status'])) ?></span>
          <?= e(t($job['status'] === 'approved' ? 'pf.approved_by' : 'pf.decided_by', ['name' => $job['approved_by_name'] ?? '—', 'date' => format_date($job['approved_at'], true)])) ?></p>
        <?php if ($job['decision_note']): ?><blockquote class="pf-note"><?= nl2br(e($job['decision_note'])) ?></blockquote><?php endif; ?>
      <?php endif; ?>
      <?php if ($canDecide): ?>
        <?php if ((int) $r['errors_count'] > 0): ?><div class="alert alert-danger py-2 small"><?= e(t('pf.approve_blocked', ['n' => $r['errors_count']])) ?></div><?php endif; ?>
        <form method="post" action="<?= e(url('preflight/' . $job['id'] . '/decide')) ?>" class="vstack gap-2"><?= csrf_field() ?>
          <label class="form-label small mb-0" for="pfNote"><?= e(t('pf.note')) ?></label>
          <textarea class="form-control form-control-sm" name="note" id="pfNote" rows="2" maxlength="1000"></textarea>
          <?php if ((int) $r['errors_count'] > 0 && can('preflight.override')): ?>
            <div class="form-check small"><input class="form-check-input" type="checkbox" name="override" value="1" id="pfOverride"><label class="form-check-label" for="pfOverride"><?= e(t('pf.override', ['n' => $r['errors_count']])) ?></label></div>
          <?php endif; ?>
          <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-success btn-sm" name="action" value="approve"<?= (int) $r['errors_count'] > 0 && !can('preflight.override') ? ' disabled' : '' ?>><i class="bi bi-patch-check"></i> <?= e(t('pf.approve')) ?></button>
            <button class="btn btn-warning btn-sm" name="action" value="request_correction" data-pf-needs-note="<?= e(t('pf.note_correction')) ?>"><i class="bi bi-arrow-repeat"></i> <?= e(t('pf.request_correction')) ?></button>
            <button class="btn btn-outline-danger btn-sm" name="action" value="reject" data-pf-needs-note="<?= e(t('pf.note_reject')) ?>"><i class="bi bi-x-octagon"></i> <?= e(t('pf.reject')) ?></button>
          </div>
        </form>
      <?php endif; ?>
      <?php if ($customer && !$customer['is_walk_in'] && in_array($job['status'], ['correction_requested', 'rejected', 'approved'], true)): $msg = $job['status'] === 'approved' ? $msgApproved : $msgCorrection; ?>
        <div class="pf-notify mt-3"><span class="small fw-semibold"><?= e(t('pf.send_client')) ?> :</span>
          <?php if ($customer['whatsapp'] || $customer['phone']): ?><a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="<?= e(whatsapp_link($customer['whatsapp'] ?: $customer['phone'], $msg)) ?>"><i class="bi bi-whatsapp"></i> <?= e(t('pf.whatsapp')) ?></a><?php endif; ?>
          <?php if ($customer['email']): ?><a class="btn btn-sm btn-outline-secondary" href="mailto:<?= e(rawurlencode($customer['email'])) ?>?subject=<?= e(rawurlencode($job['number'] . ' — ' . $job['title'])) ?>&amp;body=<?= e(rawurlencode($msg)) ?>"><i class="bi bi-envelope"></i> <?= e(t('pf.email')) ?></a><?php endif; ?>
        </div>
      <?php endif; ?>
    </div></section>

    <!-- Liens et paramètres -->
    <section class="card mt-4"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-link-45deg"></i> <?= e(t('pf.col_links')) ?></h2>
      <dl class="pf-dl">
        <dt><?= e(t('pf.customer')) ?></dt><dd><?= $customer ? '<a href="' . e(url('customers/' . $customer['id'])) . '">' . e($name) . '</a>' : '—' ?></dd>
        <dt><?= e(t('pf.quotation')) ?></dt><dd><?= $job['quotation_id'] ? '<a href="' . e(url('quotations/' . $job['quotation_id'])) . '">' . e($job['quotation_number']) . '</a>' : '—' ?></dd>
        <dt><?= e(t('pf.production_order')) ?></dt><dd><?= $job['production_order_id'] ? '<a href="' . e(url('production/' . $job['production_order_id'])) . '">' . e($job['production_number']) . '</a> ' . status_badge('production', $job['production_status']) : '—' ?></dd>
        <dt><?= e(t('pf.expected')) ?></dt><dd><?= $job['expected_w_mm'] ? e(PreflightText::mm((float) $job['expected_w_mm'])) . ' × ' . e(PreflightText::mm((float) $job['expected_h_mm'])) . ' mm' : '—' ?></dd>
      </dl>
      <?php if ($canInspect): ?>
      <details class="mt-2"><summary class="small fw-semibold"><?= e(t('pf.settings')) ?></summary>
        <form method="post" action="<?= e(url('preflight/' . $job['id'] . '/update')) ?>" class="vstack gap-2 mt-2"><?= csrf_field() ?>
          <input class="form-control form-control-sm" name="title" value="<?= e($job['title']) ?>" maxlength="190" aria-label="<?= e(t('pf.job_title')) ?>">
          <select class="form-select form-select-sm" name="profile_id" aria-label="<?= e(t('pf.profile')) ?>"><?php foreach ($profiles as $pr): ?><option value="<?= (int) $pr['id'] ?>"<?= (int) $pr['id'] === (int) $job['profile_id'] ? ' selected' : '' ?>><?= e($pr['name']) ?></option><?php endforeach; ?></select>
          <div class="input-group input-group-sm"><input class="form-control" type="number" step="0.1" name="expected_w_mm" value="<?= e($job['expected_w_mm'] ?? '') ?>" placeholder="<?= e(t('pf.width')) ?>" aria-label="<?= e(t('pf.width')) ?>"><span class="input-group-text">×</span><input class="form-control" type="number" step="0.1" name="expected_h_mm" value="<?= e($job['expected_h_mm'] ?? '') ?>" placeholder="<?= e(t('pf.height')) ?>" aria-label="<?= e(t('pf.height')) ?>"><span class="input-group-text">mm</span></div>
          <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control form-control-sm" data-lookup-input autocomplete="off" placeholder="<?= e(t('pf.customer_search')) ?>" value="<?= e($name) ?>" aria-label="<?= e(t('pf.customer')) ?>"><input type="hidden" name="customer_id" data-lookup-value value="<?= e($job['customer_id'] ?? '') ?>"></div>
          <select class="form-select form-select-sm" name="production_order_id" aria-label="<?= e(t('pf.production_order')) ?>"><option value=""><?= e(t('pf.production_order')) ?> : <?= e(t('pf.none')) ?></option><?php foreach ($orders as $o): ?><option value="<?= (int) $o['id'] ?>"<?= (int) $o['id'] === (int) $job['production_order_id'] ? ' selected' : '' ?>><?= e($o['number']) ?> — <?= e(mb_strimwidth($o['title'], 0, 30, '…')) ?></option><?php endforeach; ?></select>
          <select class="form-select form-select-sm" name="quotation_id" aria-label="<?= e(t('pf.quotation')) ?>"><option value=""><?= e(t('pf.quotation')) ?> : <?= e(t('pf.none')) ?></option><?php foreach ($quotations as $qq): ?><option value="<?= (int) $qq['id'] ?>"<?= (int) $qq['id'] === (int) $job['quotation_id'] ? ' selected' : '' ?>><?= e($qq['number']) ?></option><?php endforeach; ?></select>
          <button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-clockwise"></i> <?= e(t('pf.save')) ?></button>
        </form>
      </details>
      <?php endif; ?>
    </div></section>

    <!-- Versions -->
    <section class="card mt-4"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-layers"></i> <?= e(t('pf.versions')) ?></h2>
      <ul class="pf-versions">
        <?php foreach ($versions as $v): $vt = PreflightController::RESULT_BADGE[$v['status']]; ?>
          <li class="<?= (int) $v['id'] === (int) $r['id'] ? 'active' : '' ?>">
            <a href="<?= e(url('preflight/' . $job['id'], (int) $v['id'] === (int) $job['current_result_id'] ? [] : ['v' => $v['id']])) ?>">
              <span class="pf-ring pf-ring-sm pf-tone-<?= e($vt) ?>" style="--v:<?= (int) $v['score'] ?>"><b><?= (int) $v['score'] ?></b></span>
              <span><b><?= e(t('pf.version', ['n' => $v['version']])) ?></b> · <?= e(t('pf.origin.' . $v['origin'])) ?><?= (int) $v['id'] === (int) $job['approved_result_id'] ? ' <i class="bi bi-patch-check-fill text-success"></i>' : '' ?><br>
                <small class="text-body-secondary"><?= e(mb_strimwidth($v['original_name'], 0, 34, '…')) ?> · <?= e(format_date($v['inspected_at'], true)) ?></small></span>
            </a>
            <a class="btn btn-sm btn-link" href="<?= e(url('preflight/' . $job['id'] . '/file/' . $v['id'], ['dl' => 1])) ?>" title="<?= e(t('pf.download')) ?>" aria-label="<?= e(t('pf.download')) ?>"><i class="bi bi-download"></i></a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div></section>

    <?php if ($corrections): ?>
    <section class="card mt-4"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-magic"></i> <?= e(t('pf.corrections')) ?></h2>
      <ul class="pf-timeline">
        <?php foreach ($corrections as $c): ?><li><span class="badge text-bg-<?= e(['done' => 'success', 'failed' => 'danger', 'unavailable' => 'secondary'][$c['status']]) ?>"><?= e(t('pf.fix.status.' . $c['status'])) ?></span>
          <b><?= e(t('pf.fix.' . $c['type'])) ?></b><?= $c['output_version'] ? ' → ' . e(t('pf.version', ['n' => $c['output_version']])) : '' ?><br><small><?= e($c['message']) ?></small><br>
          <small class="text-body-secondary"><?= e($c['user_name'] ?? '—') ?> · <?= e(format_date($c['created_at'], true)) ?></small></li><?php endforeach; ?>
      </ul>
    </div></section>
    <?php endif; ?>

    <section class="card mt-4"><div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-clock-history"></i> <?= e(t('pf.history')) ?></h2>
      <ul class="pf-timeline">
        <?php foreach ($history as $h): ?><li><b><?= e(t('pf.h.' . $h['action'])) ?></b> — <?= e($h['details']) ?><br><small class="text-body-secondary"><?= e($h['user_name'] ?? '—') ?> · <?= e(format_date($h['created_at'], true)) ?></small></li><?php endforeach; ?>
      </ul>
      <?php if (can('preflight.approve') && $open): ?>
        <details class="mt-2"><summary class="small text-danger"><?= e(t('pf.cancel_job')) ?></summary>
          <form method="post" action="<?= e(url('preflight/' . $job['id'] . '/cancel')) ?>" class="d-flex gap-2 mt-2"><?= csrf_field() ?>
            <input class="form-control form-control-sm" name="reason" required minlength="3" maxlength="500" placeholder="<?= e(t('pf.cancel_reason')) ?>" aria-label="<?= e(t('pf.cancel_reason')) ?>">
            <button class="btn btn-sm btn-outline-danger"><?= e(t('pf.cancel_job')) ?></button></form>
        </details>
      <?php endif; ?>
    </div></section>
  </div>
</div>
</div>
