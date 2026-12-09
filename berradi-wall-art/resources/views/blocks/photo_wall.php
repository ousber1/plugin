<?php
/** Block (v3.0): wall of your photos (e.g. your Instagram posts), with a link to your account. Hidden without photos. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['image'] !== ''));
$fromProducts = false;
if ($items === [] && ($d['source'] ?? 'own') === 'products') {
    // v3.6: photos of the shop's own products, each linked to its page
    foreach (\App\Services\HeroStudio::products(max(3, (int) $d['columns'])) as $pp) {
        $items[] = ['image' => (string) $pp['main_image'], 'url' => '/product/' . rawurlencode((string) $pp['slug'])];
    }
    $fromProducts = true;
}
if ($items === []) {
    return;
}
$href = $d['url'] !== '' ? Markup::href($d['url']) : '';
if ($href === '' && $fromProducts) {
    $soc = \App\Services\Marketing\Widgets::socials();
    $href = (string) ($soc['instagram'] ?? '');
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-1"><?= e($d['title']) ?></h2><?php endif; ?>
<?php if ($d['subtitle'] !== ''): ?><p class="pb-lead mb-4"><?= e($d['subtitle']) ?></p><?php endif; ?>
<div class="pb-photowall cols-<?= e($d['columns']) ?><?= $d['gap'] ? ' has-gap' : '' ?>">
    <?php foreach ($items as $it): $ih = $it['url'] !== '' ? Markup::href($it['url']) : $href; ?>
        <?php if ($ih !== ''): ?><a class="pb-photowall-item" href="<?= e($ih) ?>"<?= str_starts_with($ih, 'http') && !str_starts_with($ih, url('')) ? ' target="_blank" rel="noopener"' : '' ?>><img src="<?= e(upload_url($it['image'])) ?>" alt="" loading="lazy"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
        <?php else: ?><span class="pb-photowall-item"><img src="<?= e(upload_url($it['image'])) ?>" alt="" loading="lazy"></span><?php endif; ?>
    <?php endforeach; ?>
</div>
<?php if ($href !== '' && $d['button'] !== ''): ?><a class="btn btn-outline-bwa mt-4" href="<?= e($href) ?>"<?= str_starts_with($href, 'http') && !str_starts_with($href, url('')) ? ' target="_blank" rel="noopener"' : '' ?>><?= e($d['button']) ?></a><?php endif; ?>
