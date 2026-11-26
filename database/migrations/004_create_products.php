<?php

declare(strict_types=1);

/**
 * Tabel barang. stock_qty adalah cache dari ledger
 * (stock_transaction_items) dan tidak pernah diedit dari form barang.
 */
return [
    'up' => [
        "CREATE TABLE products (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sku VARCHAR(40) NOT NULL,
            name VARCHAR(150) NOT NULL,
            category_id INT UNSIGNED NOT NULL,
            description TEXT NULL,
            unit VARCHAR(20) NOT NULL DEFAULT 'pcs',
            stock_qty INT NOT NULL DEFAULT 0,
            min_stock INT NOT NULL DEFAULT 0,
            purchase_price DECIMAL(15,2) NULL,
            selling_price DECIMAL(15,2) NULL,
            storage_location VARCHAR(100) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            stock_status VARCHAR(10) GENERATED ALWAYS AS (
                CASE
                    WHEN stock_qty = 0 THEN 'out'
                    WHEN stock_qty <= min_stock THEN 'low'
                    ELSE 'in'
                END
            ) STORED,
            opening_transaction_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_products_sku (sku),
            KEY idx_products_category (category_id),
            KEY idx_products_name (name),
            KEY idx_products_active (is_active),
            KEY idx_products_status (stock_status),
            KEY idx_products_location (storage_location),
            KEY idx_products_active_stock (is_active, stock_qty),
            CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT fk_products_opening_trx FOREIGN KEY (opening_transaction_id) REFERENCES stock_transactions (id) ON DELETE SET NULL ON UPDATE CASCADE,
            CONSTRAINT chk_products_stock CHECK (stock_qty >= 0),
            CONSTRAINT chk_products_min_stock CHECK (min_stock >= 0),
            CONSTRAINT chk_products_purchase CHECK (purchase_price IS NULL OR purchase_price >= 0),
            CONSTRAINT chk_products_selling CHECK (selling_price IS NULL OR selling_price >= 0)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS products',
    ],
];
