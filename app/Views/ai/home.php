<?php
/** Accueil de l'assistant de design IA. Variables : $recent, $pending, $budget, $caps */
use App\Core\Lang;
use App\Services\Ai\AiDesign;

$tools = [
    'generator' => ['bi-magic', 'text_to_image'], 'image-editor' => ['bi-brush', 'image_edit'], 'branding' => ['bi-gem', 'text'],
    'social' => ['bi-instagram', 'text_to_image'], 'product' => ['bi-camera', 'text_to_image'], 'copywriter' => ['bi-chat-quote', 'text'],
    'editor' => ['bi-vector-pen', null], 'templates' => ['bi-collection', null], 'approvals' => ['bi-person-check', null],
];
$configured = array_filter($caps);
$pct = static fn ($v, $l) => $l > 0 ? min(100, round($v / $l * 100)) : 0;
?>
<div class="ai-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php \App\Core\View::partial('ai_head', ['icon' => 'bi-stars', 'title' => t('ai.title'), 'sub' => t('ai.home.sub'), 'back' => 'ai',
    'actions' => can('ai.manage') ? '<a class="btn btn-outline-secondary" href="' . e(url('ai/providers')) . '"><i class="bi bi-plug"></i> ' . e(t('ai.menu.providers')) . '</a>' : '']); ?>

<?php if (!$configured): ?>
  <div class="alert alert-warning d-flex gap-3 align-items-start"><i class="bi bi-plug fs-4"></i>
    <div><strong><?= e(t('ai.home.no_provider')) ?></strong><br><?= e(t('ai.home.no_provider_help')) ?>
      <?php if (can('ai.manage')): ?><a class="alert-link" href="<?= e(url('ai/providers')) ?>"><?= e(t('ai.home.configure')) ?></a><?php endif; ?></div></div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="ai-tools">
      <?php foreach ($tools as $k => [$icon, $op]): $ok = $op === null || !empty($caps[$op]); ?>
        <a class="ai-tool<?= $ok ? '' : ' is-off' ?>" href="<?= e(url('ai/' . $k)) ?>">
          <span class="ai-tool-icon"><i class="bi <?= e($icon) ?>"></i></span>
          <span class="fw-semibold"><?= e(t('ai.menu.' . $k)) ?></span>
          <small class="text-body-secondary"><?= e(t('ai.home.tool.' . $k)) ?></small>
          <?php if (!$ok): ?><span class="badge text-bg-light border mt-1"><i class="bi bi-plug"></i> <?= e(t('ai.home.needs_provider')) ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-lg-4 vstack gap-3">
    <?php if (can('ai.generate')): ?>
    <form class="card card-body" method="post" action="<?= e(url('ai/projects')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="open" value="editor"><input type="hidden" name="kind" value="design">
      <h2 class="h6 fw-bold"><i class="bi bi-file-earmark-plus"></i> <?= e(t('ai.home.new_design')) ?></h2>
      <label class="form-label small" for="hFmt"><?= e(t('ai.format')) ?></label>
      <select class="form-select form-select-sm mb-2" id="hFmt" name="format">
        <?php foreach (AiDesign::FORMATS as $k => [$u, $w, $h]): ?><option value="<?= e($k) ?>"<?= $k === 'a5' ? ' selected' : '' ?>><?= e(t('ai.fmt.' . $k)) ?> — <?= (int) $w ?> × <?= (int) $h ?> <?= e($u) ?></option><?php endforeach; ?>
      </select>
      <input class="form-control form-control-sm mb-2" name="title" maxlength="190" placeholder="<?= e(t('ai.project_title')) ?>">
      <button class="btn btn-dark btn-sm"><i class="bi bi-vector-pen"></i> <?= e(t('ai.home.open_editor')) ?></button>
    </form>
    <?php endif; ?>
    <div class="card card-body">
      <h2 class="h6 fw-bold mb-2"><i class="bi bi-speedometer2"></i> <?= e(t('ai.home.budget')) ?></h2>
      <div class="small d-flex justify-content-between"><span><?= e(t('ai.usage.today')) ?></span><span><?= e(money($budget['day'])) ?> / <?= e(money($budget['day_limit'])) ?></span></div>
      <div class="progress mb-2" role="progressbar" aria-label="<?= e(t('ai.usage.today')) ?>" aria-valuenow="<?= $pct($budget['day'], $budget['day_limit']) ?>" aria-valuemin="0" aria-valuemax="100" style="height:6px"><div class="progress-bar bg-dark" style="width: <?= $pct($budget['day'], $budget['day_limit']) ?>%"></div></div>
      <div class="small d-flex justify-content-between"><span><?= e(t('ai.usage.month')) ?></span><span><?= e(money($budget['month'])) ?> / <?= e(money($budget['month_limit'])) ?></span></div>
      <div class="progress" role="progressbar" aria-label="<?= e(t('ai.usage.month')) ?>" aria-valuenow="<?= $pct($budget['month'], $budget['month_limit']) ?>" aria-valuemin="0" aria-valuemax="100" style="height:6px"><div class="progress-bar bg-dark" style="width: <?= $pct($budget['month'], $budget['month_limit']) ?>%"></div></div>
      <?php if ($pending): ?><a class="btn btn-sm btn-outline-primary mt-3" href="<?= e(url('ai/approvals')) ?>"><i class="bi bi-person-check"></i> <?= e(t('ai.home.pending', ['n' => $pending])) ?></a><?php endif; ?>
    </div>
  </div>
</div>

<div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h5 fw-bold mb-0"><?= e(t('ai.home.recent')) ?></h2><a class="small" href="<?= e(url('ai/projects')) ?>"><?= e(t('ai.home.all_projects')) ?></a></div>
<?php if (!$recent): ?>
  <div class="card card-body text-body-secondary"><?= e(t('ai.home.empty')) ?></div>
<?php else: ?>
<div class="table-responsive card"><table class="table table-hover align-middle mb-0">
  <thead><tr><th><?= e(t('ai.number')) ?></th><th><?= e(t('ai.project')) ?></th><th><?= e(t('ai.customer')) ?></th><th><?= e(t('ai.kind')) ?></th><th><?= e(t('ai.status')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($recent as $r): ?>
    <tr><td class="text-nowrap"><a href="<?= e(url('ai/projects/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td><td><?= e($r['title']) ?></td>
      <td><?= e($r['company_name'] ?: ($r['full_name'] ?? '—')) ?></td><td><?= e(t('ai.kind.' . $r['kind'])) ?></td>
      <td><span class="badge <?= e(AiDesign::statusClass($r['status'])) ?>"><?= e(t('ai.status.' . $r['status'])) ?></span></td>
      <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('ai/projects/' . $r['id'] . '/editor')) ?>"><i class="bi bi-vector-pen"></i> <?= e(t('ai.menu.editor')) ?></a></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</div>
