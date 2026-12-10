<?php
/** Block: newsletter sign-up (same consent rules as the rest of the site). */
$title = $d['title'] !== '' ? $d['title'] : __('newsletter.title');
$text = $d['text'] !== '' ? $d['text'] : __('newsletter.text');
?>
<div class="row g-4 align-items-center pb-newsletter">
    <div class="col-lg-6">
        <span class="pb-nl-ico" aria-hidden="true"><i class="bi bi-envelope-paper-heart"></i></span>
        <h2 class="pb-nl-title"><?= e($title) ?></h2>
        <p class="mb-0"><?= nl2br(e($text)) ?></p>
    </div>
    <div class="col-lg-6">
        <form method="post" action="<?= e(route('newsletter.subscribe')) ?>" class="newsletter-form" data-newsletter novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="source" value="page">
            <div class="input-group">
                <input type="email" name="email" class="form-control" placeholder="<?= e(__('newsletter.placeholder')) ?>" required autocomplete="email" aria-label="<?= e(__('auth.email')) ?>">
                <button class="btn btn-gold" type="submit"><?= e(__('newsletter.subscribe')) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?> pb-nl-arrow" aria-hidden="true"></i></button>
            </div>
            <label class="form-check mt-2 small">
                <input class="form-check-input" type="checkbox" name="consent" value="1" required>
                <span class="form-check-label"><?= e(__('newsletter.consent')) ?></span>
            </label>
            <div class="newsletter-feedback small mt-2" data-feedback role="status"></div>
        </form>
    </div>
</div>
