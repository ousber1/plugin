<?php

declare(strict_types=1);

/*
 * v1.7 — product page style chosen per product (NULL = the theme's product page layout).
 */
return [
    'up' => [
        "ALTER TABLE products ADD COLUMN page_layout VARCHAR(20) NULL DEFAULT NULL COMMENT 'product page style, NULL = theme' AFTER production_days",
    ],
    'down' => [
        'ALTER TABLE products DROP COLUMN page_layout',
    ],
];
