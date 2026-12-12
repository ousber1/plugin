<?php
/**
 * Storefront header: utility bar, main bar (logo, search, account / tracking / basket), category bar with mega menus
 * built from the catalogue (Catalog\Navigation), announcement strip (Contenu boutique → Bandeau d'annonces).
 */
$router = app()->router();
$installed = \App\Core\App::instance()->isInstalled();
$menu = $installed ? \App\Services\Catalog\Navigation::menu() : ['wall' => ['tiles' => [], 'categories' => []], 'gift' => ['tiles' => [], 'categories' => []], 'laser' => ['tiles' => [], 'categories' => []], 'recipients' => [], 'occasions' => []];
$customer = auth_customer();
$phone = (string) setting('company_phone', '');
$q = (string) (\App\Core\Request::current()?->query('q') ?? '');
$cartCount = $installed && $router->has('cart.index') ? \App\Services\Sales\CartService::count() : 0;
$universes = array_filter([
    'wall' => ['shop.wall', 'universe.nav_wall', 'bi-image'],
    'gift' => ['shop.gifts', 'universe.nav_gift', 'bi-gift'],
    'laser' => ['shop.laser', 'universe.nav_laser', 'bi-lightning-charge'],
], fn ($u) => $router->has($u[0]));
$bars = [];
foreach ([1, 2] as $n) {
    $text = trim((string) setting(locale() === 'ar' ? "promo_bar_{$n}_text_ar" : "promo_bar_{$n}_text", '')) ?: trim((string) setting("promo_bar_{$n}_text", ''));
    if ($text !== '') {
        $link = (string) setting("promo_bar_{$n}_link", '');
        $bars[] = ['text' => $text, 'link' => preg_match('#^(/|https://)#', $link) ? $link : ''];
    }
}
// v3.6 "boutique" header: trust bar on top, universes grouped in a "Toutes les catégories" button, "Accueil" link
$boutique = $installed && in_array(\App\Services\Theme::current()['header'] ?? '', ['boutique', 'business'], true);
// v4.0 "business" header: same layout, business points on top, "Demander un devis" button, "Entreprises" in the menu
$biz = $boutique && (\App\Services\Theme::current()['header'] ?? '') === 'business';
$quoteUrl = $biz && $router->has('business.quote') && \App\Services\Sales\Business::enabled() ? route('business.quote') : '';
$tagLinks = function (array $tags, string $route, int $max = 12): string {
    $html = '';
    foreach (array_slice($tags, 0, $max) as $t) {
        $html .= '<li><a href="' . e(route($route, ['slug' => $t['slug']])) . '">' . e($t['name']) . '</a></li>'; // short names in the big menus
    }
    return $html;
};
?>
<?php if ($installed && \App\Services\Marketing\Widgets::on('countdown') && empty($pagePreview)): ?><?= $this->insert('partials/countdown_bar') ?><?php endif; ?>
<div class="topbar py-2">
    <div class="container d-flex justify-content-between align-items-center gap-3">
        <?php if ($boutique): ?>
            <ul class="topbar-trust">
                <?php if ($biz): ?>
                    <li><i class="bi bi-briefcase" aria-hidden="true"></i><?= e(__('common.tb_biz_gifts')) ?></li>
                    <li class="d-none d-md-flex"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><?= e(__('common.tb_biz_quote')) ?></li>
                    <li class="d-none d-lg-flex"><i class="bi bi-receipt" aria-hidden="true"></i><?= e(__('common.tb_biz_invoice')) ?></li>
                    <li class="d-none d-xl-flex"><i class="bi bi-truck" aria-hidden="true"></i><?= e(__('common.tb_delivery')) ?></li>
                <?php else: ?>
                <li><i class="bi bi-truck" aria-hidden="true"></i><?= e(__('common.tb_delivery')) ?></li>
                <li class="d-none d-md-flex"><i class="bi bi-cash-coin" aria-hidden="true"></i><?= e(__('common.tb_cod')) ?></li>
                <li class="d-none d-lg-flex"><i class="bi bi-stars" aria-hidden="true"></i><?= e(__('common.tb_custom')) ?></li>
                <li class="d-none d-xl-flex"><i class="bi bi-award" aria-hidden="true"></i><?= e(__('common.tb_quality')) ?></li>
                <?php endif; ?>
            </ul>
        <?php else: ?>
            <span class="d-none d-md-inline"><?= e(__('common.topbar_message')) ?></span>
        <?php endif; ?>
        <div class="d-flex align-items-center gap-3 ms-auto">
            <?php if ($installed && \App\Services\Marketing\Widgets::on('store_hours') && ($hours = \App\Services\Marketing\Widgets::storeHours()) !== null): ?>
                <span class="store-hours <?= $hours['open'] ? 'is-open' : 'is-closed' ?>"><span class="dot" aria-hidden="true"></span><strong><?= e(__($hours['open'] ? 'widgets.open_now' : 'widgets.closed_now')) ?></strong><span class="d-none d-sm-inline"> · <?= e($hours['text']) ?></span></span>
            <?php endif; ?>
            <?php if ($phone !== '' && (!$boutique || $biz)): ?>
                <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>"><i class="bi bi-telephone me-1"></i><span dir="ltr"><?= e($phone) ?></span></a>
            <?php endif; ?>
            <?php if ($installed && \App\Services\Marketing\Widgets::on('accessibility')): ?>
                <div class="dropdown a11y-menu">
                    <button type="button" class="a11y-btn" data-bs-toggle="dropdown" aria-expanded="false" title="<?= e(__('widgets.a11y')) ?>"><i class="bi bi-universal-access-circle"></i><span class="visually-hidden"><?= e(__('widgets.a11y')) ?></span></button>
                    <div class="dropdown-menu dropdown-menu-end a11y-panel" data-a11y-panel>
                        <strong class="d-block small mb-2"><?= e(__('widgets.a11y')) ?></strong>
                        <div class="a11y-size" role="group" aria-label="<?= e(__('widgets.a11y_size')) ?>">
                            <button type="button" data-a11y="smaller" aria-label="<?= e(__('widgets.a11y_smaller')) ?>">A−</button>
                            <span data-a11y-size>100 %</span>
                            <button type="button" data-a11y="bigger" aria-label="<?= e(__('widgets.a11y_bigger')) ?>">A+</button>
                        </div>
                        <?php foreach (['contrast' => 'bi-circle-half', 'links' => 'bi-link-45deg', 'still' => 'bi-pause-circle', 'readable' => 'bi-fonts'] as $k => $icon): ?>
                            <button type="button" class="a11y-opt" data-a11y="<?= $k ?>" aria-pressed="false"><i class="bi <?= $icon ?>"></i><?= e(__('widgets.a11y_' . $k)) ?></button>
                        <?php endforeach; ?>
                        <button type="button" class="a11y-reset" data-a11y="reset"><i class="bi bi-arrow-counterclockwise me-1"></i><?= e(__('widgets.a11y_reset')) ?></button>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($boutique): ?>
                <div class="dropdown tb-lang">
                    <button type="button" class="tb-drop" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= e(__('common.language')) ?>"><i class="bi bi-globe2" aria-hidden="true"></i><?= locale() === 'ar' ? 'ع' : 'FR' ?><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item<?= locale() === 'fr' ? ' active' : '' ?>" href="<?= e(route('locale.switch', ['locale' => 'fr'])) ?>">Français</a></li>
                        <li><a class="dropdown-item<?= locale() === 'ar' ? ' active' : '' ?>" href="<?= e(route('locale.switch', ['locale' => 'ar'])) ?>">العربية</a></li>
                    </ul>
                </div>
                <span class="tb-currency d-none d-sm-inline"><?= e(__('common.tb_currency')) ?></span>
            <?php else: ?>
            <span class="lang-switch">
                <a href="<?= e(route('locale.switch', ['locale' => 'fr'])) ?>" class="<?= locale() === 'fr' ? 'active' : '' ?>">FR</a>
                <a href="<?= e(route('locale.switch', ['locale' => 'ar'])) ?>" class="<?= locale() === 'ar' ? 'active' : '' ?>">ع</a>
            </span>
            <?php endif; ?>
        </div>
    </div>
</div>
<header class="site-header shop-header sticky-top">
    <div class="header-main">
        <div class="container header-main-inner">
            <button class="header-icon menu-toggle d-xl-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="<?= e(__('nav.menu')) ?>">
                <i class="bi bi-list"></i><span><?= e(__('nav.menu')) ?></span>
            </button>
            <a class="navbar-brand header-brand" href="<?= e(route('home')) ?>"><?= $this->insert('partials/brand') ?></a>
            <?php if ($router->has('shop.index')): ?>
                <form class="header-search" method="get" action="<?= e(route('shop.index')) ?>" role="search"<?php if ($router->has('search.suggest')): ?> data-suggest="<?= e(route('search.suggest')) ?>" data-l-products="<?= e(__('shop.suggest_products')) ?>" data-l-categories="<?= e(__('shop.suggest_categories')) ?>" data-l-all="<?= e(__('shop.suggest_all', ['q' => '%q%'])) ?>" data-l-none="<?= e(__('shop.suggest_none')) ?>" data-l-from="<?= e(__('shop.from')) ?>"<?php endif; ?>>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(__('gifts.search_placeholder')) ?>" aria-label="<?= e(__('shop.search')) ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="search-suggest">
                    <button type="submit" aria-label="<?= e(__('shop.search')) ?>"><i class="bi bi-search"></i></button>
                </form>
            <?php endif; ?>
            <div class="header-actions">
                <?php if ($router->has('shop.index')): ?>
                    <button type="button" class="header-action search-toggle" data-search-toggle aria-expanded="false" aria-label="<?= e(__('shop.search')) ?>"><i class="bi bi-search"></i><span><?= e(__('shop.search')) ?></span></button>
                <?php endif; ?>
                <?php if ($customer): ?>
                    <a class="header-action" href="<?= e(route('customer.account')) ?>"><i class="bi bi-person-circle"></i><span><?= e($customer['first_name']) ?></span></a>
                <?php elseif ($router->has('customer.login')): ?>
                    <a class="header-action" href="<?= e(route('customer.login')) ?>"><i class="bi bi-person-circle"></i><span><?= e(__('nav.account')) ?></span></a>
                <?php endif; ?>
                <?php if ($router->has('order.track') && !$boutique): ?>
                    <a class="header-action d-none d-md-flex" href="<?= e(route('order.track')) ?>"><i class="bi bi-truck"></i><span><?= e(__('gifts.track_short')) ?></span></a>
                <?php endif; ?>
                <?php if ($router->has('wishlist.index')): $wishCount = $installed ? \App\Services\Sales\Wishlist::count() : 0; ?>
                    <a class="header-action" href="<?= e(route('wishlist.index')) ?>"><i class="bi bi-heart"></i><span><?= e(__('wish.short')) ?></span><span class="cart-badge<?= $wishCount > 0 ? '' : ' d-none' ?>" data-wish-count><?= $wishCount ?></span></a>
                <?php endif; ?>
                <?php if ($quoteUrl !== ''): ?>
                    <a class="btn header-quote d-none d-lg-inline-flex" href="<?= e($quoteUrl) ?>"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><?= e(__('common.ask_quote')) ?></a>
                <?php endif; ?>
                <?php if ($router->has('cart.index')): ?>
                    <a class="header-action" href="<?= e(route('cart.index')) ?>"><i class="bi bi-basket"></i><span><?= e(__('nav.cart')) ?></span><span class="cart-badge<?= $cartCount > 0 ? '' : ' d-none' ?>" data-cart-count><?= $cartCount ?></span></a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <nav class="cat-bar" aria-label="<?= e(__('nav.main')) ?>">
        <div class="collapse d-xl-block" id="mainNav">
            <ul class="cat-menu container" data-mega-menu>
                <?php if ($boutique): $allCats = []; foreach ($universes as $family => [$route, $label, $icon]) { if ($menu[$family]['categories'] !== []) { $allCats[$family] = [$route, $label, $icon]; } } ?>
                    <?php if ($allCats !== []): ?>
                        <li class="has-mega has-drop all-cats" data-menu-drop="all">
                            <a class="cat-link all-cats-btn" href="<?= e(route('shop.index')) ?>"><i class="bi bi-list" aria-hidden="true"></i><?= e(__('nav.all_categories')) ?><i class="bi bi-chevron-down drop-caret d-none d-xl-inline" aria-hidden="true"></i></a>
                            <button class="mega-toggle d-xl-none" type="button" aria-expanded="false" aria-label="<?= e(__('nav.all_categories')) ?>"><i class="bi bi-chevron-down"></i></button>
                            <div class="mega mega-drop">
                                <div class="drop-card all-cats-card" style="--n:<?= count($allCats) ?>">
                                    <?php foreach ($allCats as $family => [$route, $label, $icon]): ?>
                                        <div class="all-cats-group">
                                            <a class="all-cats-head" href="<?= e(route($route)) ?>"><i class="bi <?= $icon ?>" aria-hidden="true"></i><?= e(__($label)) ?></a>
                                            <ul class="drop-list">
                                                <?php foreach (array_slice($menu[$family]['categories'], 0, 10) as $c): ?><li><a href="<?= e($c['url']) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?>
                                            </ul>
                                        </div>
                                    <?php endforeach; ?>
                                    <a class="drop-all" href="<?= e(route('shop.index')) ?>"><span><?= e(__('gifts.see_all')) ?></span><i class="bi bi-chevron-<?= is_rtl() ? 'left' : 'right' ?>"></i></a>
                                </div>
                            </div>
                        </li>
                    <?php endif; ?>
                    <?php $isHome = (\App\Core\Request::current()?->path() ?? '') === '/'; ?>
                    <li><a class="cat-link<?= $isHome ? ' is-current' : '' ?>" href="<?= e(route('home')) ?>"<?= $isHome ? ' aria-current="page"' : '' ?>><i class="bi bi-house d-xl-none me-2"></i><?= e(__('nav.home')) ?></a></li>
                    <?php foreach ($allCats as $family => [$route, $label, $icon]): $cats = $menu[$family]['categories']; ?>
                        <li class="has-mega has-drop" data-menu-drop="<?= e($family) ?>">
                            <a class="cat-link" href="<?= e(route($route)) ?>"><i class="bi <?= $icon ?> d-xl-none me-2"></i><?= e(__($label)) ?><i class="bi bi-chevron-down drop-caret d-none d-xl-inline" aria-hidden="true"></i></a>
                            <button class="mega-toggle d-xl-none" type="button" aria-expanded="false" aria-label="<?= e(__($label)) ?>"><i class="bi bi-chevron-down"></i></button>
                            <div class="mega mega-drop">
                                <div class="drop-card">
                                    <ul class="drop-list<?= count($cats) > 7 ? ' is-2col' : '' ?>">
                                        <?php foreach (array_slice($cats, 0, 16) as $c): ?><li><a href="<?= e($c['url']) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?>
                                    </ul>
                                    <a class="drop-all" href="<?= e(route($route)) ?>"><span><?= e(__('gifts.see_all')) ?></span><i class="bi bi-chevron-<?= is_rtl() ? 'left' : 'right' ?>"></i></a>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php foreach ($boutique ? [] : $universes as $family => [$route, $label, $icon]): $m = $menu[$family]; ?>
                    <li class="has-mega">
                        <a class="cat-link" href="<?= e(route($route)) ?>"><i class="bi <?= $icon ?> d-xl-none me-2"></i><?= e(__($label)) ?></a>
                        <button class="mega-toggle d-xl-none" type="button" aria-expanded="false" aria-label="<?= e(__($label)) ?>"><i class="bi bi-chevron-down"></i></button>
                        <div class="mega">
                            <div class="container mega-inner">
                                <?php if ($m['tiles'] !== []): ?>
                                    <div class="mega-looking d-none d-xl-block">
                                        <div class="mega-head"><?= e(__('gifts.looking_for')) ?></div>
                                        <div class="mega-tiles">
                                            <?php foreach ($m['tiles'] as $t): ?>
                                                <a class="mega-tile" href="<?= e($t['url']) ?>"><span class="mt-img"><img src="<?= e(upload_url($t['image'])) ?>" alt="" loading="lazy"></span><span class="mt-label"><?= e($t['name']) ?></span></a>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <div class="mega-col">
                                    <div class="mega-head"><?= e(__('gifts.by_category')) ?></div>
                                    <ul>
                                        <?php foreach (array_slice($m['categories'], 0, 14) as $c): ?><li><a href="<?= e($c['url']) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?>
                                        <li><a class="mega-all" href="<?= e(route($route)) ?>"><?= e(__('gifts.see_all')) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>"></i></a></li>
                                    </ul>
                                </div>
                                <?php if ($family !== 'wall' && $menu['recipients'] !== [] && $router->has('shop.recipient')): ?>
                                    <div class="mega-col"><div class="mega-head"><?= e(__('gifts.by_recipient')) ?></div><ul><?= $tagLinks($menu['recipients'], 'shop.recipient') ?></ul></div>
                                <?php endif; ?>
                                <?php if ($menu['occasions'] !== [] && $router->has('shop.occasion')): ?>
                                    <div class="mega-col"><div class="mega-head"><?= e(__('gifts.by_occasion')) ?></div><ul><?= $tagLinks($menu['occasions'], 'shop.occasion') ?></ul></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
                <?php
                // v3.5 "Cadeau pour qui ?" and "Occasions": compact drop-down list in two columns + "Voir toute la sélection"
                foreach ([['recipient', 'recipients', 'shop.recipient', 'shop.recipients', 'gifts.nav_recipient', 'bi-people'], ['occasion', 'occasions', 'shop.occasion', 'shop.occasions', 'gifts.nav_occasion', 'bi-calendar-heart']] as [$tType, $tKey, $tRoute, $tAll, $tLabel, $tIcon]):
                    if ($menu[$tKey] === [] || !$router->has($tRoute) || ($boutique && $tType === 'recipient')) {
                        continue;
                    }
                    $allUrl = $router->has($tAll) ? route($tAll) : route($tRoute, ['slug' => $menu[$tKey][0]['slug']]);
                ?>
                    <li class="has-mega has-drop" data-menu-drop="<?= e($tType) ?>">
                        <a class="cat-link" href="<?= e($allUrl) ?>"><i class="bi <?= $tIcon ?> d-xl-none me-2"></i><?= e(__($tLabel)) ?><i class="bi bi-chevron-down drop-caret d-none d-xl-inline" aria-hidden="true"></i></a>
                        <button class="mega-toggle d-xl-none" type="button" aria-expanded="false" aria-label="<?= e(__($tLabel)) ?>"><i class="bi bi-chevron-down"></i></button>
                        <div class="mega mega-drop">
                            <div class="drop-card">
                                <ul class="drop-list<?= count($menu[$tKey]) > 7 ? ' is-2col' : '' ?>">
                                    <?php foreach (array_slice($menu[$tKey], 0, 20) as $t): ?>
                                        <li><a href="<?= e(route($tRoute, ['slug' => $t['slug']])) ?>"><?= e(\App\Services\Catalog\Tags::label($tType, $t)) ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                                <a class="drop-all" href="<?= e($allUrl) ?>"><span><?= e(__('gifts.see_selection')) ?></span><i class="bi bi-chevron-<?= is_rtl() ? 'left' : 'right' ?>"></i></a>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($boutique ? array_merge([['shop.index', 'nav.shop', 'bi-shop']], $biz && \App\Services\Sales\Business::enabled() ? [['business.index', 'nav.business', 'bi-briefcase']] : [], [['shop.offers', 'shop.offers', 'bi-percent'], ['|', '', ''], ['page.about', 'nav.about', 'bi-info-circle']]) : [['builder.index', 'nav.custom', 'bi-camera'], ['shop.offers', 'shop.offers', 'bi-percent'], ['page.contact', 'nav.contact', 'bi-chat-dots']] as [$r, $label, $icon]): if ($r === '|') { echo '<li class="cat-sep d-none d-xl-block" aria-hidden="true"></li>'; continue; } if (!$router->has($r)) continue; ?>
                    <li><a class="cat-link<?= $r === 'shop.offers' ? ' is-accent' : '' ?>" href="<?= e(route($r)) ?>"><i class="bi <?= $r === 'shop.offers' && $boutique ? 'bi-gift' : $icon ?> <?= $r === 'shop.offers' && $boutique ? 'me-1' : 'd-xl-none me-2' ?>"></i><?= e(__($label)) ?></a></li>
                <?php endforeach; ?>
                <?php if ($router->has('order.track')): ?><li class="d-md-none"><a class="cat-link" href="<?= e(route('order.track')) ?>"><i class="bi bi-truck me-2"></i><?= e(__('nav.track')) ?></a></li><?php endif; ?>
                <?php if ($router->has('wishlist.index')): ?><li class="d-md-none"><a class="cat-link" href="<?= e(route('wishlist.index')) ?>"><i class="bi bi-heart me-2"></i><?= e(__('wish.title')) ?></a></li><?php endif; ?>
            </ul>
        </div>
    </nav>
    <?php if ($bars !== []): ?>
        <div class="promo-strip<?= count($bars) === 1 ? ' is-single' : '' ?>">
            <?php foreach ($bars as $i => $b): ?>
                <?php if ($b['link'] !== ''): ?><a class="ps-item ps-<?= $i + 1 ?>" href="<?= e($b['link']) ?>"><?= e($b['text']) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>-short"></i></a>
                <?php else: ?><span class="ps-item ps-<?= $i + 1 ?>"><?= e($b['text']) ?></span><?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</header>
