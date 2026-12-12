<?php

/*
 * v1.8 "cadeaux photo" categories (FR + AR): magnets, phone cases, desk, neon, gift boxes, portraits, personalised
 * posters. Only creates missing slugs; the owner can rename, reorder or hide them.
 */

use App\Core\Database;

return static function (Database $db): void {
    \App\Services\Catalog\PhotoGiftCatalog::ensureCategories();
};
