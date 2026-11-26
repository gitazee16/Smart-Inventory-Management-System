<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Manajemen sesi: cookie aman, idle timeout, flash message.
 */
final class Session
{
    private const FLASH_KEY = '_flash';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            return;
        }

        $config = Config::get('app.session', []);
        $isHttps = self::isHttps();

        session_name((string) ($config['name'] ?? 'smarta_session'));

        session_set_cookie_params([
            'lifetime' => 0, // sesi berakhir saat browser ditutup
            'path'     => '/',
            'domain'   => '',
            'secure'   => (bool) ($config['secure'] ?? false) || $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();

        // Idle timeout.
        $lifetime = max(5, (int) ($config['lifetime'] ?? 60)) * 60;
        $last = (int) ($_SESSION['_last_activity'] ?? 0);

        if ($last > 0 && (time() - $last) > $lifetime) {
            self::destroy();
            session_start();
            self::flash('error', 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan masuk kembali.');
            $_SESSION['_expired'] = true;
        }

        $_SESSION['_last_activity'] = time();

        // Regenerasi ID berkala untuk mencegah session fixation.
        $_SESSION['_created'] ??= time();
        if ((time() - (int) $_SESSION['_created']) > 1800 && !isset($_SESSION['_regenerating'])) {
            $_SESSION['_regenerating'] = true;
            session_regenerate_id(true);
            $_SESSION['_created'] = time();
            unset($_SESSION['_regenerating']);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    /**
     * Ambil nilai lalu hapus dari sesi (sekali pakai).
     */
    public static function pull(string $key, mixed $default = null): mixed
    {
        if (!isset($_SESSION[$key])) {
            return $default;
        }

        $value = $_SESSION[$key];
        unset($_SESSION[$key]);

        return $value;
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => 'Lax',
            ]);
        }

        session_destroy();
    }

    public static function flash(string $key, mixed $value): void
    {
        $_SESSION[self::FLASH_KEY][$key] = $value;
    }

    /**
     * Ambil nilai flash lalu hapus (sekali pakai).
     */
    public static function pullFlash(string $key, mixed $default = null): mixed
    {
        if (!isset($_SESSION[self::FLASH_KEY][$key])) {
            return $default;
        }

        $value = $_SESSION[self::FLASH_KEY][$key];
        unset($_SESSION[self::FLASH_KEY][$key]);

        return $value;
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
