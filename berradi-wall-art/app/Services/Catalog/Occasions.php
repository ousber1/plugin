<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Core\Database;
use App\Services\TranslationService;

/**
 * v2.3 occasions & seasons (Fête des mères, Saint-Valentin, Ramadan, Aïd…): the owner gives the date of each
 * occasion (Marketing → Occasions & saisons). Islamic holidays move every year: their date is entered each year;
 * fixed dates (14 February…) can repeat every year automatically.
 *
 * From "countdown_days" before the date the shop shows a countdown strip, the occasion page shows the countdown
 * and the last day to order, and the products of the occasion show "order before … to receive it in time".
 * Last day to order = event date − (production days + longest delivery time).
 */
final class Occasions
{
    private static ?array $cache = null;

    /** @return list<array<string,mixed>> occasion tags with their date settings (translated) */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            $rows = Database::instance()->fetchAll(
                "SELECT id, slug, name, icon, is_active, event_date, yearly, countdown_days, intro FROM product_tags WHERE tag_type = 'occasion' ORDER BY sort_order, name"
            );
        } catch (\Throwable) {
            return self::$cache = []; // before the v2.3 update
        }
        return self::$cache = TranslationService::apply('product_tag', $rows, ['name', 'intro']);
    }

    public static function forget(): void
    {
        self::$cache = null;
    }

    /** Next date of the occasion (today or later), or null when no date is set or the date has passed. */
    public static function nextDate(array $o, ?\DateTimeImmutable $today = null): ?\DateTimeImmutable
    {
        if (empty($o['event_date'])) {
            return null;
        }
        $today ??= new \DateTimeImmutable('today');
        $d = new \DateTimeImmutable((string) $o['event_date']);
        if ((int) ($o['yearly'] ?? 0) === 1) {
            $guard = 0;
            while ($d < $today && $guard++ < 50) {
                $d = $d->modify('+1 year');
            }
        }
        return $d >= $today ? $d : null;
    }

    /** Last day to order so the parcel arrives before the date (null when already too late). */
    public static function deadline(\DateTimeImmutable $event, ?int $productionDays = null, ?\DateTimeImmutable $today = null): ?\DateTimeImmutable
    {
        $today ??= new \DateTimeImmutable('today');
        $days = ($productionDays ?? (int) setting('production_days', 3)) + (int) setting('shipping_max_days', 5);
        $last = $event->modify('-' . max(0, $days) . ' days');
        return $last >= $today ? $last : null;
    }

    /**
     * Occasion with its next date, last day to order and days left, when it is in its countdown period.
     *
     * @return array<string,mixed>|null
     */
    public static function state(array $o, ?int $productionDays = null): ?array
    {
        if ((int) ($o['is_active'] ?? 1) !== 1) {
            return null;
        }
        $date = self::nextDate($o);
        if ($date === null) {
            return null;
        }
        $today = new \DateTimeImmutable('today');
        $left = (int) $today->diff($date)->days;
        if ($left > max(1, (int) ($o['countdown_days'] ?? 30))) {
            return null;
        }
        $deadline = self::deadline($date, $productionDays);
        return [
            'id' => (int) $o['id'], 'slug' => (string) $o['slug'], 'name' => (string) $o['name'], 'icon' => $o['icon'] ?: 'calendar-heart',
            'intro' => (string) ($o['intro'] ?? ''), 'date' => $date, 'days_left' => $left, 'deadline' => $deadline,
            'deadline_days' => $deadline !== null ? (int) $today->diff($deadline)->days : null,
            'url' => route('shop.occasion', ['slug' => $o['slug']]),
        ];
    }

    /** The nearest occasion in its countdown period (shop-wide strip), or null. */
    public static function upcoming(): ?array
    {
        if (!(bool) setting('occasion_banner_enabled', true)) {
            return null;
        }
        $best = null;
        foreach (self::all() as $o) {
            $s = self::state($o);
            if ($s !== null && $s['deadline'] !== null && ($best === null || $s['date'] < $best['date'])) {
                $best = $s;
            }
        }
        return $best;
    }

    public static function forSlug(string $slug): ?array
    {
        foreach (self::all() as $o) {
            if ($o['slug'] === $slug) {
                return self::state($o);
            }
        }
        return null;
    }

    /** Nearest upcoming occasion this product is tagged with (for "order before…" on the product page). */
    public static function forProduct(int $productId, ?int $productionDays = null): ?array
    {
        $tags = Tags::forProduct($productId);
        if ($tags === []) {
            return null;
        }
        $best = null;
        foreach (self::all() as $o) {
            if (in_array((int) $o['id'], $tags, true) && ($s = self::state($o, $productionDays)) !== null && ($best === null || $s['date'] < $best['date'])) {
                $best = $s;
            }
        }
        return $best;
    }

    /** Date for display ("dim. 31 mai"). */
    public static function fmt(\DateTimeImmutable $d): string
    {
        if (class_exists('IntlDateFormatter')) {
            $f = new \IntlDateFormatter(locale() === 'ar' ? 'ar_MA' : 'fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, 'EEE d MMMM');
            $out = $f->format($d);
            if (is_string($out) && $out !== '') {
                return $out;
            }
        }
        return format_date($d->format('Y-m-d'));
    }
}
