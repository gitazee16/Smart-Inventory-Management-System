<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Core\Database;
use PDO;
use PDOException;

/**
 * Data master kategori.
 *
 * - Nama kategori unik (divalidasi di controller + UNIQUE di database).
 * - Kategori yang masih dipakai produk tidak boleh dihapus (FK RESTRICT);
 *   pesan kesalahan dibuat jelas untuk pengguna.
 */
final class CategoryService
{
    public const PER_PAGE = 12;

    /**
     * Daftar kategori + jumlah produk, dengan pencarian & pagination server-side.
     *
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int}
     */
    public static function paginate(string $search = '', int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $pdo = Database::pdo();
        $where = '';
        $params = [];

        if ($search !== '') {
            // Placeholder harus unik: PDO native prepare menolak nama yang dipakai dua kali.
            $where = ' WHERE (c.name LIKE :q_name OR c.description LIKE :q_desc)';
            $term = '%' . $search . '%';
            $params['q_name'] = $term;
            $params['q_desc'] = $term;
        }

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM categories c' . $where);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT c.id, c.name, c.description, c.is_active, c.created_at, c.updated_at,
                       (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
                FROM categories c' . $where . '
                ORDER BY c.name ASC
                LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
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
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT id, name, is_active FROM categories';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY name ASC';

        return Database::pdo()->query($sql)->fetchAll();
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
             FROM categories c
             WHERE c.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array{name:string,description?:string|null,is_active?:bool|int} $data
     */
    public static function create(array $data, ?int $userId = null): int
    {
        $pdo = Database::pdo();
        $now = date('Y-m-d H:i:s');
        $name = trim((string) $data['name']);
        $description = trim((string) ($data['description'] ?? ''));
        $isActive = (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0;

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO categories (name, description, is_active, created_at, updated_at)
                 VALUES (:name, :description, :is_active, :created_at, :updated_at)'
            );
            $stmt->execute([
                'name'        => $name,
                'description' => $description !== '' ? $description : null,
                'is_active'   => $isActive,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Nama kategori sudah digunakan.', ['name' => 'Nama kategori sudah digunakan.']);
            }
            throw $e;
        }

        $id = (int) $pdo->lastInsertId();

        ActivityLogService::log([
            'action'      => 'category.create',
            'module'      => 'master',
            'description' => 'Menambah kategori "' . $name . '".',
            'entity_type' => 'category',
            'entity_id'   => $id,
            'user_id'     => $userId,
        ]);

        return $id;
    }

    /**
     * @param array{name:string,description?:string|null,is_active?:bool|int} $data
     * @return array<string,mixed>
     */
    public static function update(int $id, array $data, ?int $userId = null): array
    {
        $existing = self::find($id);
        if ($existing === null) {
            throw new AppException('Kategori tidak ditemukan.');
        }

        $pdo = Database::pdo();
        $name = trim((string) $data['name']);
        $description = trim((string) ($data['description'] ?? ''));
        $isActive = (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0;

        try {
            $stmt = $pdo->prepare(
                'UPDATE categories
                 SET name = :name, description = :description, is_active = :is_active, updated_at = :updated_at
                 WHERE id = :id'
            );
            $stmt->execute([
                'name'        => $name,
                'description' => $description !== '' ? $description : null,
                'is_active'   => $isActive,
                'updated_at'  => date('Y-m-d H:i:s'),
                'id'          => $id,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Nama kategori sudah digunakan.', ['name' => 'Nama kategori sudah digunakan.']);
            }
            throw $e;
        }

        ActivityLogService::log([
            'action'      => 'category.update',
            'module'      => 'master',
            'description' => 'Mengubah kategori "' . (string) $existing['name'] . '" menjadi "' . $name . '".',
            'entity_type' => 'category',
            'entity_id'   => $id,
            'user_id'     => $userId,
        ]);

        return self::find($id) ?? [];
    }

    /**
     * Hapus kategori. Ditolak bila masih dipakai produk (jejak FK RESTRICT).
     */
    public static function delete(int $id, ?int $userId = null): void
    {
        $category = self::find($id);
        if ($category === null) {
            throw new AppException('Kategori tidak ditemukan.');
        }

        $used = (int) $category['product_count'];
        if ($used > 0) {
            throw new AppException(sprintf(
                'Kategori "%s" tidak dapat dihapus karena masih dipakai %d barang. Pindahkan barang ke kategori lain atau nonaktifkan kategori ini.',
                (string) $category['name'],
                $used
            ));
        }

        try {
            Database::pdo()->prepare('DELETE FROM categories WHERE id = :id')->execute(['id' => $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Kategori tidak dapat dihapus karena masih dipakai data lain.');
            }
            throw $e;
        }

        ActivityLogService::log([
            'action'      => 'category.delete',
            'module'      => 'master',
            'description' => 'Menghapus kategori "' . (string) $category['name'] . '".',
            'entity_type' => 'category',
            'entity_id'   => $id,
            'user_id'     => $userId,
        ]);
    }

    /**
     * Aktif/nonaktifkan kategori tanpa mengubah data lain.
     */
    public static function toggleActive(int $id, ?int $userId = null): bool
    {
        $category = self::find($id);
        if ($category === null) {
            throw new AppException('Kategori tidak ditemukan.');
        }

        $newState = (int) $category['is_active'] === 1 ? 0 : 1;

        Database::pdo()
            ->prepare('UPDATE categories SET is_active = :is_active, updated_at = :updated_at WHERE id = :id')
            ->execute([
                'is_active'  => $newState,
                'updated_at' => date('Y-m-d H:i:s'),
                'id'         => $id,
            ]);

        ActivityLogService::log([
            'action'      => 'category.status',
            'module'      => 'master',
            'description' => ($newState === 1 ? 'Mengaktifkan' : 'Menonaktifkan') . ' kategori "' . (string) $category['name'] . '".',
            'entity_type' => 'category',
            'entity_id'   => $id,
            'user_id'     => $userId,
        ]);

        return $newState === 1;
    }
}
