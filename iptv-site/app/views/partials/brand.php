<?php defined('APP') || exit; $logo = (string) setting('logo_path'); ?>
<a class="brand" href="<?= e(url('')) ?>" aria-label="<?= e(setting('site_name')) ?> — home">
    <?php if ($logo !== '') : ?>
        <img src="<?= e(url($logo)) ?>" alt="<?= e(setting('site_name')) ?>" class="brand-logo" width="140" height="36">
    <?php else : ?>
        <svg class="brand-mark" viewBox="0 0 32 32" width="32" height="32" aria-hidden="true"><rect width="32" height="32" rx="9" fill="var(--accent)"/><path d="M12.5 10.5v11l9-5.5z" fill="#fff"/></svg>
        <span class="brand-text"><strong><?= e(setting('site_name')) ?></strong><small><?= e(setting('tagline')) ?></small></span>
    <?php endif; ?>
</a>
