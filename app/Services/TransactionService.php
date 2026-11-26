<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * Riwayat transaksi stok: daftar (search/filter/sort/pagination) dan detail.
 * Penulisan transaksi tetap hanya lewat StockService.
 */
final class TransactionService
{
    public const PER_PAGE = 15;

    public const TYPE_LABELS = [
        'in'       => 'Barang Masuk',
        'out'      => 'Barang Keluar',
        'reversal' => 'Koreksi',
    ];

    public const SORTABLE = [
        'trx_date'   => 't.trx_date',
        'trx_number' => 't.trx_number',
        'type'       => 't.type',
        'total_qty'  => 't.total_qty',
    ];

    /**
     * @param array{q?:string,type?:string,date_from?:string,date_to?:string,user?:int,sort?:string,dir?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,filters:array<string,mixed>}
     */
    public static function paginate(array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $pdo = Database::pdo();

        $search = trim((string) ($filters['q'] ?? ''));
        $type = (string) ($filters['type'] ?? '');
        $dateFrom = self::normalizeDate((string) ($filters['date_from'] ?? ''));
        $dateTo = self::normalizeDate((string) ($filters['date_to'] ?? ''));
        $userId = (int) ($filters['user'] ?? 0);
        $sortKey = isset(self::SORTABLE[(string) ($filters['sort'] ?? '')]) ? (string) $filters['sort'] : 'trx_date';
        $dir = strtolower((string) ($filters['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $where = [];
        $params = [];

        if ($search !== '') {
            // Satu placeholder per kemunculan (native prepare tidak mengulang nama).
            $where[] = '(t.trx_number LIKE :q_number OR t.source_or_purpose LIKE :q_source'
                . ' OR t.recipient LIKE :q_recipient OR t.notes LIKE :q_notes)';
            $term = '%' . $search . '%';
            $params['q_number'] = $term;
            $params['q_source'] = $term;
            $params['q_recipient'] = $term;
            $params['q_notes'] = $term;
        }

        if (isset(self::TYPE_LABELS[$type])) {
            $where[] = 't.type = :type';
            $params['type'] = $type;
        }

        if ($dateFrom !== null) {
            $where[] = 't.trx_date >= :date_from';
            $params['date_from'] = $dateFrom . ' 00:00:00';
        }

        if ($dateTo !== null) {
            $where[] = 't.trx_date <= :date_to';
            $params['date_to'] = $dateTo . ' 23:59:59';
        }

        if ($userId > 0) {
            $where[] = 't.created_by = :created_by';
            $params['created_by'] = $userId;
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countStmt = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(t.total_qty), 0) FROM stock_transactions t' . $whereSql);
        $countStmt->execute($params);
        [$total, $totalQty] = $countStmt->fetch(PDO::FETCH_NUM);
        $total = (int) $total;

        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        $orderBy = self::SORTABLE[$sortKey] . ' ' . $dir . ', t.id ' . $dir;

        $sql = 'SELECT t.id, t.trx_number, t.type, t.status, t.trx_date, t.source_or_purpose,
                       t.recipient, t.total_lines, t.total_qty, t.reversal_of_id,
                       u.full_name AS user_name
                FROM stock_transactions t
                LEFT JOIN users u ON u.id = t.created_by' . $whereSql . '
                ORDER BY ' . $orderBy . '
                LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $todayQty = self::todayQty(date('Y-m-d'));

        return [
            'items'    => $stmt->fetchAll(),
            'total'    => $total,
            'page'     => $page,
            'pages'    => $pages,
            'per_page' => $perPage,
            'summary'  => [
                'total' => $total,
                'qty'   => (int) $totalQty,
                'in'    => $todayQty['in'],
                'out'   => $todayQty['out'],
            ],
            'filters'  => [
                'q'         => $search,
                'type'      => isset(self::TYPE_LABELS[$type]) ? $type : '',
                'date_from' => $dateFrom ?? '',
                'date_to'   => $dateTo ?? '',
                'user'      => $userId,
                'sort'      => $sortKey,
                'dir'       => strtolower($dir),
            ],
        ];
    }

    /**
     * Total unit masuk & keluar (posted) pada satu tanggal.
     *
     * @return array{in:int,out:int}
     */
    private static function todayQty(string $date): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN type = 'in' THEN total_qty END), 0),
                    COALESCE(SUM(CASE WHEN type = 'out' THEN total_qty END), 0)
             FROM stock_transactions
             WHERE status = 'posted' AND DATE(trx_date) = :date"
        );
        $stmt->execute(['date' => $date]);
        [$in, $out] = $stmt->fetch(PDO::FETCH_NUM);

        return ['in' => (int) $in, 'out' => (int) $out];
    }

    /**
     * @return array<string,mixed>|null header + items + relasi koreksi
     */
    public static function find(int $id): ?array
    {
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            'SELECT t.*, u.full_name AS user_name, r.full_name AS reversed_by_name,
                    o.trx_number AS reversal_of_number, c.id AS correction_id, c.trx_number AS correction_number
             FROM stock_transactions t
             LEFT JOIN users u ON u.id = t.created_by
             LEFT JOIN users r ON r.id = t.reversed_by
             LEFT JOIN stock_transactions o ON o.id = t.reversal_of_id
             LEFT JOIN stock_transactions c ON c.reversal_of_id = t.id
             WHERE t.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $header = $stmt->fetch();

        if ($header === false) {
            return null;
        }

        $itemStmt = $pdo->prepare(
            'SELECT i.id, i.product_id, i.qty, i.qty_change, i.stock_before, i.stock_after, i.unit_cost,
                    p.sku, p.name, p.unit, p.storage_location
             FROM stock_transaction_items i
             JOIN products p ON p.id = i.product_id
             WHERE i.transaction_id = :id
             ORDER BY i.id ASC'
        );
        $itemStmt->execute(['id' => $id]);

        $header['items'] = $itemStmt->fetchAll();
        $header['total_value'] = 0.0;
        foreach ($header['items'] as $item) {
            if ($item['unit_cost'] !== null) {
                $header['total_value'] += (float) $item['unit_cost'] * (int) $item['qty'];
            }
        }

        return $header;
    }

    /**
     * Barang aktif untuk pilihan pada form transaksi.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function activeProducts(): array
    {
        return Database::pdo()->query(
            'SELECT id, sku, name, unit, stock_qty, min_stock, purchase_price, storage_location
             FROM products
             WHERE is_active = 1
             ORDER BY name ASC'
        )->fetchAll();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function users(): array
    {
        return Database::pdo()->query(
            'SELECT id, full_name, role FROM users WHERE is_active = 1 ORDER BY full_name ASC'
        )->fetchAll();
    }

    private static function normalizeDate(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $value;
    }
}
