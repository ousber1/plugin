<?php
/** Product page section ("Sur mon mur" studio, wall art and cut-out laser pieces only). */
?>
<?php if ($default !== null && ($p['family'] === 'wall' || $p['product_type'] === 'laser_cut') && (float) $default['width_cm'] > 0): ?>
    <?= $this->insert('storefront/product/wall_studio', ['p' => $p, 'effect' => $effect, 'artUrl' => $images !== [] ? upload_url($images[0]['path']) : '']) ?>
<?php endif; ?>
