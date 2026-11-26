<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Core\Database;
use PDO;
use PDOException;

/**
 * Manajemen pengguna (khusus administrator).
 *
 * Aturan keamanan yang ditegakkan di sini (bukan hanya di tampilan):
 * - administrator tidak dapat menonaktifkan atau menurunkan role akun sendiri;
 * - sistem selalu menyisakan minimal satu administrator aktif;
 * - reset password menghasilkan password sementara yang hanya dikembalikan
 *   sekali ke pemanggil (tidak pernah disimpan plaintext / ditulis ke log),
 *   menandai must_change_password, dan membatalkan sesi lain pengguna tsb.
 */
final class UserService
{
    public const PER_PAGE = 10;

    public const ROLES = ['admin', 'staff'];

    public const STATUSES = ['active', 'inactive'];

    /**
     * Daftar pengguna + filter role/status/pencarian, dengan pagination.
     *
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,summary:array<string,int>}
     */
    public static function paginate(
        string $search = '',
        string $role = '',
        string $status = '',
        int $page = 1,
        int $perPage = self::PER_PAGE
    ): array {
        $pdo = Database::pdo();
        $where = [];
        $params = [];

        if ($search !== '') {
            $term = '%' . $search . '%';
            $where[] = '(full_name LIKE :q_name OR username LIKE :q_user OR email LIKE :q_email)';
            $params['q_name'] = $term;
            $params['q_user'] = $term;
            $params['q_email'] = $term;
        }

        if (in_array($role, self::ROLES, true)) {
            $where[] = 'role = :role';
            $params['role'] = $role;
        } else {
            $role = '';
        }

        if ($status === 'active') {
            $where[] = 'is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'is_active = 0';
        } else {
            $status = '';
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM users' . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT id, full_name, username, email, role, is_active, last_login_at,
                       must_change_password, password_changed_at, created_at, updated_at
                FROM users' . $whereSql . '
                ORDER BY is_active DESC, role ASC, full_name ASC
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
            'summary'  => self::summary(),
        ];
    }

    /**
     * @return array<string,int>
     */
    public static function summary(): array
    {
        $row = Database::pdo()->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN role = 'admin' AND is_active = 1 THEN 1 ELSE 0 END) AS admin_active,
                SUM(CASE WHEN role = 'staff' AND is_active = 1 THEN 1 ELSE 0 END) AS staff_active,
                SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive,
                SUM(CASE WHEN must_change_password = 1 THEN 1 ELSE 0 END) AS must_change
             FROM users"
        )->fetch();

        return [
            'total'         => (int) ($row['total'] ?? 0),
            'admin_active'  => (int) ($row['admin_active'] ?? 0),
            'staff_active'  => (int) ($row['staff_active'] ?? 0),
            'inactive'      => (int) ($row['inactive'] ?? 0),
            'must_change'   => (int) ($row['must_change'] ?? 0),
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, full_name, username, email, role, is_active, last_login_at,
                    must_change_password, password_changed_at, sessions_invalidated_at, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array{full_name:string,username:string,email:string,role:string,password:string,is_active?:int} $data
     */
    public static function create(array $data, ?int $actorId = null): int
    {
        $pdo = Database::pdo();
        $now = date('Y-m-d H:i:s');

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users
                    (full_name, username, email, password_hash, role, is_active,
                     password_changed_at, must_change_password, created_at, updated_at)
                 VALUES
                    (:full_name, :username, :email, :password_hash, :role, :is_active,
                     :password_changed_at, 0, :created_at, :updated_at)'
            );
            $stmt->execute([
                'full_name'           => trim((string) $data['full_name']),
                'username'            => strtolower(trim((string) $data['username'])),
                'email'               => strtolower(trim((string) $data['email'])),
                'password_hash'       => password_hash((string) $data['password'], PASSWORD_DEFAULT),
                'role'                => (string) $data['role'],
                'is_active'           => (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0,
                'password_changed_at' => $now,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Username atau email sudah digunakan.', [
                    'username' => 'Username atau email sudah digunakan.',
                ]);
            }
            throw $e;
        }

        $id = (int) $pdo->lastInsertId();

        ActivityLogService::log([
            'action'      => 'user.create',
            'module'      => 'user',
            'description' => 'Menambah pengguna "' . (string) $data['username'] . '" dengan role ' . (string) $data['role'] . '.',
            'entity_type' => 'user',
            'entity_id'   => $id,
            'user_id'     => $actorId,
        ]);

        return $id;
    }

    /**
     * @param array{full_name:string,email:string,role:string,is_active?:int} $data
     * @return array<string,mixed>
     */
    public static function update(int $id, array $data, ?int $actorId = null): array
    {
        $pdo = Database::pdo();

        $result = Database::transaction(static function () use ($pdo, $id, $data, $actorId): array {
            // Kunci baris admin aktif lebih dulu dengan urutan id yang sama pada
            // semua transaksi, agar dua perubahan status bersamaan tidak deadlock.
            $activeAdminIds = self::lockActiveAdminIds($pdo);
            $target = self::lockUser($pdo, $id);
            if ($target === null) {
                throw new AppException('Pengguna tidak ditemukan.');
            }

            $isSelf = $actorId !== null && $id === $actorId;
            $newRole = (string) $data['role'];
            $newActive = (int) ($data['is_active'] ?? 0) === 1 ? 1 : 0;

            if ($isSelf && $newRole !== 'admin') {
                throw new AppException('Anda tidak dapat menurunkan role akun sendiri.');
            }

            if ($isSelf && $newActive !== 1) {
                throw new AppException('Anda tidak dapat menonaktifkan akun sendiri.');
            }

            $wasActiveAdmin = (string) $target['role'] === 'admin' && (int) $target['is_active'] === 1;
            $staysActiveAdmin = $newRole === 'admin' && $newActive === 1;

            $remainingAdmins = array_values(array_filter(
                $activeAdminIds,
                static fn (int $adminId): bool => $adminId !== $id
            ));

            if ($wasActiveAdmin && !$staysActiveAdmin && $remainingAdmins === []) {
                throw new AppException('Perubahan ditolak: sistem harus memiliki minimal satu administrator aktif.');
            }

            $stmt = $pdo->prepare(
                'UPDATE users
                 SET full_name = :full_name, email = :email, role = :role, is_active = :is_active, updated_at = :updated_at
                 WHERE id = :id'
            );

            try {
                $stmt->execute([
                    'full_name'  => trim((string) $data['full_name']),
                    'email'      => strtolower(trim((string) $data['email'])),
                    'role'       => $newRole,
                    'is_active'  => $newActive,
                    'updated_at' => date('Y-m-d H:i:s'),
                    'id'         => $id,
                ]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    throw new AppException('Email sudah digunakan pengguna lain.', [
                        'email' => 'Email sudah digunakan pengguna lain.',
                    ]);
                }
                throw $e;
            }

            // Sesi pengguna yang dinonaktifkan / diturunkan role-nya langsung diakhiri.
            if ($newActive !== 1 || $newRole !== (string) $target['role']) {
                self::invalidateSessions($pdo, $id);
            }

            ActivityLogService::log([
                'action'      => 'user.update',
                'module'      => 'user',
                'description' => 'Mengubah pengguna "' . (string) $target['username'] . '"'
                    . ((string) $target['role'] !== $newRole
                        ? ' (role ' . (string) $target['role'] . ' → ' . $newRole . ')'
                        : '')
                    . ((int) $target['is_active'] !== $newActive
                        ? ' (status ' . ((int) $target['is_active'] === 1 ? 'aktif' : 'nonaktif')
                            . ' → ' . ($newActive === 1 ? 'aktif' : 'nonaktif') . ')'
                        : '') . '.',
                'entity_type' => 'user',
                'entity_id'   => $id,
                'user_id'     => $actorId,
            ]);

            return self::find($id) ?? [];
        });

        return $result;
    }

    /**
     * Aktif/nonaktifkan pengguna. Admin terakhir & akun sendiri dilindungi.
     */
    public static function toggleActive(int $id, ?int $actorId = null): bool
    {
        $pdo = Database::pdo();

        return Database::transaction(static function () use ($pdo, $id, $actorId): bool {
            $activeAdminIds = self::lockActiveAdminIds($pdo);
            $target = self::lockUser($pdo, $id);
            if ($target === null) {
                throw new AppException('Pengguna tidak ditemukan.');
            }

            if ($actorId !== null && $id === $actorId) {
                throw new AppException('Anda tidak dapat menonaktifkan akun sendiri.');
            }

            $newState = (int) $target['is_active'] === 1 ? 0 : 1;

            $remainingAdmins = array_values(array_filter(
                $activeAdminIds,
                static fn (int $adminId): bool => $adminId !== $id
            ));

            if ($newState === 0
                && (string) $target['role'] === 'admin'
                && (int) $target['is_active'] === 1
                && $remainingAdmins === []) {
                throw new AppException('Pengguna tidak dapat dinonaktifkan: sistem harus memiliki minimal satu administrator aktif.');
            }

            $pdo->prepare('UPDATE users SET is_active = :is_active, updated_at = :updated_at WHERE id = :id')
                ->execute([
                    'is_active'  => $newState,
                    'updated_at' => date('Y-m-d H:i:s'),
                    'id'         => $id,
                ]);

            if ($newState === 0) {
                self::invalidateSessions($pdo, $id);
            }

            ActivityLogService::log([
                'action'      => 'user.status',
                'module'      => 'user',
                'description' => ($newState === 1 ? 'Mengaktifkan' : 'Menonaktifkan')
                    . ' pengguna "' . (string) $target['username'] . '".',
                'entity_type' => 'user',
                'entity_id'   => $id,
                'user_id'     => $actorId,
            ]);

            return $newState === 1;
        });
    }

    /**
     * Reset password oleh administrator.
     *
     * @return string password sementara (plain) — hanya dikembalikan sekali
     */
    public static function resetPassword(int $id, ?int $actorId = null): string
    {
        if ($actorId !== null && $id === $actorId) {
            throw new AppException('Gunakan halaman Profil Saya untuk mengganti password akun sendiri.');
        }

        $pdo = Database::pdo();
        $target = self::find($id);
        if ($target === null) {
            throw new AppException('Pengguna tidak ditemukan.');
        }

        $temporary = self::temporaryPassword();
        $now = date('Y-m-d H:i:s');
        $nowPrecise = self::nowPrecise();

        $stmt = $pdo->prepare(
            'UPDATE users
             SET password_hash = :password_hash,
                 must_change_password = 1,
                 password_changed_at = :password_changed_at,
                 sessions_invalidated_at = :sessions_invalidated_at,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            'password_hash'          => password_hash($temporary, PASSWORD_DEFAULT),
            'password_changed_at'    => $now,
            'sessions_invalidated_at' => $nowPrecise,
            'updated_at'             => $now,
            'id'                     => $id,
        ]);

        // Password sementara tidak pernah ditulis ke log.
        ActivityLogService::log([
            'action'      => 'user.reset_password',
            'module'      => 'user',
            'description' => 'Mereset password pengguna "' . (string) $target['username']
                . '". Pengguna wajib mengganti password saat masuk berikutnya.',
            'entity_type' => 'user',
            'entity_id'   => $id,
            'user_id'     => $actorId,
        ]);

        return $temporary;
    }

    /**
     * Ganti password sendiri: verifikasi password lama, tolak password sama,
     * lalu batalkan sesi lain pengguna.
     */
    public static function changePassword(int $id, string $currentPassword, string $newPassword): void
    {
        $stmt = Database::pdo()->prepare('SELECT id, username, password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();

        if ($user === false) {
            throw new AppException('Pengguna tidak ditemukan.');
        }

        if (!password_verify($currentPassword, (string) $user['password_hash'])) {
            throw new AppException('Password saat ini tidak sesuai.', [
                'current_password' => 'Password saat ini tidak sesuai.',
            ]);
        }

        if (password_verify($newPassword, (string) $user['password_hash'])) {
            throw new AppException('Password baru harus berbeda dari password saat ini.', [
                'password' => 'Password baru harus berbeda dari password saat ini.',
            ]);
        }

        $now = date('Y-m-d H:i:s');
        $nowPrecise = self::nowPrecise();

        $update = Database::pdo()->prepare(
            'UPDATE users
             SET password_hash = :password_hash,
                 must_change_password = 0,
                 password_changed_at = :password_changed_at,
                 sessions_invalidated_at = :sessions_invalidated_at,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $update->execute([
            'password_hash'          => password_hash($newPassword, PASSWORD_DEFAULT),
            'password_changed_at'    => $now,
            'sessions_invalidated_at' => $nowPrecise,
            'updated_at'             => $now,
            'id'                     => $id,
        ]);

        ActivityLogService::log([
            'action'      => 'user.password_changed',
            'module'      => 'user',
            'description' => 'Mengganti password akun sendiri. Sesi lain diakhiri.',
            'entity_type' => 'user',
            'entity_id'   => $id,
            'user_id'     => $id,
        ]);
    }

    /**
     * Ubah data profil sendiri (nama & email).
     *
     * @return array<string,mixed>
     */
    public static function updateProfile(int $id, string $fullName, string $email, ?int $actorId = null): array
    {
        $existing = self::find($id);
        if ($existing === null) {
            throw new AppException('Pengguna tidak ditemukan.');
        }

        try {
            Database::pdo()->prepare(
                'UPDATE users SET full_name = :full_name, email = :email, updated_at = :updated_at WHERE id = :id'
            )->execute([
                'full_name'  => trim($fullName),
                'email'      => strtolower(trim($email)),
                'updated_at' => date('Y-m-d H:i:s'),
                'id'         => $id,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Email sudah digunakan pengguna lain.', [
                    'email' => 'Email sudah digunakan pengguna lain.',
                ]);
            }
            throw $e;
        }

        ActivityLogService::log([
            'action'      => 'user.profile',
            'module'      => 'user',
            'description' => 'Memperbarui profil sendiri (nama/email).',
            'entity_type' => 'user',
            'entity_id'   => $id,
            'user_id'     => $actorId ?? $id,
        ]);

        return self::find($id) ?? [];
    }

    /**
     * Password sementara 12 karakter: dijamin memuat huruf besar, huruf kecil, dan angka.
     */
    public static function temporaryPassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $max = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $password = '';
            for ($i = 0; $i < 12; $i++) {
                $password .= $alphabet[random_int(0, $max)];
            }

            if (preg_match('/[A-Z]/', $password) === 1
                && preg_match('/[a-z]/', $password) === 1
                && preg_match('/\d/', $password) === 1) {
                return $password;
            }
        }

        throw new \RuntimeException('Gagal membuat password sementara yang aman.');
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function lockUser(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT id, username, role, is_active FROM users WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Kunci seluruh baris admin aktif dalam urutan id (cegah deadlock) dan
     * kembalikan id-nya.
     *
     * @return array<int,int>
     */
    private static function lockActiveAdminIds(PDO $pdo): array
    {
        $stmt = $pdo->query(
            "SELECT id FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id ASC FOR UPDATE"
        );

        return array_map(
            static fn (array $row): int => (int) $row['id'],
            $stmt->fetchAll()
        );
    }

    private static function invalidateSessions(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE users SET sessions_invalidated_at = :now WHERE id = :id')
            ->execute(['now' => self::nowPrecise(), 'id' => $id]);
    }

    /**
     * Waktu sekarang dengan mikrodetik agar sesi pada detik yang sama
     * tetap bisa dibedakan.
     */
    private static function nowPrecise(): string
    {
        return (new \DateTimeImmutable())->format('Y-m-d H:i:s.u');
    }
}
