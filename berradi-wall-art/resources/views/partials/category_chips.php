<?php
/** v3.1 widget: real categories (with products) as a row of chips under the header, on phones. */
$menu = \App\Services\Catalog\Navigation::menu();
$cats = [];
foreach (['wall', 'gift', 'laser'] as $fam) {
    foreach ($menu[$fam]['categories'] ?? [] as $c) {
        if ($c['count'] > 0) {
            $cats[] = $c;
        }
    }
}
if ($cats === []) {
    return;
}
$here = \App\Core\Request::current()?->path() ?? '/';
?>
<nav class="cat-chips" aria-label="<?= e(__('widgets.categories')) ?>">
    <div class="cat-chips-row" data-scroll-row>
        <?php foreach (array_slice($cats, 0, 20) as $c): $active = rtrim((string) parse_url($c['url'], PHP_URL_PATH), '/') === rtrim($here, '/'); ?>
            <a class="cat-chip<?= $active ? ' is-active' : '' ?>" href="<?= e($c['url']) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?php if ($c['image']): ?><img src="<?= e(upload_url($c['image'])) ?>" alt="" width="22" height="22" loading="lazy"><?php endif; ?><span><?= e($c['name']) ?></span></a>
        <?php endforeach; ?>
    </div>
</nav>
