<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Core\Database;
use App\Core\Request;
use App\Services\Auth;

/**
 * Favourites ("Mes favoris"): kept by account for customers and by a random cookie for visitors (only its SHA-256
 * is stored), merged into the account when the visitor logs in. No personal data.
 */
final class Wishlist
{
    public const COOKIE = 'bwa_wish';
    public const MAX = 100;

    private static ?string $raw = null;
    private static ?array $ids = null;

    private static function rawToken(bool $create): ?string
    {
        if (self::$raw !== null) {
            return self::$raw;
        }
        $c = Request::current()?->cookie(self::COOKIE);
        if (is_string($c) && preg_match('/^[a-f0-9]{64}$/', $c)) {
            return self::$raw = $c;
        }
        if (!$create) {
            return null;
        }
        self::$raw = bin2hex(random_bytes(32));
        $req = Request::current();
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, self::$raw, [
                'expires' => time() + 365 * 86400, 'path' => (($req?->basePath() ?: '') . '/'),
                'secure' => (bool) $req?->isSecure(), 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        return self::$raw;
    }

    /** Tests only. */
    public static function setToken(?string $raw): void
    {
        self::$raw = $raw;
        self::$ids = null;
    }

    /** @return array{0:string,1:string|int}|null owner column and value */
    private static function owner(bool $create): ?array
    {
        $c = Auth::customer();
        if ($c !== null) {
            return ['customer_id', (int) $c['id']];
        }
        $raw = self::rawToken($create);
        return $raw === null ? null : ['token', hash('sha256', $raw)];
    }

    /** @return list<int> product ids, newest first */
    public static function ids(): array
    {
        if (self::$ids !== null) {
            return self::$ids;
        }
        $o = self::owner(false);
        if ($o === null) {
            return self::$ids = [];
        }
        return self::$ids = array_map('intval', array_column(Database::instance()->fetchAll(
            "SELECT product_id FROM wishlist_items WHERE {$o[0]} = ? ORDER BY id DESC",
            [$o[1]]
        ), 'product_id'));
    }

    public static function has(int $productId): bool
    {
        return in_array($productId, self::ids(), true);
    }

    public static function count(): int
    {
        return count(self::ids());
    }

    /** Add or remove; returns true when the product is now in the favourites. */
    public static function toggle(int $productId): bool
    {
        $db = Database::instance();
        if ((int) $db->value('SELECT COUNT(*) FROM products WHERE id = ? AND is_active = 1 AND deleted_at IS NULL', [$productId]) === 0) {
            throw new \App\Core\HttpException(404);
        }
        $o = self::owner(true);
        $in = self::has($productId);
        if ($in) {
            $db->query("DELETE FROM wishlist_items WHERE {$o[0]} = ? AND product_id = ?", [$o[1], $productId]);
        } elseif (self::count() < self::MAX) {
            $db->insert('wishlist_items', [$o[0] => $o[1], 'product_id' => $productId]);
        }
        self::$ids = null;
        return self::has($productId);
    }

    /** @return list<array<string,mixed>> active products, newest first */
    public static function products(): array
    {
        return \App\Services\CatalogService::byIds(self::ids());
    }

    /** Called at login: the visitor's favourites join the account's (no duplicates). */
    public static function mergeOnLogin(int $customerId): void
    {
        $raw = self::rawToken(false);
        if ($raw === null) {
            return;
        }
        $db = Database::instance();
        $hash = hash('sha256', $raw);
        $db->query(
            'INSERT IGNORE INTO wishlist_items (customer_id, product_id, created_at)
             SELECT ?, product_id, created_at FROM wishlist_items WHERE token = ?',
            [$customerId, $hash]
        );
        $db->query('DELETE FROM wishlist_items WHERE token = ?', [$hash]);
        self::$ids = null;
    }
}
