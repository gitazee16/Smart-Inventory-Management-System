<?php

declare(strict_types=1);

/**
 * Phase 8 — uji laporan stok & transaksi serta export CSV/XLSX.
 *
 * Angka ringkasan dibandingkan langsung dengan query SQL manual. Export diuji
 * dengan membaca kembali CSV dan membuka arsip XLSX (ZipArchive) untuk
 * memastikan isi sheet benar, bukan sekadar ada berkas.
 *
 *   php tests/phase8_reports.php
 */

require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Services\ReportService;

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

function scalar(string $sql, array $params = []): mixed
{
    $stmt = Database::pdo()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

function csvLines(string $csv): array
{
    $body = substr($csv, 3);
    $lines = preg_split('/\r\n|\n/', trim($body));

    return is_array($lines) ? $lines : [];
}

$pdo = Database::pdo();

// Referensi dokumen dibuat relatif terhadap data seed, bukan tanggal tetap.
$referenceTrx = $pdo->query(
    "SELECT trx_number, trx_date FROM stock_transactions WHERE type = 'out'
     ORDER BY trx_date ASC, id ASC LIMIT 1"
)->fetch() ?: [];
$refNumber = (string) ($referenceTrx['trx_number'] ?? '');
$refDate = substr((string) ($referenceTrx['trx_date'] ?? ''), 0, 10);
$refFrom = $refDate !== '' ? date('Y-m-01', strtotime($refDate)) : '';
$refTo = $refDate !== '' ? date('Y-m-t', strtotime($refDate)) : '';
$refDisplay = $refDate !== '' ? date('Y-m-d H:i', strtotime((string) $referenceTrx['trx_date'])) : '';

// ------------------------------------------------------------ laporan stok
echo "== Laporan stok ==\n";

$stock = ReportService::stockReport([], 1, 5);
$stockSummary = $stock['summary'];

$sqlTotal = (int) scalar('SELECT COUNT(*) FROM products');
$sqlUnits = (int) scalar('SELECT COALESCE(SUM(stock_qty), 0) FROM products');
$sqlLow = (int) scalar("SELECT COUNT(*) FROM products WHERE stock_status = 'low'");
$sqlOut = (int) scalar("SELECT COUNT(*) FROM products WHERE stock_status = 'out'");
$sqlActive = (int) scalar('SELECT COUNT(*) FROM products WHERE is_active = 1');
$sqlInactive = (int) scalar('SELECT COUNT(*) FROM products WHERE is_active = 0');
$sqlValue = (float) scalar('SELECT COALESCE(SUM(stock_qty * COALESCE(purchase_price, 0)), 0) FROM products');

echo sprintf(
    "      total=%d/%d units=%d/%d low=%d/%d out=%d/%d value=%.2f/%.2f\n",
    $stockSummary['total'],
    $sqlTotal,
    $stockSummary['units'],
    $sqlUnits,
    $stockSummary['low'],
    $sqlLow,
    $stockSummary['out'],
    $sqlOut,
    $stockSummary['value'],
    $sqlValue
);

check('Jumlah barang sama dengan SQL', $stockSummary['total'] === $sqlTotal);
check('Total unit stok sama dengan SQL', $stockSummary['units'] === $sqlUnits);
check('Jumlah stok menipis sama dengan SQL', $stockSummary['low'] === $sqlLow);
check('Jumlah stok habis sama dengan SQL', $stockSummary['out'] === $sqlOut);
check('Jumlah barang aktif sama dengan SQL', $stockSummary['active'] === $sqlActive);
check('Jumlah barang nonaktif sama dengan SQL', $stockSummary['inactive'] === $sqlInactive);
check('Nilai persediaan sama dengan SQL', abs($stockSummary['value'] - $sqlValue) < 0.01, $stockSummary['value'] . ' vs ' . $sqlValue);
check('Halaman pertama berisi 5 baris', count($stock['items']) === 5, 'baris=' . count($stock['items']));
check('Total halaman dihitung dari total baris', $stock['pages'] === max(1, (int) ceil($sqlTotal / 5)), $stock['pages'] . ' vs ' . max(1, (int) ceil($sqlTotal / 5)));

$stockPage2 = ReportService::stockReport([], 2, 5);
check('Halaman 2 memakai offset berbeda', $stockPage2['page'] === 2 && $stockPage2['items'][0]['id'] !== $stock['items'][0]['id']);
check('Halaman 2 tetap membawa ringkasan penuh', $stockPage2['summary']['total'] === $sqlTotal);

// Filter kategori.
$categoryId = (int) scalar('SELECT id FROM products ORDER BY id ASC LIMIT 1');
$categoryTotal = (int) scalar('SELECT COUNT(*) FROM products WHERE category_id = ' . $categoryId);
$byCategory = ReportService::stockReport(['category' => $categoryId], 1, 100);
check('Filter kategori mempersempit total', $byCategory['total'] === $categoryTotal, $byCategory['total'] . ' vs ' . $categoryTotal);
check('Filter kategori mengembalikan kategori yang sama', $byCategory['items'] !== []
    && count(array_unique(array_column($byCategory['items'], 'category_name'))) === 1);

// Filter status stok.
$low = ReportService::stockReport(['stock' => 'low'], 1, 100);
check('Filter stok menipis hanya berisi status low', $low['items'] !== []
    && count(array_filter($low['items'], static fn (array $row): bool => (string) $row['stock_status'] !== 'low')) === 0);
check('Filter stok menipis sama dengan SQL', $low['total'] === $sqlLow);

$out = ReportService::stockReport(['stock' => 'out'], 1, 100);
check('Filter stok habis hanya berisi status out', $out['items'] !== []
    && count(array_filter($out['items'], static fn (array $row): bool => (string) $row['stock_status'] !== 'out')) === 0);
check('Filter stok habis sama dengan SQL', $out['total'] === $sqlOut);

$inactive = ReportService::stockReport(['active' => '0'], 1, 100);
check('Filter nonaktif sama dengan SQL', $inactive['total'] === $sqlInactive);
check('Filter nonaktif hanya berisi barang nonaktif', count(array_filter(
    $inactive['items'],
    static fn (array $row): bool => (int) $row['is_active'] !== 0
)) === 0);

// Pencarian.
$search = ReportService::stockReport(['q' => 'Kertas'], 1, 100);
check('Pencarian "Kertas" menemukan data', $search['total'] > 0, 'total=' . $search['total']);
check('Semua hasil pencarian memuat kata kunci', count(array_filter(
    $search['items'],
    static fn (array $row): bool => mb_stripos((string) $row['name'], 'Kertas') === false
)) === 0);

// Sorting laporan stok.
$sortedStock = ReportService::stockReport(['sort' => 'stock', 'dir' => 'asc'], 1, 100);
$stockValues = array_map('intval', array_column($sortedStock['items'], 'stock_qty'));
$sortedValues = $stockValues;
sort($sortedValues);
check('Sort stok menaik benar', $stockValues === $sortedValues, implode(',', $stockValues));

$sortedStockDesc = ReportService::stockReport(['sort' => 'stock', 'dir' => 'desc'], 1, 100);
$stockValuesDesc = array_map('intval', array_column($sortedStockDesc['items'], 'stock_qty'));
$sortedValuesDesc = $stockValuesDesc;
rsort($sortedValuesDesc);
check('Sort stok menurun benar', $stockValuesDesc === $sortedValuesDesc);
check('Sort nilai stok diterapkan', ReportService::stockReport(['sort' => 'value', 'dir' => 'desc'], 1, 5)['filters']['sort'] === 'value');

// Normalisasi filter tidak valid.
$invalid = ReportService::stockReport([
    'q' => '', 'category' => -5, 'stock' => 'xx', 'active' => '2', 'sort' => 'harga', 'dir' => 'naik',
], 1, 5);
check('Filter tidak valid diabaikan', $invalid['total'] === $sqlTotal);
check('Normalisasi kategori negatif menjadi 0', $invalid['filters']['category'] === 0);
check('Normalisasi status stok tidak dikenal menjadi kosong', $invalid['filters']['stock'] === '');
check('Sort tidak dikenal jatuh ke nama menaik', $invalid['filters']['sort'] === 'name' && $invalid['filters']['dir'] === 'asc');

// ------------------------------------------------------- laporan transaksi
echo "\n== Laporan transaksi ==\n";

$trx = ReportService::transactionReport([], 1, 5);
$trxSummary = $trx['summary'];

$sqlDocs = (int) scalar('SELECT COUNT(*) FROM stock_transactions');
$sqlLines = (int) scalar('SELECT COALESCE(SUM(total_lines), 0) FROM stock_transactions');
$sqlUnits = (int) scalar('SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions');
$sqlIn = (int) scalar("SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions WHERE type = 'in' AND status = 'posted'");
$sqlOut = (int) scalar("SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions WHERE type = 'out' AND status = 'posted'");
$sqlCorrections = (int) scalar("SELECT COUNT(*) FROM stock_transactions WHERE type = 'reversal'");

echo sprintf(
    "      docs=%d/%d lines=%d/%d units=%d/%d in=%d/%d out=%d/%d corrections=%d/%d\n",
    $trxSummary['documents'],
    $sqlDocs,
    $trxSummary['lines'],
    $sqlLines,
    $trxSummary['units'],
    $sqlUnits,
    $trxSummary['qty_in'],
    $sqlIn,
    $trxSummary['qty_out'],
    $sqlOut,
    $trxSummary['corrections'],
    $sqlCorrections
);

check('Jumlah dokumen sama dengan SQL', $trxSummary['documents'] === $sqlDocs);
check('Jumlah baris barang sama dengan SQL', $trxSummary['lines'] === $sqlLines);
check('Total unit tercatat sama dengan SQL', $trxSummary['units'] === $sqlUnits);
check('Unit masuk posted sama dengan SQL', $trxSummary['qty_in'] === $sqlIn);
check('Unit keluar posted sama dengan SQL', $trxSummary['qty_out'] === $sqlOut);
check('Selisih masuk-keluar dihitung benar', $trxSummary['net'] === $sqlIn - $sqlOut);
check('Jumlah dokumen koreksi sama dengan SQL', $trxSummary['corrections'] === $sqlCorrections);
check('Halaman pertama transaksi berisi 5 baris', count($trx['items']) === 5);

// Filter jenis.
$outTrx = ReportService::transactionReport(['type' => 'out'], 1, 100);
$sqlOutDocs = (int) scalar("SELECT COUNT(*) FROM stock_transactions WHERE type = 'out'");
check('Filter barang keluar sama dengan SQL', $outTrx['total'] === $sqlOutDocs);
check('Filter barang keluar hanya berisi type out', $outTrx['items'] !== []
    && count(array_filter($outTrx['items'], static fn (array $row): bool => (string) $row['type'] !== 'out')) === 0);

// Filter tanggal.
$from = $refFrom;
$to = $refTo;
$byDate = ReportService::transactionReport(['date_from' => $from, 'date_to' => $to], 1, 100);
$sqlDateDocs = (int) scalar(
    'SELECT COUNT(*) FROM stock_transactions WHERE trx_date BETWEEN :from AND :to',
    ['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']
);
check('Filter tanggal sama dengan SQL', $byDate['total'] === $sqlDateDocs, $byDate['total'] . ' vs ' . $sqlDateDocs);
check('Semua baris berada dalam rentang tanggal', $byDate['items'] !== []
    && count(array_filter($byDate['items'], static function (array $row) use ($from, $to): bool {
        $day = substr((string) $row['trx_date'], 0, 10);

        return $day < $from || $day > $to;
    })) === 0);

// Filter pengguna.
$byUser = ReportService::transactionReport(['user' => 1], 1, 100);
$sqlUserDocs = (int) scalar('SELECT COUNT(*) FROM stock_transactions WHERE created_by = 1');
check('Filter pengguna sama dengan SQL', $byUser['total'] === $sqlUserDocs);
check('Filter pengguna hanya berisi dokumen pengguna itu', $byUser['items'] !== []
    && count(array_filter($byUser['items'], static fn (array $row): bool => (string) $row['user_name'] !== 'Super Admin')) === 0);

// Pencarian dokumen, penerima, dan pengguna.
$byNumber = ReportService::transactionReport(['q' => $refNumber], 1, 100);
check('Pencarian nomor dokumen menemukan satu dokumen', $byNumber['total'] === 1, 'total=' . $byNumber['total']);

$byRecipient = ReportService::transactionReport(['q' => 'Divisi IT'], 1, 100);
check('Pencarian penerima menemukan dokumen', $byRecipient['total'] >= 1);
check('Pencarian penerima memuat Divisi IT', $byRecipient['items'] !== []
    && count(array_filter($byRecipient['items'], static fn (array $row): bool => (string) $row['recipient'] !== 'Divisi IT')) === 0);

$byUserName = ReportService::transactionReport(['q' => 'Super Admin'], 1, 100);
check('Pencarian nama pengguna memakai join yang benar', $byUserName['total'] === $sqlUserDocs, $byUserName['total'] . ' vs ' . $sqlUserDocs);

// Filter barang & kategori (dokumen yang memuat barang tersebut).
$productId = (int) scalar(
    'SELECT product_id FROM stock_transaction_items GROUP BY product_id ORDER BY COUNT(*) DESC LIMIT 1'
);
$productDocs = (int) scalar(
    'SELECT COUNT(DISTINCT transaction_id) FROM stock_transaction_items WHERE product_id = :pid',
    ['pid' => $productId]
);
$byProduct = ReportService::transactionReport(['product' => $productId], 1, 100);
check('Filter barang sama dengan SQL', $byProduct['total'] === $productDocs, $byProduct['total'] . ' vs ' . $productDocs);

$categoryId = (int) scalar('SELECT category_id FROM products WHERE id = :id', ['id' => $productId]);
$categoryDocs = (int) scalar(
    'SELECT COUNT(DISTINCT i.transaction_id) FROM stock_transaction_items i
     JOIN products p ON p.id = i.product_id WHERE p.category_id = :cid',
    ['cid' => $categoryId]
);
$byItemCategory = ReportService::transactionReport(['category' => $categoryId], 1, 100);
check('Filter kategori barang sama dengan SQL', $byItemCategory['total'] === $categoryDocs, $byItemCategory['total'] . ' vs ' . $categoryDocs);

// Filter tanggal tidak valid diabaikan.
$invalidDate = ReportService::transactionReport([
    'date_from' => '2026-13-40', 'date_to' => 'kemarin', 'product' => -2, 'category' => -3,
], 1, 5);
check('Tanggal tidak valid diabaikan', $invalidDate['total'] === $sqlDocs);
check('Normalisasi tanggal tidak valid menjadi kosong', $invalidDate['filters']['date_from'] === '' && $invalidDate['filters']['date_to'] === '');
check('Normalisasi barang & kategori negatif menjadi 0', $invalidDate['filters']['product'] === 0 && $invalidDate['filters']['category'] === 0);

$trxPage2 = ReportService::transactionReport([], 2, 3);
check('Pagination transaksi halaman 2 berisi 3 baris', $trxPage2['page'] === 2 && count($trxPage2['items']) === 3);
check('Total halaman transaksi benar', $trxPage2['pages'] === (int) ceil($sqlDocs / 3), $trxPage2['pages'] . ' vs ' . (int) ceil($sqlDocs / 3));

// ------------------------------------------------------------ export CSV
echo "\n== Export CSV ==\n";

$stockPayload = ReportService::exportPayload('stock', []);
$stockCsv = ReportService::csv('stock', []);
$stockLines = csvLines($stockCsv);

check('CSV diawali BOM UTF-8', substr($stockCsv, 0, 3) === "\xEF\xBB\xBF");
check('Header CSV stok sesuai', str_getcsv($stockLines[0] ?? '') === [
    'SKU', 'Nama Barang', 'Kategori', 'Satuan', 'Stok', 'Stok Minimum', 'Status Stok',
    'Harga Beli', 'Nilai Stok', 'Lokasi', 'Status Barang',
]);
check('Jumlah baris data CSV stok sesuai', count($stockLines) === $stockPayload['exported'] + 1, count($stockLines) . ' vs ' . ($stockPayload['exported'] + 1));
check('CSV stok memuat SKU nyata', str_contains($stockCsv, 'ATK-001'));
check('CSV stok memuat nama barang', str_contains($stockCsv, (string) $stockPayload['rows'][0][1]));
check('CSV stok tidak memuat HTML', !str_contains($stockCsv, '<table'));

$trxCsv = ReportService::csv('transactions', []);
$trxPayload = ReportService::exportPayload('transactions', []);
$trxLines = csvLines($trxCsv);

check('Header CSV transaksi sesuai', str_getcsv($trxLines[0] ?? '') === [
    'Nomor Dokumen', 'Tanggal', 'Jenis', 'Status', 'Sumber / Tujuan',
    'Penerima', 'Dibuat Oleh', 'Baris', 'Total Unit', 'Catatan',
]);
check('Jumlah baris data CSV transaksi sesuai', count($trxLines) === $trxPayload['exported'] + 1);
check('CSV transaksi memuat nomor dokumen', str_contains($trxCsv, $refNumber));
check('CSV transaksi memuat nama pengguna', str_contains($trxCsv, 'Super Admin'));
check('CSV transaksi memuat tanggal terbaca', str_contains($trxCsv, $refDisplay));

$filteredCsv = ReportService::csv('stock', ['q' => 'Kertas']);
check('CSV mengikuti filter pencarian', str_contains($filteredCsv, 'Kertas A4') && !str_contains($filteredCsv, 'Pulpen Hitam'));

$emptyCsv = ReportService::csv('stock', ['q' => 'TIDAK-ADA-DATA-XYZ']);
check('CSV hasil kosong hanya berisi header', count(csvLines($emptyCsv)) === 1, 'baris=' . count(csvLines($emptyCsv)));

check('Nama berkas CSV benar', (bool) preg_match('/^laporan-stok_\d{4}-\d{2}-\d{2}_\d{4}\.csv$/', ReportService::filename('stock', 'csv')));
check('Nama berkas XLSX benar', (bool) preg_match('/^laporan-transaksi_\d{4}-\d{2}-\d{2}_\d{4}\.xlsx$/', ReportService::filename('transactions', 'xlsx')));

// Formula injection: nama barang diawali "=" tidak boleh menjadi formula.
$stamp = date('His');
$pdo->beginTransaction();

try {
    $pdo->prepare(
        'INSERT INTO products (sku, name, category_id, unit, stock_qty, min_stock, is_active, created_at, updated_at)
         VALUES (:sku, :name, 1, :unit, 0, 0, 1, :created_at, :updated_at)'
    )->execute([
        'sku'        => 'UJI-CSV-' . $stamp,
        'name'       => '=SUM(1,1)',
        'unit'       => 'pcs',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    $injectionCsv = ReportService::csv('stock', ['q' => 'UJI-CSV-' . $stamp]);
    check('CSV menetralkan formula injection', str_contains($injectionCsv, "'=SUM(1,1)"), $injectionCsv);
    check('CSV tidak memuat formula tanpa awalan kutip', !str_contains($injectionCsv, ',=SUM('));
} finally {
    $pdo->rollBack();
}

// ----------------------------------------------------------- export XLSX
echo "\n== Export XLSX ==\n";

$checkXlsx = static function (string $report, array $filters, array $expectedStrings): void {
    $binary = ReportService::xlsx($report, $filters);
    $path = tempnam(sys_get_temp_dir(), 'smarta_test_');

    if ($path === false) {
        check('Berkas sementara XLSX dibuat', false);

        return;
    }

    file_put_contents($path, $binary);
    $zip = new ZipArchive();
    $opened = $zip->open($path) === true;

    check("XLSX {$report} dapat dibuka sebagai ZIP", $opened);
    check("XLSX {$report} diawali tanda PK", substr($binary, 0, 2) === 'PK');

    if ($opened) {
        check("XLSX {$report} memuat 7 bagian OOXML", $zip->numFiles === 7, 'files=' . $zip->numFiles);
        check("XLSX {$report} memuat workbook", $zip->getFromName('xl/workbook.xml') !== false);
        check("XLSX {$report} memuat styles", str_contains((string) $zip->getFromName('xl/styles.xml'), '<numFmt'));
        check("XLSX {$report} memuat dua sheet", str_contains((string) $zip->getFromName('xl/workbook.xml'), 'Ringkasan')
            && str_contains((string) $zip->getFromName('xl/workbook.xml'), 'Data'));

        $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2 = (string) $zip->getFromName('xl/worksheets/sheet2.xml');

        check("Ringkasan {$report} memuat filter", str_contains($sheet1, 'Filter'));
        check("Data {$report} memakai autofilter", str_contains($sheet2, '<autoFilter'));

        foreach ($expectedStrings as $value) {
            check("XLSX {$report} memuat '{$value}'", str_contains($sheet2, htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8')));
        }

        $zip->close();
    }

    @unlink($path);
};

$checkXlsx('stock', [], ['SKU', 'ATK-001', 'Status Stok', 'Nilai Stok']);
$checkXlsx('transactions', [], ['Nomor Dokumen', $refNumber, 'Super Admin']);

// Jumlah baris pada sheet Data = header + baris diekspor.
$stockXlsx = ReportService::xlsx('stock', []);
$stockPath = tempnam(sys_get_temp_dir(), 'smarta_rows_');
file_put_contents($stockPath, $stockXlsx);
$zip = new ZipArchive();
$zip->open($stockPath);
$sheet2 = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
$zip->close();
@unlink($stockPath);

check('Sheet Data stok berisi header + baris export', substr_count($sheet2, '<row ') === $stockPayload['exported'] + 1, substr_count($sheet2, '<row ') . ' vs ' . ($stockPayload['exported'] + 1));

$trxXlsx = ReportService::xlsx('transactions', []);
$trxPath = tempnam(sys_get_temp_dir(), 'smarta_rows_');
file_put_contents($trxPath, $trxXlsx);
$zip = new ZipArchive();
$zip->open($trxPath);
$trxSheet2 = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
$zip->close();
@unlink($trxPath);

check('Sheet Data transaksi berisi header + baris export', substr_count($trxSheet2, '<row ') === $trxPayload['exported'] + 1);
check('XLSX transaksi memakai sel tanggal asli', str_contains($trxSheet2, 's="6"') && !str_contains($trxSheet2, $refDisplay));

$emptyXlsx = ReportService::xlsx('stock', ['q' => 'TIDAK-ADA-DATA-XYZ']);
$emptyPath = tempnam(sys_get_temp_dir(), 'smarta_empty_');
file_put_contents($emptyPath, $emptyXlsx);
$zip = new ZipArchive();
$emptyOpened = $zip->open($emptyPath) === true;
$emptySheet1 = $emptyOpened ? (string) $zip->getFromName('xl/worksheets/sheet1.xml') : '';
$emptySheet2 = $emptyOpened ? (string) $zip->getFromName('xl/worksheets/sheet2.xml') : '';
if ($emptyOpened) {
    $zip->close();
}
@unlink($emptyPath);

check('XLSX hasil kosong tetap valid', $emptyOpened);
check('XLSX hasil kosong hanya berisi header', substr_count($emptySheet2, '<row ') === 1);
check('Ringkasan XLSX menyebut 0 baris diekspor', str_contains($emptySheet1, 'Seluruh 0 baris'));

check('Batas export 5.000 baris', ReportService::MAX_EXPORT_ROWS === 5000);
check('Baris export tidak melebihi batas', $stockPayload['exported'] <= ReportService::MAX_EXPORT_ROWS);
check('Payload menyertakan catatan export', $stockPayload['note'] !== '' && $trxPayload['note'] !== '');

// Bersihkan berkas smoke bila ada.
@unlink(SMARTA_BASE . '/storage/exports/_smoke.xlsx');

echo "\nHASIL: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
