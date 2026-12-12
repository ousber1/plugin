<?php /** Delivery & returns. Vars: $p */ ?>
<p><?= e(__('product.delivery_text', ['production' => (int) (((int) ($p['production_days'] ?? 0)) > 0 ? $p['production_days'] : setting('production_days', 3)), 'min' => (int) setting('shipping_min_days', 2), 'max' => (int) setting('shipping_max_days', 5)])) ?></p>
<?php if ((string) setting('shipping_free_threshold', '') !== ''): ?>
    <p><?= e(__('product.free_shipping_from', ['amount' => money((string) setting('shipping_free_threshold'))])) ?></p>
<?php endif; ?>
<p class="mb-0"><?= e(__('product.returns_text')) ?></p>
