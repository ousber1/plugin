<?php /** Réglages du portail. @var array $s @var string $url @var array $stats */
$g = static fn(string $k, $d = '') => $s[$k] ?? $d;
$sw = static fn(string $k, bool $def = false) => '<div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="' . $k . '" name="' . $k . '" value="1" ' . (($s[$k] ?? $def) ? 'checked' : '') . '><label class="form-check-label" for="' . $k . '">' . e(t('op.set.' . $k)) . '</label></div>';
$nb = static fn(string $k, $def, string $suffix = '') => '<label class="form-label small" for="' . $k . '">' . e(t('op.set.' . $k)) . '</label><div class="input-group input-group-sm"><input class="form-control" id="' . $k . '" name="' . $k . '" inputmode="decimal" value="' . e((string) ($s[$k] ?? $def)) . '">' . ($suffix ? '<span class="input-group-text">' . $suffix . '</span>' : '') . '</div>';
?>
<div class="opa">
<?php \App\Core\View::partial('op_head', ['title' => t('op.admin.settings'), 'active' => 'settings']); ?>
<div class="row g-3">
  <div class="col-lg-8"><form class="card" method="post" action="<?= e(url('portal/settings')) ?>"><?= csrf_field() ?>
    <div class="card-body">
      <h2 class="h6 fw-bold"><i class="bi bi-toggle-on"></i> <?= e(t('op.set.access')) ?></h2>
      <div class="d-flex flex-wrap gap-4 mb-3"><?= $sw('portal_enabled', true) . $sw('portal_registration', true) . $sw('portal_require_verification', true) ?></div>
      <div class="row g-2 mb-3"><div class="col-md-4"><?= $nb('portal_session_minutes', 120, 'min') ?></div></div>
      <h2 class="h6 fw-bold"><i class="bi bi-cloud-arrow-up"></i> <?= e(t('op.set.files')) ?></h2>
      <div class="row g-2 mb-3"><div class="col-md-4"><?= $nb('portal_max_upload_mb', 100, 'Mo') ?></div><div class="col-md-4"><?= $nb('portal_max_files', 20) ?></div><div class="col-md-4"><?= $nb('portal_min_dpi', 150, 'dpi') ?></div></div>
      <h2 class="h6 fw-bold"><i class="bi bi-receipt"></i> <?= e(t('op.set.quotes')) ?></h2>
      <div class="row g-2 mb-2"><div class="col-md-4"><?= $nb('portal_deposit_percent', 50, '%') ?></div><div class="col-md-4"><?= $nb('portal_quote_validity_days', 15, e(t('op.days_short'))) ?></div><div class="col-md-4"><?= $nb('portal_quote_reminder_hours', 48, 'h') ?></div></div>
      <div class="mb-3"><?= $sw('portal_block_without_deposit', true) ?></div>
      <h2 class="h6 fw-bold"><i class="bi bi-truck"></i> <?= e(t('op.set.delivery')) ?></h2>
      <div class="row g-2 mb-3"><div class="col-md-4"><?= $nb('portal_delivery_fee_local', 30, 'DH') ?></div><div class="col-md-4"><?= $nb('portal_delivery_fee_city', 60, 'DH') ?></div></div>
      <h2 class="h6 fw-bold"><i class="bi bi-bank"></i> <?= e(t('op.set.payment')) ?></h2>
      <label class="form-label small" for="bk"><?= e(t('op.set.portal_bank_details')) ?></label><textarea class="form-control form-control-sm mb-3" id="bk" name="portal_bank_details" rows="4"><?= e((string) $g('portal_bank_details')) ?></textarea>
      <h2 class="h6 fw-bold"><i class="bi bi-chat-quote"></i> <?= e(t('op.set.welcome')) ?></h2>
      <div class="row g-2"><div class="col-md-6"><input class="form-control form-control-sm" name="portal_welcome_fr" maxlength="300" value="<?= e((string) $g('portal_welcome_fr')) ?>" placeholder="Français" aria-label="Français"></div>
        <div class="col-md-6"><input class="form-control form-control-sm" dir="rtl" name="portal_welcome_ar" maxlength="300" value="<?= e((string) $g('portal_welcome_ar')) ?>" placeholder="العربية" aria-label="العربية"></div></div>
    </div>
    <div class="card-footer"><button class="btn btn-primary"><?= e(t('op.save')) ?></button></div>
  </form></div>
  <div class="col-lg-4">
    <div class="card mb-3"><div class="card-body">
      <div class="small text-body-secondary"><?= e(t('op.set.public_url')) ?></div>
      <div class="input-group input-group-sm mt-1"><input class="form-control" readonly value="<?= e($url) ?>" id="pu" aria-label="URL"><button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('pu').value)" aria-label="<?= e(t('op.admin.copy')) ?>"><i class="bi bi-clipboard"></i></button></div>
      <div class="text-center mt-3"><img src="<?= e((string) \App\Services\DocumentRenderer::qr($url)) ?>" alt="QR" style="width:9rem"></div>
    </div></div>
    <div class="card"><ul class="list-group list-group-flush small">
      <li class="list-group-item d-flex"><span class="me-auto"><?= e(t('op.set.stored_files')) ?></span><b><?= (int) $stats['files'] ?> · <?= e(number_format($stats['bytes'] / 1048576, 1, ',', ' ')) ?> Mo</b></li>
      <li class="list-group-item d-flex"><span class="me-auto"><?= e(t('op.set.failed_notifications')) ?></span><b class="<?= $stats['failed'] ? 'text-danger' : '' ?>"><?= (int) $stats['failed'] ?></b></li>
      <li class="list-group-item text-body-secondary"><i class="bi bi-credit-card"></i> <?= e(t('op.set.online_payment')) ?></li>
    </ul></div>
  </div>
</div>
</div>
