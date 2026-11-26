<?php

declare(strict_types=1);

/**
 * Phase 6 — uji inti transaksi stok.
 *
 * 1) Uji perilaku StockService & TransactionService di dalam satu transaksi
 *    database yang di-ROLLBACK di akhir (data demo tidak berubah).
 * 2) Uji konkurensi memakai dua proses PHP terpisah yang benar-benar paralel
 *    (data uji ini di-commit lalu dibersihkan di akhir).
 *
 *   php tests/phase6_stock.php
 */

require __DIR__ . '/bootstrap.php';

use App\Core\AppException;
use App\Core\Database;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\StockService;
use App\Services\TransactionService;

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
    global $pass, $fail;

    try {
        $callback();
        check($label, false, 'tidak ada exception');
    } catch (AppException $e) {
        check($label, $needle === '' || stripos($e->getMessage(), $needle) !== false, $e->getMessage());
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

function stockOf(int $productId): int
{
    return (int) scalar('SELECT stock_qty FROM products WHERE id = :id', ['id' => $productId]);
}

$pdo = Database::pdo();
$pdo->beginTransaction();

try {
    $stamp = date('His');
    $service = new StockService();

    $categoryId = CategoryService::create([
        'name'        => 'Uji Transaksi ' . $stamp,
        'description' => 'Kategori pengujian phase 6.',
        'is_active'   => 1,
    ], 1);

    $productA = ProductService::create([
        'sku'           => 'UJI-A-' . $stamp,
        'name'          => 'Barang A ' . $stamp,
        'category_id'   => $categoryId,
        'unit'          => 'pcs',
        'min_stock'     => 2,
        'is_active'     => 1,
        'opening_stock' => 20,
    ], 1);

    $productB = ProductService::create([
        'sku'           => 'UJI-B-' . $stamp,
        'name'          => 'Barang B ' . $stamp,
        'category_id'   => $categoryId,
        'unit'          => 'box',
        'min_stock'     => 2,
        'is_active'     => 1,
        'opening_stock' => 10,
    ], 1);

    // -------------------------------------------------------------- barang masuk
    $in = $service->createIn([
        'trx_date'          => date('Y-m-d'),
        'source_or_purpose' => 'Pembelian uji',
        'recipient'         => 'Pemasok Uji',
        'notes'             => 'Uji phase 6',
    ], [
        ['product_id' => $productA, 'qty' => 5, 'unit_cost' => 1000],
        ['product_id' => $productB, 'qty' => 4, 'unit_cost' => 2500],
    ], 1);

    check('Transaksi masuk tersimpan dengan nomor IN-', str_starts_with((string) $in['trx_number'], 'IN-'), (string) $in['trx_number']);
    check('Stok A naik tepat 20 + 5 = 25', stockOf($productA) === 25, 'stok=' . stockOf($productA));
    check('Stok B naik tepat 10 + 4 = 14', stockOf($productB) === 14, 'stok=' . stockOf($productB));

    $headerStmt = Database::pdo()->prepare('SELECT * FROM stock_transactions WHERE id = :id');
    $headerStmt->execute(['id' => $in['id']]);
    $header = $headerStmt->fetch() ?: [];
    check('Header total_lines = 2', (int) ($header['total_lines'] ?? 0) === 2, 'lines=' . (int) ($header['total_lines'] ?? -1));
    check('Header total_qty = 9', (int) ($header['total_qty'] ?? 0) === 9, 'qty=' . (int) ($header['total_qty'] ?? -1));
    check('Header berstatus posted', (string) ($header['status'] ?? '') === 'posted');

    $itemA = Database::pdo()->prepare(
        'SELECT qty_change, stock_before, stock_after FROM stock_transaction_items
         WHERE transaction_id = :trx AND product_id = :product'
    );
    $itemA->execute(['trx' => $in['id'], 'product' => $productA]);
    $rowA = $itemA->fetch();
    check(
        'Ledger item A: before 20 → after 25',
        (int) $rowA['stock_before'] === 20 && (int) $rowA['stock_after'] === 25,
        $rowA['stock_before'] . '→' . $rowA['stock_after']
    );
    check('Ledger item A qty_change = +5', (int) $rowA['qty_change'] === 5);

    // ------------------------------------------------------------- barang keluar
    $out = $service->createOut([
        'trx_date'          => date('Y-m-d'),
        'source_or_purpose' => 'Pemakaian uji',
        'recipient'         => 'Divisi Uji',
    ], [
        ['product_id' => $productA, 'qty' => 3],
        ['product_id' => $productB, 'qty' => 2],
    ], 1);

    check('Stok A turun 25 - 3 = 22', stockOf($productA) === 22, 'stok=' . stockOf($productA));
    check('Stok B turun 14 - 2 = 12', stockOf($productB) === 12, 'stok=' . stockOf($productB));
    check('Nomor keluar berawalan OUT-', str_starts_with((string) $out['trx_number'], 'OUT-'), (string) $out['trx_number']);

    // ------------------------------------------------- keluar melebihi stok
    $headersBefore = (int) scalar('SELECT COUNT(*) FROM stock_transactions');

    expectException('Keluar melebihi stok ditolak', static function () use ($service, $productA): void {
        $service->createOut(['source_or_purpose' => 'Uji gagal'], [['product_id' => $productA, 'qty' => 999]], 1);
    }, 'Stok tersedia');

    check('Stok A tidak berubah setelah penolakan', stockOf($productA) === 22, 'stok=' . stockOf($productA));
    check('Tidak ada header transaksi baru setelah penolakan', (int) scalar('SELECT COUNT(*) FROM stock_transactions') === $headersBefore);
    check('Tidak ada item ledger baru setelah penolakan', (int) scalar(
        'SELECT COUNT(*) FROM stock_transaction_items i JOIN stock_transactions t ON t.id = i.transaction_id
         WHERE t.source_or_purpose = "Uji gagal"'
    ) === 0);

    // ------------------------------------------- duplikat barang dalam dokumen
    expectException('Barang duplikat dalam satu dokumen ditolak', static function () use ($service, $productA): void {
        $service->createOut(['source_or_purpose' => 'Uji duplikat'], [
            ['product_id' => $productA, 'qty' => 1],
            ['product_id' => $productA, 'qty' => 2],
        ], 1);
    }, 'tidak boleh muncul lebih dari sekali');

    // ------------------------------- gagal di tengah: rollback tanpa sisa data
    $itemsBefore = (int) scalar('SELECT COUNT(*) FROM stock_transaction_items');

    expectException('Barang tidak valid di baris kedua menggagalkan seluruh dokumen', static function () use ($service, $productA): void {
        $service->createIn(['source_or_purpose' => 'Uji rollback'], [
            ['product_id' => $productA, 'qty' => 2],
            ['product_id' => 99999999, 'qty' => 1],
        ], 1);
    }, 'tidak ditemukan');

    check('Rollback: stok A tetap 22', stockOf($productA) === 22, 'stok=' . stockOf($productA));
    check('Rollback: jumlah header tidak bertambah', (int) scalar('SELECT COUNT(*) FROM stock_transactions') === $headersBefore);
    check('Rollback: jumlah item tidak bertambah', (int) scalar('SELECT COUNT(*) FROM stock_transaction_items') === $itemsBefore);
    check('Rollback: tidak ada dokumen "Uji rollback"', (int) scalar(
        'SELECT COUNT(*) FROM stock_transactions WHERE source_or_purpose = "Uji rollback"'
    ) === 0);

    // -------------------------------------------------------------- koreksi
    $reversal = $service->reverse((int) $out['id'], 'Salah input jumlah keluar', 1);

    check('Dokumen koreksi bernomor REV-', str_starts_with((string) $reversal['trx_number'], 'REV-'), (string) $reversal['trx_number']);
    check('Koreksi keluar mengembalikan stok A ke 25', stockOf($productA) === 25, 'stok=' . stockOf($productA));
    check('Koreksi keluar mengembalikan stok B ke 14', stockOf($productB) === 14, 'stok=' . stockOf($productB));
    check('Transaksi asli berstatus reversed', (string) scalar(
        'SELECT status FROM stock_transactions WHERE id = :id',
        ['id' => $out['id']]
    ) === 'reversed');
    check('Transaksi asli tetap ada (tidak dihapus)', (int) scalar(
        'SELECT COUNT(*) FROM stock_transactions WHERE id = :id',
        ['id' => $out['id']]
    ) === 1);
    check('Koreksi menunjuk transaksi asli', (int) scalar(
        'SELECT reversal_of_id FROM stock_transactions WHERE id = :id',
        ['id' => $reversal['id']]
    ) === (int) $out['id']);

    expectException('Koreksi ganda ditolak', static function () use ($service, $out): void {
        $service->reverse((int) $out['id'], 'Coba koreksi dua kali', 1);
    }, 'sudah pernah dikoreksi');

    expectException('Alasan koreksi kosong ditolak', static function () use ($service, $in): void {
        $service->reverse((int) $in['id'], '   ', 1);
    }, 'wajib diisi');

    expectException('Alasan koreksi kurang dari 10 karakter ditolak', static function () use ($service, $in): void {
        $service->reverse((int) $in['id'], 'lima!', 1);
    }, 'minimal 10 karakter');

    // Tepat 9 karakter juga harus ditolak: batas 10 karakter terkunci di kedua sisi.
    expectException('Alasan koreksi tepat 9 karakter ditolak', static function () use ($service, $in): void {
        $service->reverse((int) $in['id'], '123456789', 1);
    }, 'minimal 10 karakter');

    check('Transaksi tetap posted setelah alasan ditolak', (string) scalar(
        'SELECT status FROM stock_transactions WHERE id = :id',
        ['id' => $in['id']]
    ) === 'posted');

    // Batas tepat 10 karakter harus diterima.
    $boundaryStock = stockOf($productA);
    $boundaryIn = $service->createIn(
        ['source_or_purpose' => 'Uji batas alasan'],
        [['product_id' => $productA, 'qty' => 1]],
        1
    );
    $boundaryReversal = $service->reverse((int) $boundaryIn['id'], '1234567890', 1);
    check('Alasan koreksi tepat 10 karakter diterima', str_starts_with((string) $boundaryReversal['trx_number'], 'REV-'), (string) $boundaryReversal['trx_number']);
    check('Koreksi batas mengembalikan stok', stockOf($productA) === $boundaryStock, 'stok=' . stockOf($productA));
    check('Transaksi batas berstatus reversed', (string) scalar(
        'SELECT status FROM stock_transactions WHERE id = :id',
        ['id' => $boundaryIn['id']]
    ) === 'reversed');

    // Koreksi barang masuk yang stoknya sudah habis harus ditolak.
    $productC = ProductService::create([
        'sku'           => 'UJI-C-' . $stamp,
        'name'          => 'Barang C ' . $stamp,
        'category_id'   => $categoryId,
        'unit'          => 'pcs',
        'min_stock'     => 0,
        'is_active'     => 1,
        'opening_stock' => 3,
    ], 1);

    $openingTrx = (int) scalar('SELECT opening_transaction_id FROM products WHERE id = :id', ['id' => $productC]);
    $service->createOut(['source_or_purpose' => 'Habiskan stok C'], [['product_id' => $productC, 'qty' => 3]], 1);
    check('Stok C habis (0)', stockOf($productC) === 0);

    $reversalsBefore = (int) scalar('SELECT COUNT(*) FROM stock_transactions WHERE type = "reversal"');
    expectException('Koreksi masuk ditolak bila stok tidak cukup', static function () use ($service, $openingTrx): void {
        $service->reverse($openingTrx, 'Batalkan saldo awal', 1);
    }, 'tidak cukup');

    check('Stok C tetap 0 setelah koreksi ditolak', stockOf($productC) === 0);
    check('Tidak ada dokumen koreksi baru', (int) scalar('SELECT COUNT(*) FROM stock_transactions WHERE type = "reversal"') === $reversalsBefore);
    check('Transaksi saldo awal tetap posted', (string) scalar(
        'SELECT status FROM stock_transactions WHERE id = :id',
        ['id' => $openingTrx]
    ) === 'posted');

    // --------------------------------------------------- notifikasi low stock
    $productD = ProductService::create([
        'sku'           => 'UJI-D-' . $stamp,
        'name'          => 'Barang D ' . $stamp,
        'category_id'   => $categoryId,
        'unit'          => 'pcs',
        'min_stock'     => 10,
        'is_active'     => 1,
        'opening_stock' => 12,
    ], 1);

    check('Stok di atas minimum belum membuat notifikasi', (int) scalar(
        'SELECT COUNT(*) FROM notifications WHERE product_id = :id AND type = "low_stock"',
        ['id' => $productD]
    ) === 0);

    $service->createOut(['source_or_purpose' => 'Uji low stock'], [['product_id' => $productD, 'qty' => 5]], 1);
    $service->createOut(['source_or_purpose' => 'Uji low stock lagi'], [['product_id' => $productD, 'qty' => 1]], 1);

    $notifCount = (int) scalar(
        'SELECT COUNT(*) FROM notifications WHERE product_id = :id AND type = "low_stock"',
        ['id' => $productD]
    );
    check('Notifikasi low stock dibuat saat stok ≤ minimum', $notifCount === 1, 'notif=' . $notifCount);
    check('Notifikasi tidak duplikat di hari yang sama', (int) scalar(
        'SELECT COUNT(*) FROM notifications WHERE product_id = :id AND dedupe_key LIKE :key',
        ['id' => $productD, 'key' => 'low-stock:' . $productD . ':%']
    ) === 1);

    $service->createIn(['source_or_purpose' => 'Uji pulih'], [['product_id' => $productD, 'qty' => 6]], 1);
    check('Stok pulih di atas minimum (12)', stockOf($productD) === 12, 'stok=' . stockOf($productD));
    check('Notifikasi low stock ter-resolve saat stok normal', scalar(
        'SELECT resolved_at FROM notifications WHERE product_id = :id AND type = "low_stock" LIMIT 1',
        ['id' => $productD]
    ) !== null);

    // ------------------------------------------------- riwayat & filter
    $byNumber = TransactionService::paginate(['q' => (string) $in['trx_number']], 1, 15);
    check('Pencarian nomor dokumen menemukan transaksi', $byNumber['total'] === 1, 'total=' . $byNumber['total']);

    $typeIn = TransactionService::paginate(['type' => 'in', 'q' => (string) $in['trx_number']], 1, 15);
    check('Filter jenis barang masuk bekerja', $typeIn['total'] === 1);

    $typeOut = TransactionService::paginate(['type' => 'out', 'q' => (string) $in['trx_number']], 1, 15);
    check('Filter jenis barang keluar mengecualikan dokumen masuk', $typeOut['total'] === 0);

    $byDate = TransactionService::paginate([
        'date_from' => date('Y-m-d'),
        'date_to'   => date('Y-m-d'),
        'q'         => (string) $in['trx_number'],
    ], 1, 15);
    check('Filter tanggal hari ini menemukan dokumen', $byDate['total'] === 1);

    $byUser = TransactionService::paginate(['user' => 1, 'q' => (string) $in['trx_number']], 1, 15);
    check('Filter pengguna menemukan dokumen', $byUser['total'] === 1);

    $detail = TransactionService::find((int) $out['id']);
    check('Detail transaksi memuat 2 baris barang', count($detail['items'] ?? []) === 2, 'baris=' . count($detail['items'] ?? []));
    check('Detail transaksi menampilkan nomor koreksi', ($detail['correction_number'] ?? null) === $reversal['trx_number']);

    $reversalDetail = TransactionService::find((int) $reversal['id']);
    check('Detail koreksi menampilkan transaksi asli', ($reversalDetail['reversal_of_number'] ?? null) === $out['trx_number']);
    check('Detail koreksi total unit = 5', (int) ($reversalDetail['total_qty'] ?? 0) === 5, 'qty=' . (int) ($reversalDetail['total_qty'] ?? -1));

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
    check('Rekonsiliasi stok 0 selisih', $diff === 0, 'selisih=' . $diff);
} finally {
    $pdo->rollBack();
}

// =====================================================================
// Konkurensi: dua proses benar-benar paralel, data di-commit lalu dibersihkan.
// =====================================================================
$worker = __DIR__ . '/phase6_concurrency_worker.php';
$stamp = date('His');
$concurrencyCreated = false;
$cleanupIds = [];
$productId = 0;

try {
    $categoryId = CategoryService::create([
        'name'        => 'Uji Konkurensi ' . $stamp,
        'description' => 'Kategori uji konkurensi phase 6.',
        'is_active'   => 1,
    ], 1);
    $concurrencyCreated = true;

    $productId = ProductService::create([
        'sku'           => 'UJI-CONC-' . $stamp,
        'name'          => 'Barang Konkurensi ' . $stamp,
        'category_id'   => $categoryId,
        'unit'          => 'pcs',
        'min_stock'     => 0,
        'is_active'     => 1,
        'opening_stock' => 15,
    ], 1);

    $startAt = microtime(true) + 1.5;
    $processes = [];

    foreach ([1, 2] as $slot) {
        $command = [PHP_BINARY, $worker, (string) $productId, sprintf('%.6F', $startAt)];
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes);

        if (!is_resource($process)) {
            check('Proses konkurensi #' . $slot . ' berhasil dijalankan', false, 'proc_open gagal');
            continue;
        }

        $processes[] = ['proc' => $process, 'pipes' => $pipes];
    }

    check('Dua proses konkurensi berjalan', count($processes) === 2, 'jumlah=' . count($processes));

    $outputs = [];
    foreach ($processes as $entry) {
        $stdout = stream_get_contents($entry['pipes'][1]) ?: '';
        $stderr = stream_get_contents($entry['pipes'][2]) ?: '';
        fclose($entry['pipes'][1]);
        fclose($entry['pipes'][2]);
        proc_close($entry['proc']);
        $outputs[] = trim($stdout . "\n" . $stderr);
    }

    $success = 0;
    $rejected = 0;
    foreach ($outputs as $output) {
        echo '      proses: ' . str_replace("\n", ' | ', $output) . "\n";
        if (str_starts_with($output, 'OK')) {
            $success++;
        }
        if (str_starts_with($output, 'ERR') && stripos($output, 'Stok tersedia') !== false) {
            $rejected++;
        }
    }

    check('Konkurensi: tepat satu proses berhasil', $success === 1, 'sukses=' . $success);
    check('Konkurensi: tepat satu proses ditolak karena stok', $rejected === 1, 'ditolak=' . $rejected);
    check('Konkurensi: stok akhir 15 - 10 = 5', stockOf($productId) === 5, 'stok=' . stockOf($productId));

    $concurrencyDiff = (int) scalar(
        'SELECT COUNT(*) FROM (
            SELECT p.id, p.stock_qty AS cached, COALESCE(SUM(i.qty_change), 0) AS ledger
            FROM products p
            LEFT JOIN stock_transaction_items i ON i.product_id = p.id
            WHERE p.id = :id
            GROUP BY p.id, p.stock_qty
            HAVING cached <> ledger
        ) AS differences',
        ['id' => $productId]
    );
    check('Konkurensi: ledger cocok dengan stok', $concurrencyDiff === 0, 'selisih=' . $concurrencyDiff);

    $outCount = (int) scalar(
        'SELECT COUNT(*) FROM stock_transaction_items WHERE product_id = :id AND qty_change < 0',
        ['id' => $productId]
    );
    check('Konkurensi: hanya satu dokumen keluar tercatat', $outCount === 1, 'dokumen=' . $outCount);
} catch (Throwable $e) {
    check('Uji konkurensi berjalan tanpa error tak terduga', false, get_class($e) . ': ' . $e->getMessage());
} finally {
    if ($productId > 0) {
        $stmt = Database::pdo()->prepare('SELECT DISTINCT transaction_id FROM stock_transaction_items WHERE product_id = ?');
        $stmt->execute([$productId]);
        $cleanupIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        Database::pdo()->prepare('DELETE FROM stock_transaction_items WHERE product_id = ?')->execute([$productId]);
        Database::pdo()->prepare('DELETE FROM products WHERE id = ?')->execute([$productId]);
    }

    if ($cleanupIds !== []) {
        $in = implode(', ', array_fill(0, count($cleanupIds), '?'));
        Database::pdo()->prepare('UPDATE stock_transactions SET reversal_of_id = NULL WHERE id IN (' . $in . ')')
            ->execute($cleanupIds);
        Database::pdo()->prepare('DELETE FROM stock_transactions WHERE id IN (' . $in . ')')->execute($cleanupIds);
    }

    if ($concurrencyCreated && isset($categoryId)) {
        Database::pdo()->prepare('DELETE FROM categories WHERE id = ?')->execute([$categoryId]);
    }

    $remaining = (int) scalar('SELECT COUNT(*) FROM products WHERE sku LIKE "UJI-%"');
    check('Data uji konkurensi dibersihkan', $remaining === 0, 'sisa=' . $remaining);
}

echo "\nHASIL: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
