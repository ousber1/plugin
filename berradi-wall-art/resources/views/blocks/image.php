<?php
/** Block: single image (optional link and caption). */
use App\Services\PageBuilder\Markup;

if ($d['image'] === '') {
    return;
}
$img = '<img src="' . e(upload_url($d['image'])) . '" alt="' . e($d['alt']) . '" loading="lazy">';
?>
<figure class="pb-figure mb-0">
    <div class="pb-media pb-ratio-<?= e($d['ratio']) ?><?= $d['rounded'] ? ' pb-media-rounded' : '' ?>">
        <?= $d['url'] !== '' ? '<a href="' . e(Markup::href($d['url'])) . '">' . $img . '</a>' : $img ?>
    </div>
    <?php if ($d['caption'] !== ''): ?><figcaption class="small text-muted-bwa mt-2"><?= e($d['caption']) ?></figcaption><?php endif; ?>
</figure>
