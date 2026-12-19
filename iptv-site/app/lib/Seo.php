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
        $title = $p['title'] === $site || $p['title'] === '' ? ((string) setting('seo_title') ?: $site . ' — ' . setting('tagline')) : $p['title'] . ' | ' . $site;
        $desc  = $p['description'] !== '' ? $p['description'] : (string) setting('seo_description');
        $base  = base_path();
        $path  = '/' . ltrim(substr((string) $p['path'], strlen($base)), '/');
        $canon = abs_url($path === '/' ? '' : ltrim($path, '/'));
        $img   = abs_url($p['image'] ?: (string) setting('og_image', 'assets/img/og-image.png'));
        $h     = [];
        $h[]   = '<title>' . e($title) . '</title>';
        $h[]   = '<meta name="description" content="' . e(mb_substr($desc, 0, 300)) . '">';
        $h[]   = '<meta name="robots" content="' . e($p['robots']) . '">';
        if ($p['robots'] !== 'noindex,nofollow') {
            $h[] = '<link rel="canonical" href="' . e($canon) . '">';
        }
        if ($kw = (string) setting('seo_keywords')) {
            $h[] = '<meta name="keywords" content="' . e($kw) . '">';
        }
        foreach (['og:type' => $p['type'], 'og:site_name' => $site, 'og:title' => $title, 'og:description' => $desc, 'og:url' => $canon, 'og:image' => $img] as $k => $v) {
            $h[] = '<meta property="' . $k . '" content="' . e($v) . '">';
        }
        foreach (['twitter:card' => 'summary_large_image', 'twitter:title' => $title, 'twitter:description' => $desc, 'twitter:image' => $img] as $k => $v) {
            $h[] = '<meta name="' . $k . '" content="' . e($v) . '">';
        }
        if ($gv = (string) setting('google_verify')) {
            $h[] = '<meta name="google-site-verification" content="' . e($gv) . '">';
        }
        $graph = array_merge([[
            '@type' => 'Organization', '@id' => abs_url('#org'), 'name' => $site, 'url' => abs_url(''),
            'logo' => abs_url((string) setting('logo_path') ?: 'assets/img/logo.svg'),
        ] + (setting('support_email') ? ['contactPoint' => ['@type' => 'ContactPoint', 'email' => setting('support_email'), 'contactType' => 'customer support']] : []), [
            '@type' => 'WebSite', '@id' => abs_url('#website'), 'name' => $site, 'url' => abs_url(''), 'publisher' => ['@id' => abs_url('#org')],
        ]], self::$schema);
        $h[] = '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
        return implode("\n    ", $h);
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
