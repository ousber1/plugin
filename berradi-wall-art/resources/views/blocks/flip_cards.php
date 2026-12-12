<?php
/** Block (v2.9): cards that turn over on hover / tap to show a text and a link. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-flips pb-g pb-g-<?= e($d['columns']) ?>">
    <?php foreach ($items as $it): ?>
        <div class="pb-flip" tabindex="0">
            <div class="pb-flip-inner">
                <div class="pb-flip-front<?= $it['image'] !== '' ? ' has-image' : '' ?>">
                    <?php if ($it['image'] !== ''): ?><img src="<?= e(upload_url($it['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
                    <span class="pb-flip-title"><i class="bi bi-<?= e($it['icon']) ?>" aria-hidden="true"></i><strong><?= e($it['title']) ?></strong></span>
                    <i class="bi bi-arrow-repeat pb-flip-hint" aria-hidden="true"></i>
                </div>
                <div class="pb-flip-back">
                    <strong class="h5"><?= e($it['title']) ?></strong>
                    <?php if ($it['text'] !== ''): ?><p class="small"><?= nl2br(e($it['text'])) ?></p><?php endif; ?>
                    <?php if ($it['button'] !== '' && $it['url'] !== ''): ?><a class="btn btn-gold btn-sm" href="<?= e(Markup::href($it['url'])) ?>"><?= e($it['button']) ?></a><?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
