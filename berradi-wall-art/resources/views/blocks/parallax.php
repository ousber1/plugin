<?php
/** Block (v2.9): full-width image that stays in place while the page scrolls, with a title and a button. */
use App\Services\PageBuilder\Markup;

if ($d['image'] === '' && $d['title'] === '') {
    return;
}
$bg = $d['image'] !== '' ? "background-image:url('" . e(upload_url($d['image'])) . "');" : '';
?>
<div class="pb-parallax pb-px-<?= e($d['height']) ?>" style="<?= $bg ?>--pb-hero-overlay:<?= (int) $d['overlay'] / 100 ?>">
    <span class="pb-hero-shade"></span>
    <div class="container pb-parallax-inner">
        <?php if ($d['title'] !== ''): ?><h2 class="pb-hero-title"><?= e($d['title']) ?></h2><?php endif; ?>
        <?php if ($d['text'] !== ''): ?><p class="pb-hero-lead"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
        <?php if ($d['button'] !== '' && $d['url'] !== ''): ?><a class="btn btn-gold btn-lg" href="<?= e(Markup::href($d['url'])) ?>"><?= e($d['button']) ?></a><?php endif; ?>
    </div>
</div>
