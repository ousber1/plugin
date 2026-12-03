<?php $logo = (string) setting('company_logo', ''); ?>
<?php if ($logo !== '' && empty($textOnly)): ?>
    <span class="brand-mark"><img src="<?= e(upload_url($logo)) ?>" alt="<?= e(brand()) ?>"></span>
<?php else: ?>
    <span class="brand-mark"><?php [$bn, $bs] = brand_parts(); ?><span class="brand-name"><?= e(mb_strtoupper($bn)) ?></span><?php if ($bs !== ''): ?><span class="brand-sub"><?= e(mb_strtoupper($bs)) ?></span><?php endif; ?></span>
<?php endif; ?>
