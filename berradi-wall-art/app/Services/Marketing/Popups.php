<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;

/**
 * Marketing popups (Apparence → Popups). Picks the popups of the current page (at most one window / corner and
 * one bar, highest priority first); the browser decides when to show them (delay, scroll, exit intent) and how
 * often (storefront.js). Never shown on the cart, checkout, customer area or payment pages.
 */
final class Popups
{
    public const KINDS = ['promo', 'newsletter', 'announcement', 'whatsapp'];
    public const LAYOUTS = ['modal', 'corner', 'bar_bottom', 'bar_top'];
    public const TRIGGERS = ['load', 'delay', 'scroll', 'exit'];
    public const PAGES = ['all', 'home', 'product', 'shop', 'landing', 'custom'];
    public const DEVICES = ['all', 'desktop', 'mobile'];
    public const FREQUENCIES = ['always', 'session', 'days', 'once'];
    /** Paths where a popup would get in the way of buying or of private pages. */
    private const NEVER = ['/cart', '/checkout', '/account', '/admin', '/payment', '/order', '/track', '/builder', '/install', '/quote', '/invoice', '/artwork'];

    public static function pageType(string $path): string
    {
        $path = '/' . trim($path, '/');
        return match (true) {
            $path === '/' => 'home',
            str_starts_with($path, '/product/') => 'product',
            str_starts_with($path, '/p/') => 'landing',
            (bool) preg_match('#^/(shop|wall-art|personalized-gifts|laser-engraving|collections|best-sellers|new-arrivals|offers|gifts-for|occasion)(/|$)#', $path) => 'shop',
            default => 'other',
        };
    }

    public static function excluded(string $path): bool
    {
        $path = '/' . trim($path, '/');
        foreach (self::NEVER as $p) {
            if ($path === $p || str_starts_with($path, $p . '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Popups to send to this page, ready to display (texts in the visitor's language).
     *
     * @return list<array<string,mixed>>
     */
    public static function forPage(string $path, string $locale): array
    {
        if (self::excluded($path)) {
            return [];
        }
        try {
            $rows = Database::instance()->fetchAll(
                'SELECT p.*, c.code AS coupon_code FROM popups p
                 LEFT JOIN coupons c ON c.id = p.coupon_id AND c.is_active = 1
                      AND (c.starts_at IS NULL OR c.starts_at <= NOW()) AND (c.ends_at IS NULL OR c.ends_at >= NOW())
                      AND (c.usage_limit IS NULL OR c.used_count < c.usage_limit)
                 WHERE p.is_active = 1 AND (p.starts_at IS NULL OR p.starts_at <= NOW()) AND (p.ends_at IS NULL OR p.ends_at >= NOW())
                 ORDER BY p.priority DESC, p.id DESC'
            );
        } catch (\PDOException) {
            return []; // files updated, database update not run yet
        }
        $type = self::pageType($path);
        $norm = '/' . trim($path, '/');
        $window = null;
        $bar = null;
        foreach ($rows as $r) {
            $match = match ($r['pages']) {
                'all' => true,
                'custom' => ($r['page_path'] ?? '') !== '' && str_starts_with($norm, '/' . trim((string) $r['page_path'], '/')),
                default => $r['pages'] === $type,
            };
            if (!$match) {
                continue;
            }
            $isBar = str_starts_with((string) $r['layout'], 'bar_');
            if ($isBar && $bar === null) {
                $bar = $r;
            } elseif (!$isBar && $window === null) {
                $window = $r;
            }
        }
        return array_values(array_map(fn ($r) => self::present($r, $locale), array_filter([$window, $bar])));
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    public static function present(array $r, string $locale): array
    {
        $tr = function (string $field) use ($r, $locale): string {
            $ar = trim((string) ($r[$field . '_ar'] ?? ''));
            return $locale === 'ar' && $ar !== '' ? $ar : trim((string) ($r[$field] ?? ''));
        };
        $url = (string) ($r['button_url'] ?? '');
        if ($r['kind'] === 'whatsapp') {
            $url = whatsapp_link(null, $tr('body') !== '' ? $tr('body') : __('common.whatsapp_greeting'));
        }
        return [
            'id' => (int) $r['id'],
            'version' => substr(md5((string) ($r['updated_at'] ?? $r['created_at'])), 0, 8),
            'kind' => (string) $r['kind'],
            'layout' => (string) $r['layout'],
            'title' => $tr('title'),
            'body' => $tr('body'),
            'image' => (string) ($r['image'] ?? ''),
            'button' => $tr('button_text'),
            'url' => $url,
            'coupon' => (string) ($r['coupon_code'] ?? ''),
            'trigger' => (string) $r['trigger_type'],
            'value' => (int) $r['trigger_value'],
            'device' => (string) $r['device'],
            'frequency' => (string) $r['frequency'],
            'days' => max(1, (int) $r['frequency_days']),
        ];
    }

    /** Count a view / click / close (only for an active popup). */
    public static function record(int $id, string $event): bool
    {
        $col = ['view' => 'views', 'click' => 'clicks', 'close' => 'closes'][$event] ?? null;
        if ($col === null) {
            return false;
        }
        return Database::instance()->query("UPDATE popups SET {$col} = {$col} + 1, updated_at = updated_at WHERE id = ? AND is_active = 1", [$id])->rowCount() > 0;
    }
}
