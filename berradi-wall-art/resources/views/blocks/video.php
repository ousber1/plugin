<?php
/**
 * Block: YouTube / Vimeo video. Nothing is loaded from the video site until the visitor clicks play
 * (privacy, speed); the player host is then allowed by the page's security policy.
 */
use App\Services\PageBuilder\Markup;

$v = Markup::videoEmbed($d['video_url']);
if ($v === null) {
    return;
}
\App\Services\Csp::allow('frame-src', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com');
$poster = $d['poster'] !== '' ? upload_url($d['poster']) : ($v['provider'] === 'youtube' ? '' : '');
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-video pb-ratio-<?= e($d['ratio']) ?>">
    <?php if ($v['provider'] === 'file'): ?>
        <video src="<?= e($v['src']) ?>" controls preload="metadata"<?= $poster !== '' ? ' poster="' . e($poster) . '"' : '' ?>></video>
    <?php else: ?>
        <button type="button" class="pb-video-play" data-pb-video="<?= e($v['src']) ?>" aria-label="<?= e(__('pb.play_video')) ?>">
            <?php if ($poster !== ''): ?><img src="<?= e($poster) ?>" alt="" loading="lazy"><?php endif; ?>
            <span class="pb-play-icon"><i class="bi bi-play-fill"></i></span>
            <span class="pb-video-note"><?= e(__('pb.video_note', ['site' => $v['provider'] === 'youtube' ? 'YouTube' : 'Vimeo'])) ?></span>
        </button>
    <?php endif; ?>
</div>
