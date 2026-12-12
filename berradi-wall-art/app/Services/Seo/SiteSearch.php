<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Core\Database;

/**
 * v3.2 site-search analytics: what visitors type in the shop search, how often, and whether anything was found.
 * Terms only (no visitor, no IP); searches by the team, bots and page 2+ of results are not counted.
 */
final class SiteSearch
{
    public static function normalize(string $q): string
    {
        $q = preg_replace('/[^\p{L}\p{N}\s\'’\-]/u', '', mb_strtolower($q)) ?? '';
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $q) ?? ''), 0, 100);
    }

    public static function record(string $q, int $results): void
    {
        $term = self::normalize($q);
        if (mb_strlen($term) < 2 || (function_exists('auth_user') && auth_user() !== null)
            || \App\Services\Marketing\Attribution::isBot((string) (\App\Core\Request::current()?->header('User-Agent', '') ?? ''))) {
            return;
        }
        try {
            Database::instance()->query(
                'INSERT INTO search_terms (term, searches, last_results, last_searched_at) VALUES (?, 1, ?, NOW())
                 ON DUPLICATE KEY UPDATE searches = searches + 1, last_results = VALUES(last_results), last_searched_at = NOW()',
                [$term, max(0, $results)]
            );
        } catch (\Throwable) {
            // before the v3.2 migration
        }
    }

    /** @return array{top:list<array<string,mixed>>,zero:list<array<string,mixed>>,total:int,terms:int,zero_share:int} */
    public static function report(int $days = 90): array
    {
        $db = Database::instance();
        $since = date('Y-m-d H:i:s', time() - $days * 86400);
        $top = $db->fetchAll('SELECT term, searches, last_results, last_searched_at FROM search_terms WHERE last_searched_at >= ? ORDER BY searches DESC, term LIMIT 50', [$since]);
        $zero = $db->fetchAll('SELECT term, searches, last_searched_at FROM search_terms WHERE last_results = 0 AND last_searched_at >= ? ORDER BY searches DESC, last_searched_at DESC LIMIT 50', [$since]);
        $sum = $db->fetch('SELECT COALESCE(SUM(searches),0) AS total, COUNT(*) AS terms, COALESCE(SUM(CASE WHEN last_results = 0 THEN searches ELSE 0 END),0) AS zero FROM search_terms WHERE last_searched_at >= ?', [$since]) ?? [];
        $total = (int) ($sum['total'] ?? 0);
        return ['top' => $top, 'zero' => $zero, 'total' => $total, 'terms' => (int) ($sum['terms'] ?? 0),
            'zero_share' => $total > 0 ? (int) round((int) $sum['zero'] * 100 / $total) : 0];
    }

    public static function clear(): void
    {
        Database::instance()->query('DELETE FROM search_terms');
    }
}
