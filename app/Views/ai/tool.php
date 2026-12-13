<?php
/**
 * Espace de travail d'un outil IA (générateur, retouche, identité, réseaux sociaux, photo produit, rédaction).
 * Panneau gauche : saisie ; centre : résultats ; droite : projet, modèle et réglages de génération.
 * Variables : $tool, $kind, $project, $boot
 */
use App\Core\Lang;
use App\Services\Ai\AiDesign;
use App\Services\Ai\AiPrompts;

$gen = can('ai.generate');
$styles = AiDesign::STYLES;
$styleSelect = static function (string $id, string $sel = '') use ($styles): string {
    $o = '<select class="form-select form-select-sm" id="' . $id . '"><option value="">' . e(t('ai.any_style')) . '</option>';
    foreach ($styles as $s) { $o .= '<option value="' . e($s) . '"' . ($s === $sel ? ' selected' : '') . '>' . e(t('ai.style.' . $s)) . '</option>'; }
    return $o . '</select>';
};
$langSelect = static function (string $id, bool $withNone = false): string {
    $o = '<select class="form-select form-select-sm" id="' . $id . '">' . ($withNone ? '<option value="">' . e(t('ai.no_text')) . '</option>' : '');
    foreach (AiPrompts::LANGUAGES as $l) { $o .= '<option value="' . e($l) . '">' . e(t('ai.lang.' . $l)) . '</option>'; }
    return $o . '</select>';
};
$fmtSelect = static function (string $id, string $sel, ?string $only = null): string {
    $o = '<select class="form-select form-select-sm" id="' . $id . '">';
    foreach (AiDesign::FORMATS as $k => [$u, $w, $h]) {
        if ($only && $u !== $only) { continue; }
        $o .= '<option value="' . e($k) . '" data-w="' . $w . '" data-h="' . $h . '" data-u="' . $u . '"' . ($k === $sel ? ' selected' : '') . '>' . e(t('ai.fmt.' . $k)) . ' — ' . (int) $w . '×' . (int) $h . ' ' . $u . '</option>';
    }
    return $o . '</select>';
};
$op = ['generator' => 'text_to_image', 'image-editor' => 'image_edit', 'branding' => 'text', 'social' => 'text_to_image', 'product' => 'text_to_image', 'copywriter' => 'text'][$tool];
?>
<div class="ai-app ai-studio" data-tool="<?= e($tool) ?>" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<script type="application/json" id="aiBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php \App\Core\View::partial('ai_head', ['icon' => ['generator' => 'bi-magic', 'image-editor' => 'bi-brush', 'branding' => 'bi-gem', 'social' => 'bi-instagram', 'product' => 'bi-camera', 'copywriter' => 'bi-chat-quote'][$tool],
    'title' => t('ai.menu.' . $tool), 'sub' => t('ai.home.tool.' . $tool), 'back' => 'ai/' . $tool]); ?>

<?php if (!$gen): ?><div class="alert alert-secondary small"><?= e(t('ai.read_only')) ?></div><?php endif; ?>
<?php if (empty($boot['caps'][$op]) && $tool !== 'image-editor'): ?>
  <div class="alert alert-warning small"><i class="bi bi-plug"></i> <?= e(t('ai.no_provider_for', ['op' => t('ai.op.' . $op)])) ?> <?php if (can('ai.manage')): ?><a class="alert-link" href="<?= e(url('ai/providers')) ?>"><?= e(t('ai.home.configure')) ?></a><?php endif; ?></div>
<?php endif; ?>

<div class="ai-studio-body">
  <!-- ============ Panneau gauche : saisie ============ -->
  <aside class="ai-panel ai-left" aria-label="<?= e(t('ai.inputs')) ?>">
  <?php if ($tool === 'generator'): ?>
    <div class="vstack gap-2">
      <div><label class="form-label small" for="gCat"><?= e(t('ai.category')) ?></label><select class="form-select form-select-sm" id="gCat">
        <?php foreach (AiDesign::CATEGORIES as $c): ?><option value="<?= e($c) ?>"<?= $c === 'flyer' ? ' selected' : '' ?>><?= e(t('ai.cat.' . $c)) ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label small" for="gDesc"><?= e(t('ai.gen.description')) ?> *</label><textarea class="form-control form-control-sm" id="gDesc" rows="4" maxlength="3000" placeholder="<?= e(t('ai.gen.description_ph')) ?>"></textarea></div>
      <div><span class="form-label small d-block"><?= e(t('ai.style')) ?></span><div class="ai-chips" role="radiogroup" aria-label="<?= e(t('ai.style')) ?>">
        <?php foreach ($styles as $i => $s): ?><input type="radio" class="btn-check" name="gStyle" id="gs<?= $i ?>" value="<?= e($s) ?>"<?= $s === 'modern' ? ' checked' : '' ?>><label class="btn btn-sm btn-outline-secondary" for="gs<?= $i ?>"><?= e(t('ai.style.' . $s)) ?></label><?php endforeach; ?>
      </div></div>
      <div><div class="d-flex justify-content-between"><label class="form-label small mb-1" for="gPalOn"><?= e(t('ai.palette')) ?></label><div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" id="gPalOn"></div></div>
        <div class="d-flex gap-1" id="gPal"><?php foreach (['#0b0b0c', '#d4a017', '#ffffff', '#1d4ed8', '#e11d48'] as $i => $c): ?><input type="color" class="form-control form-control-color form-control-sm" value="<?= $c ?>" aria-label="<?= e(t('ai.palette')) ?> <?= $i + 1 ?>"><?php endforeach; ?></div></div>
      <div class="row g-2">
        <div class="col-7"><label class="form-label small" for="gFmt"><?= e(t('ai.format')) ?></label><?= $fmtSelect('gFmt', 'a5') ?></div>
        <div class="col-5"><label class="form-label small" for="gLang"><?= e(t('ai.gen.text_lang')) ?></label><?= $langSelect('gLang', true) ?></div>
      </div>
      <div class="form-text mt-0"><?= e(t('ai.gen.text_help')) ?></div>
      <div><label class="form-label small" for="gAud"><?= e(t('ai.audience')) ?></label><input class="form-control form-control-sm" id="gAud" maxlength="300" placeholder="<?= e(t('ai.audience_ph')) ?>"></div>
      <div><label class="form-label small" for="gBrand"><?= e(t('ai.gen.brand')) ?></label><input class="form-control form-control-sm" id="gBrand" maxlength="500" placeholder="<?= e(t('ai.gen.brand_ph')) ?>"></div>
      <div><label class="form-label small" for="gRefs"><?= e(t('ai.gen.references')) ?></label><input class="form-control form-control-sm" type="file" id="gRefs" accept="image/png,image/jpeg,image/webp" multiple></div>
      <div><label class="form-label small" for="gLogo"><?= e(t('ai.gen.logo')) ?></label><input class="form-control form-control-sm" type="file" id="gLogo" accept="image/png,image/jpeg,image/webp,image/svg+xml"></div>
      <div class="form-text mt-0"><?= e(t('ai.gen.references_help')) ?></div>
      <div><label class="form-label small" for="gInstr"><?= e(t('ai.instructions')) ?></label><textarea class="form-control form-control-sm" id="gInstr" rows="2" maxlength="1500"></textarea></div>
    </div>

  <?php elseif ($tool === 'image-editor'): ?>
    <div class="vstack gap-2">
      <div><label class="form-label small" for="ieFile"><?= e(t('ai.ie.source')) ?></label><input class="form-control form-control-sm" type="file" id="ieFile" accept="image/png,image/jpeg,image/webp"></div>
      <div class="ai-mini-grid" id="ieAssets" aria-label="<?= e(t('ai.files')) ?>"></div>
      <hr class="my-1">
      <div class="small fw-semibold"><?= e(t('ai.ie.ai_tools')) ?></div>
      <div class="ai-toolbtns" id="ieTools">
        <?php foreach (['remove_bg' => 'bi-eraser', 'replace_bg' => 'bi-image', 'remove_object' => 'bi-bandaid', 'expand' => 'bi-arrows-angle-expand', 'enhance' => 'bi-stars', 'upscale' => 'bi-zoom-in',
            'restore' => 'bi-clock-history', 'isolate' => 'bi-scissors', 'color' => 'bi-palette2', 'variation' => 'bi-shuffle'] as $k => $ic): ?>
          <input type="radio" class="btn-check" name="ieTool" id="iet_<?= e($k) ?>" value="<?= e($k) ?>"<?= $k === 'remove_bg' ? ' checked' : '' ?>><label class="btn btn-sm btn-outline-secondary" for="iet_<?= e($k) ?>"><i class="bi <?= e($ic) ?>"></i> <?= e(t('ai.ie.' . $k)) ?></label>
        <?php endforeach; ?>
      </div>
      <div class="ai-opt" data-for="replace_bg"><label class="form-label small" for="ieBg"><?= e(t('ai.ie.new_bg')) ?></label><input class="form-control form-control-sm" id="ieBg" maxlength="500" placeholder="<?= e(t('ai.ie.new_bg_ph')) ?>"></div>
      <div class="ai-opt" data-for="remove_object"><div class="small text-body-secondary mb-1"><?= e(t('ai.ie.mask_help')) ?></div>
        <label class="form-label small" for="ieBrush"><?= e(t('ai.ie.brush')) ?></label><input type="range" class="form-range" id="ieBrush" min="5" max="200" value="40">
        <button class="btn btn-sm btn-outline-secondary" type="button" id="ieMaskClear"><i class="bi bi-x-circle"></i> <?= e(t('ai.ie.mask_clear')) ?></button></div>
      <div class="ai-opt" data-for="expand"><div class="row g-1">
        <?php foreach (['top', 'right', 'bottom', 'left'] as $sd): ?><div class="col-6"><label class="form-label small mb-0" for="ieX_<?= $sd ?>"><?= e(t('ai.ie.side_' . $sd)) ?> %</label><input class="form-control form-control-sm" type="number" id="ieX_<?= $sd ?>" min="0" max="100" value="<?= in_array($sd, ['left', 'right'], true) ? 25 : 0 ?>"></div><?php endforeach; ?></div></div>
      <div class="ai-opt" data-for="upscale"><label class="form-label small" for="ieScale"><?= e(t('ai.ie.scale')) ?></label><select class="form-select form-select-sm" id="ieScale"><option value="2">× 2</option><option value="4">× 4</option></select></div>
      <div><label class="form-label small" for="ieExtra"><?= e(t('ai.instructions')) ?></label><input class="form-control form-control-sm" id="ieExtra" maxlength="800"></div>
      <hr class="my-1">
      <details><summary class="small fw-semibold"><?= e(t('ai.ie.local_tools')) ?></summary>
        <div class="small text-body-secondary my-1"><?= e(t('ai.ie.local_help')) ?></div>
        <?php foreach (['brightness' => [-100, 100, 0], 'contrast' => [-100, 100, 0], 'saturation' => [-100, 100, 0], 'warmth' => [-100, 100, 0]] as $k => [$mn, $mx, $v]): ?>
          <label class="form-label small mb-0" for="ieL_<?= $k ?>"><?= e(t('ai.ie.l_' . $k)) ?></label><input type="range" class="form-range" id="ieL_<?= $k ?>" min="<?= $mn ?>" max="<?= $mx ?>" value="<?= $v ?>">
        <?php endforeach; ?>
        <div class="d-flex flex-wrap gap-1 mt-1">
          <button class="btn btn-sm btn-outline-dark" type="button" id="ieLocalColor"><?= e(t('ai.ie.apply_local')) ?></button>
          <button class="btn btn-sm btn-outline-dark" type="button" id="ieLocalResize"><?= e(t('ai.ie.resize2')) ?></button>
        </div>
        <label class="form-label small mb-0 mt-2" for="ieTol"><?= e(t('ai.ie.flat_bg')) ?></label>
        <div class="d-flex gap-1 align-items-center"><input type="range" class="form-range" id="ieTol" min="2" max="120" value="28"><button class="btn btn-sm btn-outline-dark text-nowrap" type="button" id="ieLocalBg"><?= e(t('ai.ie.remove_flat')) ?></button></div>
      </details>
    </div>

  <?php elseif ($tool === 'branding'): ?>
    <div class="vstack gap-2">
      <div><label class="form-label small" for="bName"><?= e(t('ai.br.name')) ?></label><input class="form-control form-control-sm" id="bName" maxlength="120" placeholder="<?= e(t('ai.br.name_ph')) ?>"></div>
      <div><label class="form-label small" for="bAct"><?= e(t('ai.br.activity')) ?> *</label><input class="form-control form-control-sm" id="bAct" maxlength="300" placeholder="<?= e(t('ai.br.activity_ph')) ?>"></div>
      <div><label class="form-label small" for="bVal"><?= e(t('ai.br.values')) ?></label><input class="form-control form-control-sm" id="bVal" maxlength="300"></div>
      <div><label class="form-label small" for="bAud"><?= e(t('ai.audience')) ?></label><input class="form-control form-control-sm" id="bAud" maxlength="300"></div>
      <div class="row g-2"><div class="col-6"><label class="form-label small" for="bStyle"><?= e(t('ai.style')) ?></label><?= $styleSelect('bStyle', 'modern') ?></div>
        <div class="col-6"><label class="form-label small" for="bLang"><?= e(t('ai.language')) ?></label><?= $langSelect('bLang') ?></div></div>
      <div><label class="form-label small" for="bColors"><?= e(t('ai.br.colors')) ?></label><input class="form-control form-control-sm" id="bColors" maxlength="200" placeholder="<?= e(t('ai.br.colors_ph')) ?>"></div>
      <div class="form-text"><?= e(t('ai.br.help')) ?></div>
      <hr class="my-1">
      <div class="small fw-semibold"><?= e(t('ai.br.logo_title')) ?></div>
      <textarea class="form-control form-control-sm" id="bLogoPrompt" rows="3" maxlength="2000" placeholder="<?= e(t('ai.br.logo_ph')) ?>"></textarea>
      <button class="btn btn-sm btn-outline-dark" type="button" id="bLogoGo"<?= $gen ? '' : ' disabled' ?>><i class="bi bi-gem"></i> <?= e(t('ai.br.logo_go')) ?></button>
      <div class="form-text mt-0"><?= e(t('ai.br.vector_note')) ?></div>
    </div>

  <?php elseif ($tool === 'social'): ?>
    <div class="vstack gap-2">
      <div class="row g-2"><div class="col-7"><label class="form-label small" for="sFmt"><?= e(t('ai.format')) ?></label><?= $fmtSelect('sFmt', 'ig_post', 'px') ?></div>
        <div class="col-5"><label class="form-label small" for="sLang"><?= e(t('ai.language')) ?></label><?= $langSelect('sLang') ?></div></div>
      <div><label class="form-label small" for="sBrief"><?= e(t('ai.so.brief')) ?> *</label><textarea class="form-control form-control-sm" id="sBrief" rows="4" maxlength="3000" placeholder="<?= e(t('ai.so.brief_ph')) ?>"></textarea></div>
      <div><label class="form-label small" for="sVisual"><?= e(t('ai.so.visual')) ?></label><textarea class="form-control form-control-sm" id="sVisual" rows="2" maxlength="1500" placeholder="<?= e(t('ai.so.visual_ph')) ?>"></textarea></div>
      <div class="row g-2">
        <div class="col-6"><label class="form-label small" for="sStyle"><?= e(t('ai.style')) ?></label><?= $styleSelect('sStyle', 'modern') ?></div>
        <div class="col-6"><label class="form-label small" for="sTone"><?= e(t('ai.tone')) ?></label><select class="form-select form-select-sm" id="sTone"><?php foreach (AiPrompts::TONES as $tn): ?><option value="<?= e($tn) ?>"><?= e(t('ai.tone.' . $tn)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="sPlat"><?= e(t('ai.platform')) ?></label><select class="form-select form-select-sm" id="sPlat"><?php foreach (['instagram', 'facebook', 'tiktok', 'whatsapp'] as $pl): ?><option value="<?= e($pl) ?>"><?= e(t('ai.platform.' . $pl)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="sN"><?= e(t('ai.so.variations')) ?></label><select class="form-select form-select-sm" id="sN"><option>1</option><option selected>2</option><option>3</option><option>4</option></select></div>
      </div>
      <div><span class="form-label small d-block"><?= e(t('ai.so.brand_colors')) ?></span><div class="d-flex gap-1"><input type="color" class="form-control form-control-color form-control-sm" id="sC1" value="#0b0b0c" aria-label="1"><input type="color" class="form-control form-control-color form-control-sm" id="sC2" value="#d4a017" aria-label="2"><input type="color" class="form-control form-control-color form-control-sm" id="sC3" value="#ffffff" aria-label="3"></div></div>
      <div><label class="form-label small" for="sLogo"><?= e(t('ai.gen.logo')) ?></label><input class="form-control form-control-sm" type="file" id="sLogo" accept="image/png,image/svg+xml,image/webp,image/jpeg"></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="sContact" checked><label class="form-check-label small" for="sContact"><?= e(t('ai.so.contact')) ?></label></div>
      <input class="form-control form-control-sm" id="sContactText" maxlength="200" value="<?= e(trim($boot['company']['phone'] . '  ' . $boot['company']['website'])) ?>" aria-label="<?= e(t('ai.so.contact')) ?>">
      <div class="form-text"><?= e(t('ai.so.help')) ?></div>
    </div>

  <?php elseif ($tool === 'product'): ?>
    <div class="vstack gap-2">
      <div><label class="form-label small" for="pFile"><?= e(t('ai.pr.photo')) ?> *</label><input class="form-control form-control-sm" type="file" id="pFile" accept="image/png,image/jpeg,image/webp"></div>
      <div class="ai-mini-grid" id="pAssets"></div>
      <div><label class="form-label small" for="pCut"><?= e(t('ai.pr.cutout')) ?></label><select class="form-select form-select-sm" id="pCut">
        <option value="ai"><?= e(t('ai.pr.cut_ai')) ?></option><option value="local"><?= e(t('ai.pr.cut_local')) ?></option><option value="none"><?= e(t('ai.pr.cut_none')) ?></option></select></div>
      <div><span class="form-label small d-block"><?= e(t('ai.pr.scene')) ?></span><div class="ai-chips">
        <?php foreach (['marble', 'wood', 'nature', 'kitchen', 'beach', 'podium', 'riad', 'festive', 'bathroom', 'tech'] as $i => $sc): ?><input type="radio" class="btn-check" name="pScene" id="psc<?= $i ?>" value="<?= e($sc) ?>"<?= $i === 0 ? ' checked' : '' ?>><label class="btn btn-sm btn-outline-secondary" for="psc<?= $i ?>"><?= e(t('ai.pr.scene_' . $sc)) ?></label><?php endforeach; ?>
      </div></div>
      <div><label class="form-label small" for="pCustom"><?= e(t('ai.pr.custom_scene')) ?></label><input class="form-control form-control-sm" id="pCustom" maxlength="600"></div>
      <div class="row g-2">
        <div class="col-6"><label class="form-label small" for="pStyle"><?= e(t('ai.style')) ?></label><?= $styleSelect('pStyle', 'premium') ?></div>
        <div class="col-6"><label class="form-label small" for="pLight"><?= e(t('ai.pr.light')) ?></label><select class="form-select form-select-sm" id="pLight"><?php foreach (['soft', 'golden', 'spot', 'daylight', 'neon'] as $lt): ?><option value="<?= e($lt) ?>"><?= e(t('ai.pr.light_' . $lt)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="pRatio"><?= e(t('ai.pr.ratio')) ?></label><select class="form-select form-select-sm" id="pRatio"><option value="1">1:1</option><option value="0.8">4:5</option><option value="0.5625">9:16</option><option value="1.5">3:2</option></select></div>
        <div class="col-6"><label class="form-label small" for="pN"><?= e(t('ai.so.variations')) ?></label><select class="form-select form-select-sm" id="pN"><option>1</option><option selected>2</option><option>3</option><option>4</option></select></div>
      </div>
      <label class="form-label small mb-0" for="pScale"><?= e(t('ai.pr.size')) ?></label><input type="range" class="form-range" id="pScale" min="25" max="90" value="58">
      <label class="form-label small mb-0" for="pY"><?= e(t('ai.pr.position')) ?></label><input type="range" class="form-range" id="pY" min="30" max="95" value="78">
      <div class="form-check"><input class="form-check-input" type="checkbox" id="pShadow" checked><label class="form-check-label small" for="pShadow"><?= e(t('ai.pr.shadow')) ?></label></div>
      <div class="alert alert-light border small mb-0"><i class="bi bi-shield-check"></i> <?= e(t('ai.pr.preserve')) ?></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="pBlend"><label class="form-check-label small" for="pBlend"><?= e(t('ai.pr.blend')) ?></label></div>
    </div>

  <?php else: /* copywriter */ ?>
    <div class="vstack gap-2">
      <div><label class="form-label small" for="cType"><?= e(t('ai.cw.type')) ?></label><select class="form-select form-select-sm" id="cType"><?php foreach (AiPrompts::COPY_TYPES as $ct): ?><option value="<?= e($ct) ?>"><?= e(t('ai.cw.type.' . $ct)) ?></option><?php endforeach; ?></select></div>
      <div class="row g-2">
        <div class="col-6"><label class="form-label small" for="cLang"><?= e(t('ai.language')) ?></label><?= $langSelect('cLang') ?></div>
        <div class="col-6"><label class="form-label small" for="cTone"><?= e(t('ai.tone')) ?></label><select class="form-select form-select-sm" id="cTone"><?php foreach (AiPrompts::TONES as $tn): ?><option value="<?= e($tn) ?>"><?= e(t('ai.tone.' . $tn)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="cPlat"><?= e(t('ai.platform')) ?></label><select class="form-select form-select-sm" id="cPlat"><?php foreach (AiPrompts::PLATFORMS as $pl): ?><option value="<?= e($pl) ?>"><?= e(t('ai.platform.' . $pl)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="cLen"><?= e(t('ai.cw.length')) ?></label><select class="form-select form-select-sm" id="cLen"><option value="short"><?= e(t('ai.cw.short')) ?></option><option value="medium" selected><?= e(t('ai.cw.medium')) ?></option><option value="long"><?= e(t('ai.cw.long')) ?></option></select></div>
        <div class="col-6"><label class="form-label small" for="cN"><?= e(t('ai.cw.variants')) ?></label><select class="form-select form-select-sm" id="cN"><option>1</option><option>2</option><option selected>3</option><option>4</option><option>5</option><option>6</option></select></div>
      </div>
      <div><label class="form-label small" for="cAud"><?= e(t('ai.audience')) ?></label><input class="form-control form-control-sm" id="cAud" maxlength="300" placeholder="<?= e(t('ai.audience_ph')) ?>"></div>
      <div><label class="form-label small" for="cBrief"><?= e(t('ai.cw.brief')) ?> *</label><textarea class="form-control form-control-sm" id="cBrief" rows="6" maxlength="4000" placeholder="<?= e(t('ai.cw.brief_ph')) ?>"></textarea></div>
      <div class="form-text"><?= e(t('ai.cw.help')) ?></div>
    </div>
  <?php endif; ?>
  </aside>

  <!-- ============ Centre : résultats ============ -->
  <main class="ai-center">
    <div class="ai-status d-none" id="aiStatus" role="status"><span class="spinner-border spinner-border-sm"></span> <span data-text></span></div>
    <?php if ($tool === 'image-editor'): ?>
      <div class="ai-compare" id="ieCompare">
        <div class="ai-compare-empty text-body-secondary" id="ieEmpty"><i class="bi bi-image fs-1 d-block"></i><?= e(t('ai.ie.empty')) ?></div>
        <div class="ai-compare-stage d-none" id="ieStage">
          <img id="ieBefore" alt="<?= e(t('ai.ie.before')) ?>">
          <div class="ai-compare-after" id="ieAfterWrap"><img id="ieAfter" alt="<?= e(t('ai.ie.after')) ?>"></div>
          <canvas id="ieMask" class="ai-mask d-none" aria-label="<?= e(t('ai.ie.mask')) ?>"></canvas>
          <input type="range" class="ai-compare-range" id="ieSplit" min="0" max="100" value="50" aria-label="<?= e(t('ai.ie.compare')) ?>">
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2 align-items-center mt-2" id="ieActions">
        <span class="small text-body-secondary me-auto" id="ieInfo"></span>
        <button class="btn btn-sm btn-outline-secondary" type="button" id="ieUseResult" disabled><i class="bi bi-arrow-repeat"></i> <?= e(t('ai.ie.use_result')) ?></button>
        <button class="btn btn-sm btn-outline-secondary" type="button" id="ieRestore" disabled><i class="bi bi-arrow-counterclockwise"></i> <?= e(t('ai.ie.restore_original')) ?></button>
        <button class="btn btn-sm btn-outline-secondary" type="button" id="ieMain" disabled><i class="bi bi-pin-angle"></i> <?= e(t('ai.set_main')) ?></button>
        <a class="btn btn-sm btn-outline-secondary disabled" id="ieDownload" href="#" aria-disabled="true"><i class="bi bi-download"></i> <?= e(t('ai.download')) ?></a>
        <button class="btn btn-sm btn-outline-secondary" type="button" id="ieToEditor" disabled><i class="bi bi-vector-pen"></i> <?= e(t('ai.to_editor')) ?></button>
      </div>
      <p class="small text-body-secondary mt-2 mb-0"><i class="bi bi-shield-check"></i> <?= e(t('ai.ie.never_overwrite')) ?></p>
    <?php elseif ($tool === 'branding'): ?>
      <div id="bBoard" class="ai-board"><div class="text-body-secondary text-center py-5"><i class="bi bi-gem fs-1 d-block"></i><?= e(t('ai.br.empty')) ?></div></div>
    <?php elseif ($tool === 'copywriter'): ?>
      <div id="cOut" class="vstack gap-2"><div class="text-body-secondary text-center py-5"><i class="bi bi-chat-quote fs-1 d-block"></i><?= e(t('ai.cw.empty')) ?></div></div>
    <?php endif; ?>
    <?php if ($tool !== 'copywriter'): ?>
      <div class="d-flex justify-content-between align-items-center mt-3 mb-2"><h2 class="h6 fw-bold mb-0" id="aiResultsTitle"><?= e(t('ai.results')) ?></h2>
        <button class="btn btn-sm btn-outline-secondary d-none" type="button" id="aiCompareBtn"><i class="bi bi-layout-split"></i> <?= e(t('ai.compare')) ?></button></div>
      <div class="ai-grid" id="aiResults"></div>
      <p class="small text-body-secondary d-none" id="aiResultsEmpty"><?= e(t('ai.results_empty')) ?></p>
    <?php endif; ?>
  </main>

  <!-- ============ Droite : projet et génération ============ -->
  <aside class="ai-panel ai-right" aria-label="<?= e(t('ai.generation')) ?>">
    <div class="ai-projectbox mb-3" id="aiProjectBox"></div>
    <?php if (!$project): ?>
      <div class="mb-2"><label class="form-label small" for="aiTitle"><?= e(t('ai.project_title')) ?></label><input class="form-control form-control-sm" id="aiTitle" maxlength="190"></div>
      <div class="mb-3"><label class="form-label small" for="aiCust"><?= e(t('ai.customer')) ?></label>
        <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control form-control-sm" id="aiCust" data-lookup-input autocomplete="off" placeholder="<?= e(t('ai.customer_search')) ?>"><input type="hidden" id="aiCustId" data-lookup-value></div></div>
    <?php endif; ?>
    <div class="mb-2"><label class="form-label small" for="aiModel"><?= e(t('ai.model')) ?></label><select class="form-select form-select-sm" id="aiModel"></select></div>
    <?php if (in_array($tool, ['generator', 'image-editor', 'product'], true)): ?>
    <div class="row g-2 mb-2">
      <?php if ($tool === 'generator'): ?><div class="col-6"><label class="form-label small" for="aiN"><?= e(t('ai.concepts')) ?></label><select class="form-select form-select-sm" id="aiN"><option>1</option><option selected>2</option><option>3</option><option>4</option></select></div><?php endif; ?>
      <div class="col-6"><label class="form-label small" for="aiQuality"><?= e(t('ai.quality')) ?></label><select class="form-select form-select-sm" id="aiQuality"><option value="auto"><?= e(t('ai.q.auto')) ?></option><option value="low"><?= e(t('ai.q.low')) ?></option><option value="medium" selected><?= e(t('ai.q.medium')) ?></option><option value="high"><?= e(t('ai.q.high')) ?></option></select></div>
      <?php if ($tool === 'generator'): ?><div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="aiTransparent"><label class="form-check-label small" for="aiTransparent"><?= e(t('ai.transparent_bg')) ?></label></div></div><?php endif; ?>
    </div>
    <?php endif; ?>
    <details class="mb-2" id="aiPromptBox"><summary class="small fw-semibold"><?= e(t('ai.prompt_edit')) ?></summary>
      <textarea class="form-control form-control-sm font-monospace mt-1" id="aiPrompt" rows="7" maxlength="12000" aria-label="<?= e(t('ai.prompt_edit')) ?>"></textarea>
      <div class="d-flex gap-1 mt-1"><button class="btn btn-sm btn-outline-secondary" type="button" id="aiPromptBuild"><i class="bi bi-arrow-repeat"></i> <?= e(t('ai.prompt_rebuild')) ?></button></div>
      <div class="form-text"><?= e(t('ai.prompt_help')) ?></div></details>
    <div class="d-grid gap-2">
      <button class="btn btn-dark" type="button" id="aiRun"<?= $gen ? '' : ' disabled' ?>><i class="bi bi-stars"></i> <?= e(t('ai.run.' . $tool)) ?></button>
      <button class="btn btn-outline-secondary btn-sm d-none" type="button" id="aiAgain"><i class="bi bi-arrow-clockwise"></i> <?= e(t('ai.regenerate')) ?></button>
    </div>
    <p class="small text-body-secondary mt-2 mb-0" id="aiCostNote"><?= e(t('ai.cost_note')) ?></p>
  </aside>
</div>
</div>

<div class="modal fade" id="aiCompareModal" tabindex="-1" aria-hidden="true" dir="<?= e(Lang::dir()) ?>"><div class="modal-dialog modal-xl"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><?= e(t('ai.compare')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('ai.close')) ?>"></button></div>
  <div class="modal-body"><div class="row g-2" id="aiCompareBody"></div></div>
</div></div></div>
