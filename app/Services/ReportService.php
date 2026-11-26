<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Laporan stok & transaksi.
 *
 * - Semua angka dihitung langsung dari tabel sumber (products, categories,
 *   stock_transactions), bukan tabel rekap.
 * - Filter daftar dan ringkasan memakai klausa WHERE yang sama, sehingga
 *   ringkasan selalu menggambarkan seluruh hasil filter (bukan hanya halaman).
 * - Export dibatasi MAX_EXPORT_ROWS baris agar respons tetap wajar; bila
 *   hasil filter lebih besar, laporan memberi catatan pemotongan.
 * - CSV diawali BOM UTF-8 agar terbaca benar oleh Excel dan dilindungi dari
 *   formula injection. XLSX dibuat sebagai OOXML minimal tanpa dependensi
 *   eksternal (ZipArchive bawaan PHP).
 */
final class ReportService
{
    public const PER_PAGE = 25;

    public const MAX_EXPORT_ROWS = 5000;

    public const TABS = ['stock', 'transactions'];

    public const STOCK_SORTABLE = [
        'name'     => 'p.name',
        'sku'      => 'p.sku',
        'stock'    => 'p.stock_qty',
        'category' => 'c.name',
        'value'    => '(p.stock_qty * COALESCE(p.purchase_price, 0))',
    ];

    /**
     * @param array<string,mixed> $raw
     * @return array{q:string,category:int,stock:string,active:string,sort:string,dir:string}
     */
    public static function stockFilters(array $raw): array
    {
        $stock = (string) ($raw['stock'] ?? '');
        $active = (string) ($raw['active'] ?? '');
        $sort = (string) ($raw['sort'] ?? '');
        $dir = strtolower((string) ($raw['dir'] ?? 'asc'));

        return [
            'q'        => mb_substr(trim((string) ($raw['q'] ?? '')), 0, 100),
            'category' => max(0, (int) ($raw['category'] ?? 0)),
            'stock'    => in_array($stock, ['in', 'low', 'out'], true) ? $stock : '',
            'active'   => in_array($active, ['0', '1'], true) ? $active : '',
            'sort'     => isset(self::STOCK_SORTABLE[$sort]) ? $sort : 'name',
            'dir'      => $dir === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * @param array<string,mixed> $raw
     * @return array{q:string,type:string,date_from:string,date_to:string,user:int,product:int,category:int}
     */
    public static function transactionFilters(array $raw): array
    {
        $type = (string) ($raw['type'] ?? '');

        return [
            'q'         => mb_substr(trim((string) ($raw['q'] ?? '')), 0, 100),
            'type'      => isset(TransactionService::TYPE_LABELS[$type]) ? $type : '',
            'date_from' => self::normalizeDate((string) ($raw['date_from'] ?? '')) ?? '',
            'date_to'   => self::normalizeDate((string) ($raw['date_to'] ?? '')) ?? '',
            'user'      => max(0, (int) ($raw['user'] ?? 0)),
            'product'   => max(0, (int) ($raw['product'] ?? 0)),
            'category'  => max(0, (int) ($raw['category'] ?? 0)),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{
     *   items:array<int,array<string,mixed>>,
     *   total:int,page:int,pages:int,per_page:int,
     *   filters:array{q:string,category:int,stock:string,active:string,sort:string,dir:string},
     *   summary:array{total:int,units:int,low:int,out:int,active:int,inactive:int,value:float}
     * }
     */
    public static function stockReport(array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $filters = self::stockFilters($filters);
        $perPage = max(1, min(100, $perPage));
        $summary = self::stockSummary($filters);
        $total = $summary['total'];

        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        return [
            'items'    => self::stockRows($filters, $perPage, $offset),
            'total'    => $total,
            'page'     => $page,
            'pages'    => $pages,
            'per_page' => $perPage,
            'filters'  => $filters,
            'summary'  => $summary,
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{
     *   items:array<int,array<string,mixed>>,
     *   total:int,page:int,pages:int,per_page:int,
     *   filters:array{q:string,type:string,date_from:string,date_to:string,user:int,product:int,category:int},
     *   summary:array{documents:int,lines:int,units:int,qty_in:int,qty_out:int,corrections:int,net:int}
     * }
     */
    public static function transactionReport(array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $filters = self::transactionFilters($filters);
        $perPage = max(1, min(100, $perPage));
        $summary = self::transactionSummary($filters);
        $total = $summary['documents'];

        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        return [
            'items'    => self::transactionRows($filters, $perPage, $offset),
            'total'    => $total,
            'page'     => $page,
            'pages'    => $pages,
            'per_page' => $perPage,
            'filters'  => $filters,
            'summary'  => $summary,
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{total:int,units:int,low:int,out:int,active:int,inactive:int,value:float}
     */
    private static function stockSummary(array $filters): array
    {
        [$whereSql, $params] = self::stockWhere($filters);

        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(p.stock_qty), 0) AS units,
                    COALESCE(SUM(CASE WHEN p.stock_status = \'low\' THEN 1 ELSE 0 END), 0) AS low_count,
                    COALESCE(SUM(CASE WHEN p.stock_status = \'out\' THEN 1 ELSE 0 END), 0) AS out_count,
                    COALESCE(SUM(CASE WHEN p.is_active = 1 THEN 1 ELSE 0 END), 0) AS active_count,
                    COALESCE(SUM(CASE WHEN p.is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive_count,
                    COALESCE(SUM(p.stock_qty * COALESCE(p.purchase_price, 0)), 0) AS value
             FROM products p
             JOIN categories c ON c.id = p.category_id' . $whereSql
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total'    => (int) ($row['total'] ?? 0),
            'units'    => (int) ($row['units'] ?? 0),
            'low'      => (int) ($row['low_count'] ?? 0),
            'out'      => (int) ($row['out_count'] ?? 0),
            'active'   => (int) ($row['active_count'] ?? 0),
            'inactive' => (int) ($row['inactive_count'] ?? 0),
            'value'    => round((float) ($row['value'] ?? 0), 2),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    private static function stockRows(array $filters, int $limit, int $offset): array
    {
        $filters = self::stockFilters($filters);
        [$whereSql, $params] = self::stockWhere($filters);

        $orderBy = self::STOCK_SORTABLE[$filters['sort']] . ($filters['dir'] === 'desc' ? ' DESC' : ' ASC');
        if ($filters['sort'] !== 'name') {
            $orderBy .= ', p.name ASC';
        }

        $stmt = Database::pdo()->prepare(
            'SELECT p.id, p.sku, p.name, p.unit, p.stock_qty, p.min_stock, p.stock_status,
                    p.purchase_price, p.storage_location, p.is_active,
                    p.stock_qty * COALESCE(p.purchase_price, 0) AS stock_value,
                    c.name AS category_name
             FROM products p
             JOIN categories c ON c.id = p.category_id' . $whereSql . '
             ORDER BY ' . $orderBy . '
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{documents:int,lines:int,units:int,qty_in:int,qty_out:int,corrections:int,net:int}
     */
    private static function transactionSummary(array $filters): array
    {
        [$whereSql, $params] = self::transactionWhere($filters);

        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) AS documents,
                    COALESCE(SUM(t.total_lines), 0) AS line_count,
                    COALESCE(SUM(t.total_qty), 0) AS units,
                    COALESCE(SUM(CASE WHEN t.type = \'in\' AND t.status = \'posted\' THEN t.total_qty ELSE 0 END), 0) AS qty_in,
                    COALESCE(SUM(CASE WHEN t.type = \'out\' AND t.status = \'posted\' THEN t.total_qty ELSE 0 END), 0) AS qty_out,
                    COALESCE(SUM(CASE WHEN t.type = \'reversal\' THEN 1 ELSE 0 END), 0) AS corrections
             FROM stock_transactions t
             LEFT JOIN users u ON u.id = t.created_by' . $whereSql
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $qtyIn = (int) ($row['qty_in'] ?? 0);
        $qtyOut = (int) ($row['qty_out'] ?? 0);

        return [
            'documents'   => (int) ($row['documents'] ?? 0),
            'lines'       => (int) ($row['line_count'] ?? 0),
            'units'       => (int) ($row['units'] ?? 0),
            'qty_in'      => $qtyIn,
            'qty_out'     => $qtyOut,
            'corrections' => (int) ($row['corrections'] ?? 0),
            'net'         => $qtyIn - $qtyOut,
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    private static function transactionRows(array $filters, int $limit, int $offset): array
    {
        [$whereSql, $params] = self::transactionWhere($filters);

        $stmt = Database::pdo()->prepare(
            'SELECT t.id, t.trx_number, t.type, t.status, t.trx_date, t.source_or_purpose,
                    t.recipient, t.notes, t.total_lines, t.total_qty, t.reversal_of_id,
                    u.full_name AS user_name
             FROM stock_transactions t
             LEFT JOIN users u ON u.id = t.created_by' . $whereSql . '
             ORDER BY t.trx_date DESC, t.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{0:string,1:array<string,mixed>}
     */
    private static function stockWhere(array $filters): array
    {
        $filters = self::stockFilters($filters);
        $where = [];
        $params = [];

        if ($filters['q'] !== '') {
            $where[] = '(p.sku LIKE :q_sku OR p.name LIKE :q_name OR p.storage_location LIKE :q_location'
                . ' OR p.description LIKE :q_description OR c.name LIKE :q_category)';
            $term = '%' . $filters['q'] . '%';
            $params['q_sku'] = $term;
            $params['q_name'] = $term;
            $params['q_location'] = $term;
            $params['q_description'] = $term;
            $params['q_category'] = $term;
        }

        if ($filters['category'] > 0) {
            $where[] = 'p.category_id = :category_id';
            $params['category_id'] = $filters['category'];
        }

        if ($filters['stock'] !== '') {
            $where[] = 'p.stock_status = :stock_status';
            $params['stock_status'] = $filters['stock'];
        }

        if ($filters['active'] !== '') {
            $where[] = 'p.is_active = :is_active';
            $params['is_active'] = (int) $filters['active'];
        }

        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{0:string,1:array<string,mixed>}
     */
    private static function transactionWhere(array $filters): array
    {
        $filters = self::transactionFilters($filters);
        $where = [];
        $params = [];

        if ($filters['q'] !== '') {
            $where[] = '(t.trx_number LIKE :q_number OR t.source_or_purpose LIKE :q_source'
                . ' OR t.recipient LIKE :q_recipient OR t.notes LIKE :q_notes OR u.full_name LIKE :q_user)';
            $term = '%' . $filters['q'] . '%';
            $params['q_number'] = $term;
            $params['q_source'] = $term;
            $params['q_recipient'] = $term;
            $params['q_notes'] = $term;
            $params['q_user'] = $term;
        }

        if ($filters['type'] !== '') {
            $where[] = 't.type = :type';
            $params['type'] = $filters['type'];
        }

        if ($filters['date_from'] !== '') {
            $where[] = 't.trx_date >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }

        if ($filters['date_to'] !== '') {
            $where[] = 't.trx_date <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        if ($filters['user'] > 0) {
            $where[] = 't.created_by = :created_by';
            $params['created_by'] = $filters['user'];
        }

        if ($filters['product'] > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM stock_transaction_items fi
                        WHERE fi.transaction_id = t.id AND fi.product_id = :filter_product)';
            $params['filter_product'] = $filters['product'];
        }

        if ($filters['category'] > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM stock_transaction_items fi
                        JOIN products fp ON fp.id = fi.product_id
                        WHERE fi.transaction_id = t.id AND fp.category_id = :filter_category)';
            $params['filter_category'] = $filters['category'];
        }

        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * Payload lengkap untuk halaman export.
     *
     * @param array<string,mixed> $filters
     * @return array{
     *   report:string,title:string,headers:array<int,array{label:string,type:string}>,
     *   widths:array<int,float>,rows:array<int,array<int,mixed>>,
     *   summary:array<string,int|float>,filter_label:string,total:int,exported:int,
     *   truncated:bool,note:string,generated_at:string
     * }
     */
    public static function exportPayload(string $report, array $filters): array
    {
        if ($report === 'transactions') {
            return self::transactionExportPayload($filters);
        }

        return self::stockExportPayload($filters);
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private static function stockExportPayload(array $filters): array
    {
        $filters = self::stockFilters($filters);
        $summary = self::stockSummary($filters);
        $rows = self::stockRows($filters, self::MAX_EXPORT_ROWS, 0);

        $data = [];
        foreach ($rows as $row) {
            $status = stock_status((int) $row['stock_qty'], (int) $row['min_stock']);
            $data[] = [
                (string) $row['sku'],
                (string) $row['name'],
                (string) $row['category_name'],
                (string) $row['unit'],
                (int) $row['stock_qty'],
                (int) $row['min_stock'],
                $status['label'],
                $row['purchase_price'] === null ? null : (float) $row['purchase_price'],
                (float) $row['stock_value'],
                (string) ($row['storage_location'] ?? ''),
                (int) $row['is_active'] === 1 ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [
            'report'       => 'stock',
            'title'        => 'Laporan Stok',
            'headers'      => [
                ['label' => 'SKU', 'type' => 'string'],
                ['label' => 'Nama Barang', 'type' => 'string'],
                ['label' => 'Kategori', 'type' => 'string'],
                ['label' => 'Satuan', 'type' => 'string'],
                ['label' => 'Stok', 'type' => 'int'],
                ['label' => 'Stok Minimum', 'type' => 'int'],
                ['label' => 'Status Stok', 'type' => 'string'],
                ['label' => 'Harga Beli', 'type' => 'currency'],
                ['label' => 'Nilai Stok', 'type' => 'currency'],
                ['label' => 'Lokasi', 'type' => 'string'],
                ['label' => 'Status Barang', 'type' => 'string'],
            ],
            'widths'       => [16, 30, 18, 10, 9, 13, 13, 14, 16, 18, 14],
            'rows'         => $data,
            'summary'      => $summary,
            'filter_label' => self::stockFilterLabel($filters),
            'total'        => $summary['total'],
            'exported'     => count($data),
            'truncated'    => $summary['total'] > count($data),
            'note'         => self::exportNote($summary['total'], count($data)),
            'generated_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private static function transactionExportPayload(array $filters): array
    {
        $filters = self::transactionFilters($filters);
        $summary = self::transactionSummary($filters);
        $rows = self::transactionRows($filters, self::MAX_EXPORT_ROWS, 0);

        $data = [];
        foreach ($rows as $row) {
            $type = TransactionService::TYPE_LABELS[(string) $row['type']] ?? ucfirst((string) $row['type']);
            $data[] = [
                (string) $row['trx_number'],
                date('Y-m-d H:i', strtotime((string) $row['trx_date']) ?: time()),
                $type,
                (string) $row['status'] === 'posted' ? 'Posted' : 'Dikoreksi',
                (string) ($row['source_or_purpose'] ?? ''),
                (string) ($row['recipient'] ?? ''),
                (string) ($row['user_name'] ?? ''),
                (int) $row['total_lines'],
                (int) $row['total_qty'],
                (string) ($row['notes'] ?? ''),
            ];
        }

        return [
            'report'       => 'transactions',
            'title'        => 'Laporan Transaksi',
            'headers'      => [
                ['label' => 'Nomor Dokumen', 'type' => 'string'],
                ['label' => 'Tanggal', 'type' => 'date'],
                ['label' => 'Jenis', 'type' => 'string'],
                ['label' => 'Status', 'type' => 'string'],
                ['label' => 'Sumber / Tujuan', 'type' => 'string'],
                ['label' => 'Penerima', 'type' => 'string'],
                ['label' => 'Dibuat Oleh', 'type' => 'string'],
                ['label' => 'Baris', 'type' => 'int'],
                ['label' => 'Total Unit', 'type' => 'int'],
                ['label' => 'Catatan', 'type' => 'string'],
            ],
            'widths'       => [22, 18, 16, 12, 32, 18, 20, 8, 11, 32],
            'rows'         => $data,
            'summary'      => $summary,
            'filter_label' => self::transactionFilterLabel($filters),
            'total'        => $summary['documents'],
            'exported'     => count($data),
            'truncated'    => $summary['documents'] > count($data),
            'note'         => self::exportNote($summary['documents'], count($data)),
            'generated_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * CSV UTF-8 dengan BOM, aman dari formula injection.
     */
    public static function csv(string $report, array $filters): string
    {
        $payload = self::exportPayload($report, $filters);

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('Tidak dapat menyiapkan berkas CSV.');
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_map(static fn (array $header): string => $header['label'], $payload['headers']));

        foreach ($payload['rows'] as $row) {
            fputcsv($handle, array_map(static fn (mixed $value): string => self::csvCell($value), $row));
        }

        if ($payload['truncated']) {
            fputcsv($handle, ['CATATAN: ' . $payload['note']]);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return is_string($content) ? $content : '';
    }

    /**
     * XLSX OOXML minimal: sheet Ringkasan + sheet Data.
     */
    public static function xlsx(string $report, array $filters): string
    {
        $payload = self::exportPayload($report, $filters);

        $dataRows = [];
        $headerCells = [];
        foreach ($payload['headers'] as $header) {
            $headerCells[] = self::xlsxCell($header['label'], 'string', 1);
        }
        $dataRows[] = $headerCells;

        foreach ($payload['rows'] as $row) {
            $cells = [];
            foreach ($payload['headers'] as $index => $header) {
                $type = $header['type'];
                $style = match ($type) {
                    'currency' => 5,
                    'int'      => 4,
                    'date'     => 6,
                    default    => 0,
                };
                $cells[] = self::xlsxCell($row[$index] ?? null, $type, $style);
            }
            $dataRows[] = $cells;
        }

        $summaryRows = self::summarySheetRows($payload);

        $sheet1 = self::worksheetXml($summaryRows, [30.0, 70.0], null, false, true);
        $sheet2 = self::worksheetXml($dataRows, $payload['widths'], self::dataRange($payload), true, false);

        $zip = new ZipArchive();
        $path = tempnam(sys_get_temp_dir(), 'smarta_xlsx_');
        if ($path === false) {
            throw new RuntimeException('Tidak dapat menyiapkan berkas XLSX.');
        }

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($path);
            throw new RuntimeException('Tidak dapat membuat arsip XLSX.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
        $zip->addFromString('_rels/.rels', self::rootRelsXml());
        $zip->addFromString('xl/workbook.xml', self::workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1);
        $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2);
        $zip->close();

        $content = file_get_contents($path);
        @unlink($path);

        if (!is_string($content)) {
            throw new RuntimeException('Gagal membaca berkas XLSX yang dibuat.');
        }

        return $content;
    }

    public static function filename(string $report, string $format): string
    {
        $base = $report === 'transactions' ? 'laporan-transaksi' : 'laporan-stok';

        return $base . '_' . date('Y-m-d_Hi') . '.' . ($format === 'xlsx' ? 'xlsx' : 'csv');
    }

    /**
     * Pilihan barang untuk filter laporan transaksi (termasuk nonaktif,
     * karena transaksi lama tetap harus bisa ditelusuri).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function productOptions(): array
    {
        return Database::pdo()->query(
            'SELECT id, sku, name, is_active FROM products ORDER BY name ASC'
        )->fetchAll();
    }

    /**
     * @param array<string,mixed> $filters
     */
    private static function stockFilterLabel(array $filters): string
    {
        $parts = [];

        if ($filters['q'] !== '') {
            $parts[] = 'Pencarian: "' . $filters['q'] . '"';
        }

        if ($filters['category'] > 0) {
            $stmt = Database::pdo()->prepare('SELECT name FROM categories WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $filters['category']]);
            $name = $stmt->fetchColumn();
            $parts[] = 'Kategori: ' . ($name === false ? '#' . $filters['category'] : (string) $name);
        }

        if ($filters['stock'] !== '') {
            $labels = ['in' => 'Stok aman', 'low' => 'Stok menipis', 'out' => 'Stok habis'];
            $parts[] = 'Status stok: ' . ($labels[$filters['stock']] ?? $filters['stock']);
        }

        if ($filters['active'] !== '') {
            $parts[] = 'Status barang: ' . ($filters['active'] === '1' ? 'Aktif' : 'Nonaktif');
        }

        if ($filters['sort'] !== 'name' || $filters['dir'] !== 'asc') {
            $sortLabels = [
                'name'     => 'Nama',
                'sku'      => 'SKU',
                'stock'    => 'Stok',
                'category' => 'Kategori',
                'value'    => 'Nilai stok',
            ];
            $parts[] = 'Urutan: ' . ($sortLabels[$filters['sort']] ?? $filters['sort'])
                . ($filters['dir'] === 'desc' ? ' menurun' : ' menaik');
        }

        return $parts === [] ? 'Semua barang (tanpa filter)' : implode(' · ', $parts);
    }

    /**
     * @param array<string,mixed> $filters
     */
    private static function transactionFilterLabel(array $filters): string
    {
        $parts = [];

        if ($filters['date_from'] !== '' && $filters['date_to'] !== '') {
            $parts[] = 'Periode: ' . $filters['date_from'] . ' s.d. ' . $filters['date_to'];
        } elseif ($filters['date_from'] !== '') {
            $parts[] = 'Sejak: ' . $filters['date_from'];
        } elseif ($filters['date_to'] !== '') {
            $parts[] = 'Sampai: ' . $filters['date_to'];
        }

        if ($filters['type'] !== '') {
            $parts[] = 'Jenis: ' . (TransactionService::TYPE_LABELS[$filters['type']] ?? $filters['type']);
        }

        if ($filters['category'] > 0) {
            $stmt = Database::pdo()->prepare('SELECT name FROM categories WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $filters['category']]);
            $name = $stmt->fetchColumn();
            $parts[] = 'Kategori: ' . ($name === false ? '#' . $filters['category'] : (string) $name);
        }

        if ($filters['product'] > 0) {
            $stmt = Database::pdo()->prepare('SELECT name FROM products WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $filters['product']]);
            $name = $stmt->fetchColumn();
            $parts[] = 'Barang: ' . ($name === false ? '#' . $filters['product'] : (string) $name);
        }

        if ($filters['user'] > 0) {
            $stmt = Database::pdo()->prepare('SELECT full_name FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $filters['user']]);
            $name = $stmt->fetchColumn();
            $parts[] = 'Pengguna: ' . ($name === false ? '#' . $filters['user'] : (string) $name);
        }

        if ($filters['q'] !== '') {
            $parts[] = 'Pencarian: "' . $filters['q'] . '"';
        }

        return $parts === [] ? 'Semua transaksi (tanpa filter)' : implode(' · ', $parts);
    }

    private static function exportNote(int $total, int $exported): string
    {
        if ($total > $exported) {
            return 'Data dibatasi ' . number_format($exported, 0, ',', '.') . ' baris dari total '
                . number_format($total, 0, ',', '.') . ' baris. Persempit filter untuk mengekspor sisanya.';
        }

        return 'Seluruh ' . number_format($exported, 0, ',', '.') . ' baris hasil filter diekspor.';
    }

    private static function csvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return number_format($value, 2, '.', '');
        }

        $text = (string) $value;

        // Cegah formula injection saat file dibuka di spreadsheet.
        if (preg_match('/^[=+\-@\t\r]/', $text) === 1) {
            return "'" . $text;
        }

        return $text;
    }

    private static function normalizeDate(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $value;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<int,array<int,array{v:mixed,t:string,s:int}>>
     */
    private static function summarySheetRows(array $payload): array
    {
        $summary = $payload['summary'];

        if ($payload['report'] === 'transactions') {
            $pairs = [
                ['Jumlah dokumen', $summary['documents'], 'int'],
                ['Jumlah baris barang', $summary['lines'], 'int'],
                ['Total unit tercatat', $summary['units'], 'int'],
                ['Unit barang masuk (posted)', $summary['qty_in'], 'int'],
                ['Unit barang keluar (posted)', $summary['qty_out'], 'int'],
                ['Selisih masuk - keluar', $summary['net'], 'int'],
                ['Dokumen koreksi', $summary['corrections'], 'int'],
            ];
        } else {
            $pairs = [
                ['Jumlah barang', $summary['total'], 'int'],
                ['Total unit stok', $summary['units'], 'int'],
                ['Stok menipis', $summary['low'], 'int'],
                ['Stok habis', $summary['out'], 'int'],
                ['Barang aktif', $summary['active'], 'int'],
                ['Barang nonaktif', $summary['inactive'], 'int'],
                ['Nilai persediaan (harga beli)', $summary['value'], 'currency'],
            ];
        }

        $rows = [];
        $rows[] = [self::xlsxCell($payload['title'], 'string', 2)];
        $rows[] = [self::xlsxCell('Dibuat', 'string', 3), self::xlsxCell($payload['generated_at'] . ' WIB', 'string')];
        $rows[] = [self::xlsxCell('Filter', 'string', 3), self::xlsxCell($payload['filter_label'], 'string')];
        $rows[] = [self::xlsxCell('Sumber data', 'string', 3), self::xlsxCell('Database SMARTA (produk, kategori, transaksi stok)', 'string')];
        $rows[] = [self::xlsxCell('', 'string')];
        $rows[] = [self::xlsxCell('Ringkasan', 'string', 3)];

        foreach ($pairs as [$label, $value, $type]) {
            $style = $type === 'currency' ? 5 : 4;
            $rows[] = [self::xlsxCell($label, 'string', 3), self::xlsxCell($value, $type, $style)];
        }

        $rows[] = [self::xlsxCell('', 'string')];
        $rows[] = [self::xlsxCell('Baris diekspor', 'string', 3), self::xlsxCell($payload['exported'], 'int', 4)];
        $rows[] = [self::xlsxCell('Catatan', 'string', 3), self::xlsxCell($payload['note'], 'string')];

        return $rows;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function dataRange(array $payload): string
    {
        $lastColumn = self::columnLetter(max(1, count($payload['headers'])));

        return 'A1:' . $lastColumn . (count($payload['rows']) + 1);
    }

    /**
     * @param array<int,array<int,array{v:mixed,t:string,s:int}>> $rows
     * @param array<int,float> $widths
     */
    private static function worksheetXml(array $rows, array $widths, ?string $autoFilter, bool $freezeFirstRow, bool $selected): string
    {
        $maxColumns = 1;
        $xmlRows = [];

        foreach ($rows as $rowIndex => $row) {
            $maxColumns = max($maxColumns, count($row));
            $cells = [];

            foreach ($row as $columnIndex => $cell) {
                $reference = self::columnLetter($columnIndex + 1) . ($rowIndex + 1);
                $cells[] = self::xlsxCellXml($reference, $cell);
            }

            $xmlRows[] = '<row r="' . ($rowIndex + 1) . '">' . implode('', $cells) . '</row>';
        }

        $lastReference = self::columnLetter($maxColumns) . max(1, count($rows));
        $cols = '';
        foreach ($widths as $index => $width) {
            $cols .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="'
                . number_format($width, 1, '.', '') . '" customWidth="1"/>';
        }

        $view = $selected ? '<sheetView tabSelected="1" workbookViewId="0"/>' : '<sheetView workbookViewId="0"/>';
        if ($freezeFirstRow) {
            $view = '<sheetView' . ($selected ? ' tabSelected="1"' : '') . ' workbookViewId="0">'
                . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
                . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/>'
                . '</sheetView>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:' . $lastReference . '"/>'
            . '<sheetViews>' . $view . '</sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>' . $cols . '</cols>'
            . '<sheetData>' . implode('', $xmlRows) . '</sheetData>'
            . ($autoFilter !== null ? '<autoFilter ref="' . $autoFilter . '"/>' : '')
            . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            . '</worksheet>';
    }

    /**
     * @return array{v:mixed,t:string,s:int}
     */
    private static function xlsxCell(mixed $value, string $type, int $style = 0): array
    {
        return ['v' => $value, 't' => $type, 's' => $style];
    }

    /**
     * @param array{v:mixed,t:string,s:int} $cell
     */
    private static function xlsxCellXml(string $reference, array $cell): string
    {
        $style = $cell['s'] > 0 ? ' s="' . $cell['s'] . '"' : '';
        $value = $cell['v'];

        if ($value === null || $value === '') {
            return '<c r="' . $reference . '"' . $style . '/>';
        }

        if ($cell['t'] === 'date') {
            $timestamp = strtotime((string) $value);
            $serial = $timestamp === false ? 0.0 : ($timestamp - strtotime('1899-12-30 00:00:00')) / 86400;

            return '<c r="' . $reference . '"' . $style . '><v>'
                . number_format($serial, 6, '.', '') . '</v></c>';
        }

        if ($cell['t'] === 'string') {
            return '<c r="' . $reference . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">'
                . self::xml((string) $value) . '</t></is></c>';
        }

        $number = is_float($value)
            ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.')
            : (string) (int) $value;

        if ($number === '' || $number === '-') {
            $number = '0';
        }

        return '<c r="' . $reference . '"' . $style . '><v>' . $number . '</v></c>';
    }

    private static function columnLetter(int $number): string
    {
        $letters = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $letters = chr(65 + $remainder) . $letters;
            $number = intdiv($number - 1, 26);
        }

        return $letters;
    }

    private static function xml(string $value): string
    {
        $value = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $value) ?? '';

        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView/></bookViews>'
            . '<sheets>'
            . '<sheet name="Ringkasan" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Data" sheetId="2" r:id="rId2"/>'
            . '</sheets>'
            . '</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2">'
            . '<numFmt numFmtId="164" formatCode="&quot;Rp&quot;#,##0"/>'
            . '<numFmt numFmtId="165" formatCode="dd-mm-yyyy hh:mm"/>'
            . '</numFmts>'
            . '<fonts count="4">'
            . '<font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="14"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFD1D5DB"/></left><right style="thin"><color rgb="FFD1D5DB"/></right>'
            . '<top style="thin"><color rgb="FFD1D5DB"/></top><bottom style="thin"><color rgb="FFD1D5DB"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
