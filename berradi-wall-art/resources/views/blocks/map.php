<?php
/** Block: Google map of an address, loaded only when the visitor clicks (privacy, speed). */
$address = trim($d['address'] !== '' ? $d['address'] : trim((string) setting('company_address', '') . ' ' . (string) setting('company_city', '')));
if ($address === '') {
    return;
}
$src = 'https://www.google.com/maps?q=' . rawurlencode($address) . '&output=embed';
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-map" style="height:<?= (int) $d['height'] ?>px">
    <button type="button" class="pb-map-load" data-pb-map="<?= e($src) ?>" data-title="<?= e($address) ?>">
        <i class="bi bi-geo-alt-fill"></i>
        <strong><?= e($address) ?></strong>
        <span><?= e(__('pb.map_load')) ?></span>
    </button>
</div>
<p class="small mt-2 mb-0"><a href="<?= e('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address)) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i><?= e(__('pb.map_open')) ?></a></p>
