<?php
/** Block (v2.9): the shop's real contact details (Paramètres → Entreprise), opening hours, map and networks. */
use App\Services\Marketing\Widgets;

$address = trim((string) setting('company_address', '') . ' ' . (string) setting('company_city', ''));
$phone = (string) setting('company_phone', '');
$email = (string) setting('company_email', '');
$wa = whatsapp_link();
$hours = $d['show_hours'] ? Widgets::storeHours() : null;
$socials = $d['show_social'] ? Widgets::socials() : [];
if ($address === '' && $phone === '' && $email === '' && $wa === '') {
    return;
}
$names = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'pinterest' => 'Pinterest'];
$days = Widgets::openDays();
?>
<div class="pb-store<?= $d['show_map'] && $address !== '' ? ' has-map' : '' ?>">
    <div class="pb-store-info">
        <?php if ($d['title'] !== ''): ?><h2 class="section-title mb-2"><?= e($d['title']) ?></h2><?php endif; ?>
        <?php if ($d['text'] !== ''): ?><p class="text-muted-bwa"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
        <ul class="pb-store-list">
            <?php if ($address !== ''): ?><li><i class="bi bi-geo-alt pb-accent-text"></i><span><?= e($address) ?></span></li><?php endif; ?>
            <?php if ($phone !== ''): ?><li><i class="bi bi-telephone pb-accent-text"></i><a href="tel:<?= e(Widgets::phone()) ?>" dir="ltr"><?= e($phone) ?></a></li><?php endif; ?>
            <?php if ($wa !== ''): ?><li><i class="bi bi-whatsapp pb-accent-text"></i><a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a></li><?php endif; ?>
            <?php if ($email !== ''): ?><li><i class="bi bi-envelope pb-accent-text"></i><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></li><?php endif; ?>
            <?php if ($hours !== null): ?>
                <li><i class="bi bi-clock pb-accent-text"></i><span>
                    <strong class="store-hours <?= $hours['open'] ? 'is-open' : 'is-closed' ?>"><span class="dot" aria-hidden="true"></span><?= e(__($hours['open'] ? 'widgets.open_now' : 'widgets.closed_now')) ?></strong> · <?= e($hours['text']) ?><br>
                    <small class="text-muted-bwa"><?= e(implode(', ', array_map(fn ($n) => __('widgets.day_' . $n), $days))) ?> · <?= e((string) setting('widget_hours_open', '09:00')) ?>–<?= e((string) setting('widget_hours_close', '19:00')) ?></small>
                </span></li>
            <?php endif; ?>
        </ul>
        <?php if ($socials !== []): ?>
            <div class="pb-social is-icons mt-3">
                <?php foreach ($socials as $n => $u): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="<?= e($names[$n] ?? $n) ?>"><i class="bi bi-<?= e($n) ?>"></i></a><?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($d['show_map'] && $address !== ''): ?>
        <div class="pb-map pb-store-map">
            <button type="button" class="pb-map-load" data-pb-map="<?= e('https://www.google.com/maps?q=' . rawurlencode($address) . '&output=embed') ?>" data-title="<?= e($address) ?>">
                <i class="bi bi-geo-alt-fill"></i><strong><?= e($address) ?></strong><span><?= e(__('pb.map_load')) ?></span>
            </button>
        </div>
    <?php endif; ?>
</div>
