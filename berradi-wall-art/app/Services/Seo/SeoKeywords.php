<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Core\Database;
use App\Helpers\Str;

/**
 * v3.2 focus keyword per product (French and Arabic): the owner names the search the product should rank for and
 * every place Google reads is checked against the real texts of the product — title shown in Google, start of that
 * title, meta description, address (URL), page title (H1), opening of the description, length of the description,
 * keyword density and image alt texts. Read-only on the catalogue; only the keyword itself is stored.
 */
final class SeoKeywords
{
    public const CHECKS = ['in_seo_title', 'title_start', 'in_meta', 'in_url', 'in_h1', 'in_intro', 'length', 'density', 'in_alt', 'title_length', 'meta_length'];

    public static function normalize(string $kw): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $kw) ?? ''), 0, 100);
    }

    private static function has(string $haystack, string $kw): bool
    {
        $h = mb_strtolower(strip_tags(html_entity_decode($haystack, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return $kw !== '' && str_contains(self::fold($h), self::fold(mb_strtolower($kw)));
    }

    /** accents and Arabic diacritics do not matter for the comparison */
    private static function fold(string $s): string
    {
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $s) ?? $s;
        $t = class_exists(\Normalizer::class) ? \Normalizer::normalize($s, \Normalizer::FORM_D) : $s;
        return preg_replace('/\p{Mn}+/u', '', (string) $t) ?? $s;
    }

    /**
     * @param array<string,mixed> $p product fields in the language checked (title, slug, seo_title, seo_description, short_description, description)
     * @param list<string> $alts image alt texts
     * @return array{score:int,checks:array<string,bool>,words:int,density:float}
     */
    public static function analyse(array $p, string $kw, array $alts, bool $checkUrl = true): array
    {
        $kw = self::normalize($kw);
        $seoTitle = trim((string) ($p['seo_title'] ?? '')) !== '' ? (string) $p['seo_title'] : (string) ($p['title'] ?? '');
        $meta = trim((string) ($p['seo_description'] ?? '')) !== '' ? (string) $p['seo_description'] : (string) ($p['short_description'] ?? '');
        $body = trim(strip_tags((string) ($p['short_description'] ?? '') . ' ' . (string) ($p['description'] ?? '')));
        $words = $body === '' ? 0 : count(preg_split('/\s+/u', $body) ?: []);
        $kwWords = max(1, count(preg_split('/\s+/u', $kw) ?: []));
        $hits = $kw === '' ? 0 : substr_count(self::fold(mb_strtolower($body)), self::fold(mb_strtolower($kw)));
        $density = $words > 0 ? round($hits * $kwWords * 100 / $words, 1) : 0.0;
        $intro = mb_substr($body, 0, 160);
        $tl = mb_strlen($seoTitle);
        $ml = mb_strlen($meta);
        $checks = [
            'in_seo_title' => self::has($seoTitle, $kw),
            'title_start' => $kw !== '' && str_starts_with(self::fold(mb_strtolower(trim($seoTitle))), self::fold(mb_strtolower($kw))),
            'in_meta' => self::has($meta, $kw),
            'in_url' => $checkUrl ? str_contains((string) ($p['slug'] ?? ''), Str::slug($kw)) && Str::slug($kw) !== '' : true,
            'in_h1' => self::has((string) ($p['title'] ?? ''), $kw),
            'in_intro' => self::has($intro, $kw),
            'length' => $words >= 100,
            'density' => $density >= 0.5 && $density <= 3.0,
            'in_alt' => array_filter($alts, fn ($a) => self::has((string) $a, $kw)) !== [],
            'title_length' => $tl >= 30 && $tl <= 60,
            'meta_length' => $ml >= 120 && $ml <= 160,
        ];
        if ($kw === '') {
            $checks = array_map(fn () => false, $checks);
        }
        return ['score' => (int) round(count(array_filter($checks)) * 100 / count($checks)), 'checks' => $checks, 'words' => $words, 'density' => $density];
    }

    /** @return list<array<string,mixed>> every active product with its keyword and analysis in this language */
    public static function report(string $locale = 'fr'): array
    {
        $locale = $locale === 'ar' ? 'ar' : 'fr';
        $db = Database::instance();
        $kws = [];
        try {
            foreach ($db->fetchAll('SELECT product_id, keyword FROM seo_keywords WHERE locale = ?', [$locale]) as $k) {
                $kws[(int) $k['product_id']] = (string) $k['keyword'];
            }
        } catch (\Throwable) {
            $kws = [];
        }
        $ar = [];
        if ($locale === 'ar') {
            foreach ($db->fetchAll("SELECT entity_id, field, value FROM translations WHERE locale = 'ar' AND entity_type = 'product'") as $t) {
                $ar[(int) $t['entity_id']][$t['field']] = $t['value'];
            }
        }
        $alts = [];
        foreach ($db->fetchAll("SELECT product_id, alt FROM product_images WHERE alt IS NOT NULL AND alt <> ''") as $i) {
            $alts[(int) $i['product_id']][] = (string) $i['alt'];
        }
        $out = [];
        foreach ($db->fetchAll('SELECT id, title, slug, seo_title, seo_description, short_description, description FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY title') as $p) {
            $id = (int) $p['id'];
            $fields = $locale === 'ar'
                ? ['title' => $ar[$id]['title'] ?? '', 'slug' => $p['slug'], 'seo_title' => $ar[$id]['seo_title'] ?? '', 'seo_description' => $ar[$id]['seo_description'] ?? '',
                    'short_description' => $ar[$id]['short_description'] ?? '', 'description' => $ar[$id]['description'] ?? '']
                : $p;
            $kw = $kws[$id] ?? '';
            $out[] = ['id' => $id, 'title' => (string) $p['title'], 'keyword' => $kw] + ($kw !== '' ? self::analyse($fields, $kw, $alts[$id] ?? [], $locale === 'fr') : ['score' => null, 'checks' => [], 'words' => 0, 'density' => 0.0]);
        }
        usort($out, fn ($a, $b) => [$a['keyword'] === '' ? 1 : 0, $a['score'] ?? 0, $a['title']] <=> [$b['keyword'] === '' ? 1 : 0, $b['score'] ?? 0, $b['title']]);
        return $out;
    }

    /** @param array<int,string> $keywords product id => keyword ('' removes it) */
    public static function save(array $keywords, string $locale): int
    {
        $locale = $locale === 'ar' ? 'ar' : 'fr';
        $db = Database::instance();
        $n = 0;
        foreach ($keywords as $id => $kw) {
            $id = (int) $id;
            $kw = self::normalize((string) $kw);
            if ($id <= 0 || $db->value('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL', [$id]) === null) {
                continue;
            }
            if ($kw === '') {
                $db->query('DELETE FROM seo_keywords WHERE product_id = ? AND locale = ?', [$id, $locale]);
            } else {
                $db->query('INSERT INTO seo_keywords (product_id, locale, keyword) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE keyword = VALUES(keyword)', [$id, $locale, $kw]);
            }
            $n++;
        }
        return $n;
    }
}
