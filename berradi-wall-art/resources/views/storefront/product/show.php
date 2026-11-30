<?php
$this->layout('layouts/storefront', ['seo' => $seo]);
$p = $product;
$router = app()->router();
$effect = $p['family'] !== 'wall' ? 'is-photo' : match ($p['product_type']) {
    'framed' => 'is-framed',
    'poster', 'photo_print' => 'is-poster',
    default => 'is-canvas',
};
$images = $p['images'];
if ($images === [] && !empty($p['main_image'])) {
    $images = [['id' => 0, 'path' => $p['main_image'], 'thumb_path' => null, 'alt' => $p['title']]];
}
$variants = $p['variants'];
$default = null;
foreach ($variants as $v) {
    if ((int) $v['is_default'] === 1 && !$v['out_of_stock']) {
        $default = $v;
        break;
    }
}
$default ??= $variants[0] ?? null;
$sizes = $materials = $frames = [];
foreach ($variants as $v) {
    $sizes[$v['size_label']] = $v['size_label'];
    $materials[(string) ($v['product_material_id'] ?? '')] = $v['material_name'] ?? __('product.standard');
    $frames[(string) ($v['frame_id'] ?? '')] = $v['frame_name'] ?? __('product.no_frame');
}
$variantJson = array_map(fn ($v) => [
    'id' => (int) $v['id'],
    'sku' => $v['sku'],
    'name' => $v['name'],
    'size' => $v['size_label'],
    'material' => (string) ($v['product_material_id'] ?? ''),
    'frame' => (string) ($v['frame_id'] ?? ''),
    'frameColor' => $v['frame_color'],
    'cents' => \App\Helpers\Money::toCents((string) $v['effective_price']),
    'regularCents' => \App\Helpers\Money::toCents((string) $v['regular_price']),
    'stock' => (int) ($p['track_stock'] ?? 0) === 1 ? min((int) $p['stock_quantity'], (int) $v['stock_quantity']) : null,
    'o1' => (string) ($v['option1'] ?? ''),
    'o2' => (string) ($v['option2'] ?? ''),
    'width' => (float) $v['width_cm'],
    'height' => (float) $v['height_cm'],
    'panels' => (int) $v['panels'],
    'price' => money($v['effective_price']),
    'regular' => money($v['regular_price']),
    'onSale' => $v['effective_price'] !== $v['regular_price'],
    'out' => (bool) $v['out_of_stock'],
], $variants);
$whatsapp = whatsapp_link(null, __('product.whatsapp_message', ['title' => $p['title'], 'url' => absolute_url('product/' . $p['slug'])]));
$shipDays = (int) setting('production_days', 3) + (int) setting('shipping_max_days', 5);
$hasStudio = $default !== null && $p['family'] === 'wall' && (float) $default['width_cm'] > 0;
?>
<?= $this->insert('pagebuilder/render', [
    'layout' => $pageLayout,
    'context' => 'product',
    'preview' => $pagePreview ?? false,
    'ctx' => compact('p', 'router', 'effect', 'images', 'variants', 'default', 'sizes', 'materials', 'frames', 'variantJson', 'whatsapp', 'shipDays', 'crumbs', 'related'),
]) ?>
<?php if (\App\Services\Marketing\Widgets::on('sticky_cart') && !$p['out_of_stock'] && empty($pagePreview) && !((int) $p['is_customizable'] === 1 && $router->has('builder.index'))): ?>
    <div class="sticky-cart" data-sticky-cart hidden>
        <?php if ($images !== []): ?><img src="<?= e(upload_url($images[0]['thumb_path'] ?? $images[0]['path'])) ?>" alt=""><?php endif; ?>
        <div class="sc-text"><strong><?= e($p['title']) ?></strong><span data-sticky-price><?= e(money($default['effective_price'] ?? $p['display_price'])) ?></span></div>
        <button type="button" class="btn btn-bwa btn-sm" data-sticky-buy><?= e(__('product.add_to_cart')) ?></button>
    </div>
<?php endif; ?>
<?php $hasMockup = \App\Services\Catalog\Mockup::of($p) !== null; ?>
<?php if ($hasStudio || $hasMockup): ?>
    <?php $this->start('scripts'); ?>
    <?php if ($hasStudio): ?><script src="<?= e(asset('js/wall-studio.js')) ?>"></script><?php endif; ?>
    <?php if ($hasMockup): ?><script src="<?= e(asset('js/mockup.js')) ?>"></script><?php endif; ?>
    <?php $this->stop(); ?>
<?php endif; ?>
