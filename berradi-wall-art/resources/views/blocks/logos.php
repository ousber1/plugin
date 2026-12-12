<?php
/** Block: logos of clients / partners. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['image'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="h5 text-uppercase mb-4 pb-logos-title"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-logos<?= $d['grayscale'] ? ' is-gray' : '' ?>">
    <?php foreach ($items as $it): ?>
        <?php $img = '<img src="' . e(upload_url($it['image'])) . '" alt="' . e($it['name']) . '" loading="lazy">'; ?>
        <?= $it['url'] !== '' ? '<a href="' . e(Markup::href($it['url'])) . '" target="_blank" rel="noopener">' . $img . '</a>' : '<span>' . $img . '</span>' ?>
    <?php endforeach; ?>
</div>
