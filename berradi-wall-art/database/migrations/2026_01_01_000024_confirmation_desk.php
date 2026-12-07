<?php

declare(strict_types=1);

/*
 * v3.3 cash-on-delivery optimisation and customer experience:
 *  - order_calls: every confirmation attempt on a new order (confirmed, no answer, call back, refused, wrong number)
 *  - blocked_phones: numbers that placed fake / refused orders (cash on delivery no longer offered to them)
 *  - stock_alerts: "tell me when it's back" requests on out-of-stock products (e-mail only, deleted once sent)
 */
return [
    'up' => [
        "CREATE TABLE IF NOT EXISTS order_calls (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            outcome ENUM('confirmed','no_answer','callback','refused','wrong_number') NOT NULL,
            note VARCHAR(255) NULL,
            callback_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_oc_order (order_id, created_at),
            CONSTRAINT fk_ocall_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
            CONSTRAINT fk_ocall_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS blocked_phones (
            phone VARCHAR(20) NOT NULL PRIMARY KEY,
            reason VARCHAR(255) NULL,
            order_id INT UNSIGNED NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_bp_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
            CONSTRAINT fk_bp_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS stock_alerts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            product_id INT UNSIGNED NOT NULL,
            email VARCHAR(191) NOT NULL,
            locale CHAR(2) NOT NULL DEFAULT 'fr',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_stock_alert (product_id, email),
            CONSTRAINT fk_sa_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS stock_alerts',
        'DROP TABLE IF EXISTS blocked_phones',
        'DROP TABLE IF EXISTS order_calls',
    ],
];
