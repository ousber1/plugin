<?php
/** Home section: 12. FAQ. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$faqs = \App\Services\CatalogService::faqs(6);
?>
<?php if ($faqs !== []): ?>
    <section class="section">
        <div class="container" style="max-width:860px">
            <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('pages.faq_eyebrow'), 'title' => __('pages.faq'), 'center' => true]) ?>
            <?= $this->insert('storefront/partials/faq_list', ['faqs' => $faqs, 'id' => 'homeFaq']) ?>
            <div class="text-center mt-4"><a class="btn-link-bwa" href="<?= e(route('page.faq')) ?>"><?= e(__('home.view_all')) ?></a></div>
        </div>
    </section>
<?php endif; ?>
