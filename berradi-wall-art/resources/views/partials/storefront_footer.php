<?php
$company = brand();
$email = (string) setting('company_email', '');
$phone = (string) setting('company_phone', '');
$address = trim((string) setting('company_address', '') . ' ' . (string) setting('company_city', ''));
$wa = whatsapp_link(null, __('common.whatsapp_greeting'));
$socials = \App\Core\App::instance()->isInstalled() ? \App\Services\Marketing\Widgets::socials() : [];
?>
<footer class="site-footer pt-5 mt-auto">
    <?php if (\App\Core\App::instance()->isInstalled() && (\App\Services\Theme::current()['footer_layout'] ?? '') === 'big' && ($wa !== '' || $phone !== '' || $email !== '')): ?>
        <div class="container footer-cta-band">
            <div>
                <span class="eyebrow"><?= e(__('appearance.footer_cta_eyebrow')) ?></span>
                <p class="footer-cta-title"><?= e(__('appearance.footer_cta_title')) ?></p>
            </div>
            <div class="footer-cta-actions">
                <?php if ($wa !== ''): ?><a class="btn btn-gold" href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a><?php endif; ?>
                <?php if ($phone !== ''): ?><a class="btn btn-outline-light" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>" dir="ltr"><i class="bi bi-telephone me-1"></i><?= e($phone) ?></a><?php endif; ?>
                <?php if ($wa === '' && $phone === '' && $email !== ''): ?><a class="btn btn-outline-light" href="mailto:<?= e($email) ?>"><i class="bi bi-envelope me-1"></i><?= e($email) ?></a><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
    <div class="container py-4">
        <div class="row g-4 g-lg-5">
            <div class="col-lg-4">
                <a href="<?= e(route('home')) ?>" class="d-inline-block mb-3"><?= $this->insert('partials/brand', ['textOnly' => true]) ?></a>
                <p class="mb-4" style="max-width:340px"><?= e(__('common.footer_about')) ?></p>
                <div class="d-flex gap-3 fs-5">
                    <?php foreach ($socials as $network => $link): ?>
                        <a href="<?= e($link) ?>" target="_blank" rel="noopener" aria-label="<?= e(ucfirst($network)) ?>"><i class="bi bi-<?= e($network) ?>"></i></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="col-6 col-lg-2">
                <h6><?= e(__('nav.shop')) ?></h6>
                <ul class="list-unstyled d-grid gap-2">
                    <?php foreach (['shop.wall' => 'universe.nav_wall', 'shop.gifts' => 'universe.nav_gift', 'shop.laser' => 'universe.nav_laser', 'shop.index' => 'nav.shop', 'builder.index' => 'nav.custom', 'collections.index' => 'nav.collections', 'shop.best_sellers' => 'nav.best_sellers', 'shop.new' => 'shop.new_arrivals', 'shop.offers' => 'shop.offers'] as $r => $label): ?>
                        <?php if (app()->router()->has($r)): ?><li><a href="<?= e(route($r)) ?>"><?= e(__($label)) ?></a></li><?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h6><?= e(__('nav.help')) ?></h6>
                <ul class="list-unstyled d-grid gap-2">
                    <?php foreach (['page.about' => 'nav.about', 'page.faq' => 'pages.faq', 'page.contact' => 'nav.contact', 'order.track' => 'nav.track', 'blog.index' => 'blog.title', 'inspiration' => 'blog.insp_title', 'gift_card' => 'giftcard.page_title', 'gallery_wall' => 'gallery.title', 'business.index' => 'b2b.nav'] as $r => $label): ?>
                        <?php if (app()->router()->has($r) && ($r !== 'gallery_wall' || (bool) setting('gallery_wall_enabled', false)) && ($r !== 'business.index' || \App\Services\Sales\Business::enabled())): ?><li><a href="<?= e(route($r)) ?>"><?= e(__($label)) ?></a></li><?php endif; ?>
                    <?php endforeach; ?>
                    <li><a href="<?= e(auth_customer() ? route('customer.account') : route('customer.login')) ?>"><?= e(__('nav.account')) ?></a></li>
                    <?php if (\App\Core\App::instance()->isInstalled()): ?>
                        <?php foreach (\App\Services\PageBuilder\Pages::footerLinks() as $fl): ?><li><a href="<?= e($fl['url']) ?>"><?= e($fl['title']) ?></a></li><?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </div>
            <div class="col-lg-4">
                <h6><?= e(__('nav.contact')) ?></h6>
                <ul class="list-unstyled d-grid gap-2">
                    <?php if ($address !== ''): ?><li><i class="bi bi-geo-alt me-2 text-gold"></i><?= e($address) ?></li><?php endif; ?>
                    <?php if ($phone !== ''): ?><li><i class="bi bi-telephone me-2 text-gold"></i><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>" dir="ltr"><?= e($phone) ?></a></li><?php endif; ?>
                    <?php if ($email !== ''): ?><li><i class="bi bi-envelope me-2 text-gold"></i><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></li><?php endif; ?>
                    <?php if ($wa !== ''): ?><li><i class="bi bi-whatsapp me-2 text-gold"></i><a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a></li><?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
    <?php $payMethods = \App\Core\App::instance()->isInstalled() ? \App\Services\Payments\PaymentRegistry::available() : []; ?>
    <?php if ($payMethods !== []): ?>
        <div class="container footer-pay">
            <span class="fp-label"><?= e(__('gifts.payment_methods')) ?></span>
            <?php foreach ($payMethods as $pm): ?>
                <span class="fp-chip"><i class="bi <?= (int) $pm['is_online'] ? 'bi-credit-card' : ($pm['code'] === 'cod' ? 'bi-cash-stack' : ($pm['code'] === 'bank_transfer' ? 'bi-bank' : 'bi-wallet2')) ?>"></i><?= e($pm['name']) ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="footer-bottom py-3">
        <div class="container d-flex flex-column flex-md-row justify-content-between gap-2">
            <span>&copy; <?= date('Y') ?> <?= e($company) ?>. <?= e(__('common.rights')) ?></span>
            <span>
                <?php if (\App\Services\Tracking\TrackingService::enabled() !== [] && \App\Services\Tracking\TrackingService::consentRequired()): ?><a href="#" class="me-3" data-consent-open><?= e(__('consent.manage')) ?></a><?php endif; ?>
                <?= e(__('common.made_in_morocco')) ?>
            </span>
        </div>
    </div>
</footer>
<?= $this->insert('partials/site_widgets', ['pagePreview' => $pagePreview ?? false]) ?>
