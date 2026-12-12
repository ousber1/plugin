<?php
/** Block (v2.9): banner with a silent looping background video (uploaded MP4), text and button. */
use App\Services\PageBuilder\Markup;

$v = $d['video_url'] !== '' ? Markup::videoEmbed($d['video_url']) : null;
$file = $v !== null && $v['provider'] === 'file' ? $v['src'] : '';
?>
<div class="pb-hero pb-hero-background pb-vhero pb-h-<?= e($d['height']) ?> has-image" style="--pb-hero-overlay:<?= (int) $d['overlay'] / 100 ?>">
    <?php if ($file !== ''): ?>
        <video class="pb-hero-bg pb-vhero-video" autoplay muted loop playsinline preload="metadata"<?= $d['poster'] !== '' ? ' poster="' . e(upload_url($d['poster'])) . '"' : '' ?>><source src="<?= e($file) ?>" type="video/mp4"></video>
    <?php elseif ($d['poster'] !== ''): ?>
        <picture class="pb-hero-bg"><img src="<?= e(upload_url($d['poster'])) ?>" alt=""></picture>
    <?php endif; ?>
    <span class="pb-hero-shade"></span>
    <div class="container pb-hero-inner">
        <div class="pb-hero-text">
            <?php if ($d['eyebrow'] !== ''): ?><span class="eyebrow pb-accent-text"><?= e($d['eyebrow']) ?></span><?php endif; ?>
            <?php if ($d['title'] !== ''): ?><h2 class="pb-hero-title"><?= e($d['title']) ?></h2><?php endif; ?>
            <?php if ($d['subtitle'] !== ''): ?><p class="pb-hero-lead"><?= nl2br(e($d['subtitle'])) ?></p><?php endif; ?>
            <?php if ($d['button'] !== '' && $d['url'] !== ''): ?><div class="pb-actions"><a class="btn btn-gold btn-lg" href="<?= e(Markup::href($d['url'])) ?>"><?= e($d['button']) ?></a></div><?php endif; ?>
        </div>
    </div>
    <?php if ($file !== ''): ?><button type="button" class="pb-vhero-toggle" data-pb-vtoggle aria-label="<?= e(__('pb.video_pause')) ?>" data-play="<?= e(__('pb.video_play')) ?>" data-pause="<?= e(__('pb.video_pause')) ?>"><i class="bi bi-pause-fill"></i></button><?php endif; ?>
</div>
