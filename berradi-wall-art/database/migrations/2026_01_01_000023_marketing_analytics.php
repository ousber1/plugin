<?php

declare(strict_types=1);

/*
 * v3.2 professional analytics: where orders come from (UTM / ad click ids / search engines / social sites),
 * daily visits per traffic source (counts only, no personal data), advertising spend entered by the owner
 * (ROAS, cost per order), site-search terms (what visitors look for, and find or not) and SEO focus keywords.
 */
return [
    'up' => [
        "ALTER TABLE orders
            ADD COLUMN utm_source VARCHAR(100) NULL AFTER source,
            ADD COLUMN utm_medium VARCHAR(100) NULL AFTER utm_source,
            ADD COLUMN utm_campaign VARCHAR(150) NULL AFTER utm_medium,
            ADD COLUMN landing_page VARCHAR(191) NULL AFTER utm_campaign,
            ADD KEY idx_orders_utm (utm_source, utm_medium)",
        "CREATE TABLE IF NOT EXISTS campaign_visits (
            visit_date DATE NOT NULL,
            source VARCHAR(100) NOT NULL,
            medium VARCHAR(100) NOT NULL,
            campaign VARCHAR(150) NOT NULL DEFAULT '',
            visits INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (visit_date, source, medium, campaign)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS ad_spend (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            spend_date DATE NOT NULL,
            source VARCHAR(100) NOT NULL,
            campaign VARCHAR(150) NOT NULL DEFAULT '',
            amount DECIMAL(12,2) NOT NULL,
            notes VARCHAR(255) NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_spend_date (spend_date, source)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS search_terms (
            term VARCHAR(100) NOT NULL PRIMARY KEY,
            searches INT UNSIGNED NOT NULL DEFAULT 0,
            last_results INT UNSIGNED NOT NULL DEFAULT 0,
            last_searched_at DATETIME NOT NULL,
            KEY idx_search_last (last_searched_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS seo_keywords (
            product_id INT UNSIGNED NOT NULL,
            locale VARCHAR(5) NOT NULL DEFAULT 'fr',
            keyword VARCHAR(100) NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (product_id, locale),
            CONSTRAINT fk_seo_kw_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS seo_keywords',
        'DROP TABLE IF EXISTS search_terms',
        'DROP TABLE IF EXISTS ad_spend',
        'DROP TABLE IF EXISTS campaign_visits',
        'ALTER TABLE orders DROP KEY idx_orders_utm, DROP COLUMN landing_page, DROP COLUMN utm_campaign, DROP COLUMN utm_medium, DROP COLUMN utm_source',
    ],
];
