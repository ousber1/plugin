<?php
/** Liste des projets de design IA. Variables : $rows, $p, $kind, $status, $q */
use App\Core\Lang;
use App\Services\Ai\AiDesign;
?>
<div class="ai-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php \App\Core\View::partial('ai_head', ['icon' => 'bi-folder2', 'title' => t('ai.menu.projects'), 'sub' => '', 'back' => 'ai/projects',
    'actions' => can('ai.generate') ? '<a class="btn btn-dark" href="' . e(url('ai/editor')) . '"><i class="bi bi-plus-lg"></i> ' . e(t('ai.new_project')) . '</a>' : '']); ?>
<form class="card card-body mb-3" method="get" action="<?= e(url('ai/projects')) ?>"><?= route_field('ai/projects') ?>
  <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label small" for="fq"><?= e(t('ai.search')) ?></label><input class="form-control" id="fq" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('ai.search_ph')) ?>"></div>
    <div class="col-md-3"><label class="form-label small" for="fk"><?= e(t('ai.kind')) ?></label><select class="form-select" id="fk" name="kind"><option value=""><?= e(t('ai.all')) ?></option>
      <?php foreach (AiDesign::KINDS as $k): ?><option value="<?= e($k) ?>"<?= $kind === $k ? ' selected' : '' ?>><?= e(t('ai.kind.' . $k)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small" for="fs"><?= e(t('ai.status')) ?></label><select class="form-select" id="fs" name="status"><option value=""><?= e(t('ai.all')) ?></option>
      <?php foreach (AiDesign::STATUSES as $k): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e(t('ai.status.' . $k)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-grid"><button class="btn btn-outline-dark"><i class="bi bi-funnel"></i> <?= e(t('ai.filter')) ?></button></div>
  </div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th><?= e(t('ai.number')) ?></th><th><?= e(t('ai.project')) ?></th><th><?= e(t('ai.customer')) ?></th><th><?= e(t('ai.kind')) ?></th><th><?= e(t('ai.format')) ?></th><th class="text-end"><?= e(t('ai.versions')) ?></th><th class="text-end"><?= e(t('ai.ai_cost')) ?></th><th><?= e(t('ai.status')) ?></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-body-secondary py-4"><?= e(t('ai.home.empty')) ?></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr><td class="text-nowrap"><a href="<?= e(url('ai/projects/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td>
      <td><?= e($r['title']) ?><?= $r['po_number'] ? '<div class="small text-body-secondary"><i class="bi bi-gear-wide-connected"></i> ' . e($r['po_number']) . '</div>' : '' ?></td>
      <td><?= e($r['company_name'] ?: ($r['full_name'] ?? '—')) ?></td><td><?= e(t('ai.kind.' . $r['kind'])) ?></td>
      <td class="text-nowrap small"><?= e(number_fr((float) $r['width'], 0)) ?> × <?= e(number_fr((float) $r['height'], 0)) ?> <?= e($r['unit']) ?></td>
      <td class="text-end"><?= (int) $r['versions'] ?></td><td class="text-end text-nowrap"><?= e(money((float) $r['ai_cost'])) ?></td>
      <td><span class="badge <?= e(AiDesign::statusClass($r['status'])) ?>"><?= e(t('ai.status.' . $r['status'])) ?></span><?= $r['locked_at'] ? ' <i class="bi bi-lock-fill" title="' . e(t('ai.locked')) . '"></i>' : '' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <div class="card-footer"><?= App\Core\View::partial('pagination', ['p' => $p]) ?></div></div>
</div>
