<?php
/** Fiche profil hébergé. @var array $p @var array $versions @var array $subs @var array $stats @var string $from @var string $to @var array $cards @var ?array $customer */
$title = $p['full_name'];
$sub = $p['number'] . ' · ' . ($customer['name'] ?? '');
$icon = 'bi-person-badge';
$actions = '<a class="btn btn-outline-secondary" target="_blank" href="' . e(url('nfc/profiles/' . $p['id'] . '/preview')) . '"><i class="bi bi-phone"></i> ' . e(t('nfc.preview')) . '</a>';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
  <div class="col-xl-8">
    <div class="qr-card"><h2><i class="bi bi-link-45deg"></i> <?= e(t('nfc.public_url')) ?> <?= nfc_badge('pstatus', $p['status']) ?></h2>
      <div class="input-group mb-2"><input class="form-control qr-mono" readonly value="<?= e($p['url']) ?>" onclick="this.select()"><?php if ($p['status'] === 'active'): ?><a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="<?= e($p['url']) ?>"><i class="bi bi-box-arrow-up-right"></i></a><?php endif; ?></div>
      <p class="small text-secondary mb-0"><?= e(t('nfc.url_note')) ?></p>
      <?php if ($p['status'] === 'suspended'): ?><div class="alert alert-warning py-2 small mt-2 mb-0"><?= e(t('nfc.suspended_note')) ?> <?= e($p['suspended_reason'] ?? '') ?></div><?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-pencil-square"></i> <?= e(t('nfc.edit_profile')) ?></h2>
      <?php if ($p['status'] === 'revoked'): ?><p class="text-secondary"><?= e(t('nfc.revoked_note')) ?></p><?php else: $action = url('nfc/profiles/' . $p['id']); require __DIR__ . '/_profile_form.php'; endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-graph-up"></i> <?= e(t('nfc.menu.analytics')) ?> <small class="text-secondary"><?= e(format_date($from)) ?> → <?= e(format_date($to)) ?></small></h2>
      <?php require __DIR__ . '/_stats.php'; ?>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="qr-card"><h2><i class="bi bi-qr-code"></i> QR</h2>
      <?php if ($p['status'] !== 'revoked'): ?><img class="img-fluid d-block mx-auto mb-2" style="max-width:200px" alt="QR" src="<?= e(url('nfc/profiles/' . $p['id'] . '/qr', ['format' => 'svg'])) ?>">
      <div class="btn-group btn-group-sm w-100"><?php foreach (['svg', 'png', 'pdf'] as $fm): ?><a class="btn btn-outline-primary" href="<?= e(url('nfc/profiles/' . $p['id'] . '/qr', ['format' => $fm, 'dl' => 1])) ?>"><?= strtoupper($fm) ?></a><?php endforeach; ?></div>
      <p class="small text-secondary mt-2 mb-0"><?= e(t('nfc.qr_verified')) ?></p><?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-toggles"></i> <?= e(t('nfc.status')) ?></h2>
      <form method="post" action="<?= e(url('nfc/profiles/' . $p['id'] . '/status')) ?>" class="d-grid gap-2"><?= csrf_field() ?>
        <?php if (in_array($p['status'], ['draft', 'suspended'], true)): ?><button class="btn btn-success" name="action" value="activate"><i class="bi bi-play"></i> <?= e(t('nfc.activate')) ?></button><?php endif; ?>
        <?php if ($p['status'] !== 'revoked'): ?>
          <input class="form-control form-control-sm" name="reason" maxlength="250" placeholder="<?= e(t('nfc.reason')) ?>">
          <?php if ($p['status'] === 'active'): ?><button class="btn btn-outline-warning" name="action" value="suspend"><i class="bi bi-pause"></i> <?= e(t('nfc.suspend')) ?></button><?php endif; ?>
          <button class="btn btn-outline-danger" name="action" value="revoke" onclick="return confirm(<?= e(json_encode(t('nfc.confirm_revoke'))) ?>)"><i class="bi bi-slash-circle"></i> <?= e(t('nfc.revoke')) ?></button>
        <?php endif; ?>
      </form>
      <?php if ($p['suspension_requested_at'] && $p['status'] === 'active'): ?><div class="alert alert-info py-2 small mt-2 mb-0"><?= e(t('nfc.susp_requested')) ?> · <?= e(format_date($p['suspension_requested_at'], true)) ?></div><?php endif; ?>
    </div>
    <?php if ($p['status'] !== 'revoked'): ?>
    <div class="qr-card"><h2><i class="bi bi-image"></i> <?= e(t('nfc.media')) ?></h2>
      <?php foreach (['photo', 'cover'] as $mk): ?>
        <form method="post" enctype="multipart/form-data" action="<?= e(url('nfc/profiles/' . $p['id'] . '/media')) ?>" class="mb-2"><?= csrf_field() ?><input type="hidden" name="kind" value="<?= e($mk) ?>">
          <label class="form-label small"><?= e(t('nfc.media.' . $mk)) ?><?= $p[$mk . '_media_id'] ? ' <i class="bi bi-check-circle text-success"></i>' : '' ?></label>
          <div class="input-group input-group-sm"><input class="form-control" type="file" name="file" accept="image/jpeg,image/png,image/webp" required><button class="btn btn-outline-primary"><i class="bi bi-upload"></i></button></div></form>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="qr-card"><h2><i class="bi bi-calendar2-check"></i> <?= e(t('nfc.hosting')) ?></h2>
      <?php foreach ($subs as $s): ?><div class="nfc-issue"><?= nfc_badge('sub', $s['status']) ?><span class="small"><?= e(t('nfc.plan.' . $s['plan'])) ?> · <?= e(format_date($s['starts_on'])) ?> → <?= e($s['ends_on'] ? format_date($s['ends_on']) : '∞') ?> · <?= e(money($s['price'])) ?></span></div><?php endforeach; ?>
      <?php if (!$subs): ?><p class="small text-secondary"><?= e(t('nfc.none')) ?></p><?php endif; ?>
      <form method="post" action="<?= e(url('nfc/profiles/' . $p['id'] . '/subscription')) ?>" class="row g-2 mt-1"><?= csrf_field() ?>
        <div class="col-6"><select class="form-select form-select-sm" name="plan"><?php foreach (['yearly', 'lifetime', 'included'] as $pl): ?><option value="<?= e($pl) ?>"><?= e(t('nfc.plan.' . $pl)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><input class="form-control form-control-sm" type="date" name="starts_on" value="<?= e(date('Y-m-d')) ?>"></div>
        <div class="col-6"><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="price" value="<?= e((string) setting('nfc_default_hosting_price', 0)) ?>"></div>
        <div class="col-6"><button class="btn btn-sm btn-outline-primary w-100"><?= e(t('nfc.add')) ?></button></div>
      </form>
    </div>
    <div class="qr-card"><h2><i class="bi bi-credit-card"></i> <?= e(t('nfc.cards')) ?></h2>
      <?php foreach ($cards as $c): ?><div class="nfc-issue"><a href="<?= e(url('nfc/jobs/' . $c['job_id'], ['tab' => 'units'])) ?>"><?= e($c['number']) ?></a> #<?= (int) $c['unit_no'] ?> <?= nfc_badge('unit', $c['status']) ?><?= nfc_demo($c['is_demo']) ?> <span class="qr-mono small"><?= e($c['uid'] ?? '') ?></span></div><?php endforeach; ?>
      <?php if (!$cards): ?><p class="small text-secondary mb-0"><?= e(t('nfc.none')) ?></p><?php endif; ?>
    </div>
    <div class="qr-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('nfc.versions')) ?></h2>
      <div class="nfc-log"><?php foreach ($versions as $v): ?><div class="nfc-issue"><b>V<?= (int) $v['version_no'] ?></b><span class="small"><?= e(format_date($v['created_at'], true)) ?> · <?= e(t('nfc.source.' . $v['source'])) ?><?= $v['summary'] ? ' · ' . e($v['summary']) : '' ?></span></div><?php endforeach; ?></div>
    </div>
  </div>
</div>
</div>
<script src="<?= e(asset('js/nfc.js')) ?>"></script>
