<?php

declare(strict_types=1);

/*
 * v1.4 — visual page builder: the home page, product page templates and free landing pages are made of
 * blocks (JSON layout). A draft is edited and previewed; publishing copies it to the live layout and keeps
 * a revision that can be restored.
 */
return [
    'up' => [
        "CREATE TABLE IF NOT EXISTS pages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            kind ENUM('home','product','landing') NOT NULL,
            title VARCHAR(190) NOT NULL,
            title_ar VARCHAR(190) NULL,
            slug VARCHAR(160) NULL COMMENT 'landing pages: /p/{slug}',
            target VARCHAR(40) NOT NULL DEFAULT 'all' COMMENT 'product templates: all, family:gift, category:12, product:34',
            layout_draft MEDIUMTEXT NULL,
            layout_published MEDIUMTEXT NULL,
            is_published TINYINT(1) NOT NULL DEFAULT 0,
            seo_title VARCHAR(190) NULL,
            seo_title_ar VARCHAR(190) NULL,
            seo_description VARCHAR(320) NULL,
            seo_description_ar VARCHAR(320) NULL,
            og_image VARCHAR(255) NULL,
            noindex TINYINT(1) NOT NULL DEFAULT 0,
            show_in_footer TINYINT(1) NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NULL,
            updated_by INT UNSIGNED NULL,
            published_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pages_slug (slug),
            KEY idx_pages_kind (kind, is_published, target),
            CONSTRAINT fk_pages_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
            CONSTRAINT fk_pages_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS page_revisions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            page_id INT UNSIGNED NOT NULL,
            layout MEDIUMTEXT NOT NULL,
            label VARCHAR(120) NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_page_revisions_page (page_id, id),
            CONSTRAINT fk_page_revisions_page FOREIGN KEY (page_id) REFERENCES pages (id) ON DELETE CASCADE,
            CONSTRAINT fk_page_revisions_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS page_revisions',
        'DROP TABLE IF EXISTS pages',
    ],
];
