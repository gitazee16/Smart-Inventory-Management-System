<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Core\Database;
use PDO;
use PDOException;

/**
 * Data master barang.
 *
 * Aturan penting:
 * - `products.stock_qty` TIDAK PERNAH diubah dari form barang. Stok hanya
 *   berubah lewat StockService (stock ledger). Stok awal saat membuat barang
 *   dibuat sebagai transaksi masuk "Saldo Awal".
 * - SKU unik (juga untuk barang nonaktif) — dijaga UNIQUE index.
 * - Barang yang sudah punya transaksi tidak boleh dihapus; nonaktifkan saja.
 */
final class ProductService
{
    public const PER_PAGE = 15;

    /** Satuan bulat (kuantitas integer, lihat keputusan D5). */
    public const UNITS = ['pcs', 'unit', 'box', 'pak', 'rim', 'roll', 'set', 'lusin'];

    public const SORTABLE = [
        'name'       => 'p.name',
        'sku'        => 'p.sku',
        'stock'      => 'p.stock_qty',
        'category'   => 'c.name',
        'created_at' => 'p.created_at',
    ];

    /**
     * Daftar barang dengan search, filter, sorting, dan pagination server-side.
     *
     * @param array{q?:string,category?:int,stock?:string,active?:string,sort?:string,dir?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,filters:array<string,mixed>}
     */
    public static function paginate(array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $pdo = Database::pdo();

        $search = trim((string) ($filters['q'] ?? ''));
        $categoryId = (int) ($filters['category'] ?? 0);
        $stock = (string) ($filters['stock'] ?? '');
        $active = (string) ($filters['active'] ?? '');
        $sortKey = isset(self::SORTABLE[(string) ($filters['sort'] ?? '')]) ? (string) $filters['sort'] : 'name';
        $dir = strtolower((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';

        $where = [];
        $params = [];

        if ($search !== '') {
            // Satu placeholder per kemunculan (PDO native prepare tidak boleh mengulang nama).
            $where[] = '(p.sku LIKE :q_sku OR p.name LIKE :q_name OR p.storage_location LIKE :q_location OR c.name LIKE :q_category)';
            $term = '%' . $search . '%';
            $params['q_sku'] = $term;
            $params['q_name'] = $term;
            $params['q_location'] = $term;
            $params['q_category'] = $term;
        }

        if ($categoryId > 0) {
            $where[] = 'p.category_id = :category_id';
            $params['category_id'] = $categoryId;
        }

        if (in_array($stock, ['in', 'low', 'out'], true)) {
            $where[] = 'p.stock_status = :stock_status';
            $params['stock_status'] = $stock;
        }

        if ($active === '1' || $active === '0') {
            $where[] = 'p.is_active = :is_active';
            $params['is_active'] = (int) $active;
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM products p JOIN categories c ON c.id = p.category_id' . $whereSql
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        $orderBy = self::SORTABLE[$sortKey] . ' ' . $dir;
        if ($sortKey !== 'name') {
            $orderBy .= ', p.name ASC';
        }

        $sql = 'SELECT p.id, p.sku, p.name, p.unit, p.stock_qty, p.min_stock, p.stock_status,
                       p.purchase_price, p.selling_price, p.storage_location, p.is_active,
                       p.created_at, c.name AS category_name, c.id AS category_id
                FROM products p
                JOIN categories c ON c.id = p.category_id' . $whereSql . '
                ORDER BY ' . $orderBy . '
                LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items'    => $stmt->fetchAll(),
            'total'    => $total,
            'page'     => $page,
            'pages'    => $pages,
            'per_page' => $perPage,
            'filters'  => [
                'q'        => $search,
                'category' => $categoryId,
                'stock'    => $stock,
                'active'   => $active,
                'sort'     => $sortKey,
                'dir'      => strtolower($dir),
            ],
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT p.*, c.name AS category_name, c.is_active AS category_active
             FROM products p
             JOIN categories c ON c.id = p.category_id
             WHERE p.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Riwayat pergerakan stok dari ledger (bukan tabel rekap).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function history(int $productId, int $limit = 50): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT i.id, i.qty, i.qty_change, i.stock_before, i.stock_after, i.unit_cost, i.created_at,
                    t.trx_number, t.type, t.trx_date, t.status, t.source_or_purpose
             FROM stock_transaction_items i
             JOIN stock_transactions t ON t.id = i.transaction_id
             WHERE i.product_id = :product_id
             ORDER BY i.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Simpan barang baru. Bila stok awal > 0, dibuat transaksi masuk
     * "Saldo Awal" lewat StockService dalam transaksi database yang sama.
     *
     * @param array<string,mixed> $data
     */
    public static function create(array $data, ?int $userId = null): int
    {
        $pdo = Database::pdo();
        $openingStock = (int) ($data['opening_stock'] ?? 0);
        $purchasePrice = self::nullablePrice($data['purchase_price'] ?? null);
        $sellingPrice = self::nullablePrice($data['selling_price'] ?? null);

        $productId = Database::transaction(function () use ($pdo, $data, $userId, $openingStock, $purchasePrice, $sellingPrice): int {
            $now = date('Y-m-d H:i:s');

            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO products
                        (sku, name, category_id, description, unit, stock_qty, min_stock,
                         purchase_price, selling_price, storage_location, is_active, created_at, updated_at)
                     VALUES
                        (:sku, :name, :category_id, :description, :unit, 0, :min_stock,
                         :purchase_price, :selling_price, :storage_location, :is_active, :created_at, :updated_at)'
                );
                $stmt->execute([
                    'sku'              => trim((string) $data['sku']),
                    'name'             => trim((string) $data['name']),
                    'category_id'      => (int) $data['category_id'],
                    'description'      => self::nullable($data['description'] ?? null),
                    'unit'             => (string) $data['unit'],
                    'min_stock'        => (int) ($data['min_stock'] ?? 0),
                    'purchase_price'   => $purchasePrice,
                    'selling_price'    => $sellingPrice,
                    'storage_location' => self::nullable($data['storage_location'] ?? null),
                    'is_active'        => (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    throw new AppException('SKU sudah digunakan.', ['sku' => 'SKU sudah digunakan.']);
                }
                throw $e;
            }

            $id = (int) $pdo->lastInsertId();

            if ($openingStock > 0) {
                $service = new StockService();
                $trx = $service->createIn([
                    'trx_date'           => date('Y-m-d H:i:s'),
                    'source_or_purpose'  => 'Saldo Awal',
                    'notes'              => 'Stok awal saat barang dibuat.',
                ], [
                    ['product_id' => $id, 'qty' => $openingStock, 'unit_cost' => $purchasePrice],
                ], $userId);

                $pdo->prepare('UPDATE products SET opening_transaction_id = :trx_id WHERE id = :id')
                    ->execute(['trx_id' => (int) $trx['id'], 'id' => $id]);
            }

            ActivityLogService::log([
                'action'      => 'product.create',
                'module'      => 'master',
                'description' => 'Menambah barang "' . trim((string) $data['name']) . '" (SKU ' . trim((string) $data['sku']) . ')'
                    . ($openingStock > 0 ? ' dengan stok awal ' . $openingStock . ' unit.' : ' tanpa stok awal.'),
                'entity_type' => 'product',
                'entity_id'   => $id,
                'user_id'     => $userId,
            ]);

            return $id;
        });

        return $productId;
    }

    /**
     * Ubah data barang. Tidak menyentuh kolom stok (stock_qty).
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public static function update(int $id, array $data, ?int $userId = null): array
    {
        $existing = self::find($id);
        if ($existing === null) {
            throw new AppException('Barang tidak ditemukan.');
        }

        $pdo = Database::pdo();

        try {
            $stmt = $pdo->prepare(
                'UPDATE products SET
                    sku = :sku,
                    name = :name,
                    category_id = :category_id,
                    description = :description,
                    unit = :unit,
                    min_stock = :min_stock,
                    purchase_price = :purchase_price,
                    selling_price = :selling_price,
                    storage_location = :storage_location,
                    is_active = :is_active,
                    updated_at = :updated_at
                 WHERE id = :id'
            );
            $stmt->execute([
                'sku'              => trim((string) $data['sku']),
                'name'             => trim((string) $data['name']),
                'category_id'      => (int) $data['category_id'],
                'description'      => self::nullable($data['description'] ?? null),
                'unit'             => (string) $data['unit'],
                'min_stock'        => (int) ($data['min_stock'] ?? 0),
                'purchase_price'   => self::nullablePrice($data['purchase_price'] ?? null),
                'selling_price'    => self::nullablePrice($data['selling_price'] ?? null),
                'storage_location' => self::nullable($data['storage_location'] ?? null),
                'is_active'        => (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0,
                'updated_at'       => date('Y-m-d H:i:s'),
                'id'               => $id,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('SKU sudah digunakan.', ['sku' => 'SKU sudah digunakan.']);
            }
            throw $e;
        }

        ActivityLogService::log([
            'action'      => 'product.update',
            'module'      => 'master',
            'description' => 'Mengubah data barang "' . (string) $existing['name'] . '" (SKU ' . (string) $existing['sku'] . ').',
            'entity_type' => 'product',
            'entity_id'   => $id,
            'user_id'     => $userId,
        ]);

        return self::find($id) ?? [];
    }

    /**
     * Hapus barang. Hanya boleh bila belum pernah punya transaksi (D6).
     */
    public static function delete(int $id, ?int $userId = null): void
    {
        $product = self::find($id);
        if ($product === null) {
            throw new AppException('Barang tidak ditemukan.');
        }

        if (self::hasTransactions($id)) {
            throw new AppException(sprintf(
                'Barang "%s" tidak dapat dihapus karena sudah memiliki riwayat transaksi. Nonaktifkan barang ini agar tidak dipakai lagi.',
                (string) $product['name']
            ));
        }

        try {
            Database::pdo()->prepare('DELETE FROM products WHERE id = :id')->execute(['id' => $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Barang tidak dapat dihapus karena masih dipakai data lain. Nonaktifkan barang ini.');
            }
            throw $e;
        }

        ActivityLogService::log([
            'action'      => 'product.delete',
            'module'      => 'master',
            'description' => 'Menghapus barang "' . (string) $product['name'] . '" (SKU ' . (string) $product['sku'] . ').',
            'entity_type' => 'product',
            'entity_id'   => $id,
            'user_id'     => $userId,
        ]);
    }

    public static function hasTransactions(int $productId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM stock_transaction_items WHERE product_id = :id');
        $stmt->execute(['id' => $productId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Aktif/nonaktifkan barang.
     */
    public static function toggleActive(int $id, ?int $userId = null): bool
    {
        $product = self::find($id);
        if ($product === null) {
            throw new AppException('Barang tidak ditemukan.');
        }

        $newState = (int) $product['is_active'] === 1 ? 0 : 1;

        Database::pdo()
            ->prepare('UPDATE products SET is_active = :is_active, updated_at = :updated_at WHERE id = :id')
            ->execute([
                'is_active'  => $newState,
                'updated_at' => date('Y-m-d H:i:s'),
                'id'         => $id,
            ]);

        ActivityLogService::log([
            'action'      => 'product.status',
            'module'      => 'master',
            'description' => ($newState === 1 ? 'Mengaktifkan' : 'Menonaktifkan') . ' barang "' . (string) $product['name'] . '".',
            'entity_type' => 'product',
            'entity_id'   => $id,
            'user_id'     => $userId,
        ]);

        return $newState === 1;
    }

    public static function skuExists(string $sku, ?int $ignoreId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM products WHERE sku = :sku';
        $params = ['sku' => $sku];
        if ($ignoreId !== null && $ignoreId > 0) {
            $sql .= ' AND id <> :id';
            $params['id'] = $ignoreId;
        }

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    private static function nullable(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    private static function nullablePrice(mixed $value): ?float
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : round((float) $value, 2);
    }
}
