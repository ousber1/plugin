<?php
/** Utilisation & coûts IA, budgets et limites. Variables : $from, $to, $rows, $totals, $budget, $recent, $settings */
use App\Core\Lang;
$tabs = ['provider' => 'ai.usage.by_provider', 'operation' => 'ai.usage.by_operation', 'user' => 'ai.usage.by_user', 'customer' => 'ai.usage.by_customer', 'project' => 'ai.usage.by_project', 'day' => 'ai.usage.by_day'];
$pct = static fn ($v, $l) => $l > 0 ? min(100, round($v / $l * 100)) : 0;
?>
<div class="ai-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php \App\Core\View::partial('ai_head', ['icon' => 'bi-speedometer2', 'title' => t('ai.menu.usage'), 'sub' => t('ai.usage.sub'), 'back' => 'ai/usage']); ?>
<form class="card card-body mb-3" method="get" action="<?= e(url('ai/usage')) ?>"><?= route_field('ai/usage') ?>
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3"><label class="form-label small" for="uf"><?= e(t('ai.from')) ?></label><input class="form-control" type="date" id="uf" name="from" value="<?= e($from) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label small" for="ut"><?= e(t('ai.to')) ?></label><input class="form-control" type="date" id="ut" name="to" value="<?= e($to) ?>"></div>
    <div class="col-6 col-md-3 d-grid"><button class="btn btn-outline-dark"><i class="bi bi-funnel"></i> <?= e(t('ai.filter')) ?></button></div>
    <?php if (can('data.export')): ?><div class="col-6 col-md-3 d-grid"><a class="btn btn-outline-secondary" href="<?= e(url('ai/usage', ['from' => $from, 'to' => $to, 'export' => 'csv'])) ?>"><i class="bi bi-filetype-csv"></i> CSV</a></div><?php endif; ?>
  </div>
</form>
<div class="row g-3 mb-3">
  <?php foreach ([['ai.usage.calls', (int) $totals['calls'], (int) $totals['ok'] . ' ' . t('ai.ok')], ['ai.usage.images', (int) $totals['images'], ''],
      ['ai.usage.cost_mad', money((float) $totals['mad']), t('ai.usage.est_usd', ['v' => number_fr((float) $totals['est'], 4)])],
      ['ai.usage.actual', (int) $totals['with_actual'] . ' / ' . (int) $totals['calls'], t('ai.usage.actual_help')]] as [$k, $v, $s]): ?>
    <div class="col-6 col-lg-3"><div class="card card-body h-100"><div class="small text-body-secondary"><?= e(t($k)) ?></div><div class="fs-4 fw-bold"><?= e((string) $v) ?></div><div class="small text-body-secondary"><?= e($s) ?></div></div></div>
  <?php endforeach; ?>
</div>
<div class="row g-3">
  <div class="col-xl-8 vstack gap-3">
    <div class="card"><div class="card-header"><ul class="nav nav-tabs card-header-tabs" role="tablist">
      <?php $first = true; foreach ($tabs as $k => $lbl): ?><li class="nav-item" role="presentation"><button class="nav-link<?= $first ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#ut-<?= e($k) ?>" type="button" role="tab"><?= e(t($lbl)) ?></button></li><?php $first = false; endforeach; ?>
    </ul></div>
    <div class="tab-content">
      <?php $first = true; foreach ($tabs as $k => $lbl): ?>
      <div class="tab-pane<?= $first ? ' show active' : '' ?>" id="ut-<?= e($k) ?>" role="tabpanel"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th><?= e(t($lbl)) ?></th><th class="text-end"><?= e(t('ai.usage.calls')) ?></th><th class="text-end"><?= e(t('ai.ok')) ?></th><th class="text-end"><?= e(t('ai.usage.images')) ?></th><th class="text-end"><?= e(t('ai.usage.tokens')) ?></th><th class="text-end">USD</th><th class="text-end">MAD</th></tr></thead>
        <tbody><?php if (!$rows[$k]): ?><tr><td colspan="7" class="text-center text-body-secondary py-3"><?= e(t('ai.usage.empty')) ?></td></tr><?php endif; ?>
        <?php foreach ($rows[$k] as $r): ?><tr><td><?= e($k === 'operation' ? t('ai.op.' . $r['k']) : (string) $r['k']) ?></td><td class="text-end"><?= (int) $r['calls'] ?></td><td class="text-end"><?= (int) $r['ok'] ?></td><td class="text-end"><?= (int) $r['images'] ?></td>
          <td class="text-end small"><?= number_fr((float) $r['tin'], 0) ?> / <?= number_fr((float) $r['tout'], 0) ?></td>
          <td class="text-end small"><?= e(number_fr((float) ($r['actual'] ?? 0) ?: (float) $r['est'], 4)) ?></td><td class="text-end"><?= e(money((float) $r['mad'])) ?></td></tr><?php endforeach; ?></tbody>
      </table></div></div>
      <?php $first = false; endforeach; ?>
    </div></div>
    <div class="card"><div class="card-header"><h2 class="h6 fw-bold mb-0"><?= e(t('ai.usage.recent')) ?></h2></div><div class="table-responsive"><table class="table table-sm align-middle mb-0 small">
      <thead><tr><th><?= e(t('ai.date')) ?></th><th><?= e(t('ai.provider')) ?></th><th><?= e(t('ai.operation')) ?></th><th><?= e(t('ai.user')) ?></th><th><?= e(t('ai.project')) ?></th><th class="text-end">MAD</th><th></th></tr></thead>
      <tbody><?php foreach ($recent as $r): ?><tr><td class="text-nowrap"><?= e(format_date($r['created_at'], true)) ?></td><td><?= e($r['provider_code']) ?> · <?= e($r['model']) ?></td><td><?= e(t('ai.op.' . $r['operation'])) ?></td>
        <td><?= e($r['user_name'] ?? '—') ?></td><td><?= $r['project_id'] ? '<a href="' . e(url('ai/projects/' . $r['project_id'])) . '">' . e($r['project']) . '</a>' : '—' ?></td><td class="text-end"><?= e(money((float) $r['cost_mad'])) ?></td>
        <td><?= $r['success'] ? '<i class="bi bi-check-circle text-success"></i>' : '<i class="bi bi-x-circle text-danger" title="' . e((string) $r['error_code']) . '"></i>' ?></td></tr><?php endforeach; ?></tbody>
    </table></div></div>
  </div>
  <div class="col-xl-4 vstack gap-3">
    <div class="card card-body">
      <h2 class="h6 fw-bold mb-2"><?= e(t('ai.home.budget')) ?></h2>
      <div class="small d-flex justify-content-between"><span><?= e(t('ai.usage.today')) ?></span><span><?= e(money($budget['day'])) ?> / <?= e(money($budget['day_limit'])) ?></span></div>
      <div class="progress mb-2" style="height:6px" role="progressbar" aria-label="<?= e(t('ai.usage.today')) ?>" aria-valuenow="<?= $pct($budget['day'], $budget['day_limit']) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-dark" style="width:<?= $pct($budget['day'], $budget['day_limit']) ?>%"></div></div>
      <div class="small d-flex justify-content-between"><span><?= e(t('ai.usage.month')) ?></span><span><?= e(money($budget['month'])) ?> / <?= e(money($budget['month_limit'])) ?></span></div>
      <div class="progress" style="height:6px" role="progressbar" aria-label="<?= e(t('ai.usage.month')) ?>" aria-valuenow="<?= $pct($budget['month'], $budget['month_limit']) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-dark" style="width:<?= $pct($budget['month'], $budget['month_limit']) ?>%"></div></div>
    </div>
    <form class="card card-body row g-2 mx-0" method="post" action="<?= e(url('ai/usage/budgets')) ?>"><?= csrf_field() ?>
      <h2 class="h6 fw-bold mb-1"><i class="bi bi-sliders"></i> <?= e(t('ai.usage.settings')) ?></h2>
      <?php foreach (['ai_daily_budget_mad' => ['MAD', '1'], 'ai_monthly_budget_mad' => ['MAD', '1'], 'ai_user_daily_jobs' => ['', '1'], 'ai_usd_rate' => ['MAD/USD', '0.01'],
          'ai_margin_pct' => ['%', '1'], 'ai_customer_price_mad' => ['MAD', '0.5'], 'ai_min_dpi' => ['dpi', '1'], 'ai_max_upload_mb' => ['Mo', '1'], 'ai_retention_days' => [t('ai.days'), '1']] as $k => [$u, $st]): ?>
        <div class="col-12"><label class="form-label small mb-0" for="b_<?= e($k) ?>"><?= e(t('ai.set.' . $k)) ?></label>
          <div class="input-group input-group-sm"><input class="form-control" type="number" step="<?= e($st) ?>" min="0" id="b_<?= e($k) ?>" name="<?= e($k) ?>" value="<?= e((string) $settings[$k]) ?>"><?php if ($u): ?><span class="input-group-text"><?= e($u) ?></span><?php endif; ?></div></div>
      <?php endforeach; ?>
      <div class="col-12"><label class="form-label small mb-0" for="b_wm"><?= e(t('ai.set.ai_watermark')) ?></label><input class="form-control form-control-sm" id="b_wm" name="ai_watermark" maxlength="60" value="<?= e((string) $settings['ai_watermark']) ?>"></div>
      <div class="form-text"><?= e(t('ai.usage.settings_help')) ?></div>
      <div class="col-12 d-grid"><button class="btn btn-sm btn-dark"><?= e(t('ai.save')) ?></button></div>
    </form>
  </div>
</div>
</div>
