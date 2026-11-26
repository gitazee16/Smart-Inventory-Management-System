<?php

declare(strict_types=1);

/**
 * Stock ledger: setiap perubahan stok tercatat di sini.
 * Saldo ledger per produk = SUM(qty_change) dan harus sama dengan products.stock_qty.
 */
return [
    'up' => [
        "CREATE TABLE stock_transaction_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            transaction_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            qty INT UNSIGNED NOT NULL,
            qty_change INT NOT NULL,
            stock_before INT NOT NULL,
            stock_after INT NOT NULL,
            unit_cost DECIMAL(15,2) NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_items_transaction_product (transaction_id, product_id),
            KEY idx_items_product (product_id),
            KEY idx_items_created (created_at),
            CONSTRAINT fk_items_transaction FOREIGN KEY (transaction_id) REFERENCES stock_transactions (id) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT chk_items_qty CHECK (qty > 0),
            CONSTRAINT chk_items_change CHECK (qty_change <> 0),
            CONSTRAINT chk_items_stock_before CHECK (stock_before >= 0),
            CONSTRAINT chk_items_stock_after CHECK (stock_after >= 0)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        'DROP TABLE IF EXISTS stock_transaction_items',
    ],
];
