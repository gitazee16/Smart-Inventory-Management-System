<?php

declare(strict_types=1);

/**
 * CLI seeder.
 *
 *   php database/seed.php           isi data demo (hanya bila database kosong)
 *   php database/seed.php --fresh   hapus data demo lalu isi ulang
 *
 * Peringatan: jangan jalankan pada database produksi.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/database/seeders/DatabaseSeeder.php';

use App\Core\Database;

$fresh = in_array('--fresh', $argv, true);

$tables = ['users', 'categories', 'products', 'stock_transactions'];
$existing = [];
foreach ($tables as $table) {
    $existing[$table] = (int) Database::pdo()->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
}

if (array_sum($existing) > 0 && !$fresh) {
    fwrite(STDERR, "Database sudah berisi data. Gunakan --fresh untuk mengisi ulang data demo.\n");
    foreach ($existing as $table => $count) {
        fwrite(STDERR, sprintf("  %-20s %d baris\n", $table, $count));
    }
    exit(1);
}

if ($fresh) {
    $confirmed = in_array('--force', $argv, true);
    if (!$confirmed && PHP_SAPI === 'cli' && defined('STDIN')) {
        fwrite(STDOUT, "Semua data demo akan dihapus. Lanjutkan? (ketik YA): ");
        $answer = trim((string) fgets(STDIN));
        if (strtoupper($answer) !== 'YA') {
            echo "Dibatalkan.\n";
            exit(1);
        }
    }

    DatabaseSeeder::truncate();
    echo "Data lama dibersihkan.\n";
}

$startedAt = microtime(true);
$result = DatabaseSeeder::run();

echo "Seeder selesai dalam " . number_format(microtime(true) - $startedAt, 2) . " detik.\n\n";

echo "Akun demo (lokal):\n";
foreach ($result['users'] as $username => $password) {
    printf("  %-10s %s\n", $username, $password);
}
echo "\nGanti password akun demo sebelum dipakai di production.\n\n";

printf("Transaksi dibuat : %d dokumen\n", count($result['transactions']));
printf("Produk           : %d\n", (int) Database::pdo()->query('SELECT COUNT(*) FROM products')->fetchColumn());
printf("Kategori         : %d\n", (int) Database::pdo()->query('SELECT COUNT(*) FROM categories')->fetchColumn());
printf("Baris ledger     : %d\n", (int) Database::pdo()->query('SELECT COUNT(*) FROM stock_transaction_items')->fetchColumn());
