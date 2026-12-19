<?php defined('APP') || exit; ?>
<div class="a-title"><div><h1>Media library</h1><p>Images for your pages, logo and blog. JPG, PNG, WebP or GIF up to 8 MB.</p></div></div>
<section class="a-card">
    <form class="upload-drop" method="post" action="<?= e(url('admin/media/upload')) ?>" enctype="multipart/form-data"><?= App\Csrf::field() ?>
        <?= icon('box', 28) ?><div><strong>Upload images</strong><small class="muted">Select one or more files</small></div>
        <input type="file" name="file[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required>
        <button class="btn btn-primary btn-sm">Upload</button>
    </form>
</section>
<section class="a-card mt">
    <?php if (!$rows) : ?><p class="muted">No images yet.</p><?php endif; ?>
    <div class="media-grid">
        <?php foreach ($rows as $m) : ?>
        <figure class="media-item">
            <a href="<?= e(url($m['path'])) ?>" target="_blank" rel="noopener"><img src="<?= e(url($m['path'])) ?>" alt="<?= e($m['alt'] ?: $m['name']) ?>" loading="lazy"></a>
            <figcaption><span title="<?= e($m['name']) ?>"><?= e($m['name']) ?></span><small class="muted"><?= (int) $m['width'] ?>×<?= (int) $m['height'] ?> · <?= number_format($m['size'] / 1024) ?> KB</small>
                <div class="copy-field"><input readonly value="<?= e($m['path']) ?>" aria-label="Image path"><button type="button" class="btn btn-ghost btn-sm" data-copy>Copy</button></div>
                <form method="post" action="<?= e(url('admin/media/delete')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="link-danger" data-confirm="Delete this image? Pages using it will show no image.">Delete</button></form>
            </figcaption>
        </figure>
        <?php endforeach; ?>
    </div>
</section>
