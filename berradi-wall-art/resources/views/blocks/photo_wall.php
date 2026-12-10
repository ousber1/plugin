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
    if (count($items) < (int) $d['columns']) {
        // v3.9: complete the strip with the most recent products that have a photo
        $have = array_column($items, 'url');
        foreach (\App\Services\CatalogService::listing(['sort' => 'newest'], 24, 1)->items as $pp) {
            $u = '/product/' . rawurlencode((string) $pp['slug']);
            if (!empty($pp['main_image']) && !in_array($u, $have, true)) {
                $items[] = ['image' => (string) $pp['main_image'], 'url' => $u];
                $have[] = $u;
            }
            if (count($items) >= (int) $d['columns']) {
                break;
            }
        }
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
<?php
$isInsta = $href !== '' && preg_match('#^https://(www\.)?instagram\.com/([A-Za-z0-9_.]{1,30})/?#', $href, $im) === 1;
$handle = $isInsta ? '@' . $im[2] : '';
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-1"><?php if ($isInsta): ?><i class="bi bi-instagram pb-pw-insta" aria-hidden="true"></i> <?php endif; ?><?= e($d['title']) ?></h2><?php endif; ?>
<?php if ($d['subtitle'] !== '' || $handle !== ''): ?><p class="pb-lead mb-4"><?= e($d['subtitle']) ?><?php if ($handle !== ''): ?> <a class="pb-pw-handle" href="<?= e($href) ?>" target="_blank" rel="noopener"><?= e($handle) ?></a><?php endif; ?></p><?php endif; ?>
<div class="pb-photowall cols-<?= e($d['columns']) ?><?= $d['gap'] ? ' has-gap' : '' ?>"<?= $d['columns'] === '7' && count($items) < 7 ? ' style="--pw-n:' . max(3, count($items)) . '"' : '' ?>>
    <?php foreach ($items as $it): $ih = $it['url'] !== '' ? Markup::href($it['url']) : $href; ?>
        <?php if ($ih !== ''): ?><a class="pb-photowall-item" href="<?= e($ih) ?>"<?= str_starts_with($ih, 'http') && !str_starts_with($ih, url('')) ? ' target="_blank" rel="noopener"' : '' ?>><img src="<?= e(upload_url($it['image'])) ?>" alt="" loading="lazy"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
        <?php else: ?><span class="pb-photowall-item"><img src="<?= e(upload_url($it['image'])) ?>" alt="" loading="lazy"></span><?php endif; ?>
    <?php endforeach; ?>
</div>
<?php if ($href !== '' && $d['button'] !== ''): ?><a class="btn btn-outline-bwa mt-4" href="<?= e($href) ?>"<?= str_starts_with($href, 'http') && !str_starts_with($href, url('')) ? ' target="_blank" rel="noopener"' : '' ?>><?= e($d['button']) ?></a><?php endif; ?>
