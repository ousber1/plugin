<?php
/** Formulaire d'édition d'un profil (personnel et espace client). @var array $p @var string $action @var array $errors */
$errors ??= [];
$contacts = $p['contacts'];
$socials = $p['socials'];
$buttons = $p['buttons'];
$fe = static fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
$btnRow = static function ($i, array $b): string {
    $o = '';
    foreach (\App\Services\Nfc\NfcProfiles::BUTTON_KINDS as $k) { $o .= '<option value="' . $k . '"' . (($b['kind'] ?? '') === $k ? ' selected' : '') . '>' . e(t('nfc.btn.' . $k)) . '</option>'; }
    return '<div class="row-item"><select class="form-select form-select-sm" name="buttons[' . $i . '][kind]">' . $o . '</select>'
        . '<input class="form-control form-control-sm" name="buttons[' . $i . '][label]" maxlength="60" placeholder="' . e(t('nfc.label_opt')) . '" value="' . e($b['label'] ?? '') . '">'
        . '<input class="form-control form-control-sm" name="buttons[' . $i . '][target]" maxlength="500" placeholder="' . e(t('nfc.custom_url')) . '" value="' . e($b['target'] ?? '') . '">'
        . '<button type="button" class="btn btn-sm btn-outline-danger" data-del-row><i class="bi bi-x-lg"></i></button></div>';
};
?>
<form method="post" action="<?= e($action) ?>"><?= csrf_field() ?>
  <div class="row g-2 mb-2">
    <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.full_name')) ?> *</label><input class="form-control<?= $fe('full_name') ?>" name="full_name" required maxlength="150" value="<?= e($p['full_name']) ?>"></div>
    <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.job_title')) ?></label><input class="form-control" name="job_title" maxlength="150" value="<?= e($p['job_title'] ?? '') ?>"></div>
    <div class="col-md-6"><label class="form-label small"><?= e(t('nfc.company')) ?></label><input class="form-control" name="company" maxlength="150" value="<?= e($p['company'] ?? '') ?>"></div>
    <div class="col-md-3"><label class="form-label small"><?= e(t('nfc.profile_lang')) ?></label><select class="form-select" name="language"><option value="fr"<?= $p['language'] === 'fr' ? ' selected' : '' ?>>Français</option><option value="ar"<?= $p['language'] === 'ar' ? ' selected' : '' ?>>العربية</option></select></div>
    <div class="col-md-3"><label class="form-label small"><?= e(t('nfc.style')) ?></label><select class="form-select" name="style"><?php foreach (['classic', 'bold', 'minimal'] as $s): ?><option value="<?= e($s) ?>"<?= $p['style'] === $s ? ' selected' : '' ?>><?= e(t('nfc.style.' . $s)) ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label small"><?= e(t('nfc.description')) ?></label><textarea class="form-control" name="description" rows="3" maxlength="1500"><?= e($p['description'] ?? '') ?></textarea></div>
    <div class="col-6 col-md-3"><label class="form-label small"><?= e(t('nfc.theme_color')) ?></label><input class="form-control form-control-color w-100<?= $fe('theme_color') ?>" type="color" name="theme_color" value="<?= e($p['theme_color']) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label small"><?= e(t('nfc.accent_color')) ?></label><input class="form-control form-control-color w-100<?= $fe('accent_color') ?>" type="color" name="accent_color" value="<?= e($p['accent_color']) ?>"></div>
    <div class="col-md-6 d-flex flex-column justify-content-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_vcard" value="1"<?= (int) $p['show_vcard'] ? ' checked' : '' ?>> <?= e(t('nfc.show_vcard')) ?></label>
      <label class="form-check"><input class="form-check-input" type="checkbox" name="noindex" value="1"<?= (int) $p['noindex'] ? ' checked' : '' ?>> <?= e(t('nfc.noindex')) ?></label></div>
  </div>
  <?php require __DIR__ . '/_contact_rows.php'; ?>
  <div class="nfc-rows mb-3"><label class="form-label small fw-semibold"><?= e(t('nfc.buttons')) ?></label>
    <p class="small text-secondary mb-1"><?= e(t('nfc.buttons_hint')) ?></p>
    <div data-rows="buttons"><?php foreach ($buttons as $i => $b) { echo $btnRow($i, $b); } ?></div>
    <template data-row-tpl="buttons"><?= $btnRow('__i__', []) ?></template>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-add-row="buttons"><i class="bi bi-plus"></i> <?= e(t('nfc.add_button')) ?></button>
  </div>
  <?php if ($errors): ?><div class="alert alert-danger py-2 small"><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
  <button class="btn btn-primary"><i class="bi bi-save"></i> <?= e(t('nfc.save_profile')) ?></button>
  <span class="small text-secondary ms-2"><?= e(t('nfc.no_rewrite')) ?></span>
</form>
