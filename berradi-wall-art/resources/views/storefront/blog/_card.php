<?php /** Blog card. Var: $post */ $url = route('blog.show', ['slug' => $post['slug']]); ?>
<article class="post-card">
    <a href="<?= e($url) ?>" class="post-media">
        <?php if (!empty($post['cover_image'])): ?><img src="<?= e(upload_url((string) $post['cover_image'])) ?>" alt="<?= e((string) $post['title']) ?>" loading="lazy" decoding="async">
        <?php else: ?><span class="post-placeholder"><i class="bi bi-journal-richtext"></i></span><?php endif; ?>
    </a>
    <div class="post-info">
        <span class="post-cat"><?= e(__('blog.cat_' . $post['category'])) ?> · <?= e(format_date((string) $post['published_at'])) ?></span>
        <h3 class="post-title"><a href="<?= e($url) ?>"><?= e((string) $post['title']) ?></a></h3>
        <?php if (!empty($post['excerpt'])): ?><p class="post-excerpt"><?= e((string) $post['excerpt']) ?></p><?php endif; ?>
        <a class="btn-link-bwa small" href="<?= e($url) ?>"><?= e(__('blog.read')) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>"></i></a>
    </div>
</article>
