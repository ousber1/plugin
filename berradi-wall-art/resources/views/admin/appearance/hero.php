<?php
$this->layout('layouts/admin', ['title' => $title]);
use App\Services\HeroStudio;

$g = fn (string $k, string $default = '') => (string) old($k, (string) setting($k, $default));
$txt = fn (string $k) => (string) old('hero_' . $k, $values[$k] ?? '');
$style = old('hero_style', $saved);
$source = $g('hero_source', 'best');
$tone = $g('hero_tone', 'dark');
$pickedOld = old('hero_products', null);
$picked = is_array($pickedOld) ? array_map('intval', $pickedOld) : $picked;
$img = (string) setting('hero_image', '');
$imgM = (string) setting('hero_image_mobile', '');
$err = fn (string $k) => error($k) !== null ? '<div class="invalid-feedback d-block">' . e((string) error($k)) . '</div>' : '';
$fields = [
    'eyebrow' => ['input', 80, 'eyebrow_ph'], 'title' => ['input', 140, 'title_ph'], 'subtitle' => ['textarea', 320, 'subtitle_ph'],
    'btn1_label' => ['input', 40, null], 'btn2_label' => ['input', 40, null], 'points' => ['textarea', 300, 'points_ph'],
];
?>
<p class="text-muted-bwa small mb-3"><?= e(__('hero.admin_intro')) ?></p>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>

<form method="post" action="<?= e(route('admin.appearance.hero.save')) ?>" enctype="multipart/form-data" novalidate data-hero-admin>
    <?= csrf_field() ?>

    <div class="admin-card mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
                <div><h2 class="h6 mb-1"><?= e(__('hero.step_design')) ?></h2><p class="small text-muted-bwa mb-0"><?= e(__('hero.step_design_help')) ?></p></div>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e(route('home')) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i><?= e(__('hero.open_home')) ?></a>
            </div>
            <div class="hsx-grid">
                <?php foreach (array_merge(['theme'], HeroStudio::STYLES) as $s): ?>
                    <label class="hsx-card<?= $s === 'theme' ? ' hsx-card-theme' : '' ?><?= $saved === $s ? ' is-current' : '' ?>">
                        <input type="radio" name="hero_style" value="<?= e($s) ?>" <?= $style === $s ? 'checked' : '' ?> data-hero-style>
                        <span class="hsx-thumb hsx-<?= e($s) ?>" aria-hidden="true"><i></i><i></i><i></i><i></i><b></b><b></b></span>
                        <span class="hsx-meta">
                            <strong><?= e(__('hero.style_' . $s)) ?><?php if ($saved === $s): ?> <span class="badge-status is-success ms-1"><?= e(__('hero.online')) ?></span><?php endif; ?></strong>
                            <small><?= e(__('hero.style_' . $s . '_text')) ?><?php if ($s === 'theme'): ?> (<?= e(__('hero.style_' . ($themeHero ?? 'classic'))) ?>)<?php endif; ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="hsx-preview mt-4">
                <div class="hsx-preview-bar">
                    <span><i class="bi bi-eye me-1"></i><?= e(__('hero.preview')) ?> · <strong data-hero-preview-name><?= e(__('hero.style_' . $style)) ?></strong></span>
                    <span class="btn-group btn-group-sm" role="group" aria-label="<?= e(__('hero.preview_size')) ?>">
                        <button type="button" class="btn btn-outline-secondary active" data-hero-device="desktop"><i class="bi bi-display"></i></button>
                        <button type="button" class="btn btn-outline-secondary" data-hero-device="mobile"><i class="bi bi-phone"></i></button>
                    </span>
                </div>
                <div class="hsx-frame-wrap" data-hero-frame-wrap>
                    <iframe title="<?= e(__('hero.preview')) ?>" src="<?= e(route('home') . '?hero_preview=' . rawurlencode($style)) ?>" data-hero-iframe data-base="<?= e(route('home')) ?>" loading="lazy"></iframe>
                </div>
                <p class="small text-muted-bwa mt-2 mb-0"><i class="bi bi-info-circle me-1"></i><?= e(__('hero.preview_help')) ?></p>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-7">
            <div class="admin-card mb-4">
                <div class="card-body">
                    <h2 class="h6 mb-1"><?= e(__('hero.step_texts')) ?></h2>
                    <p class="small text-muted-bwa"><?= e(__('hero.step_texts_help')) ?></p>
                    <?php foreach ($fields as $k => [$type, $max, $ph]): ?>
                        <div class="row g-2 mb-3">
                            <?php foreach (['' => 'FR', '_ar' => 'AR'] as $suf => $lang): $name = 'hero_' . $k . $suf; ?>
                                <div class="col-md-6">
                                    <label class="form-label small" for="<?= e($name) ?>"><?= e(__('hero.f_' . $k)) ?> <span class="text-muted-bwa">(<?= $lang ?>)</span></label>
                                    <?php if ($type === 'input'): ?>
                                        <input class="form-control form-control-sm" id="<?= e($name) ?>" name="<?= e($name) ?>" maxlength="<?= $max ?>" value="<?= e($txt($k . $suf)) ?>" <?= $suf ? 'dir="rtl"' : '' ?> <?= $ph ? 'placeholder="' . e(__('hero.' . $ph)) . '"' : '' ?>>
                                    <?php else: ?>
                                        <textarea class="form-control form-control-sm" id="<?= e($name) ?>" name="<?= e($name) ?>" rows="3" maxlength="<?= $max ?>" <?= $suf ? 'dir="rtl"' : '' ?> <?= $ph ? 'placeholder="' . e(__('hero.' . $ph)) . '"' : '' ?>><?= e($txt($k . $suf)) ?></textarea>
                                    <?php endif; ?>
                                    <?= $err($name) ?>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($k === 'title'): ?><div class="col-12"><small class="text-muted-bwa"><?= e(__('hero.title_help')) ?></small></div><?php endif; ?>
                            <?php if ($k === 'btn1_label' || $k === 'btn2_label'): $u = $k === 'btn1_label' ? 'hero_btn1_url' : 'hero_btn2_url'; ?>
                                <div class="col-12">
                                    <label class="form-label small" for="<?= $u ?>"><?= e(__('hero.' . ($k === 'btn1_label' ? 'btn1_url' : 'btn2_url'))) ?></label>
                                    <input class="form-control form-control-sm" id="<?= $u ?>" name="<?= $u ?>" maxlength="500" dir="ltr" value="<?= e($g($u)) ?>" placeholder="<?= e($k === 'btn1_label' ? '/custom-wall-art' : '/shop') ?>">
                                    <?= $err($u) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <small class="text-muted-bwa d-block"><?= e(__('hero.defaults_help')) ?></small>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="admin-card mb-4">
                <div class="card-body">
                    <h2 class="h6 mb-1"><?= e(__('hero.step_photos')) ?></h2>
                    <p class="small text-muted-bwa"><?= e(__('hero.step_photos_help')) ?></p>
                    <label class="form-label small" for="hero_source"><?= e(__('hero.source')) ?></label>
                    <select class="form-select form-select-sm mb-3" id="hero_source" name="hero_source" data-hero-source>
                        <?php foreach (HeroStudio::SOURCES as $s): ?><option value="<?= e($s) ?>" <?= $source === $s ? 'selected' : '' ?>><?= e(__('hero.src_' . $s)) ?></option><?php endforeach; ?>
                    </select>
                    <div class="mb-3" data-hero-for="picked">
                        <p class="form-label small mb-1"><?= e(__('hero.picked')) ?></p>
                        <?php for ($i = 0; $i < HeroStudio::MAX_PICKED; $i++): ?>
                            <select class="form-select form-select-sm mb-1" name="hero_products[]" aria-label="<?= e(__('hero.picked') . ' ' . ($i + 1)) ?>">
                                <option value=""><?= e(__('packs.choose_product')) ?></option>
                                <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>" <?= ($picked[$i] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?>
                            </select>
                        <?php endfor; ?>
                        <?= $err('hero_products') ?>
                    </div>
                    <div class="mb-3" data-hero-for="category">
                        <label class="form-label small" for="hero_category"><?= e(__('hero.category')) ?></label>
                        <select class="form-select form-select-sm" id="hero_category" name="hero_category">
                            <option value="0">—</option>
                            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $g('hero_category', '0') === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select>
                        <?= $err('hero_category') ?>
                    </div>
                    <hr>
                    <p class="small fw-semibold mb-1"><?= e(__('hero.bg_image')) ?></p>
                    <p class="small text-muted-bwa"><?= e(__('hero.bg_image_help')) ?></p>
                    <?php foreach (['hero_image' => [$img, 'image_desktop'], 'hero_image_mobile' => [$imgM, 'image_mobile']] as $k => [$cur, $label]): ?>
                        <div class="mb-3">
                            <label class="form-label small" for="<?= $k ?>"><?= e(__('hero.' . $label)) ?></label>
                            <?php if ($cur !== ''): ?>
                                <div class="d-flex align-items-center gap-2 mb-1"><img src="<?= e(upload_url($cur)) ?>" alt="" class="hsx-current"><label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="<?= $k ?>_remove" value="1"> <?= e(__('hero.remove_image')) ?></label></div>
                            <?php endif; ?>
                            <input class="form-control form-control-sm" type="file" id="<?= $k ?>" name="<?= $k ?>" accept="image/jpeg,image/png,image/webp">
                            <?= $err($k) ?>
                        </div>
                    <?php endforeach; ?>
                    <label class="form-label small" for="hero_overlay"><?= e(__('hero.overlay')) ?> <output class="fw-semibold" data-hero-overlay-out><?= (int) $g('hero_overlay', '45') ?> %</output></label>
                    <input type="range" class="form-range" id="hero_overlay" name="hero_overlay" min="0" max="85" step="5" value="<?= (int) $g('hero_overlay', '45') ?>" data-hero-overlay>
                </div>
            </div>

            <div class="admin-card mb-4">
                <div class="card-body">
                    <h2 class="h6 mb-3"><?= e(__('hero.step_look')) ?></h2>
                    <p class="form-label small mb-1"><?= e(__('hero.tone')) ?></p>
                    <div class="hsx-tones mb-3">
                        <?php foreach (HeroStudio::TONES as $t): ?>
                            <label class="hsx-tone"><input type="radio" name="hero_tone" value="<?= e($t) ?>" <?= $tone === $t ? 'checked' : '' ?> data-hero-tone><span class="hsx-sw hsx-sw-<?= e($t) ?>"></span><small><?= e(__('hero.tone_' . $t)) ?></small></label>
                        <?php endforeach; ?>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6" data-hero-for-tone="custom">
                            <label class="form-label small" for="hero_bg"><?= e(__('hero.bg')) ?></label>
                            <input type="color" class="form-control form-control-color w-100" id="hero_bg" name="hero_bg" value="<?= e(HeroStudio::color($g('hero_bg')) ?? '#1b1916') ?>">
                            <?= $err('hero_bg') ?>
                        </div>
                        <div class="col-6">
                            <label class="form-label small" for="hero_accent"><?= e(__('hero.accent')) ?></label>
                            <input type="color" class="form-control form-control-color w-100" id="hero_accent" name="hero_accent" value="<?= e(HeroStudio::color($g('hero_accent')) ?? '#c6a66b') ?>">
                            <label class="form-check small mt-1"><input class="form-check-input" type="checkbox" name="hero_accent_default" value="1" <?= HeroStudio::color((string) setting('hero_accent', '')) === null ? 'checked' : '' ?>> <?= e(__('hero.accent_default')) ?></label>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small" for="hero_height"><?= e(__('hero.height')) ?></label>
                            <select class="form-select form-select-sm" id="hero_height" name="hero_height">
                                <?php foreach (HeroStudio::HEIGHTS as $h): ?><option value="<?= e($h) ?>" <?= $g('hero_height', 'normal') === $h ? 'selected' : '' ?>><?= e(__('hero.h_' . $h)) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small" for="hero_align"><?= e(__('hero.align')) ?></label>
                            <select class="form-select form-select-sm" id="hero_align" name="hero_align">
                                <option value="start" <?= $g('hero_align', 'start') === 'start' ? 'selected' : '' ?>><?= e(__('hero.align_start')) ?></option>
                                <option value="center" <?= $g('hero_align', 'start') === 'center' ? 'selected' : '' ?>><?= e(__('hero.align_center')) ?></option>
                            </select>
                        </div>
                    </div>
                    <?php foreach (['hero_animate' => ['animate', true], 'hero_show_rating' => ['show_rating', true], 'hero_show_search' => ['show_search', false]] as $k => [$l, $def]): ?>
                        <label class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" name="<?= $k ?>" value="1" <?= (bool) setting($k, $def) ? 'checked' : '' ?>><span class="form-check-label small"><?= e(__('hero.' . $l)) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="hsx-save">
        <span class="small text-muted-bwa"><?= e(__('hero.save_help')) ?></span>
        <button class="btn btn-bwa" type="submit"><i class="bi bi-check2 me-1"></i><?= e(__('hero.save')) ?></button>
    </div>
</form>
<script type="application/json" data-hero-names><?= json_encode(array_combine(array_merge(['theme'], HeroStudio::STYLES), array_map(fn ($s) => __('hero.style_' . $s), array_merge(['theme'], HeroStudio::STYLES))), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
