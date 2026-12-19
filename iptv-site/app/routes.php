<?php
declare(strict_types=1);

defined('APP') || exit;

use App\Controllers\{Pages, AuthC, Account, Checkout, Webhooks, Admin, AdminSite, AdminInsights, BtcPayConnect, NowPaymentsConnect};

return [
    // Public pages (SEO)
    ['GET', '/', [Pages::class, 'home']],
    ['GET', '/pricing', [Pages::class, 'pricing']],
    ['GET', '/features', [Pages::class, 'features']],
    ['GET', '/devices', [Pages::class, 'devices']],
    ['GET', '/faq', [Pages::class, 'faq']],
    ['GET', '/about', [Pages::class, 'about']],
    ['GET', '/contact', [Pages::class, 'contact']],
    ['POST', '/contact', [Pages::class, 'contactSend']],
    ['GET', '/terms', [Pages::class, 'terms']],
    ['GET', '/privacy', [Pages::class, 'privacy']],
    ['GET', '/refund-policy', [Pages::class, 'refund']],
    ['GET', '/blog', [Pages::class, 'blog']],
    ['GET', '/blog/{slug}', [Pages::class, 'post']],
    ['GET', '/sitemap.xml', [Pages::class, 'sitemap']],
    ['GET', '/robots.txt', [Pages::class, 'robots']],

    // Auth
    ['GET', '/login', [AuthC::class, 'login']],
    ['POST', '/login', [AuthC::class, 'loginPost']],
    ['GET', '/register', [AuthC::class, 'register']],
    ['POST', '/register', [AuthC::class, 'registerPost']],
    ['GET', '/forgot', [AuthC::class, 'forgot']],
    ['POST', '/forgot', [AuthC::class, 'forgotPost']],
    ['GET', '/reset', [AuthC::class, 'reset']],
    ['POST', '/reset', [AuthC::class, 'resetPost']],
    ['POST', '/logout', [AuthC::class, 'logout']],

    // Customer area
    ['GET', '/account', [Account::class, 'dashboard']],
    ['GET', '/account/subscriptions', [Account::class, 'subscriptions']],
    ['POST', '/account/subscriptions/{id}/reveal', [Account::class, 'reveal']],
    ['POST', '/account/subscriptions/{id}/rename', [Account::class, 'rename']],
    ['GET', '/account/plans', [Account::class, 'plans']],
    ['GET', '/account/orders', [Account::class, 'orders']],
    ['GET', '/account/devices', [Account::class, 'devices']],
    ['GET', '/account/referrals', [Account::class, 'referrals']],
    ['GET', '/account/support', [Account::class, 'support']],
    ['POST', '/account/support', [Account::class, 'supportSend']],
    ['GET', '/account/profile', [Account::class, 'profile']],
    ['POST', '/account/profile', [Account::class, 'profileSave']],
    ['POST', '/account/notifications/read', [Account::class, 'readAll']],

    // Checkout + orders
    ['GET', '/checkout/{slug}', [Checkout::class, 'show']],
    ['POST', '/checkout/{slug}', [Checkout::class, 'create']],
    ['GET', '/order/{number}', [Checkout::class, 'order']],
    ['GET', '/order/{number}/status', [Checkout::class, 'status']],
    ['POST', '/order/{number}/txid', [Checkout::class, 'txid']],
    ['POST', '/order/{number}/pay', [Checkout::class, 'payAgain']],

    // Payment webhooks (signature-verified, no CSRF)
    ['POST', '/a/ping', [\App\Analytics::class, 'ping'], ['webhook' => true]],
    ['POST', '/webhook/nowpayments', [Webhooks::class, 'nowpayments'], ['webhook' => true]],
    ['POST', '/webhook/btcpay', [Webhooks::class, 'btcpay'], ['webhook' => true]],
    ['POST', '/btcpay-connect/{state}', [BtcPayConnect::class, 'callback'], ['webhook' => true]],
    ['POST', '/admin/btcpay/connect', [BtcPayConnect::class, 'start']],
    ['POST', '/admin/btcpay/store', [BtcPayConnect::class, 'chooseStore']],
    ['POST', '/admin/btcpay/disconnect', [BtcPayConnect::class, 'disconnect']],
    ['POST', '/admin/nowpayments/connect', [NowPaymentsConnect::class, 'connect']],
    ['POST', '/admin/nowpayments/test', [NowPaymentsConnect::class, 'test']],
    ['POST', '/admin/nowpayments/disconnect', [NowPaymentsConnect::class, 'disconnect']],

    // Admin
    ['GET', '/admin', [Admin::class, 'dashboard']],
    ['GET', '/admin/orders', [Admin::class, 'orders']],
    ['GET', '/admin/orders/{number}', [Admin::class, 'order']],
    ['POST', '/admin/orders/{number}', [Admin::class, 'orderAction']],
    ['GET', '/admin/customers', [Admin::class, 'customers']],
    ['GET', '/admin/customers/{id}', [Admin::class, 'customer']],
    ['POST', '/admin/customers/{id}', [Admin::class, 'customerAction']],
    ['GET', '/admin/subscriptions', [Admin::class, 'subscriptions']],
    ['POST', '/admin/subscriptions/{id}', [Admin::class, 'subscriptionSave']],
    ['GET', '/admin/jobs', [Admin::class, 'jobs']],
    ['GET', '/admin/jobs/{id}', [Admin::class, 'job']],
    ['POST', '/admin/jobs/{id}', [Admin::class, 'jobAction']],
    ['GET', '/admin/plans', [Admin::class, 'plans']],
    ['POST', '/admin/plans', [Admin::class, 'planSave']],
    ['GET', '/admin/posts', [Admin::class, 'posts']],
    ['GET', '/admin/posts/{id}', [Admin::class, 'postEdit']],
    ['POST', '/admin/posts/{id}', [Admin::class, 'postSave']],
    ['GET', '/admin/messages', [Admin::class, 'messages']],
    ['GET', '/admin/settings', [Admin::class, 'settings']],
    ['POST', '/admin/settings', [Admin::class, 'settingsSave']],
    ['POST', '/admin/provider', [Admin::class, 'providerAction']],
    ['GET', '/admin/pages', [AdminSite::class, 'pages']],
    ['POST', '/admin/pages', [AdminSite::class, 'pagesAction']],
    ['GET', '/admin/pages/{id}/edit', [AdminSite::class, 'edit']],
    ['POST', '/admin/pages/{id}/preview', [AdminSite::class, 'preview']],
    ['POST', '/admin/pages/{id}/save', [AdminSite::class, 'save']],
    ['POST', '/admin/pages/{id}/restore', [AdminSite::class, 'restore']],
    ['GET', '/admin/media', [AdminSite::class, 'media']],
    ['POST', '/admin/media/upload', [AdminSite::class, 'mediaUpload']],
    ['POST', '/admin/media/delete', [AdminSite::class, 'mediaDelete']],
    ['GET', '/admin/coupons', [AdminSite::class, 'coupons']],
    ['POST', '/admin/coupons', [AdminSite::class, 'couponSave']],
    ['GET', '/admin/analytics', [AdminInsights::class, 'analytics']],
    ['GET', '/admin/analytics/live', [AdminInsights::class, 'live']],
    ['GET', '/admin/reports', [AdminInsights::class, 'reports']],
    ['GET', '/admin/export/{what}', [AdminInsights::class, 'export']],
    ['GET', '/admin/audit', [AdminInsights::class, 'audit']],
    ['GET', '/admin/system', [AdminInsights::class, 'system']],

    // Custom builder pages (keep last)
    ['GET', '/{slug}', [Pages::class, 'custom']],
];
