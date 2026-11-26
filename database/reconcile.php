<?php

declare(strict_types=1);

/**
 * CLI rekonsiliasi stok.
 *
 *   php database/reconcile.php
 *
 * Membandingkan products.stock_qty (cache) dengan SUM(qty_change) di ledger.
 * Exit code 0 bila konsisten, 1 bila ada selisih. Tidak memperbaiki otomatis.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$pdo = Database::pdo();

$sql = "SELECT p.id, p.sku, p.name, p.stock_qty AS cached,
               COALESCE(SUM(i.qty_change), 0) AS ledger
        FROM products p
        LEFT JOIN stock_transaction_items i ON i.product_id = p.id
        GROUP BY p.id, p.sku, p.name, p.stock_qty
        HAVING cached <> ledger
        ORDER BY p.sku";

try {
    $rows = $pdo->query($sql)->fetchAll();
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal menjalankan rekonsiliasi: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$totalProducts = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$totalUnits = (int) $pdo->query('SELECT COALESCE(SUM(stock_qty), 0) FROM products')->fetchColumn();
$totalItems = (int) $pdo->query('SELECT COUNT(*) FROM stock_transaction_items')->fetchColumn();

echo "SMARTA — Rekonsiliasi Stok" . PHP_EOL;
echo str_repeat('=', 60) . PHP_EOL;
printf("Produk           : %d\n", $totalProducts);
printf("Total unit stok  : %d\n", $totalUnits);
printf("Baris ledger     : %d\n", $totalItems);
echo str_repeat('-', 60) . PHP_EOL;

if ($rows === []) {
    echo "KONSISTEN: saldo semua produk sama dengan catatan ledger." . PHP_EOL;
    exit(0);
}

echo "DITEMUKAN SELISIH (" . count($rows) . " produk):" . PHP_EOL;
printf("%-14s %-32s %10s %10s %8s\n", 'SKU', 'NAMA', 'CACHE', 'LEDGER', 'SELISIH');
foreach ($rows as $row) {
    printf(
        "%-14s %-32s %10d %10d %8d\n",
        $row['sku'],
        mb_substr($row['name'], 0, 32),
        (int) $row['cached'],
        (int) $row['ledger'],
        (int) $row['cached'] - (int) $row['ledger']
    );
}

echo PHP_EOL . "Perbaiki lewat transaksi penyesuaian (adjustment), bukan UPDATE manual." . PHP_EOL;
exit(1);
