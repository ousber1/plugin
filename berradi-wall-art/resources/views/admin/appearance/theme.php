<?php
$this->layout('layouts/admin', ['title' => $title]);
use App\Services\Theme;

$val = fn (string $k) => (string) old($k, (string) setting('theme_' . $k, ''));
$contrast = Theme::contrast($current['text'], $current['bg']);
$accentContrast = Theme::contrast($current['accent'], $current['bg']);
?>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?= e(__('appearance.err_value')) ?></div><?php endif; ?>
<form method="post" action="<?= e(route('admin.appearance.theme.save')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="admin-card mb-4">
        <div class="card-body">
            <h2 class="h6 mb-1"><?= e(__('appearance.choose_theme')) ?></h2>
            <p class="small text-muted-bwa"><?= e(__('appearance.choose_theme_help')) ?></p>
            <div class="row g-3">
                <?php foreach (Theme::PRESETS as $key => $t): $fonts = Theme::FONTS[$t['fonts']]; ?>
                    <div class="col-sm-6 col-xl-3">
                        <label class="theme-card<?= $saved === $key ? ' is-current' : '' ?>">
                            <input type="radio" name="preset" value="<?= e($key) ?>" <?= old('preset', $saved) === $key ? 'checked' : '' ?>>
                            <span class="tc-preview" style="background:<?= e($t['bg']) ?>;color:<?= e($t['text']) ?>">
                                <span class="tc-bar" style="background:<?= e($t['nav'] === 'dark' ? $t['primary'] : '#ffffff') ?>;border-bottom:1px solid <?= e($t['line']) ?>"></span>
                                <span class="tc-title" style="font-family:'<?= e($fonts[0]) ?>',<?= e($fonts[1]) ?>"><?= e(__('appearance.preset_' . $key)) ?></span>
                                <span class="tc-btns">
                                    <span style="background:<?= e($t['accent']) ?>;border-radius:<?= e(Theme::BUTTONS[$t['buttons']]) ?>;color:<?= e(Theme::onAccent($t['accent'], $t['primary'])) ?>">Aa</span>
                                    <span style="background:<?= e($t['primary']) ?>;border-radius:<?= e(Theme::BUTTONS[$t['buttons']]) ?>;color:#fff">Aa</span>
                                </span>
                                <span class="tc-cards"><?php for ($i = 0; $i < 3; $i++): ?><span style="border-radius:<?= e(Theme::CARDS[$t['cards']][1]) ?>;background:<?= e(Theme::mix($t['accent'], '#ffffff', .8)) ?>"></span><?php endfor; ?></span>
                            </span>
                            <span class="tc-layout" aria-hidden="true">
                                <span class="tcl-header is-<?= e($t['header']) ?>"><i></i><b></b><i></i></span>
                                <span class="tcl-body is-<?= e($t['product']) ?>"><span class="tcl-gal"><i></i><i></i><i></i></span><span class="tcl-info"><i></i><i></i><i></i></span></span>
                            </span>
                            <span class="tc-meta">
                                <strong><?= e(__('appearance.preset_' . $key)) ?></strong>
                                <small><?= e(__('appearance.preset_' . $key . '_text')) ?></small>
                                <small class="text-muted-bwa"><?= e($fonts[0] . ($fonts[2] !== $fonts[0] ? ' · ' . $fonts[2] : '')) ?></small>
                                <span class="tc-chips">
                                    <span><?= e(__('appearance.lo_header_' . $t['header'])) ?></span>
                                    <span><?= e(__('appearance.lo_card_' . $t['card'])) ?></span>
                                    <span><?= e(__('appearance.lo_product_' . $t['product'])) ?></span>
                                    <span class="is-home"><i class="bi bi-house"></i> <?= e(__('appearance.lo_home_' . $t['home'])) ?></span>
                                    <span><i class="bi bi-image"></i> <?= e(__('appearance.lo_hero_' . $t['hero'])) ?></span>
                                    <span><?= e(__('appearance.lo_footer_layout_' . $t['footer_layout'])) ?></span>
                                </span>
                            </span>
                            <a class="tc-preview-link" href="<?= e(url('/') . '?theme_preview=' . $key) ?>" target="_blank" rel="noopener"><i class="bi bi-eye me-1"></i><?= e(__('appearance.preview')) ?></a>
                            <?php if ($saved === $key): ?><span class="tc-current"><i class="bi bi-check-circle-fill"></i> <?= e(__('appearance.current')) ?></span><?php endif; ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="admin-card mb-4">
        <div class="card-body">
            <h2 class="h6 mb-1"><i class="bi bi-house-gear me-1"></i><?= e(__('appearance.structure_title')) ?></h2>
            <p class="small text-muted-bwa"><?= e(__('appearance.structure_help')) ?></p>
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label class="form-label small" for="th-home-source"><?= e(__('appearance.home_source')) ?></label>
                    <select class="form-select form-select-sm" id="th-home-source" name="home_source">
                        <?php foreach (['auto', 'theme'] as $hs): ?><option value="<?= $hs ?>" <?= (string) old('home_source', (string) setting('home_source', 'auto')) === $hs ? 'selected' : '' ?>><?= e(__('appearance.home_source_' . $hs)) ?></option><?php endforeach; ?>
                    </select>
                    <div class="form-text"><?= e(__('appearance.home_source_help')) ?></div>
                </div>
                <div class="col-md-6">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="th-hero-follow" name="hero_follow" value="1" <?= \App\Services\ThemeHomes::heroFollowsTheme() ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="th-hero-follow"><?= e(__('appearance.hero_follow')) ?></label>
                    </div>
                    <div class="form-text"><?= e(__('appearance.hero_follow_help')) ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php
    // v3.1: visual picker of the home pages
    $H = \App\Services\ThemeHomes::class;
    $homeNow = $val('home');
    $themeHome = (string) Theme::PRESETS[$saved]['home'];
    ?>
    <div class="admin-card mb-4" id="home-picker">
        <div class="card-body">
            <h2 class="h6 mb-1"><i class="bi bi-house-heart me-1"></i><?= e(__('appearance.home_pick_title', ['n' => count($H::DESIGNS)])) ?></h2>
            <p class="small text-muted-bwa"><?= e(__('appearance.home_pick_help')) ?></p>
            <div class="home-picker">
                <label class="home-pick">
                    <input type="radio" name="home" value="" <?= $homeNow === '' ? 'checked' : '' ?>>
                    <span class="home-pick-body">
                        <strong><i class="bi bi-magic me-1"></i><?= e(__('appearance.follow_theme')) ?></strong>
                        <small><?= e(__('appearance.lo_home_' . $themeHome)) ?></small>
                    </span>
                </label>
                <?php foreach ($H::DESIGNS as $hd): $types = array_slice(array_column($H::spec($hd), 0), 1); ?>
                    <label class="home-pick">
                        <input type="radio" name="home" value="<?= e($hd) ?>" <?= $homeNow === $hd ? 'checked' : '' ?>>
                        <span class="home-pick-body">
                            <strong><?= e(__('appearance.lo_home_' . $hd)) ?><?php if ($hd === $themeHome): ?> <span class="badge text-bg-light"><?= e(__('appearance.home_pick_theme')) ?></span><?php endif; ?></strong>
                            <small><?= e(__('appearance.home_pick_sections', ['n' => count($types) + 1])) ?></small>
                            <span class="home-pick-blocks"><?php foreach (array_slice(array_unique($types), 0, 6) as $bt): ?><em><?= e(__('pb.block_' . $bt)) ?></em><?php endforeach; ?></span>
                        </span>
                        <a class="home-pick-preview" href="<?= e(route('home')) ?>?home_preview=<?= e($hd) ?>" target="_blank" rel="noopener"><i class="bi bi-eye me-1"></i><?= e(__('appearance.home_pick_preview')) ?></a>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="admin-card mb-4">
        <div class="card-body">
            <h2 class="h6 mb-1"><i class="bi bi-layout-wtf me-1"></i><?= e(__('appearance.layout_title')) ?></h2>
            <p class="small text-muted-bwa"><?= e(__('appearance.layout_help')) ?></p>
            <div class="row g-3">
                <?php foreach (Theme::LAYOUT as $k => $opts): if ($k === 'home') { continue; } /* v3.1: chosen with the cards above */ ?>
                    <div class="col-sm-6 col-lg-4">
                        <label class="form-label small" for="th-<?= $k ?>"><?= e(__('appearance.l_' . $k)) ?></label>
                        <select class="form-select form-select-sm" id="th-<?= $k ?>" name="<?= $k ?>">
                            <option value=""><?= e(__('appearance.follow_theme')) ?> (<?= e(__('appearance.lo_' . $k . '_' . Theme::PRESETS[$saved][$k])) ?>)</option>
                            <?php foreach ($opts as $ov): ?><option value="<?= e($ov) ?>" <?= $val($k) === $ov ? 'selected' : '' ?>><?= e(__('appearance.lo_' . $k . '_' . $ov)) ?></option><?php endforeach; ?>
                        </select>
                        <div class="form-text"><?= e(__('appearance.lh_' . $k)) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="admin-card mb-4">
        <div class="card-body">
            <h2 class="h6 mb-1"><?= e(__('appearance.customize')) ?></h2>
            <p class="small text-muted-bwa"><?= e(__('appearance.customize_help')) ?></p>
            <div class="row g-3">
                <?php foreach (['accent', 'primary', 'bg'] as $k): ?>
                    <div class="col-sm-4">
                        <label class="form-label small" for="th-<?= $k ?>"><?= e(__('appearance.f_' . $k)) ?></label>
                        <div class="input-group input-group-sm">
                            <input type="color" class="form-control form-control-color" value="<?= e($val($k) ?: $current[$k]) ?>" data-color-for="th-<?= $k ?>" aria-label="<?= e(__('appearance.f_' . $k)) ?>">
                            <input class="form-control<?= invalid($k) ?>" id="th-<?= $k ?>" name="<?= $k ?>" value="<?= e($val($k)) ?>" placeholder="<?= e(__('appearance.follow_theme')) ?>" maxlength="7" dir="ltr">
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php
                $selects = [
                    'fonts' => array_combine(array_keys(Theme::FONTS), array_map(fn ($f) => $f[0] . ($f[2] !== $f[0] ? ' + ' . $f[2] : ''), Theme::FONTS)),
                    'font_ar' => Theme::FONTS_AR,
                    'buttons' => array_combine(array_keys(Theme::BUTTONS), array_map(fn ($k) => __('appearance.buttons_' . $k), array_keys(Theme::BUTTONS))),
                    'cards' => array_combine(array_keys(Theme::CARDS), array_map(fn ($k) => __('appearance.cards_' . $k), array_keys(Theme::CARDS))),
                    'nav' => ['dark' => __('appearance.dark'), 'light' => __('appearance.light')],
                    'footer' => ['dark' => __('appearance.dark'), 'light' => __('appearance.light')],
                ];
                ?>
                <?php foreach ($selects as $k => $opts): ?>
                    <div class="col-sm-4">
                        <label class="form-label small" for="th-<?= $k ?>"><?= e(__('appearance.f_' . $k)) ?></label>
                        <select class="form-select form-select-sm" id="th-<?= $k ?>" name="<?= $k ?>">
                            <option value=""><?= e(__('appearance.follow_theme')) ?></option>
                            <?php foreach ($opts as $ov => $ol): ?><option value="<?= e($ov) ?>" <?= $val($k) === $ov ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="small mt-3 <?= $contrast < 4.5 || $accentContrast < 2 ? 'text-danger' : 'text-muted-bwa' ?>">
                <i class="bi bi-universal-access me-1"></i><?= e(__('appearance.contrast', ['ratio' => number_format($contrast, 1, ',', '')])) ?>
                <?php if ($contrast < 4.5): ?> — <?= e(__('appearance.contrast_low')) ?><?php endif; ?>
                <?php if ($accentContrast < 2): ?> — <?= e(__('appearance.accent_low')) ?><?php endif; ?>
            </div>
        </div>
    </div>
    <?php $adminStyle = admin_style(); ?>
    <div class="admin-card mb-4">
        <div class="card-header"><h2><i class="bi bi-layout-sidebar me-2"></i><?= e(__('appearance.admin_style')) ?></h2></div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-3">
                <?php foreach (['studio', 'classic'] as $as): ?>
                    <label class="admin-style-pick<?= $adminStyle === $as ? ' is-on' : '' ?>">
                        <input class="form-check-input" type="radio" name="admin_style" value="<?= $as ?>" <?= $adminStyle === $as ? 'checked' : '' ?>>
                        <span class="asp-swatch asp-<?= $as ?>"><i></i><b></b></span>
                        <span><strong><?= e(__('appearance.admin_style_' . $as)) ?></strong><small class="d-block text-muted-bwa"><?= e(__('appearance.admin_style_' . $as . '_help')) ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-bwa" type="submit"><?= e(__('appearance.save_theme')) ?></button>
        <button class="btn btn-outline-bwa" type="submit" name="reset" value="1"><?= e(__('appearance.reset_custom')) ?></button>
        <a class="btn btn-link" href="<?= e(route('home')) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i><?= e(__('admin.view_store')) ?></a>
    </div>
</form>
