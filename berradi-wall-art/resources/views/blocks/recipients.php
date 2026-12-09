<?php
/** Block: shop by recipient (pills) and by occasion (cards). */
$menu = \App\Services\Catalog\Navigation::menu();
$router = app()->router();
$showR = $d['show'] !== 'occasions' && $menu['recipients'] !== [] && $router->has('shop.recipient');
$showO = $d['show'] !== 'recipients' && $menu['occasions'] !== [] && $router->has('shop.occasion');
if (!$showR && !$showO) {
    return;
}
if (($d['look'] ?? 'cards') === 'band'):
    // v3.6 dark band: a product photo, the title and text, then the occasions (or recipients) as round icons
    $tags = $showO ? array_slice($menu['occasions'], 0, 5) : array_slice($menu['recipients'], 0, 5);
    $tType = $showO ? 'occasion' : 'recipient';
    $tRoute = $showO ? 'shop.occasion' : 'shop.recipient';
    $allRoute = $showO ? 'shop.occasions' : 'shop.recipients';
    $pic = \App\Services\HeroStudio::products(1)[0] ?? null;
?>
    <div class="occ-band">
        <?php if ($pic !== null): ?><a class="occ-band-pic" href="<?= e(route('product.show', ['slug' => $pic['slug']])) ?>"><img src="<?= e(upload_url((string) $pic['main_image'])) ?>" alt="<?= e($pic['title']) ?>" loading="lazy"></a><?php endif; ?>
        <div class="occ-band-text">
            <?php if ($d['title'] !== ''): ?><h2 class="occ-band-title"><?= e($d['title']) ?></h2><?php endif; ?>
            <?php if (($d['text'] ?? '') !== ''): ?><p class="mb-0"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
        </div>
        <ul class="occ-band-list">
            <?php foreach ($tags as $t): ?>
                <li><a href="<?= e(route($tRoute, ['slug' => $t['slug']])) ?>"><span class="occ-ico"><i class="bi bi-<?= e((string) ($t['icon'] ?: ($showO ? 'calendar-heart' : 'person-heart'))) ?>" aria-hidden="true"></i></span><span><?= e((string) $t['name']) ?></span></a></li>
            <?php endforeach; ?>
            <?php if ($router->has($allRoute)): ?><li><a href="<?= e(route($allRoute)) ?>"><span class="occ-ico"><i class="bi bi-gift" aria-hidden="true"></i></span><span><?= e(__('home.other_occasions')) ?></span></a></li><?php endif; ?>
        </ul>
    </div>
<?php return; endif; ?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<?php if ($showR): ?>
    <div class="pill-row pb-pills mb-4">
        <?php foreach ($menu['recipients'] as $r): ?><a class="pill" href="<?= e(route('shop.recipient', ['slug' => $r['slug']])) ?>"><?= e($r['name']) ?></a><?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($showO): ?>
    <div class="occasion-grid">
        <?php foreach ($menu['occasions'] as $o): ?><a class="occasion-card" href="<?= e(route('shop.occasion', ['slug' => $o['slug']])) ?>"><i class="bi bi-<?= e((string) ($o['icon'] ?: 'calendar-heart')) ?>"></i><span><?= e($o['name']) ?></span></a><?php endforeach; ?>
    </div>
<?php endif; ?>
