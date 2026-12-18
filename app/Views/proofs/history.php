<?php
/** Historique des décisions client (registre chaîné) et des dérogations. Variables : $rows, $p, $overrides, $chain */
use App\Core\Lang;
use App\Core\Request;
?>
<div class="cp" dir="<?= e(Lang::dir()) ?>">
<?php \App\Core\View::partial('cp_head', ['icon' => 'bi-journal-check', 'title' => e(t('cp.menu.history')), 'sub' => e(t('cp.history_sub')), 'active' => 'history', 'back' => 'proofs/history']); ?>
<div class="alert <?= $chain['ok'] ? 'alert-success' : 'alert-danger' ?> d-flex gap-2 align-items-center py-2"><i class="bi <?= $chain['ok'] ? 'bi-shield-check' : 'bi-shield-x' ?> fs-5"></i>
  <div><?= e($chain['ok'] ? t('cp.registry_ok', ['n' => $chain['count']]) : t('cp.registry_broken', ['id' => $chain['broken_at']])) ?></div></div>
<form class="row g-2 mb-3" method="get" action="<?= e(url('proofs/history')) ?>">
  <div class="col-sm-6 col-lg-4"><input class="form-control" name="q" value="<?= e(Request::string('q')) ?>" placeholder="<?= e(t('cp.history_search')) ?>" aria-label="<?= e(t('cp.history_search')) ?>"></div>
  <div class="col-sm-4 col-lg-3"><select class="form-select" name="decision" aria-label="<?= e(t('cp.f.decision')) ?>"><option value=""><?= e(t('cp.filter.all_decisions')) ?></option>
    <?php foreach (['approved', 'changes_requested', 'rejected'] as $d): ?><option value="<?= $d ?>"<?= Request::string('decision') === $d ? ' selected' : '' ?>><?= e(t('cp.decision.' . $d)) ?></option><?php endforeach; ?></select></div>
  <div class="col-auto"><button class="btn btn-outline-primary"><i class="bi bi-funnel"></i> <?= e(t('cp.filter.apply')) ?></button></div>
</form>
<div class="card border-0 shadow-sm mb-4"><div class="table-responsive"><table class="table table-hover align-middle mb-0 small">
  <thead><tr><th><?= e(t('cp.f.date')) ?></th><th><?= e(t('cp.f.proof')) ?></th><th><?= e(t('cp.f.customer')) ?></th><th><?= e(t('cp.f.decision')) ?></th><th><?= e(t('cp.f.reviewer')) ?></th><th><?= e(t('cp.f.method')) ?></th><th>IP</th><th><?= e(t('cp.certificate')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td class="text-nowrap"><?= e(format_date($r['created_at'], true)) ?></td>
      <td><a href="<?= e(url('proofs/' . $r['proof_id'])) ?>"><?= e($r['number']) ?></a> · V<?= (int) $r['version_no'] ?><br><span class="text-body-secondary"><?= e(mb_strimwidth($r['title'], 0, 40, '…')) ?></span></td>
      <td><?= e($r['company_name'] ?: $r['customer_name']) ?></td>
      <td><span class="badge text-bg-<?= $r['decision'] === 'approved' ? 'success' : ($r['decision'] === 'rejected' ? 'danger' : 'warning') ?>"><?= e(t('cp.decision.' . $r['decision'])) ?></span></td>
      <td><?= e($r['reviewer_name']) ?><?php if ($r['reviewer_contact']): ?><br><span class="text-body-secondary"><?= e($r['reviewer_contact']) ?></span><?php endif; ?></td>
      <td><?= e(t('cp.method.' . $r['method'])) ?></td>
      <td class="font-monospace"><?= e($r['ip'] ?: '—') ?></td>
      <td><?php if ($r['certificate_no']): ?><a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="<?= e(url('proofs/' . $r['proof_id'] . '/certificate/' . $r['id'])) ?>"><i class="bi bi-file-earmark-pdf"></i> <?= e($r['certificate_no']) ?></a><?php else: ?>—<?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-body-secondary py-4"><?= e(t('cp.none')) ?></td></tr><?php endif; ?>
  </tbody></table></div></div>
<?php \App\Core\View::partial('pagination', ['p' => $p]); ?>
<h2 class="h5 fw-bold mt-4"><i class="bi bi-shield-exclamation text-warning"></i> <?= e(t('cp.overrides')) ?></h2>
<div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0 small">
  <thead><tr><th><?= e(t('cp.f.date')) ?></th><th><?= e(t('cp.f.proof')) ?></th><th><?= e(t('cp.f.version')) ?></th><th><?= e(t('cp.f.manager')) ?></th><th><?= e(t('cp.reason')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($overrides as $o): ?>
    <tr><td class="text-nowrap"><?= e(format_date($o['override_at'], true)) ?></td><td><a href="<?= e(url('proofs/' . $o['id'])) ?>"><?= e($o['number']) ?></a> — <?= e(mb_strimwidth($o['title'], 0, 40, '…')) ?></td>
      <td>V<?= (int) $o['version_no'] ?></td><td><?= e($o['full_name']) ?></td><td><?= e($o['override_reason']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$overrides): ?><tr><td colspan="5" class="text-center text-body-secondary py-3"><?= e(t('cp.none')) ?></td></tr><?php endif; ?>
  </tbody></table></div></div>
</div>
