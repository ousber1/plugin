<?php

/*
 * Storefront & customer account routes.
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\Customer\AccountController;
use App\Controllers\Customer\AddressController;
use App\Controllers\Customer\OrderController as CustomerOrderController;
use App\Controllers\Customer\AuthController as CustomerAuth;
use App\Controllers\Customer\DesignController;
use App\Controllers\Storefront\BuilderController;
use App\Controllers\Storefront\CartController;
use App\Controllers\Storefront\CheckoutController;
use App\Controllers\Storefront\PaymentWebhookController;
use App\Controllers\Storefront\TrackingController;
use App\Controllers\Storefront\HomeController;
use App\Controllers\Storefront\CollectionController;
use App\Controllers\Storefront\LocaleController;
use App\Controllers\Storefront\NewsletterController;
use App\Controllers\Storefront\PageController;
use App\Controllers\Storefront\ProductController;
use App\Controllers\Storefront\ShopController;

$router->get('/', [HomeController::class, 'index'])->name('home');
$router->get('/sitemap.xml', [\App\Controllers\Storefront\SeoController::class, 'sitemap'])->name('seo.sitemap');
$router->get('/feed/products.xml', [\App\Controllers\Storefront\SeoController::class, 'productFeed'])->middleware('throttle:30,1')->name('seo.product_feed');
$router->get('/robots.txt', [\App\Controllers\Storefront\SeoController::class, 'robots'])->name('seo.robots');
$router->get('/lang/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

// catalogue
$router->get('/shop', [ShopController::class, 'index'])->name('shop.index');
$router->get('/search/suggest', [ShopController::class, 'suggest'])->middleware('throttle:90,1,session')->name('search.suggest');
$router->get('/shop/category/{slug}', [ShopController::class, 'category'])->name('shop.category');
$router->get('/best-sellers', [ShopController::class, 'bestSellers'])->name('shop.best_sellers');
$router->get('/new-arrivals', [ShopController::class, 'newArrivals'])->name('shop.new');
$router->get('/offers', [ShopController::class, 'offers'])->name('shop.offers');
// universes of the print shop
$router->get('/wall-art', [ShopController::class, 'wallArt'])->name('shop.wall');
$router->get('/personalized-gifts', [ShopController::class, 'gifts'])->name('shop.gifts');
$router->get('/laser-engraving', [ShopController::class, 'laser'])->name('shop.laser');
$router->get('/gifts-for', [ShopController::class, 'recipients'])->name('shop.recipients');
$router->get('/occasions', [ShopController::class, 'occasions'])->name('shop.occasions');
$router->get('/gifts-for/{slug}', [ShopController::class, 'recipient'])->name('shop.recipient');
$router->get('/occasion/{slug}', [ShopController::class, 'occasion'])->name('shop.occasion');
$router->get('/collections', [CollectionController::class, 'index'])->name('collections.index');
$router->get('/collections/{slug}', [CollectionController::class, 'show'])->name('collections.show');
$router->get('/product/{slug}', [ProductController::class, 'show'])->name('product.show');

// favourites & comparison (v1.9)
$router->get('/wishlist', [\App\Controllers\Storefront\WishlistController::class, 'index'])->name('wishlist.index');
$router->post('/stock-alert', [\App\Controllers\Storefront\StockAlertController::class, 'subscribe'])->middleware('throttle:10,10')->name('stock.alert');
$router->post('/wishlist/toggle', [\App\Controllers\Storefront\WishlistController::class, 'toggle'])->middleware('throttle:120,1,session')->name('wishlist.toggle');
// v2.7 live chat (bubble on every page)
$router->post('/chat/state', [\App\Controllers\Storefront\ChatController::class, 'state'])->middleware('throttle:120,1,session')->name('chat.state');
$router->post('/chat/send', [\App\Controllers\Storefront\ChatController::class, 'send'])->middleware('throttle:12,1,session')->name('chat.send');
$router->get('/review-photo/{id}/{variant}', [ProductController::class, 'reviewPhoto'])->name('review.photo');
$router->get('/compare', [\App\Controllers\Storefront\WishlistController::class, 'compare'])->name('compare.index');

// custom wall art builder (photos are private: served only after an ownership check)
$router->get('/custom-wall-art', [BuilderController::class, 'index'])->name('builder.index');
$router->post('/builder/upload', [BuilderController::class, 'upload'])->middleware('throttle:40,10')->name('builder.upload');
$router->get('/builder/image/{uuid}/{variant}', [BuilderController::class, 'image'])->name('builder.image');
$router->post('/builder/image/{uuid}/delete', [BuilderController::class, 'deleteImage'])->name('builder.image.delete');
$router->post('/builder/price', [BuilderController::class, 'price'])->middleware('throttle:240,1,session')->name('builder.price');
$router->post('/builder/design', [BuilderController::class, 'saveDesign'])->middleware('throttle:30,10')->name('builder.design.save');
$router->get('/builder/design/{uuid}', [BuilderController::class, 'showDesign'])->name('builder.design.show');
$router->get('/builder/design/{uuid}/preview', [BuilderController::class, 'designPreview'])->name('builder.design.preview');
$router->post('/builder/design/{uuid}/delete', [BuilderController::class, 'deleteDesign'])->name('builder.design.delete');

// cart & checkout
$router->get('/cart', [CartController::class, 'index'])->name('cart.index');
$router->post('/cart/add', [CartController::class, 'add'])->middleware('throttle:60,1')->name('cart.add');
$router->post('/cart/item/{id}', [CartController::class, 'update'])->name('cart.update');
$router->post('/cart/add-many', [CartController::class, 'addMany'])->middleware('throttle:30,1')->name('cart.add_many');
$router->post('/cart/item/{id}/remove', [CartController::class, 'remove'])->name('cart.remove');
$router->post('/cart/coupon', [CartController::class, 'coupon'])->middleware('throttle:15,10')->name('cart.coupon');
$router->get('/cart/recover/{id}/{token}', [\App\Controllers\Storefront\LoyaltyController::class, 'recoverCart'])->middleware('throttle:30,10')->name('cart.recover');
$router->get('/gift-card', [\App\Controllers\Storefront\LoyaltyController::class, 'giftCard'])->name('gift_card');
$router->post('/gift-card', [\App\Controllers\Storefront\LoyaltyController::class, 'giftCardCheck'])->middleware('throttle:20,10')->name('gift_card.check');
$router->post('/cart/gift-wrap', [CartController::class, 'giftWrap'])->middleware('throttle:60,1,session')->name('cart.gift_wrap');
$router->post('/cart/points', [CartController::class, 'points'])->name('cart.points');
$router->get('/r/{code}', [CartController::class, 'referral'])->name('referral.link');
$router->post('/cart/shipping', [CartController::class, 'shipping'])->middleware('throttle:120,1,session')->name('cart.shipping');
$router->get('/checkout', [CheckoutController::class, 'show'])->name('checkout.index');
$router->post('/checkout/totals', [CheckoutController::class, 'totals'])->middleware('throttle:120,1,session')->name('checkout.totals');
$router->post('/checkout', [CheckoutController::class, 'place'])->middleware('throttle:10,10')->name('checkout.place');
$router->get('/order/confirmation/{number}', [CheckoutController::class, 'confirmation'])->name('checkout.confirmation');
$router->get('/track', [TrackingController::class, 'form'])->name('order.track');
$router->post('/track', [TrackingController::class, 'lookup'])->middleware('throttle:20,10')->name('order.track.lookup');
$router->get('/quote/{token}', [\App\Controllers\Storefront\DocumentController::class, 'quote'])->middleware('throttle:60,10')->name('quote.show');
$router->get('/quote/{token}/pdf', [\App\Controllers\Storefront\DocumentController::class, 'quotePdf'])->middleware('throttle:30,10')->name('quote.pdf');
$router->post('/quote/{token}', [\App\Controllers\Storefront\DocumentController::class, 'quoteRespond'])->middleware('throttle:10,10')->name('quote.respond');
$router->get('/invoice/{id}/{token}', [\App\Controllers\Storefront\DocumentController::class, 'invoiceLink'])->middleware('throttle:30,10')->name('invoice.link');
$router->get('/artwork/{token}', [\App\Controllers\Storefront\ArtworkProofController::class, 'show'])->middleware('throttle:60,10')->name('artwork.proof');
$router->get('/artwork/{token}/preview', [\App\Controllers\Storefront\ArtworkProofController::class, 'preview'])->name('artwork.proof.preview');
$router->post('/artwork/{token}', [\App\Controllers\Storefront\ArtworkProofController::class, 'respond'])->middleware('throttle:10,10')->name('artwork.proof.respond');
$router->get('/track/{number}/{token}', [TrackingController::class, 'token'])->name('order.track.token');
// online payment providers (inactive until a gateway is implemented & configured; CSRF-exempt, signature-verified)
$router->post('/webhooks/payments/{provider}', [PaymentWebhookController::class, 'handle'])->middleware('throttle:60,1')->name('payments.webhook');
// card payment: signed form to the bank, and the bank's return (informative only, never marks an order paid)
$router->get('/checkout/pay/{number}/{token}', [\App\Controllers\Storefront\PaymentController::class, 'pay'])->middleware('throttle:20,10')->name('payment.pay');
$router->match(['GET', 'POST'], '/payment-return/{provider}/{result}/{number}/{token}', [\App\Controllers\Storefront\PaymentController::class, 'returned'])->name('payment.return');

// pages
$router->get('/about', [PageController::class, 'about'])->name('page.about');
$router->get('/contact', [PageController::class, 'contact'])->name('page.contact');
$router->post('/contact', [PageController::class, 'sendContact'])->middleware('throttle:5,10')->name('page.contact.send');
$router->get('/faq', [PageController::class, 'faq'])->name('page.faq');
$router->get('/terms', [PageController::class, 'terms'])->name('page.terms');
// v2.3 business customers & support
$router->get('/business', [\App\Controllers\Storefront\BusinessController::class, 'index'])->name('business.index');
$router->get('/business/quote', [\App\Controllers\Storefront\BusinessController::class, 'quoteForm'])->name('business.quote');
$router->post('/business/quote', [\App\Controllers\Storefront\BusinessController::class, 'quoteSend'])->middleware('throttle:5,10')->name('business.quote.send');
$router->get('/business/order', [\App\Controllers\Storefront\BusinessController::class, 'bulkForm'])->name('business.order');
$router->post('/business/order', [\App\Controllers\Storefront\BusinessController::class, 'bulkAdd'])->middleware('throttle:20,1')->name('business.order.add');
$router->get('/gallery-wall', [\App\Controllers\Storefront\GalleryWallController::class, 'index'])->name('gallery_wall');
$router->post('/gallery-wall', [\App\Controllers\Storefront\GalleryWallController::class, 'add'])->middleware('throttle:20,10')->name('gallery_wall.add');
$router->get('/blog', [\App\Controllers\Storefront\BlogController::class, 'index'])->name('blog.index');
$router->get('/blog/{slug}', [\App\Controllers\Storefront\BlogController::class, 'show'])->name('blog.show');
$router->get('/inspiration', [\App\Controllers\Storefront\BlogController::class, 'inspiration'])->name('inspiration');
$router->get('/p/{slug}', [PageController::class, 'landing'])->name('page.landing');
$router->post('/popup/{id}/{event}', [\App\Controllers\Storefront\PopupController::class, 'event'])->middleware('throttle:60,1')->name('popup.event');

// newsletter
$router->post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:10,10')->name('newsletter.subscribe');
$router->get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe');

$router->group(['prefix' => '/account'], function ($router): void {
    // guests only
    $router->group(['middleware' => ['guest:customer']], function ($router): void {
        $router->get('/login', [CustomerAuth::class, 'showLogin'])->name('customer.login');
        $router->post('/login', [CustomerAuth::class, 'login'])->middleware('throttle:20,1')->name('customer.login.post');
        $router->get('/register', [CustomerAuth::class, 'showRegister'])->name('customer.register');
        $router->post('/register', [CustomerAuth::class, 'register'])->middleware('throttle:10,10')->name('customer.register.post');
        $router->get('/forgot-password', [CustomerAuth::class, 'showForgot'])->name('customer.password.request');
        $router->post('/forgot-password', [CustomerAuth::class, 'sendReset'])->middleware('throttle:5,10')->name('customer.password.email');
        $router->get('/reset-password/{token}', [CustomerAuth::class, 'showReset'])->name('customer.password.reset');
        $router->post('/reset-password', [CustomerAuth::class, 'reset'])->middleware('throttle:10,10')->name('customer.password.update');
    });

    // authenticated customers
    $router->group(['middleware' => ['auth.customer']], function ($router): void {
        $router->get('/', [AccountController::class, 'dashboard'])->name('customer.account');
        $router->get('/profile', [AccountController::class, 'profile'])->name('customer.profile');
        $router->get('/designs', [DesignController::class, 'index'])->name('customer.designs');
        $router->get('/orders', [CustomerOrderController::class, 'index'])->name('customer.orders');
        $router->get('/orders/{number}', [CustomerOrderController::class, 'show'])->name('customer.orders.show');
        $router->post('/orders/{number}/cancel', [CustomerOrderController::class, 'cancel'])->name('customer.orders.cancel');
        $router->post('/orders/{number}/reorder', [CustomerOrderController::class, 'reorder'])->middleware('throttle:20,1')->name('customer.orders.reorder');
        $router->post('/orders/{number}/review', [CustomerOrderController::class, 'review'])->middleware('throttle:10,60')->name('customer.orders.review');
        $router->get('/invoices/{id}', [\App\Controllers\Storefront\DocumentController::class, 'customerInvoice'])->name('customer.invoices.download');
        $router->get('/loyalty', [\App\Controllers\Storefront\LoyaltyController::class, 'account'])->name('customer.loyalty');
        $router->post('/business', [\App\Controllers\Storefront\BusinessController::class, 'apply'])->middleware('throttle:5,10')->name('business.apply');
        $router->get('/support', [\App\Controllers\Customer\SupportController::class, 'index'])->name('customer.support');
        $router->get('/support/new', [\App\Controllers\Customer\SupportController::class, 'create'])->name('customer.support.create');
        $router->post('/support', [\App\Controllers\Customer\SupportController::class, 'store'])->middleware('throttle:10,60')->name('customer.support.store');
        $router->get('/support/{ref}', [\App\Controllers\Customer\SupportController::class, 'show'])->name('customer.support.show');
        $router->post('/support/{ref}', [\App\Controllers\Customer\SupportController::class, 'reply'])->middleware('throttle:30,60')->name('customer.support.reply');
        $router->get('/support/{ref}/photo/{msg}/{n}', [\App\Controllers\Customer\SupportController::class, 'photo'])->name('customer.support.photo');
        $router->post('/birthday', [\App\Controllers\Storefront\LoyaltyController::class, 'birthday'])->name('customer.birthday');
        $router->get('/addresses', [AddressController::class, 'index'])->name('customer.addresses');
        $router->post('/addresses', [AddressController::class, 'store'])->name('customer.addresses.store');
        $router->post('/addresses/{id}', [AddressController::class, 'update'])->name('customer.addresses.update');
        $router->post('/addresses/{id}/delete', [AddressController::class, 'destroy'])->name('customer.addresses.delete');
        $router->post('/profile', [AccountController::class, 'updateProfile'])->name('customer.profile.update');
        $router->post('/password', [AccountController::class, 'updatePassword'])->name('customer.password.change');
        $router->post('/logout', [CustomerAuth::class, 'logout'])->name('customer.logout');
    });
});
