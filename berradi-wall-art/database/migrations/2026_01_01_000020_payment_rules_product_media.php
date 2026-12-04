<?php

declare(strict_types=1);

/*
 * v2.5 — payment method settings (fee or discount, where and for whom each method is offered, logo, label)
 * and product media (videos in the product gallery, key highlights on the product page).
 */
return [
    'up' => [
        "ALTER TABLE payment_methods ADD COLUMN fee_is_discount TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'fee_type/fee_value is a discount, not a charge' AFTER fee_value,
            ADD COLUMN logo VARCHAR(255) NULL COMMENT 'image shown at checkout' AFTER fee_is_discount,
            ADD COLUMN badge VARCHAR(40) NULL COMMENT 'short label such as Recommended' AFTER logo,
            ADD COLUMN zone_ids VARCHAR(255) NULL COMMENT 'shipping zones where offered (comma list), NULL = everywhere' AFTER badge,
            ADD COLUMN customer_scope ENUM('all','retail','business') NOT NULL DEFAULT 'all' AFTER zone_ids,
            ADD COLUMN exclude_custom TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'not offered when the cart has personalised items' AFTER customer_scope",
        "ALTER TABLE orders ADD COLUMN payment_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'charge of the payment method (part of subtotal)' AFTER shipping_total",
        "ALTER TABLE products ADD COLUMN highlights TEXT NULL COMMENT 'key points, one per line' AFTER short_description,
            ADD COLUMN video_position ENUM('first','second','last') NOT NULL DEFAULT 'second' COMMENT 'place of the videos in the gallery' AFTER highlights",
        "CREATE TABLE IF NOT EXISTS product_videos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id INT UNSIGNED NOT NULL,
            kind ENUM('file','youtube','vimeo') NOT NULL,
            path VARCHAR(255) NULL COMMENT 'uploaded file, relative to public/uploads',
            url VARCHAR(255) NULL COMMENT 'YouTube / Vimeo link',
            poster VARCHAR(255) NULL COMMENT 'cover image, relative to public/uploads',
            title VARCHAR(150) NULL,
            autoplay TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'uploaded file: plays muted in a loop',
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_pvid_product (product_id, sort_order),
            CONSTRAINT fk_pvid_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS product_videos',
        'ALTER TABLE products DROP COLUMN video_position, DROP COLUMN highlights',
        'ALTER TABLE orders DROP COLUMN payment_fee',
        'ALTER TABLE payment_methods DROP COLUMN exclude_custom, DROP COLUMN customer_scope, DROP COLUMN zone_ids, DROP COLUMN badge, DROP COLUMN logo, DROP COLUMN fee_is_discount',
    ],
];
