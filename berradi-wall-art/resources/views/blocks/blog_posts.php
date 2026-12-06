<?php
/** Block (v2.9): latest published blog articles (real posts; hidden when there are none). */
if (!app()->router()->has('blog.index')) {
    return;
}
try {
    $posts = array_slice(\App\Services\Blog\Posts::published()['items'], 0, (int) $d['count']);
} catch (\Throwable) {
    $posts = [];
}
if ($posts === []) {
    return;
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <?php if ($d['title'] !== ''): ?><h2 class="section-title mb-0"><?= e($d['title']) ?></h2><?php endif; ?>
    <?php if ($d['button'] !== ''): ?><a class="btn btn-outline-dark btn-sm" href="<?= e(route('blog.index')) ?>"><?= e($d['button']) ?></a><?php endif; ?>
</div>
<div class="post-grid pb-posts">
    <?php foreach ($posts as $post): ?><?= $this->insert('storefront/blog/_card', ['post' => $post]) ?><?php endforeach; ?>
</div>
