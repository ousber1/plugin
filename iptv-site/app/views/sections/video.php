<?php defined('APP') || exit; $src = App\Builder::embed((string) $d['provider'], (string) $d['video']); ?>
<section<?= $attrs ?>><div class="wrap narrow">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <?php if ($src) : ?><div class="video"><iframe src="<?= e($src) ?>" title="<?= e($d['title'] ?: 'Video') ?>" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
    <?php else : ?><p class="center muted">Add a YouTube or Vimeo link in the editor.</p><?php endif; ?>
</div></section>
