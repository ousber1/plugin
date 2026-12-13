<?php
/**
 * Bouton « Assistant IA » d'une commande : nouveau projet de design lié (client, dimensions, liens) + projets liés.
 * @var string $source production|sale|design  @var int $id
 */
if (!can('ai.view')) { return; }
$column = ['production' => 'production_order_id', 'sale' => 'sale_id', 'design' => 'design_order_id'][$source];
$linked = \App\Core\Database::instance()->fetchAll("SELECT id, number, title, status FROM ai_design_projects WHERE {$column} = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 10", [$id]);
$tools = ['' => t('ai.menu.editor'), 'generator' => t('ai.menu.generator'), 'social' => t('ai.menu.social'), 'product' => t('ai.menu.product'), 'branding' => t('ai.menu.branding'), 'image-editor' => t('ai.menu.image-editor')];
?>
<div class="dropdown"><button class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"><i class="bi bi-stars"></i> <?= e(t('ai.title_short')) ?><?= $linked ? ' <span class="badge text-bg-secondary">' . count($linked) . '</span>' : '' ?></button>
  <div class="dropdown-menu dropdown-menu-end p-3" style="min-width: 300px">
    <?php if (can('ai.generate')): ?>
    <form method="post" action="<?= e(url('ai/from/' . $source . '/' . $id)) ?>" class="vstack gap-2"><?= csrf_field() ?>
      <label class="form-label small mb-0" for="ai-tool-<?= e($source . $id) ?>"><?= e(t('ai.launch.open_in')) ?></label>
      <select class="form-select form-select-sm" name="tool" id="ai-tool-<?= e($source . $id) ?>">
        <?php foreach ($tools as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?>
      </select>
      <div class="form-text mt-0"><?= e(t('ai.launch.help')) ?></div>
      <button class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> <?= e(t('ai.launch.create')) ?></button>
    </form>
    <?php endif; ?>
    <?php if ($linked): ?>
      <hr class="my-2"><div class="small fw-semibold text-body-secondary mb-1"><?= e(t('ai.launch.linked')) ?></div>
      <?php foreach ($linked as $lp): ?>
        <a class="d-flex justify-content-between gap-2 small text-decoration-none py-1" href="<?= e(url('ai/projects/' . $lp['id'])) ?>"><span><?= e($lp['number']) ?> — <?= e(mb_strimwidth($lp['title'], 0, 30, '…')) ?></span><span class="badge <?= e(\App\Services\Ai\AiDesign::statusClass($lp['status'])) ?>"><?= e(t('ai.status.' . $lp['status'])) ?></span></a>
      <?php endforeach; ?>
    <?php endif; ?>
  </div></div>
