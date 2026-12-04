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
        // v2.6
        'countdown' => false,
        'recent_sales' => false,
        'coupon_tab' => false,
        'store_hours' => false,
        'call_button' => false,
        'cart_reminder' => false,
        'reading_progress' => true,
    ];

    /** Days of the week (ISO-8601: 1 = Monday … 7 = Sunday). */
    public const DAYS = [1, 2, 3, 4, 5, 6, 7];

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

    /** Text of a widget setting in the visitor's language (Arabic falls back to French). */
    public static function text(string $key): string
    {
        $ar = trim((string) setting('widget_' . $key . '_ar', ''));
        return locale() === 'ar' && $ar !== '' ? $ar : trim((string) setting('widget_' . $key, ''));
    }

    /**
     * Countdown bar: shown only between now and its end date, with a text.
     *
     * @return array{text:string,end:int,link:string}|null
     */
    public static function countdown(?int $now = null): ?array
    {
        $text = self::text('countdown_text');
        $end = self::parseDateTime((string) setting('widget_countdown_end', ''));
        $now ??= time();
        if ($text === '' || $end === null || $end <= $now) {
            return null;
        }
        $link = trim((string) setting('widget_countdown_link', ''));
        return ['text' => $text, 'end' => $end, 'link' => preg_match('#^(/[^/\\\\]|/$|https://)#', $link) ? $link : ''];
    }

    /** "2026-12-24T23:59" or "2026-12-24 23:59" in the shop's time zone → timestamp. */
    public static function parseDateTime(string $value): ?int
    {
        $value = str_replace('T', ' ', trim($value));
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value);
        return $d !== false && $d->format('Y-m-d H:i') === $value ? $d->getTimestamp() : null;
    }

    /**
     * Real recent orders for the "recent purchases" notice: product (active, with its public photo), city, time.
     * No name, e-mail, phone or customer photo is ever used. Cancelled and returned orders are left out.
     *
     * @return list<array{title:string,url:string,image:string,city:string,ago:string}>
     */
    public static function recentSales(int $limit = 6): array
    {
        $days = max(1, min(30, (int) setting('widget_recent_sales_days', 7)));
        try {
            $rows = \App\Core\Database::instance()->fetchAll(
                "SELECT o.id, o.shipping_city, o.placed_at, p.id AS product_id, p.slug, p.main_image
                   FROM orders o
                   JOIN order_items oi ON oi.order_id = o.id
                   JOIN products p ON p.id = oi.product_id AND p.is_active = 1 AND p.deleted_at IS NULL
                  WHERE o.placed_at >= ? AND o.status NOT IN ('cancelled', 'returned')
                  ORDER BY o.placed_at DESC, oi.id
                  LIMIT 60",
                [date('Y-m-d H:i:s', time() - $days * 86400)]
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        $seen = [];
        $titles = [];
        foreach ($rows as $r) {
            if (isset($seen[(int) $r['id']])) {
                continue;
            }
            $seen[(int) $r['id']] = true;
            $titles[] = (int) $r['product_id'];
            $out[] = $r;
            if (count($out) >= $limit) {
                break;
            }
        }
        if ($out === []) {
            return [];
        }
        $products = [];
        foreach (\App\Services\CatalogService::byIds(array_values(array_unique($titles))) as $p) {
            $products[(int) $p['id']] = $p;
        }
        $list = [];
        foreach ($out as $r) {
            $p = $products[(int) $r['product_id']] ?? null;
            if ($p === null) {
                continue;
            }
            $city = trim((string) $r['shipping_city']);
            $list[] = [
                'title' => (string) $p['title'],
                'url' => url('product/' . $p['slug']),
                'image' => !empty($p['main_image']) ? upload_url((string) $p['main_image']) : '',
                'city' => $city !== '' ? mb_convert_case(mb_substr($city, 0, 40), MB_CASE_TITLE) : '',
                'ago' => self::ago((string) $r['placed_at']),
            ];
        }
        return $list;
    }

    /** "il y a 5 min", "il y a 3 h", "il y a 2 j". */
    public static function ago(string $datetime, ?int $now = null): string
    {
        $diff = max(0, ($now ?? time()) - (int) strtotime($datetime));
        return match (true) {
            $diff < 3600 => __('widgets.ago_min', ['n' => max(1, intdiv($diff, 60))]),
            $diff < 86400 => __('widgets.ago_hour', ['n' => intdiv($diff, 3600)]),
            default => __('widgets.ago_day', ['n' => intdiv($diff, 86400)]),
        };
    }

    /**
     * Coupon tab: the chosen coupon only while it can really be used by anyone (active, started, not ended, uses left,
     * not reserved to one customer).
     *
     * @return array{code:string,label:string,text:string,min:string,ends:string}|null
     */
    public static function coupon(): ?array
    {
        $code = strtoupper(trim((string) setting('widget_coupon_code', '')));
        if ($code === '') {
            return null;
        }
        try {
            $c = \App\Core\Database::instance()->fetch(
                'SELECT code, discount_type, discount_value, min_order_amount, ends_at FROM coupons
                  WHERE code = ? AND is_active = 1 AND customer_id IS NULL
                    AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at > NOW())
                    AND (usage_limit IS NULL OR used_count < usage_limit)',
                [$code]
            );
        } catch (\Throwable) {
            return null;
        }
        if ($c === null) {
            return null;
        }
        $label = match ((string) $c['discount_type']) {
            'percent' => '-' . rtrim(rtrim(number_format((float) $c['discount_value'], 2, ',', ''), '0'), ',') . ' %',
            'fixed' => '-' . money((string) $c['discount_value']),
            default => __('widgets.free_shipping_short'),
        };
        return [
            'code' => (string) $c['code'],
            'label' => $label,
            // no French text on the Arabic site: an empty Arabic text uses the default wording
            'text' => trim((string) setting(locale() === 'ar' ? 'widget_coupon_text_ar' : 'widget_coupon_text', '')),
            'min' => $c['min_order_amount'] !== null && (float) $c['min_order_amount'] > 0 ? money((string) $c['min_order_amount']) : '',
            'ends' => $c['ends_at'] !== null ? format_date((string) $c['ends_at']) : '',
        ];
    }

    /** @return list<int> opening days */
    public static function openDays(): array
    {
        $raw = (string) setting('widget_hours_days', '1,2,3,4,5,6');
        $days = array_values(array_intersect(self::DAYS, array_map('intval', explode(',', $raw))));
        return $days;
    }

    /**
     * Opening hours badge: open / closed now, with the closing time or the next opening.
     *
     * @return array{open:bool,text:string}|null
     */
    public static function storeHours(?\DateTimeImmutable $now = null): ?array
    {
        $open = (string) setting('widget_hours_open', '09:00');
        $close = (string) setting('widget_hours_close', '19:00');
        $days = self::openDays();
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $open) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $close) || $open >= $close || $days === []) {
            return null;
        }
        $now ??= new \DateTimeImmutable('now');
        $hm = $now->format('H:i');
        $today = (int) $now->format('N');
        if (in_array($today, $days, true) && $hm >= $open && $hm < $close) {
            return ['open' => true, 'text' => __('widgets.open_until', ['time' => $close])];
        }
        if (in_array($today, $days, true) && $hm < $open) {
            return ['open' => false, 'text' => __('widgets.opens_today', ['time' => $open])];
        }
        for ($i = 1; $i <= 7; $i++) {
            $d = $now->modify('+' . $i . ' day');
            if (in_array((int) $d->format('N'), $days, true)) {
                $when = $i === 1 ? __('widgets.tomorrow') : __('widgets.day_' . $d->format('N'));
                return ['open' => false, 'text' => __('widgets.opens_on', ['day' => $when, 'time' => $open])];
            }
        }
        return null;
    }

    /** Phone number for the call button (digits and +), empty when none is set. */
    public static function phone(): string
    {
        return preg_replace('/[^0-9+]/', '', (string) setting('company_phone', '')) ?? '';
    }
}
