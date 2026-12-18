<?php
/** Historique : impressions / exports PDF et générations. */
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-printer', 'title' => t('bd.history'), 'sub' => t('bd.history_sub'), 'back' => 'bon-designer/history', 'active' => 'history']); ?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link<?= $tab === 'prints' ? ' active' : '' ?>" href="<?= e(url('bon-designer/history')) ?>"><i class="bi bi-printer"></i> <?= e(t('bd.tab_prints')) ?></a></li>
  <li class="nav-item"><a class="nav-link<?= $tab === 'generations' ? ' active' : '' ?>" href="<?= e(url('bon-designer/history', ['tab' => 'generations'])) ?>"><i class="bi bi-stack"></i> <?= e(t('bd.tab_generations')) ?></a></li>
</ul>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
<?php if ($tab === 'prints'): ?>
  <thead><tr><th><?= e(t('bd.date')) ?></th><th><?= e(t('bd.numbers')) ?></th><th><?= e(t('bd.print_mode')) ?></th><th class="text-end"><?= e(t('bd.forms')) ?></th><th class="text-end"><?= e(t('bd.pages_a5')) ?></th><th><?= e(t('bd.user')) ?></th></tr></thead><tbody>
  <?php foreach ($rows as $h): ?>
    <tr><td class="small"><?= e(date('d/m/Y H:i', strtotime((string) $h['created_at']))) ?></td>
      <td><span class="bd-num"><?= e((string) $h['first_number']) ?></span><?= $h['first_number'] !== $h['last_number'] ? ' → <span class="bd-num">' . e((string) $h['last_number']) . '</span>' : '' ?><div class="small text-body-secondary"><?= e((string) $h['series_name']) ?> · <?= e(t('bd.scope.' . $h['scope'])) ?></div></td>
      <td class="small"><?= e(t('bd.mode.' . $h['mode'])) ?><?= $h['imposition'] !== 'none' ? ' · A4 2-poses' : '' ?><div class="text-body-secondary"><?= e(t('bd.output.' . $h['output'])) ?></div></td>
      <td class="text-end"><?= (int) $h['documents'] ?></td><td class="text-end"><?= (int) $h['pages'] ?></td><td class="small"><?= e((string) $h['full_name']) ?></td></tr>
  <?php endforeach; ?>
<?php else: ?>
  <thead><tr><th><?= e(t('bd.date')) ?></th><th><?= e(t('bd.numbers')) ?></th><th><?= e(t('bd.template')) ?></th><th class="text-end"><?= e(t('bd.forms')) ?></th><th class="text-end"><?= e(t('bd.pages_a5')) ?></th><th><?= e(t('bd.user')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $l): ?>
    <tr><td class="small"><?= e(date('d/m/Y H:i', strtotime((string) $l['created_at']))) ?><div class="text-body-secondary"><?= e(t('bd.kind.' . $l['kind'])) ?> · <?= (int) $l['duration_ms'] ?> ms</div></td>
      <td><span class="bd-num"><?= e($l['first_number']) ?></span><?= $l['first_number'] !== $l['last_number'] ? ' → <span class="bd-num">' . e($l['last_number']) . '</span>' : '' ?><div class="small text-body-secondary"><?= e((string) $l['series_name']) ?></div></td>
      <td class="small"><?= e($l['template_name']) ?> (v<?= (int) $l['template_version'] ?>)</td><td class="text-end"><?= (int) $l['documents'] ?></td><td class="text-end"><?= (int) $l['pages'] ?></td><td class="small"><?= e((string) $l['full_name']) ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('bon-designer/generations/' . $l['id'])) ?>"><i class="bi bi-printer"></i></a></td></tr>
  <?php endforeach; ?>
<?php endif; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-center text-body-secondary py-5"><?= e(t('bd.empty')) ?></td></tr><?php endif; ?>
</tbody></table></div></div>
<?php View::partial('pagination', ['p' => $p]); ?>
</div>
