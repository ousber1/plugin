<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Core\Database;
use App\Services\ActivityLogger;
use App\Services\PageBuilder\Layout;
use App\Services\PageBuilder\Pages;

/**
 * One-click set-up of the "cadeaux photo" shop (Produits → Modèles): creates the categories, the chosen products
 * (hidden, with indicative prices, skipping those already in the catalogue) and prepares a home page built for this
 * catalogue as a DRAFT in the page builder — nothing visible changes until the owner activates and publishes.
 */
final class PhotoGiftShop
{
    public const SCOPES = ['priority', 'new', 'bath_led', 'all'];

    /** @return list<string> template keys of a scope */
    public static function keys(string $scope): array
    {
        return match ($scope) {
            'priority' => PhotoGiftCatalog::PRIORITY,
            'new' => array_merge(...array_values(PhotoGiftCatalog::GROUPS)),
            'bath_led' => HomeGiftCatalog::keys(), // v3.4 embroidered linen & LED lamps (with pictures and videos)
            default => array_keys(ProductTemplates::all()),
        };
    }

    /**
     * @return array{created:int,skipped:int,home:?int,landing:?int}
     */
    public static function install(string $scope, bool $homeDraft, ?int $userId): array
    {
        PhotoGiftCatalog::ensureCategories();
        HomeGiftCatalog::ensureCategories();
        @set_time_limit(300); // the v3.4 templates draw their pictures (a fraction of a second each)
        $db = Database::instance();
        $all = ProductTemplates::all();
        $existing = array_column($db->fetchAll('SELECT sku FROM products WHERE deleted_at IS NULL'), 'sku');
        $created = 0;
        $skipped = 0;
        foreach (self::keys(in_array($scope, self::SCOPES, true) ? $scope : 'priority') as $key) {
            if (!isset($all[$key]) || self::inCatalogue($all[$key]['sku'], $existing)) {
                $skipped++;
                continue;
            }
            ProductTemplates::create($key);
            $created++;
        }
        $home = null;
        $landing = null;
        if ($homeDraft) {
            $layout = Pages::starter('photo_gifts');
            $homeRow = $db->fetch("SELECT * FROM pages WHERE kind = 'home' ORDER BY id LIMIT 1");
            if ($homeRow === null) {
                $home = Pages::create(['kind' => 'home', 'title' => 'Accueil — cadeaux photo'], 'blank', $userId);
                Pages::saveDraft(Pages::find($home), $layout, $userId);
            } else {
                // a home page already exists: never overwrite its draft, prepare a separate page to copy blocks from
                $landing = Pages::create(['kind' => 'landing', 'title' => 'Boutique cadeaux photo', 'slug' => Pages::slugify('boutique cadeaux photo'), 'noindex' => 1], 'blank', $userId);
                Pages::saveDraft(Pages::find($landing), $layout, $userId);
            }
        }
        Navigation::forget();
        Tags::forget();
        ActivityLogger::log('catalogue.photo_gifts_installed', null, null, json_encode(['scope' => $scope, 'created' => $created]) ?: '');
        return ['created' => $created, 'skipped' => $skipped, 'home' => $home, 'landing' => $landing];
    }

    /** A template is already in the catalogue when a live product has its SKU (or the "-2", "-3"… copy of it). */
    public static function inCatalogue(string $sku, array $existing): bool
    {
        foreach ($existing as $e) {
            if ($e === $sku || preg_match('/^' . preg_quote($sku, '/') . '-\d+$/', (string) $e) === 1) {
                return true;
            }
        }
        return false;
    }
}
