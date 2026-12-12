<?php /** Product specifications. Vars: $p, $variants, $sizes, $materials, $frames */ ?>
<table class="table spec-table mb-0">
    <tbody>
    <tr><th><?= e(__('shop.product_type')) ?></th><td><?= e(__('shop.type_' . $p['product_type'])) ?></td></tr>
    <?php if ($p['family'] === 'wall'): ?>
        <?php if ($sizes): ?><tr><th><?= e(__('product.sizes_available')) ?></th><td><?= e(implode(' · ', $sizes)) ?></td></tr><?php endif; ?>
        <?php if ($variants): ?><tr><th><?= e(__('product.material')) ?></th><td><?= e(implode(' · ', array_unique($materials))) ?></td></tr><?php endif; ?>
        <?php if ($variants): ?><tr><th><?= e(__('product.frame')) ?></th><td><?= e(implode(' · ', array_unique($frames))) ?></td></tr><?php endif; ?>
        <?php if ((int) $p['max_panels'] > 1): ?><tr><th><?= e(__('product.panels')) ?></th><td><?= (int) $p['min_panels'] ?>–<?= (int) $p['max_panels'] ?></td></tr><?php endif; ?>
    <?php else: ?>
        <?php foreach (['option1' => 'option1_name', 'option2' => 'option2_name'] as $opt => $nameKey): $vals = array_values(array_unique(array_filter(array_map(fn ($v) => (string) ($v[$opt] ?? ''), $variants)))); ?>
            <?php if ($vals !== [] && !empty($p[$nameKey])): ?><tr><th><?= e((string) $p[$nameKey]) ?></th><td><?= e(implode(' · ', $vals)) ?></td></tr><?php endif; ?>
        <?php endforeach; ?>
        <?php if ((int) $p['min_qty'] > 1): ?><tr><th><?= e(__('pdp.min_order')) ?></th><td><?= (int) $p['min_qty'] ?></td></tr><?php endif; ?>
    <?php endif; ?>
    <tr><th><?= e(__('product.customizable')) ?></th><td><?= e((int) $p['is_customizable'] === 1 || !empty($p['personalization']) ? __('common.yes') : __('common.no')) ?></td></tr>
    <?php if ((bool) setting('product_show_sku', true) && (string) $p['sku'] !== ''): ?><tr><th><?= e(__('product.sku')) ?></th><td><?= e($p['sku']) ?></td></tr><?php endif; ?>
    </tbody>
</table>
