<?php
/** Block (v3.1): several YouTube / Vimeo videos; nothing is loaded from the video site before the visitor clicks play. */
use App\Services\PageBuilder\Markup;

$vids = [];
foreach ($d['items'] as $it) {
    $v = Markup::videoEmbed((string) $it['video_url']);
    if ($v !== null && $v['provider'] !== 'file') {
        $vids[] = $it + ['embed' => $v];
    }
}
if ($vids === []) {
    return;
}
\App\Services\Csp::allow('frame-src', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com');
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-vgrid pb-g pb-g-<?= e($d['columns']) ?>">
    <?php foreach ($vids as $it): ?>
        <figure class="pb-vgrid-item">
            <div class="pb-video pb-ratio-16x9">
                <button type="button" class="pb-video-play" data-pb-video="<?= e($it['embed']['src']) ?>" aria-label="<?= e(__('pb.play_video')) ?>">
                    <?php if ($it['poster'] !== ''): ?><img src="<?= e(upload_url($it['poster'])) ?>" alt="" loading="lazy"><?php endif; ?>
                    <span class="pb-play-icon"><i class="bi bi-play-fill"></i></span>
                    <span class="pb-video-note"><?= e(__('pb.video_note', ['site' => $it['embed']['provider'] === 'youtube' ? 'YouTube' : 'Vimeo'])) ?></span>
                </button>
            </div>
            <?php if ($it['title'] !== ''): ?><figcaption><?= e($it['title']) ?></figcaption><?php endif; ?>
        </figure>
    <?php endforeach; ?>
</div>
