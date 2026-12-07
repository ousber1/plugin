<?php

/*
 * Administration routes (prefix configurable with ADMIN_PATH in .env).
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\Admin\ActivityLogController;
use App\Controllers\Admin\ArtworkController;
use App\Controllers\Admin\BackupController;
use App\Controllers\Admin\ExpenseController;
use App\Controllers\Admin\FinanceController;
use App\Controllers\Admin\InvoiceController;
use App\Controllers\Admin\PaymentController;
use App\Controllers\Admin\QuotationController;
use App\Controllers\Admin\ReportController;
use App\Controllers\Admin\InventoryController;
use App\Controllers\Admin\OrderController;
use App\Controllers\Admin\ProductionController;
use App\Controllers\Admin\PurchaseController;
use App\Controllers\Admin\SupplierController;
use App\Controllers\Admin\AuthController;
use App\Controllers\Admin\CategoryController;
use App\Controllers\Admin\ContentController;
use App\Controllers\Admin\CouponController;
use App\Controllers\Admin\NewsletterController;
use App\Controllers\Admin\ReviewController;
use App\Controllers\Admin\ShippingController;
use App\Controllers\Admin\CollectionController;
use App\Controllers\Admin\CustomerController;
use App\Controllers\Admin\MaintenanceController;
use App\Controllers\Admin\NotificationController;
use App\Controllers\Admin\OptionController;
use App\Controllers\Admin\ProductController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\ProfileController;
use App\Controllers\Admin\RoleController;
use App\Controllers\Admin\SettingsController;
use App\Controllers\Admin\UserController;

$adminPath = '/' . trim((string) config('app.admin_path', 'admin'), '/');

$router->group(['prefix' => $adminPath, 'name' => 'admin.'], function ($router): void {
    $router->group(['middleware' => ['guest:admin']], function ($router): void {
        $router->get('/login', [AuthController::class, 'showLogin'])->name('login');
        $router->post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('login.post');
        $router->get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
        $router->post('/forgot-password', [AuthController::class, 'sendReset'])->middleware('throttle:5,10')->name('password.email');
        $router->get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
        $router->post('/reset-password', [AuthController::class, 'reset'])->middleware('throttle:10,10')->name('password.update');
    });

    $router->group(['middleware' => ['auth.admin']], function ($router): void {
        $router->post('/logout', [AuthController::class, 'logout'])->name('logout');
        $router->get('/', [DashboardController::class, 'index'])->name('dashboard');
        $router->get('/palette', [\App\Controllers\Admin\PaletteController::class, 'search'])->middleware('throttle:120,1,session')->name('palette');

        $router->get('/profile', [ProfileController::class, 'edit'])->name('profile');
        $router->post('/profile', [ProfileController::class, 'update'])->name('profile.update');
        $router->post('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

        $router->group(['middleware' => ['can:settings.manage']], function ($router): void {
            $router->get('/settings/{tab?}', [SettingsController::class, 'edit'])->name('settings');
            $router->post('/settings/{tab}', [SettingsController::class, 'update'])->name('settings.update');
            $router->post('/settings-test-mail', [SettingsController::class, 'testMail'])->middleware('throttle:5,1')->name('settings.test_mail');
            $router->get('/payment-methods', [\App\Controllers\Admin\PaymentMethodController::class, 'index'])->name('payment_methods.index');
            $router->post('/payment-methods-settings', [\App\Controllers\Admin\PaymentMethodController::class, 'settings'])->name('payment_methods.settings');
            $router->post('/payment-methods', [\App\Controllers\Admin\PaymentMethodController::class, 'save'])->name('payment_methods.store');
            $router->post('/payment-methods/{id}', [\App\Controllers\Admin\PaymentMethodController::class, 'save'])->name('payment_methods.update');
            $router->post('/payment-methods/{id}/delete', [\App\Controllers\Admin\PaymentMethodController::class, 'destroy'])->name('payment_methods.destroy');
        });

        $router->group(['middleware' => ['can:users.manage']], function ($router): void {
            $router->get('/users', [UserController::class, 'index'])->name('users.index');
            $router->get('/users/create', [UserController::class, 'create'])->name('users.create');
            $router->post('/users', [UserController::class, 'store'])->name('users.store');
            $router->get('/users/{id}/edit', [UserController::class, 'edit'])->name('users.edit');
            $router->post('/users/{id}', [UserController::class, 'update'])->name('users.update');
            $router->post('/users/{id}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        });

        $router->group(['middleware' => ['can:roles.manage']], function ($router): void {
            $router->get('/roles', [RoleController::class, 'index'])->name('roles.index');
            $router->get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
            $router->post('/roles', [RoleController::class, 'store'])->name('roles.store');
            $router->get('/roles/{id}/edit', [RoleController::class, 'edit'])->name('roles.edit');
            $router->post('/roles/{id}', [RoleController::class, 'update'])->name('roles.update');
            $router->post('/roles/{id}/delete', [RoleController::class, 'destroy'])->name('roles.destroy');
        });

        $router->get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('can:logs.view')->name('logs.index');

        // ---------------------------------------------------------------- catalogue
        $router->group(['middleware' => ['can:products.view,products.manage']], function ($router): void {
            $router->get('/products', [ProductController::class, 'index'])->name('products.index');
            $router->get('/products/export', [\App\Controllers\Admin\ProductExtrasController::class, 'exportCsv'])->name('products.export');
        });
        $router->group(['middleware' => ['can:products.manage']], function ($router): void {
            $router->get('/products/create', [ProductController::class, 'create'])->name('products.create');
            $router->get('/products/templates', [\App\Controllers\Admin\ProductExtrasController::class, 'templates'])->name('products.templates');
            $router->post('/products/templates', [\App\Controllers\Admin\ProductExtrasController::class, 'createFromTemplate'])->name('products.templates.create');
            $router->post('/products/templates/install', [\App\Controllers\Admin\ProductExtrasController::class, 'installCatalog'])->name('products.templates.install');
            $router->post('/products', [ProductController::class, 'store'])->name('products.store');
            $router->get('/products/import', [\App\Controllers\Admin\ProductExtrasController::class, 'importForm'])->name('products.import');
            $router->post('/products/import', [\App\Controllers\Admin\ProductExtrasController::class, 'importAnalyse'])->name('products.import.analyse');
            $router->post('/products/import/apply', [\App\Controllers\Admin\ProductExtrasController::class, 'importApply'])->name('products.import.apply');
            $router->post('/products/bulk', [ProductController::class, 'bulk'])->name('products.bulk');
            $router->get('/products/{id}/edit', [ProductController::class, 'edit'])->name('products.edit');
            $router->post('/products/{id}', [ProductController::class, 'update'])->name('products.update');
            $router->post('/products/{id}/duplicate', [ProductController::class, 'duplicate'])->name('products.duplicate');
            $router->post('/products/{id}/delete', [ProductController::class, 'destroy'])->name('products.destroy');
            $router->post('/products/{id}/images', [ProductController::class, 'uploadImages'])->name('products.images');
            $router->post('/products/{id}/images/{imageId}', [ProductController::class, 'imageAction'])->name('products.image');
            $router->post('/products/{id}/videos', [\App\Controllers\Admin\ProductMediaController::class, 'store'])->name('products.videos');
            $router->post('/products/{id}/videos-position', [\App\Controllers\Admin\ProductMediaController::class, 'position'])->name('products.videos.position');
            $router->post('/products/{id}/videos/{videoId}', [\App\Controllers\Admin\ProductMediaController::class, 'action'])->name('products.video');
            $router->post('/products/{id}/variants', [ProductController::class, 'saveVariants'])->name('products.variants');
            $router->post('/products/{id}/variants/add', [ProductController::class, 'addVariant'])->name('products.variants.add');
            // gifts & laser: options, personalisation, price breaks, bill of materials, templates
            $px = \App\Controllers\Admin\ProductExtrasController::class;
            $router->post('/products/{id}/option-variants', [$px, 'optionVariants'])->name('products.option_variants');
            $router->post('/products/{id}/personalization', [$px, 'personalization'])->name('products.personalization');
            $router->post('/products/{id}/tiers', [$px, 'tiers'])->name('products.tiers');
            $router->post('/products/{id}/components', [$px, 'components'])->name('products.components');
            $router->post('/products/{id}/variants/generate', [ProductController::class, 'generateVariants'])->name('products.variants.generate');
            $router->get('/print-options', [OptionController::class, 'index'])->name('options.index');
            $router->post('/print-options/materials', [OptionController::class, 'saveMaterial'])->name('options.materials.store');
            $router->post('/print-options/materials/{id}', [OptionController::class, 'saveMaterial'])->name('options.materials.update');
            $router->post('/print-options/frames', [OptionController::class, 'saveFrame'])->name('options.frames.store');
            $router->post('/print-options/frames/{id}', [OptionController::class, 'saveFrame'])->name('options.frames.update');
            $router->post('/print-options/options', [OptionController::class, 'saveOption'])->name('options.options.store');
            $router->post('/print-options/options/{id}', [OptionController::class, 'saveOption'])->name('options.options.update');
        });
        foreach (['categories' => CategoryController::class, 'collections' => CollectionController::class] as $name => $controller) {
            $router->group(['middleware' => ['can:' . $name . '.manage']], function ($router) use ($name, $controller): void {
                $router->get('/' . $name, [$controller, 'index'])->name($name . '.index');
                $router->get('/' . $name . '/create', [$controller, 'create'])->name($name . '.create');
                $router->post('/' . $name, [$controller, 'store'])->name($name . '.store');
                $router->post('/' . $name . '/reorder', [$controller, 'reorder'])->name($name . '.reorder');
                $router->get('/' . $name . '/{id}/edit', [$controller, 'edit'])->name($name . '.edit');
                $router->post('/' . $name . '/{id}', [$controller, 'update'])->name($name . '.update');
                $router->post('/' . $name . '/{id}/delete', [$controller, 'destroy'])->name($name . '.destroy');
            });
        }

        // ---------------------------------------------------------------- customers
        $router->group(['middleware' => ['can:customers.view,customers.manage']], function ($router): void {
            $router->get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        });
        $router->group(['middleware' => ['can:customers.manage']], function ($router): void {
            $router->get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
            $router->post('/customers', [CustomerController::class, 'store'])->name('customers.store');
            $router->get('/customers/{id}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
            $router->post('/customers/{id}', [CustomerController::class, 'update'])->name('customers.update');
            $router->post('/customers/{id}/anonymize', [CustomerController::class, 'anonymize'])->name('customers.anonymize');
        });
        $router->get('/customers/{id}', [CustomerController::class, 'show'])->middleware('can:customers.view,customers.manage')->name('customers.show');

        // ---------------------------------------------------------------- maintenance
        $router->group(['middleware' => ['can:settings.manage']], function ($router): void {
            $router->get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance');
            $router->get('/optimize', [\App\Controllers\Admin\OptimizeController::class, 'index'])->name('optimize');
            $router->post('/optimize', [\App\Controllers\Admin\OptimizeController::class, 'run'])->middleware('throttle:30,10')->name('optimize.run');
            $router->post('/maintenance/update', [MaintenanceController::class, 'update'])->name('maintenance.update');
            $router->post('/maintenance/demo', [MaintenanceController::class, 'demo'])->name('maintenance.demo');
        });

        // ---------------------------------------------------------------- quotations
        $router->group(['middleware' => ['can:quotations.view,quotations.manage']], function ($router): void {
            $router->get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
        });
        $router->group(['middleware' => ['can:quotations.manage']], function ($router): void {
            $router->get('/quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
            $router->post('/quotations', [QuotationController::class, 'save'])->name('quotations.store');
            $router->get('/quotations/{id}/edit', [QuotationController::class, 'edit'])->name('quotations.edit');
            $router->post('/quotations/{id}', [QuotationController::class, 'save'])->name('quotations.update');
            $router->post('/quotations/{id}/send', [QuotationController::class, 'send'])->middleware('throttle:20,10')->name('quotations.send');
            $router->post('/quotations/{id}/status', [QuotationController::class, 'status'])->name('quotations.status');
            $router->post('/quotations/{id}/duplicate', [QuotationController::class, 'duplicate'])->name('quotations.duplicate');
            $router->post('/quotations/{id}/convert', [QuotationController::class, 'convert'])->middleware('can:orders.create')->name('quotations.convert');
        });
        $router->group(['middleware' => ['can:quotations.view,quotations.manage']], function ($router): void {
            $router->get('/quotations/{id}', [QuotationController::class, 'show'])->name('quotations.show');
            $router->get('/quotations/{id}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
        });

        // ---------------------------------------------------------------- invoices & credit notes
        $router->group(['middleware' => ['can:invoices.view,invoices.manage']], function ($router): void {
            $router->get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        });
        $router->group(['middleware' => ['can:invoices.manage']], function ($router): void {
            $router->get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
            $router->post('/invoices', [InvoiceController::class, 'save'])->name('invoices.store');
            $router->post('/invoices/from-order/{orderId}', [InvoiceController::class, 'fromOrder'])->name('invoices.from_order');
            $router->get('/invoices/{id}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
            $router->post('/invoices/{id}', [InvoiceController::class, 'save'])->name('invoices.update');
            $router->post('/invoices/{id}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
            $router->post('/invoices/{id}/delete', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
            $router->post('/invoices/{id}/credit', [InvoiceController::class, 'credit'])->name('invoices.credit');
            $router->post('/invoices/{id}/send', [InvoiceController::class, 'send'])->middleware('throttle:20,10')->name('invoices.send');
        });
        $router->post('/invoices/{id}/payments', [InvoiceController::class, 'payment'])->middleware('can:payments.manage')->name('invoices.payment');
        $router->group(['middleware' => ['can:invoices.view,invoices.manage']], function ($router): void {
            $router->get('/invoices/{id}', [InvoiceController::class, 'show'])->name('invoices.show');
            $router->get('/invoices/{id}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        });

        // ---------------------------------------------------------------- payments, expenses, finance
        $router->get('/payments', [PaymentController::class, 'index'])->middleware('can:payments.view,payments.manage')->name('payments.index');
        $router->post('/orders/{orderId}/refunds', [PaymentController::class, 'refund'])->middleware('can:payments.manage')->name('orders.refund');
        $router->group(['middleware' => ['can:expenses.manage']], function ($router): void {
            $router->get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
            $router->post('/expenses', [ExpenseController::class, 'save'])->name('expenses.store');
            $router->post('/expenses/{id}', [ExpenseController::class, 'save'])->name('expenses.update');
            $router->post('/expenses/{id}/delete', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
            $router->get('/expenses/{id}/receipt', [ExpenseController::class, 'receipt'])->name('expenses.receipt');
        });
        $router->get('/finance', [FinanceController::class, 'index'])->middleware('can:finance.view')->name('finance.index');
        $router->get('/reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');

        // ---------------------------------------------------------------- notifications
        $router->get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        $router->post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read_all');
        $router->group(['middleware' => ['can:logs.view,settings.manage']], function ($router): void {
            $router->get('/notifications/emails', [NotificationController::class, 'emails'])->name('notifications.emails');
            $router->get('/notifications/emails/{id}', [NotificationController::class, 'email'])->name('notifications.email');
            $router->post('/notifications/emails/{id}/retry', [NotificationController::class, 'retry'])->middleware('throttle:20,10')->name('notifications.retry');
        });
        $router->get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');

        // ---------------------------------------------------------------- backups & retention
        $router->group(['middleware' => ['can:backups.manage']], function ($router): void {
            $router->get('/backups', [BackupController::class, 'index'])->name('backups.index');
            $router->post('/backups', [BackupController::class, 'create'])->middleware('throttle:10,10')->name('backups.create');
            $router->post('/backups/settings', [BackupController::class, 'settings'])->name('backups.settings');
            $router->get('/backups/{name}', [BackupController::class, 'download'])->name('backups.download');
            $router->post('/backups/{name}/delete', [BackupController::class, 'destroy'])->name('backups.destroy');
        });
        $router->get('/customers/{id}/export', [CustomerController::class, 'export'])->middleware('can:customers.manage')->name('customers.export');

        // ---------------------------------------------------------------- shipping & marketing
        $router->group(['middleware' => ['can:shipping.manage']], function ($router): void {
            $router->get('/shipping', [ShippingController::class, 'index'])->name('shipping.index');
            // v2.8 YouCan Ship account and choices
            $router->get('/shipping/youcan-ship', [\App\Controllers\Admin\YouCanShipController::class, 'index'])->name('youcan_ship');
            $router->post('/shipping/youcan-ship', [\App\Controllers\Admin\YouCanShipController::class, 'save'])->name('youcan_ship.save');
            $router->post('/shipping/youcan-ship/connect', [\App\Controllers\Admin\YouCanShipController::class, 'connect'])->middleware('throttle:10,1,session')->name('youcan_ship.connect');
            $router->post('/shipping/zones', [ShippingController::class, 'saveZone'])->name('shipping.zones.store');
            $router->post('/shipping/zones/{id}', [ShippingController::class, 'saveZone'])->name('shipping.zones.update');
            $router->post('/shipping/rates', [ShippingController::class, 'saveRate'])->name('shipping.rates.store');
            $router->post('/shipping/rates/{id}', [ShippingController::class, 'saveRate'])->name('shipping.rates.update');
            $router->post('/shipping/rates/{id}/delete', [ShippingController::class, 'deleteRate'])->name('shipping.rates.destroy');
        });
        $router->group(['middleware' => ['can:coupons.manage']], function ($router): void {
            $router->get('/coupons', [CouponController::class, 'index'])->name('coupons.index');
            $router->post('/coupons', [CouponController::class, 'save'])->name('coupons.store');
            $router->post('/coupons/{id}', [CouponController::class, 'save'])->name('coupons.update');
            $router->post('/coupons/{id}/delete', [CouponController::class, 'destroy'])->name('coupons.destroy');
        });
        // v2.0 blog
        $router->group(['middleware' => ['can:pages.manage']], function ($router): void {
            $pc = \App\Controllers\Admin\PostController::class;
            $router->get('/posts', [$pc, 'index'])->name('posts.index');
            $router->get('/posts/create', [$pc, 'create'])->name('posts.create');
            $router->post('/posts', [$pc, 'save'])->name('posts.store');
            $router->get('/posts/{id}/edit', [$pc, 'edit'])->name('posts.edit');
            $router->get('/posts/{id}/preview', [$pc, 'preview'])->name('posts.preview');
            $router->post('/posts/{id}', [$pc, 'save'])->name('posts.update');
            $router->post('/posts/{id}/delete', [$pc, 'destroy'])->name('posts.destroy');
        });
        // v2.3 business customers, quote requests, support, WhatsApp messages
        $router->group(['middleware' => ['can:customers.manage']], function ($router): void {
            $b2 = \App\Controllers\Admin\B2bController::class;
            $router->get('/b2b/accounts', [$b2, 'accounts'])->name('b2b.accounts');
            $router->post('/b2b/accounts/settings', [$b2, 'settings'])->name('b2b.settings');
            $router->post('/b2b/accounts/{id}', [$b2, 'decide'])->name('b2b.decide');
        });
        $router->group(['middleware' => ['can:quotations.manage']], function ($router): void {
            $b2 = \App\Controllers\Admin\B2bController::class;
            $router->get('/b2b/quotes', [$b2, 'quotes'])->name('b2b.quotes');
            $router->get('/b2b/quotes/{id}', [$b2, 'quote'])->name('b2b.quotes.show');
            $router->post('/b2b/quotes/{id}', [$b2, 'quoteUpdate'])->name('b2b.quotes.update');
        });
        $router->group(['middleware' => ['can:support.manage']], function ($router): void {
            $sp = \App\Controllers\Admin\SupportController::class;
            $router->get('/support', [$sp, 'index'])->name('support.index');
            $router->post('/support/settings', [$sp, 'settings'])->name('support.settings');
            $router->get('/support/{id}', [$sp, 'show'])->name('support.show');
            $router->post('/support/{id}', [$sp, 'reply'])->name('support.reply');
            $router->get('/support/{id}/photo/{msg}/{n}', [$sp, 'photo'])->name('support.photo');
        });
        $router->group(['middleware' => ['can:orders.view']], function ($router): void {
            $wa = \App\Controllers\Admin\WhatsappController::class;
            $router->get('/whatsapp', [$wa, 'index'])->name('whatsapp.index');
            $router->post('/whatsapp/{order}/{step}', [$wa, 'open'])->name('whatsapp.open');
        });
        $router->group(['middleware' => ['can:settings.manage']], function ($router): void {
            $router->post('/whatsapp/templates', [\App\Controllers\Admin\WhatsappController::class, 'templates'])->name('whatsapp.templates');
        });
        // v2.7 live chat
        $router->group(['middleware' => ['can:chat.manage']], function ($router): void {
            $ch = \App\Controllers\Admin\ChatController::class;
            $router->get('/chat', [$ch, 'index'])->name('chat');
            $router->post('/chat/poll', [$ch, 'poll'])->middleware('throttle:240,1,session')->name('chat.poll');
            $router->post('/chat/settings', [$ch, 'settings'])->name('chat.settings');
            $router->post('/chat/{id}/reply', [$ch, 'reply'])->middleware('throttle:60,1,session')->name('chat.reply');
            $router->post('/chat/{id}/action', [$ch, 'action'])->name('chat.action');
        });

        // v2.0 marketing: promotions, gift cards, abandoned carts, loyalty & referral
        $router->group(['middleware' => ['can:marketing.manage']], function ($router): void {
            $mk = \App\Controllers\Admin\MarketingController::class;
            $router->get('/marketing/promotions', [$mk, 'promotions'])->name('marketing.promotions');
            $router->post('/marketing/promotions', [$mk, 'promotionSave'])->name('marketing.promotions.store');
            $router->post('/marketing/promotions/{id}', [$mk, 'promotionSave'])->name('marketing.promotions.update');
            $router->post('/marketing/promotions/{id}/delete', [$mk, 'promotionDelete'])->name('marketing.promotions.destroy');
            $router->get('/marketing/gift-cards', [$mk, 'giftCards'])->name('marketing.gift_cards');
            $router->post('/marketing/gift-cards', [$mk, 'giftCardStore'])->name('marketing.gift_cards.store');
            $router->get('/marketing/gift-cards/{id}', [$mk, 'giftCard'])->name('marketing.gift_cards.show');
            $router->post('/marketing/gift-cards/{id}', [$mk, 'giftCardAction'])->name('marketing.gift_cards.action');
            $router->get('/marketing/carts', [$mk, 'carts'])->name('marketing.carts');
            // v2.7 "Achats récents": settings and real sales made outside the website
            $sp = \App\Controllers\Admin\SocialProofController::class;
            $router->get('/marketing/recent-purchases', [$sp, 'index'])->name('social_proof');
            $router->post('/marketing/recent-purchases/settings', [$sp, 'settings'])->name('social_proof.settings');
            $router->post('/marketing/recent-purchases', [$sp, 'store'])->name('social_proof.store');
            $router->post('/marketing/recent-purchases/{id}', [$sp, 'action'])->name('social_proof.action');
            $router->post('/marketing/carts/{id}/remind', [$mk, 'cartRemind'])->middleware('throttle:60,10')->name('marketing.carts.remind');
            $router->get('/marketing/loyalty', [$mk, 'loyalty'])->name('marketing.loyalty');
            $router->post('/marketing/loyalty', [$mk, 'loyaltySave'])->name('marketing.loyalty.save');
            // v2.3 packs & upsells, occasions & seasons
            $pk = \App\Controllers\Admin\PackController::class;
            $router->get('/marketing/packs', [$pk, 'index'])->name('packs');
            $router->post('/marketing/packs', [$pk, 'save'])->name('packs.store');
            $router->post('/marketing/packs/settings', [$pk, 'settings'])->name('packs.settings');
            $router->post('/marketing/packs/{id}', [$pk, 'save'])->name('packs.update');
            $router->post('/marketing/packs/{id}/delete', [$pk, 'delete'])->name('packs.destroy');
            $oc = \App\Controllers\Admin\OccasionController::class;
            $router->get('/marketing/occasions', [$oc, 'index'])->name('occasions');
            $router->post('/marketing/occasions', [$oc, 'save'])->name('occasions.save');
            $router->post('/customers/{id}/points', [$mk, 'customerPoints'])->name('customers.points');
        });
        $router->group(['middleware' => ['can:reviews.manage']], function ($router): void {
            $router->get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
            $router->post('/reviews/{id}', [ReviewController::class, 'action'])->name('reviews.action');
            $router->get('/reviews/{id}/photo/{variant}', [ReviewController::class, 'photo'])->name('reviews.photo');
        });
        $router->group(['middleware' => ['can:marketing.manage']], function ($router): void {
            $router->get('/content', [ContentController::class, 'index'])->name('content.index');
            $router->post('/content/{type}', [ContentController::class, 'save'])->name('content.store');
            $router->post('/content/{type}/{id}', [ContentController::class, 'save'])->name('content.update');
            $router->post('/content/{type}/{id}/delete', [ContentController::class, 'destroy'])->name('content.destroy');
            $router->post('/content-announcements', [ContentController::class, 'announcements'])->name('content.announcements');
        });
        $router->group(['middleware' => ['can:pages.manage']], function ($router): void {
            $ap = \App\Controllers\Admin\AppearanceController::class;
            $router->get('/appearance/hero', [$ap, 'hero'])->name('appearance.hero');
            $router->post('/appearance/hero', [$ap, 'saveHero'])->name('appearance.hero.save');
            $router->get('/appearance/theme', [$ap, 'theme'])->name('appearance.theme');
            $router->post('/appearance/theme', [$ap, 'saveTheme'])->name('appearance.theme.save');
            $router->post('/appearance/theme/apply', [$ap, 'applyTheme'])->name('appearance.theme.apply');
            $router->get('/appearance/widgets', [$ap, 'widgets'])->name('appearance.widgets');
            $router->post('/appearance/widgets', [$ap, 'saveWidgets'])->name('appearance.widgets.save');
        });
        $router->group(['middleware' => ['can:marketing.manage']], function ($router): void {
            $ap = \App\Controllers\Admin\AppearanceController::class;
            $router->get('/popups', [$ap, 'popups'])->name('appearance.popups');
            $router->post('/popups', [$ap, 'savePopup'])->name('appearance.popups.store');
            $router->post('/popups/{id}', [$ap, 'savePopup'])->name('appearance.popups.update');
            $router->post('/popups/{id}/delete', [$ap, 'deletePopup'])->name('appearance.popups.destroy');
            $router->post('/popups/{id}/reset', [$ap, 'resetPopupStats'])->name('appearance.popups.reset');
        });
        $router->group(['middleware' => ['can:pages.manage']], function ($router): void {
            $pb = \App\Controllers\Admin\PageBuilderController::class;
            $router->get('/pages', [$pb, 'index'])->name('pages.index');
            $router->get('/pages/new', [$pb, 'create'])->name('pages.create');
            $router->post('/pages', [$pb, 'store'])->name('pages.store');
            $router->post('/pages/upload', [$pb, 'upload'])->middleware('throttle:60,10')->name('pages.upload');
            $router->get('/pages/lookup', [$pb, 'lookup'])->name('pages.lookup');
            $router->get('/pages/{id}/settings', [$pb, 'settings'])->name('pages.settings');
            $router->post('/pages/{id}/settings', [$pb, 'update'])->name('pages.update');
            $router->get('/pages/{id}/edit', [$pb, 'edit'])->name('pages.edit');
            $router->post('/pages/{id}/draft', [$pb, 'draft'])->name('pages.draft');
            $router->post('/pages/{id}/publish', [$pb, 'publish'])->name('pages.publish');
            $router->post('/pages/{id}/unpublish', [$pb, 'unpublish'])->name('pages.unpublish');
            $router->post('/pages/{id}/duplicate', [$pb, 'duplicate'])->name('pages.duplicate');
            $router->post('/pages/{id}/delete', [$pb, 'destroy'])->name('pages.destroy');
            $router->get('/pages/{id}/preview', [$pb, 'preview'])->name('pages.preview');
            $router->get('/pages/{id}/revisions', [$pb, 'revisions'])->name('pages.revisions');
            $router->post('/pages/{id}/revisions/{revision}', [$pb, 'restore'])->name('pages.restore');
        });
        $router->group(['middleware' => ['can:marketing.manage']], function ($router): void {
            $seo = \App\Controllers\Admin\SeoController::class;
            $router->get('/seo', [$seo, 'index'])->name('seo.index');
            $router->post('/seo/general', [$seo, 'general'])->name('seo.general');
            $router->post('/seo/pages', [$seo, 'savePage'])->name('seo.pages');
            $router->post('/seo/redirects', [$seo, 'saveRedirect'])->name('seo.redirects.store');
            $router->post('/seo/redirects/{id}', [$seo, 'saveRedirect'])->name('seo.redirects.update');
            $router->post('/seo/redirects/{id}/delete', [$seo, 'deleteRedirect'])->name('seo.redirects.destroy');
            $router->post('/seo/not-found/clear', [$seo, 'clearNotFound'])->name('seo.not_found.clear');
            $router->post('/seo/not-found/{id}/delete', [$seo, 'clearNotFound'])->name('seo.not_found.destroy');
            // v3.2 marketing analytics
            $an = \App\Controllers\Admin\AnalyticsController::class;
            $router->get('/analytics', [$an, 'index'])->name('analytics');
            $router->post('/analytics/spend', [$an, 'storeSpend'])->name('analytics.spend.store');
            $router->post('/analytics/spend/{id}/delete', [$an, 'deleteSpend'])->name('analytics.spend.destroy');
            $router->post('/analytics/keywords', [$an, 'saveKeywords'])->name('analytics.keywords');
            $router->post('/analytics/search/clear', [$an, 'clearSearch'])->name('analytics.search.clear');
            $tr = \App\Controllers\Admin\TrackingController::class;
            $router->get('/tracking', [$tr, 'index'])->name('tracking.index');
            $router->post('/tracking', [$tr, 'save'])->name('tracking.save');
            $router->post('/tracking/test', [$tr, 'test'])->middleware('throttle:5,1')->name('tracking.test');
        });
        $router->group(['middleware' => ['can:newsletter.manage']], function ($router): void {
            $router->get('/newsletter', [NewsletterController::class, 'index'])->name('newsletter.index');
            $router->post('/newsletter/{id}/unsubscribe', [NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe');
        });

        // ---------------------------------------------------------------- orders
        $router->get('/orders/create', [OrderController::class, 'create'])->middleware('can:orders.create')->name('orders.create');
        $router->post('/orders', [OrderController::class, 'store'])->middleware('can:orders.create')->name('orders.store');
        $router->group(['middleware' => ['can:orders.manage']], function ($router): void {
            $router->get('/confirmation', [\App\Controllers\Admin\ConfirmationController::class, 'index'])->name('confirmation');
            $router->post('/confirmation/{id}/call', [\App\Controllers\Admin\ConfirmationController::class, 'call'])->name('confirmation.call');
            $router->post('/confirmation-block', [\App\Controllers\Admin\ConfirmationController::class, 'block'])->name('confirmation.block');
            $router->post('/confirmation-unblock', [\App\Controllers\Admin\ConfirmationController::class, 'unblock'])->name('confirmation.unblock');
        });
        $router->group(['middleware' => ['can:orders.view,orders.manage']], function ($router): void {
            $router->get('/orders', [OrderController::class, 'index'])->name('orders.index');
            $router->get('/orders/{id}', [OrderController::class, 'show'])->name('orders.show');
            $router->get('/orders/{id}/print', [OrderController::class, 'printable'])->name('orders.print');
            $router->get('/orders/{id}/gift-slip', [OrderController::class, 'giftSlip'])->name('orders.gift_slip');
            $router->get('/orders/{id}/items/{itemId}/preview', [OrderController::class, 'itemPreview'])->name('orders.item_preview');
        });
        $router->post('/orders/{id}/status', [OrderController::class, 'status'])->middleware('can:orders.status,orders.manage')->name('orders.status');
        $router->post('/orders/{id}/details', [OrderController::class, 'update'])->middleware('can:orders.manage')->name('orders.update');
        $router->post('/orders/{id}/payments', [OrderController::class, 'payment'])->middleware('can:payments.manage')->name('orders.payment');
        $router->group(['middleware' => ['can:shipments.manage']], function ($router): void {
            $router->post('/orders/{id}/shipments', [OrderController::class, 'shipment'])->name('orders.shipment');
            $router->post('/orders/{id}/youcan-ship', [\App\Controllers\Admin\YouCanShipController::class, 'createForOrder'])->middleware('throttle:20,1,session')->name('orders.youcan_ship');
            $router->post('/shipments/{id}/youcan-ship-sync', [\App\Controllers\Admin\YouCanShipController::class, 'sync'])->middleware('throttle:30,1,session')->name('shipments.youcan_sync');
            $router->post('/orders/{id}/shipments/{shipmentId}', [OrderController::class, 'shipmentStatus'])->name('orders.shipment.status');
        });

        // ---------------------------------------------------------------- artwork
        $router->group(['middleware' => ['can:artwork.view']], function ($router): void {
            $router->get('/artwork', [ArtworkController::class, 'index'])->name('artwork.index');
            $router->get('/artwork/{itemId}', [ArtworkController::class, 'show'])->name('artwork.show');
            $router->get('/artwork/{itemId}/original/{cid}', [ArtworkController::class, 'original'])->name('artwork.original');
            $router->get('/artwork/{itemId}/print-file/{cid}', [ArtworkController::class, 'downloadPrintFile'])->name('artwork.print_file.download');
            $router->get('/artwork/{itemId}/auto-print/{cid}', [ArtworkController::class, 'autoPrintFile'])->name('artwork.auto_print');
        });
        $router->group(['middleware' => ['can:artwork.approve']], function ($router): void {
            $router->post('/artwork/{itemId}/approve', [ArtworkController::class, 'approve'])->name('artwork.approve');
            $router->post('/artwork/{itemId}/changes', [ArtworkController::class, 'changes'])->name('artwork.changes');
            $router->post('/artwork/{itemId}/proof', [ArtworkController::class, 'proof'])->middleware('throttle:20,10')->name('artwork.proof');
            $router->post('/artwork/{itemId}/print-file/{cid}', [ArtworkController::class, 'printFile'])->name('artwork.print_file');
        });
        $router->post('/artwork/{itemId}/purge/{cid}', [ArtworkController::class, 'purge'])->middleware('can:artwork.delete')->name('artwork.purge');

        // ---------------------------------------------------------------- production
        $router->group(['middleware' => ['can:production.view,production.manage']], function ($router): void {
            $router->get('/production', [ProductionController::class, 'index'])->name('production.index');
            $router->get('/production/batch', [ProductionController::class, 'batch'])->name('production.batch');
            $router->get('/production/jobs/{id}', [ProductionController::class, 'show'])->name('production.show');
        });
        $router->group(['middleware' => ['can:production.manage']], function ($router): void {
            $router->post('/production/jobs/{id}/tasks/{taskId}', [ProductionController::class, 'task'])->name('production.task');
            $router->post('/production/jobs/{id}', [ProductionController::class, 'update'])->name('production.update');
            $router->post('/production/orders/{orderId}/jobs', [ProductionController::class, 'createJobs'])->name('production.create_jobs');
            $router->get('/machines', [ProductionController::class, 'machines'])->name('machines.index');
            $router->post('/machines', [ProductionController::class, 'saveMachine'])->name('machines.store');
            $router->post('/machines/{id}', [ProductionController::class, 'saveMachine'])->name('machines.update');
        });

        // ---------------------------------------------------------------- inventory
        $router->group(['middleware' => ['can:inventory.view,inventory.manage']], function ($router): void {
            $router->get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        });
        $router->group(['middleware' => ['can:inventory.manage']], function ($router): void {
            $router->get('/inventory/create', [InventoryController::class, 'create'])->name('inventory.create');
            $router->post('/inventory', [InventoryController::class, 'save'])->name('inventory.store');
            $router->get('/inventory/{id}/edit', [InventoryController::class, 'edit'])->name('inventory.edit');
            $router->post('/inventory/{id}', [InventoryController::class, 'save'])->name('inventory.update');
            $router->post('/inventory/{id}/movements', [InventoryController::class, 'movement'])->name('inventory.movement');
        });
        $router->get('/inventory/{id}', [InventoryController::class, 'show'])->middleware('can:inventory.view,inventory.manage')->name('inventory.show');
        $router->group(['middleware' => ['can:suppliers.manage']], function ($router): void {
            $router->get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
            $router->post('/suppliers', [SupplierController::class, 'save'])->name('suppliers.store');
            $router->post('/suppliers/{id}', [SupplierController::class, 'save'])->name('suppliers.update');
        });
        $router->group(['middleware' => ['can:purchases.manage']], function ($router): void {
            $router->get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
            $router->get('/purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
            $router->post('/purchases', [PurchaseController::class, 'save'])->name('purchases.store');
            $router->get('/purchases/{id}', [PurchaseController::class, 'show'])->name('purchases.show');
            $router->get('/purchases/{id}/edit', [PurchaseController::class, 'edit'])->name('purchases.edit');
            $router->post('/purchases/{id}', [PurchaseController::class, 'save'])->name('purchases.update');
            $router->post('/purchases/{id}/receive', [PurchaseController::class, 'receive'])->name('purchases.receive');
            $router->post('/purchases/{id}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');
            $router->post('/purchases/{id}/pay', [PurchaseController::class, 'pay'])->name('purchases.pay');
        });
    });
});
