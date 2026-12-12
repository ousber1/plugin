<?php
/** Block (v2.9): cards with an image, a title, a text and a link (text below, over the image or framed). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['image'] !== '' || $i['title'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-icards pb-g pb-g-<?= e($d['columns']) ?> is-<?= e($d['look']) ?>">
    <?php foreach ($items as $it): $href = $it['url'] !== '' ? Markup::href($it['url']) : ''; ?>
        <article class="pb-icard">
            <?php if ($it['image'] !== ''): ?>
                <div class="pb-media pb-ratio-<?= e($d['ratio']) ?>"><img src="<?= e(upload_url($it['image'])) ?>" alt="<?= e($it['title']) ?>" loading="lazy"></div>
            <?php endif; ?>
            <div class="pb-icard-body">
                <?php if ($it['title'] !== ''): ?><h3 class="h5 mb-1"><?php if ($href !== ''): ?><a class="stretched-link" href="<?= e($href) ?>"><?= e($it['title']) ?></a><?php else: ?><?= e($it['title']) ?><?php endif; ?></h3><?php endif; ?>
                <?php if ($it['text'] !== ''): ?><p class="small mb-2"><?= nl2br(e($it['text'])) ?></p><?php endif; ?>
                <?php if ($it['button'] !== '' && $href !== ''): ?><span class="pb-icard-more"><?= e($it['button']) ?> <i class="bi bi-arrow-right" aria-hidden="true"></i></span><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>
