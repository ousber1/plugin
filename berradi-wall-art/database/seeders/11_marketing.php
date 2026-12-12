<?php

/*
 * v2.0 marketing: the "gift card" means of payment (never offered at checkout: it records the part of an order paid
 * with a gift card) and the default settings of loyalty, referral, birthday coupons and cart reminders — all OFF
 * until the owner turns them on in Marketing → Fidélité & parrainage.
 */

use App\Core\Database;

return static function (Database $db): void {
    $db->query(
        "INSERT IGNORE INTO payment_methods (code, name, description, instructions, is_online, provider, is_active, sort_order)
         VALUES ('gift_card', 'Carte cadeau', 'Montant réglé avec une carte cadeau BERRADI.', NULL, 0, NULL, 0, 90)"
    );
    $id = $db->value("SELECT id FROM payment_methods WHERE code = 'gift_card'");
    if ($id !== null) {
        $db->query("INSERT IGNORE INTO translations (entity_type, entity_id, locale, field, value) VALUES ('payment_method', ?, 'ar', 'name', 'بطاقة هدية')", [(int) $id]);
    }
    $settings = [
        ['loyalty_enabled', '0', 'marketing', 'bool'],
        ['loyalty_dh_per_point', '10', 'marketing', 'int'],
        ['loyalty_point_value', '0.10', 'marketing', 'string'],
        ['loyalty_min_redeem', '100', 'marketing', 'int'],
        ['loyalty_max_percent', '50', 'marketing', 'int'],
        ['referral_enabled', '0', 'marketing', 'bool'],
        ['referral_discount_percent', '10', 'marketing', 'int'],
        ['referral_reward_points', '200', 'marketing', 'int'],
        ['birthday_enabled', '0', 'marketing', 'bool'],
        ['birthday_discount_percent', '15', 'marketing', 'int'],
        ['birthday_valid_days', '30', 'marketing', 'int'],
        ['cart_reminder_auto', '0', 'marketing', 'bool'],
        ['cart_reminder_hours', '3', 'marketing', 'int'],
    ];
    foreach ($settings as $s) {
        $db->query('INSERT IGNORE INTO settings (setting_key, setting_value, setting_group, value_type) VALUES (?, ?, ?, ?)', $s);
    }
};
