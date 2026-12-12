<?php
/**
 * Hero "Entreprise" (v4.0): navy text side for companies (quote button first) and a collage of three real product
 * photos with a "your logo here" mark and the real number of products. When the owner has not written hero texts,
 * business texts are used instead of the general ones. Var: $hs
 */
$router = app()->router();
$own = fn (string $k) => trim((string) setting('hero_' . $k, '')) !== '' || trim((string) setting('hero_' . $k . '_ar', '')) !== '';
$quoteUrl = $router->has('business.quote') && \App\Services\Sales\Business::enabled() ? route('business.quote') : ($router->has('page.contact') ? route('page.contact') : route('shop.index'));
if (!$own('eyebrow')) {
    $hs['eyebrow'] = __('hero.biz_eyebrow');
}
if (!$own('title')) {
    $hs['title'] = __('hero.biz_title');
}
if (!$own('subtitle')) {
    $hs['subtitle'] = __('hero.biz_subtitle');
}
if (!$own('btn1_label')) {
    $hs['btn1_label'] = __('hero.biz_btn1');
    $hs['btn1_url'] = trim((string) setting('hero_btn1_url', '')) !== '' ? $hs['btn1_url'] : $quoteUrl;
}
if (!$own('btn2_label')) {
    $hs['btn2_label'] = __('hero.biz_btn2');
}
if (!$own('points')) {
    $hs['points'] = array_values(array_filter(array_map('trim', explode("\n", __('hero.biz_points')))));
}
$photos = array_values(array_filter(\App\Services\HeroStudio::products(3), fn ($p) => !empty($p['main_image'])));
if ($hs['image'] !== '') {
    array_unshift($photos, ['main_image' => $hs['image'], 'title' => '', 'slug' => '']);
}
$photos = array_slice($photos, 0, 3);
$count = 0;
try {
    $count = (int) \App\Core\Database::instance()->value('SELECT COUNT(*) FROM products WHERE is_active = 1 AND deleted_at IS NULL');
} catch (\Throwable) {
}
$arrow = is_rtl() ? 'left' : 'right';
?>
<section <?= $this->insert('storefront/sections/home/hero_styles/_attrs', ['hs' => $hs, 'extra' => 'hs-biz-wrap']) ?>>
    <span class="hs-biz-grid" aria-hidden="true"></span>
    <div class="container hs-inner hs-biz">
        <div class="hs-biz-text">
            <?php if ($hs['eyebrow'] !== ''): ?><p class="hs-biz-eyebrow hs-rise"><i class="bi bi-briefcase" aria-hidden="true"></i><?= e($hs['eyebrow']) ?></p><?php endif; ?>
            <h1 class="hs-title hs-rise" style="--d:1"><?= \App\Services\HeroStudio::titleHtml($hs['title']) ?></h1>
            <?php if ($hs['subtitle'] !== ''): ?><p class="hs-sub hs-rise" style="--d:2"><?= e($hs['subtitle']) ?></p><?php endif; ?>
            <div class="hs-ctas hs-rise" style="--d:3">
                <?php if ($hs['btn1_label'] !== ''): ?><a class="btn hs-btn-main btn-lg" href="<?= e($hs['btn1_url']) ?>"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> <?= e($hs['btn1_label']) ?></a><?php endif; ?>
                <?php if ($hs['btn2_label'] !== ''): ?><a class="btn hs-btn-ghost btn-lg" href="<?= e($hs['btn2_url']) ?>"><?= e($hs['btn2_label']) ?> <i class="bi bi-arrow-<?= $arrow ?>" aria-hidden="true"></i></a><?php endif; ?>
            </div>
            <?php if ($hs['points'] !== []): ?>
                <ul class="hs-biz-checks hs-rise" style="--d:4">
                    <?php foreach (array_slice($hs['points'], 0, 3) as $pt): ?><li><i class="bi bi-check-lg" aria-hidden="true"></i><?= e($pt) ?></li><?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php if ($photos !== []): ?>
            <div class="hs-biz-art n-<?= count($photos) ?>">
                <?php foreach ($photos as $i => $p): ?>
                    <?php $href = ($p['slug'] ?? '') !== '' ? route('product.show', ['slug' => $p['slug']]) : ''; ?>
                    <<?= $href !== '' ? 'a href="' . e($href) . '" tabindex="-1"' : 'span' ?> class="hb-ph hb-ph-<?= $i + 1 ?>"><img src="<?= e(upload_url((string) $p['main_image'])) ?>" alt="<?= e((string) ($p['title'] ?? '')) ?>" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async"></<?= $href !== '' ? 'a' : 'span' ?>>
                <?php endforeach; ?>
                <span class="hb-logo" aria-hidden="true"><i class="bi bi-bounding-box-circles"></i><?= e(__('hero.biz_logo_here')) ?></span>
                <?php if ($count > 0): ?>
                    <span class="hb-card"><span class="hb-card-ico"><i class="bi bi-box-seam" aria-hidden="true"></i></span><span><strong><?= $count ?></strong><small><?= e(__('hero.biz_products')) ?></small></span></span>
                <?php endif; ?>
                <?php if ($hs['show_rating'] && $hs['rating']['count'] > 0): ?>
                    <span class="hb-rate"><i class="bi bi-star-fill" aria-hidden="true"></i><strong><?= e(number_format((float) $hs['rating']['avg'], 1, locale() === 'fr' ? ',' : '.', '')) ?>/5</strong><small><?= e(__('gifts.reviews_count', ['n' => (int) $hs['rating']['count']])) ?></small></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
