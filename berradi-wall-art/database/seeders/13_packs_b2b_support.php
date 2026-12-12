<?php

/*
 * v2.3 default settings: packs & upsells, occasions strip, pro accounts, returns window, WhatsApp review delay.
 * Saint-Valentin repeats every 14 February; the other occasions (Fête des mères, Ramadan, Aïd…) change date and are
 * entered by the owner in Marketing → Occasions & saisons. Idempotent: never overwrites what the owner changed.
 */

use App\Core\Database;

return static function (Database $db): void {
    foreach ([
        ['upsell_product_enabled', '1', 'marketing', 'bool'],
        ['upsell_cart_products', '', 'marketing', 'string'],
        ['occasion_banner_enabled', '1', 'marketing', 'bool'],
        ['b2b_enabled', '1', 'b2b', 'bool'],
        ['b2b_quote_reply_days', '2', 'b2b', 'int'],
        ['returns_window_days', '14', 'support', 'int'],
        ['returns_photo_required', '1', 'support', 'bool'],
        ['whatsapp_review_days', '3', 'whatsapp', 'int'],
        ['images_webp', '0', 'performance', 'bool'],
        ['product_feed_enabled', '0', 'seo', 'bool'],
    ] as $s) {
        $db->query('INSERT IGNORE INTO settings (setting_key, setting_value, setting_group, value_type) VALUES (?, ?, ?, ?)', $s);
    }
    // fixed-date occasion: only when the owner has not set a date yet
    $db->query("UPDATE product_tags SET event_date = ?, yearly = 1, countdown_days = 21 WHERE tag_type = 'occasion' AND slug = 'saint-valentin' AND event_date IS NULL",
        [date('Y') . '-02-14']);
};
