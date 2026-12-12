<?php $this->layout('layouts/storefront', ['seo' => $seo]); ?>
<?php if (\App\Services\Marketing\Widgets::on('reading_progress')): ?><div class="reading-progress" role="progressbar" aria-label="<?= e(__('widgets.reading_progress')) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span data-reading-progress></span></div><?php endif; ?>
<article class="post-article">
    <header class="post-hero">
        <div class="container" style="max-width:820px">
            <?= $this->insert('storefront/partials/breadcrumbs', ['crumbs' => $crumbs]) ?>
            <span class="eyebrow d-block mt-3"><?= e(__('blog.cat_' . $post['category'])) ?></span>
            <h1 class="page-title mt-2"><?= e((string) $post['title']) ?></h1>
            <p class="small text-muted-bwa"><?= e(format_date((string) $post['published_at'])) ?> · <?= e(__('blog.minutes', ['n' => \App\Services\Blog\Posts::readingMinutes((string) $post['body'])])) ?></p>
            <?php if (!empty($post['excerpt'])): ?><p class="page-lead"><?= e((string) $post['excerpt']) ?></p><?php endif; ?>
        </div>
    </header>
    <?php if (!empty($post['cover_image'])): ?>
        <div class="container" style="max-width:1000px"><img class="post-cover" src="<?= e(upload_url((string) $post['cover_image'])) ?>" alt="<?= e((string) $post['title']) ?>"></div>
    <?php endif; ?>
    <div class="container post-body" style="max-width:760px" dir="auto" data-reading-body><?= $html ?></div>
    <div class="container" style="max-width:760px">
        <div class="share-row my-4">
            <span class="small text-muted-bwa me-1"><?= e(__('widgets.share')) ?></span>
            <?php $u = absolute_url('blog/' . $post['slug']); ?>
            <a href="<?= e('https://wa.me/?text=' . rawurlencode($post['title'] . ' ' . $u)) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a>
            <a href="<?= e('https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($u)) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="bi bi-facebook"></i></a>
            <a href="<?= e('https://pinterest.com/pin/create/button/?url=' . rawurlencode($u)) ?>" target="_blank" rel="noopener" aria-label="Pinterest"><i class="bi bi-pinterest"></i></a>
        </div>
    </div>
</article>
<?php if ($products !== []): ?>
    <section class="pb-5"><div class="container">
        <?= $this->insert('storefront/partials/section_head', ['title' => __('blog.shop_article')]) ?>
        <?= $this->insert('storefront/partials/product_grid', ['items' => $products]) ?>
    </div></section>
<?php endif; ?>
<?php if ($related !== []): ?>
    <section class="pb-5"><div class="container">
        <?= $this->insert('storefront/partials/section_head', ['title' => __('blog.related')]) ?>
        <div class="post-grid"><?php foreach ($related as $rp): ?><?= $this->insert('storefront/blog/_card', ['post' => $rp]) ?><?php endforeach; ?></div>
    </div></section>
<?php endif; ?>
