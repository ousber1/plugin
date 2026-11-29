<?php /** Product description. Vars: $p */ ?>
<div class="product-description">
    <?php if (!empty($p['description'])): ?>
        <?= nl2br(e($p['description'])) ?>
    <?php else: ?>
        <p class="text-muted-bwa mb-0"><?= e($p['short_description'] ?: __('product.no_description')) ?></p>
    <?php endif; ?>
</div>
