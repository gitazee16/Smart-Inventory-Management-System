<?php

declare(strict_types=1);

/**
 * Phase 5 — uji master data kategori & barang pada lapisan service.
 *
 * Seluruh skenario berjalan di dalam satu transaksi database yang
 * di-ROLLBACK di akhir, sehingga data demo tidak berubah.
 *
 *   php tests/phase5_masterdata.php
 */

require __DIR__ . '/bootstrap.php';

use App\Core\AppException;
use App\Core\Database;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\StockService;

$pass = 0;
$fail = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
    global $pass, $fail;

    if ($condition) {
        $pass++;
        echo "PASS  {$label}\n";
        return;
    }

    $fail++;
    echo "FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function expectException(string $label, callable $callback, string $needle = ''): void
{
    try {
        $callback();
        check($label, false, 'tidak ada exception');
    } catch (AppException $e) {
        $message = $e->getMessage();
        check($label, $needle === '' || stripos($message, $needle) !== false, $message);
    } catch (Throwable $e) {
        check($label, false, get_class($e) . ': ' . $e->getMessage());
    }
}

function scalar(string $sql, array $params = []): mixed
{
    $stmt = Database::pdo()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

$pdo = Database::pdo();
$pdo->beginTransaction();

try {
    $stamp = date('His');

    // ---------------------------------------------------------------- kategori
    $categoryId = CategoryService::create([
        'name'        => 'Uji Kategori ' . $stamp,
        'description' => 'Kategori untuk pengujian phase 5.',
        'is_active'   => 1,
    ], 1);

    check('Kategori baru tersimpan', $categoryId > 0);
    check('Kategori baru bisa dibaca', (CategoryService::find($categoryId)['name'] ?? '') === 'Uji Kategori ' . $stamp);

    expectException('Nama kategori duplikat ditolak', static function () use ($stamp): void {
        CategoryService::create(['name' => 'Uji Kategori ' . $stamp, 'description' => '', 'is_active' => 1], 1);
    }, 'sudah digunakan');

    // ------------------------------------------------------------------ barang
    $sku = 'UJI-' . $stamp;
    $productId = ProductService::create([
        'sku'              => $sku,
        'name'             => 'Barang Uji ' . $stamp,
        'category_id'      => $categoryId,
        'description'      => 'Dibuat oleh test phase 5.',
        'unit'             => 'pcs',
        'min_stock'        => 5,
        'purchase_price'   => '12500.50',
        'selling_price'    => null,
        'storage_location' => 'Rak Uji',
        'is_active'        => 1,
        'opening_stock'    => 25,
    ], 1);

    $product = ProductService::find($productId);
    check('Barang baru tersimpan', $product !== null);
    check('Stok awal 25 tercatat di products.stock_qty', (int) ($product['stock_qty'] ?? 0) === 25, 'stok=' . (int) ($product['stock_qty'] ?? -1));

    $trxNumber = (string) scalar(
        'SELECT t.trx_number FROM stock_transactions t
         JOIN stock_transaction_items i ON i.transaction_id = t.id
         WHERE i.product_id = :id AND t.type = "in" LIMIT 1',
        ['id' => $productId]
    );
    check('Stok awal membuat transaksi IN-...', str_starts_with($trxNumber, 'IN-'), 'nomor=' . $trxNumber);

    $openingId = (int) ($product['opening_transaction_id'] ?? 0);
    check('products.opening_transaction_id terisi', $openingId > 0);

    $ledger = (int) scalar('SELECT COALESCE(SUM(qty_change),0) FROM stock_transaction_items WHERE product_id = :id', ['id' => $productId]);
    check('Saldo ledger = stok (25)', $ledger === 25, 'ledger=' . $ledger);

    $source = (string) scalar('SELECT source_or_purpose FROM stock_transactions WHERE id = :id', ['id' => $openingId]);
    check('Sumber transaksi = "Saldo Awal"', $source === 'Saldo Awal', 'sumber=' . $source);

    expectException('SKU duplikat ditolak', static function () use ($sku, $categoryId): void {
        ProductService::create([
            'sku'           => $sku,
            'name'          => 'Duplikat',
            'category_id'   => $categoryId,
            'unit'          => 'pcs',
            'min_stock'     => 0,
            'is_active'     => 1,
            'opening_stock' => 0,
        ], 1);
    }, 'SKU');

    // SKU tetap unik walau barangnya nonaktif.
    ProductService::update($productId, [
        'sku'              => $sku,
        'name'             => 'Barang Uji ' . $stamp,
        'category_id'      => $categoryId,
        'description'      => 'Dibuat oleh test phase 5.',
        'unit'             => 'pcs',
        'min_stock'        => 5,
        'purchase_price'   => '12500.50',
        'selling_price'    => null,
        'storage_location' => 'Rak Uji',
        'is_active'        => 0,
    ], 1);

    expectException('SKU barang nonaktif tetap unik', static function () use ($sku, $categoryId): void {
        ProductService::create([
            'sku'           => $sku,
            'name'          => 'Duplikat nonaktif',
            'category_id'   => $categoryId,
            'unit'          => 'pcs',
            'min_stock'     => 0,
            'is_active'     => 1,
            'opening_stock' => 0,
        ], 1);
    }, 'SKU');

    // Edit tidak boleh mengubah stok.
    $afterEdit = ProductService::find($productId);
    check('Edit barang tidak mengubah stok', (int) $afterEdit['stock_qty'] === 25, 'stok=' . (int) $afterEdit['stock_qty']);

    // ------------------------------------------------------- hapus & nonaktif
    expectException('Barang bertransaksi tidak bisa dihapus', static function () use ($productId): void {
        ProductService::delete($productId, 1);
    }, 'riwayat transaksi');

    check('Barang bertransaksi masih ada', ProductService::find($productId) !== null);

    expectException('Kategori yang dipakai tidak bisa dihapus', static function () use ($categoryId): void {
        CategoryService::delete($categoryId, 1);
    }, 'masih dipakai');

    $freshProductId = ProductService::create([
        'sku'           => 'UJI-DEL-' . $stamp,
        'name'          => 'Barang Tanpa Transaksi ' . $stamp,
        'category_id'   => $categoryId,
        'unit'          => 'box',
        'min_stock'     => 0,
        'is_active'     => 1,
        'opening_stock' => 0,
    ], 1);

    check('Barang tanpa transaksi dibuat tanpa transaksi', (int) scalar(
        'SELECT COUNT(*) FROM stock_transaction_items WHERE product_id = :id',
        ['id' => $freshProductId]
    ) === 0);

    ProductService::delete($freshProductId, 1);
    check('Barang tanpa transaksi berhasil dihapus', ProductService::find($freshProductId) === null);

    // Kategori nonaktif hilang dari daftar aktif.
    $spareCategoryId = CategoryService::create([
        'name'        => 'Uji Kategori Kosong ' . $stamp,
        'description' => '',
        'is_active'   => 1,
    ], 1);

    CategoryService::toggleActive($spareCategoryId, 1);
    $activeIds = array_map('intval', array_column(CategoryService::all(true), 'id'));
    check('Kategori nonaktif tidak ada di daftar aktif', !in_array($spareCategoryId, $activeIds, true));

    CategoryService::delete($spareCategoryId, 1);
    check('Kategori kosong berhasil dihapus', CategoryService::find($spareCategoryId) === null);

    // ------------------------------------------------- filter / search / sort
    $filtered = ProductService::paginate(['q' => $sku], 1, 15);
    check('Pencarian SKU menemukan barang uji', $filtered['total'] >= 1);

    $byCategory = ProductService::paginate(['category' => $categoryId], 1, 15);
    check('Filter kategori hanya berisi barang kategori tsb', $byCategory['total'] === 1, 'total=' . $byCategory['total']);

    $low = ProductService::paginate(['category' => $categoryId, 'stock' => 'low'], 1, 15);
    check('Filter stok menipis tidak memuat stok aman', $low['total'] === 0, 'total=' . $low['total']);

    $safe = ProductService::paginate(['category' => $categoryId, 'stock' => 'in'], 1, 15);
    check('Filter stok aman memuat barang uji', $safe['total'] === 1, 'total=' . $safe['total']);

    $inactive = ProductService::paginate(['category' => $categoryId, 'active' => '0'], 1, 15);
    check('Filter status nonaktif bekerja', $inactive['total'] === 1, 'total=' . $inactive['total']);

    $noResult = ProductService::paginate(['q' => 'tidak-ada-' . $stamp], 1, 15);
    check('Pencarian tanpa hasil mengembalikan 0', $noResult['total'] === 0);

    $sorted = ProductService::paginate(['sort' => 'stock', 'dir' => 'desc', 'active' => '1'], 1, 5);
    $stocks = array_map(static fn (array $row): int => (int) $row['stock_qty'], $sorted['items']);
    $ordered = $stocks;
    rsort($ordered);
    check('Sorting stok menurun benar', $stocks === $ordered, implode(',', $stocks));
    check('Pagination membatasi 5 baris per halaman', count($sorted['items']) <= 5);

    $page2 = ProductService::paginate(['active' => '1'], 2, 5);
    check('Halaman 2 mengembalikan data berbeda', $page2['page'] === 2 && $page2['total'] > 5, 'page=' . $page2['page']);

    // ------------------------------------------------------------ konsistensi
    $diff = (int) scalar(
        'SELECT COUNT(*) FROM (
            SELECT p.id, p.stock_qty AS cached, COALESCE(SUM(i.qty_change), 0) AS ledger
            FROM products p
            LEFT JOIN stock_transaction_items i ON i.product_id = p.id
            GROUP BY p.id, p.stock_qty
            HAVING cached <> ledger
        ) AS differences'
    );
    check('Rekonsiliasi stok tetap 0 selisih', $diff === 0, 'selisih=' . $diff);

    // Histori barang memuat minimal satu baris ledger.
    check('Riwayat barang uji terbaca', count(ProductService::history($productId)) >= 1);

    // Stock out melebihi stok tetap ditolak (jalur stok tetap lewat StockService).
    $outTestId = ProductService::create([
        'sku'           => 'UJI-OUT-' . $stamp,
        'name'          => 'Barang Uji Keluar ' . $stamp,
        'category_id'   => $categoryId,
        'unit'          => 'pcs',
        'min_stock'     => 0,
        'is_active'     => 1,
        'opening_stock' => 10,
    ], 1);

    expectException('Stok keluar melebihi saldo ditolak', static function () use ($outTestId): void {
        (new StockService())->createOut([
            'source_or_purpose' => 'Uji keluar',
        ], [['product_id' => $outTestId, 'qty' => 999]], 1);
    }, 'Stok tersedia');

    check('Stok tidak berkurang setelah penolakan', (int) ProductService::find($outTestId)['stock_qty'] === 10);
} finally {
    $pdo->rollBack();
}

echo "\nHASIL: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
