<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;

/**
 * Front-end admin bar (like the WordPress toolbar): shown at the top of the storefront to a logged-in
 * staff member, with shortcuts to edit the page being viewed, the home page, the theme and widgets,
 * and to optimise the page (SEO check run in the browser + links to SEO and the optimisation dashboard).
 * Every link respects the staff member's permissions; nothing is shown to visitors or customers.
 */
final class AdminBar
{
    /** Is the bar shown on this request? Never in the builder preview or the theme preview window. */
    public static function visible(array $vars = []): bool
    {
        if (!empty($vars['pagePreview']) || auth_user() === null || !\App\Core\App::instance()->isInstalled()) {
            return false;
        }
        if ((string) (Request::current()?->query('bwa_frame', '') ?? '') !== '') {
            return false; // pages shown inside an admin frame
        }
        return Marketing\Widgets::on('admin_bar');
    }

    /**
     * The "edit this page" target for the page being viewed, from the view variables.
     *
     * @param array<string,mixed> $vars
     * @return array{label:string,url:string,icon:string}|null
     */
    public static function current(array $vars): ?array
    {
        $r = app()->router();
        if (isset($vars['product']['id']) && can('products.manage') && $r->has('admin.products.edit')) {
            return ['label' => __('adminbar.edit_product'), 'url' => route('admin.products.edit', ['id' => (int) $vars['product']['id']]), 'icon' => 'bi-box-seam'];
        }
        if (isset($vars['post']['id']) && can('pages.manage') && $r->has('admin.posts.edit')) {
            return ['label' => __('adminbar.edit_post'), 'url' => route('admin.posts.edit', ['id' => (int) $vars['post']['id']]), 'icon' => 'bi-journal-text'];
        }
        if (isset($vars['collection']['id']) && can('collections.manage') && $r->has('admin.collections.edit')) {
            return ['label' => __('adminbar.edit_collection'), 'url' => route('admin.collections.edit', ['id' => (int) $vars['collection']['id']]), 'icon' => 'bi-collection'];
        }
        if (isset($vars['page']['id'], $vars['page']['kind']) && can('pages.manage')) {
            return ['label' => __('adminbar.edit_page'), 'url' => route('admin.pages.edit', ['id' => (int) $vars['page']['id']]), 'icon' => 'bi-layout-text-window'];
        }
        if (!empty($vars['currentCategory']) && can('categories.manage') && $r->has('admin.categories.edit')) {
            $id = self::safe(fn () => (int) Database::instance()->value('SELECT id FROM categories WHERE slug = ?', [(string) $vars['currentCategory']]), 0);
            if ($id > 0) {
                return ['label' => __('adminbar.edit_category'), 'url' => route('admin.categories.edit', ['id' => $id]), 'icon' => 'bi-folder2'];
            }
        }
        return null;
    }

    /** Builder page of the home page (id), or null when none was created yet. */
    public static function homePageId(): ?int
    {
        $id = self::safe(fn () => (int) Database::instance()->value("SELECT id FROM pages WHERE kind = 'home' ORDER BY is_published DESC, id LIMIT 1"), 0);
        return $id > 0 ? $id : null;
    }

    /** v3.0: has the owner published their own home page in the page builder? */
    public static function homePublished(): bool
    {
        return self::safe(fn () => (int) Database::instance()->value("SELECT COUNT(*) FROM pages WHERE kind = 'home' AND is_published = 1") > 0, false);
    }

    /**
     * Groups of links for the bar, filtered by permission.
     *
     * @param array<string,mixed> $vars
     * @return array<string,mixed>
     */
    public static function data(array $vars): array
    {
        $r = app()->router();
        $link = fn (string $route, string $label, string $icon, array $params = [], string $perm = '') =>
            ($perm === '' || can($perm)) && $r->has($route) ? ['label' => __($label), 'url' => route($route, $params), 'icon' => $icon] : null;
        $path = Request::current()?->path() ?? '/';
        $isHome = $path === '/';

        $homeId = can('pages.manage') ? self::homePageId() : null;
        $home = can('pages.manage')
            ? ['label' => __('adminbar.edit_home'), 'url' => $homeId !== null ? route('admin.pages.edit', ['id' => $homeId]) : route('admin.pages.index'), 'icon' => 'bi-house-gear']
            : null;

        $design = array_values(array_filter([
            $link('admin.appearance.theme', 'adminbar.theme', 'bi-palette', [], 'pages.manage'),
            $link('admin.pages.index', 'adminbar.pages', 'bi-layout-wtf', [], 'pages.manage'),
            $link('admin.appearance.widgets', 'adminbar.widgets', 'bi-grid-1x2', [], 'pages.manage'),
            $link('admin.appearance.hero', 'adminbar.hero', 'bi-image', [], 'pages.manage'),
            $link('admin.appearance.popups', 'adminbar.popups', 'bi-window-stack', [], 'marketing.manage'),
            $link('admin.settings', 'adminbar.settings', 'bi-gear', [], 'settings.manage'),
        ]));

        $seoPage = isset(Seo\SeoPages::PAGES[$path]) && can('marketing.manage') && $r->has('admin.seo.index')
            ? ['label' => __('adminbar.seo_page'), 'url' => route('admin.seo.index', ['tab' => 'pages']) . '#page-' . md5($path), 'icon' => 'bi-search']
            : null;
        $optimize = array_values(array_filter([
            $seoPage,
            $link('admin.seo.index', 'adminbar.seo_audit', 'bi-clipboard2-check', ['tab' => 'audit'], 'marketing.manage'),
            $link('admin.optimize', 'adminbar.speed', 'bi-speedometer2', [], 'settings.manage'),
        ]));

        $new = array_values(array_filter([
            $link('admin.products.create', 'adminbar.new_product', 'bi-box-seam', [], 'products.manage'),
            $link('admin.pages.create', 'adminbar.new_page', 'bi-file-earmark-plus', [], 'pages.manage'),
            $link('admin.posts.create', 'adminbar.new_post', 'bi-journal-plus', [], 'pages.manage'),
            $link('admin.orders.create', 'adminbar.new_order', 'bi-bag-plus', [], 'orders.create'),
        ]));

        $orders = can('orders.view') && $r->has('admin.orders.index')
            ? self::safe(fn () => (int) Database::instance()->value("SELECT COUNT(*) FROM orders WHERE status IN ('" . implode("','", Admin\DashboardStats::PENDING) . "')"), 0)
            : null;
        $chat = can('chat.manage') && $r->has('admin.chat') ? Chat\LiveChat::unreadConversations() : null;

        return [
            'user' => auth_user(),
            'isHome' => $isHome,
            'current' => self::current($vars),
            'home' => $home,
            'design' => $design,
            'optimize' => $optimize,
            'new' => $new,
            'orders' => $orders,
            'ordersUrl' => $orders !== null ? route('admin.orders.index') : null,
            'chat' => $chat,
            'chatUrl' => $chat !== null ? route('admin.chat') : null,
            'theme' => Theme::current()['key'],
            'themes' => can('pages.manage') && $r->has('admin.appearance.theme.apply') ? array_keys(Theme::PRESETS) : [],
            'previewing' => self::previewing(),
            'dashboard' => route('admin.dashboard'),
            'profile' => $r->has('admin.profile') ? route('admin.profile') : null,
            'logout' => route('admin.logout'),
        ];
    }

    /** Preset shown with ?theme_preview= (staff only), or null. */
    public static function previewing(): ?string
    {
        $p = (string) (Request::current()?->query('theme_preview', '') ?? '');
        return $p !== '' && Theme::validKey($p) !== null && can('pages.manage') ? $p : null;
    }

    private static function safe(callable $fn, mixed $default): mixed
    {
        try {
            return $fn();
        } catch (\Throwable) {
            return $default;
        }
    }
}
