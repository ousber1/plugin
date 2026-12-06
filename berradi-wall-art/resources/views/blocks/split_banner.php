<?php
/** Block (v3.0): two or three promotional banners side by side (your images, or a tinted panel). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== '' || $i['image'] !== ''));
if ($items === []) {
    return;
}
?>
<div class="pb-splitban pb-g pb-g-<?= count($items) ?> h-<?= e($d['height']) ?>">
    <?php foreach ($items as $n => $it): $href = $it['url'] !== '' ? Markup::href($it['url']) : ''; ?>
        <article class="pb-splitban-item<?= $it['image'] !== '' ? ' has-image' : ' tint-' . ($n % 3) ?>"<?= $it['image'] !== '' ? ' style="background-image:url(\'' . e(upload_url($it['image'])) . '\')"' : '' ?>>
            <div class="pb-splitban-body">
                <?php if ($it['eyebrow'] !== ''): ?><span class="eyebrow"><?= e($it['eyebrow']) ?></span><?php endif; ?>
                <?php if ($it['title'] !== ''): ?><h3><?php if ($href !== ''): ?><a class="stretched-link" href="<?= e($href) ?>"><?= e($it['title']) ?></a><?php else: ?><?= e($it['title']) ?><?php endif; ?></h3><?php endif; ?>
                <?php if ($it['button'] !== '' && $href !== ''): ?><span class="btn btn-sm btn-bwa"><?= e($it['button']) ?></span><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>
