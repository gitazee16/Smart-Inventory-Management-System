<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Session;

/**
 * Helper global (fungsi kecil yang dipakai di controller & view).
 */

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('e')) {
    /**
     * Escape output untuk mencegah XSS. WAJIB dipakai di semua view.
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('base_url')) {
    /**
     * URL dasar aplikasi. Bila APP_URL kosong, dideteksi dari request
     * sehingga aplikasi bisa jalan di subfolder (mis. /SMARTA/public)
     * maupun di virtual host.
     */
    function base_url(): string
    {
        static $cached = null;

        if ($cached !== null) {
            return $cached;
        }

        $configured = (string) config('app.url', '');
        if ($configured !== '') {
            return $cached = rtrim($configured, '/');
        }

        if (PHP_SAPI === 'cli') {
            return $cached = '';
        }

        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $scheme = $https ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $dir = rtrim(str_replace('/index.php', '', $script), '/');

        return $cached = $scheme . '://' . $host . $dir;
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        return base_url() . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('redirect_to')) {
    function redirect_to(string $path, int $status = 302): string
    {
        if (!headers_sent()) {
            header('Location: ' . url($path), true, $status);
        }

        return '';
    }
}

if (!function_exists('old')) {
    /**
     * Nilai input sebelumnya (diisi controller setelah validasi gagal).
     */
    function old(string $key, mixed $default = ''): mixed
    {
        $old = Session::get('_old_input', []);

        return $old[$key] ?? $default;
    }
}

if (!function_exists('flash')) {
    function flash(string $key, mixed $value): void
    {
        Session::flash($key, $value);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('partial')) {
    /**
     * Render view parsial (tanpa layout) sebagai string.
     *
     * @param array<string,mixed> $data
     */
    function partial(string $view, array $data = []): string
    {
        return \App\Core\View::render($view, $data);
    }
}

if (!function_exists('auth_user')) {
    /**
     * Pengguna yang sedang masuk (null bila tamu).
     *
     * @return array<string,mixed>|null
     */
    function auth_user(): ?array
    {
        return \App\Core\Auth::user();
    }
}

if (!function_exists('auth_check')) {
    function auth_check(): bool
    {
        return \App\Core\Auth::check();
    }
}

if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        return \App\Core\Auth::isAdmin();
    }
}

if (!function_exists('request_is_post')) {
    function request_is_post(): bool
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }
}
