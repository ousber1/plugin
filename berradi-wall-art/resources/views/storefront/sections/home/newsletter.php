<?php
/** Home section: 13-14. Newsletter + WhatsApp. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$wa = whatsapp_link(null, __('common.whatsapp_greeting'));
?>
<section class="newsletter-band">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <span class="eyebrow text-gold"><?= e(__('newsletter.eyebrow')) ?></span>
                <h2 class="mt-2 text-white"><?= e(__('newsletter.title')) ?></h2>
                <p class="mb-0"><?= e(__('newsletter.text')) ?></p>
            </div>
            <div class="col-lg-6">
                <form method="post" action="<?= e(route('newsletter.subscribe')) ?>" class="newsletter-form" data-newsletter novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="source" value="home">
                    <div class="input-group">
                        <input type="email" name="email" class="form-control<?= invalid('newsletter_email') ?>" placeholder="<?= e(__('newsletter.placeholder')) ?>" required autocomplete="email" value="<?= e(old('newsletter_email')) ?>" aria-label="<?= e(__('auth.email')) ?>">
                        <button class="btn btn-gold" type="submit"><?= e(__('newsletter.subscribe')) ?></button>
                    </div>
                    <label class="form-check mt-2 small">
                        <input class="form-check-input" type="checkbox" name="consent" value="1" required>
                        <span class="form-check-label"><?= e(__('newsletter.consent')) ?></span>
                    </label>
                    <div class="newsletter-feedback small mt-2" data-feedback role="status"><?= error('newsletter_email') ? e(error('newsletter_email')) : '' ?></div>
                </form>
                <?php if ($wa !== ''): ?>
                    <a class="whatsapp-line mt-3" href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> <?= e(__('home.whatsapp_band')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
