<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;

/**
 * Data nyata untuk dashboard dan endpoint grafik.
 * Semua angka dihitung dari tabel sumber (bukan tabel rekap).
 */
final class DashboardService
{
    public const PERIODS = [30, 90, 365];

    /**
     * @return array{
     *   stats: array<string,int>,
     *   low_stock: array<int,array<string,mixed>>,
     *   recent: array<int,array<string,mixed>>,
     *   top_items: array<int,array<string,mixed>>,
     *   activities: array<int,array<string,mixed>>,
     *   monthly: array{labels:array<int,string>,in:array<int,int>,out:array<int,int>}
     * }
     */
    public static function summary(): array
    {
        $pdo = Database::pdo();

        $counts = $pdo->prepare(
            "SELECT
                (SELECT COUNT(*) FROM products WHERE is_active = 1)                       AS products_active,
                (SELECT COUNT(*) FROM products WHERE is_active = 0)                       AS products_inactive,
                (SELECT COUNT(*) FROM categories WHERE is_active = 1)                     AS categories_active,
                (SELECT COALESCE(SUM(stock_qty), 0) FROM products WHERE is_active = 1)     AS stock_units,
                (SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_status = 'low')  AS low_count,
                (SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_status = 'out')  AS out_count,
                (SELECT COUNT(*) FROM stock_transactions WHERE status = 'posted')          AS trx_posted,
                (SELECT COUNT(*) FROM stock_transactions
                  WHERE status = 'posted' AND trx_date >= :month_start)                    AS trx_month,
                (SELECT COALESCE(SUM(total_qty), 0) FROM stock_transactions
                  WHERE status = 'posted' AND type = 'out' AND trx_date >= :month_start_qty) AS qty_out_month,
                (SELECT COUNT(*) FROM users WHERE is_active = 1)                           AS users_active"
        );
        $monthStart = date('Y-m-01 00:00:00');
        $counts->execute(['month_start' => $monthStart, 'month_start_qty' => $monthStart]);
        $row = $counts->fetch(PDO::FETCH_ASSOC) ?: [];

        $stats = [];
        foreach ([
            'products_active', 'products_inactive', 'categories_active', 'stock_units',
            'low_count', 'out_count', 'trx_posted', 'trx_month', 'qty_out_month', 'users_active',
        ] as $key) {
            $stats[$key] = (int) ($row[$key] ?? 0);
        }

        $lowStock = $pdo->query(
            "SELECT p.id, p.sku, p.name, p.unit, p.stock_qty, p.min_stock, p.stock_status, c.name AS category_name
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.is_active = 1 AND p.stock_status IN ('low', 'out')
             ORDER BY p.stock_qty ASC, p.name ASC
             LIMIT 8"
        )->fetchAll();

        $recent = $pdo->query(
            "SELECT t.id, t.trx_number, t.type, t.trx_date, t.total_lines, t.total_qty, u.full_name
             FROM stock_transactions t
             LEFT JOIN users u ON u.id = t.created_by
             WHERE t.status = 'posted'
             ORDER BY t.trx_date DESC, t.id DESC
             LIMIT 6"
        )->fetchAll();

        $topStmt = $pdo->prepare(
            "SELECT p.id, p.sku, p.name, p.unit, COALESCE(SUM(i.qty), 0) AS total_out,
                    COUNT(DISTINCT i.transaction_id) AS trx_count
             FROM stock_transaction_items i
             JOIN stock_transactions t ON t.id = i.transaction_id
             JOIN products p ON p.id = i.product_id
             WHERE t.type = 'out' AND t.status = 'posted' AND t.trx_date >= :since
             GROUP BY p.id, p.sku, p.name, p.unit
             ORDER BY total_out DESC, p.name ASC
             LIMIT 5"
        );
        $topStmt->execute(['since' => (new DateTimeImmutable('-90 days'))->format('Y-m-d 00:00:00')]);

        $activities = $pdo->query(
            'SELECT action, description, user_name, created_at
             FROM activity_logs
             ORDER BY created_at DESC, id DESC
             LIMIT 6'
        )->fetchAll();

        return [
            'stats'      => $stats,
            'low_stock'  => $lowStock,
            'recent'     => $recent,
            'top_items'  => $topStmt->fetchAll(),
            'activities' => $activities,
            'monthly'    => self::monthly(12),
        ];
    }

    /**
     * Tiga dataset grafik. `period` dalam hari (30/90/365).
     *
     * @return array{
     *   period:int,
     *   range:array{from:string,to:string},
     *   monthly:array{labels:array<int,string>,in:array<int,int>,out:array<int,int>},
     *   categories:array{labels:array<int,string>,values:array<int,int>},
     *   trend:array{labels:array<int,string>,in:array<int,int>,out:array<int,int>,unit:string}
     * }
     */
    public static function charts(string $period): array
    {
        $days = in_array((int) $period, self::PERIODS, true) ? (int) $period : 30;
        $to = new DateTimeImmutable('today');
        $from = $to->modify('-' . ($days - 1) . ' days');

        return [
            'period'     => $days,
            'range'      => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
            'monthly'    => self::monthly(12),
            'categories' => self::categories(),
            'trend'      => $days === 365 ? self::trendMonthly($from, $to) : self::trendDaily($from, $to),
        ];
    }

    /**
     * Total unit masuk/keluar per bulan (posted) untuk N bulan terakhir.
     *
     * @return array{labels:array<int,string>,in:array<int,int>,out:array<int,int>}
     */
    public static function monthly(int $months = 12): array
    {
        $months = max(1, min(24, $months));
        $start = (new DateTimeImmutable('first day of this month'))->modify('-' . ($months - 1) . ' months');

        $labels = [];
        $keys = [];

        for ($i = 0; $i < $months; $i++) {
            $month = $start->modify('+' . $i . ' months');
            $keys[] = $month->format('Y-m');
            $labels[] = self::monthLabel((int) $month->format('n')) . ' ' . $month->format('Y');
        }

        $stmt = Database::pdo()->prepare(
            "SELECT DATE_FORMAT(trx_date, '%Y-%m') AS ym, type, COALESCE(SUM(total_qty), 0) AS qty
             FROM stock_transactions
             WHERE status = 'posted' AND type IN ('in', 'out') AND trx_date >= :since
             GROUP BY ym, type"
        );
        $stmt->execute(['since' => $start->format('Y-m-d 00:00:00')]);

        $in = array_fill(0, $months, 0);
        $out = array_fill(0, $months, 0);

        foreach ($stmt->fetchAll() as $row) {
            $index = array_search((string) $row['ym'], $keys, true);
            if ($index === false) {
                continue;
            }

            if ($row['type'] === 'in') {
                $in[$index] = (int) $row['qty'];
            } elseif ($row['type'] === 'out') {
                $out[$index] = (int) $row['qty'];
            }
        }

        return ['labels' => $labels, 'in' => $in, 'out' => $out];
    }

    /**
     * Distribusi unit stok per kategori aktif.
     *
     * @return array{labels:array<int,string>,values:array<int,int>}
     */
    public static function categories(): array
    {
        $rows = Database::pdo()->query(
            'SELECT c.name, COALESCE(SUM(p.stock_qty), 0) AS units
             FROM categories c
             LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1
             WHERE c.is_active = 1
             GROUP BY c.id, c.name
             ORDER BY units DESC, c.name ASC'
        )->fetchAll();

        return [
            'labels' => array_map(static fn (array $row): string => (string) $row['name'], $rows),
            'values' => array_map(static fn (array $row): int => (int) $row['units'], $rows),
        ];
    }

    /**
     * @return array{labels:array<int,string>,in:array<int,int>,out:array<int,int>,unit:string}
     */
    private static function trendDaily(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT DATE(trx_date) AS day,
                    COALESCE(SUM(CASE WHEN type = 'in' THEN total_qty END), 0) AS qty_in,
                    COALESCE(SUM(CASE WHEN type = 'out' THEN total_qty END), 0) AS qty_out
             FROM stock_transactions
             WHERE status = 'posted' AND type IN ('in', 'out') AND trx_date >= :from
             GROUP BY day"
        );
        $stmt->execute(['from' => $from->format('Y-m-d 00:00:00')]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['day']] = [(int) $row['qty_in'], (int) $row['qty_out']];
        }

        $labels = [];
        $in = [];
        $out = [];

        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            $labels[] = $day->format('d M');
            $in[] = $map[$key][0] ?? 0;
            $out[] = $map[$key][1] ?? 0;
        }

        return ['labels' => $labels, 'in' => $in, 'out' => $out, 'unit' => 'harian'];
    }

    /**
     * @return array{labels:array<int,string>,in:array<int,int>,out:array<int,int>,unit:string}
     */
    private static function trendMonthly(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT DATE_FORMAT(trx_date, '%Y-%m') AS ym,
                    COALESCE(SUM(CASE WHEN type = 'in' THEN total_qty END), 0) AS qty_in,
                    COALESCE(SUM(CASE WHEN type = 'out' THEN total_qty END), 0) AS qty_out
             FROM stock_transactions
             WHERE status = 'posted' AND type IN ('in', 'out') AND trx_date >= :from
             GROUP BY ym"
        );
        $stmt->execute(['from' => $from->format('Y-m-01 00:00:00')]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['ym']] = [(int) $row['qty_in'], (int) $row['qty_out']];
        }

        $labels = [];
        $in = [];
        $out = [];
        $cursor = $from->modify('first day of this month');
        $last = $to->modify('first day of this month');

        while ($cursor <= $last) {
            $key = $cursor->format('Y-m');
            $labels[] = self::monthLabel((int) $cursor->format('n')) . ' ' . $cursor->format('Y');
            $in[] = $map[$key][0] ?? 0;
            $out[] = $map[$key][1] ?? 0;
            $cursor = $cursor->modify('+1 month');
        }

        return ['labels' => $labels, 'in' => $in, 'out' => $out, 'unit' => 'bulanan'];
    }

    private static function monthLabel(int $month): string
    {
        $names = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        return $names[$month - 1] ?? '-';
    }
}
