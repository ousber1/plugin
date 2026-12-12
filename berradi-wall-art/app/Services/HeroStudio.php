<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Home page hero designed from Apparence → Hero d'accueil: a design (style) plus texts in French and Arabic,
 * two buttons, the photos to show (best sellers, new products, chosen products, a category or your own image),
 * colours, height and animation. "classic" keeps the original hero (banners carousel or default hero).
 *
 * Every photo shown comes from the real catalogue or from an image uploaded by the owner: nothing is invented.
 */
final class HeroStudio
{
    public const STYLES = ['classic', 'gallery', 'wall', 'editorial', 'spotlight', 'mosaic', 'gifts', 'slides', 'business'];
    public const SOURCES = ['best', 'new', 'featured', 'promo', 'picked', 'category'];
    public const TONES = ['dark', 'light', 'gold', 'custom'];
    public const HEIGHTS = ['compact', 'normal', 'tall'];
    public const TEXTS = ['eyebrow', 'title', 'subtitle', 'btn1_label', 'btn2_label', 'points'];
    public const MAX_PICKED = 8;

    /** Style shown now: the saved one, or ?hero_preview=… for a logged-in staff member (preview in the back office). */
    public static function style(): string
    {
        $preview = (string) ($_GET['hero_preview'] ?? '');
        if ($preview !== '' && in_array($preview, self::STYLES, true) && Auth::user() !== null) {
            return $preview;
        }
        if ($preview === 'theme' && Auth::user() !== null) {
            $s = (string) (Theme::current()['hero'] ?? 'classic');
            return in_array($s, self::STYLES, true) ? $s : 'classic';
        }
        if (ThemeHomes::heroFollowsTheme()) {
            $s = (string) (Theme::current()['hero'] ?? 'classic'); // v3.0: the hero designed by the theme
            return in_array($s, self::STYLES, true) ? $s : 'classic';
        }
        $s = (string) setting('hero_style', 'theme');
        return in_array($s, self::STYLES, true) ? $s : 'classic';
    }

    /**
     * Everything the hero needs, in the visitor's language (Arabic falls back to French, then to the defaults).
     *
     * @return array<string,mixed>
     */
    public static function config(): array
    {
        $ar = locale() === 'ar';
        $t = function (string $k, string $default) use ($ar): string {
            $v = $ar ? trim((string) setting('hero_' . $k . '_ar', '')) : '';
            if ($v === '') {
                $v = trim((string) setting('hero_' . $k, ''));
                if ($ar && $v !== '') {
                    $v = ''; // French text on the Arabic site: use the Arabic default instead
                }
            }
            return $v !== '' ? $v : $default;
        };
        $router = app()->router();
        $create = $router->has('builder.index') ? route('builder.index') : route('shop.index');
        $tone = (string) setting('hero_tone', 'dark');
        $themeColours = ThemeHomes::heroFollowsTheme(); // v3.0: the theme also gives the hero its colours
        $height = (string) setting('hero_height', 'normal');
        $points = array_values(array_filter(array_map('trim', preg_split('/\R/u', $t('points', __('hero.default_points'))) ?: [])));
        return [
            'style' => self::style(),
            'eyebrow' => $t('eyebrow', __('hero.default_eyebrow', ['brand' => brand()])),
            'title' => $t('title', __('hero.default_title')),
            'subtitle' => $t('subtitle', __('hero.default_subtitle')),
            'btn1_label' => $t('btn1_label', __('home.cta_create')),
            'btn1_url' => self::safeUrl((string) setting('hero_btn1_url', '')) ?: $create,
            'btn2_label' => $t('btn2_label', __('home.cta_shop')),
            'btn2_url' => self::safeUrl((string) setting('hero_btn2_url', '')) ?: route('shop.index'),
            'points' => array_slice($points, 0, 3),
            'tone' => $themeColours ? 'custom' : (in_array($tone, self::TONES, true) ? $tone : 'dark'),
            'bg' => $themeColours ? ThemeHomes::heroBg() : (self::color((string) setting('hero_bg', '')) ?? '#1b1916'),
            'accent' => $themeColours ? ThemeHomes::heroAccent() : self::color((string) setting('hero_accent', '')),
            'height' => in_array($height, self::HEIGHTS, true) ? $height : 'normal',
            'align' => setting('hero_align', 'start') === 'center' ? 'center' : 'start',
            'image' => (string) setting('hero_image', ''),
            'image_mobile' => (string) setting('hero_image_mobile', ''),
            'overlay' => max(0, min(85, (int) setting('hero_overlay', 45))),
            'animate' => (bool) setting('hero_animate', true),
            'show_rating' => (bool) setting('hero_show_rating', true),
            'show_search' => (bool) setting('hero_show_search', false),
            'rating' => CatalogService::reviewStats(),
        ];
    }

    /** Title with *word* shown in the accent colour (italic). Everything else is escaped. */
    public static function titleHtml(string $title): string
    {
        $safe = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return (string) preg_replace('/\*([^*\n]{1,80})\*/u', '<em>$1</em>', $safe);
    }

    /** Title without the * marks (for alt texts, previews). */
    public static function plainTitle(string $title): string
    {
        return str_replace('*', '', $title);
    }

    /**
     * Products whose photos the hero shows (only products with a photo).
     *
     * @return list<array<string,mixed>>
     */
    public static function products(int $limit = 6): array
    {
        $source = (string) setting('hero_source', 'best');
        try {
            $rows = match ($source) {
                'picked' => CatalogService::byIds(self::pickedIds()),
                'new' => CatalogService::byFlag('new', $limit * 2, 'newest'),
                'featured' => CatalogService::byFlag('featured', $limit * 2),
                'promo' => CatalogService::byFlag('promo', $limit * 2),
                'category' => self::categoryProducts((int) setting('hero_category', 0), $limit * 2),
                default => CatalogService::byFlag('best_seller', $limit * 2),
            };
            if (count(array_filter($rows, fn ($p) => !empty($p['main_image']))) < 3 && $source !== 'picked') {
                // not enough photos in that list: complete with the most recent products
                $rows = array_merge($rows, CatalogService::listing(['sort' => 'newest'], $limit * 2, 1)->items);
            }
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($rows as $p) {
            if (empty($p['main_image']) || isset($seen[(int) $p['id']])) {
                continue;
            }
            $seen[(int) $p['id']] = true;
            $out[] = $p;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /** @return list<int> */
    public static function pickedIds(): array
    {
        $ids = array_map('intval', explode(',', (string) setting('hero_products', '')));
        return array_slice(array_values(array_unique(array_filter($ids, fn ($i) => $i > 0))), 0, self::MAX_PICKED);
    }

    /** @return list<array<string,mixed>> featured categories with a picture (mosaic style) */
    public static function categories(int $limit = 4): array
    {
        $all = CatalogService::categories(true);
        if (count($all) < $limit) {
            $all = array_merge($all, CatalogService::categories(false));
        }
        $out = [];
        $seen = [];
        foreach ($all as $c) {
            if ((int) $c['product_count'] === 0 || isset($seen[(int) $c['id']])) {
                continue;
            }
            $seen[(int) $c['id']] = true;
            if (empty($c['image'])) {
                $c['image'] = (string) \App\Core\Database::instance()->value(
                    "SELECT pi.path FROM products p JOIN product_images pi ON pi.product_id = p.id WHERE p.category_id = ? AND p.is_active = 1 AND p.deleted_at IS NULL ORDER BY p.is_featured DESC, pi.sort_order, pi.id LIMIT 1",
                    [(int) $c['id']]
                );
            }
            if ($c['image'] === '') {
                continue;
            }
            $out[] = $c;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /** Only site-relative links (/shop, /p/…), the shop's own domain, https links, WhatsApp, phone and e-mail. */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#^/(?!/)#', $url) || preg_match('#^(https://|mailto:|tel:)#i', $url)) {
            return mb_substr($url, 0, 500);
        }
        return '';
    }

    public static function color(string $v): ?string
    {
        $v = strtolower(trim($v));
        return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : null;
    }

    /** Text colour readable on a background colour (custom tone). */
    public static function inkFor(string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x') ?: [0, 0, 0];
        $lum = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
        return $lum > 0.6 ? 'light' : 'dark';
    }

    /** @return list<array<string,mixed>> */
    private static function categoryProducts(int $categoryId, int $limit): array
    {
        $slug = $categoryId > 0 ? (string) \App\Core\Database::instance()->value('SELECT slug FROM categories WHERE id = ?', [$categoryId]) : '';
        return $slug !== '' ? CatalogService::listing(['category' => $slug, 'sort' => 'featured'], $limit, 1)->items : [];
    }
}
