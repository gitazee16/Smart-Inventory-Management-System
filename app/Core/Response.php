<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Helper pembentukan respons: HTML, JSON, redirect, file download.
 */
final class Response
{
    public static function html(string $body, int $status = 200): string
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=UTF-8');
        }

        return $body;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function json(array $data, int $status = 200): string
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
        }

        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function redirect(string $url, int $status = 302): string
    {
        if (!headers_sent()) {
            header('Location: ' . $url, true, $status);
        }

        return '';
    }

    /**
     * Respons unduhan berkas. Nama berkas dibuat server (ASCII) sehingga
     * aman ditaruh langsung di header Content-Disposition.
     */
    public static function download(string $filename, string $contentType, string $content): string
    {
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: ' . $contentType);
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($content));
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }

        return $content;
    }

    /**
     * Hentikan request dengan halaman error / JSON error.
     */
    public static function abort(int $status, string $message = ''): void
    {
        $titles = [
            400 => 'Permintaan Tidak Valid',
            403 => 'Akses Ditolak',
            404 => 'Halaman Tidak Ditemukan',
            419 => 'Sesi Kedaluwarsa',
            429 => 'Terlalu Banyak Permintaan',
            500 => 'Terjadi Kesalahan Sistem',
        ];

        $title = $titles[$status] ?? 'Terjadi Kesalahan';

        if (!headers_sent()) {
            http_response_code($status);
        }

        if (self::wantsJson()) {
            header('Content-Type: application/json; charset=UTF-8');
            echo (string) json_encode(['ok' => false, 'message' => $message !== '' ? $message : $title], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo View::render('errors/error', [
            'pageTitle' => $title . ' (' . $status . ')',
            'status'    => $status,
            'title'     => $title,
            'message'   => $message,
        ], 'layouts/blank');

        exit;
    }

    private static function wantsJson(): bool
    {
        if (PHP_SAPI === 'cli') {
            return false;
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $xhr = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));

        return $xhr === 'xmlhttprequest' || str_contains($accept, 'application/json');
    }
}
