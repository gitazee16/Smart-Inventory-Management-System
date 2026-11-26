<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\StockService;

/**
 * Membuat transaksi contoh 95 hari terakhir melalui StockService
 * (bukan UPDATE stok langsung), sehingga saldo & ledger selalu konsisten.
 *
 * Timeline diproses berurutan:
 *   -95 saldo awal, -80 keluar, -66 masuk, -60/-50/-45/-36/-30 keluar,
 *   -22 masuk, -9 keluar (menyesuaikan tepat ke stok target).
 * Target akhir per barang mengandung contoh low stock dan out of stock.
 */
final class StockTransactionSeeder
{
    /**
     * @return array<int,string> daftar nomor transaksi
     */
    public static function run(): array
    {
        $pdo = Database::pdo();
        $service = new StockService();

        $adminId = (int) $pdo->query("SELECT id FROM users WHERE username = 'admin' LIMIT 1")->fetchColumn();
        if ($adminId <= 0) {
            throw new RuntimeException('User admin tidak ditemukan. Jalankan UserSeeder terlebih dahulu.');
        }

        $definitions = [];
        foreach (ProductSeeder::products() as $product) {
            $definitions[$product['sku']] = $product;
        }

        $products = [];
        foreach ($pdo->query('SELECT id, sku, name, unit FROM products ORDER BY id')->fetchAll() as $row) {
            $products[$row['sku']] = $row;
        }

        $replenishAt66 = ['ATK-001' => 20, 'ATK-003' => 60, 'ELK-001' => 12, 'ATK-005' => 40, 'KBR-002' => 18, 'PRK-001' => 6];
        $replenishAt22 = ['ATK-001' => 10, 'ATK-005' => 30, 'PRK-001' => 6, 'KNS-001' => 8, 'KBR-003' => 6];

        // Total barang keluar per SKU = saldo awal + restock - target akhir.
        $totalOut = [];
        $stock = [];
        foreach ($products as $sku => $product) {
            $incoming = ($replenishAt66[$sku] ?? 0) + ($replenishAt22[$sku] ?? 0);
            $stock[$sku] = 0;
            $totalOut[$sku] = max(0, (int) $definitions[$sku]['opening'] + $incoming - (int) $definitions[$sku]['target']);
        }

        $timeline = [
            ['days' => 95, 'kind' => 'opening', 'time' => '08:30'],
            ['days' => 80, 'kind' => 'out', 'time' => '09:15', 'purpose' => 'Pemakaian operasional kantor', 'recipient' => 'Divisi Umum'],
            ['days' => 66, 'kind' => 'in', 'time' => '08:45', 'source' => 'Pembelian dari PT Sumber Makmur', 'items' => $replenishAt66],
            ['days' => 60, 'kind' => 'out', 'time' => '10:00', 'purpose' => 'Permintaan divisi Marketing', 'recipient' => 'Divisi Marketing'],
            ['days' => 50, 'kind' => 'out', 'time' => '13:30', 'purpose' => 'Pemakaian harian gudang', 'recipient' => 'Gudang'],
            ['days' => 45, 'kind' => 'out', 'time' => '14:10', 'purpose' => 'Permintaan divisi Keuangan', 'recipient' => 'Divisi Keuangan'],
            ['days' => 36, 'kind' => 'out', 'time' => '09:45', 'purpose' => 'Pemakaian operasional kantor', 'recipient' => 'Divisi Umum'],
            ['days' => 30, 'kind' => 'out', 'time' => '15:20', 'purpose' => 'Permintaan divisi IT', 'recipient' => 'Divisi IT'],
            ['days' => 22, 'kind' => 'in', 'time' => '08:45', 'source' => 'Pembelian dari CV Mitra Elektronik', 'items' => $replenishAt22],
            ['days' => 9, 'kind' => 'final', 'time' => '11:40', 'purpose' => 'Permintaan divisi Operasional', 'recipient' => 'Divisi Operasional'],
        ];

        $numbers = [];

        foreach ($timeline as $event) {
            $kind = $event['kind'];
            $trxDate = self::dateOffset((int) $event['days'], $event['time']);

            if ($kind === 'opening') {
                $items = [];
                foreach ($products as $sku => $product) {
                    $qty = (int) $definitions[$sku]['opening'];
                    $items[] = [
                        'product_id' => (int) $product['id'],
                        'qty'        => $qty,
                        'unit_cost'  => (float) $definitions[$sku]['purchase'],
                    ];
                    $stock[$sku] = $qty;
                }

                $trx = $service->createIn([
                    'trx_date'          => $trxDate,
                    'source_or_purpose' => 'Saldo Awal Persediaan',
                    'notes'             => 'Pencatatan saldo awal barang saat migrasi data.',
                ], $items, $adminId);

                $numbers[] = $trx['trx_number'];

                $updateOpening = $pdo->prepare('UPDATE products SET opening_transaction_id = :trx_id WHERE id = :id');
                foreach ($products as $product) {
                    $updateOpening->execute(['trx_id' => $trx['id'], 'id' => $product['id']]);
                }

                continue;
            }

            if ($kind === 'in') {
                $items = [];
                foreach ($event['items'] as $sku => $qty) {
                    $product = $products[$sku] ?? null;
                    if ($product === null) {
                        continue;
                    }
                    $items[] = [
                        'product_id' => (int) $product['id'],
                        'qty'        => $qty,
                        'unit_cost'  => (float) $definitions[$sku]['purchase'],
                    ];
                    $stock[$sku] += $qty;
                }

                if ($items === []) {
                    continue;
                }

                $trx = $service->createIn([
                    'trx_date'          => $trxDate,
                    'source_or_purpose' => $event['source'],
                    'notes'             => 'Restock barang untuk data demo.',
                ], $items, $adminId);

                $numbers[] = $trx['trx_number'];

                continue;
            }

            $items = [];
            foreach ($products as $sku => $product) {
                $target = (int) $definitions[$sku]['target'];
                $available = $stock[$sku] - $target;

                if ($available <= 0) {
                    continue;
                }

                if ($kind === 'final') {
                    $qty = $available;
                } else {
                    // Bagian merata dari total kebutuhan keluar barang ini.
                    $qty = max(1, (int) round($totalOut[$sku] * 0.14));
                    $qty = min($qty, $available);
                }

                if ($qty <= 0) {
                    continue;
                }

                $stock[$sku] -= $qty;
                $items[] = ['product_id' => (int) $product['id'], 'qty' => $qty];
            }

            if ($items === []) {
                continue;
            }

            $trx = $service->createOut([
                'trx_date'          => $trxDate,
                'source_or_purpose' => $event['purpose'],
                'recipient'         => $event['recipient'],
                'notes'             => $kind === 'final'
                    ? 'Penyesuaian data demo agar stok akhir sesuai skenario.'
                    : 'Data demo transaksi barang keluar.',
            ], $items, $adminId);

            $numbers[] = $trx['trx_number'];
        }

        return $numbers;
    }

    private static function dateOffset(int $daysAgo, string $time): string
    {
        $date = (new DateTimeImmutable('today'))->modify('-' . $daysAgo . ' days');

        return $date->format('Y-m-d') . ' ' . $time . ':00';
    }
}
