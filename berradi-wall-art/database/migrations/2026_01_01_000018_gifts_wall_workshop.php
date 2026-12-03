<?php

declare(strict_types=1);

/*
 * v2.2 — gift options (gift wrap, message card, prices hidden on the delivery slip, requested delivery date,
 * recipient), passe-partout (mat) options for wall art, gift designer settings on customisations.
 */
return [
    'up' => [
        "ALTER TABLE carts ADD COLUMN gift_wrap TINYINT(1) NOT NULL DEFAULT 0 AFTER use_points",
        "ALTER TABLE orders ADD COLUMN is_gift TINYINT(1) NOT NULL DEFAULT 0 AFTER gift_card_amount,
            ADD COLUMN gift_wrap TINYINT(1) NOT NULL DEFAULT 0 AFTER is_gift,
            ADD COLUMN gift_message VARCHAR(400) NULL AFTER gift_wrap,
            ADD COLUMN gift_hide_prices TINYINT(1) NOT NULL DEFAULT 0 AFTER gift_message,
            ADD COLUMN recipient_name VARCHAR(150) NULL AFTER gift_hide_prices,
            ADD COLUMN recipient_phone VARCHAR(30) NULL AFTER recipient_name,
            ADD COLUMN requested_delivery_date DATE NULL AFTER recipient_phone",
        "ALTER TABLE customization_options MODIFY option_group ENUM('size','border','panel_layout','finish','orientation','extra','mat') NOT NULL",
        "ALTER TABLE order_customizations ADD COLUMN design JSON NULL COMMENT 'gift designer: zoom, position, rotation, text style' AFTER crop",
    ],
    'down' => [
        'ALTER TABLE order_customizations DROP COLUMN design',
        "DELETE FROM customization_options WHERE option_group = 'mat'",
        "ALTER TABLE customization_options MODIFY option_group ENUM('size','border','panel_layout','finish','orientation','extra') NOT NULL",
        'ALTER TABLE orders DROP COLUMN requested_delivery_date, DROP COLUMN recipient_phone, DROP COLUMN recipient_name, DROP COLUMN gift_hide_prices, DROP COLUMN gift_message, DROP COLUMN gift_wrap, DROP COLUMN is_gift',
        'ALTER TABLE carts DROP COLUMN gift_wrap',
    ],
];
