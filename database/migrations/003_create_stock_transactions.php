<?php

declare(strict_types=1);

/**
 * Header dokumen transaksi stok (masuk/keluar/penyesuaian/koreksi).
 * Dibuat sebelum products karena products.opening_transaction_id menunjuk ke sini.
 */
return [
    'up' => [
        "CREATE TABLE stock_transactions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            trx_number VARCHAR(30) NOT NULL,
            type ENUM('in','out','adjustment','reversal') NOT NULL,
            status ENUM('posted','reversed') NOT NULL DEFAULT 'posted',
            trx_date DATETIME NOT NULL,
            source_or_purpose VARCHAR(150) NULL,
            recipient VARCHAR(100) NULL,
            notes VARCHAR(255) NULL,
            total_lines INT UNSIGNED NOT NULL DEFAULT 0,
            total_qty INT UNSIGNED NOT NULL DEFAULT 0,
            created_by BIGINT UNSIGNED NULL,
            reversed_by BIGINT UNSIGNED NULL,
            reversed_at DATETIME NULL,
            reversal_reason VARCHAR(255) NULL,
            reversal_of_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_transactions_number (trx_number),
            UNIQUE KEY uk_transactions_reversal_of (reversal_of_id),
            KEY idx_transactions_type_date (type, trx_date),
            KEY idx_transactions_date (trx_date),
            KEY idx_transactions_user (created_by),
            KEY idx_transactions_status (status),
            CONSTRAINT fk_transactions_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT fk_transactions_reversed_by FOREIGN KEY (reversed_by) REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT fk_transactions_reversal_of FOREIGN KEY (reversal_of_id) REFERENCES stock_transactions (id) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS stock_transactions',
    ],
];
