<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Core\Database;
use App\Core\Logger;

/**
 * When the trade name (Paramètres → Nom commercial) changes, the old name written in saved texts is replaced too:
 * e-mail sender name, Google title / description, announcement bar and other settings, Arabic translations,
 * pages made with the page builder, popups, FAQ, banners, blog, categories, collections, products, payment methods.
 * The legal name (raison sociale) is never touched. Texts of the interface follow automatically (:brand).
 */
final class BrandRename
{
    /** table => columns (plain text) */
    private const TEXT = [
        'translations' => ['value'],
        'popups' => ['title', 'title_ar', 'body', 'body_ar'],
        'faqs' => ['question', 'answer'],
        'banners' => ['title', 'subtitle'],
        'posts' => ['title', 'excerpt', 'body', 'seo_title', 'seo_description'],
        'payment_methods' => ['name', 'description', 'instructions'],
        'products' => ['title', 'short_description', 'description', 'seo_title', 'seo_description'],
        'categories' => ['name', 'description', 'seo_title', 'seo_description'],
        'collections' => ['name', 'description', 'seo_title', 'seo_description'],
        'pages' => ['title', 'title_ar', 'seo_title', 'seo_title_ar', 'seo_description', 'seo_description_ar'],
    ];
    /** table => columns holding JSON (the new name is JSON-escaped) */
    private const JSON = ['pages' => ['layout_draft', 'layout_published'], 'page_revisions' => ['layout']];

    /** @return int rows changed */
    public static function run(string $old, string $new): int
    {
        $old = trim($old);
        $new = trim($new);
        if ($old === '' || $new === '' || $old === $new) {
            return 0;
        }
        $db = Database::instance();
        $like = '%' . addcslashes($old, '%_\\') . '%';
        $n = $db->query(
            "UPDATE settings SET setting_value = REPLACE(setting_value, ?, ?)
             WHERE setting_key NOT IN ('company_name', 'company_legal_name') AND value_type IN ('string', 'text') AND setting_value LIKE ?",
            [$old, $new, $like]
        )->rowCount();
        $jsonOld = substr((string) json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);
        $jsonNew = substr((string) json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);
        foreach ([[self::TEXT, $old, $new], [self::JSON, $jsonOld, $jsonNew]] as [$map, $from, $to]) {
            foreach ($map as $table => $cols) {
                foreach ($cols as $col) {
                    try {
                        $n += $db->query("UPDATE {$table} SET {$col} = REPLACE({$col}, ?, ?) WHERE {$col} LIKE ?", [$from, $to, '%' . addcslashes($from, '%_\\') . '%'])->rowCount();
                    } catch (\PDOException $e) {
                        Logger::warning("Brand rename skipped {$table}.{$col}: " . $e->getMessage());
                    }
                }
            }
        }
        \App\Services\SettingsService::flush();
        \App\Services\Seo\SitemapService::forget();
        return $n;
    }
}
