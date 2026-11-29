<?php
/** Block: grid of promotional tiles (image, text, link). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== '' || $i['image'] !== ''));
if ($items === []) {
    return;
}
?>
<div class="pb-tiles cols-<?= e($d['columns']) ?> h-<?= e($d['height']) ?>">
    <?php foreach ($items as $it): $tag = $it['url'] !== '' ? 'a' : 'div'; ?>
        <<?= $tag ?> class="pb-tile<?= $it['image'] === '' ? ' no-image' : '' ?>"<?= $it['url'] !== '' ? ' href="' . e(Markup::href($it['url'])) . '"' : '' ?>>
            <?php if ($it['image'] !== ''): ?><img src="<?= e(upload_url($it['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
            <span class="pb-tile-text">
                <?php if ($it['eyebrow'] !== ''): ?><small><?= e($it['eyebrow']) ?></small><?php endif; ?>
                <?php if ($it['title'] !== ''): ?><strong><?= e($it['title']) ?></strong><?php endif; ?>
                <?php if ($it['button'] !== ''): ?><span class="pb-tile-btn"><?= e($it['button']) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>"></i></span><?php endif; ?>
            </span>
        </<?= $tag ?>>
    <?php endforeach; ?>
</div>
