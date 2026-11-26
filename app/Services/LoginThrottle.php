<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/**
 * Pembatas percobaan login (brute force protection) berbasis tabel
 * login_attempts.
 *
 * Aturan:
 * - 5 kegagalan (LOGIN_MAX_ATTEMPTS) per username/email + IP dalam 15 menit
 *   (LOGIN_LOCKOUT_MINUTES) → diblokir.
 * - Perlindungan tambahan per IP: 4x batas (20 kegagalan) dalam jendela yang
 *   sama, untuk mencegah percobaan menyebar ke banyak username.
 * - Login sukses menghapus riwayat kegagalan untuk pasangan tersebut.
 */
final class LoginThrottle
{
    private const IP_MULTIPLIER = 4;

    private string $ip;

    private string $identifier;

    public function __construct(string $ip, string $identifier)
    {
        $this->ip = substr($ip, 0, 45);
        $this->identifier = substr(trim($identifier), 0, 150);
    }

    public function maxAttempts(): int
    {
        return max(1, (int) Config::get('security.login_max_attempts', 5));
    }

    public function windowMinutes(): int
    {
        return max(1, (int) Config::get('security.login_lockout_min', 15));
    }

    public function failedCount(): int
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE successful = 0 AND username = :username AND ip_address = :ip AND attempted_at >= :since'
        );
        $stmt->execute([
            'username' => $this->identifier,
            'ip'       => $this->ip,
            'since'    => $this->since(),
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function ipFailedCount(): int
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE successful = 0 AND ip_address = :ip AND attempted_at >= :since'
        );
        $stmt->execute([
            'ip'    => $this->ip,
            'since' => $this->since(),
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function isBlocked(): bool
    {
        return $this->failedCount() >= $this->maxAttempts()
            || $this->ipFailedCount() >= $this->maxAttempts() * self::IP_MULTIPLIER;
    }

    public function remainingAttempts(): int
    {
        return max(0, $this->maxAttempts() - $this->failedCount());
    }

    /**
     * Sisa detik sampai jendela pemblokiran berakhir (minimal 60 detik).
     */
    public function retryAfterSeconds(): int
    {
        $stmt = Database::pdo()->prepare(
            'SELECT MAX(attempted_at) FROM login_attempts
             WHERE successful = 0 AND ip_address = :ip AND attempted_at >= :since'
        );
        $stmt->execute([
            'ip'    => $this->ip,
            'since' => $this->since(),
        ]);
        $latest = $stmt->fetchColumn();

        if (!is_string($latest) || $latest === '') {
            return 60;
        }

        $elapsed = time() - (int) strtotime($latest);

        return max(60, $this->windowMinutes() * 60 - $elapsed);
    }

    public function recordFailure(): void
    {
        $this->insert(0);
    }

    /**
     * Catat login sukses dan bersihkan penghitung kegagalan untuk
     * username + IP ini.
     */
    public function recordSuccess(): void
    {
        $this->insert(1);

        $stmt = Database::pdo()->prepare(
            'DELETE FROM login_attempts
             WHERE successful = 0 AND username = :username AND ip_address = :ip'
        );
        $stmt->execute([
            'username' => $this->identifier,
            'ip'       => $this->ip,
        ]);
    }

    private function insert(int $successful): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO login_attempts (username, ip_address, user_agent, successful, attempted_at)
             VALUES (:username, :ip, :user_agent, :successful, :attempted_at)'
        );
        $stmt->execute([
            'username'     => $this->identifier === '' ? '-' : $this->identifier,
            'ip'           => $this->ip,
            'user_agent'   => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'cli'), 0, 255),
            'successful'   => $successful,
            'attempted_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function since(): string
    {
        return date('Y-m-d H:i:s', time() - $this->windowMinutes() * 60);
    }
}
