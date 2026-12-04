<?php
/** Home section: trust bar. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
?>
<section class="trust-bar">
    <div class="container">
        <div class="row g-3 text-center">
            <?php foreach ([['bi-gem', 'trust_quality'], ['bi-brush', 'trust_handmade'], ['bi-truck', 'trust_delivery'], ['bi-cash-coin', 'trust_cod']] as [$icon, $key]): ?>
                <div class="col-6 col-lg-3"><i class="bi <?= $icon ?>"></i><span><?= e(__('home.' . $key)) ?></span></div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
