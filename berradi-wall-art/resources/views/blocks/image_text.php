<?php
/** Block: image beside a text. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter(array_map('trim', explode("\n", (string) $d['checklist']))));
?>
<div class="row align-items-center g-4 g-lg-5 pb-image-text">
    <div class="col-lg-6<?= $d['image_side'] === 'end' ? ' order-lg-2' : '' ?>">
        <?php if ($d['image'] !== ''): ?>
            <div class="pb-media pb-ratio-<?= e($d['ratio']) ?>"><img src="<?= e(upload_url($d['image'])) ?>" alt="" loading="lazy"></div>
        <?php else: ?>
            <div class="pb-media pb-ratio-4x3 pb-media-empty" aria-hidden="true"><i class="bi bi-image"></i></div>
        <?php endif; ?>
    </div>
    <div class="col-lg-6">
        <?php if ($d['eyebrow'] !== ''): ?><span class="eyebrow pb-accent-text"><?= e($d['eyebrow']) ?></span><?php endif; ?>
        <?php if ($d['title'] !== ''): ?><h2 class="section-title mt-2"><?= e($d['title']) ?></h2><hr class="gold-rule"><?php endif; ?>
        <div class="pb-prose" dir="auto"><?= Markup::html($d['body']) ?></div>
        <?php if ($items !== []): ?>
            <ul class="check-list mb-4"><?php foreach ($items as $it): ?><li><i class="bi bi-check2"></i><?= e($it) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <?php if ($d['button'] !== '' && $d['url'] !== ''): ?><a class="btn btn-bwa btn-lg" href="<?= e(Markup::href($d['url'])) ?>"><?= e($d['button']) ?></a><?php endif; ?>
    </div>
</div>
