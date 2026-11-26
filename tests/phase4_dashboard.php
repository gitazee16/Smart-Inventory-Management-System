<?php

declare(strict_types=1);

/**
 * Uji Phase 4 (CLI): angka dashboard harus sama dengan query langsung
 * ke database, dan bentuk data grafik valid.
 *
 * Jalankan: php tests/phase4_dashboard.php
 */

require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Services\DashboardService;

$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;

    if ($ok) {
        $pass++;
        echo "PASS  {$name}\n";

        return;
    }

    $fail++;
    echo "FAIL  {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$pdo = Database::pdo();

try {
    $summary = DashboardService::summary();
    $stats = $summary['stats'];

    $dbProducts = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();
    $dbUnits = (int) $pdo->query('SELECT COALESCE(SUM(stock_qty), 0) FROM products WHERE is_active = 1')->fetchColumn();
    $dbLow = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE stock_status = 'low'")->fetchColumn();
    $dbOut = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE stock_status = 'out'")->fetchColumn();
    $dbCategories = (int) $pdo->query('SELECT COUNT(*) FROM categories WHERE is_active = 1')->fetchColumn();
    $dbTrx = (int) $pdo->query("SELECT COUNT(*) FROM stock_transactions WHERE status = 'posted'")->fetchColumn();

    check('Produk aktif sama dengan database', $stats['products_active'] === $dbProducts, "view={$stats['products_active']} db={$dbProducts}");
    check('Total unit stok sama dengan database', $stats['stock_units'] === $dbUnits, "view={$stats['stock_units']} db={$dbUnits}");
    check('Jumlah stok menipis sama dengan database', $stats['low_count'] === $dbLow, "view={$stats['low_count']} db={$dbLow}");
    check('Jumlah stok habis sama dengan database', $stats['out_count'] === $dbOut, "view={$stats['out_count']} db={$dbOut}");
    check('Jumlah kategori aktif sama dengan database', $stats['categories_active'] === $dbCategories);
    check('Jumlah transaksi posted sama dengan database', $stats['trx_posted'] === $dbTrx);

    $lowRows = $summary['low_stock'];
    check('Daftar stok kritis maksimal 8 baris', count($lowRows) <= 8, 'baris=' . count($lowRows));
    check('Daftar stok kritis tidak kosong', $lowRows !== []);

    $validStatus = true;
    $sortedAsc = true;
    $previous = null;
    foreach ($lowRows as $row) {
        if (!in_array($row['stock_status'], ['low', 'out'], true)) {
            $validStatus = false;
        }
        if ($previous !== null && (int) $row['stock_qty'] < $previous) {
            $sortedAsc = false;
        }
        $previous = (int) $row['stock_qty'];
    }
    check('Semua baris stok kritis berstatus low/out', $validStatus);
    check('Baris stok kritis urut dari stok terkecil', $sortedAsc);

    $recent = $summary['recent'];
    check('Transaksi terbaru maksimal 6 baris', count($recent) <= 6, 'baris=' . count($recent));
    check('Transaksi terbaru tidak kosong', $recent !== []);

    $descending = true;
    $lastTime = PHP_INT_MAX;
    foreach ($recent as $row) {
        $time = strtotime((string) $row['trx_date']);
        if ($time === false || $time > $lastTime) {
            $descending = false;
        }
        $lastTime = $time;
    }
    check('Transaksi terbaru urut terbaru dulu', $descending);

    $chart = $summary['monthly'];
    check('Grafik berisi 12 label bulan', count($chart['labels']) === 12);
    check('Grafik berisi 12 nilai masuk', count($chart['in']) === 12);
    check('Grafik berisi 12 nilai keluar', count($chart['out']) === 12);

    $allInts = true;
    foreach ([...$chart['in'], ...$chart['out']] as $value) {
        if (!is_int($value) || $value < 0) {
            $allInts = false;
        }
    }
    check('Nilai grafik berupa integer tidak negatif', $allInts);

    // Bulan berjalan harus sama dengan SUM(total_qty) di database.
    $monthIn = (int) $pdo->query(
        "SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions
         WHERE status = 'posted' AND type = 'in'
           AND DATE_FORMAT(trx_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')"
    )->fetchColumn();
    $monthOut = (int) $pdo->query(
        "SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions
         WHERE status = 'posted' AND type = 'out'
           AND DATE_FORMAT(trx_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')"
    )->fetchColumn();

    check(
        'Grafik bulan berjalan sama dengan database',
        end($chart['in']) === $monthIn && end($chart['out']) === $monthOut,
        'chart in/out=' . end($chart['in']) . '/' . end($chart['out']) . " db={$monthIn}/{$monthOut}"
    );

    check('Grafik punya minimal satu nilai > 0', array_sum($chart['in']) + array_sum($chart['out']) > 0);
} catch (Throwable $e) {
    $fail++;
    echo 'FAIL  Exception: ' . $e->getMessage() . "\n";
}

echo "\n{$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
