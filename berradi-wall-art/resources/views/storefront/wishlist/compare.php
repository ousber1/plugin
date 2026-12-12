<?php
$this->layout('layouts/storefront', ['seo' => $seo]);
$rows = [
    'price' => fn ($p) => ($p['card']['from_price'] ? __('shop.from') . ' ' : '') . money($p['card']['display_price']),
    'type' => fn ($p) => __('shop.type_' . $p['product_type']),
    'rating' => fn ($p) => (int) $p['card']['review_count'] > 0 ? number_format((float) $p['card']['avg_rating'], 1, ',', '') . ' / 5 (' . (int) $p['card']['review_count'] . ')' : '—',
    'sizes' => fn ($p) => $p['variants'] !== [] ? implode(' · ', array_unique(array_filter(array_map(fn ($v) => (string) $v['name'], array_slice($p['variants'], 0, 8))))) : '—',
    'perso' => fn ($p) => $p['personalization'] !== [] ? implode(', ', array_map(fn ($f) => (string) $f['label'], $p['personalization'])) : ((int) $p['is_customizable'] === 1 ? __('wish.perso_builder') : __('wish.no_perso')),
    'tiers' => fn ($p) => $p['tiers'] !== [] ? __('wish.tiers_from', ['qty' => (int) $p['tiers'][0]['min_qty'], 'pct' => rtrim(rtrim((string) max(array_column($p['tiers'], 'discount_percent')), '0'), '.')]) : '—',
    'proof' => fn ($p) => (int) $p['requires_proof'] === 1 ? __('wish.yes') : __('wish.no'),
    'lead' => fn ($p) => __('personalize.lead_time', ['days' => (int) ($p['production_days'] ?? 0) > 0 ? (int) $p['production_days'] : (int) setting('production_days', 3)]),
];
?>
<section class="page-hero">
    <div class="container">
        <span class="eyebrow d-block"><i class="bi bi-layout-three-columns me-1"></i><?= e(__('wish.compare_eyebrow')) ?></span>
        <h1 class="page-title mt-2"><?= e(__('wish.compare_title')) ?></h1>
        <p class="page-lead"><?= e(__('wish.compare_intro')) ?></p>
    </div>
</section>
<section class="section-sm">
    <div class="container">
        <?php if ($products === []): ?>
            <div class="empty-state text-center py-5">
                <i class="bi bi-layout-three-columns display-5 text-gold"></i>
                <p class="mt-3 mb-4"><?= e(__('wish.compare_empty')) ?></p>
                <a class="btn btn-bwa" href="<?= e(route('shop.index')) ?>"><?= e(__('wish.browse')) ?></a>
            </div>
        <?php else: ?>
            <div class="compare-scroll">
                <table class="compare-table">
                    <thead>
                        <tr>
                            <th scope="col"><span class="visually-hidden"><?= e(__('wish.feature')) ?></span></th>
                            <?php foreach ($products as $p): $url = route('product.show', ['slug' => $p['slug']]); ?>
                                <th scope="col">
                                    <button type="button" class="compare-remove" data-compare-remove="<?= (int) $p['id'] ?>" aria-label="<?= e(__('wish.compare_remove')) ?>"><i class="bi bi-x-lg"></i></button>
                                    <a href="<?= e($url) ?>" class="compare-media">
                                        <?php if (!empty($p['card']['main_image'])): ?><img src="<?= e(upload_url($p['card']['main_image'])) ?>" alt="" loading="lazy"><?php else: ?><span class="art-placeholder"><?= e(mb_substr((string) $p['title'], 0, 1)) ?></span><?php endif; ?>
                                    </a>
                                    <a href="<?= e($url) ?>" class="compare-title"><?= e($p['title']) ?></a>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $key => $fn): ?>
                            <tr><th scope="row"><?= e(__('wish.row_' . $key)) ?></th><?php foreach ($products as $p): ?><td><?= e((string) $fn($p)) ?></td><?php endforeach; ?></tr>
                        <?php endforeach; ?>
                        <tr><th scope="row"></th><?php foreach ($products as $p): ?><td><a class="btn btn-bwa btn-sm w-100" href="<?= e(route('product.show', ['slug' => $p['slug']])) ?>"><?= e(__($p['personalization'] !== [] || (int) $p['is_customizable'] === 1 ? 'gifts.personalize' : 'gifts.see_product')) ?></a></td><?php endforeach; ?></tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
