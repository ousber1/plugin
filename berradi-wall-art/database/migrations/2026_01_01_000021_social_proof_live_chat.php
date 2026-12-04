<?php

declare(strict_types=1);

/*
 * v2.7 — "Achats récents" entered by the shop for real sales made outside the website (WhatsApp, shop, phone,
 * social networks, fairs) and the website's own live chat (conversations with visitors, answered from the back office).
 */
return [
    'up' => [
        "CREATE TABLE IF NOT EXISTS social_proof_entries (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id INT UNSIGNED NOT NULL,
            city VARCHAR(80) NULL,
            channel ENUM('whatsapp','shop','phone','instagram','facebook','fair','other') NOT NULL DEFAULT 'whatsapp' COMMENT 'where the real sale was made',
            sold_at DATETIME NOT NULL COMMENT 'date of the real sale (never in the future)',
            reference VARCHAR(120) NULL COMMENT 'internal proof: invoice, WhatsApp chat, receipt… (never shown)',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_sp_sold (is_active, sold_at),
            CONSTRAINT fk_sp_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chat_conversations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            token_hash CHAR(64) NOT NULL COMMENT 'sha256 of the visitor cookie',
            customer_id INT UNSIGNED NULL,
            name VARCHAR(80) NULL,
            contact VARCHAR(120) NULL COMMENT 'e-mail or phone given by the visitor',
            locale VARCHAR(5) NOT NULL DEFAULT 'fr',
            page VARCHAR(255) NULL COMMENT 'page where the chat started',
            status ENUM('open','closed') NOT NULL DEFAULT 'open',
            unread_staff INT UNSIGNED NOT NULL DEFAULT 0,
            unread_visitor INT UNSIGNED NOT NULL DEFAULT 0,
            ip_hash CHAR(64) NULL,
            last_message_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_chat_token (token_hash),
            KEY idx_chat_status (status, last_message_at),
            KEY idx_chat_customer (customer_id),
            CONSTRAINT fk_chat_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS chat_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            conversation_id INT UNSIGNED NOT NULL,
            sender ENUM('visitor','staff','system') NOT NULL,
            user_id INT UNSIGNED NULL COMMENT 'team member who answered',
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_chatmsg_conv (conversation_id, id),
            CONSTRAINT fk_chatmsg_conv FOREIGN KEY (conversation_id) REFERENCES chat_conversations (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS chat_messages',
        'DROP TABLE IF EXISTS chat_conversations',
        'DROP TABLE IF EXISTS social_proof_entries',
    ],
];
