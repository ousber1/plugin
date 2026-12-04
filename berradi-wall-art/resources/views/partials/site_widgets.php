<?php
/**
 * Site-wide widgets (Apparence → Widgets) and marketing popups (Apparence → Popups).
 * Vars: $pagePreview (bool) — nothing intrusive in the page-builder preview.
 */
use App\Services\Marketing\Popups;
use App\Services\Marketing\Widgets;

if (!\App\Core\App::instance()->isInstalled()) {
    return;
}
$preview = !empty($pagePreview);
$wa = whatsapp_link(null, __('common.whatsapp_greeting'));
$path = \App\Core\Request::current()?->path() ?? '/';
$popups = $preview ? [] : Popups::forPage($path, locale());
$socials = Widgets::socials();
// v2.6: keep the buying pages calm (no notices or tabs on basket, checkout, account and order pages)
$calm = (bool) preg_match('#^/?(checkout|cart|account|order|login|register|password)#', $path);
$sales = !$preview && !$calm && Widgets::on('recent_sales') ? Widgets::recentSales() : [];
$coupon = !$preview && !str_starts_with(ltrim($path, '/'), 'checkout') && Widgets::on('coupon_tab') ? Widgets::coupon() : null;
$tel = !$preview && Widgets::on('call_button') ? Widgets::phone() : '';
?>
<?php if (Widgets::on('whatsapp') && $wa !== ''): $label = Widgets::whatsappLabel(); ?>
    <a class="whatsapp-fab side-<?= e(Widgets::whatsappSide()) ?><?= $label !== '' ? ' has-label' : '' ?>" href="<?= e($wa) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i><?php if ($label !== ''): ?><span><?= e($label) ?></span><?php endif; ?></a>
<?php endif; ?>
<?php if (Widgets::on('social_float') && $socials !== []): ?>
    <nav class="social-float side-<?= e(Widgets::whatsappSide() === 'end' ? 'start' : 'end') ?>" aria-label="<?= e(__('widgets.follow_us')) ?>">
        <?php foreach ($socials as $n => $u): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="<?= e(ucfirst($n)) ?>"><i class="bi bi-<?= e($n) ?>"></i></a><?php endforeach; ?>
    </nav>
<?php endif; ?>
<?php if (Widgets::on('back_to_top')): ?>
    <button type="button" class="back-to-top side-<?= e(Widgets::whatsappSide() === 'end' ? 'start' : 'end') ?>" data-back-to-top aria-label="<?= e(__('widgets.back_to_top')) ?>" hidden><i class="bi bi-arrow-up"></i></button>
<?php endif; ?>
<?php if ($tel !== ''): ?>
    <a class="call-fab side-<?= e(Widgets::whatsappSide()) ?><?= Widgets::on('whatsapp') && $wa !== '' ? ' above-wa' : '' ?>" href="tel:<?= e($tel) ?>" aria-label="<?= e(__('widgets.call_us')) ?>"><i class="bi bi-telephone-fill"></i></a>
<?php endif; ?>
<?php if ($coupon !== null): ?>
    <div class="coupon-tab side-<?= e(Widgets::whatsappSide()) ?>" data-coupon-tab>
        <button type="button" class="ct-handle" data-coupon-toggle aria-expanded="false" aria-controls="coupon-panel"><i class="bi bi-ticket-perforated"></i><span><?= e($coupon['label']) ?></span></button>
        <div class="ct-panel" id="coupon-panel" role="dialog" aria-label="<?= e(__('widgets.coupon')) ?>" hidden>
            <button type="button" class="ct-close" data-coupon-toggle aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x-lg"></i></button>
            <p class="ct-title"><?= e($coupon['text'] !== '' ? $coupon['text'] : __('widgets.coupon_default', ['label' => $coupon['label']])) ?></p>
            <button type="button" class="pb-code ct-code" data-pb-copy="<?= e($coupon['code']) ?>"><i class="bi bi-ticket-perforated"></i> <?= e($coupon['code']) ?> <small><?= e(__('pb.copy_code')) ?></small></button>
            <p class="ct-terms"><?= e(__('widgets.coupon_how')) ?><?php if ($coupon['min'] !== ''): ?> · <?= e(__('widgets.coupon_min', ['amount' => $coupon['min']])) ?><?php endif; ?><?php if ($coupon['ends'] !== ''): ?> · <?= e(__('widgets.coupon_until', ['date' => $coupon['ends']])) ?><?php endif; ?></p>
        </div>
    </div>
<?php endif; ?>
<?php if ($sales !== []): ?>
    <div class="sale-toast" data-sales='<?= e((string) json_encode($sales, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>' data-tpl-city="<?= e(__('widgets.sale_city')) ?>" data-tpl="<?= e(__('widgets.sale_nocity')) ?>" role="status" aria-live="polite" hidden>
        <a class="st-link" href="#" data-st-link><img src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="" data-st-img width="56" height="56"><span class="st-body"><span class="st-line" data-st-line></span><strong data-st-title></strong><small><i class="bi bi-patch-check-fill me-1"></i><span data-st-ago></span></small></span></a>
        <button type="button" class="st-close" data-st-close aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x"></i></button>
    </div>
<?php endif; ?>
<?php if (!$preview && Widgets::on('cart_reminder')): ?>
    <span hidden data-cart-reminder="<?= e(__('widgets.cart_reminder')) ?>"></span>
<?php endif; ?>
<?php foreach ($popups as $pp): ?>
    <div class="bwa-popup is-<?= e($pp['layout']) ?> kind-<?= e($pp['kind']) ?>" data-popup='<?= e((string) json_encode(['id' => $pp['id'], 'v' => $pp['version'], 'trigger' => $pp['trigger'], 'value' => $pp['value'], 'device' => $pp['device'], 'frequency' => $pp['frequency'], 'days' => $pp['days']])) ?>'
         <?= $pp['layout'] === 'modal' ? 'role="dialog" aria-modal="true"' : 'role="region"' ?> aria-label="<?= e($pp['title'] !== '' ? $pp['title'] : __('widgets.offer')) ?>" data-event-url="<?= e(url('popup/' . $pp['id'])) ?>" hidden>
        <?php if ($pp['layout'] === 'modal'): ?><div class="bwa-popup-backdrop" data-popup-close></div><?php endif; ?>
        <div class="bwa-popup-box<?= $pp['image'] !== '' && !str_starts_with($pp['layout'], 'bar_') ? ' has-image' : '' ?>">
            <button type="button" class="bwa-popup-close" data-popup-close aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x-lg"></i></button>
            <?php if ($pp['image'] !== '' && !str_starts_with($pp['layout'], 'bar_')): ?><div class="bwa-popup-img"><img src="<?= e(upload_url($pp['image'])) ?>" alt="" loading="lazy"></div><?php endif; ?>
            <div class="bwa-popup-content">
                <?php if ($pp['title'] !== ''): ?><p class="bwa-popup-title"><?= e($pp['title']) ?></p><?php endif; ?>
                <?php if ($pp['body'] !== '' && $pp['kind'] !== 'whatsapp'): ?><p class="bwa-popup-text"><?= nl2br(e($pp['body'])) ?></p><?php endif; ?>
                <?php if ($pp['coupon'] !== ''): ?>
                    <button type="button" class="pb-code bwa-popup-code" data-pb-copy="<?= e($pp['coupon']) ?>"><i class="bi bi-ticket-perforated"></i> <?= e($pp['coupon']) ?> <small><?= e(__('pb.copy_code')) ?></small></button>
                <?php endif; ?>
                <?php if ($pp['kind'] === 'newsletter'): ?>
                    <form method="post" action="<?= e(route('newsletter.subscribe')) ?>" class="newsletter-form bwa-popup-form" data-newsletter novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="source" value="popup">
                        <div class="input-group">
                            <input type="email" name="email" class="form-control" placeholder="<?= e(__('newsletter.placeholder')) ?>" required autocomplete="email" aria-label="<?= e(__('auth.email')) ?>">
                            <button class="btn btn-gold" type="submit" data-popup-click><?= e($pp['button'] !== '' ? $pp['button'] : __('newsletter.subscribe')) ?></button>
                        </div>
                        <label class="form-check mt-2 small"><input class="form-check-input" type="checkbox" name="consent" value="1" required><span class="form-check-label"><?= e(__('newsletter.consent')) ?></span></label>
                        <div class="newsletter-feedback small mt-1" data-feedback role="status"></div>
                    </form>
                <?php elseif ($pp['url'] !== ''): ?>
                    <a class="btn <?= $pp['kind'] === 'whatsapp' ? 'btn-whatsapp' : 'btn-gold' ?>" href="<?= e(\App\Services\PageBuilder\Markup::href($pp['url'])) ?>" data-popup-click<?= str_starts_with($pp['url'], 'https://') ? ' target="_blank" rel="noopener"' : '' ?>><?php if ($pp['kind'] === 'whatsapp'): ?><i class="bi bi-whatsapp me-2"></i><?php endif; ?><?= e($pp['button'] !== '' ? $pp['button'] : ($pp['kind'] === 'whatsapp' ? 'WhatsApp' : __('home.discover'))) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
