<?php

declare(strict_types=1);

/**
 * Tabel pendukung: log aktivitas (append-only), notifikasi stok,
 * status baca per pengguna, dan pengaturan aplikasi.
 */
return [
    'up' => [
        "CREATE TABLE activity_logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NULL,
            user_name VARCHAR(100) NOT NULL DEFAULT 'System',
            action VARCHAR(50) NOT NULL,
            module VARCHAR(30) NOT NULL,
            description VARCHAR(500) NOT NULL DEFAULT '',
            entity_type VARCHAR(30) NULL,
            entity_id BIGINT UNSIGNED NULL,
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_logs_user (user_id),
            KEY idx_logs_action (action),
            KEY idx_logs_module (module),
            KEY idx_logs_created (created_at),
            KEY idx_logs_entity (entity_type, entity_id),
            CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE notifications (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            type VARCHAR(20) NOT NULL,
            product_id BIGINT UNSIGNED NULL,
            title VARCHAR(150) NOT NULL,
            message VARCHAR(255) NOT NULL DEFAULT '',
            dedupe_key VARCHAR(150) NOT NULL,
            resolved_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_notifications_dedupe (dedupe_key),
            KEY idx_notifications_product (product_id),
            KEY idx_notifications_created (created_at),
            CONSTRAINT fk_notifications_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE notification_reads (
            notification_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            read_at DATETIME NOT NULL,
            PRIMARY KEY (notification_id, user_id),
            KEY idx_reads_user (user_id),
            CONSTRAINT fk_reads_notification FOREIGN KEY (notification_id) REFERENCES notifications (id) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_reads_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE settings (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `key` VARCHAR(60) NOT NULL,
            `value` TEXT NULL,
            `type` ENUM('string','int','bool','json') NOT NULL DEFAULT 'string',
            `group` VARCHAR(30) NOT NULL DEFAULT 'app',
            updated_by BIGINT UNSIGNED NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_settings_key (`key`),
            CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS settings',
        'DROP TABLE IF EXISTS notification_reads',
        'DROP TABLE IF EXISTS notifications',
        'DROP TABLE IF EXISTS activity_logs',
    ],
];
