<?php
declare(strict_types=1);

namespace App;

/**
 * Versioned, idempotent database upgrades. Runs automatically on the first request after an
 * install or an update (cheap check against the cached `db_version` setting). Data is never dropped.
 */
final class Migrate
{
    public const VERSION = 4;

    public static function maybe(): void
    {
        if ((int) Settings::get('db_version', '1') >= self::VERSION) {
            return;
        }
        $lock = (string) DB::val("SELECT GET_LOCK('iptv_migrate', 10)");
        if ($lock !== '1') {
            return;
        }
        try {
            Settings::flush();
            $from = (int) Settings::get('db_version', '1');
            for ($v = $from + 1; $v <= self::VERSION; $v++) {
                self::{'v' . $v}();
                Settings::set(['db_version' => (string) $v]);
                Log::info("Database upgraded to version $v");
            }
        } finally {
            DB::val("SELECT RELEASE_LOCK('iptv_migrate')");
        }
    }

    private static function hasColumn(string $table, string $col): bool
    {
        return (bool) DB::val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $col]);
    }

    /** v2: page builder, media library, visitor analytics, coupons, order attribution. */
    private static function v2(): void
    {
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        DB::q("CREATE TABLE IF NOT EXISTS pages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(120) NOT NULL,
            title VARCHAR(190) NOT NULL,
            seo_title VARCHAR(190) NOT NULL DEFAULT '',
            seo_description VARCHAR(320) NOT NULL DEFAULT '',
            og_image VARCHAR(255) NOT NULL DEFAULT '',
            sections MEDIUMTEXT NULL,
            draft MEDIUMTEXT NULL,
            is_home TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('published','draft') NOT NULL DEFAULT 'draft',
            noindex TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY slug (slug)
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS page_revisions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            page_id INT UNSIGNED NOT NULL,
            sections MEDIUMTEXT NOT NULL,
            user_id INT UNSIGNED NULL,
            note VARCHAR(120) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            KEY page_id (page_id)
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS media (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            path VARCHAR(255) NOT NULL,
            name VARCHAR(190) NOT NULL,
            mime VARCHAR(40) NOT NULL,
            width INT UNSIGNED NOT NULL DEFAULT 0,
            height INT UNSIGNED NOT NULL DEFAULT 0,
            size INT UNSIGNED NOT NULL DEFAULT 0,
            alt VARCHAR(190) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS visits (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ts DATETIME NOT NULL,
            vid CHAR(16) NOT NULL,
            sid CHAR(16) NOT NULL,
            is_entry TINYINT(1) NOT NULL DEFAULT 0,
            is_new TINYINT(1) NOT NULL DEFAULT 0,
            path VARCHAR(255) NOT NULL,
            title VARCHAR(190) NOT NULL DEFAULT '',
            ref_host VARCHAR(120) NOT NULL DEFAULT '',
            source VARCHAR(80) NOT NULL DEFAULT '',
            medium VARCHAR(40) NOT NULL DEFAULT '',
            campaign VARCHAR(80) NOT NULL DEFAULT '',
            device VARCHAR(10) NOT NULL DEFAULT '',
            browser VARCHAR(24) NOT NULL DEFAULT '',
            os VARCHAR(24) NOT NULL DEFAULT '',
            country CHAR(2) NOT NULL DEFAULT '',
            lang VARCHAR(8) NOT NULL DEFAULT '',
            user_id INT UNSIGNED NULL,
            dur SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            KEY ts (ts),
            KEY sid (sid),
            KEY vid (vid)
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS coupons (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
            value DECIMAL(10,2) NOT NULL,
            max_uses INT UNSIGNED NULL,
            used INT UNSIGNED NOT NULL DEFAULT 0,
            once_per_user TINYINT(1) NOT NULL DEFAULT 1,
            new_only TINYINT(1) NOT NULL DEFAULT 0,
            plan_ids VARCHAR(255) NOT NULL DEFAULT '',
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            note VARCHAR(190) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            UNIQUE KEY code (code)
        ) $t");
        if (!self::hasColumn('orders', 'coupon_code')) {
            DB::q("ALTER TABLE orders ADD coupon_code VARCHAR(40) NULL AFTER amount, ADD discount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER coupon_code, ADD source VARCHAR(80) NOT NULL DEFAULT '' AFTER discount");
        }
        // Seed the home page from the built-in template (once).
        if (!DB::val('SELECT id FROM pages WHERE is_home = 1')) {
            $json = json_encode(Builder::homeTemplate(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            DB::insert('pages', ['slug' => 'home', 'title' => 'Home', 'sections' => $json, 'is_home' => 1, 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** v3: support tickets with replies, gift codes, gift orders. */
    private static function v3(): void
    {
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        if (!self::hasColumn('messages', 'status')) {
            DB::q("ALTER TABLE messages ADD status ENUM('open','answered','closed') NOT NULL DEFAULT 'open' AFTER body,
                ADD category VARCHAR(40) NOT NULL DEFAULT '' AFTER status, ADD order_number VARCHAR(20) NULL AFTER category,
                ADD subscription_id INT UNSIGNED NULL AFTER order_number, ADD updated_at DATETIME NULL AFTER created_at,
                ADD user_unread TINYINT(1) NOT NULL DEFAULT 0 AFTER is_read, ADD KEY user_id (user_id)");
            DB::q('UPDATE messages SET updated_at = created_at WHERE updated_at IS NULL');
        }
        DB::q("CREATE TABLE IF NOT EXISTS message_replies (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            message_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            is_staff TINYINT(1) NOT NULL DEFAULT 0,
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            KEY message_id (message_id)
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS gift_codes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(24) NOT NULL,
            order_id INT UNSIGNED NOT NULL,
            buyer_id INT UNSIGNED NOT NULL,
            plan_id INT UNSIGNED NOT NULL,
            plan_snapshot TEXT NOT NULL,
            status ENUM('issued','redeemed','void') NOT NULL DEFAULT 'issued',
            recipient_email VARCHAR(190) NOT NULL DEFAULT '',
            expires_at DATETIME NOT NULL,
            redeemed_by INT UNSIGNED NULL,
            redeemed_order_id INT UNSIGNED NULL,
            redeemed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY code (code),
            UNIQUE KEY order_id (order_id),
            KEY buyer_id (buyer_id)
        ) $t");
        DB::q("ALTER TABLE orders MODIFY purpose ENUM('new','renew','gift') NOT NULL DEFAULT 'new'");
    }

    /** v4: SEO tools (redirects, 404 log, focus keywords), StatCounter-style events, link checks, search-engine log. */
    private static function v4(): void
    {
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        DB::q("CREATE TABLE IF NOT EXISTS redirects (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            source VARCHAR(255) NOT NULL,
            target VARCHAR(255) NOT NULL DEFAULT '',
            code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
            is_regex TINYINT(1) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            last_hit DATETIME NULL,
            note VARCHAR(190) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            UNIQUE KEY source (source)
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS not_found (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            path VARCHAR(255) NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 1,
            referrer VARCHAR(255) NOT NULL DEFAULT '',
            is_bot TINYINT(1) NOT NULL DEFAULT 0,
            first_seen DATETIME NOT NULL,
            last_seen DATETIME NOT NULL,
            UNIQUE KEY path (path)
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ts DATETIME NOT NULL,
            pv BIGINT UNSIGNED NOT NULL,
            vid CHAR(16) NOT NULL,
            type VARCHAR(16) NOT NULL,
            path VARCHAR(255) NOT NULL,
            target VARCHAR(255) NOT NULL DEFAULT '',
            x SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            y INT UNSIGNED NOT NULL DEFAULT 0,
            device VARCHAR(10) NOT NULL DEFAULT '',
            KEY ts (ts),
            KEY type_path (type, path),
            KEY pv (pv)
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS link_checks (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            url_hash CHAR(40) NOT NULL,
            url VARCHAR(700) NOT NULL,
            found_on VARCHAR(255) NOT NULL DEFAULT '',
            is_external TINYINT(1) NOT NULL DEFAULT 0,
            status SMALLINT NOT NULL DEFAULT 0,
            error VARCHAR(190) NOT NULL DEFAULT '',
            checked_at DATETIME NULL,
            seen_at DATETIME NOT NULL,
            UNIQUE KEY url_hash (url_hash)
        ) $t");
        DB::q("CREATE TABLE IF NOT EXISTS seo_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ts DATETIME NOT NULL,
            engine VARCHAR(20) NOT NULL,
            action VARCHAR(40) NOT NULL,
            urls INT UNSIGNED NOT NULL DEFAULT 0,
            ok TINYINT(1) NOT NULL DEFAULT 0,
            message VARCHAR(255) NOT NULL DEFAULT '',
            KEY ts (ts)
        ) $t");
        if (!self::hasColumn('visits', 'screen')) {
            DB::q("ALTER TABLE visits ADD screen VARCHAR(11) NOT NULL DEFAULT '' AFTER lang, ADD ref_url VARCHAR(255) NOT NULL DEFAULT '' AFTER ref_host,
                ADD ip VARCHAR(45) NOT NULL DEFAULT '' AFTER screen, ADD scroll TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER dur");
        }
        if (!self::hasColumn('pages', 'focus_kw')) {
            DB::q("ALTER TABLE pages ADD focus_kw VARCHAR(120) NOT NULL DEFAULT '' AFTER og_image, ADD seo_score TINYINT UNSIGNED NULL AFTER focus_kw");
        }
        if (!self::hasColumn('posts', 'focus_kw')) {
            DB::q("ALTER TABLE posts ADD focus_kw VARCHAR(120) NOT NULL DEFAULT '' AFTER meta_description, ADD noindex TINYINT(1) NOT NULL DEFAULT 0 AFTER focus_kw,
                ADD og_image VARCHAR(255) NOT NULL DEFAULT '' AFTER noindex, ADD seo_score TINYINT UNSIGNED NULL AFTER og_image");
        }
    }
}
