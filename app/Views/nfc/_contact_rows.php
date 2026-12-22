<?php
/** Lignes coordonnées + réseaux sociaux (formulaires de profil). @var array $contacts @var array $socials @var array $errors */
$errors ??= [];
$kinds = \App\Services\Nfc\NfcProfiles::CONTACT_KINDS;
$nets = \App\Services\Nfc\NfcProfiles::NETWORKS;
$contactRow = static function ($i, array $c) use ($kinds, $errors): string {
    $o = '';
    foreach ($kinds as $k) {
        $o .= '<option value="' . e($k) . '"' . (($c['kind'] ?? '') === $k ? ' selected' : '') . '>' . e(t('nfc.contact.' . $k)) . '</option>';
    }
    $err = $errors['contacts.' . $i] ?? '';
    return '<div class="row-item"><select class="form-select form-select-sm" name="contacts[' . $i . '][kind]">' . $o . '</select>'
        . '<input class="form-control form-control-sm" name="contacts[' . $i . '][label]" maxlength="60" placeholder="' . e(t('nfc.label_opt')) . '" value="' . e($c['label'] ?? '') . '">'
        . '<input class="form-control form-control-sm' . ($err ? ' is-invalid' : '') . '" name="contacts[' . $i . '][value]" maxlength="300" value="' . e($c['value'] ?? '') . '"' . ($err ? ' title="' . e($err) . '"' : '') . '>'
        . '<button type="button" class="btn btn-sm btn-outline-danger" data-del-row aria-label="' . e(t('nfc.remove')) . '"><i class="bi bi-x-lg"></i></button></div>';
};
$socialRow = static function ($i, array $s) use ($nets, $errors): string {
    $o = '';
    foreach ($nets as $k) {
        $o .= '<option value="' . e($k) . '"' . (($s['network'] ?? '') === $k ? ' selected' : '') . '>' . e(ucfirst($k === 'x' ? 'X (Twitter)' : $k)) . '</option>';
    }
    $err = $errors['socials.' . $i] ?? '';
    return '<div class="row-item two"><select class="form-select form-select-sm" name="socials[' . $i . '][network]">' . $o . '</select>'
        . '<input class="form-control form-control-sm' . ($err ? ' is-invalid' : '') . '" name="socials[' . $i . '][url]" maxlength="500" placeholder="https://…" value="' . e($s['url'] ?? '') . '">'
        . '<button type="button" class="btn btn-sm btn-outline-danger" data-del-row aria-label="' . e(t('nfc.remove')) . '"><i class="bi bi-x-lg"></i></button></div>';
};
?>
<div class="nfc-rows mb-2">
  <label class="form-label small fw-semibold"><?= e(t('nfc.contacts')) ?></label>
  <div data-rows="contacts"><?php foreach ($contacts ?: [['kind' => 'mobile'], ['kind' => 'email']] as $i => $c) { echo $contactRow($i, $c); } ?></div>
  <template data-row-tpl="contacts"><?= $contactRow('__i__', []) ?></template>
  <button type="button" class="btn btn-sm btn-outline-secondary" data-add-row="contacts"><i class="bi bi-plus"></i> <?= e(t('nfc.add_contact')) ?></button>
</div>
<div class="nfc-rows mb-2">
  <label class="form-label small fw-semibold"><?= e(t('nfc.socials')) ?></label>
  <div data-rows="socials"><?php foreach ($socials as $i => $s) { echo $socialRow($i, $s); } ?></div>
  <template data-row-tpl="socials"><?= $socialRow('__i__', []) ?></template>
  <button type="button" class="btn btn-sm btn-outline-secondary" data-add-row="socials"><i class="bi bi-plus"></i> <?= e(t('nfc.add_social')) ?></button>
</div>
