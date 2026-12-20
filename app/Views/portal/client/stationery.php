<?php
/**
 * Espace client — papeterie : modèles autorisés, mes créations (BAT, recommande), mes demandes, demande sur mesure.
 * @var array $templates @var array $designs @var array $requests @var array $perm @var array $types @var array $profiles @var string $tab
 */
$ar = \App\Core\Lang::dir() === 'rtl';
$nm = static fn(array $r, string $k = 'name') => $ar && !empty($r[$k . '_ar']) ? $r[$k . '_ar'] : $r[$k];
$tabs = ['templates' => 'bi-collection', 'designs' => 'bi-files', 'requests' => 'bi-inbox'] + ($perm['can_custom'] ? ['custom' => 'bi-magic'] : []);
$tab = isset($tabs[$tab]) ? $tab : 'templates';
$st = ['draft' => 'secondary', 'design' => 'info', 'waiting_info' => 'warning', 'waiting_approval' => 'warning', 'approved' => 'primary',
    'ready' => 'primary', 'printing' => 'primary', 'finishing' => 'primary', 'quality_control' => 'primary', 'ready_delivery' => 'success', 'delivered' => 'success'];
$rq = ['submitted' => 'warning', 'in_design' => 'info', 'converted' => 'success', 'cancelled' => 'secondary'];
?>
<div class="op-title"><div><h1><i class="bi bi-journal-bookmark"></i> <?= e(t('st.c.title')) ?></h1><p><?= e(t('st.c.sub')) ?></p></div></div>
<div class="op-chips"><?php foreach ($tabs as $k => $ic): ?><a class="<?= $tab === $k ? 'active' : '' ?>" href="<?= e(url('client/papeterie', ['tab' => $k])) ?>"><i class="bi <?= $ic ?>"></i> <?= e(t('st.c.tab.' . $k)) ?></a><?php endforeach; ?></div>

<?php if ($tab === 'templates'): ?>
  <?php if (!$perm['can_order']): ?><div class="op-card op-empty"><i class="bi bi-lock"></i><?= e(t('st.c.no_order_right')) ?></div>
  <?php elseif (!$templates): ?><div class="op-card op-empty"><i class="bi bi-collection"></i><?= e(t('st.c.no_templates')) ?></div>
  <?php else: ?><div class="row g-3"><?php foreach ($templates as $tp): ?>
    <div class="col-6 col-md-4 col-xl-3"><a class="op-card d-block h-100 text-decoration-none text-body" href="<?= e(url('client/papeterie/t/' . $tp['id'])) ?>">
      <div class="ratio mb-2 border rounded bg-white overflow-hidden" style="--bs-aspect-ratio:<?= round(100 * (float) $tp['height_mm'] / max(1, (float) $tp['width_mm']), 2) ?>%"><img loading="lazy" src="<?= e(url('client/papeterie/t/' . $tp['id'] . '/preview')) ?>" alt="" style="object-fit:contain"></div>
      <div class="fw-bold small"><?= e($nm($tp)) ?></div><div class="small text-body-secondary"><?= e($nm($tp, 'type_name')) ?> · <?= e(rtrim(rtrim((string) $tp['width_mm'], '0'), '.') . '×' . rtrim(rtrim((string) $tp['height_mm'], '0'), '.')) ?> mm</div></a></div>
  <?php endforeach; ?></div><?php endif; ?>

<?php elseif ($tab === 'designs'): ?>
  <?php if (!$designs): ?><div class="op-card op-empty"><i class="bi bi-files"></i><?= e(t('st.c.no_designs')) ?></div><?php endif; ?>
  <?php foreach ($designs as $d): ?><div class="op-card d-flex flex-wrap gap-2 align-items-center">
    <div class="flex-grow-1"><div class="fw-bold"><?= e($d['title']) ?> <span class="badge text-bg-<?= $st[$d['status']] ?? 'light' ?>"><?= e(t('st.status.' . $d['status'])) ?></span></div>
      <div class="small text-body-secondary"><span dir="ltr"><?= e($d['number']) ?></span> · <?= e($nm($d, 'type_name')) ?> · <?= e(t('st.c.qty_n', ['n' => number_format((int) $d['quantity'], 0, ',', ' ')])) ?><?= $d['sales_order_number'] ? ' · ' . e(t('st.c.order_n', ['n' => $d['sales_order_number']])) : '' ?></div></div>
    <?php if ($d['proof_id'] && in_array($d['status'], ['waiting_approval', 'approved'], true)): ?><form method="post" action="<?= e(url('client/papeterie/designs/' . $d['id'] . '/proof')) ?>" target="_blank"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary"><i class="bi bi-patch-check"></i> <?= e(t('st.c.view_proof')) ?></button></form><?php endif; ?>
    <?php if ($perm['can_reorder'] && in_array($d['status'], \App\Services\Stationery\StationeryPortal::REORDERABLE, true)): ?>
      <form method="post" action="<?= e(url('client/papeterie/request')) ?>" class="d-flex gap-1" onsubmit="return confirm(<?= e(json_encode(t('st.c.reorder_confirm'))) ?>)"><?= csrf_field() ?>
        <input type="hidden" name="kind" value="reorder"><input type="hidden" name="design_id" value="<?= (int) $d['id'] ?>">
        <input class="form-control form-control-sm" type="number" name="quantity" min="1" value="<?= (int) $d['quantity'] ?>" style="width:90px" aria-label="<?= e(t('st.qty')) ?>">
        <button class="btn btn-sm op-btn-brand"><i class="bi bi-arrow-repeat"></i> <?= e(t('st.c.reorder')) ?></button></form><?php endif; ?>
  </div><?php endforeach; ?>

<?php elseif ($tab === 'requests'): ?>
  <?php if (!$requests): ?><div class="op-card op-empty"><i class="bi bi-inbox"></i><?= e(t('st.no_requests')) ?></div><?php endif; ?>
  <?php foreach ($requests as $r): ?><div class="op-card d-flex flex-wrap gap-2 align-items-center">
    <div class="flex-grow-1"><div class="fw-bold"><span dir="ltr"><?= e($r['number']) ?></span> <span class="badge text-bg-<?= $rq[$r['status']] ?>"><?= e(t('st.req.' . $r['status'])) ?></span></div>
      <div class="small text-body-secondary"><?= e(t('st.kind.' . $r['kind'])) ?> · <?= e((string) ($r['template_name'] ?: $r['type_name'] ?: $r['design_number'])) ?> · <?= e(t('st.c.qty_n', ['n' => number_format((int) $r['quantity'], 0, ',', ' ')])) ?> · <?= e(format_date($r['created_at'], true)) ?></div>
      <?php if ($r['design_number']): ?><div class="small"><?= e(t('st.c.design_ref', ['n' => $r['design_number']])) ?><?= $r['design_status'] ? ' — ' . e(t('st.status.' . $r['design_status'])) : '' ?></div><?php endif; ?></div>
    <?php if ($r['status'] === 'submitted'): ?><form method="post" action="<?= e(url('client/papeterie/requests/' . $r['id'] . '/cancel')) ?>" onsubmit="return confirm(<?= e(json_encode(t('st.cancel_confirm'))) ?>)"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-x"></i> <?= e(t('st.cancel_request')) ?></button></form><?php endif; ?>
  </div><?php endforeach; ?>

<?php else: ?>
  <form class="op-card" method="post" enctype="multipart/form-data" action="<?= e(url('client/papeterie/request')) ?>"><?= csrf_field() ?><input type="hidden" name="kind" value="custom">
    <h2><i class="bi bi-magic"></i> <?= e(t('st.c.custom_title')) ?></h2><p class="small text-body-secondary"><?= e(t('st.c.custom_help')) ?></p>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label"><?= e(t('st.document')) ?> *</label><select class="form-select" name="document_type_id" required><option value=""></option><?php foreach ($types as $ty): ?><option value="<?= (int) $ty['id'] ?>"><?= e($nm($ty)) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><label class="form-label"><?= e(t('st.qty')) ?> *</label><input class="form-control" type="number" name="quantity" min="1" value="500" required></div>
      <?php if ($profiles): ?><div class="col-md-3"><label class="form-label"><?= e(t('st.profile')) ?></label><select class="form-select" name="profile_id"><?php foreach ($profiles as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['label']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <div class="col-md-6"><label class="form-label"><?= e(t('st.logo')) ?></label><input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp"><div class="form-text"><?= e(t('st.logo_help')) ?></div></div>
      <div class="col-12"><label class="form-label"><?= e(t('st.c.brief')) ?> *</label><textarea class="form-control" name="notes" rows="5" maxlength="2000" required placeholder="<?= e(t('st.c.brief_ph')) ?>"></textarea></div>
    </div>
    <button class="btn op-btn-brand mt-3"><i class="bi bi-send"></i> <?= e(t('st.c.send')) ?></button>
  </form>
<?php endif; ?>
