<?php
/**
 * v2.9 front-end admin bar (like the WordPress toolbar) for logged-in staff. Links follow the permissions
 * computed by App\Services\AdminBar; "Analyse this page" runs a real SEO/performance check in the browser.
 */
$ab = \App\Services\AdminBar::data($vars ?? []);
$path = \App\Core\Request::current()?->path() ?? '/';
$link = fn (array $l) => '<li><a class="dropdown-item" href="' . e($l['url']) . '"><i class="bi ' . e($l['icon']) . '"></i>' . e($l['label']) . '</a></li>';
?>
<div class="bwa-adminbar" id="bwa-adminbar" data-adminbar role="navigation" aria-label="<?= e(__('adminbar.aria')) ?>">
    <div class="ab-left">
        <a class="ab-item ab-brand" href="<?= e($ab['dashboard']) ?>" title="<?= e(__('adminbar.dashboard')) ?>"><i class="bi bi-speedometer2"></i><span class="ab-text"><?= e(__('adminbar.dashboard')) ?></span></a>
        <?php if ($ab['isHome'] && $ab['home'] !== null): ?>
            <a class="ab-item ab-primary" href="<?= e($ab['home']['url']) ?>"><i class="bi bi-pencil-square"></i><span class="ab-text"><?= e($ab['home']['label']) ?></span></a>
        <?php elseif ($ab['current'] !== null): ?>
            <a class="ab-item ab-primary" href="<?= e($ab['current']['url']) ?>"><i class="bi bi-pencil-square"></i><span class="ab-text"><?= e($ab['current']['label']) ?></span></a>
        <?php endif; ?>

        <?php if ($ab['design'] !== [] || $ab['home'] !== null): ?>
            <div class="dropdown">
                <button class="ab-item" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-brush"></i><span class="ab-text"><?= e(__('adminbar.customize')) ?></span><i class="bi bi-chevron-down ab-caret"></i></button>
                <ul class="dropdown-menu ab-menu">
                    <?php if ($ab['home'] !== null && !$ab['isHome']): ?><?= $link($ab['home']) ?><?php endif; ?>
                    <?php if ($ab['current'] !== null && $ab['isHome']): ?><?= $link($ab['current']) ?><?php endif; ?>
                    <?php foreach ($ab['design'] as $l): ?><?= $link($l) ?><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($ab['themes'] !== []): ?>
            <div class="dropdown">
                <button class="ab-item" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-palette2"></i><span class="ab-text"><?= e(__('adminbar.themes')) ?></span><i class="bi bi-chevron-down ab-caret"></i></button>
                <ul class="dropdown-menu ab-menu ab-themes">
                    <li><h6 class="dropdown-header"><?= e(__('adminbar.themes_help')) ?></h6></li>
                    <?php foreach ($ab['themes'] as $key): $t = \App\Services\Theme::PRESETS[$key]; ?>
                        <li><a class="dropdown-item<?= $key === $ab['theme'] ? ' active' : '' ?>" href="<?= e(url(ltrim($path, '/'), ['theme_preview' => $key])) ?>">
                            <span class="ab-swatch" aria-hidden="true"><i style="background:<?= e($t['bg']) ?>"></i><i style="background:<?= e($t['primary']) ?>"></i><i style="background:<?= e($t['accent']) ?>"></i></span>
                            <span class="ab-theme-name"><?= e(__('appearance.preset_' . $key)) ?><small><?= e(__('appearance.lo_home_' . $t['home'])) ?> · <?= e(__('appearance.lo_header_' . $t['header'])) ?></small></span>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($ab['isHome'] && $ab['themes'] !== []): $homeShown = \App\Services\ThemeHomes::currentDesign(); ?>
            <div class="dropdown">
                <button class="ab-item" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-house-heart"></i><span class="ab-text"><?= e(__('adminbar.homes')) ?></span><i class="bi bi-chevron-down ab-caret"></i></button>
                <ul class="dropdown-menu ab-menu ab-themes">
                    <li><h6 class="dropdown-header"><?= e(__('adminbar.homes_help')) ?></h6></li>
                    <?php foreach (\App\Services\ThemeHomes::DESIGNS as $hd): ?>
                        <li><a class="dropdown-item<?= $hd === $homeShown ? ' active' : '' ?>" href="<?= e(url('', ['home_preview' => $hd])) ?>"><i class="bi bi-house"></i><?= e(__('appearance.lo_home_' . $hd)) ?></a></li>
                    <?php endforeach; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="<?= e(route('admin.appearance.theme')) ?>#home-picker"><i class="bi bi-check2-circle"></i><?= e(__('adminbar.homes_choose')) ?></a></li>
                </ul>
            </div>
        <?php endif; ?>

        <div class="dropdown">
            <button class="ab-item" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-graph-up-arrow"></i><span class="ab-text"><?= e(__('adminbar.optimize')) ?></span><i class="bi bi-chevron-down ab-caret"></i></button>
            <ul class="dropdown-menu ab-menu">
                <li><button class="dropdown-item" type="button" data-ab-seo><i class="bi bi-activity"></i><?= e(__('adminbar.analyse')) ?></button></li>
                <?php foreach ($ab['optimize'] as $l): ?><?= $link($l) ?><?php endforeach; ?>
            </ul>
        </div>

        <?php if ($ab['new'] !== []): ?>
            <div class="dropdown">
                <button class="ab-item" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-plus-lg"></i><span class="ab-text"><?= e(__('adminbar.new')) ?></span></button>
                <ul class="dropdown-menu ab-menu">
                    <?php foreach ($ab['new'] as $l): ?><?= $link($l) ?><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($ab['orders'] !== null): ?>
            <a class="ab-item" href="<?= e($ab['ordersUrl']) ?>" title="<?= e(__('adminbar.orders_pending')) ?>"><i class="bi bi-bag-check"></i><span class="ab-text d-none d-lg-inline"><?= e(__('adminbar.orders')) ?></span><?php if ($ab['orders'] > 0): ?><span class="ab-count" data-ab-orders><?= (int) $ab['orders'] ?></span><?php endif; ?></a>
        <?php endif; ?>
        <?php if ($ab['chat'] !== null): ?>
            <a class="ab-item" href="<?= e($ab['chatUrl']) ?>" title="<?= e(__('adminbar.chat')) ?>"><i class="bi bi-chat-dots"></i><?php if ($ab['chat'] > 0): ?><span class="ab-count"><?= (int) $ab['chat'] ?></span><?php endif; ?></a>
        <?php endif; ?>
    </div>

    <div class="ab-right">
        <button class="ab-item" type="button" data-ab-hide title="<?= e(__('adminbar.hide')) ?>"><i class="bi bi-eye-slash"></i></button>
        <div class="dropdown">
            <button class="ab-item" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-person-circle"></i><span class="ab-text"><?= e(__('adminbar.hello', ['name' => (string) ($ab['user']['name'] ?? '')])) ?></span></button>
            <ul class="dropdown-menu dropdown-menu-end ab-menu">
                <?php if ($ab['profile'] !== null): ?><li><a class="dropdown-item" href="<?= e($ab['profile']) ?>"><i class="bi bi-person"></i><?= e(__('adminbar.profile')) ?></a></li><?php endif; ?>
                <li><form method="post" action="<?= e($ab['logout']) ?>"><?= csrf_field() ?><button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-right"></i><?= e(__('adminbar.logout')) ?></button></form></li>
            </ul>
        </div>
    </div>
</div>
<button class="bwa-adminbar-pill" type="button" data-ab-show hidden title="<?= e(__('adminbar.show')) ?>"><i class="bi bi-layout-sidebar-inset"></i><span class="visually-hidden"><?= e(__('adminbar.show')) ?></span></button>

<?php if ($ab['previewing'] !== null): ?>
    <div class="ab-preview-banner" role="status">
        <span><i class="bi bi-eye me-1"></i><?= e(__('adminbar.previewing', ['theme' => __('appearance.preset_' . $ab['previewing'])])) ?></span>
        <form method="post" action="<?= e(route('admin.appearance.theme.apply')) ?>" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="preset" value="<?= e($ab['previewing']) ?>">
            <input type="hidden" name="back" value="<?= e($path) ?>">
            <button class="btn btn-sm btn-light" type="submit"><i class="bi bi-check2 me-1"></i><?= e(__('adminbar.apply_theme')) ?></button>
            <?php if (\App\Services\AdminBar::homePublished()): ?>
                <button class="btn btn-sm btn-outline-light" type="submit" name="home" value="keep" title="<?= e(__('adminbar.keep_home_help')) ?>"><?= e(__('adminbar.keep_home')) ?></button>
            <?php endif; ?>
        </form>
        <a class="btn btn-sm btn-outline-light" href="<?= e(url(ltrim($path, '/'))) ?>"><?= e(__('adminbar.exit_preview')) ?></a>
    </div>
<?php endif; ?>

<aside class="ab-seo" id="ab-seo" data-ab-seo-panel hidden aria-labelledby="ab-seo-title"
       data-t-good="<?= e(__('adminbar.seo_good')) ?>" data-t-warn="<?= e(__('adminbar.seo_warn')) ?>" data-t-bad="<?= e(__('adminbar.seo_bad')) ?>"
       data-t-title="<?= e(__('adminbar.c_title')) ?>" data-t-desc="<?= e(__('adminbar.c_desc')) ?>" data-t-h1="<?= e(__('adminbar.c_h1')) ?>"
       data-t-alt="<?= e(__('adminbar.c_alt')) ?>" data-t-canonical="<?= e(__('adminbar.c_canonical')) ?>" data-t-og="<?= e(__('adminbar.c_og')) ?>"
       data-t-noindex="<?= e(__('adminbar.c_noindex')) ?>" data-t-words="<?= e(__('adminbar.c_words')) ?>" data-t-lazy="<?= e(__('adminbar.c_lazy')) ?>"
       data-t-load="<?= e(__('adminbar.c_load')) ?>" data-t-dom="<?= e(__('adminbar.c_dom')) ?>" data-t-links="<?= e(__('adminbar.c_links')) ?>"
       data-t-chars="<?= e(__('adminbar.chars')) ?>" data-t-missing="<?= e(__('adminbar.missing')) ?>">
    <header>
        <h2 class="h6 m-0" id="ab-seo-title"><i class="bi bi-activity me-1"></i><?= e(__('adminbar.analyse')) ?></h2>
        <button type="button" class="btn-close btn-close-white" data-ab-seo-close aria-label="<?= e(__('common.close')) ?>"></button>
    </header>
    <div class="ab-seo-score"><span data-ab-score>–</span><small><?= e(__('adminbar.score')) ?></small></div>
    <ul class="ab-seo-list" data-ab-list></ul>
    <p class="ab-seo-note"><?= e(__('adminbar.seo_note')) ?></p>
    <?php foreach ($ab['optimize'] as $l): ?><a class="btn btn-sm btn-outline-light w-100 mb-2" href="<?= e($l['url']) ?>"><i class="bi <?= e($l['icon']) ?> me-1"></i><?= e($l['label']) ?></a><?php endforeach; ?>
</aside>
