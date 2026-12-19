<?php
declare(strict_types=1);

namespace App;

/** Fixed-window rate limiter stored in MySQL (works on shared hosting without Redis). */
final class RateLimit
{
    public static function hit(string $bucket, int $limit, int $window, ?string $subject = null): bool
    {
        $key = hash('sha256', $bucket . '|' . ($subject ?? client_ip()));
        $now = time();
        DB::q('DELETE FROM rate_limits WHERE reset_at < ?', [$now]);
        DB::q('INSERT INTO rate_limits (k, hits, reset_at) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE hits = hits + 1', [$key, $now + $window]);
        return (int) DB::val('SELECT hits FROM rate_limits WHERE k = ?', [$key]) <= $limit;
    }
}
