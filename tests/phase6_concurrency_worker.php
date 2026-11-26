<?php

declare(strict_types=1);

/**
 * Worker uji konkurensi Phase 6 — dijalankan dua kali secara paralel oleh
 * tests/phase6_stock.php.
 *
 * argv[1] = product_id, argv[2] = waktu mulai (microtime absolut).
 * Kedua proses menunggu sampai waktu yang sama agar benar-benar berebut
 * baris produk yang sama di MySQL.
 */

require __DIR__ . '/bootstrap.php';

use App\Core\AppException;
use App\Services\StockService;

$productId = (int) ($argv[1] ?? 0);
$startAt = (float) ($argv[2] ?? 0);

if ($productId <= 0 || $startAt <= 0) {
    fwrite(STDERR, "argumen tidak valid\n");
    exit(2);
}

while (microtime(true) < $startAt) {
    usleep(2000);
}

try {
    $trx = (new StockService())->createOut([
        'source_or_purpose' => 'Uji konkurensi paralel',
        'notes'             => 'Dua proses keluar 10 unit dari stok 15.',
    ], [
        ['product_id' => $productId, 'qty' => 10],
    ], 1);

    echo 'OK ' . $trx['trx_number'] . "\n";
} catch (AppException $e) {
    echo 'ERR ' . $e->getMessage() . "\n";
} catch (Throwable $e) {
    echo 'FATAL ' . get_class($e) . ': ' . $e->getMessage() . "\n";
    exit(1);
}
