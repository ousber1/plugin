<?php
/** Block: photo mosaic (one large image and up to four small ones). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['image'] !== ''));
if ($items === []) {
    if ($preview) {
        echo '<p class="pb-empty mb-0">' . e(__('pb.mosaic_empty')) . '</p>';
    }
    return;
}
?>
<div class="pb-mosaic n<?= count($items) ?> big-<?= e($d['big_side']) ?>">
    <?php foreach ($items as $it): $tag = $it['url'] !== '' ? 'a' : 'div'; ?>
        <<?= $tag ?> class="pb-mosaic-item"<?= $it['url'] !== '' ? ' href="' . e(Markup::href($it['url'])) . '"' : '' ?>>
            <img src="<?= e(upload_url($it['image'])) ?>" alt="<?= e($it['title']) ?>" loading="lazy">
            <?php if ($it['title'] !== ''): ?><span><?= e($it['title']) ?></span><?php endif; ?>
        </<?= $tag ?>>
    <?php endforeach; ?>
</div>
