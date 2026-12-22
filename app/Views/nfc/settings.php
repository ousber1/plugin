<?php
/** Réglages NFC. @var array $vals @var bool $pdftoppm @var bool $zip */
$title = t('nfc.menu.settings');
$sub = t('nfc.settings_sub');
$icon = 'bi-gear';
require __DIR__ . '/_head.php';
$num = static fn(string $k, $min, $max, string $step = '1') => '<div class="col-md-4"><label class="form-label small">' . e(t('nfc.set.' . $k)) . '</label><input class="form-control form-control-sm" type="number" min="' . $min . '" max="' . $max . '" step="' . $step . '" name="' . $k . '" value="' . e((string) $vals[$k]) . '"></div>';
$chk = static fn(string $k) => '<label class="form-check"><input class="form-check-input" type="checkbox" name="' . $k . '" value="1"' . ($vals[$k] ? ' checked' : '') . '> ' . e(t('nfc.set.' . $k)) . '</label>';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="row g-3">
  <div class="col-lg-8"><form class="qr-card" method="post" action="<?= e(url('nfc/settings')) ?>"><?= csrf_field() ?>
    <h2><i class="bi bi-globe"></i> <?= e(t('nfc.set.hosting')) ?></h2>
    <label class="form-label small"><?= e(t('nfc.set.nfc_public_base_url')) ?></label><input class="form-control qr-mono mb-1" name="nfc_public_base_url" required value="<?= e((string) $vals['nfc_public_base_url']) ?>">
    <p class="small text-secondary"><?= e(t('nfc.set.base_hint')) ?></p>
    <div class="row g-2 mb-3"><?= $num('nfc_default_hosting_price', 0, 100000, '0.01') . $num('nfc_hosting_grace_days', 0, 365) . $num('nfc_analytics_retention_days', 30, 1825) . $num('nfc_profile_rate_limit', 10, 1000) ?></div>
    <h2><i class="bi bi-cpu"></i> <?= e(t('nfc.set.programming')) ?></h2>
    <div class="row g-2 mb-2"><?= $num('nfc_max_attempts', 1, 10) . $num('nfc_signature_window', 30, 900) ?></div>
    <?= $chk('nfc_auto_register_uid') . $chk('nfc_require_https') . $chk('nfc_allow_demo') ?>
    <p class="small text-danger"><?= e(t('nfc.set.demo_warn')) ?></p>
    <button class="btn btn-primary"><?= e(t('nfc.save')) ?></button>
  </form></div>
  <div class="col-lg-4"><div class="qr-card"><h2><i class="bi bi-clipboard-check"></i> <?= e(t('nfc.set.env')) ?></h2>
    <div class="nfc-issue"><i class="bi <?= $pdftoppm ? 'bi-check-circle text-success' : 'bi-exclamation-triangle text-warning' ?>"></i><span>pdftoppm — <?= e(t($pdftoppm ? 'nfc.set.pdftoppm_ok' : 'nfc.set.pdftoppm_ko')) ?></span></div>
    <div class="nfc-issue"><i class="bi <?= $zip ? 'bi-check-circle text-success' : 'bi-exclamation-triangle text-warning' ?>"></i><span>ZipArchive — <?= e(t($zip ? 'nfc.set.zip_ok' : 'nfc.set.zip_ko')) ?></span></div>
    <div class="nfc-issue"><i class="bi bi-shield-lock text-primary"></i><span><?= e(t('nfc.set.never_lock')) ?></span></div>
    <div class="nfc-issue"><i class="bi bi-fingerprint text-primary"></i><span><?= e(t('nfc.set.uid_note')) ?></span></div>
  </div></div>
</div>
</div>
