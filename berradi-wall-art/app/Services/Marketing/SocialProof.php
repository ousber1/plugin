<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;
use App\Services\CatalogService;

/**
 * "Achats récents" notices (Marketing → Achats récents): website orders and sales the shop made outside the website
 * (WhatsApp, shop, phone, social networks, fairs) entered by the team with their real date. Only real sales: an entry
 * cannot be dated in the future and the notice shows its real age and, for entries, where the sale was made.
 * Never a customer name, e-mail, phone or photo.
 */
final class SocialProof
{
    public const CHANNELS = ['whatsapp', 'shop', 'phone', 'instagram', 'facebook', 'fair', 'other'];
    public const SOURCES = ['both', 'orders', 'manual'];
    public const PAGES = ['all', 'shop', 'product'];
    public const SIDES = ['start', 'end'];

    /** setting => [default, min, max] */
    public const TIMING = [
        'sp_first_delay' => [9, 2, 60],
        'sp_show' => [7, 3, 20],
        'sp_gap' => [18, 5, 300],
        'sp_max' => [3, 1, 10],
    ];

    /** setting => default */
    public const FLAGS = [
        'sp_show_image' => true,
        'sp_show_city' => true,
        'sp_show_time' => true,
        'sp_show_channel' => true,
        'sp_mobile' => true,
    ];

    public static function source(): string
    {
        $v = (string) setting('sp_source', 'both');
        return in_array($v, self::SOURCES, true) ? $v : 'both';
    }

    public static function pages(): string
    {
        $v = (string) setting('sp_pages', 'all');
        return in_array($v, self::PAGES, true) ? $v : 'all';
    }

    public static function side(): string
    {
        $v = (string) setting('sp_position', 'start');
        return in_array($v, self::SIDES, true) ? $v : 'start';
    }

    public static function days(): int
    {
        return max(1, min(30, (int) setting('widget_recent_sales_days', 7)));
    }

    public static function timing(string $key): int
    {
        [$def, $min, $max] = self::TIMING[$key];
        $v = setting($key, null);
        return $v === null || $v === '' ? $def : max($min, min($max, (int) $v));
    }

    public static function flag(string $key): bool
    {
        $v = setting($key, null);
        return $v === null || $v === '' ? self::FLAGS[$key] : in_array($v, [true, 1, '1', 'true'], true);
    }

    /** Line above the product name; ":city" is replaced by the city. Empty setting = default wording. */
    public static function template(bool $withCity): string
    {
        $key = $withCity ? 'sp_text_city' : 'sp_text_nocity';
        $own = trim((string) setting(locale() === 'ar' ? $key . '_ar' : $key, ''));
        if ($own !== '' && (!$withCity || str_contains($own, ':city'))) {
            return $own;
        }
        return __($withCity ? 'widgets.sale_city' : 'widgets.sale_nocity');
    }

    /** Is the notice allowed on this page (path without the base folder)? */
    public static function allowedOn(string $path): bool
    {
        $p = trim($path, '/');
        if (preg_match('#^(checkout|cart|account|order|login|register|password|admin)#', $p)) {
            return false;
        }
        return match (self::pages()) {
            'product' => str_starts_with($p, 'product/'),
            'shop' => $p === '' || (bool) preg_match('#^(product/|shop|collections|best-sellers|new-arrivals|offers|gifts-for|occasion|personalized-gifts|laser-engraving|wall-art)#', $p),
            default => true,
        };
    }

    /**
     * Notices to rotate, most recent first.
     *
     * @return list<array{title:string,url:string,image:string,city:string,ago:string,via:string}>
     */
    public static function notices(int $limit = 8, ?int $now = null): array
    {
        $now ??= time();
        $since = date('Y-m-d H:i:s', $now - self::days() * 86400);
        $until = date('Y-m-d H:i:s', $now);
        $db = Database::instance();
        $rows = [];
        try {
            if (self::source() !== 'manual') {
                $seen = [];
                foreach ($db->fetchAll(
                    "SELECT o.id, o.shipping_city AS city, o.placed_at AS sold_at, oi.product_id
                       FROM orders o JOIN order_items oi ON oi.order_id = o.id
                       JOIN products p ON p.id = oi.product_id AND p.is_active = 1 AND p.deleted_at IS NULL
                      WHERE o.placed_at >= ? AND o.placed_at <= ? AND o.status NOT IN ('cancelled', 'returned')
                      ORDER BY o.placed_at DESC, oi.id LIMIT 80",
                    [$since, $until]
                ) as $r) {
                    if (!isset($seen[(int) $r['id']])) {
                        $seen[(int) $r['id']] = true;
                        $rows[] = $r + ['channel' => ''];
                    }
                }
            }
            if (self::source() !== 'orders') {
                foreach ($db->fetchAll(
                    "SELECT e.city, e.sold_at, e.product_id, e.channel FROM social_proof_entries e
                       JOIN products p ON p.id = e.product_id AND p.is_active = 1 AND p.deleted_at IS NULL
                      WHERE e.is_active = 1 AND e.sold_at >= ? AND e.sold_at <= ? ORDER BY e.sold_at DESC LIMIT 80",
                    [$since, $until]
                ) as $r) {
                    $rows[] = $r;
                }
            }
        } catch (\Throwable) {
            return [];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $b['sold_at'], (string) $a['sold_at']));
        $rows = array_slice($rows, 0, $limit);
        if ($rows === []) {
            return [];
        }
        $products = [];
        foreach (CatalogService::byIds(array_values(array_unique(array_map(fn ($r) => (int) $r['product_id'], $rows)))) as $p) {
            $products[(int) $p['id']] = $p;
        }
        $showCity = self::flag('sp_show_city');
        $out = [];
        foreach ($rows as $r) {
            $p = $products[(int) $r['product_id']] ?? null;
            if ($p === null) {
                continue;
            }
            $city = $showCity ? trim((string) $r['city']) : '';
            $out[] = [
                'title' => (string) $p['title'],
                'url' => url('product/' . $p['slug']),
                'image' => self::flag('sp_show_image') && !empty($p['main_image']) ? upload_url((string) $p['main_image']) : '',
                'city' => $city !== '' ? mb_convert_case(mb_substr($city, 0, 40), MB_CASE_TITLE) : '',
                'ago' => self::flag('sp_show_time') ? Widgets::ago((string) $r['sold_at'], $now) : '',
                'via' => $r['channel'] !== '' && self::flag('sp_show_channel') ? __('widgets.via_' . $r['channel']) : '',
            ];
        }
        return $out;
    }

    /** Settings sent to the page script. @return array<string,int|bool> */
    public static function clientConfig(): array
    {
        return [
            'first' => self::timing('sp_first_delay'),
            'show' => self::timing('sp_show'),
            'gap' => self::timing('sp_gap'),
            'max' => self::timing('sp_max'),
        ];
    }
}
