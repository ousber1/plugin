<?php
/** Profils hébergés. @var array $rows @var array $f @var array $customers */
$title = t('nfc.menu.profiles');
$sub = t('nfc.profiles_sub');
$icon = 'bi-person-badge';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
  <div class="col-lg-9">
    <form class="qr-card row g-2 align-items-end" method="get" action="<?= e(url('nfc/profiles')) ?>"><?= route_field('nfc/profiles') ?>
      <div class="col-sm-5"><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(t('nfc.search')) ?>"></div>
      <div class="col-sm-4"><select class="form-select form-select-sm" name="status"><option value=""><?= e(t('nfc.all')) ?></option><?php foreach (['draft', 'active', 'suspended', 'revoked'] as $s): ?><option value="<?= e($s) ?>"<?= $f['status'] === $s ? ' selected' : '' ?>><?= e(t('nfc.pstatus.' . $s)) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-3"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-funnel"></i> <?= e(t('nfc.filter')) ?></button></div>
    </form>
    <div class="qr-card"><div class="table-responsive"><table class="table table-hover align-middle qr-table mb-0">
      <thead><tr><th><?= e(t('nfc.number')) ?></th><th><?= e(t('nfc.full_name')) ?></th><th><?= e(t('nfc.customer')) ?></th><th><?= e(t('nfc.status')) ?></th><th><?= e(t('nfc.cards')) ?></th><th><?= e(t('nfc.visits_30')) ?></th><th></th></tr></thead><tbody>
      <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
      <?php foreach ($rows as $p): ?>
        <tr><td><a class="qr-num" href="<?= e(url('nfc/profiles/' . $p['id'])) ?>"><?= e($p['number']) ?></a></td><td><b><?= e($p['full_name']) ?></b><br><small class="text-secondary"><?= e(trim(($p['job_title'] ?? '') . ' · ' . ($p['company'] ?? ''), ' ·')) ?></small></td>
          <td><?= e($p['customer_name']) ?></td><td><?= nfc_badge('pstatus', $p['status']) ?><?= $p['suspension_requested_at'] && $p['status'] === 'active' ? ' <i class="bi bi-pause-circle text-warning" title="' . e(t('nfc.susp_requested')) . '"></i>' : '' ?></td>
          <td><?= (int) $p['cards'] ?></td><td><?= (int) $p['visits_30'] ?></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(url('nfc/profiles/' . $p['id'] . '/preview')) ?>"><i class="bi bi-phone"></i></a></td></tr>
      <?php endforeach; ?>
    </tbody></table></div></div>
  </div>
  <div class="col-lg-3">
    <div class="qr-card"><h2><i class="bi bi-plus-circle"></i> <?= e(t('nfc.new_profile')) ?></h2>
      <form method="post" action="<?= e(url('nfc/profiles')) ?>"><?= csrf_field() ?>
        <select class="form-select form-select-sm mb-2" name="customer_id" required><option value=""><?= e(t('nfc.choose_customer')) ?></option><?php foreach ($customers as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $f['customer_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
        <input class="form-control form-control-sm mb-2" name="full_name" required maxlength="150" placeholder="<?= e(t('nfc.full_name')) ?>">
        <input class="form-control form-control-sm mb-2" name="company" maxlength="150" placeholder="<?= e(t('nfc.company')) ?>">
        <button class="btn btn-sm btn-primary w-100"><?= e(t('nfc.create')) ?></button>
      </form>
      <p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.profile_note')) ?></p>
    </div>
  </div>
</div>
</div>
<script src="<?= e(asset('js/nfc.js')) ?>"></script>
