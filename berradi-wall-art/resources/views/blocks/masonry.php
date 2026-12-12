<?php
/** Block (v3.1): masonry gallery of your images (natural heights), with optional captions and links. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['image'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-masonry cols-<?= e($d['columns']) ?>">
    <?php foreach ($items as $it): $href = $it['url'] !== '' ? Markup::href($it['url']) : ''; ?>
        <figure class="pb-masonry-item">
            <?php if ($href !== ''): ?><a href="<?= e($href) ?>"><?php endif; ?>
            <img src="<?= e(upload_url($it['image'])) ?>" alt="<?= e($it['caption']) ?>" loading="lazy">
            <?php if ($it['caption'] !== ''): ?><figcaption><?= e($it['caption']) ?></figcaption><?php endif; ?>
            <?php if ($href !== ''): ?></a><?php endif; ?>
        </figure>
    <?php endforeach; ?>
</div>
