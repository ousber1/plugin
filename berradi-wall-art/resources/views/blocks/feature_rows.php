<?php
/** Block (v3.0): rows of image + text that alternate sides (your story, your workshop, your services). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== '' || $i['text'] !== ''));
if ($items === []) {
    return;
}
?>
<div class="pb-frows">
    <?php foreach ($items as $n => $it): $href = $it['url'] !== '' ? Markup::href($it['url']) : ''; $flip = ($n % 2 === 1) xor ($d['start'] === 'end'); ?>
        <div class="pb-frow<?= $flip ? ' is-flip' : '' ?><?= $it['image'] === '' ? ' no-image' : '' ?>">
            <?php if ($it['image'] !== ''): ?><div class="pb-frow-media"><img src="<?= e(upload_url($it['image'])) ?>" alt="<?= e($it['title']) ?>" loading="lazy"></div><?php endif; ?>
            <div class="pb-frow-body">
                <?php if ($it['eyebrow'] !== ''): ?><span class="eyebrow"><?= e($it['eyebrow']) ?></span><?php endif; ?>
                <?php if ($it['title'] !== ''): ?><h3 class="pb-frow-title"><?= e($it['title']) ?></h3><?php endif; ?>
                <?php if ($it['text'] !== ''): ?><p><?= nl2br(e($it['text'])) ?></p><?php endif; ?>
                <?php if ($href !== '' && $it['button'] !== ''): ?><a class="btn btn-outline-bwa" href="<?= e($href) ?>"><?= e($it['button']) ?></a><?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
