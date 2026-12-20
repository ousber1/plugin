<?php
/** Suivi des BAT papeterie. @var array $waiting @var array $approved @var array $design */
$title = t('st.approvals');
$sub = t('st.approvals_sub');
$icon = 'bi-patch-check';
$actions = '<a class="btn btn-outline-secondary" href="' . e(url('proofs')) . '"><i class="bi bi-images"></i> ' . e(t('st.all_proofs')) . '</a>';
require __DIR__ . '/_head.php';
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="st-card"><h2><i class="bi bi-hourglass-split text-warning"></i> <?= e(t('st.status.waiting_approval')) ?> <span class="badge text-bg-warning"><?= count($waiting) ?></span></h2><?php $rows = $waiting; require __DIR__ . '/_rows.php'; ?></div>
<div class="st-card"><h2><i class="bi bi-patch-check text-primary"></i> <?= e(t('st.approved_to_order')) ?> <span class="badge text-bg-primary"><?= count($approved) ?></span></h2><?php $rows = $approved; require __DIR__ . '/_rows.php'; ?></div>
<div class="st-card"><h2><i class="bi bi-vector-pen"></i> <?= e(t('st.in_design_to_send')) ?> <span class="badge text-bg-info"><?= count($design) ?></span></h2><?php $rows = $design; require __DIR__ . '/_rows.php'; ?></div>
</div>
