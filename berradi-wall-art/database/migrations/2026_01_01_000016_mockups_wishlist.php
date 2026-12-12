<?php

declare(strict_types=1);

/*
 * v1.9 — live photo preview (mock-up chosen per product, NULL = automatic) and the customer wishlist
 * (visitors by a random cookie token, customers by account; merged when the visitor logs in).
 */
return [
    'up' => [
        "ALTER TABLE products ADD COLUMN mockup VARCHAR(20) NULL DEFAULT NULL COMMENT 'live photo preview, NULL = automatic, none = off' AFTER page_layout",
        "CREATE TABLE IF NOT EXISTS wishlist_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            token CHAR(64) NULL,
            customer_id INT UNSIGNED NULL,
            product_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_wishlist_token (token, product_id),
            UNIQUE KEY uq_wishlist_customer (customer_id, product_id),
            KEY idx_wishlist_product (product_id),
            CONSTRAINT fk_wishlist_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
            CONSTRAINT fk_wishlist_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS wishlist_items',
        'ALTER TABLE products DROP COLUMN mockup',
    ],
];
