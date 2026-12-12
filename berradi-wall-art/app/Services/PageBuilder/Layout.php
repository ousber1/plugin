<?php

declare(strict_types=1);

namespace App\Services\PageBuilder;

use App\Core\Database;

/**
 * A layout is {"v":1,"sections":[{"id","type","hidden","data":{…},"style":{…}}]}.
 *
 * Everything coming from the editor goes through sanitize(): unknown blocks or fields are dropped, texts are
 * cut to their maximum length, links must be local or https, images must be files of the public upload folder,
 * products and categories must exist. Nothing is ever rendered as raw HTML.
 */
final class Layout
{
    public const MAX_SECTIONS = 120;
    public const MAX_BYTES = 600000;
    private const IMAGE_RE = '#^[a-z0-9_-]+/\d{4}/\d{2}/[a-f0-9]{32}\.(jpe?g|png|webp)$#';
    private const URL_RE = '#^(/[^\s<>"\'`]*|https://[^\s<>"\'`]+|\#[A-Za-z0-9_-]+|mailto:[^\s<>"\'`]+|tel:\+?[0-9 ()-]{4,20})$#';

    /** Sections of the site before the builder existed: the default home page and product page. */
    public static function defaults(string $context): array
    {
        $types = match ($context) {
            'home' => ['home_hero', 'home_trust', 'home_universes', 'home_gifts', 'home_custom', 'home_collections', 'home_best',
                'home_offers', 'home_new', 'home_categories', 'home_how', 'home_reviews', 'home_gallery', 'home_faq', 'home_newsletter'],
            'product' => ['product_main', 'product_tabs', 'product_studio', 'product_related', 'product_recent'],
            default => ['heading', 'text'],
        };
        return ['v' => 1, 'sections' => array_map(fn ($t) => self::newSection($t), $types)];
    }

    /** @return array<string,mixed> */
    public static function newSection(string $type): array
    {
        $def = Blocks::get($type) ?? throw new \InvalidArgumentException('Unknown block ' . $type);
        $data = [];
        foreach ($def['fields'] as $field) {
            $data[$field['key']] = Blocks::fieldDefault($field);
        }
        $style = [];
        foreach (Blocks::styleFields(isset($def['native'])) as $field) {
            $style[$field['key']] = $def['style'][$field['key']] ?? Blocks::fieldDefault($field);
        }
        return ['id' => self::newId(), 'type' => $type, 'hidden' => false, 'data' => $data, 'style' => $style];
    }

    public static function newId(): string
    {
        return 'b' . bin2hex(random_bytes(5));
    }

    /** @return array<string,mixed>|null */
    public static function decode(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }
        $v = json_decode($json, true);
        return is_array($v) && isset($v['sections']) && is_array($v['sections']) ? $v : null;
    }

    public static function encode(array $layout): string
    {
        return (string) json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<string,mixed> $raw
     * @return array{v:int,sections:list<array<string,mixed>>}
     */
    public static function sanitize(array $raw, string $context): array
    {
        $sections = [];
        $seenIds = [];
        $seenNative = [];
        foreach (array_slice(is_array($raw['sections'] ?? null) ? $raw['sections'] : [], 0, self::MAX_SECTIONS) as $s) {
            if (!is_array($s)) {
                continue;
            }
            $type = (string) ($s['type'] ?? '');
            if (!Blocks::allowed($type, $context)) {
                continue;
            }
            $def = Blocks::get($type);
            $native = isset($def['native']);
            if ($native && isset($seenNative[$type])) {
                continue; // a site section appears once
            }
            $seenNative[$type] = true;
            $id = (string) ($s['id'] ?? '');
            if (!preg_match('/^b[a-z0-9]{6,16}$/', $id) || isset($seenIds[$id])) {
                $id = self::newId();
            }
            $seenIds[$id] = true;
            $data = [];
            foreach ($def['fields'] as $field) {
                $data[$field['key']] = self::clean($field, $s['data'][$field['key']] ?? null);
            }
            $style = [];
            foreach (Blocks::styleFields($native) as $field) {
                $style[$field['key']] = self::clean($field, $s['style'][$field['key']] ?? ($def['style'][$field['key']] ?? null));
            }
            $sections[] = [
                'id' => $id,
                'type' => $type,
                'hidden' => !empty($def['locked']) ? false : (bool) ($s['hidden'] ?? false),
                'data' => $data,
                'style' => $style,
            ];
        }
        if ($context === 'product' && !isset($seenNative['product_main'])) {
            array_unshift($sections, self::newSection('product_main')); // the buy box can never be removed
        }
        return ['v' => 1, 'sections' => $sections];
    }

    /** Clean one value according to its field definition. */
    public static function clean(array $field, mixed $value): mixed
    {
        if ($value === null) {
            return Blocks::fieldDefault($field);
        }
        if (!empty($field['t']) && in_array($field['type'], ['text', 'textarea', 'rich'], true)) {
            $value = is_array($value) ? $value : ['fr' => $value, 'ar' => ''];
            return [
                'fr' => self::string($value['fr'] ?? '', $field),
                'ar' => self::string($value['ar'] ?? '', $field),
            ];
        }
        switch ($field['type']) {
            case 'text':
            case 'textarea':
            case 'rich':
                $s = self::string(is_scalar($value) ? (string) $value : '', $field);
                if ($field['key'] === 'anchor') {
                    $s = strtolower((string) preg_replace('/[^a-z0-9-]/i', '', $s));
                }
                return $s;
            case 'url':
                $s = trim(is_scalar($value) ? (string) $value : '');
                return $s !== '' && strlen($s) <= 500 && preg_match(self::URL_RE, $s) ? $s : '';
            case 'image':
                $s = is_scalar($value) ? (string) $value : '';
                return $s !== '' && preg_match(self::IMAGE_RE, $s) && is_file(public_path('uploads/' . $s)) ? $s : '';
            case 'select':
                $s = is_scalar($value) ? (string) $value : '';
                return in_array($s, array_map('strval', $field['options']), true) ? $s : (string) Blocks::fieldDefault($field);
            case 'icon':
                $s = is_scalar($value) ? (string) $value : '';
                return in_array($s, Blocks::ICONS, true) ? $s : (string) ($field['default'] ?? 'gem');
            case 'range':
                $n = is_numeric($value) ? (int) $value : (int) Blocks::fieldDefault($field);
                return max((int) $field['min'], min((int) $field['max'], $n));
            case 'color':
                $s = is_scalar($value) ? strtolower(trim((string) $value)) : '';
                return preg_match('/^#[0-9a-f]{6}$/', $s) ? $s : '';
            case 'toggle':
                return in_array($value, [true, 1, '1', 'true', 'on'], true);
            case 'datetime':
                $s = is_scalar($value) ? trim((string) $value) : '';
                $d = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $s);
                return $d !== false && $d->format('Y-m-d\TH:i') === $s ? $s : '';
            case 'category':
                $id = is_numeric($value) ? (int) $value : 0;
                return $id > 0 && Database::instance()->value('SELECT id FROM categories WHERE id = ?', [$id]) !== null ? $id : 0;
            case 'products':
                $ids = array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : []), fn ($i) => $i > 0)));
                $ids = array_slice($ids, 0, (int) ($field['max'] ?? 24));
                if ($ids === []) {
                    return [];
                }
                $found = array_map('intval', array_column(Database::instance()->fetchAll(
                    'SELECT id FROM products WHERE id IN (' . implode(',', $ids) . ')'
                ), 'id'));
                return array_values(array_filter($ids, fn ($i) => in_array($i, $found, true)));
            case 'items':
                $items = [];
                foreach (array_slice(is_array($value) ? array_values($value) : [], 0, (int) ($field['max'] ?? 12)) as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $row = [];
                    foreach ($field['fields'] as $sub) {
                        $row[$sub['key']] = self::clean($sub, $item[$sub['key']] ?? null);
                    }
                    $items[] = $row;
                }
                return $items;
        }
        return null;
    }

    private static function string(mixed $value, array $field): string
    {
        $s = is_scalar($value) ? (string) $value : '';
        $s = str_replace("\r\n", "\n", $s);
        // control characters out (newlines kept for multi-line fields), invalid UTF-8 dropped
        $s = (string) preg_replace($field['type'] === 'text' ? '/[\x00-\x1F\x7F]/u' : '/[\x00-\x09\x0B-\x1F\x7F]/u', '', $s);
        $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        return mb_substr(trim($s), 0, (int) ($field['max'] ?? 2000));
    }

    /**
     * Value of every field for the visitor's language (Arabic falls back to French).
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public static function localize(array $data, string $type, string $locale): array
    {
        $def = Blocks::get($type);
        if ($def === null) {
            return [];
        }
        $out = [];
        $pick = function (array $field, mixed $v) use ($locale): mixed {
            if (!empty($field['t']) && is_array($v)) {
                $s = (string) ($v[$locale] ?? '');
                return $s !== '' ? $s : (string) ($v['fr'] ?? '');
            }
            return $v;
        };
        foreach ($def['fields'] as $field) {
            $v = $data[$field['key']] ?? Blocks::fieldDefault($field);
            if ($field['type'] === 'items') {
                $v = array_map(function ($item) use ($field, $pick) {
                    $row = [];
                    foreach ($field['fields'] as $sub) {
                        $row[$sub['key']] = $pick($sub, $item[$sub['key']] ?? Blocks::fieldDefault($sub));
                    }
                    return $row;
                }, is_array($v) ? $v : []);
            }
            $out[$field['key']] = $pick($field, $v);
        }
        return $out;
    }

    /** Is the section shown at this moment (hidden flag + start / end dates)? */
    public static function isLive(array $section, ?\DateTimeImmutable $now = null): bool
    {
        if (!empty($section['hidden'])) {
            return false;
        }
        $now ??= new \DateTimeImmutable();
        $start = (string) ($section['style']['starts_at'] ?? '');
        $end = (string) ($section['style']['ends_at'] ?? '');
        if ($start !== '' && $now < new \DateTimeImmutable($start)) {
            return false;
        }
        if ($end !== '' && $now >= new \DateTimeImmutable($end)) {
            return false;
        }
        if ($section['type'] === 'countdown') {
            $endsAt = (string) ($section['data']['ends_at'] ?? '');
            if ($endsAt === '' || $now >= new \DateTimeImmutable($endsAt)) {
                return false; // a finished offer is never shown as running
            }
        }
        return true;
    }
}
