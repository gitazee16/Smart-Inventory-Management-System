<?php

declare(strict_types=1);

/**
 * Phase 7 — uji dashboard, grafik, dan notifikasi pada lapisan service.
 *
 * Angka dashboard dibandingkan langsung dengan query SQL manual yang dicetak
 * berdampingan. Skenario notifikasi berjalan dalam transaksi yang di-ROLLBACK.
 *
 *   php tests/phase7_dashboard.php
 */

require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Services\CategoryService;
use App\Services\DashboardService;
use App\Services\NotificationService;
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

function scalar(string $sql, array $params = []): mixed
{
    $stmt = Database::pdo()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

/**
 * @return array<int,int>
 */
function column(string $sql, array $params = []): array
{
    $stmt = Database::pdo()->prepare($sql);
    $stmt->execute($params);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

$pdo = Database::pdo();

// Mulai dari kondisi notifikasi bersih agar hasil tidak bergantung suite lain.
$pdo->exec('DELETE FROM notification_reads');
$pdo->exec('DELETE FROM notifications');


$summary = DashboardService::summary();
$stats = $summary['stats'];

echo "== Perbandingan angka dashboard dengan SQL manual ==\n";

$pairs = [
    'products_active' => ['Produk aktif', 'SELECT COUNT(*) FROM products WHERE is_active = 1'],
    'stock_units'     => ['Total unit stok', 'SELECT COALESCE(SUM(stock_qty), 0) FROM products WHERE is_active = 1'],
    'low_count'       => ['Stok menipis', "SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_status = 'low'"],
    'out_count'       => ['Stok habis', "SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_status = 'out'"],
    'categories_active' => ['Kategori aktif', 'SELECT COUNT(*) FROM categories WHERE is_active = 1'],
    'trx_month'       => ['Transaksi bulan ini', "SELECT COUNT(*) FROM stock_transactions WHERE status = 'posted' AND trx_date >= '" . date('Y-m-01 00:00:00') . "'"],
    'qty_out_month'   => ['Unit keluar bulan ini', "SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions WHERE status = 'posted' AND type = 'out' AND trx_date >= '" . date('Y-m-01 00:00:00') . "'"],
    'users_active'    => ['Pengguna aktif', 'SELECT COUNT(*) FROM users WHERE is_active = 1'],
];

foreach ($pairs as $key => [$label, $sql]) {
    $db = (int) scalar($sql);
    echo sprintf("      %-22s dashboard=%-8d sql=%-8d\n", $label, $stats[$key], $db);
    check("Kartu \"{$label}\" sama dengan SQL", $stats[$key] === $db, 'dashboard=' . $stats[$key] . ' sql=' . $db);
}

// ---------------------------------------------------------------- grafik
$monthly = $summary['monthly'];
echo "\n== Grafik bulanan 12 bulan ==\n";
check('Grafik bulanan berisi 12 label', count($monthly['labels']) === 12, 'label=' . count($monthly['labels']));

$expectedIn = [];
$expectedOut = [];
$start = (new DateTimeImmutable('first day of this month'))->modify('-11 months');
for ($i = 0; $i < 12; $i++) {
    $month = $start->modify('+' . $i . ' months');
    $expectedIn[] = (int) scalar(
        "SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions
         WHERE status = 'posted' AND type = 'in' AND DATE_FORMAT(trx_date, '%Y-%m') = :ym",
        ['ym' => $month->format('Y-m')]
    );
    $expectedOut[] = (int) scalar(
        "SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions
         WHERE status = 'posted' AND type = 'out' AND DATE_FORMAT(trx_date, '%Y-%m') = :ym",
        ['ym' => $month->format('Y-m')]
    );
}

echo '      in  dashboard=[' . implode(',', $monthly['in']) . "] sql=[" . implode(',', $expectedIn) . "]\n";
echo '      out dashboard=[' . implode(',', $monthly['out']) . "] sql=[" . implode(',', $expectedOut) . "]\n";
check('Nilai masuk bulanan sama dengan SQL', $monthly['in'] === $expectedIn);
check('Nilai keluar bulanan sama dengan SQL', $monthly['out'] === $expectedOut);

// Top items.
$top = $summary['top_items'];
check('Barang paling sering keluar maksimal 5', count($top) <= 5, 'baris=' . count($top));

if ($top !== []) {
    $sqlTop = (int) scalar(
        "SELECT COALESCE(SUM(i.qty), 0) FROM stock_transaction_items i
         JOIN stock_transactions t ON t.id = i.transaction_id
         WHERE t.type = 'out' AND t.status = 'posted' AND t.trx_date >= :since
           AND i.product_id = :pid",
        [
            'since' => (new DateTimeImmutable('-90 days'))->format('Y-m-d 00:00:00'),
            'pid'   => (int) $top[0]['id'],
        ]
    );
    echo "      top-1 " . $top[0]['name'] . ' dashboard=' . (int) $top[0]['total_out'] . ' sql=' . $sqlTop . "\n";
    check('Peringkat teratas cocok dengan SQL', (int) $top[0]['total_out'] === $sqlTop);
    check('Top items urut menurun', array_map('intval', array_column($top, 'total_out')) === (function (array $rows): array {
        $values = array_map('intval', array_column($rows, 'total_out'));
        rsort($values);

        return $values;
    })($top));
}

check('Ringkasan aktivitas maksimal 6 baris', count($summary['activities']) <= 6);

// ------------------------------------------------------- grafik periode
echo "\n== Grafik per periode ==\n";
foreach ([30, 90, 365] as $period) {
    $chart = DashboardService::charts((string) $period);
    check("charts({$period}) mengembalikan period={$period}", $chart['period'] === $period, 'period=' . $chart['period']);

    $from = $chart['range']['from'];
    $to = $chart['range']['to'];
    $trend = $chart['trend'];

    $sqlIn = (int) scalar(
        "SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions
         WHERE status = 'posted' AND type = 'in' AND trx_date BETWEEN :from AND :to",
        ['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']
    );
    $sqlOut = (int) scalar(
        "SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions
         WHERE status = 'posted' AND type = 'out' AND trx_date BETWEEN :from AND :to",
        ['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']
    );

    echo sprintf(
        "      %-3d hari: seri=%d, in=%d/%d, out=%d/%d, unit=%s\n",
        $period,
        count($trend['labels']),
        array_sum($trend['in']),
        $sqlIn,
        array_sum($trend['out']),
        $sqlOut,
        $trend['unit']
    );

    check("Tren {$period} hari: total masuk sama dengan SQL", array_sum($trend['in']) === $sqlIn, array_sum($trend['in']) . ' vs ' . $sqlIn);
    check("Tren {$period} hari: total keluar sama dengan SQL", array_sum($trend['out']) === $sqlOut, array_sum($trend['out']) . ' vs ' . $sqlOut);

    if ($period === 365) {
        check('Tren 365 hari memakai bucket bulanan', $trend['unit'] === 'bulanan');
        $months = 0;
        $cursor = (new DateTimeImmutable($from))->modify('first day of this month');
        $last = new DateTimeImmutable($to);
        while ($cursor <= $last) {
            $months++;
            $cursor = $cursor->modify('+1 month');
        }
        check('Tren 365 hari berisi satu label per bulan', count($trend['labels']) === $months, count($trend['labels']) . ' vs ' . $months);
    } else {
        check("Tren {$period} hari memakai bucket harian", $trend['unit'] === 'harian');
        check("Tren {$period} hari berisi label harian", count($trend['labels']) === $period, 'label=' . count($trend['labels']));
    }
}

check('Distribusi kategori sama dengan total unit stok aktif', array_sum($chart['categories']['values']) === $stats['stock_units']);
check('charts() dengan periode tidak valid jatuh ke 30 hari', DashboardService::charts('abc')['period'] === 30);
check('charts() dengan periode 999 jatuh ke 30 hari', DashboardService::charts('999')['period'] === 30);
check('Data 30 hari berbeda dari 90 hari', DashboardService::charts('30')['trend']['labels'] !== DashboardService::charts('90')['trend']['labels']);

// --------------------------------------------------------- notifikasi
echo "\n== Notifikasi low stock & status baca per pengguna ==\n";

$pdo->beginTransaction();

try {
    $stamp = date('His');
    $adminId = 1;
    $staffId = 3;

    $adminBefore = NotificationService::bell($adminId)['unread'];
    $staffBefore = NotificationService::bell($staffId)['unread'];

    $categoryId = CategoryService::create([
        'name'        => 'Uji Notifikasi ' . $stamp,
        'description' => 'Kategori pengujian phase 7.',
        'is_active'   => 1,
    ], 1);

    $productId = ProductService::create([
        'sku'           => 'UJI-NOTIF-' . $stamp,
        'name'          => 'Barang Notifikasi ' . $stamp,
        'category_id'   => $categoryId,
        'unit'          => 'pcs',
        'min_stock'     => 5,
        'is_active'     => 1,
        'opening_stock' => 10,
    ], 1);

    $service = new StockService();
    $service->createOut(['source_or_purpose' => 'Uji notifikasi'], [['product_id' => $productId, 'qty' => 6]], 1);

    check('Stok turun ke 4 (≤ minimum 5)', (int) scalar('SELECT stock_qty FROM products WHERE id = :id', ['id' => $productId]) === 4);
    check('Notifikasi low stock dibuat', (int) scalar(
        'SELECT COUNT(*) FROM notifications WHERE product_id = :id',
        ['id' => $productId]
    ) === 1);

    $noteId = (int) scalar('SELECT id FROM notifications WHERE product_id = :id LIMIT 1', ['id' => $productId]);
    check('Dedupe key harian terbentuk', (string) scalar(
        'SELECT dedupe_key FROM notifications WHERE id = :id',
        ['id' => $noteId]
    ) === 'low-stock:' . $productId . ':' . date('Y-m-d'));

    $adminBell = NotificationService::bell($adminId);
    $staffBell = NotificationService::bell($staffId);
    check('Badge admin bertambah satu', $adminBell['unread'] === $adminBefore + 1, $adminBell['unread'] . ' vs ' . ($adminBefore + 1));
    check('Badge staff bertambah satu', $staffBell['unread'] === $staffBefore + 1, $staffBell['unread'] . ' vs ' . ($staffBefore + 1));
    check('Notifikasi muncul di dropdown admin', in_array($noteId, array_map('intval', array_column($adminBell['items'], 'id')), true));

    // Transaksi kedua di hari yang sama tidak menduplikasi notifikasi.
    $service->createOut(['source_or_purpose' => 'Uji notifikasi lagi'], [['product_id' => $productId, 'qty' => 1]], 1);
    check('Notifikasi tidak duplikat di hari yang sama', (int) scalar(
        'SELECT COUNT(*) FROM notifications WHERE product_id = :id',
        ['id' => $productId]
    ) === 1);

    // Status baca terpisah per pengguna.
    check('Admin menandai notifikasi dibaca', NotificationService::markRead($noteId, $adminId));
    check('Badge admin kembali normal', NotificationService::bell($adminId)['unread'] === $adminBefore);
    check('Badge staff masih menunggu', NotificationService::bell($staffId)['unread'] === $staffBefore + 1);

    check('Staff menandai semua dibaca', NotificationService::markAllRead($staffId) >= 1);
    check('Badge staff kembali normal', NotificationService::bell($staffId)['unread'] === $staffBefore);
    check('Tandai semua dua kali tidak menambah baris baca', NotificationService::markAllRead($staffId) === 0);

    $list = NotificationService::paginate($staffId, 1, 20);
    $row = null;
    foreach ($list['items'] as $item) {
        if ((int) $item['id'] === $noteId) {
            $row = $item;
        }
    }
    check('Notifikasi tampil di halaman staff', $row !== null);
    check('Status baca staff tercatat', $row !== null && (int) $row['is_read'] === 1);

    // Stok normal kembali → notifikasi ter-resolve.
    $service->createIn(['source_or_purpose' => 'Uji pulih notifikasi'], [['product_id' => $productId, 'qty' => 5]], 1);
    check('Stok kembali di atas minimum', (int) scalar('SELECT stock_qty FROM products WHERE id = :id', ['id' => $productId]) > 5);
    check('Notifikasi ter-resolve saat stok normal', scalar(
        'SELECT resolved_at FROM notifications WHERE id = :id',
        ['id' => $noteId]
    ) !== null);
    check('Badge admin tidak menghitung notifikasi selesai', NotificationService::bell($adminId)['unread'] === $adminBefore);
    check('Badge staff tidak menghitung notifikasi selesai', NotificationService::bell($staffId)['unread'] === $staffBefore);

    check('Mark read notifikasi tidak ada mengembalikan false', NotificationService::markRead(99999999, $adminId) === false);
} finally {
    $pdo->rollBack();
}

echo "\nHASIL: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
