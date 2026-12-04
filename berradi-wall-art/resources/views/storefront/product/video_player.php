<?php
/**
 * v2.5 one product video. Uploaded file: native player (muted loop when "autoplay" is on).
 * YouTube / Vimeo: a cover with a play button; the player (and its cookies) loads only after the click.
 *
 * @var array<string,mixed> $v      ProductMedia::decorate() row
 * @var string              $poster cover image URL ('' = none)
 * @var string              $title
 * @var bool                $autostart
 */
$auto = (int) ($v['autoplay'] ?? 0) === 1;
?>
<?php if ($v['provider'] === 'file'): ?>
    <video class="pv-player" controls playsinline preload="<?= !empty($autostart) ? 'auto' : 'none' ?>"<?= $poster !== '' ? ' poster="' . e($poster) . '"' : '' ?><?= $auto ? ' muted loop' : '' ?><?= $auto && !empty($autostart) ? ' autoplay data-autoplay' : ($auto ? ' data-autoplay' : '') ?> aria-label="<?= e($title) ?>">
        <source src="<?= e((string) $v['src']) ?>" type="<?= e((string) $v['mime']) ?>">
    </video>
<?php else: ?>
    <button type="button" class="pv-embed" data-gv-play="<?= e((string) $v['src']) ?>" aria-label="<?= e(__('media.play', ['title' => $title])) ?>">
        <?php if ($poster !== ''): ?><img src="<?= e($poster) ?>" alt="" loading="lazy"><?php endif; ?>
        <span class="pv-play" aria-hidden="true"><i class="bi bi-play-fill"></i></span>
        <span class="pv-note"><?= e(__('media.embed_note', ['site' => $v['provider'] === 'youtube' ? 'YouTube' : 'Vimeo'])) ?></span>
    </button>
<?php endif; ?>
