<?php
/** Lot généré : récapitulatif + options d'impression / export PDF. @var array $log @var string $defaultMode @var int $cancelled @var array $prints */
use App\Core\Lang;
use App\Core\View;

$active = (int) $log['documents'] - $cancelled;
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-file-earmark-pdf', 'title' => t('bd.generation'), 'sub' => $log['series_name'] . ' · ' . $log['template_name'], 'back' => 'bon-designer/generations/' . $log['id'], 'active' => 'export']); ?>
<div class="row g-3">
  <div class="col-lg-5"><div class="card"><div class="card-body">
    <div class="bd-range"><span class="bd-num"><?= e($log['first_number']) ?></span><?php if ($log['first_number'] !== $log['last_number']): ?><i class="bi bi-arrow-right"></i><span class="bd-num"><?= e($log['last_number']) ?></span><?php endif; ?></div>
    <div class="bd-kpis"><div><b><?= number_format((int) $log['documents'], 0, ',', ' ') ?></b><span><?= e(t('bd.forms')) ?></span></div><div><b><?= number_format((int) $log['pages'], 0, ',', ' ') ?></b><span><?= e(t('bd.pages_a5')) ?></span></div>
      <div><b><?= (int) $log['duration_ms'] ?> ms</b><span><?= e(t('bd.duration')) ?></span></div></div>
    <dl class="row small mb-0"><dt class="col-5"><?= e(t('bd.template')) ?></dt><dd class="col-7"><?= e($log['template_name']) ?> (v<?= (int) $log['template_version'] ?>)</dd>
      <dt class="col-5"><?= e(t('bd.created_by')) ?></dt><dd class="col-7"><?= e((string) $log['full_name']) ?>, <?= e(date('d/m/Y H:i', strtotime((string) $log['created_at']))) ?></dd>
      <?php if ($cancelled): ?><dt class="col-5"><?= e(t('bd.cancelled_forms')) ?></dt><dd class="col-7 text-danger"><?= $cancelled ?></dd><?php endif; ?></dl>
    <ol class="bd-order small mt-2"><li><?= e($log['first_number']) ?> — <?= e(t('bd.original')) ?></li><li><?= e($log['first_number']) ?> — <?= e(t('bd.duplicate')) ?></li>
      <?php if ($log['first_number'] !== $log['last_number']): ?><li>…</li><li><?= e($log['last_number']) ?> — <?= e(t('bd.original')) ?></li><li><?= e($log['last_number']) ?> — <?= e(t('bd.duplicate')) ?></li><?php endif; ?></ol>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('bon-designer/documents', ['series' => $log['series_id']])) ?>"><i class="bi bi-list-ul"></i> <?= e(t('bd.see_forms')) ?></a>
  </div></div></div>
  <div class="col-lg-7"><div class="card"><div class="card-header fw-semibold"><i class="bi bi-printer"></i> <?= e(t('bd.print_export')) ?></div><div class="card-body">
    <?php View::partial('bd_print_form', ['hidden' => ['log' => $log['id']], 'defaultMode' => $defaultMode, 'docs' => $active]); ?>
  </div></div>
  <?php if ($prints): ?><div class="card mt-3"><div class="card-header fw-semibold"><?= e(t('bd.history')) ?></div><ul class="list-group list-group-flush small">
    <?php foreach ($prints as $h): ?><li class="list-group-item d-flex justify-content-between"><span><?= e(t('bd.mode.' . $h['mode'])) ?> · <?= (int) $h['pages'] ?> <?= e(t('bd.pages_a5')) ?><?= $h['imposition'] !== 'none' ? ' · A4' : '' ?> · <?= e(t('bd.output.' . $h['output'])) ?></span>
      <span class="text-body-secondary"><?= e((string) $h['full_name']) ?>, <?= e(date('d/m/Y H:i', strtotime((string) $h['created_at']))) ?></span></li><?php endforeach; ?></ul></div><?php endif; ?>
  </div>
</div>
</div>
