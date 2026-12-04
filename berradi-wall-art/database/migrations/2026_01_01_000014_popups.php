<?php

declare(strict_types=1);

/*
 * v1.5 — marketing popups: promotion (image, button, coupon code), newsletter sign-up, announcement, WhatsApp.
 * Shown as a centred window, a slide-in corner or a top / bottom bar, on load, after a delay, after scrolling
 * or when the visitor is about to leave; targeted by page and device, limited in frequency, scheduled.
 * Counters only (views, clicks, closes): no personal data.
 */
return [
    'up' => [
        "CREATE TABLE IF NOT EXISTS popups (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            kind ENUM('promo','newsletter','announcement','whatsapp') NOT NULL DEFAULT 'promo',
            layout ENUM('modal','corner','bar_bottom','bar_top') NOT NULL DEFAULT 'modal',
            title VARCHAR(160) NULL,
            title_ar VARCHAR(160) NULL,
            body VARCHAR(600) NULL,
            body_ar VARCHAR(600) NULL,
            image VARCHAR(255) NULL,
            button_text VARCHAR(60) NULL,
            button_text_ar VARCHAR(60) NULL,
            button_url VARCHAR(500) NULL,
            coupon_id INT UNSIGNED NULL,
            trigger_type ENUM('load','delay','scroll','exit') NOT NULL DEFAULT 'delay',
            trigger_value SMALLINT UNSIGNED NOT NULL DEFAULT 5,
            pages ENUM('all','home','product','shop','landing','custom') NOT NULL DEFAULT 'all',
            page_path VARCHAR(190) NULL,
            device ENUM('all','desktop','mobile') NOT NULL DEFAULT 'all',
            frequency ENUM('always','session','days','once') NOT NULL DEFAULT 'days',
            frequency_days SMALLINT UNSIGNED NOT NULL DEFAULT 7,
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            priority SMALLINT NOT NULL DEFAULT 0,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            clicks INT UNSIGNED NOT NULL DEFAULT 0,
            closes INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_popups_active (is_active, starts_at, ends_at),
            CONSTRAINT fk_popups_coupon FOREIGN KEY (coupon_id) REFERENCES coupons (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS popups',
    ],
];
