<?php
/** BON DESIGNER PRO — tableau de bord. @var array $stats @var array $series @var array $templates @var array $logs @var array $company */
use App\Core\Lang;
use App\Core\View;
use App\Services\BonDesigner\BonSeriesService;

$actions = (can('bon.generate') ? '<a class="btn btn-primary" href="' . e(url('bon-designer/batch')) . '"><i class="bi bi-stack"></i> ' . e(t('bd.new_batch')) . '</a>' : '')
    . (can('bon.generate') ? '<a class="btn btn-outline-primary" href="' . e(url('bon-designer/fill')) . '"><i class="bi bi-pencil-square"></i> ' . e(t('bd.fill')) . '</a>' : '');
$cards = [
    ['templates', 'bi-vector-pen', 'primary', (int) $stats['templates'], 'bon-designer/templates'],
    ['series', 'bi-123', 'info', (int) $stats['series'], 'bon-designer/series'],
    ['documents', 'bi-files', 'success', (int) $stats['documents'], 'bon-designer/documents'],
    ['unprinted', 'bi-hourglass-split', 'warning', (int) $stats['unprinted'], 'bon-designer/documents?status=generated'],
    ['printed_pages', 'bi-printer', 'secondary', (int) $stats['printed_pages'], 'bon-designer/history'],
];
?>
<div class="bd" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('bd_head', ['icon' => 'bi-journal-richtext', 'title' => t('bd.title'), 'sub' => t('bd.subtitle'), 'back' => 'bon-designer', 'actions' => $actions, 'active' => 'dashboard']); ?>

<div class="bd-rule"><i class="bi bi-files"></i><div><strong><?= e(t('bd.rule_title')) ?></strong><span><?= e(t('bd.rule_text')) ?></span></div>
  <div class="bd-rule-pages"><span class="bd-mini-page"><b>1</b><?= e(t('bd.original')) ?></span><span class="bd-mini-page dup"><b>2</b><?= e(t('bd.duplicate')) ?></span></div></div>

<div class="bd-stats">
  <?php foreach ($cards as [$k, $ic, $tone, $n, $href]): ?>
    <a class="bd-stat bd-tone-<?= e($tone) ?>" href="<?= e(url(explode('?', $href)[0], str_contains($href, '?') ? ['status' => 'generated'] : [])) ?>">
      <i class="bi <?= e($ic) ?>"></i><span class="bd-stat-n"><?= number_format($n, 0, ',', ' ') ?></span><span class="bd-stat-l"><?= e(t('bd.stat.' . $k)) ?></span></a>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold"><i class="bi bi-123"></i> <?= e(t('bd.series_active')) ?></span>
      <?php if (can('bon.settings')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('bon-designer/series')) ?>"><?= e(t('bd.manage')) ?></a><?php endif; ?></div>
      <div class="list-group list-group-flush">
        <?php foreach ($series as $s): ?>
          <div class="list-group-item d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div><div class="fw-semibold"><?= e($s['name']) ?></div><small class="text-body-secondary"><?= e(t('bd.next_number')) ?> : <span class="bd-num"><?= e(BonSeriesService::format($s, (int) $s['next_number'])) ?></span>
              · <?= (int) $s['used'] ?> <?= e(t('bd.used')) ?></small></div>
            <?php if (can('bon.generate')): ?><a class="btn btn-sm btn-primary" href="<?= e(url('bon-designer/batch', ['series' => $s['id']])) ?>"><i class="bi bi-lightning-charge"></i> <?= e(t('bd.generate')) ?></a><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if (!$series): ?><div class="list-group-item text-body-secondary"><?= e(t('bd.no_series')) ?></div><?php endif; ?>
      </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-header fw-semibold"><i class="bi bi-building"></i> <?= e(t('bd.company')) ?></div>
      <div class="card-body d-flex gap-3 align-items-center">
        <div class="bd-logo-box"><?php if ($company['logo'] !== ''): ?><img src="<?= e(asset($company['logo'])) ?>" alt=""><?php else: ?><i class="bi bi-image"></i><?php endif; ?></div>
        <div class="small"><div class="fw-bold fs-6"><?= e($company['name'] ?: '—') ?></div><div><?= e($company['activity']) ?></div>
          <div class="text-body-secondary"><?= e(trim($company['address'] . ' ' . $company['city'])) ?></div>
          <div class="text-body-secondary">ICE <?= e($company['ice'] ?: '—') ?> · RC <?= e($company['rc'] ?: '—') ?></div>
          <div class="mt-1"><span class="bd-swatch" style="background:<?= e($company['brand']) ?>"></span><span class="bd-swatch" style="background:<?= e($company['brand2']) ?>"></span></div></div>
      </div>
      <?php if (can('bon.settings')): ?><div class="card-footer"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('bon-designer/company')) ?>"><i class="bi bi-pencil"></i> <?= e(t('bd.edit')) ?></a></div><?php endif; ?></div>
  </div>
  <div class="col-lg-7">
    <div class="card"><div class="card-header fw-semibold"><i class="bi bi-clock-history"></i> <?= e(t('bd.recent_generations')) ?></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th><?= e(t('bd.numbers')) ?></th><th><?= e(t('bd.template')) ?></th><th class="text-end"><?= e(t('bd.forms')) ?></th><th class="text-end"><?= e(t('bd.pages_a5')) ?></th><th></th></tr></thead><tbody>
        <?php foreach ($logs as $l): ?>
          <tr><td><span class="bd-num"><?= e($l['first_number']) ?></span><?php if ($l['first_number'] !== $l['last_number']): ?> → <span class="bd-num"><?= e($l['last_number']) ?></span><?php endif; ?>
            <div class="small text-body-secondary"><?= e(date('d/m/Y H:i', strtotime((string) $l['created_at']))) ?> · <?= e((string) $l['full_name']) ?></div></td>
            <td class="small"><?= e($l['template_name']) ?></td><td class="text-end"><?= (int) $l['documents'] ?></td><td class="text-end"><?= (int) $l['pages'] ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('bon-designer/generations/' . $l['id'])) ?>"><i class="bi bi-printer"></i></a></td></tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="5" class="text-center text-body-secondary py-4"><?= e(t('bd.no_generation')) ?></td></tr><?php endif; ?>
      </tbody></table></div></div>
  </div>
  <div class="col-lg-5">
    <div class="card"><div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold"><i class="bi bi-vector-pen"></i> <?= e(t('bd.templates')) ?></span>
      <?php if (can('bon.design')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('bon-designer/templates')) ?>"><?= e(t('bd.library')) ?></a><?php endif; ?></div>
      <div class="list-group list-group-flush">
        <?php foreach ($templates as $tp): ?>
          <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="<?= e(can('bon.design') ? url('bon-designer/templates/' . $tp['id']) : url('bon-designer/fill', ['template' => $tp['id']])) ?>">
            <span><i class="bi bi-file-earmark-text text-primary"></i> <?= e($tp['name']) ?></span><small class="text-body-secondary">v<?= (int) $tp['version'] ?> · <?= (int) $tp['documents'] ?> <?= e(t('bd.forms')) ?></small></a>
        <?php endforeach; ?>
      </div></div>
  </div>
</div>
</div>
