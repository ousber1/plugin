<?php

declare(strict_types=1);

namespace App\Services\Blog;

use App\Core\Database;
use App\Services\ActivityLogger;
use App\Services\CatalogService;
use App\Services\TranslationService;

/**
 * Blog / ideas ("Idées & conseils"): articles in French with an optional Arabic version, a cover image, linked
 * products shown under the article, SEO fields. The body is written in simple Markdown and rendered safely:
 * everything is escaped first, only headings, bold / italic, lists, quotes, links, images and product links
 * ([[produit:slug]]) are turned into HTML.
 */
final class Posts
{
    public const CATEGORIES = ['guides', 'deco', 'atelier', 'inspiration'];
    public const PER_PAGE = 9;
    private const FIELDS = ['title', 'excerpt', 'body', 'seo_title', 'seo_description'];

    /** @return array{items:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public static function published(?string $category = null, int $page = 1): array
    {
        $db = Database::instance();
        $where = "status = 'published' AND published_at <= NOW()" . ($category !== null ? ' AND category = ?' : '');
        $params = $category !== null ? [$category] : [];
        $total = (int) $db->value("SELECT COUNT(*) FROM posts WHERE {$where}", $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($page, $pages));
        $rows = $db->fetchAll("SELECT * FROM posts WHERE {$where} ORDER BY published_at DESC, id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $params);
        return ['items' => TranslationService::apply('post', $rows, self::FIELDS), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Published article by slug (translated), or null. */
    public static function find(string $slug, bool $preview = false): ?array
    {
        $row = Database::instance()->fetch('SELECT * FROM posts WHERE slug = ?' . ($preview ? '' : " AND status = 'published' AND published_at <= NOW()"), [$slug]);
        return $row !== null ? TranslationService::applyOne('post', $row, self::FIELDS) : null;
    }

    /** @return list<int> */
    public static function productIds(int $postId): array
    {
        return array_map('intval', array_column(Database::instance()->fetchAll('SELECT product_id FROM post_products WHERE post_id = ? ORDER BY sort_order', [$postId]), 'product_id'));
    }

    /** Active linked products (cards). */
    public static function products(int $postId): array
    {
        return CatalogService::byIds(self::productIds($postId));
    }

    /** @return list<array<string,mixed>> */
    public static function related(array $post, int $limit = 3): array
    {
        $rows = Database::instance()->fetchAll(
            "SELECT * FROM posts WHERE status = 'published' AND published_at <= NOW() AND id <> ? ORDER BY (category = ?) DESC, published_at DESC LIMIT " . $limit,
            [(int) $post['id'], (string) $post['category']]
        );
        return TranslationService::apply('post', $rows, self::FIELDS);
    }

    /** @return list<array{slug:string,updated_at:string}> */
    public static function sitemapEntries(): array
    {
        try {
            return Database::instance()->fetchAll("SELECT slug, COALESCE(updated_at, published_at) AS updated_at FROM posts WHERE status = 'published' AND published_at <= NOW() ORDER BY published_at DESC");
        } catch (\PDOException) {
            return [];
        }
    }

    public static function slugify(string $title, ?int $exceptId = null): string
    {
        $base = \App\Helpers\Str::slug($title) ?: 'article';
        $base = substr($base, 0, 150);
        $slug = $base;
        $i = 2;
        while (Database::instance()->value('SELECT id FROM posts WHERE slug = ? AND id <> ?', [$slug, (int) $exceptId]) !== null) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    /**
     * @param array<string,mixed> $d   title, slug, excerpt, body, category, status, published_at, cover_image, seo_title, seo_description
     * @param array<string,?string> $ar Arabic texts
     * @param list<int> $productIds
     */
    public static function save(?int $id, array $d, array $ar, array $productIds, ?int $userId): int
    {
        $db = Database::instance();
        return $db->transaction(function (Database $db) use ($id, $d, $ar, $productIds, $userId): int {
            $d['slug'] = self::slugify((string) (($d['slug'] ?? '') ?: $d['title']), $id);
            if ($d['status'] === 'published' && empty($d['published_at'])) {
                $d['published_at'] = date('Y-m-d H:i:s');
            }
            if ($id === null) {
                $id = $db->insert('posts', $d + ['author_id' => $userId]);
                ActivityLogger::log('post.created', 'post', $id, (string) $d['title']);
            } else {
                $db->update('posts', $d, ['id' => $id]);
                ActivityLogger::log('post.updated', 'post', $id, (string) $d['title']);
            }
            TranslationService::save('post', $id, 'ar', $ar);
            $db->delete('post_products', ['post_id' => $id]);
            foreach (array_values(array_unique(array_filter(array_map('intval', $productIds)))) as $i => $pid) {
                if ($db->value('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL', [$pid]) !== null) {
                    $db->insert('post_products', ['post_id' => $id, 'product_id' => $pid, 'sort_order' => $i]);
                }
            }
            \App\Services\Seo\SitemapService::forget();
            return $id;
        });
    }

    public static function readingMinutes(string $body): int
    {
        return max(1, (int) round(str_word_count(strip_tags($body)) / 200));
    }

    // ------------------------------------------------------------------ safe Markdown

    public static function render(string $md): string
    {
        $md = str_replace(["\r\n", "\r"], "\n", $md);
        $blocks = preg_split("/\n{2,}/", trim($md)) ?: [];
        $html = '';
        foreach ($blocks as $block) {
            $lines = explode("\n", $block);
            if (preg_match('/^(#{2,4})\s+(.+)$/', $lines[0], $m) && count($lines) === 1) {
                $lvl = strlen($m[1]);
                $html .= '<h' . $lvl . '>' . self::inline($m[2]) . '</h' . $lvl . ">\n";
            } elseif (self::all($lines, '/^\s*[-*]\s+/')) {
                $html .= '<ul>' . implode('', array_map(fn ($l) => '<li>' . self::inline((string) preg_replace('/^\s*[-*]\s+/', '', $l)) . '</li>', $lines)) . "</ul>\n";
            } elseif (self::all($lines, '/^\s*\d+[.)]\s+/')) {
                $html .= '<ol>' . implode('', array_map(fn ($l) => '<li>' . self::inline((string) preg_replace('/^\s*\d+[.)]\s+/', '', $l)) . '</li>', $lines)) . "</ol>\n";
            } elseif (self::all($lines, '/^>\s?/')) {
                $html .= '<blockquote>' . self::inline(implode(' ', array_map(fn ($l) => (string) preg_replace('/^>\s?/', '', $l), $lines))) . "</blockquote>\n";
            } elseif (count($lines) === 1 && preg_match('/^\[\[produit:([a-z0-9-]{1,191})\]\]$/', trim($lines[0]), $m)) {
                $html .= '<p class="post-product-link"><a class="btn btn-outline-bwa" href="' . e(route('product.show', ['slug' => $m[1]])) . '">' . e(__('blog.see_product')) . "</a></p>\n";
            } else {
                $html .= '<p>' . implode('<br>', array_map([self::class, 'inline'], $lines)) . "</p>\n";
            }
        }
        return $html;
    }

    private static function all(array $lines, string $re): bool
    {
        foreach ($lines as $l) {
            if (!preg_match($re, $l)) {
                return false;
            }
        }
        return $lines !== [];
    }

    private static function safeUrl(string $url, bool $image = false): ?string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES);
        if (preg_match('#^/(?!/)[A-Za-z0-9/_\-.?=&%]*$#', $url)) {
            return $url; // same site
        }
        if (!$image && preg_match('#^https://[A-Za-z0-9.\-]+(/[^\s"<>]*)?$#', $url)) {
            return $url;
        }
        return null;
    }

    /** Escape, then inline formatting (bold, italic, links, images from this site). */
    public static function inline(string $text): string
    {
        $s = e($text);
        $s = (string) preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', function ($m) {
            $u = self::safeUrl($m[2], true);
            return $u !== null ? '<img src="' . e($u) . '" alt="' . $m[1] . '" loading="lazy">' : $m[1]; // outside images dropped
        }, $s);
        $s = (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
            $u = self::safeUrl($m[2]);
            if ($u === null) {
                return $m[1];
            }
            $ext = str_starts_with($u, 'https://');
            return '<a href="' . e($u) . '"' . ($ext ? ' target="_blank" rel="noopener nofollow"' : '') . '>' . $m[1] . '</a>';
        }, $s);
        $s = (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        return (string) preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/', '<em>$1</em>', $s);
    }
}
