<?php
/** Demandes en ligne. @var array $rows @var \App\Core\Paginator $p @var string $status @var string $q @var array $groups */
use App\Services\Portal\Portal;
?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => t('op.admin.requests'), 'active' => 'requests']); ?>
<form class="d-flex flex-wrap gap-2 mb-3" method="get" action="<?= e(url('portal/requests')) ?>">
  <div class="btn-group btn-group-sm flex-wrap" role="group">
    <a class="btn btn-outline-secondary <?= $status === '' ? 'active' : '' ?>" href="<?= e(url('portal/requests', ['q' => $q])) ?>"><?= e(t('op.all')) ?></a>
    <?php foreach ($groups as $g): ?><a class="btn btn-outline-secondary <?= $status === $g ? 'active' : '' ?>" href="<?= e(url('portal/requests', ['status' => $g, 'q' => $q])) ?>"><?= e(t('op.grp.' . $g)) ?></a><?php endforeach; ?>
  </div>
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <input class="form-control form-control-sm ms-auto" style="max-width:18rem" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('op.admin.search_ph')) ?>" aria-label="<?= e(t('op.search')) ?>">
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead class="small"><tr><th><?= e(t('op.request')) ?></th><th><?= e(t('op.customer')) ?></th><th><?= e(t('op.status')) ?></th><th class="text-end"><?= e(t('op.amount')) ?></th><th><?= e(t('op.admin.assigned')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a class="fw-semibold" href="<?= e(url('portal/requests/' . $r['id'])) ?>"><?= e($r['number']) ?></a>
        <div class="small text-body-secondary text-truncate" style="max-width:18rem"><?= e($r['title']) ?></div>
        <div class="small text-body-secondary"><?= e(format_date($r['created_at'], true)) ?><?= $r['desired_date'] ? ' · <i class="bi bi-calendar-event"></i> ' . e(format_date($r['desired_date'])) : '' ?></div></td>
      <td class="small"><?= e($r['company_name'] ?: $r['full_name']) ?><div class="text-body-secondary" dir="ltr"><?= e($r['phone']) ?></div></td>
      <td><span class="badge text-bg-<?= Portal::color($r['status']) ?>"><?= e(Portal::label($r['status'])) ?></span>
        <?php if ((int) $r['needs_design']): ?><span class="badge text-bg-light border"><i class="bi bi-brush"></i> <?= e(t('op.needs_design')) ?></span><?php endif; ?></td>
      <td class="text-end text-nowrap small"><?php if ($r['quote_total'] !== null): ?><b><?= e(money((float) $r['quote_total'])) ?></b><div class="text-body-secondary"><?= e($r['quote_number']) ?></div><?php else: ?>≈ <?= e(money((float) $r['estimate_ttc'])) ?><?php endif; ?></td>
      <td class="small"><?= e($r['assigned_name'] ?: '—') ?></td>
      <td class="text-end text-nowrap"><?php if ($r['unread']): ?><span class="badge text-bg-danger" title="<?= e(t('op.messages')) ?>"><i class="bi bi-chat-dots"></i> <?= (int) $r['unread'] ?></span><?php endif; ?>
        <span class="badge text-bg-light border"><i class="bi bi-paperclip"></i> <?= (int) $r['files'] ?></span></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-body-secondary py-5"><i class="bi bi-inbox fs-2 d-block"></i><?= e(t('op.admin.no_requests')) ?></td></tr><?php endif; ?>
  </tbody></table></div></div>
<div class="mt-3"><?php \App\Core\View::partial('pagination', ['p' => $p]); ?></div>
</div>
