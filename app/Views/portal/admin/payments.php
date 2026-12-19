<?php /** Vérification des paiements déclarés. @var array $rows @var array $methods */
$map = ['transfer' => ['virement', 'transfer', 'bank'], 'cheque' => ['cheque', 'chèque', 'check'], 'cash' => ['cash', 'especes', 'espèces'], 'card' => ['card', 'carte', 'tpe']];
$pick = static function (string $method) use ($methods, $map): int {
    foreach ($methods as $m) { foreach ($map[$method] ?? [] as $w) { if (stripos($m['code'] . ' ' . $m['name'], $w) !== false) { return (int) $m['id']; } } }
    return (int) ($methods[0]['id'] ?? 0);
};
?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => t('op.admin.payments'), 'active' => 'payments']); ?>
<div class="alert alert-info small"><i class="bi bi-shield-check"></i> <?= e(t('op.admin.pay_rule')) ?></div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="small"><tr><th><?= e(t('op.date')) ?></th><th><?= e(t('op.request')) ?></th><th><?= e(t('op.method')) ?></th><th class="text-end"><?= e(t('op.amount')) ?></th><th><?= e(t('op.status')) ?></th><th style="min-width:22rem"><?= e(t('op.admin.verification')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p): ?>
    <tr>
      <td class="small text-nowrap"><?= e(format_date($p['created_at'], true)) ?></td>
      <td class="small"><a class="fw-semibold" href="<?= e(url('portal/requests/' . $p['request_id'], ['tab' => 'payment'])) ?>"><?= e($p['number']) ?></a><div><?= e($p['company_name'] ?: $p['full_name']) ?></div></td>
      <td class="small"><?= e(t('op.m.' . $p['method'])) ?><?= $p['reference'] ? '<div class="text-body-secondary">' . e($p['reference']) . '</div>' : '' ?><?= $p['customer_note'] ? '<div class="text-body-secondary fst-italic">' . e($p['customer_note']) . '</div>' : '' ?></td>
      <td class="text-end fw-bold text-nowrap"><?= e(money((float) $p['amount'])) ?></td>
      <td><span class="badge text-bg-<?= ['declared' => 'warning', 'confirmed' => 'success', 'rejected' => 'danger'][$p['status']] ?>"><?= e(t('op.ps.' . $p['status'])) ?></span><?= $p['reject_reason'] ? '<div class="small text-danger">' . e($p['reject_reason']) . '</div>' : '' ?></td>
      <td>
        <?php if ($p['proof_stored']): ?><a class="btn btn-sm btn-outline-secondary mb-1" target="_blank" rel="noopener" href="<?= e(url('portal/payments/' . $p['id'] . '/proof')) ?>"><i class="bi bi-receipt"></i> <?= e(t('op.admin.see_proof')) ?></a><?php elseif ($p['status'] === 'declared'): ?><span class="small text-warning-emphasis d-block mb-1"><i class="bi bi-exclamation-triangle"></i> <?= e(t('op.admin.no_proof_file')) ?></span><?php endif; ?>
        <?php if ($p['status'] === 'declared'): ?>
          <form class="d-flex flex-wrap gap-1 mb-1" method="post" action="<?= e(url('portal/payments/' . $p['id'] . '/confirm')) ?>"><?= csrf_field() ?>
            <select class="form-select form-select-sm w-auto" name="method_id" aria-label="<?= e(t('op.method')) ?>"><?php $sel = $pick((string) $p['method']); foreach ($methods as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $sel === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?></select>
            <input class="form-control form-control-sm w-auto" type="date" name="date" value="<?= date('Y-m-d') ?>" aria-label="<?= e(t('op.date')) ?>">
            <input class="form-control form-control-sm w-auto" name="reference" value="<?= e((string) $p['reference']) ?>" placeholder="<?= e(t('op.reference')) ?>" style="max-width:9rem">
            <button class="btn btn-sm btn-success" onclick="return confirm(<?= e(json_encode(t('op.admin.confirm_q', ['a' => money((float) $p['amount'])]))) ?>)"><i class="bi bi-check2"></i> <?= e(t('op.admin.confirm_received')) ?></button></form>
          <form class="d-flex gap-1" method="post" action="<?= e(url('portal/payments/' . $p['id'] . '/reject')) ?>"><?= csrf_field() ?>
            <input class="form-control form-control-sm" name="reason" required minlength="3" maxlength="255" placeholder="<?= e(t('op.admin.reject_reason')) ?>" aria-label="<?= e(t('op.admin.reject_reason')) ?>">
            <button class="btn btn-sm btn-outline-danger"><?= e(t('op.reject')) ?></button></form>
        <?php elseif ($p['payment_id']): ?><a class="small" href="<?= e(url('payments/' . $p['payment_id'])) ?>"><i class="bi bi-link-45deg"></i> <?= e(t('op.admin.pos_payment')) ?></a><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-body-secondary py-5"><i class="bi bi-wallet2 fs-2 d-block"></i><?= e(t('op.admin.no_payments')) ?></td></tr><?php endif; ?>
  </tbody></table></div></div>
</div>
