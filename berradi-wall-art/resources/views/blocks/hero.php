<?php
/** Block: hero banner (background image or image beside the text). */
use App\Services\PageBuilder\Markup;

$tag = $d['heading'] === 'h1' ? 'h1' : 'h2';
$hasImage = $d['image'] !== '';
?>
<div class="pb-hero pb-hero-<?= e($d['layout']) ?> pb-h-<?= e($d['height']) ?><?= $hasImage ? ' has-image' : '' ?>" style="--pb-hero-overlay:<?= (int) $d['overlay'] / 100 ?>">
    <?php if ($hasImage && $d['layout'] === 'background'): ?>
        <picture class="pb-hero-bg">
            <?php if ($d['mobile_image'] !== ''): ?><source media="(max-width: 767px)" srcset="<?= e(upload_url($d['mobile_image'])) ?>"><?php endif; ?>
            <img src="<?= e(upload_url($d['image'])) ?>" alt="" fetchpriority="high">
        </picture>
        <span class="pb-hero-shade"></span>
    <?php endif; ?>
    <div class="container pb-hero-inner">
        <div class="pb-hero-text">
            <?php if ($d['eyebrow'] !== ''): ?><span class="eyebrow pb-accent-text"><?= e($d['eyebrow']) ?></span><?php endif; ?>
            <?php if ($d['title'] !== ''): ?><<?= $tag ?> class="pb-hero-title"><?= e($d['title']) ?></<?= $tag ?>><?php endif; ?>
            <?php if ($d['subtitle'] !== ''): ?><p class="pb-hero-lead"><?= nl2br(e($d['subtitle'])) ?></p><?php endif; ?>
            <?php if (($d['button'] !== '' && $d['url'] !== '') || ($d['button2'] !== '' && $d['url2'] !== '')): ?>
                <div class="pb-actions">
                    <?php if ($d['button'] !== '' && $d['url'] !== ''): ?><a class="btn btn-gold btn-lg" href="<?= e(Markup::href($d['url'])) ?>"><?= e($d['button']) ?></a><?php endif; ?>
                    <?php if ($d['button2'] !== '' && $d['url2'] !== ''): ?><a class="btn btn-outline-current btn-lg" href="<?= e(Markup::href($d['url2'])) ?>"><?= e($d['button2']) ?></a><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($hasImage && $d['layout'] === 'split'): ?>
            <div class="pb-hero-media"><img src="<?= e(upload_url($d['image'])) ?>" alt="" fetchpriority="high"></div>
        <?php endif; ?>
    </div>
</div>
