<?php
/** Portail B2B — demandes papeterie des clients. @var array $rows @var string $status @var bool $enabled @var array $customers */
$title = t('st.portal');
$sub = t('st.portal_sub');
$icon = 'bi-buildings';
require __DIR__ . '/_head.php';
$badge = ['submitted' => 'warning', 'in_design' => 'info', 'converted' => 'success', 'cancelled' => 'secondary'];
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<?php if (!$enabled): ?><div class="alert alert-warning"><i class="bi bi-toggle-off"></i> <?= e(t('st.portal_disabled')) ?> <?php if (can('stationery.templates.manage')): ?><a href="<?= e(url('stationery/settings')) ?>"><?= e(t('st.settings')) ?></a><?php endif; ?></div><?php endif; ?>
<div class="row g-3">
<div class="col-xl-8">
  <div class="btn-group btn-group-sm mb-2 flex-wrap">
    <a class="btn btn-outline-secondary <?= $status === '' ? 'active' : '' ?>" href="<?= e(url('stationery/portal')) ?>"><?= e(t('st.all')) ?></a>
    <?php foreach (array_keys($badge) as $s): ?><a class="btn btn-outline-secondary <?= $status === $s ? 'active' : '' ?>" href="<?= e(url('stationery/portal', ['status' => $s])) ?>"><?= e(t('st.req.' . $s)) ?></a><?php endforeach; ?>
  </div>
  <div class="st-card p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th><?= e(t('st.number')) ?></th><th><?= e(t('st.customer')) ?></th><th><?= e(t('st.request_kind')) ?></th><th><?= e(t('st.document')) ?></th><th class="text-end"><?= e(t('st.qty')) ?></th><th><?= e(t('st.status_label')) ?></th><th><?= e(t('st.date')) ?></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <td><a class="st-num fw-semibold" href="<?= e(url('stationery/portal/requests/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td><td><?= e($r['customer_name']) ?></td>
      <td><?= e(t('st.kind.' . $r['kind'])) ?></td><td class="small"><?= e((string) ($r['template_name'] ?: $r['type_name'] ?: $r['design_number'])) ?></td>
      <td class="text-end"><?= number_format((int) $r['quantity'], 0, ',', ' ') ?></td><td><span class="badge text-bg-<?= $badge[$r['status']] ?>"><?= e(t('st.req.' . $r['status'])) ?></span></td>
      <td class="small"><?= e(format_date($r['created_at'], true)) ?></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7"><div class="st-empty"><i class="bi bi-inbox"></i><?= e(t('st.no_requests')) ?></div></td></tr><?php endif; ?>
    </tbody></table></div></div>
</div>
<div class="col-xl-4"><div class="st-card"><h2><i class="bi bi-people"></i> <?= e(t('st.portal_customers')) ?></h2>
  <?php foreach ($customers as $c): ?><div class="d-flex justify-content-between small border-bottom py-1"><a href="<?= e(url('stationery/profiles', ['q' => $c['name']])) ?>"><?= e($c['name']) ?></a><span class="text-body-secondary"><?= (int) $c['accounts'] ?> <i class="bi bi-person"></i> · <?= (int) $c['designs'] ?> <i class="bi bi-file-earmark"></i></span></div><?php endforeach; ?>
  <?php if (!$customers): ?><div class="small text-body-secondary"><?= e(t('st.none')) ?></div><?php endif; ?>
  <p class="small text-body-secondary mt-2 mb-0"><?= e(t('st.portal_rights_help')) ?></p></div></div>
</div>
</div>
