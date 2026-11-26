<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * 20 barang contoh. Stok dibuat 0 lalu diisi lewat transaksi saldo awal
 * oleh StockTransactionSeeder, sehingga ledger dan saldo selalu konsisten.
 */
final class ProductSeeder
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public static function products(): array
    {
        return [
            ['sku' => 'ATK-001', 'name' => 'Kertas A4 80gsm', 'category' => 'ATK', 'unit' => 'rim', 'min_stock' => 10, 'opening' => 40, 'target' => 5, 'purchase' => 45000, 'selling' => 52000, 'location' => 'Rak A-01'],
            ['sku' => 'ATK-002', 'name' => 'Kertas F4 70gsm', 'category' => 'ATK', 'unit' => 'rim', 'min_stock' => 8, 'opening' => 30, 'target' => 6, 'purchase' => 42000, 'selling' => 48000, 'location' => 'Rak A-02'],
            ['sku' => 'ATK-003', 'name' => 'Pulpen Hitam', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 24, 'opening' => 120, 'target' => 18, 'purchase' => 2500, 'selling' => 3500, 'location' => 'Rak A-03'],
            ['sku' => 'ATK-004', 'name' => 'Pulpen Biru', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 24, 'opening' => 100, 'target' => 40, 'purchase' => 2500, 'selling' => 3500, 'location' => 'Rak A-03'],
            ['sku' => 'ATK-005', 'name' => 'Pensil 2B', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 20, 'opening' => 80, 'target' => 0, 'purchase' => 2000, 'selling' => 3000, 'location' => 'Rak A-04'],
            ['sku' => 'ATK-006', 'name' => 'Map Plastik', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 15, 'opening' => 90, 'target' => 25, 'purchase' => 1500, 'selling' => 2500, 'location' => 'Rak A-05'],
            ['sku' => 'ATK-007', 'name' => 'Stapler', 'category' => 'ATK', 'unit' => 'unit', 'min_stock' => 3, 'opening' => 12, 'target' => 8, 'purchase' => 18000, 'selling' => 25000, 'location' => 'Rak A-06'],
            ['sku' => 'ATK-008', 'name' => 'Isi Staples', 'category' => 'ATK', 'unit' => 'box', 'min_stock' => 5, 'opening' => 25, 'target' => 12, 'purchase' => 5000, 'selling' => 7500, 'location' => 'Rak A-06'],
            ['sku' => 'ELK-001', 'name' => 'Tinta Printer Hitam', 'category' => 'Elektronik', 'unit' => 'pcs', 'min_stock' => 4, 'opening' => 18, 'target' => 9, 'purchase' => 85000, 'selling' => 105000, 'location' => 'Rak B-01'],
            ['sku' => 'ELK-002', 'name' => 'Kabel HDMI 2m', 'category' => 'Elektronik', 'unit' => 'pcs', 'min_stock' => 3, 'opening' => 10, 'target' => 2, 'purchase' => 55000, 'selling' => 75000, 'location' => 'Rak B-02'],
            ['sku' => 'ELK-003', 'name' => 'Mouse Wireless', 'category' => 'Elektronik', 'unit' => 'pcs', 'min_stock' => 5, 'opening' => 20, 'target' => 7, 'purchase' => 120000, 'selling' => 165000, 'location' => 'Rak B-03'],
            ['sku' => 'ELK-004', 'name' => 'Keyboard USB', 'category' => 'Elektronik', 'unit' => 'pcs', 'min_stock' => 4, 'opening' => 15, 'target' => 6, 'purchase' => 150000, 'selling' => 195000, 'location' => 'Rak B-03'],
            ['sku' => 'ELK-005', 'name' => 'Flashdisk 32GB', 'category' => 'Elektronik', 'unit' => 'pcs', 'min_stock' => 5, 'opening' => 22, 'target' => 14, 'purchase' => 65000, 'selling' => 85000, 'location' => 'Rak B-04'],
            ['sku' => 'PRK-001', 'name' => 'Gunting', 'category' => 'Peralatan Kantor', 'unit' => 'pcs', 'min_stock' => 3, 'opening' => 9, 'target' => 3, 'purchase' => 12000, 'selling' => 18000, 'location' => 'Rak C-01'],
            ['sku' => 'PRK-002', 'name' => 'Lem Kertas', 'category' => 'Peralatan Kantor', 'unit' => 'pcs', 'min_stock' => 6, 'opening' => 20, 'target' => 10, 'purchase' => 8000, 'selling' => 12000, 'location' => 'Rak C-02'],
            ['sku' => 'PRK-003', 'name' => 'Penggaris 30cm', 'category' => 'Peralatan Kantor', 'unit' => 'pcs', 'min_stock' => 5, 'opening' => 14, 'target' => 7, 'purchase' => 4000, 'selling' => 6500, 'location' => 'Rak C-02'],
            ['sku' => 'KBR-001', 'name' => 'Sabun Cuci Tangan', 'category' => 'Kebersihan', 'unit' => 'pcs', 'min_stock' => 10, 'opening' => 35, 'target' => 15, 'purchase' => 15000, 'selling' => 21000, 'location' => 'Rak D-01'],
            ['sku' => 'KBR-002', 'name' => 'Tisu Gulung', 'category' => 'Kebersihan', 'unit' => 'roll', 'min_stock' => 12, 'opening' => 48, 'target' => 20, 'purchase' => 6000, 'selling' => 9000, 'location' => 'Rak D-02'],
            ['sku' => 'KBR-003', 'name' => 'Pembersih Lantai', 'category' => 'Kebersihan', 'unit' => 'pcs', 'min_stock' => 8, 'opening' => 26, 'target' => 11, 'purchase' => 22000, 'selling' => 30000, 'location' => 'Rak D-03'],
            ['sku' => 'KNS-001', 'name' => 'Kopi Sachet', 'category' => 'Konsumsi', 'unit' => 'box', 'min_stock' => 6, 'opening' => 18, 'target' => 9, 'purchase' => 35000, 'selling' => 45000, 'location' => 'Rak E-01'],
        ];
    }

    public static function run(): void
    {
        $pdo = Database::pdo();
        $now = date('Y-m-d H:i:s');

        $categories = [];
        foreach ($pdo->query('SELECT id, name FROM categories')->fetchAll() as $row) {
            $categories[$row['name']] = (int) $row['id'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO products
                (sku, name, category_id, description, unit, stock_qty, min_stock,
                 purchase_price, selling_price, storage_location, is_active, created_at, updated_at)
             VALUES
                (:sku, :name, :category_id, :description, :unit, 0, :min_stock,
                 :purchase_price, :selling_price, :storage_location, 1, :created_at, :updated_at)'
        );

        foreach (self::products() as $product) {
            $categoryId = $categories[$product['category']] ?? null;
            if ($categoryId === null) {
                throw new RuntimeException('Kategori tidak ditemukan: ' . $product['category']);
            }

            $stmt->execute([
                'sku'              => $product['sku'],
                'name'             => $product['name'],
                'category_id'      => $categoryId,
                'description'      => 'Barang contoh untuk data demo SMARTA.',
                'unit'             => $product['unit'],
                'min_stock'        => $product['min_stock'],
                'purchase_price'   => $product['purchase'],
                'selling_price'    => $product['selling'],
                'storage_location' => $product['location'],
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
        }
    }
}
