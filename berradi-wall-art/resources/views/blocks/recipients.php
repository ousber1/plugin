<?php
/** Block: shop by recipient (pills) and by occasion (cards). */
$menu = \App\Services\Catalog\Navigation::menu();
$router = app()->router();
$showR = $d['show'] !== 'occasions' && $menu['recipients'] !== [] && $router->has('shop.recipient');
$showO = $d['show'] !== 'recipients' && $menu['occasions'] !== [] && $router->has('shop.occasion');
if (!$showR && !$showO) {
    return;
}
?>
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
