<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Core\Database;
use PDO;
use PDOException;

/**
 * Satu-satunya tempat perubahan stok terjadi.
 *
 * Alur setiap dokumen (masuk/keluar):
 *   begin transaction
 *   → lock baris produk (SELECT ... FOR UPDATE, urut id ASC)
 *   → validasi (barang ada & aktif, qty > 0, stok cukup untuk keluar)
 *   → insert header + item ledger (stock_before/stock_after)
 *   → update products.stock_qty
 *   → activity log (ikut transaksi yang sama)
 *   → commit (gagal apa pun = rollback total)
 */
final class StockService
{
    public const MAX_LINES = 50;

    public const MAX_QTY = 1000000;

    public const MIN_REVERSAL_REASON_LENGTH = 10;

    /**
     * @param array{trx_date?:string,source_or_purpose?:string,recipient?:string,notes?:string} $header
     * @param array<int,array{product_id:int|string,qty:int|string,unit_cost?:float|string|null}> $items
     * @return array<string,mixed> header transaksi yang tersimpan
     */
    public function createIn(array $header, array $items, ?int $userId = null): array
    {
        return $this->create('in', $header, $items, $userId);
    }

    /**
     * @param array{trx_date?:string,source_or_purpose?:string,recipient?:string,notes?:string} $header
     * @param array<int,array{product_id:int|string,qty:int|string,unit_cost?:float|string|null}> $items
     * @return array<string,mixed>
     */
    public function createOut(array $header, array $items, ?int $userId = null): array
    {
        return $this->create('out', $header, $items, $userId);
    }

    /**
     * Koreksi (reversal) transaksi yang sudah posted.
     *
     * Transaksi asli TIDAK dihapus: statusnya menjadi `reversed` dan dibuat
     * dokumen koreksi (type `reversal`) dengan qty berlawanan. Stok tidak
     * pernah negatif: membatalkan barang masuk ditolak bila stok tidak cukup.
     *
     * @return array<string,mixed> dokumen koreksi yang tersimpan
     */
    public function reverse(int $transactionId, string $reason, ?int $userId = null): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new AppException('Alasan koreksi wajib diisi.');
        }

        if (mb_strlen($reason) < self::MIN_REVERSAL_REASON_LENGTH) {
            throw new AppException('Alasan koreksi minimal ' . self::MIN_REVERSAL_REASON_LENGTH . ' karakter.');
        }

        if (mb_strlen($reason) > 200) {
            throw new AppException('Alasan koreksi maksimal 200 karakter.');
        }

        return Database::transaction(function () use ($transactionId, $reason, $userId): array {
            $pdo = Database::pdo();

            $stmt = $pdo->prepare('SELECT * FROM stock_transactions WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $transactionId]);
            $original = $stmt->fetch();

            if ($original === false) {
                throw new AppException('Transaksi tidak ditemukan.');
            }

            if ((string) $original['status'] === 'reversed') {
                throw new AppException('Transaksi ' . $original['trx_number'] . ' sudah pernah dikoreksi.');
            }

            if (!in_array((string) $original['type'], ['in', 'out'], true)) {
                throw new AppException('Hanya transaksi barang masuk atau keluar yang dapat dikoreksi.');
            }

            $itemStmt = $pdo->prepare(
                'SELECT product_id, qty, unit_cost FROM stock_transaction_items
                 WHERE transaction_id = :id ORDER BY id ASC'
            );
            $itemStmt->execute(['id' => $transactionId]);
            $items = $itemStmt->fetchAll();

            if ($items === []) {
                throw new AppException('Transaksi ini tidak memiliki baris barang.');
            }

            $products = $this->lockProducts($pdo, array_column($items, 'product_id'));
            $reducesStock = (string) $original['type'] === 'in';
            $totalQty = 0;

            foreach ($items as $item) {
                $product = $products[(int) $item['product_id']] ?? null;

                if ($product === null) {
                    throw new AppException('Koreksi gagal. Barang pada transaksi ini sudah tidak ada.');
                }

                $totalQty += (int) $item['qty'];

                if ($reducesStock && (int) $item['qty'] > (int) $product['stock_qty']) {
                    throw new AppException(sprintf(
                        'Koreksi gagal. Stok %s hanya %s %s, tidak cukup untuk membatalkan %s %s.',
                        $product['name'],
                        number_format((int) $product['stock_qty'], 0, ',', '.'),
                        $product['unit'],
                        number_format((int) $item['qty'], 0, ',', '.'),
                        $product['unit']
                    ));
                }
            }

            $now = date('Y-m-d H:i:s');
            $trxDate = date('Y-m-d H:i:s');

            ['id' => $reversalId, 'number' => $trxNumber] = $this->insertHeader($pdo, [
                'prefix'      => 'REV',
                'type'        => 'reversal',
                'trx_date'    => $trxDate,
                'source'      => 'Koreksi ' . $original['trx_number'],
                'recipient'   => null,
                'notes'       => $reason,
                'total_lines' => count($items),
                'total_qty'   => $totalQty,
                'created_by'  => $userId,
                'reversal_of' => $transactionId,
                'created_at'  => $now,
            ]);

            $insertItem = $pdo->prepare(
                'INSERT INTO stock_transaction_items
                    (transaction_id, product_id, qty, qty_change, stock_before, stock_after, unit_cost, created_at)
                 VALUES
                    (:transaction_id, :product_id, :qty, :qty_change, :stock_before, :stock_after, :unit_cost, :created_at)'
            );
            $updateStock = $pdo->prepare('UPDATE products SET stock_qty = :stock, updated_at = :updated_at WHERE id = :id');

            foreach ($items as $item) {
                $product = $products[(int) $item['product_id']];
                $before = (int) $product['stock_qty'];
                $change = $reducesStock ? -(int) $item['qty'] : (int) $item['qty'];
                $after = $before + $change;

                $insertItem->execute([
                    'transaction_id' => $reversalId,
                    'product_id'     => (int) $item['product_id'],
                    'qty'            => (int) $item['qty'],
                    'qty_change'     => $change,
                    'stock_before'   => $before,
                    'stock_after'    => $after,
                    'unit_cost'      => $item['unit_cost'],
                    'created_at'     => $now,
                ]);

                $updateStock->execute([
                    'stock'      => $after,
                    'updated_at' => $now,
                    'id'         => (int) $item['product_id'],
                ]);

                $this->syncLowStockNotification($pdo, (int) $item['product_id'], $now);
            }

            $pdo->prepare(
                'UPDATE stock_transactions
                 SET status = :status, reversed_by = :reversed_by, reversed_at = :reversed_at,
                     reversal_reason = :reason, updated_at = :updated_at
                 WHERE id = :id'
            )->execute([
                'status'      => 'reversed',
                'reversed_by' => $userId,
                'reversed_at' => $now,
                'reason'      => $reason,
                'updated_at'  => $now,
                'id'          => $transactionId,
            ]);

            ActivityLogService::log([
                'action'      => 'stock.reverse',
                'module'      => 'stock',
                'description' => sprintf(
                    'Koreksi %s dengan %s — %d jenis barang, total %s unit. Alasan: %s',
                    $original['trx_number'],
                    $trxNumber,
                    count($items),
                    number_format($totalQty, 0, ',', '.'),
                    $reason
                ),
                'entity_type' => 'transaction',
                'entity_id'   => $reversalId,
                'user_id'     => $userId,
            ]);

            return [
                'id'            => $reversalId,
                'trx_number'    => $trxNumber,
                'type'          => 'reversal',
                'total_qty'     => $totalQty,
                'trx_date'      => $trxDate,
                'reversal_of'   => (int) $transactionId,
            ];
        });
    }

    /**
     * @param array<string,mixed> $header
     * @param array<int,array<string,mixed>> $items
     * @return array<string,mixed>
     */
    private function create(string $type, array $header, array $items, ?int $userId): array
    {
        $items = $this->normalizeItems($items);

        if ($items === []) {
            throw new AppException('Minimal satu barang harus ditambahkan ke transaksi.');
        }

        if (count($items) > self::MAX_LINES) {
            throw new AppException('Maksimal ' . self::MAX_LINES . ' barang dalam satu transaksi.');
        }

        $trxDate = $this->normalizeDate($header['trx_date'] ?? null);
        $source = trim((string) ($header['source_or_purpose'] ?? ''));
        $recipient = trim((string) ($header['recipient'] ?? ''));
        $notes = trim((string) ($header['notes'] ?? ''));
        $totalQty = 0;
        foreach ($items as $item) {
            $totalQty += $item['qty'];
        }

        if ($source === '') {
            throw new AppException($type === 'in' ? 'Sumber barang wajib diisi.' : 'Tujuan penggunaan wajib diisi.');
        }

        return Database::transaction(function () use ($type, $items, $trxDate, $source, $recipient, $notes, $totalQty, $userId): array {
            $pdo = Database::pdo();
            $products = $this->lockProducts($pdo, array_column($items, 'product_id'));

            foreach ($items as $item) {
                $product = $products[$item['product_id']] ?? null;

                if ($product === null) {
                    throw new AppException('Transaksi gagal. Barang tidak ditemukan atau sudah dihapus.');
                }

                if ((int) $product['is_active'] !== 1) {
                    throw new AppException('Transaksi gagal. Barang "' . $product['name'] . '" sedang nonaktif.');
                }

                if ($type === 'out' && $item['qty'] > (int) $product['stock_qty']) {
                    throw new AppException(sprintf(
                        'Transaksi gagal. Stok tersedia untuk %s hanya %s %s.',
                        $product['name'],
                        number_format((int) $product['stock_qty'], 0, ',', '.'),
                        $product['unit']
                    ));
                }
            }

            $prefix = $type === 'in' ? 'IN' : 'OUT';
            $now = date('Y-m-d H:i:s');

            ['id' => $trxId, 'number' => $trxNumber] = $this->insertHeader($pdo, [
                'prefix'      => $prefix,
                'type'        => $type,
                'trx_date'    => $trxDate,
                'source'      => $source,
                'recipient'   => $recipient !== '' ? $recipient : null,
                'notes'       => $notes !== '' ? $notes : null,
                'total_lines' => count($items),
                'total_qty'   => $totalQty,
                'created_by'  => $userId,
                'reversal_of' => null,
                'created_at'  => $now,
            ]);

            $insertItem = $pdo->prepare(
                'INSERT INTO stock_transaction_items
                    (transaction_id, product_id, qty, qty_change, stock_before, stock_after, unit_cost, created_at)
                 VALUES
                    (:transaction_id, :product_id, :qty, :qty_change, :stock_before, :stock_after, :unit_cost, :created_at)'
            );
            $updateStock = $pdo->prepare('UPDATE products SET stock_qty = :stock, updated_at = :updated_at WHERE id = :id');

            foreach ($items as $item) {
                $product = $products[$item['product_id']];
                $before = (int) $product['stock_qty'];
                $change = $type === 'in' ? $item['qty'] : -$item['qty'];
                $after = $before + $change;

                $insertItem->execute([
                    'transaction_id' => $trxId,
                    'product_id'     => $item['product_id'],
                    'qty'            => $item['qty'],
                    'qty_change'     => $change,
                    'stock_before'   => $before,
                    'stock_after'    => $after,
                    'unit_cost'      => $item['unit_cost'],
                    'created_at'     => $now,
                ]);

                $updateStock->execute([
                    'stock'      => $after,
                    'updated_at' => $now,
                    'id'         => $item['product_id'],
                ]);

                $this->syncLowStockNotification($pdo, (int) $item['product_id'], $now);
            }

            ActivityLogService::log([
                'action'        => $type === 'in' ? 'stock.in' : 'stock.out',
                'module'        => 'stock',
                'description'   => sprintf(
                    '%s %s — %d jenis barang, total %s unit. %s',
                    $type === 'in' ? 'Barang masuk' : 'Barang keluar',
                    $trxNumber,
                    count($items),
                    number_format($totalQty, 0, ',', '.'),
                    $source
                ),
                'entity_type'   => 'transaction',
                'entity_id'     => $trxId,
                'user_id'       => $userId,
            ]);

            return [
                'id'         => $trxId,
                'trx_number' => $trxNumber,
                'type'       => $type,
                'total_qty'  => $totalQty,
                'trx_date'   => $trxDate,
            ];
        });
    }

    /**
     * Kunci baris produk yang terlibat, urut id ASC (mencegah deadlock).
     *
     * @param array<int,int> $productIds
     * @return array<int,array<string,mixed>>
     */
    private function lockProducts(PDO $pdo, array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        sort($productIds, SORT_NUMERIC);

        $placeholders = implode(', ', array_fill(0, count($productIds), '?'));
        $sql = "SELECT id, sku, name, unit, stock_qty, is_active
                FROM products
                WHERE id IN ({$placeholders})
                ORDER BY id ASC
                FOR UPDATE";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($productIds);

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(int) $row['id']] = $row;
        }

        return $result;
    }

    /**
     * Catat notifikasi stok menipis (satu per barang per hari) dan tutup
     * notifikasi lama saat stok kembali normal. Dipanggil di dalam transaksi
     * yang sama dengan perubahan stok.
     */
    private function syncLowStockNotification(PDO $pdo, int $productId, string $now): void
    {
        $stmt = $pdo->prepare('SELECT name, unit, stock_qty, min_stock FROM products WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $productId]);
        $product = $stmt->fetch();

        if ($product === false) {
            return;
        }

        $stock = (int) $product['stock_qty'];
        $minStock = (int) $product['min_stock'];

        if ($stock > $minStock) {
            $pdo->prepare(
                "UPDATE notifications SET resolved_at = :now
                 WHERE product_id = :product_id AND type = 'low_stock' AND resolved_at IS NULL"
            )->execute(['now' => $now, 'product_id' => $productId]);

            return;
        }

        $dedupeKey = 'low-stock:' . $productId . ':' . substr($now, 0, 10);
        $title = 'Stok menipis: ' . $product['name'];
        $message = sprintf(
            'Sisa %s %s, batas minimum %s %s.',
            number_format($stock, 0, ',', '.'),
            $product['unit'],
            number_format($minStock, 0, ',', '.'),
            $product['unit']
        );

        $pdo->prepare(
            'INSERT INTO notifications (type, product_id, title, message, dedupe_key, created_at)
             VALUES (:type, :product_id, :title, :message, :dedupe_key, :created_at)
             ON DUPLICATE KEY UPDATE title = VALUES(title), message = VALUES(message),
                                     resolved_at = NULL'
        )->execute([
            'type'       => 'low_stock',
            'product_id' => $productId,
            'title'      => mb_substr($title, 0, 150),
            'message'    => mb_substr($message, 0, 255),
            'dedupe_key' => $dedupeKey,
            'created_at' => $now,
        ]);
    }

    private function nextNumber(PDO $pdo, string $prefix, string $trxDate): string
    {
        $datePart = date('Ymd', strtotime($trxDate));
        $pattern = $prefix . '-' . $datePart . '-%';

        $stmt = $pdo->prepare(
            'SELECT trx_number FROM stock_transactions
             WHERE trx_number LIKE :pattern
             ORDER BY trx_number DESC
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['pattern' => $pattern]);
        $last = $stmt->fetchColumn();

        $sequence = 1;
        if (is_string($last) && strlen($last) >= 4) {
            $sequence = ((int) substr($last, -4)) + 1;
        }

        return sprintf('%s-%s-%04d', $prefix, $datePart, $sequence);
    }

    /**
     * Insert header transaksi dengan nomor dokumen unik (retry bila bentrok).
     *
     * @param array{prefix:string,type:string,trx_date:string,source:string,recipient:?string,
     *             notes:?string,total_lines:int,total_qty:int,created_by:?int,reversal_of:?int,created_at:string} $data
     * @return array{id:int,number:string}
     */
    private function insertHeader(PDO $pdo, array $data): array
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = $this->nextNumber($pdo, $data['prefix'], $data['trx_date']);

            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO stock_transactions
                        (trx_number, type, status, trx_date, source_or_purpose, recipient, notes,
                         total_lines, total_qty, created_by, reversal_of_id, created_at, updated_at)
                     VALUES
                        (:trx_number, :type, :status, :trx_date, :source, :recipient, :notes,
                         :total_lines, :total_qty, :created_by, :reversal_of_id, :created_at, :updated_at)'
                );
                $stmt->execute([
                    'trx_number'     => $number,
                    'type'           => $data['type'],
                    'status'         => 'posted',
                    'trx_date'       => $data['trx_date'],
                    'source'         => $data['source'],
                    'recipient'      => $data['recipient'],
                    'notes'          => $data['notes'],
                    'total_lines'    => $data['total_lines'],
                    'total_qty'      => $data['total_qty'],
                    'created_by'     => $data['created_by'],
                    'reversal_of_id' => $data['reversal_of'],
                    'created_at'     => $data['created_at'],
                    'updated_at'     => $data['created_at'],
                ]);

                return ['id' => (int) $pdo->lastInsertId(), 'number' => $number];
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000' || $attempt === 4) {
                    throw $e;
                }
            }
        }

        throw new AppException('Transaksi gagal. Tidak dapat membuat nomor transaksi.');
    }

    /**
     * @param array<int,array<string,mixed>> $items
     * @return array<int,array{product_id:int,qty:int,unit_cost:?float}>
     */
    private function normalizeItems(array $items): array
    {
        $normalized = [];
        $seen = [];

        foreach ($items as $index => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $qtyRaw = $item['qty'] ?? null;

            if ($productId <= 0) {
                throw new AppException('Barang pada baris ' . ($index + 1) . ' tidak valid.');
            }

            if ($qtyRaw === null || $qtyRaw === '' || !preg_match('/^\d+$/', (string) $qtyRaw)) {
                throw new AppException('Jumlah barang pada baris ' . ($index + 1) . ' harus berupa angka bulat.');
            }

            $qty = (int) $qtyRaw;

            if ($qty <= 0) {
                throw new AppException('Jumlah barang harus lebih besar dari nol.');
            }

            if ($qty > self::MAX_QTY) {
                throw new AppException('Jumlah barang melebihi batas ' . number_format(self::MAX_QTY, 0, ',', '.') . '.');
            }

            if (isset($seen[$productId])) {
                throw new AppException('Barang yang sama tidak boleh muncul lebih dari sekali dalam satu transaksi.');
            }
            $seen[$productId] = true;

            $unitCost = $item['unit_cost'] ?? null;
            if ($unitCost === '' || $unitCost === null) {
                $unitCost = null;
            } elseif (!is_numeric($unitCost) || (float) $unitCost < 0) {
                throw new AppException('Harga satuan tidak valid.');
            }

            $normalized[] = [
                'product_id' => $productId,
                'qty'        => $qty,
                'unit_cost'  => $unitCost === null ? null : round((float) $unitCost, 2),
            ];
        }

        return $normalized;
    }

    private function normalizeDate(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return date('Y-m-d H:i:s');
        }

        $normalized = str_replace('T', ' ', trim($value));
        $timestamp = strtotime($normalized);

        if ($timestamp === false) {
            throw new AppException('Tanggal transaksi tidak valid.');
        }

        if ($timestamp > strtotime('+1 day')) {
            throw new AppException('Tanggal transaksi tidak boleh di masa depan.');
        }

        return date('Y-m-d H:i:s', $timestamp);
    }
}
