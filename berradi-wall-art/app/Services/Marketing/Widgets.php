<?php

declare(strict_types=1);

namespace App\Services\Marketing;

/**
 * Site widgets (Apparence → Widgets): small tools shown on every page or on product / cart pages.
 * Stored as settings "widget_{key}".
 */
final class Widgets
{
    /** key => default (bool widgets) */
    public const TOGGLES = [
        'back_to_top' => true,
        'sticky_cart' => true,
        'whatsapp' => true,
        'social_float' => false,
        'recently_viewed' => true,
        'trust_payments' => true,
        'free_shipping_bar' => true,
        'share' => true,
    ];

    public const WHATSAPP_SIDES = ['end', 'start'];

    public static function on(string $key): bool
    {
        if (!array_key_exists($key, self::TOGGLES)) {
            return false;
        }
        $v = setting('widget_' . $key, null);
        return $v === null || $v === '' ? self::TOGGLES[$key] : in_array($v, [true, 1, '1', 'true'], true);
    }

    public static function whatsappSide(): string
    {
        $v = (string) setting('widget_whatsapp_side', 'end');
        return in_array($v, self::WHATSAPP_SIDES, true) ? $v : 'end';
    }

    /** Short label next to the WhatsApp button (empty = icon only). */
    public static function whatsappLabel(): string
    {
        $ar = trim((string) setting('widget_whatsapp_label_ar', ''));
        return locale() === 'ar' && $ar !== '' ? $ar : trim((string) setting('widget_whatsapp_label', ''));
    }

    /** @return array<string,string> network => url */
    public static function socials(): array
    {
        $out = [];
        foreach (['instagram', 'facebook', 'tiktok', 'youtube', 'pinterest'] as $n) {
            $u = trim((string) setting('social_' . $n, ''));
            if ($u !== '' && str_starts_with($u, 'https://')) {
                $out[$n] = $u;
            }
        }
        return $out;
    }

    /**
     * Products this visitor viewed recently (most recent first), active only.
     *
     * @return list<array<string,mixed>>
     */
    public static function recentlyViewed(?int $exceptId = null, int $limit = 8): array
    {
        $ids = array_reverse(array_map('intval', (array) \App\Core\Session::get('viewed_products', [])));
        $ids = array_values(array_filter($ids, fn ($i) => $i > 0 && $i !== $exceptId));
        return \App\Services\CatalogService::byIds(array_slice($ids, 0, $limit));
    }
}
