<?php /** Comptes du portail. @var array $rows @var array $customers @var \App\Core\Paginator $p @var string $q */ ?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => t('op.admin.customers'), 'active' => 'customers']); ?>
<div class="row g-3">
  <div class="col-lg-8">
    <form class="mb-2" method="get"><input class="form-control form-control-sm" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('op.admin.search_customers')) ?>" aria-label="<?= e(t('op.search')) ?>"></form>
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0 small">
      <thead><tr><th><?= e(t('op.customer')) ?></th><th><?= e(t('op.email')) ?></th><th><?= e(t('op.status')) ?></th><th class="text-center"><?= e(t('op.admin.orders')) ?></th><th><?= e(t('op.admin.last_login')) ?></th><th></th></tr></thead>
      <tbody><?php foreach ($rows as $c): ?><tr>
        <td><a href="<?= e(url('customers/' . $c['customer_id'])) ?>" class="fw-semibold"><?= e($c['company_name'] ?: $c['full_name']) ?></a><div class="text-body-secondary"><?= e($c['code']) ?> · <span dir="ltr"><?= e($c['phone']) ?></span></div></td>
        <td dir="ltr"><?= e($c['email']) ?><?= $c['email_verified_at'] ? ' <i class="bi bi-patch-check-fill text-success" title="' . e(t('op.admin.verified')) . '"></i>' : '' ?></td>
        <td><span class="badge text-bg-<?= ['active' => 'success', 'pending' => 'warning', 'disabled' => 'secondary'][$c['status']] ?>"><?= e(t('op.admin.account_' . $c['status'])) ?></span><?= $c['locked_until'] && strtotime($c['locked_until']) > time() ? ' <span class="badge text-bg-danger"><i class="bi bi-lock"></i></span>' : '' ?></td>
        <td class="text-center"><?= (int) $c['orders'] ?></td>
        <td class="text-nowrap"><?= $c['last_login_at'] ? e(format_date($c['last_login_at'], true)) : '—' ?></td>
        <td class="text-end"><form method="post" action="<?= e(url('portal/customers/' . $c['id'] . '/status')) ?>"><?= csrf_field() ?>
          <?php if ($c['status'] === 'disabled'): ?><input type="hidden" name="status" value="active"><button class="btn btn-sm btn-outline-success"><?= e(t('op.admin.enable')) ?></button>
          <?php else: ?><input type="hidden" name="status" value="disabled"><button class="btn btn-sm btn-outline-danger" onclick="return confirm(<?= e(json_encode(t('op.admin.disable_q'))) ?>)"><?= e(t('op.admin.disable')) ?></button><?php endif; ?></form></td>
      </tr><?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-body-secondary py-4"><?= e(t('op.admin.no_accounts')) ?></td></tr><?php endif; ?></tbody></table></div></div>
    <div class="mt-3"><?php \App\Core\View::partial('pagination', ['p' => $p]); ?></div>
  </div>
  <div class="col-lg-4">
    <form class="card" method="post" action="<?= e(url('portal/customers/invite')) ?>"><?= csrf_field() ?>
      <div class="card-header fw-semibold"><i class="bi bi-envelope-plus"></i> <?= e(t('op.admin.invite')) ?></div>
      <div class="card-body">
        <p class="small text-body-secondary"><?= e(t('op.admin.invite_help')) ?></p>
        <label class="form-label small" for="ic"><?= e(t('op.customer')) ?></label>
        <select class="form-select form-select-sm mb-2" id="ic" name="customer_id" required><option value=""></option><?php foreach ($customers as $c): ?><option value="<?= (int) $c['id'] ?>" data-email="<?= e((string) $c['email']) ?>"><?= e($c['code'] . ' — ' . ($c['company_name'] ?: $c['full_name'])) ?></option><?php endforeach; ?></select>
        <label class="form-label small" for="ie"><?= e(t('op.email')) ?></label><input class="form-control form-control-sm mb-2" type="email" id="ie" name="email" required maxlength="190">
        <button class="btn btn-primary btn-sm w-100"><?= e(t('op.admin.send_invite')) ?></button>
      </div>
    </form>
    <script>document.getElementById('ic').addEventListener('change', function () { var o = this.selectedOptions[0]; var em = document.getElementById('ie'); if (o && o.dataset.email && !em.value) em.value = o.dataset.email; });</script>
  </div>
</div>
</div>
