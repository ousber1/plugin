<?php $this->layout('layouts/storefront', ['seo' => $seo]); ?>
<section class="page-hero">
    <div class="container">
        <span class="eyebrow d-block"><?= e(__('blog.eyebrow')) ?></span>
        <h1 class="page-title mt-2"><?= e(__('blog.title')) ?></h1>
        <p class="page-lead"><?= e(__('blog.intro')) ?></p>
    </div>
</section>
<section class="section-sm">
    <div class="container">
        <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="<?= e(__('blog.categories')) ?>">
            <a class="chip-link<?= $category === null ? ' is-active' : '' ?>" href="<?= e(route('blog.index')) ?>"><?= e(__('blog.all')) ?></a>
            <?php foreach (\App\Services\Blog\Posts::CATEGORIES as $c): ?>
                <a class="chip-link<?= $category === $c ? ' is-active' : '' ?>" href="<?= e(route('blog.index')) ?>?category=<?= e($c) ?>"><?= e(__('blog.cat_' . $c)) ?></a>
            <?php endforeach; ?>
            <a class="chip-link ms-auto" href="<?= e(route('inspiration')) ?>"><i class="bi bi-camera me-1"></i><?= e(__('blog.insp_title')) ?></a>
        </nav>
        <?php if ($list['items'] === []): ?>
            <div class="empty-state text-center py-5"><i class="bi bi-journal-richtext display-5 text-gold"></i><p class="mt-3"><?= e(__('blog.none')) ?></p></div>
        <?php else: ?>
            <div class="post-grid">
                <?php foreach ($list['items'] as $post): ?><?= $this->insert('storefront/blog/_card', ['post' => $post]) ?><?php endforeach; ?>
            </div>
            <?php if ($list['pages'] > 1): ?>
                <nav class="d-flex justify-content-center gap-2 mt-4" aria-label="pagination">
                    <?php for ($i = 1; $i <= $list['pages']; $i++): ?>
                        <a class="chip-link<?= $i === $list['page'] ? ' is-active' : '' ?>" href="?<?= e(http_build_query(array_filter(['category' => $category, 'page' => $i > 1 ? $i : null]))) ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
