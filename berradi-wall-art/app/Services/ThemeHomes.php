<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\PageBuilder\Layout;

/**
 * v3.0 structural themes: every theme comes with its own home page (which sections, in which order, with
 * which look) and its own hero design. The theme's home page is shown until the owner publishes their own
 * home page in the page builder (or always, when "use the theme's home page" is chosen).
 *
 * Every section is fed by the real catalogue (products, categories, collections, reviews, articles) and hides
 * itself when it has nothing to show: a theme never adds invented products, reviews or figures.
 */
final class ThemeHomes
{
    /** Home page designs, chosen by each theme (and selectable on their own in Apparence → Thème). */
    public const DESIGNS = ['store', 'market', 'gallery', 'magazine', 'luxe', 'modern', 'gifts', 'calm'];

    /** Hero colours of a theme: dark (main colour), soft (tinted background), accent. */
    public const HERO_TONES = ['primary', 'soft', 'accent'];

    /** @var array<string,array<string,mixed>> */
    private static array $cache = [];

    /**
     * Sections of a home design. Each entry: [block type, data, style]. Native "home_*" sections are the
     * original home sections; the others are page-builder blocks with theme-specific settings.
     *
     * @return list<array{0:string,1?:array<string,mixed>,2?:array<string,mixed>}>
     */
    public static function spec(string $design): array
    {
        $T = fn (string $fr, string $ar) => ['fr' => $fr, 'ar' => $ar];
        return match ($design) {
            'market' => [
                ['home_hero'],
                ['marquee', ['speed' => 'slow'], ['bg' => 'dark', 'pt' => 's', 'pb' => 's']],
                ['split_banner', ['height' => 's']],
                ['categories', ['title' => $T('Parcourez nos rayons', 'تصفح أقسامنا'), 'look' => 'tiles', 'count' => 12]],
                ['home_best'],
                ['home_offers'],
                ['recipients', ['title' => $T('Un cadeau pour qui ?', 'هدية لمن؟')], ['bg' => 'cream']],
                ['home_new'],
                ['home_custom'],
                ['reviews_carousel', [], ['bg' => 'cream']],
                ['home_faq'],
                ['home_newsletter'],
            ],
            'gallery' => [
                ['home_hero'],
                ['heading', ['eyebrow' => $T('La galerie', 'المعرض'), 'title' => $T('Des œuvres choisies pour vos murs', 'أعمال مختارة لجدرانكم'), 'size' => 'l', 'rule' => false], ['pt' => 'l', 'pb' => '0']],
                ['home_collections'],
                ['home_new'],
                ['quote', [], ['pt' => 'xl', 'pb' => 'xl', 'width' => 'narrow']],
                ['home_best'],
                ['home_gallery'],
                ['divider', ['look' => 'fade'], ['pt' => '0', 'pb' => '0']],
                ['home_newsletter'],
            ],
            'magazine' => [
                ['home_hero'],
                ['heading', ['eyebrow' => $T('Notre atelier', 'ورشتنا'), 'title' => $T('Fait main, pensé pour vous', 'صنع يدوي، مصمم لكم'),
                    'subtitle' => $T('Chaque création est préparée et vérifiée dans notre atelier avant de partir chez vous.', 'كل قطعة تُحضَّر وتُراجع في ورشتنا قبل أن تصلكم.'), 'size' => 'l'], ['pt' => 'l', 'width' => 'narrow']],
                ['home_collections'],
                ['home_best'],
                ['steps', ['look' => 'circles'], ['bg' => 'cream']],
                ['home_custom'],
                ['blog_posts'],
                ['home_reviews'],
                ['home_faq'],
                ['home_newsletter'],
            ],
            'luxe' => [
                ['home_hero'],
                ['divider', ['look' => 'icon', 'icon' => 'gem', 'size' => 's'], ['pt' => 'l', 'pb' => '0']],
                ['home_collections'],
                ['products', ['title' => $T('Pièces d’exception', 'قطع استثنائية'), 'source' => 'best_seller', 'count' => 4], ['align' => 'center', 'pt' => 'l', 'pb' => 'l']],
                ['quote', [], ['bg' => 'dark', 'pt' => 'xl', 'pb' => 'xl', 'width' => 'narrow']],
                ['home_custom'],
                ['home_reviews'],
                ['home_newsletter'],
            ],
            'modern' => [
                ['home_hero'],
                ['trust_badges', ['look' => 'boxed'], ['pt' => 's', 'pb' => 's']],
                ['categories', ['title' => $T('Explorer', 'استكشف'), 'look' => 'tiles', 'count' => 8], ['align' => 'start']],
                ['tabbed_products', ['title' => $T('À découvrir', 'اكتشف')]],
                ['steps', ['look' => 'cards'], ['bg' => 'cream']],
                ['home_offers'],
                ['reviews_carousel'],
                ['home_faq'],
                ['home_newsletter'],
            ],
            'gifts' => [
                ['home_hero'],
                ['budget_links', [], ['pt' => 'l']],
                ['gift_finder', ['title' => $T('Le cadeau idéal en 3 clics', 'الهدية المثالية في 3 نقرات')]],
                ['home_gifts'],
                ['home_offers'],
                ['home_custom'],
                ['steps', ['look' => 'circles']],
                ['home_reviews'],
                ['home_newsletter'],
            ],
            'calm' => [
                ['home_hero'],
                ['home_trust'],
                ['category_grid', ['title' => $T('Nos univers', 'عوالمنا'), 'look' => 'cards', 'count' => 6], ['pt' => 'l']],
                ['home_best'],
                ['home_how'],
                ['home_gallery'],
                ['home_new'],
                ['home_newsletter'],
            ],
            default => array_map(fn ($t) => [$t], ['home_hero', 'home_trust', 'home_universes', 'home_gifts', 'home_custom', 'home_collections', 'home_best',
                'home_offers', 'home_new', 'home_categories', 'home_how', 'home_reviews', 'home_gallery', 'home_faq', 'home_newsletter']),
        };
    }

    /**
     * Home page layout of a design (same structure as a page-builder layout, with stable section ids).
     *
     * @return array<string,mixed>
     */
    public static function layout(string $design): array
    {
        $design = in_array($design, self::DESIGNS, true) ? $design : 'store';
        if (isset(self::$cache[$design])) {
            return self::$cache[$design];
        }
        $sections = [];
        foreach (self::spec($design) as $i => $entry) {
            $s = Layout::newSection($entry[0]);
            $s['id'] = 't' . substr(md5($design . ':' . $i . ':' . $entry[0]), 0, 10);
            $s['data'] = array_replace($s['data'], $entry[1] ?? []);
            $s['style'] = array_replace($s['style'], $entry[2] ?? []);
            $sections[] = $s;
        }
        return self::$cache[$design] = ['v' => 1, 'theme' => $design, 'sections' => $sections];
    }

    /** Home design of the active theme (or of the theme being previewed). */
    public static function currentDesign(): string
    {
        $d = (string) (Theme::current()['home'] ?? 'store');
        return in_array($d, self::DESIGNS, true) ? $d : 'store';
    }

    /**
     * Should the visitor see the theme's home page instead of the page-builder one?
     * "auto" (default): the theme's home until a builder home page is published; "theme": always the theme's.
     */
    public static function useTheme(bool $hasPublished): bool
    {
        if (Theme::previewing() !== null) {
            return true; // a staff member previews a theme: show it as designed
        }
        return !$hasPublished || setting('home_source', 'auto') === 'theme';
    }

    /** Does the hero follow the theme (design and colours)? */
    public static function heroFollowsTheme(): bool
    {
        if (Theme::previewing() !== null) {
            return true;
        }
        $s = (string) setting('hero_style', 'theme');
        return $s === '' || $s === 'theme';
    }

    /** Hero accent (titles, main button) readable on the theme's hero background; null = the theme accent. */
    public static function heroAccent(?array $t = null): ?string
    {
        $t ??= Theme::current();
        return ($t['hero_tone'] ?? 'primary') === 'accent' ? $t['primary'] : null;
    }

    /** Hero background colour for the active theme. */
    public static function heroBg(?array $t = null): string
    {
        $t ??= Theme::current();
        return match ($t['hero_tone'] ?? 'primary') {
            'soft' => Theme::mix($t['accent'], $t['bg'], .86),
            'accent' => Theme::mix($t['accent'], '#000000', .12),
            default => $t['primary'],
        };
    }
}
