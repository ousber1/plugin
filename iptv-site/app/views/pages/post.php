<?php defined('APP') || exit; ?>
<article>
    <section class="page-head"><div class="wrap narrow">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('')) ?>">Home</a> <span>/</span> <a href="<?= e(url('blog')) ?>">Blog</a></nav>
        <h1><?= e($post['title']) ?></h1>
        <p class="muted"><time datetime="<?= e(substr((string) $post['published_at'], 0, 10)) ?>"><?= e(fmt_date($post['published_at'])) ?></time></p>
    </div></section>
    <section class="section"><div class="wrap narrow prose">
        <?= App\View::markdown((string) $post['body']) ?>
        <div class="cta-inline"><a class="btn btn-primary" href="<?= e(url('pricing')) ?>">See plans</a></div>
    </div></section>
</article>
