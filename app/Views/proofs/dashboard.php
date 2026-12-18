<?php
/** Tableau de bord des BAT. @var array $stats @var array $attention @var array $waiting @var array $overdue @var array $recentApprovals */
use App\Core\Lang;

$kpis = [
    ['total', 'list', [], '--bs-secondary'], ['waiting', 'waiting', ['status' => 'waiting'], '--bs-primary'],
    ['viewed_pending', 'list', ['status' => 'under_review'], '--bs-info'], ['changes_requested', 'list', ['status' => 'changes_requested'], '--bs-warning'],
    ['revision_in_progress', 'list', ['status' => 'revision_in_progress'], '--bs-info'], ['approved', 'list', ['status' => 'approved'], '--bs-success'],
    ['rejected', 'list', ['status' => 'rejected'], '--bs-danger'], ['expired', 'list', ['status' => 'expired'], '--bs-dark'],
];
?>
<div class="cp" dir="<?= e(Lang::dir()) ?>">
<?php \App\Core\View::partial('cp_head', ['icon' => 'bi-patch-check', 'title' => e(t('cp.title')), 'sub' => e(t('cp.subtitle')), 'active' => 'dashboard', 'back' => 'proofs',
    'actions' => can('proofs.manage') ? '<a class="btn btn-primary" href="' . e(url('proofs/create')) . '"><i class="bi bi-plus-lg"></i> ' . e(t('cp.menu.create')) . '</a>' : '']); ?>

<section class="cp-hero">
  <div>
    <h2><?= e(t('cp.hero_title')) ?></h2>
    <p class="text-body-secondary small mb-2"><?= e(t('cp.hero_text')) ?></p>
    <div class="cp-flow">
      <span><i class="bi bi-cloud-arrow-up"></i> <?= e(t('cp.flow.upload')) ?></span><i class="bi bi-chevron-right"></i>
      <span><i class="bi bi-send"></i> <?= e(t('cp.flow.send')) ?></span><i class="bi bi-chevron-right"></i>
      <span><i class="bi bi-chat-square-text"></i> <?= e(t('cp.flow.review')) ?></span><i class="bi bi-chevron-right"></i>
      <span><i class="bi bi-patch-check"></i> <?= e(t('cp.flow.approve')) ?></span><i class="bi bi-chevron-right"></i>
      <span><i class="bi bi-printer"></i> <?= e(t('cp.flow.production')) ?></span>
    </div>
  </div>
  <div class="cp-stamp" aria-hidden="true"><div><b>BAT</b><?= e(t('cp.stamp')) ?></div></div>
</section>

<div class="cp-kpis">
  <?php foreach ($kpis as [$k, $menu, $q, $color]): ?>
    <a href="<?= e(url('proofs/list', $q)) ?>" style="--k: var(<?= $color ?>)"><b><?= (int) ($stats[$k] ?? 0) ?></b><small><?= e(t('cp.kpi.' . $k)) ?></small></a>
  <?php endforeach; ?>
</div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="cp-panel p-3 h-100"><div class="small text-body-secondary"><?= e(t('cp.kpi.overdue')) ?></div><div class="fs-3 fw-bold <?= $stats['overdue'] ? 'text-danger' : '' ?>"><?= (int) $stats['overdue'] ?></div></div></div>
  <div class="col-md-4"><div class="cp-panel p-3 h-100"><div class="small text-body-secondary"><?= e(t('cp.kpi.avg_hours')) ?></div><div class="fs-3 fw-bold"><?= $stats['avg_hours'] ? e(number_format($stats['avg_hours'], 1, ',', ' ')) . ' h' : '—' ?></div></div></div>
  <div class="col-md-4"><div class="cp-panel p-3 h-100"><div class="small text-body-secondary"><?= e(t('cp.kpi.approval_rate')) ?></div><div class="fs-3 fw-bold"><?php $dec = $stats['approved'] + $stats['rejected']; echo $dec ? (int) round($stats['approved'] * 100 / $dec) . ' %' : '—'; ?></div></div></div>
</div>

<?php foreach ([['attention', 'cp.dash.attention', 'bi-pencil-square', ['status' => 'revisions']], ['waiting', 'cp.dash.waiting', 'bi-hourglass-split', ['status' => 'waiting']], ['overdue', 'cp.dash.overdue', 'bi-alarm', ['deadline' => 'overdue']]] as [$var, $label, $ic, $q]): if (!$$var) { continue; } ?>
  <div class="d-flex justify-content-between align-items-center mt-4 mb-2"><h2 class="h6 fw-bold mb-0"><i class="bi <?= $ic ?>"></i> <?= e(t($label)) ?></h2><a class="small" href="<?= e(url('proofs/list', $q)) ?>"><?= e(t('cp.see_all')) ?></a></div>
  <div class="cp-grid"><?php foreach ($$var as $r) { \App\Core\View::partial('cp_card', ['r' => $r]); } ?></div>
<?php endforeach; ?>
<?php if (!$attention && !$waiting && !$overdue): ?>
  <div class="cp-panel p-4 text-center text-body-secondary mt-3"><i class="bi bi-inbox fs-1 d-block mb-2"></i><?= e(t('cp.dash.empty')) ?></div>
<?php endif; ?>

<h2 class="h6 fw-bold mt-4 mb-2"><i class="bi bi-journal-check"></i> <?= e(t('cp.dash.decisions')) ?></h2>
<div class="cp-panel"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
  <thead><tr><th><?= e(t('cp.f.date')) ?></th><th><?= e(t('cp.f.number')) ?></th><th><?= e(t('cp.f.project')) ?></th><th><?= e(t('cp.f.version')) ?></th><th><?= e(t('cp.f.decision')) ?></th><th><?= e(t('cp.f.reviewer')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($recentApprovals as $a): ?>
    <tr><td class="small text-nowrap"><?= e(format_date($a['created_at'], true)) ?></td><td><a href="<?= e(url('proofs/' . $a['proof_id'])) ?>"><?= e($a['number']) ?></a></td><td class="text-truncate" style="max-width: 16rem"><?= e($a['title']) ?></td>
      <td>V<?= (int) $a['version_no'] ?></td><td><span class="badge text-bg-<?= $a['decision'] === 'approved' ? 'success' : ($a['decision'] === 'rejected' ? 'danger' : 'warning') ?>"><?= e(t('cp.decision.' . $a['decision'])) ?></span></td>
      <td><?= e($a['reviewer_name']) ?></td>
      <td class="text-end"><?php if ($a['certificate_no']): ?><a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="<?= e(url('proofs/' . $a['proof_id'] . '/certificate/' . $a['id'])) ?>"><i class="bi bi-award"></i> <?= e($a['certificate_no']) ?></a><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$recentApprovals): ?><tr><td colspan="7" class="text-center text-body-secondary py-3"><?= e(t('cp.none')) ?></td></tr><?php endif; ?>
  </tbody></table></div></div>
</div>
