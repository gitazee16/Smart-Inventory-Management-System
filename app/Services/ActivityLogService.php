<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use PDO;

/**
 * Pencatat aktivitas pengguna (append-only).
 * Tidak pernah menyimpan password, token, atau isi cookie.
 *
 * Hanya ada operasi baca & insert: tidak ada method update/delete.
 */
final class ActivityLogService
{
    public const PER_PAGE = 25;

    /**
     * @param array{
     *   action:string,
     *   module:string,
     *   description:string,
     *   entity_type?:string|null,
     *   entity_id?:int|null,
     *   user_id?:int|null,
     *   user_name?:string|null
     * } $data
     */
    public static function log(array $data): void
    {
        $user = Session::get('user');
        $userId = array_key_exists('user_id', $data)
            ? $data['user_id']
            : (is_array($user) ? ($user['id'] ?? null) : null);
        $userName = array_key_exists('user_name', $data) && $data['user_name'] !== null
            ? $data['user_name']
            : (is_array($user) ? ($user['full_name'] ?? null) : null);

        $isCli = PHP_SAPI === 'cli';

        $params = [
            'user_id'     => $userId !== null ? (int) $userId : null,
            'user_name'   => $userName !== null ? (string) $userName : ($isCli ? 'System (CLI)' : 'Guest'),
            'action'      => substr((string) $data['action'], 0, 50),
            'module'      => substr((string) $data['module'], 0, 30),
            'description' => mb_substr((string) $data['description'], 0, 500),
            'entity_type' => isset($data['entity_type']) ? substr((string) $data['entity_type'], 0, 30) : null,
            'entity_id'   => isset($data['entity_id']) ? (int) $data['entity_id'] : null,
            'ip_address'  => $isCli ? '127.0.0.1' : substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45),
            'user_agent'  => $isCli ? 'cli' : substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 255),
            'created_at'  => date('Y-m-d H:i:s'),
        ];

        $sql = 'INSERT INTO activity_logs
                    (user_id, user_name, action, module, description, entity_type, entity_id, ip_address, user_agent, created_at)
                VALUES
                    (:user_id, :user_name, :action, :module, :description, :entity_type, :entity_id, :ip_address, :user_agent, :created_at)';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * Daftar log dengan filter pengguna/aksi/modul/tanggal/pencarian.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,filters:array<string,mixed>}
     */
    public static function paginate(array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $pdo = Database::pdo();

        $clean = [
            'q'         => trim((string) ($filters['q'] ?? '')),
            'user'      => max(0, (int) ($filters['user'] ?? 0)),
            'action'    => trim((string) ($filters['action'] ?? '')),
            'module'    => trim((string) ($filters['module'] ?? '')),
            'date_from' => self::validDate((string) ($filters['date_from'] ?? '')),
            'date_to'   => self::validDate((string) ($filters['date_to'] ?? '')),
        ];

        $where = [];
        $params = [];

        if ($clean['q'] !== '') {
            $term = '%' . $clean['q'] . '%';
            $where[] = '(a.description LIKE :q_desc OR a.user_name LIKE :q_user OR a.action LIKE :q_action OR a.ip_address LIKE :q_ip)';
            $params['q_desc'] = $term;
            $params['q_user'] = $term;
            $params['q_action'] = $term;
            $params['q_ip'] = $term;
        }

        if ($clean['user'] > 0) {
            $where[] = 'a.user_id = :user';
            $params['user'] = $clean['user'];
        }

        if ($clean['action'] !== '') {
            $where[] = 'a.action = :action';
            $params['action'] = $clean['action'];
        }

        if ($clean['module'] !== '') {
            $where[] = 'a.module = :module';
            $params['module'] = $clean['module'];
        }

        if ($clean['date_from'] !== '') {
            $where[] = 'a.created_at >= :date_from';
            $params['date_from'] = $clean['date_from'] . ' 00:00:00';
        }

        if ($clean['date_to'] !== '') {
            $where[] = 'a.created_at <= :date_to';
            $params['date_to'] = $clean['date_to'] . ' 23:59:59';
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM activity_logs a' . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT a.id, a.user_id, a.user_name, a.action, a.module, a.description,
                       a.entity_type, a.entity_id, a.ip_address, a.user_agent, a.created_at
                FROM activity_logs a' . $whereSql . '
                ORDER BY a.created_at DESC, a.id DESC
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
            'filters'  => $clean,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, user_id, user_name, action, module, description, entity_type, entity_id,
                    ip_address, user_agent, created_at
             FROM activity_logs
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Pilihan filter: pengguna, aksi, dan modul yang benar-benar ada di log.
     *
     * @return array{users:array<int,array<string,mixed>>,actions:array<int,string>,modules:array<int,string>}
     */
    public static function filterOptions(): array
    {
        $pdo = Database::pdo();

        $users = $pdo->query(
            'SELECT DISTINCT u.id, u.full_name
             FROM activity_logs a
             INNER JOIN users u ON u.id = a.user_id
             ORDER BY u.full_name ASC'
        )->fetchAll();

        $actions = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')
            ->fetchAll(PDO::FETCH_COLUMN);

        $modules = $pdo->query('SELECT DISTINCT module FROM activity_logs ORDER BY module ASC')
            ->fetchAll(PDO::FETCH_COLUMN);

        return [
            'users'   => $users,
            'actions' => array_map('strval', $actions),
            'modules' => array_map('strval', $modules),
        ];
    }

    private static function validDate(string $value): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return '';
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : '';
    }
}
