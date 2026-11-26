<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\ActivityLogService;
use App\Services\LoginThrottle;

/**
 * Autentikasi pengguna berbasis sesi.
 *
 * - Password diverifikasi dengan password_verify (bcrypt/argon sesuai hash).
 * - ID sesi diregenerasi saat login & logout (mencegah session fixation).
 * - Percobaan login dibatasi LoginThrottle (5 gagal / 15 menit).
 * - Otorisasi TIDAK hanya di view: role diperiksa middleware & controller.
 */
final class Auth
{
    private const SESSION_KEY = 'user';

    private const SESSION_LOGIN_AT = '_login_at';

    /**
     * Data pengguna dari sesi (bukan sumber kebenaran; Auth::refresh()
     * memuat ulang dari database pada setiap request terautentikasi).
     *
     * @return array<string,mixed>|null
     */
    public static function user(): ?array
    {
        $user = Session::get(self::SESSION_KEY);

        return is_array($user) ? $user : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user === null ? null : (int) $user['id'];
    }

    public static function role(): ?string
    {
        $user = self::user();

        return $user === null ? null : (string) $user['role'];
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }

    public static function isStaff(): bool
    {
        return self::role() === 'staff';
    }

    public static function hasRole(string $role): bool
    {
        return self::role() === $role;
    }

    /**
     * Waktu login sesi ini (detik + mikrodetik) untuk dibandingkan dengan
     * sessions_invalidated_at yang berpresisi DATETIME(6).
     */
    public static function loginAt(): float
    {
        return (float) (Session::get(self::SESSION_LOGIN_AT) ?? 0);
    }

    /**
     * Percobaan login lengkap: throttle → verifikasi → cek status akun.
     * Efek samping: mencatat login_attempts dan activity_logs.
     *
     * @return array{status:string,user:array<string,mixed>|null,attempts_left:int,retry_after:int}
     *         status: ok | invalid | inactive | blocked
     */
    public static function attempt(string $identifier, string $password, ?string $ip = null): array
    {
        $identifier = trim($identifier);
        $ip = $ip ?? (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $throttle = new LoginThrottle($ip, $identifier);

        if ($throttle->isBlocked()) {
            ActivityLogService::log([
                'user_id'     => null,
                'user_name'   => 'Guest',
                'action'      => 'login_blocked',
                'module'      => 'auth',
                'description' => 'Percobaan masuk diblokir karena terlalu banyak kegagalan untuk "' . self::maskIdentifier($identifier) . '".',
            ]);

            return [
                'status'        => 'blocked',
                'user'          => null,
                'attempts_left' => 0,
                'retry_after'   => $throttle->retryAfterSeconds(),
            ];
        }

        $user = self::findByIdentifier($identifier);

        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            $throttle->recordFailure();

            ActivityLogService::log([
                'user_id'     => null,
                'user_name'   => 'Guest',
                'action'      => 'login_failed',
                'module'      => 'auth',
                'description' => 'Login gagal (kredensial salah) untuk "' . self::maskIdentifier($identifier) . '".',
            ]);

            return [
                'status'        => 'invalid',
                'user'          => null,
                'attempts_left' => $throttle->remainingAttempts(),
                'retry_after'   => 0,
            ];
        }

        if ((int) $user['is_active'] !== 1) {
            $throttle->recordFailure();

            ActivityLogService::log([
                'user_id'     => (int) $user['id'],
                'user_name'   => (string) $user['full_name'],
                'action'      => 'login_failed',
                'module'      => 'auth',
                'description' => 'Login ditolak: akun "' . (string) $user['username'] . '" tidak aktif.',
                'entity_type' => 'user',
                'entity_id'   => (int) $user['id'],
            ]);

            return [
                'status'        => 'inactive',
                'user'          => null,
                'attempts_left' => $throttle->remainingAttempts(),
                'retry_after'   => 0,
            ];
        }

        self::login($user);

        $throttle->recordSuccess();

        Database::pdo()
            ->prepare('UPDATE users SET last_login_at = :now WHERE id = :id')
            ->execute(['now' => date('Y-m-d H:i:s'), 'id' => (int) $user['id']]);

        ActivityLogService::log([
            'user_id'     => (int) $user['id'],
            'user_name'   => (string) $user['full_name'],
            'action'      => 'login',
            'module'      => 'auth',
            'description' => (string) $user['full_name'] . ' (' . (string) $user['role'] . ') berhasil masuk.',
            'entity_type' => 'user',
            'entity_id'   => (int) $user['id'],
        ]);

        return [
            'status'        => 'ok',
            'user'          => self::user(),
            'attempts_left' => $throttle->remainingAttempts(),
            'retry_after'   => 0,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findByIdentifier(string $identifier): ?array
    {
        // Placeholder tidak boleh diulang saat PDO::ATTR_EMULATE_PREPARES = false.
        $stmt = Database::pdo()->prepare(
            'SELECT id, full_name, username, email, password_hash, role, is_active,
                    last_login_at, must_change_password, password_changed_at, sessions_invalidated_at
             FROM users
             WHERE username = :username OR email = :email
             ORDER BY id ASC
             LIMIT 1'
        );
        $stmt->execute(['username' => $identifier, 'email' => $identifier]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Mulai sesi terautentikasi: regenerasi ID sesi, rotasi token CSRF,
     * simpan data pengguna.
     *
     * @param array<string,mixed> $user
     */
    public static function login(array $user): void
    {
        Session::regenerate();
        Csrf::rotate();

        $_SESSION[self::SESSION_KEY] = [
            'id'                   => (int) $user['id'],
            'full_name'            => (string) $user['full_name'],
            'username'             => (string) $user['username'],
            'email'                => (string) $user['email'],
            'role'                 => (string) $user['role'],
            'must_change_password' => (int) ($user['must_change_password'] ?? 0) === 1,
        ];
        $_SESSION[self::SESSION_LOGIN_AT] = microtime(true);
    }

    /**
     * Muat ulang data pengguna dari database. Mengembalikan null bila
     * pengguna sudah tidak ada (sesi tidak valid).
     *
     * @return array<string,mixed>|null
     */
    public static function refresh(): ?array
    {
        $id = self::id();

        if ($id === null) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, full_name, username, email, role, is_active, last_login_at,
                    must_change_password, password_changed_at, sessions_invalidated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $_SESSION[self::SESSION_KEY] = [
            'id'                   => (int) $row['id'],
            'full_name'            => (string) $row['full_name'],
            'username'             => (string) $row['username'],
            'email'                => (string) $row['email'],
            'role'                 => (string) $row['role'],
            'must_change_password' => (int) $row['must_change_password'] === 1,
        ];

        return $row;
    }

    /**
     * Perbarui sesi saat ini setelah perubahan keamanan akun (mis. ganti
     * password sendiri). Waktu login digeser ke sekarang agar
     * sessions_invalidated_at tidak membatalkan sesi yang sedang dipakai,
     * sementara sesi lain tetap dianggap tidak valid.
     */
    public static function renewSession(): void
    {
        $_SESSION[self::SESSION_LOGIN_AT] = microtime(true);
        self::refresh();
    }

    /**
     * Akhiri sesi terautentikasi: hapus data pengguna, buang sesi lama
     * server-side dengan regenerasi ID, dan rotasi token CSRF.
     * Sesi baru yang kosong dipakai untuk flash message setelah logout.
     */
    public static function logout(): void
    {
        Session::forget(self::SESSION_KEY);
        Session::forget(self::SESSION_LOGIN_AT);
        Session::forget('_intended');

        Session::regenerate();
        Csrf::rotate();
    }

    private static function maskIdentifier(string $identifier): string
    {
        return substr($identifier, 0, 150);
    }
}
