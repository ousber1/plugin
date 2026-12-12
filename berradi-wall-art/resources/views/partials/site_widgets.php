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
$sales = !$preview && Widgets::on('recent_sales') && \App\Services\Marketing\SocialProof::allowedOn($path) ? \App\Services\Marketing\SocialProof::notices() : [];
$coupon = !$preview && !str_starts_with(ltrim($path, '/'), 'checkout') && Widgets::on('coupon_tab') ? Widgets::coupon() : null;
$tel = !$preview && Widgets::on('call_button') ? Widgets::phone() : '';
// v2.7 live chat (not in the page-builder preview, not on the checkout)
$chat = !$preview && \App\Services\Chat\LiveChat::enabled() && !str_starts_with(ltrim($path, '/'), 'checkout');
$chatConv = $chat ? \App\Services\Chat\LiveChat::current() : null;
$withChat = $chat ? ' has-chat' : '';
?>
<?php if (Widgets::on('whatsapp') && $wa !== ''): $label = Widgets::whatsappLabel(); ?>
    <a class="whatsapp-fab side-<?= e(Widgets::whatsappSide()) ?><?= $label !== '' ? ' has-label' : '' ?><?= $withChat ?>" href="<?= e($wa) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i><?php if ($label !== ''): ?><span><?= e($label) ?></span><?php endif; ?></a>
<?php endif; ?>
<?php if (Widgets::on('social_float') && $socials !== []): ?>
    <nav class="social-float side-<?= e(Widgets::whatsappSide() === 'end' ? 'start' : 'end') ?>" aria-label="<?= e(__('widgets.follow_us')) ?>">
        <?php foreach ($socials as $n => $u): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="<?= e(ucfirst($n)) ?>"><i class="bi bi-<?= e($n) ?>"></i></a><?php endforeach; ?>
    </nav>
<?php endif; ?>
<?php
// v3.0: mobile bottom bar, floating basket, seasonal decoration
$r = app()->router();
$isCheckout = (bool) preg_match('#^/(checkout|cart)#', $path);
?>
<?php if (!$preview && Widgets::on('mobile_bar') && !$isCheckout): $mbCart = $r->has('cart.index') ? \App\Services\Sales\CartService::count() : 0; ?>
    <nav class="mobile-bar" aria-label="<?= e(__('widgets.mobile_bar')) ?>">
        <a href="<?= e(route('home')) ?>" class="<?= $path === '/' ? 'is-active' : '' ?>"><i class="bi bi-house"></i><span><?= e(__('nav.home')) ?></span></a>
        <?php if ($r->has('shop.index')): ?><a href="<?= e(route('shop.index')) ?>" class="<?= str_starts_with($path, '/shop') ? 'is-active' : '' ?>"><i class="bi bi-grid"></i><span><?= e(__('nav.shop')) ?></span></a><?php endif; ?>
        <?php if ($r->has('wishlist.index')): ?><a href="<?= e(route('wishlist.index')) ?>"><i class="bi bi-heart"></i><span><?= e(__('wish.short')) ?></span></a><?php endif; ?>
        <?php if ($r->has('cart.index')): ?><a href="<?= e(route('cart.index')) ?>"><i class="bi bi-basket"></i><span><?= e(__('nav.cart')) ?></span><b class="mb-count<?= $mbCart > 0 ? '' : ' d-none' ?>" data-cart-count-mirror><?= $mbCart ?></b></a><?php endif; ?>
        <?php if ($wa !== ''): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i><span>WhatsApp</span></a>
        <?php elseif ($r->has('customer.login')): ?><a href="<?= e(auth_customer() ? route('customer.account') : route('customer.login')) ?>"><i class="bi bi-person"></i><span><?= e(__('nav.account')) ?></span></a><?php endif; ?>
    </nav>
<?php endif; ?>
<?php if (!$preview && Widgets::on('floating_cart') && !$isCheckout && $r->has('cart.index')): $fcCart = \App\Services\Sales\CartService::count(); ?>
    <a class="floating-cart side-<?= e(Widgets::whatsappSide()) ?>" href="<?= e(route('cart.index')) ?>" data-floating-cart hidden aria-label="<?= e(__('nav.cart')) ?>"><i class="bi bi-basket2-fill"></i><b class="<?= $fcCart > 0 ? '' : 'd-none' ?>" data-cart-count-mirror><?= $fcCart ?></b></a>
<?php endif; ?>
<?php if (!$preview && Widgets::on('seasonal')): $fx = Widgets::seasonal(); $glyph = ['snow' => '❄', 'hearts' => '♥', 'stars' => '★', 'confetti' => '■', 'moons' => '☾'][$fx]; ?>
    <div class="seasonal-fx fx-<?= e($fx) ?>" aria-hidden="true"><?php for ($i = 1; $i <= 16; $i++): ?><span class="fx-<?= $i ?>"><?= $glyph ?></span><?php endfor; ?></div>
<?php endif; ?>
<?php
// v3.1: page progress, WhatsApp greeting, help button, language suggestion
?>
<?php if (!$preview && Widgets::on('page_progress')): ?>
    <div class="page-progress" aria-hidden="true"><span data-page-progress></span></div>
<?php endif; ?>
<?php if (!$preview && Widgets::on('whatsapp_greeting') && Widgets::on('whatsapp') && $wa !== '' && !$isCheckout): ?>
    <div class="wa-greeting side-<?= e(Widgets::whatsappSide()) ?><?= $withChat ?>" data-wa-greeting hidden role="status">
        <button type="button" class="wa-greeting-close" data-wa-greeting-close aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x"></i></button>
        <a href="<?= e($wa) ?>" target="_blank" rel="noopener"><span class="wa-greeting-avatar"><i class="bi bi-whatsapp"></i></span><span><strong><?= e(brand()) ?></strong><?= e(Widgets::whatsappGreeting()) ?></span></a>
    </div>
<?php endif; ?>
<?php if (!$preview && Widgets::on('help_button') && ($help = Widgets::helpLinks()) !== []): ?>
    <div class="help-fab side-<?= e(Widgets::whatsappSide() === 'end' ? 'start' : 'end') ?><?= Widgets::on('back_to_top') ? ' above-top' : '' ?>" data-help>
        <button type="button" class="help-fab-btn" data-help-toggle aria-expanded="false" aria-controls="help-panel" aria-label="<?= e(__('widgets.help_title')) ?>"><i class="bi bi-question-lg"></i></button>
        <div class="help-panel" id="help-panel" hidden>
            <p class="help-panel-title"><?= e(__('widgets.help_title')) ?></p>
            <?php foreach ($help as [$icon, $label, $url]): ?>
                <a href="<?= e($url) ?>"<?= str_starts_with($url, 'http') ? ' target="_blank" rel="noopener"' : '' ?>><i class="bi <?= e($icon) ?>"></i><span><?= e($label) ?></span></a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
<?php if (!$preview && Widgets::on('language_suggest') && (\App\Core\Request::current()?->cookie('bwa_locale') ?? '') === ''): /* only until the visitor picks a language */ $other = locale() === 'ar' ? 'fr' : 'ar'; ?>
    <div class="lang-suggest" data-lang-suggest="<?= e($other) ?>" lang="<?= e($other) ?>" dir="<?= $other === 'ar' ? 'rtl' : 'ltr' ?>" hidden role="dialog" aria-label="<?= e(__('widgets.lang_suggest_' . $other)) ?>">
        <span><i class="bi bi-translate"></i> <?= e(__('widgets.lang_suggest_' . $other)) ?></span>
        <a class="btn btn-sm btn-primary" href="<?= e(route('locale.switch', ['locale' => $other])) ?>"><?= e(__('widgets.lang_switch_' . $other)) ?></a>
        <button type="button" class="lang-suggest-close" data-lang-suggest-close aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
<?php endif; ?>
<?php if (Widgets::on('back_to_top')): ?>
    <button type="button" class="back-to-top side-<?= e(Widgets::whatsappSide() === 'end' ? 'start' : 'end') ?>" data-back-to-top aria-label="<?= e(__('widgets.back_to_top')) ?>" hidden><i class="bi bi-arrow-up"></i></button>
<?php endif; ?>
<?php if ($tel !== ''): ?>
    <a class="call-fab side-<?= e(Widgets::whatsappSide()) ?><?= Widgets::on('whatsapp') && $wa !== '' ? ' above-wa' : '' ?><?= $withChat ?>" href="tel:<?= e($tel) ?>" aria-label="<?= e(__('widgets.call_us')) ?>"><i class="bi bi-telephone-fill"></i></a>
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
    <?php $SP = \App\Services\Marketing\SocialProof::class; ?>
    <div class="sale-toast side-<?= e($SP::side()) ?><?= $SP::flag('sp_mobile') ? '' : ' no-mobile' ?>" data-sales='<?= e((string) json_encode($sales, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>' data-sales-config='<?= e((string) json_encode($SP::clientConfig())) ?>' data-tpl-city="<?= e($SP::template(true)) ?>" data-tpl="<?= e($SP::template(false)) ?>" role="status" aria-live="polite" hidden>
        <a class="st-link" href="#" data-st-link><img src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="" data-st-img width="56" height="56"><span class="st-body"><span class="st-line" data-st-line></span><strong data-st-title></strong><small data-st-meta><i class="bi bi-patch-check-fill me-1"></i><span data-st-ago></span></small></span></a>
        <button type="button" class="st-close" data-st-close aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x"></i></button>
    </div>
<?php endif; ?>
<?php if (!$preview && Widgets::on('newsletter_bar') && app()->router()->has('newsletter.subscribe') && !preg_match('#^/(cart|checkout|account|customer)#', $path)): ?>
    <div class="nl-bar" data-nl-bar hidden>
        <div class="container nl-bar-inner">
            <p class="nl-bar-text"><i class="bi bi-envelope-heart me-2"></i><strong><?= e(trim((string) setting(locale() === 'ar' ? 'widget_newsletter_text_ar' : 'widget_newsletter_text', '')) ?: __('widgets.nl_default')) ?></strong></p>
            <form method="post" action="<?= e(route('newsletter.subscribe')) ?>" class="nl-bar-form newsletter-form" data-newsletter novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="source" value="newsletter_bar">
                <div class="input-group input-group-sm">
                    <input type="email" name="email" class="form-control" placeholder="<?= e(__('newsletter.placeholder')) ?>" required autocomplete="email" aria-label="<?= e(__('auth.email')) ?>">
                    <button class="btn btn-gold" type="submit"><?= e(__('newsletter.subscribe')) ?></button>
                </div>
                <label class="form-check small mt-1 mb-0"><input class="form-check-input" type="checkbox" name="consent" value="1" required> <span class="form-check-label"><?= e(__('newsletter.consent')) ?></span></label>
                <div class="newsletter-feedback small" data-feedback role="status"></div>
            </form>
            <button type="button" class="nl-bar-close" data-nl-close aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x-lg"></i></button>
        </div>
    </div>
<?php endif; ?>
<?php if (!$preview && Widgets::on('cart_reminder')): ?>
    <span hidden data-cart-reminder="<?= e(__('widgets.cart_reminder')) ?>"></span>
<?php endif; ?>
<?php if ($chat): $LC = \App\Services\Chat\LiveChat::class; $cust = auth_customer(); $ask = $LC::contactMode(); ?>
    <div class="chat-widget side-<?= e(Widgets::whatsappSide()) ?>" data-chat data-state-url="<?= e(route('chat.state')) ?>" data-send-url="<?= e(route('chat.send')) ?>"
         data-started="<?= $chatConv !== null ? '1' : '0' ?>" data-online="<?= $LC::staffOnline() ? '1' : '0' ?>" data-t-online="<?= e(__('chat.online')) ?>" data-t-offline="<?= e(__('chat.offline')) ?>" data-t-error="<?= e(__('chat.err_network')) ?>">
        <button type="button" class="chat-fab" data-chat-toggle aria-expanded="false" aria-controls="chat-panel">
            <i class="bi bi-chat-dots-fill" aria-hidden="true"></i><span class="visually-hidden"><?= e(__('chat.open')) ?></span>
            <span class="chat-badge" data-chat-badge<?= $chatConv !== null && (int) $chatConv['unread_visitor'] > 0 ? '' : ' hidden' ?>><?= $chatConv !== null ? (int) $chatConv['unread_visitor'] : 0 ?></span>
        </button>
        <section class="chat-panel" id="chat-panel" role="dialog" aria-label="<?= e($LC::text('title')) ?>" hidden>
            <header class="chat-head">
                <span class="chat-avatar" aria-hidden="true"><i class="bi bi-chat-heart"></i></span>
                <div class="chat-head-text"><strong><?= e($LC::text('title')) ?></strong><span class="chat-status<?= $LC::staffOnline() ? ' is-online' : '' ?>" data-chat-status><span class="dot"></span><span data-chat-status-text><?= e(__($LC::staffOnline() ? 'chat.online' : 'chat.offline')) ?></span></span></div>
                <button type="button" class="chat-close" data-chat-toggle aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x-lg"></i></button>
            </header>
            <div class="chat-body" data-chat-body aria-live="polite">
                <div class="chat-msg them is-welcome"><span class="chat-text"><?= e($LC::text('welcome')) ?></span></div>
            </div>
            <p class="chat-offline" data-chat-offline<?= $LC::staffOnline() ? ' hidden' : '' ?>><i class="bi bi-clock me-1"></i><?= e($LC::text('offline')) ?></p>
            <form class="chat-form" data-chat-form novalidate>
                <?php if ($ask !== 'none' && $cust === null): ?>
                    <div class="chat-intro" data-chat-intro<?= $chatConv !== null ? ' hidden' : '' ?>>
                        <input class="form-control form-control-sm" name="name" maxlength="80" autocomplete="name" placeholder="<?= e(__('chat.name')) ?><?= $ask === 'required' ? ' *' : '' ?>" aria-label="<?= e(__('chat.name')) ?>"<?= $ask === 'required' ? ' data-required' : '' ?>>
                        <input class="form-control form-control-sm" name="contact" maxlength="120" autocomplete="email" placeholder="<?= e(__('chat.contact')) ?><?= $ask === 'required' ? ' *' : '' ?>" aria-label="<?= e(__('chat.contact')) ?>"<?= $ask === 'required' ? ' data-required' : '' ?>>
                    </div>
                <?php endif; ?>
                <input type="text" name="website" class="chat-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                <div class="chat-compose">
                    <textarea name="message" rows="1" maxlength="<?= $LC::MAX_LENGTH ?>" placeholder="<?= e(__('chat.placeholder')) ?>" aria-label="<?= e(__('chat.placeholder')) ?>" required></textarea>
                    <button type="submit" class="chat-send" aria-label="<?= e(__('chat.send')) ?>"><i class="bi bi-send-fill"></i></button>
                </div>
                <p class="chat-error" data-chat-error role="alert" hidden></p>
                <p class="chat-privacy"><?= e(__('chat.privacy')) ?><?php if ($wa !== ''): ?> · <a href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> <?= e(__('chat.whatsapp')) ?></a><?php endif; ?></p>
            </form>
        </section>
    </div>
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
