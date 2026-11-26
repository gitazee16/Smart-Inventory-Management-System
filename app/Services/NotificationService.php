<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * Notifikasi per pengguna.
 *
 * Notifikasi disimpan sekali per kejadian (dedupe harian oleh StockService);
 * status "sudah dibaca" disimpan per pengguna di notification_reads sehingga
 * badge admin dan staff bisa berbeda.
 */
final class NotificationService
{
    public const TYPE_LOW_STOCK = 'low_stock';

    public const PER_PAGE = 20;

    /**
     * Data untuk lonceng topbar.
     *
     * @return array{unread:int,items:array<int,array<string,mixed>>}
     */
    public static function bell(int $userId, int $limit = 5): array
    {
        $items = self::queryForUser($userId, $limit);

        $unreadStmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM notifications n
             LEFT JOIN notification_reads r ON r.notification_id = n.id AND r.user_id = :user_id
             WHERE n.resolved_at IS NULL AND r.notification_id IS NULL'
        );
        $unreadStmt->execute(['user_id' => $userId]);

        return ['unread' => (int) $unreadStmt->fetchColumn(), 'items' => $items];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private static function queryForUser(int $userId, int $limit): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT n.id, n.type, n.product_id, n.title, n.message, n.created_at, n.resolved_at,
                    (r.read_at IS NOT NULL) AS is_read
             FROM notifications n
             LEFT JOIN notification_reads r ON r.notification_id = n.id AND r.user_id = :user_id
             ORDER BY n.created_at DESC, n.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Daftar notifikasi dengan pagination.
     *
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,unread:int}
     */
    public static function paginate(int $userId, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $pdo = Database::pdo();

        $total = (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare(
            'SELECT n.id, n.type, n.product_id, n.title, n.message, n.created_at, n.resolved_at,
                    (r.read_at IS NOT NULL) AS is_read
             FROM notifications n
             LEFT JOIN notification_reads r ON r.notification_id = n.id AND r.user_id = :user_id
             ORDER BY n.created_at DESC, n.id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items'    => $stmt->fetchAll(),
            'total'    => $total,
            'page'     => $page,
            'pages'    => $pages,
            'per_page' => $perPage,
            'unread'   => self::bell($userId, 1)['unread'],
        ];
    }

    /**
     * Tandai satu notifikasi sudah dibaca oleh pengguna.
     */
    public static function markRead(int $notificationId, int $userId): bool
    {
        $exists = Database::pdo()->prepare('SELECT COUNT(*) FROM notifications WHERE id = :id');
        $exists->execute(['id' => $notificationId]);

        if ((int) $exists->fetchColumn() === 0) {
            return false;
        }

        Database::pdo()->prepare(
            'INSERT INTO notification_reads (notification_id, user_id, read_at)
             VALUES (:notification_id, :user_id, :read_at)
             ON DUPLICATE KEY UPDATE read_at = VALUES(read_at)'
        )->execute([
            'notification_id' => $notificationId,
            'user_id'         => $userId,
            'read_at'         => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    /**
     * Tandai semua notifikasi aktif sudah dibaca pengguna.
     */
    public static function markAllRead(int $userId): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO notification_reads (notification_id, user_id, read_at)
             SELECT n.id, :user_id, :read_at FROM notifications n
             WHERE n.resolved_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM notification_reads r
                               WHERE r.notification_id = n.id AND r.user_id = :user_id_dup)'
        );
        $stmt->execute([
            'user_id'     => $userId,
            'read_at'     => date('Y-m-d H:i:s'),
            'user_id_dup' => $userId,
        ]);
        $count = $stmt->rowCount();

        if ($count === 0) {
            return 0;
        }

        return $count;
    }
}
