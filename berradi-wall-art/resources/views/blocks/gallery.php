<?php
/** Block: image gallery (click to enlarge in a light box). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['image'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-gallery pb-gcols-<?= e($d['columns']) ?>">
    <?php foreach ($items as $it): ?>
        <figure class="pb-gallery-item mb-0">
            <a class="pb-media pb-ratio-<?= e($d['ratio']) ?>" href="<?= e($it['url'] !== '' ? Markup::href($it['url']) : upload_url($it['image'])) ?>"<?= $it['url'] === '' ? ' data-pb-lightbox' : '' ?>>
                <img src="<?= e(upload_url($it['image'])) ?>" alt="<?= e($it['caption']) ?>" loading="lazy">
            </a>
            <?php if ($it['caption'] !== ''): ?><figcaption><?= e($it['caption']) ?></figcaption><?php endif; ?>
        </figure>
    <?php endforeach; ?>
</div>
