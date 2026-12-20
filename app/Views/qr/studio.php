<?php
/**
 * Studio QR : contenu, style, couleurs, logo, cadre, impression et liens POS, avec aperçu en direct, contrôles
 * de lisibilité et test de lecture réel à l'enregistrement.
 * @var array $q @var array $types @var array $logos @var array $documents @var array $customers @var array $products
 * @var array $orders @var array $campaigns @var array $rules @var array $palette
 */
use App\Services\Qr\QrDesign;
use App\Services\Qr\QrPayload;

$isNew = !(int) $q['id'];
$d = $q['design'];
$data = $q['data'];
$lockedType = !$isNew && $q['mode'] === 'dynamic';
$title = $isNew ? t('qr.new') : $q['number'] . ' — ' . $q['name'];
$sub = t('qr.studio_sub');
$icon = 'bi-vector-pen';
$actions = !$isNew ? '<a class="btn btn-outline-secondary" href="' . e(url('qr/codes/' . $q['id'])) . '"><i class="bi bi-card-text"></i> ' . e(t('qr.open_record')) . '</a>' : '';
require __DIR__ . '/_head.php';

/** Type de saisie de chaque champ. */
$kind = static function (string $type, string $f): string {
    return match (true) {
        in_array($f, ['url', 'website'], true) => 'url',
        in_array($f, ['phone', 'mobile'], true) => 'tel',
        in_array($f, ['email', 'to'], true) => 'email',
        in_array($f, ['message', 'body', 'note', 'description', 'text', 'remittance', 'address'], true) => 'textarea',
        in_array($f, ['lat', 'lng', 'amount', 'price'], true) => 'number',
        in_array($f, ['start', 'end'], true) => 'datetime',
        $f === 'auth' => 'auth', $f === 'hidden' => 'check', $f === 'network' => 'network',
        $f === 'product_id' => 'product', $f === 'asset_id' => 'document', $f === 'scheme' => 'hidden',
        default => 'text',
    };
};
$val = static fn(string $type, string $f): string => $q['qr_type'] === $type ? (string) ($data[$f] ?? '') : '';
$mini = [
    'square' => '<rect x="2" y="2" width="8" height="8"/><rect x="12" y="2" width="8" height="8"/><rect x="2" y="12" width="8" height="8"/><rect x="22" y="12" width="8" height="8"/><rect x="12" y="22" width="8" height="8"/>',
    'rounded' => '<rect x="2" y="2" width="8" height="8" rx="2.5"/><rect x="12" y="2" width="8" height="8" rx="2.5"/><rect x="2" y="12" width="8" height="8" rx="2.5"/><rect x="22" y="12" width="8" height="8" rx="2.5"/><rect x="12" y="22" width="8" height="8" rx="2.5"/>',
    'extra_rounded' => '<rect x="2" y="2" width="8" height="8" rx="4"/><rect x="12" y="2" width="8" height="8" rx="4"/><rect x="2" y="12" width="8" height="8" rx="4"/><rect x="22" y="12" width="8" height="8" rx="4"/><rect x="12" y="22" width="8" height="8" rx="4"/>',
    'dots' => '<circle cx="6" cy="6" r="3.6"/><circle cx="16" cy="6" r="3.6"/><circle cx="6" cy="16" r="3.6"/><circle cx="26" cy="16" r="3.6"/><circle cx="16" cy="26" r="3.6"/>',
];
$eyeMini = [
    'square' => '<path fill-rule="evenodd" d="M2 2h28v28H2zM7 7v18h18V7z"/><rect x="11" y="11" width="10" height="10"/>',
    'rounded' => '<path fill-rule="evenodd" d="M9 2h14a7 7 0 0 1 7 7v14a7 7 0 0 1-7 7H9a7 7 0 0 1-7-7V9a7 7 0 0 1 7-7zm0 5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2z"/><rect x="11" y="11" width="10" height="10" rx="3"/>',
    'circle' => '<path fill-rule="evenodd" d="M16 2a14 14 0 1 1 0 28 14 14 0 0 1 0-28zm0 5a9 9 0 1 0 0 18 9 9 0 0 0 0-18z"/><circle cx="16" cy="16" r="5.5"/>',
    'leaf' => '<path fill-rule="evenodd" d="M12 2h18v18a10 10 0 0 1-10 10H2V12A10 10 0 0 1 12 2zm0 5a5 5 0 0 0-5 5v13h13a5 5 0 0 0 5-5V7z"/><path d="M14 11h7v7a3 3 0 0 1-3 3h-7v-7a3 3 0 0 1 3-3z"/>',
];
$dynAllowed = can('qr.dynamic.manage');
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<form id="qrForm" class="qr-studio" autocomplete="off" novalidate
      data-preview="<?= e(url('qr/preview')) ?>" data-save="<?= e($isNew ? url('qr/codes') : url('qr/codes/' . $q['id'])) ?>"
      data-upload="<?= e(url('qr/assets')) ?>" data-id="<?= (int) $q['id'] ?>" data-export="<?= e(url('qr/codes/' . (int) $q['id'] . '/export')) ?>"
      data-dynamic-types="<?= e(implode(',', array_keys(array_filter($types, static fn($t) => $t['dynamic'])))) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
  <?php if (!empty($q['template_id'])): ?><input type="hidden" name="template_id" value="<?= (int) $q['template_id'] ?>"><?php endif; ?>
  <div class="accordion" id="qrAcc">
    <!-- 1. Contenu -->
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#qa-content" aria-expanded="true"><i class="bi bi-input-cursor-text"></i> <?= e(t('qr.sec.content')) ?></button></h2>
      <div id="qa-content" class="accordion-collapse collapse show"><div class="accordion-body">
        <div class="row g-2">
          <div class="col-md-7"><label class="form-label small" for="qr-name"><?= e(t('qr.f.name')) ?></label><input class="form-control" id="qr-name" name="name" maxlength="150" value="<?= e($q['name']) ?>" placeholder="<?= e(t('qr.name_ph')) ?>"></div>
          <div class="col-md-5"><label class="form-label small" for="qr-type"><?= e(t('qr.col.type')) ?></label>
            <select class="form-select" id="qr-type" name="qr_type" <?= $lockedType ? 'disabled' : '' ?>>
              <?php foreach ($types as $ty => $def): ?><option value="<?= e($ty) ?>" <?= $q['qr_type'] === $ty ? 'selected' : '' ?>><?= e(t('qr.type.' . $ty)) ?></option><?php endforeach; ?>
            </select><?php if ($lockedType): ?><input type="hidden" name="qr_type" value="<?= e($q['qr_type']) ?>"><?php endif; ?></div>
        </div>
        <fieldset class="mt-3" <?= !$isNew ? 'disabled' : '' ?>>
          <legend class="form-label small mb-1"><?= e(t('qr.mode_label')) ?></legend>
          <div class="btn-group w-100" role="group">
            <input type="radio" class="btn-check" name="mode" id="qr-mode-s" value="static" <?= $q['mode'] === 'static' ? 'checked' : '' ?>>
            <label class="btn btn-outline-primary" for="qr-mode-s"><i class="bi bi-lock"></i> <?= e(t('qr.mode.static')) ?></label>
            <input type="radio" class="btn-check" name="mode" id="qr-mode-d" value="dynamic" <?= $q['mode'] === 'dynamic' ? 'checked' : '' ?> <?= $dynAllowed ? '' : 'disabled data-forbidden' ?>>
            <label class="btn btn-outline-primary" for="qr-mode-d"><i class="bi bi-arrow-repeat"></i> <?= e(t('qr.mode.dynamic')) ?></label>
          </div>
        </fieldset>
        <?php if (!$isNew): ?><input type="hidden" name="mode" value="<?= e($q['mode']) ?>"><?php endif; ?>
        <p class="small text-body-secondary mt-1 mb-0" id="qr-mode-help" data-static="<?= e(t('qr.mode_help.static')) ?>" data-dynamic="<?= e(t('qr.mode_help.dynamic')) ?>" data-notweb="<?= e(t('qr.mode_help.not_web')) ?>"></p>
        <?php if (!$isNew && $q['mode'] === 'dynamic'): ?><div class="qr-note mt-2"><i class="bi bi-link-45deg"></i> <?= e(t('qr.dynamic_address')) ?> <code dir="ltr"><?= e($q['redirect_url']) ?></code><br><small><?= e(t('qr.dynamic_online')) ?></small></div><?php endif; ?>

        <?php foreach ($types as $ty => $def): ?>
        <fieldset class="qr-type-fields row g-2 mt-1" data-type="<?= e($ty) ?>" <?= $q['qr_type'] !== $ty ? 'hidden disabled' : '' ?>>
          <legend class="visually-hidden"><?= e(t('qr.type.' . $ty)) ?></legend>
          <?php foreach ($def['fields'] as $f): $k = $kind($ty, $f); $id = 'qd-' . $ty . '-' . $f; $name = 'data[' . $f . ']'; $v = $val($ty, $f); ?>
            <?php if ($k === 'hidden'): ?><input type="hidden" name="<?= e($name) ?>" value="epc"><?php continue; endif; ?>
            <div class="<?= $k === 'textarea' ? 'col-12' : ($k === 'check' ? 'col-12' : 'col-md-6') ?>">
              <?php if ($k === 'check'): ?>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="<?= e($id) ?>" name="<?= e($name) ?>" value="1" <?= $v === '1' ? 'checked' : '' ?>><label class="form-check-label small" for="<?= e($id) ?>"><?= e(t('qr.f.' . $f)) ?></label></div>
              <?php else: ?>
              <label class="form-label small" for="<?= e($id) ?>"><?= e(t('qr.f.' . $f)) ?></label>
              <?php if ($k === 'textarea'): ?><textarea class="form-control" id="<?= e($id) ?>" name="<?= e($name) ?>" rows="<?= $f === 'text' ? 4 : 2 ?>" dir="auto"><?= e($v) ?></textarea>
              <?php elseif ($k === 'auth'): ?><select class="form-select" id="<?= e($id) ?>" name="<?= e($name) ?>"><?php foreach (QrPayload::WIFI_AUTH as $a): ?><option value="<?= $a ?>" <?= ($v ?: 'WPA') === $a ? 'selected' : '' ?>><?= e(t('qr.wifi.' . $a)) ?></option><?php endforeach; ?></select>
              <?php elseif ($k === 'network'): ?><select class="form-select" id="<?= e($id) ?>" name="<?= e($name) ?>"><option value=""><?= e(t('qr.choose')) ?></option><?php foreach (array_keys(QrPayload::NETWORKS) as $nw): ?><option value="<?= $nw ?>" <?= $v === $nw ? 'selected' : '' ?>><?= e(ucfirst($nw)) ?></option><?php endforeach; ?></select>
              <?php elseif ($k === 'product'): ?><select class="form-select" id="<?= e($id) ?>" name="<?= e($name) ?>"><option value=""><?= e(t('qr.no_pos_product')) ?></option><?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $v === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['code'] . ' — ' . $p['name']) ?></option><?php endforeach; ?></select>
              <?php elseif ($k === 'document'): ?><div class="input-group"><select class="form-select" id="<?= e($id) ?>" name="<?= e($name) ?>" data-doc-select><option value=""><?= e(t('qr.no_document')) ?></option><?php foreach ($documents as $doc): ?><option value="<?= (int) $doc['id'] ?>" <?= (int) $v === (int) $doc['id'] ? 'selected' : '' ?>><?= e($doc['original_name']) ?></option><?php endforeach; ?></select>
                <label class="btn btn-outline-secondary mb-0" title="<?= e(t('qr.upload_pdf')) ?>"><i class="bi bi-upload"></i><span class="visually-hidden"><?= e(t('qr.upload_pdf')) ?></span><input type="file" accept="application/pdf,.pdf" hidden data-upload-kind="document"></label></div>
              <?php else: ?><input class="form-control" id="<?= e($id) ?>" name="<?= e($name) ?>" value="<?= e($v) ?>" dir="<?= in_array($k, ['url', 'email', 'tel', 'number'], true) ? 'ltr' : 'auto' ?>"
                  type="<?= ['url' => 'url', 'tel' => 'tel', 'email' => 'email', 'number' => 'text', 'datetime' => 'datetime-local'][$k] ?? 'text' ?>" <?= $k === 'number' ? 'inputmode="decimal"' : '' ?>
                  <?= in_array($f, ['iban', 'bic', 'sku'], true) ? 'style="text-transform:uppercase"' : '' ?>>
              <?php endif; ?>
              <?php endif; ?>
              <div class="qr-field-error" data-error-for="<?= e($f) ?>" hidden></div>
              <?php if (t('qr.hint.' . $ty . '.' . $f) !== 'qr.hint.' . $ty . '.' . $f): ?><div class="form-text"><?= e(t('qr.hint.' . $ty . '.' . $f)) ?></div><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </fieldset>
        <?php endforeach; ?>
      </div></div>
    </div>

    <!-- 2. Style -->
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#qa-style"><i class="bi bi-grid-3x3"></i> <?= e(t('qr.sec.style')) ?></button></h2>
      <div id="qa-style" class="accordion-collapse collapse"><div class="accordion-body">
        <p class="form-label small mb-1"><?= e(t('qr.f.module')) ?></p>
        <div class="qr-opts mb-3" role="radiogroup" aria-label="<?= e(t('qr.f.module')) ?>">
          <?php foreach (QrDesign::MODULES as $m): ?><div class="qr-opt"><input type="radio" name="design[module]" id="dm-<?= $m ?>" value="<?= $m ?>" <?= $d['module'] === $m ? 'checked' : '' ?>><label for="dm-<?= $m ?>"><svg viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><?= $mini[$m] ?></svg><?= e(t('qr.module.' . $m)) ?></label></div><?php endforeach; ?>
        </div>
        <div class="row g-3">
          <div class="col-md-6"><p class="form-label small mb-1"><?= e(t('qr.f.eye_outer')) ?></p><div class="qr-opts" role="radiogroup" aria-label="<?= e(t('qr.f.eye_outer')) ?>">
            <?php foreach (QrDesign::EYES as $m): ?><div class="qr-opt"><input type="radio" name="design[eye_outer]" id="deo-<?= $m ?>" value="<?= $m ?>" <?= $d['eye_outer'] === $m ? 'checked' : '' ?>><label for="deo-<?= $m ?>"><svg viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><?= $eyeMini[$m] ?></svg><?= e(t('qr.eye.' . $m)) ?></label></div><?php endforeach; ?></div></div>
          <div class="col-md-6"><label class="form-label small" for="d-eye-inner"><?= e(t('qr.f.eye_inner')) ?></label><select class="form-select" id="d-eye-inner" name="design[eye_inner]">
            <?php foreach (QrDesign::EYES as $m): ?><option value="<?= $m ?>" <?= $d['eye_inner'] === $m ? 'selected' : '' ?>><?= e(t('qr.eye.' . $m)) ?></option><?php endforeach; ?></select>
            <label class="form-label small mt-2" for="d-ecc"><?= e(t('qr.f.ecc')) ?></label><select class="form-select" id="d-ecc" name="design[ecc]">
            <?php foreach (QrDesign::ECC as $l): ?><option value="<?= $l ?>" <?= $d['ecc'] === $l ? 'selected' : '' ?>><?= e(t('qr.ecc.' . $l)) ?></option><?php endforeach; ?></select></div>
        </div>
      </div></div>
    </div>

    <!-- 3. Couleurs -->
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#qa-colors"><i class="bi bi-palette"></i> <?= e(t('qr.sec.colors')) ?></button></h2>
      <div id="qa-colors" class="accordion-collapse collapse"><div class="accordion-body">
        <div class="row g-2">
          <?php foreach (['fg' => $d['fg'], 'bg' => $d['bg'], 'eye_color' => $d['eye_color'] ?: $d['fg'], 'eye_inner_color' => $d['eye_inner_color'] ?: ($d['eye_color'] ?: $d['fg'])] as $k => $c): ?>
            <div class="col-6 col-md-3"><label class="form-label small" for="dc-<?= $k ?>"><?= e(t('qr.f.' . $k)) ?></label>
              <input type="color" class="form-control form-control-color w-100" id="dc-<?= $k ?>" name="design[<?= $k ?>]" value="<?= e($c) ?>">
              <div class="qr-swatches"><?php foreach ($palette as $pc): ?><button type="button" class="qr-swatch" style="background:<?= e($pc) ?>" data-color="<?= e($pc) ?>" data-target="dc-<?= $k ?>" aria-label="<?= e($pc) ?>"></button><?php endforeach; ?></div></div>
          <?php endforeach; ?>
          <div class="col-md-4"><label class="form-label small" for="d-grad"><?= e(t('qr.f.gradient')) ?></label><select class="form-select" id="d-grad" name="design[gradient]">
            <?php foreach (QrDesign::GRADIENTS as $g): ?><option value="<?= $g ?>" <?= $d['gradient'] === $g ? 'selected' : '' ?>><?= e(t('qr.gradient.' . $g)) ?></option><?php endforeach; ?></select></div>
          <div class="col-6 col-md-4" data-show-if="gradient"><label class="form-label small" for="dc-fg2"><?= e(t('qr.f.fg2')) ?></label><input type="color" class="form-control form-control-color w-100" id="dc-fg2" name="design[fg2]" value="<?= e($d['fg2']) ?>"></div>
          <div class="col-6 col-md-4" data-show-if="gradient"><label class="form-label small" for="d-angle"><?= e(t('qr.f.angle')) ?> <output id="o-angle"><?= (int) $d['angle'] ?>°</output></label><input type="range" class="form-range" id="d-angle" name="design[angle]" min="0" max="360" step="15" value="<?= (int) $d['angle'] ?>" data-out="o-angle" data-unit="°"></div>
          <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="d-transp" name="design[transparent]" value="1" <?= $d['transparent'] ? 'checked' : '' ?>><label class="form-check-label small" for="d-transp"><?= e(t('qr.f.transparent')) ?></label></div></div>
          <div class="col-12 small text-body-secondary"><i class="bi bi-circle-half"></i> <?= e(t('qr.contrast')) ?> : <b id="qr-contrast">—</b></div>
        </div>
      </div></div>
    </div>

    <!-- 4. Logo -->
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#qa-logo"><i class="bi bi-image"></i> <?= e(t('qr.sec.logo')) ?></button></h2>
      <div id="qa-logo" class="accordion-collapse collapse"><div class="accordion-body">
        <div class="input-group mb-2">
          <select class="form-select" id="d-logo" name="design[logo][asset_id]" aria-label="<?= e(t('qr.f.logo')) ?>"><option value="0"><?= e(t('qr.no_logo')) ?></option>
            <?php foreach ($logos as $l): ?><option value="<?= (int) $l['id'] ?>" <?= (int) $d['logo']['asset_id'] === (int) $l['id'] ? 'selected' : '' ?>><?= e($l['original_name']) ?></option><?php endforeach; ?></select>
          <label class="btn btn-outline-secondary mb-0"><i class="bi bi-upload"></i> <?= e(t('qr.upload_logo')) ?><input type="file" accept="image/png,image/jpeg,image/webp" hidden data-upload-kind="logo"></label>
        </div>
        <p class="form-text mt-0"><?= e(t('qr.logo_hint')) ?></p>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small" for="d-lsize"><?= e(t('qr.f.logo_size')) ?> <output id="o-lsize"><?= round($d['logo']['size'] * 100) ?> %</output></label><input type="range" class="form-range" id="d-lsize" name="design[logo][size]" min="0.08" max="0.30" step="0.01" value="<?= e((string) $d['logo']['size']) ?>" data-out="o-lsize" data-pct="1"></div>
          <div class="col-md-6"><label class="form-label small" for="d-lpad"><?= e(t('qr.f.logo_pad')) ?> <output id="o-lpad"><?= e((string) $d['logo']['pad']) ?></output></label><input type="range" class="form-range" id="d-lpad" name="design[logo][pad]" min="0" max="3" step="0.25" value="<?= e((string) $d['logo']['pad']) ?>" data-out="o-lpad"></div>
          <div class="col-6"><label class="form-label small" for="d-lshape"><?= e(t('qr.f.logo_shape')) ?></label><select class="form-select" id="d-lshape" name="design[logo][shape]"><?php foreach (QrDesign::LOGO_SHAPES as $s): ?><option value="<?= $s ?>" <?= $d['logo']['shape'] === $s ? 'selected' : '' ?>><?= e(t('qr.shape.' . $s)) ?></option><?php endforeach; ?></select></div>
          <div class="col-6"><label class="form-label small" for="d-lbg"><?= e(t('qr.f.logo_bg')) ?></label><input type="color" class="form-control form-control-color w-100" id="d-lbg" name="design[logo][bg]" value="<?= e($d['logo']['bg'] ?: '#ffffff') ?>"></div>
        </div>
      </div></div>
    </div>

    <!-- 5. Cadre et texte -->
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#qa-frame"><i class="bi bi-bounding-box"></i> <?= e(t('qr.sec.frame')) ?></button></h2>
      <div id="qa-frame" class="accordion-collapse collapse"><div class="accordion-body">
        <div class="row g-2">
          <div class="col-md-4"><label class="form-label small" for="d-frame"><?= e(t('qr.f.frame')) ?></label><select class="form-select" id="d-frame" name="design[frame]"><?php foreach (QrDesign::FRAMES as $fr): ?><option value="<?= $fr ?>" <?= $d['frame'] === $fr ? 'selected' : '' ?>><?= e(t('qr.frame.' . $fr)) ?></option><?php endforeach; ?></select></div>
          <div class="col-6 col-md-4"><label class="form-label small" for="d-fcol"><?= e(t('qr.f.frame_color')) ?></label><input type="color" class="form-control form-control-color w-100" id="d-fcol" name="design[frame_color]" value="<?= e($d['frame_color']) ?>"></div>
          <div class="col-6 col-md-4"><label class="form-label small" for="d-ftcol"><?= e(t('qr.f.frame_text_color')) ?></label><input type="color" class="form-control form-control-color w-100" id="d-ftcol" name="design[frame_text_color]" value="<?= e($d['frame_text_color']) ?>"></div>
          <div class="col-md-6"><label class="form-label small" for="d-caption"><?= e(t('qr.f.caption')) ?></label><input class="form-control" id="d-caption" name="design[caption]" maxlength="40" value="<?= e($d['caption']) ?>" dir="auto" placeholder="<?= e(t('qr.caption_ph')) ?>"></div>
          <div class="col-md-6"><label class="form-label small" for="d-cta"><?= e(t('qr.f.cta')) ?></label><input class="form-control" id="d-cta" name="design[cta]" maxlength="60" value="<?= e($d['cta']) ?>" dir="auto" placeholder="<?= e(t('qr.cta_ph')) ?>"></div>
        </div>
      </div></div>
    </div>

    <!-- 6. Impression -->
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#qa-print"><i class="bi bi-rulers"></i> <?= e(t('qr.sec.print')) ?></button></h2>
      <div id="qa-print" class="accordion-collapse collapse"><div class="accordion-body">
        <div class="row g-2">
          <div class="col-md-4"><label class="form-label small" for="d-size"><?= e(t('qr.f.size_mm')) ?></label><div class="input-group"><input class="form-control" id="d-size" name="design[size_mm]" type="number" min="5" max="1000" step="0.5" value="<?= e((string) $d['size_mm']) ?>" dir="ltr"><span class="input-group-text">mm</span></div></div>
          <div class="col-md-4"><label class="form-label small" for="d-quiet"><?= e(t('qr.f.quiet')) ?></label><div class="input-group"><input class="form-control" id="d-quiet" name="design[quiet]" type="number" min="2" max="10" step="1" value="<?= (int) $d['quiet'] ?>" dir="ltr"><span class="input-group-text"><?= e(t('qr.modules')) ?></span></div></div>
          <div class="col-md-4"><label class="form-label small" for="d-dpi"><?= e(t('qr.f.dpi')) ?></label><select class="form-select" id="d-dpi" name="design[dpi]"><?php foreach ([150, 300, 600, 1200] as $dp): ?><option value="<?= $dp ?>" <?= (int) $d['dpi'] === $dp ? 'selected' : '' ?>><?= $dp ?> dpi</option><?php endforeach; ?></select></div>
          <div class="col-12 form-text"><?= e(t('qr.print_rules', ['m' => number_format($rules['min_module_mm'], 2, ',', ''), 'd' => (int) $rules['scan_distance_cm']])) ?></div>
        </div>
      </div></div>
    </div>

    <!-- 7. Liens POS -->
    <div class="accordion-item">
      <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#qa-links"><i class="bi bi-diagram-3"></i> <?= e(t('qr.sec.links')) ?></button></h2>
      <div id="qa-links" class="accordion-collapse collapse"><div class="accordion-body">
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small" for="l-cust"><?= e(t('qr.f.customer_id')) ?></label><select class="form-select" id="l-cust" name="customer_id"><option value="0">—</option><?php foreach ($customers as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) ($q['customer_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label small" for="l-prod"><?= e(t('qr.f.product_id')) ?></label><select class="form-select" id="l-prod" name="product_id"><option value="0">—</option><?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) ($q['product_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['code'] . ' — ' . $p['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label small" for="l-order"><?= e(t('qr.f.sales_order_id')) ?></label><select class="form-select" id="l-order" name="sales_order_id"><option value="0">—</option><?php foreach ($orders as $o): ?><option value="<?= (int) $o['id'] ?>" <?= (int) ($q['sales_order_id'] ?? 0) === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['number'] . ' — ' . $o['customer_name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label small" for="l-camp"><?= e(t('qr.f.campaign_id')) ?></label><select class="form-select" id="l-camp" name="campaign_id"><option value="0">—</option><?php foreach ($campaigns as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) ($q['campaign_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['number'] . ' — ' . $c['name']) ?></option><?php endforeach; ?></select></div>
        </div>
      </div></div>
    </div>
  </div>

  <!-- Aperçu -->
  <aside class="qr-stage-wrap" aria-live="polite">
    <div class="qr-card mb-2">
      <div class="qr-stage" id="qrStage"><span class="text-body-secondary small"><?= e(t('qr.preview_loading')) ?></span></div>
      <div class="qr-dims" id="qrDims"><div><small><?= e(t('qr.dim.qr')) ?></small><b data-dim="qr_mm">—</b></div><div><small><?= e(t('qr.dim.total')) ?></small><b data-dim="total">—</b></div><div><small><?= e(t('qr.dim.module')) ?></small><b data-dim="module_mm">—</b></div></div>
      <dl class="qr-dl small mb-2">
        <dt><?= e(t('qr.col.type')) ?></dt><dd id="qrSumType">—</dd>
        <dt><?= e(t('qr.summary')) ?></dt><dd id="qrSummary" dir="auto">—</dd>
        <dt><?= e(t('qr.version')) ?></dt><dd id="qrVersion">—</dd>
      </dl>
      <details class="small mb-2"><summary><?= e(t('qr.encoded')) ?></summary><div class="qr-mono qr-payload mt-1" id="qrPayload" dir="ltr"></div></details>
      <h3 class="h6 mb-1"><?= e(t('qr.checks')) ?></h3>
      <ul class="qr-checks mb-2" id="qrChecks"></ul>
      <div class="qr-verify <?= $q['ready'] ? 'ok' : ($q['verify'] ? 'ko' : 'none') ?>" id="qrVerify">
        <?php if ($q['ready']): ?><i class="bi bi-patch-check-fill text-success"></i> <?= e(t('qr.verify_ok')) ?>
        <?php elseif ($q['verify']): ?><i class="bi bi-x-octagon-fill text-danger"></i> <?= e(t('qr.verify_fail')) ?>
        <?php else: ?><i class="bi bi-hourglass"></i> <?= e(t('qr.verify_pending')) ?><?php endif; ?>
      </div>
      <p class="small text-body-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('qr.preview_disclaimer')) ?></p>
    </div>
    <div class="d-grid gap-2">
      <button type="submit" class="btn btn-primary btn-lg" id="qrSave"><i class="bi bi-check2-circle"></i> <?= e(t('qr.save_verify')) ?></button>
      <div class="btn-group" id="qrExports" <?= $q['ready'] ? '' : 'hidden' ?>>
        <?php foreach (['svg' => 'bi-filetype-svg', 'png' => 'bi-filetype-png', 'pdf' => 'bi-filetype-pdf'] as $fm => $ic): ?>
          <a class="btn btn-outline-success" data-format="<?= $fm ?>" href="<?= e(url('qr/codes/' . (int) $q['id'] . '/export', ['f' => $fm])) ?>"><i class="bi <?= $ic ?>"></i> <?= strtoupper($fm) ?></a>
        <?php endforeach; ?>
      </div>
      <a class="btn btn-outline-secondary" id="qrRecord" href="<?= e(url('qr/codes/' . (int) $q['id'])) ?>" <?= $isNew ? 'hidden' : '' ?>><i class="bi bi-card-text"></i> <?= e(t('qr.open_record')) ?></a>
    </div>
  </aside>
</form>
</div>
<script>window.QR_I18N = <?= json_encode([
    'saving' => t('qr.saving'), 'verify_ok' => t('qr.verify_ok'), 'verify_fail' => t('qr.verify_fail'), 'verify_pending' => t('qr.verify_pending'),
    'no_issue' => t('qr.chk.none'), 'error' => t('qr.err.generic'), 'invalid' => t('qr.preview_invalid'), 'uploaded' => t('qr.uploaded'),
    'version' => t('qr.version_fmt'), 'decoded_in' => t('qr.decoded_in'), 'unsaved' => t('qr.unsaved'),
    'types' => array_combine(array_keys($types), array_map(static fn($t) => t('qr.type.' . $t), array_keys($types))),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= e(asset('js/qr-studio.js')) ?>"></script>
