<?php

declare(strict_types=1);

/**
 * Uji integritas fondasi & stok (Phase 2).
 *
 *   php tests/phase2_integrity.php
 *
 * Menguji: status stok data demo, penolakan stok tidak cukup, rollback
 * dokumen, penolakan barang ganda, perubahan stok yang benar, nomor unik,
 * activity log, dan rekonsiliasi. Transaksi uji dibungkus transaksi
 * database lalu di-ROLLBACK sehingga data demo tidak berubah.
 *
 * Exit code 0 = semua lulus.
 */

require __DIR__ . '/bootstrap.php';

use App\Core\AppException;
use App\Core\Database;
use App\Services\StockService;

$pdo = Database::pdo();
$service = new StockService();
$adminId = (int) $pdo->query("SELECT id FROM users WHERE username = 'admin'")->fetchColumn();

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;

    if ($ok) {
        $pass++;
        echo "PASS  {$label}\n";
        return;
    }

    $fail++;
    echo "FAIL  {$label}" . ($detail !== '' ? "  ({$detail})" : '') . "\n";
}

// 1. Status stok sesuai skenario data demo.
$counts = $pdo->query('SELECT stock_status, COUNT(*) c FROM products GROUP BY stock_status')->fetchAll(PDO::FETCH_KEY_PAIR);
check('Low stock = 5 produk', (int) ($counts['low'] ?? 0) === 5, 'dapat ' . ($counts['low'] ?? 0));
check('Out of stock = 1 produk', (int) ($counts['out'] ?? 0) === 1, 'dapat ' . ($counts['out'] ?? 0));
check('In stock = 14 produk', (int) ($counts['in'] ?? 0) === 14, 'dapat ' . ($counts['in'] ?? 0));

$low = $pdo->query("SELECT sku, stock_qty, min_stock FROM products WHERE stock_status = 'low' ORDER BY sku")->fetchAll();
$lowText = [];
foreach ($low as $row) {
    $lowText[] = $row['sku'] . '(' . $row['stock_qty'] . '/' . $row['min_stock'] . ')';
}
echo '      low stock: ' . implode(' ', $lowText) . "\n";

$out = $pdo->query("SELECT sku FROM products WHERE stock_status = 'out'")->fetchAll(PDO::FETCH_COLUMN);
check('Out of stock = ATK-005', $out === ['ATK-005'], implode(',', $out));

// 2. Transaksi keluar melebihi stok ditolak tanpa perubahan data.
$product = $pdo->query("SELECT * FROM products WHERE sku = 'ATK-007'")->fetch();
$before = (int) $product['stock_qty'];
$trxBefore = (int) $pdo->query('SELECT COUNT(*) FROM stock_transactions')->fetchColumn();
$itemBefore = (int) $pdo->query('SELECT COUNT(*) FROM stock_transaction_items')->fetchColumn();
$message = '';

try {
    $service->createOut([
        'source_or_purpose' => 'Uji stok tidak cukup',
        'recipient'         => 'Divisi Uji',
    ], [
        ['product_id' => (int) $product['id'], 'qty' => $before + 1],
    ], $adminId);
} catch (AppException $e) {
    $message = $e->getMessage();
}

$after = (int) $pdo->query('SELECT stock_qty FROM products WHERE id = ' . (int) $product['id'])->fetchColumn();
check('Keluar melebihi stok ditolak', $message !== '');
check('Pesan menyebut stok tersedia', str_contains($message, 'Stok tersedia'), $message);
echo "      pesan: {$message}\n";
check('Stok tidak berubah setelah penolakan', $before === $after, "{$before} vs {$after}");
check('Tidak ada header transaksi baru', (int) $pdo->query('SELECT COUNT(*) FROM stock_transactions')->fetchColumn() === $trxBefore);
check('Tidak ada item ledger baru', (int) $pdo->query('SELECT COUNT(*) FROM stock_transaction_items')->fetchColumn() === $itemBefore);

// 3. Rollback: item kedua tidak valid -> seluruh dokumen batal.
$valid = $pdo->query("SELECT * FROM products WHERE sku = 'ATK-006'")->fetch();
$stockBefore = (int) $valid['stock_qty'];
$trxBefore = (int) $pdo->query('SELECT COUNT(*) FROM stock_transactions')->fetchColumn();
$message = '';

try {
    $service->createIn([
        'source_or_purpose' => 'Uji rollback',
    ], [
        ['product_id' => (int) $valid['id'], 'qty' => 5],
        ['product_id' => 999999, 'qty' => 3],
    ], $adminId);
} catch (AppException $e) {
    $message = $e->getMessage();
}

$stockAfter = (int) $pdo->query('SELECT stock_qty FROM products WHERE id = ' . (int) $valid['id'])->fetchColumn();
check('Dokumen dengan item tidak valid ditolak', $message !== '', $message);
check('Rollback: stok item pertama tidak berubah', $stockBefore === $stockAfter, "{$stockBefore} vs {$stockAfter}");
check('Rollback: tidak ada header tersimpan', (int) $pdo->query('SELECT COUNT(*) FROM stock_transactions')->fetchColumn() === $trxBefore);

// 4. Barang ganda dalam satu dokumen ditolak.
$message = '';
try {
    $service->createIn(['source_or_purpose' => 'Uji duplikat'], [
        ['product_id' => (int) $valid['id'], 'qty' => 1],
        ['product_id' => (int) $valid['id'], 'qty' => 2],
    ], $adminId);
} catch (AppException $e) {
    $message = $e->getMessage();
}
check('Barang ganda dalam satu dokumen ditolak', $message !== '', $message);

// 5. Transaksi sah mengubah saldo tepat. Dibungkus transaksi lalu di-ROLLBACK
//    agar data demo tetap bersih.
$stockBefore = (int) $valid['stock_qty'];
$pdo->beginTransaction();

try {
    $in = $service->createIn(['source_or_purpose' => 'Uji masuk sah'], [
        ['product_id' => (int) $valid['id'], 'qty' => 7],
    ], $adminId);
    $mid = (int) $pdo->query('SELECT stock_qty FROM products WHERE id = ' . (int) $valid['id'])->fetchColumn();

    $out = $service->createOut(['source_or_purpose' => 'Uji keluar sah', 'recipient' => 'Divisi Uji'], [
        ['product_id' => (int) $valid['id'], 'qty' => 2],
    ], $adminId);
    $end = (int) $pdo->query('SELECT stock_qty FROM products WHERE id = ' . (int) $valid['id'])->fetchColumn();

    $log = $pdo->query("SELECT description FROM activity_logs WHERE action IN ('stock.in','stock.out') ORDER BY id DESC LIMIT 1")->fetchColumn();
    $leak = (int) $pdo->query("SELECT COUNT(*) FROM activity_logs WHERE description LIKE '%password%' OR description LIKE '$2y$%'")->fetchColumn();
} finally {
    $pdo->rollBack();
}

check('Masuk menambah stok tepat 7', $mid === $stockBefore + 7, "{$stockBefore} -> {$mid}");
check('Keluar mengurangi stok tepat 2', $end === $mid - 2, "{$mid} -> {$end}");
check('Nomor transaksi unik', $in['trx_number'] !== $out['trx_number']);
echo "      nomor: {$in['trx_number']} / {$out['trx_number']}\n";
check('Activity log transaksi tercatat', is_string($log) && $log !== '');
check('Log tidak memuat password/hash', $leak === 0);
check('Data demo tetap (stok kembali setelah rollback)', (int) $pdo->query('SELECT stock_qty FROM products WHERE id = ' . (int) $valid['id'])->fetchColumn() === $stockBefore);

// 6. Rekonsiliasi saldo vs ledger.
$diff = (int) $pdo->query(
    "SELECT COUNT(*) FROM (
        SELECT p.id, p.stock_qty AS cached, COALESCE(SUM(i.qty_change), 0) AS ledger
        FROM products p
        LEFT JOIN stock_transaction_items i ON i.product_id = p.id
        GROUP BY p.id, p.stock_qty
        HAVING cached <> ledger
    ) d"
)->fetchColumn();
check('Rekonsiliasi 0 selisih', $diff === 0, 'selisih ' . $diff);

echo "\nHASIL: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
