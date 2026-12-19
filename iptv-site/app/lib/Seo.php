<?php
declare(strict_types=1);

namespace App;

/** Per-page SEO: title, description, canonical, robots, Open Graph, Twitter, JSON-LD. */
final class Seo
{
    private static array $page = [];
    private static array $schema = [];

    public static function set(string $title, string $description = '', array $opts = []): void
    {
        self::$page = array_merge(['title' => $title, 'description' => $description, 'path' => strtok($_SERVER['REQUEST_URI'] ?? '/', '?'), 'robots' => 'index,follow', 'type' => 'website', 'image' => ''], $opts);
    }

    public static function reset(): void
    {
        self::$page   = [];
        self::$schema = [];
    }

    /** Admin overrides for built-in pages (Titles & Meta), keyed by path such as "/pricing". */
    public static function routeOverrides(): array
    {
        $o = json_decode((string) setting('route_seo', ''), true);
        return is_array($o) ? $o : [];
    }

    public static function title(): string
    {
        return (string) (self::$page['title'] ?? '');
    }

    public static function noindex(string $title): void
    {
        self::set($title, '', ['robots' => 'noindex,nofollow']);
    }

    public static function schema(array $data): void
    {
        self::$schema[] = $data;
    }

    public static function head(): string
    {
        $site  = (string) setting('site_name');
        $p     = self::$page ?: ['title' => $site, 'description' => '', 'path' => '/', 'robots' => 'index,follow', 'type' => 'website', 'image' => ''];
        $base  = base_path();
        $path  = '/' . trim(substr((string) $p['path'], strlen($base)), '/');
        $ov    = self::routeOverrides()[$path] ?? null;
        if (is_array($ov) && !str_contains((string) $p['robots'], 'noindex,nofollow')) {
            $p['title']       = trim((string) ($ov['title'] ?? '')) !== '' ? (string) $ov['title'] : $p['title'];
            $p['description'] = trim((string) ($ov['description'] ?? '')) !== '' ? (string) $ov['description'] : $p['description'];
            $p['image']       = trim((string) ($ov['image'] ?? '')) !== '' ? (string) $ov['image'] : $p['image'];
            if (!empty($ov['noindex'])) {
                $p['robots'] = 'noindex,follow';
            }
        }
        $sep   = (string) setting('seo_sep', '|');
        $title = $p['title'] === $site || $p['title'] === '' ? ((string) setting('seo_title') ?: $site . ' — ' . setting('tagline')) : str_replace(['%title%', '%sep%', '%site%'], [$p['title'], $sep, $site], (string) setting('seo_title_tpl', '%title% %sep% %site%'));
        $title = trim((string) preg_replace('/\s+/', ' ', $title));
        $desc  = $p['description'] !== '' ? $p['description'] : (string) setting('seo_description');
        $canon = abs_url($path === '/' ? '' : ltrim($path, '/'));
        $img   = abs_url($p['image'] ?: (string) setting('og_image', 'assets/img/og-image.png'));
        $index = !str_contains((string) $p['robots'], 'noindex');
        $h     = [];
        $h[]   = '<title>' . e($title) . '</title>';
        $h[]   = '<meta name="description" content="' . e(mb_substr($desc, 0, 300)) . '">';
        $h[]   = '<meta name="robots" content="' . e($p['robots'] . ($index ? ', max-snippet:-1, max-image-preview:large, max-video-preview:-1' : '')) . '">';
        if ($index) {
            $h[] = '<link rel="canonical" href="' . e($canon) . '">';
        }
        if ($kw = (string) setting('seo_keywords')) {
            $h[] = '<meta name="keywords" content="' . e($kw) . '">';
        }
        foreach (['og:locale' => (string) setting('seo_locale', 'en_US'), 'og:type' => $p['type'], 'og:site_name' => $site, 'og:title' => $title, 'og:description' => $desc, 'og:url' => $canon, 'og:image' => $img] as $k => $v) {
            $h[] = '<meta property="' . $k . '" content="' . e($v) . '">';
        }
        foreach (array_filter(['twitter:card' => 'summary_large_image', 'twitter:site' => (string) setting('seo_twitter'), 'twitter:title' => $title, 'twitter:description' => $desc, 'twitter:image' => $img]) as $k => $v) {
            $h[] = '<meta name="' . $k . '" content="' . e($v) . '">';
        }
        $verify = ['google-site-verification' => setting('google_verify'), 'msvalidate.01' => setting('bing_verify') ?: setting('bing_auth_code'), 'yandex-verification' => setting('yandex_verify'), 'p:domain_verify' => setting('pinterest_verify'), 'baidu-site-verification' => setting('baidu_verify')];
        foreach ($verify as $name => $code) {
            if ((string) $code !== '' && preg_match('/^[A-Za-z0-9_\-.=:]{4,120}$/', (string) $code)) {
                $h[] = '<meta name="' . $name . '" content="' . e($code) . '">';
            }
        }
        foreach (preg_split('/\s+/', (string) setting('opt_preconnect', '')) as $pc) {
            if (preg_match('#^https://[a-z0-9.-]+$#i', $pc)) {
                $h[] = '<link rel="preconnect" href="' . e($pc) . '" crossorigin>';
            }
        }
        if (setting('pwa_on', '0') === '1') {
            $h[] = '<link rel="manifest" href="' . e(url('manifest.webmanifest')) . '">';
        }
        $graph = array_merge([[
            '@type' => 'Organization', '@id' => abs_url('#org'), 'name' => $site, 'url' => abs_url(''),
            'logo' => abs_url((string) setting('logo_path') ?: 'assets/img/logo.svg'),
        ] + (($same = self::sameAs()) ? ['sameAs' => $same] : []) + (setting('support_email') ? ['contactPoint' => ['@type' => 'ContactPoint', 'email' => setting('support_email'), 'contactType' => 'customer support']] : []), [
            '@type' => 'WebSite', '@id' => abs_url('#website'), 'name' => $site, 'url' => abs_url(''), 'publisher' => ['@id' => abs_url('#org')],
        ]], self::$schema);
        $h[] = '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
        return implode("\n    ", $h);
    }

    /** Social profile URLs for Organization schema. */
    public static function sameAs(): array
    {
        $out = [];
        foreach (['social_facebook', 'social_instagram', 'social_x', 'social_youtube', 'social_tiktok', 'telegram_url'] as $k) {
            $v = (string) setting($k);
            if (preg_match('#^https://#', $v)) {
                $out[] = $v;
            }
        }
        return $out;
    }

    /** Breadcrumb JSON-LD helper. */
    public static function breadcrumbs(array $items): void
    {
        $list = [];
        $i    = 1;
        foreach ($items as $name => $path) {
            $list[] = ['@type' => 'ListItem', 'position' => $i++, 'name' => $name, 'item' => abs_url($path)];
        }
        self::schema(['@type' => 'BreadcrumbList', 'itemListElement' => $list]);
    }
}
