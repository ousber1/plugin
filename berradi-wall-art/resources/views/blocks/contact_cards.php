<?php
/** Block (v3.1): contact cards from the shop's real details (Paramètres → Entreprise). Hidden when none is set. */
use App\Services\Marketing\Widgets;

$cards = [];
$wa = whatsapp_link(null, __('common.whatsapp_greeting'));
if ($wa !== '') {
    $cards[] = ['icon' => 'whatsapp', 'label' => 'WhatsApp', 'value' => __('pb.contact_wa'), 'url' => $wa, 'ext' => true];
}
$phone = (string) setting('company_phone', '');
if ($phone !== '') {
    $cards[] = ['icon' => 'telephone', 'label' => __('pb.contact_phone'), 'value' => $phone, 'url' => 'tel:' . Widgets::phone(), 'ext' => false];
}
$email = (string) setting('company_email', '');
if ($email !== '') {
    $cards[] = ['icon' => 'envelope', 'label' => __('pb.contact_email'), 'value' => $email, 'url' => 'mailto:' . $email, 'ext' => false];
}
$address = trim((string) setting('company_address', '') . ' ' . (string) setting('company_city', ''));
if ($address !== '') {
    $cards[] = ['icon' => 'geo-alt', 'label' => __('pb.contact_address'), 'value' => $address, 'url' => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address), 'ext' => true];
}
if ($cards === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-contacts is-<?= e($d['look']) ?>">
    <?php foreach ($cards as $c): ?>
        <a class="pb-contact" href="<?= e($c['url']) ?>"<?= $c['ext'] ? ' target="_blank" rel="noopener"' : '' ?>>
            <span class="pb-contact-icon"><i class="bi bi-<?= e($c['icon']) ?>" aria-hidden="true"></i></span>
            <span class="pb-contact-body"><small><?= e($c['label']) ?></small><strong<?= $c['icon'] === 'telephone' ? ' dir="ltr"' : '' ?>><?= e($c['value']) ?></strong></span>
        </a>
    <?php endforeach; ?>
</div>
