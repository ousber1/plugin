<?php

/*
 * v2.2: more frames, passe-partout (mat) options for framed posters and photo prints, gift options settings.
 * Idempotent: only inserts what is missing, never changes what the owner edited.
 */

use App\Core\Database;

return static function (Database $db): void {
    $frames = [
        ['silver', 'Cadre argenté', 'Argent', '#B9BDC2', 'aluminium', '110.00', '30.00', 'إطار فضي'],
        ['floating_white', 'Caisse américaine blanche', 'Blanc', '#FFFFFF', 'floating', '140.00', '40.00', 'إطار عائم أبيض'],
        ['floating_oak', 'Caisse américaine chêne', 'Chêne', '#B88A57', 'floating', '150.00', '42.00', 'إطار عائم من البلوط'],
    ];
    $sort = (int) $db->value('SELECT COALESCE(MAX(sort_order), 0) FROM frames');
    foreach ($frames as [$code, $name, $color, $hex, $type, $ppm, $cpm, $ar]) {
        if ($db->value('SELECT id FROM frames WHERE code = ?', [$code]) === null) {
            $id = $db->insert('frames', ['code' => $code, 'name' => $name, 'color_name' => $color, 'color_hex' => $hex, 'frame_type' => $type,
                'price_per_meter' => $ppm, 'cost_per_meter' => $cpm, 'sort_order' => ++$sort]);
            $db->query("INSERT IGNORE INTO translations (entity_type, entity_id, locale, field, value) VALUES ('frame', ?, 'ar', 'name', ?)", [$id, $ar]);
        }
    }
    // passe-partout: white margin around the image inside the frame (posters and photo prints with a frame)
    $mats = [
        ['white_5', 'Passe-partout blanc 5 cm', '#FFFFFF', 5, '45.00', 'إطار داخلي أبيض 5 سم'],
        ['ivory_5', 'Passe-partout ivoire 5 cm', '#F4EEDF', 5, '45.00', 'إطار داخلي عاجي 5 سم'],
        ['black_5', 'Passe-partout noir 5 cm', '#1E1E1E', 5, '45.00', 'إطار داخلي أسود 5 سم'],
        ['white_8', 'Passe-partout blanc large 8 cm', '#FFFFFF', 8, '65.00', 'إطار داخلي أبيض عريض 8 سم'],
    ];
    foreach ($mats as $i => [$code, $name, $hex, $cm, $price, $ar]) {
        if ($db->value("SELECT id FROM customization_options WHERE option_group = 'mat' AND code = ?", [$code]) === null) {
            $id = $db->insert('customization_options', ['option_group' => 'mat', 'code' => $code, 'name' => $name, 'price_type' => 'fixed', 'price_value' => $price,
                'meta' => json_encode(['mat_cm' => $cm, 'color' => $hex]), 'sort_order' => 80 + $i]);
            $db->query("INSERT IGNORE INTO translations (entity_type, entity_id, locale, field, value) VALUES ('customization_option', ?, 'ar', 'name', ?)", [$id, $ar]);
        }
    }
    foreach ([
        ['gift_wrap_enabled', '1', 'gifts', 'bool'],
        ['gift_wrap_price', '25.00', 'gifts', 'string'],
        ['gift_message_enabled', '1', 'gifts', 'bool'],
        ['gift_delivery_date_enabled', '1', 'gifts', 'bool'],
        ['gallery_wall_enabled', '1', 'gifts', 'bool'],
        ['print_bleed_mm', '3', 'gifts', 'int'],
    ] as $s) {
        $db->query('INSERT IGNORE INTO settings (setting_key, setting_value, setting_group, value_type) VALUES (?, ?, ?, ?)', $s);
    }
};
