<?php defined('APP') || exit; $bul = array_filter(array_map('trim', explode("\n", (string) $d['bullets']))); ?>
<section<?= $attrs ?>><div class="wrap">
    <div class="itext img-<?= e($d['side']) ?><?= $d['image'] === '' ? ' no-img' : '' ?>">
        <div class="itext-body">
            <?php if ($d['eyebrow'] !== '') : ?><p class="eyebrow"><?= e($d['eyebrow']) ?></p><?php endif; ?>
            <?php if ($d['title'] !== '') : ?><h2><?= e($d['title']) ?></h2><?php endif; ?>
            <div class="prose"><?= App\View::markdown((string) $d['text']) ?></div>
            <?php if ($bul) : ?><ul class="checks"><?php foreach ($bul as $b) : ?><li><?= e($b) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($d['btn_text'] !== '') : ?><p><a class="btn btn-primary" href="<?= e(App\Builder::href($d['btn_url'])) ?>"><?= e($d['btn_text']) ?></a></p><?php endif; ?>
        </div>
        <?php if ($d['image'] !== '') : ?><figure class="itext-img"><img src="<?= e(App\Builder::img($d['image'])) ?>" alt="<?= e($d['title']) ?>" loading="lazy"></figure><?php endif; ?>
    </div>
</div></section>
