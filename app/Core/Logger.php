<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

/**
 * Logger file sederhana + handler error terpusat.
 * Detail error hanya masuk ke storage/logs, tidak pernah ke browser
 * kecuali APP_DEBUG=true pada lingkungan lokal.
 */
final class Logger
{
    private const LEVELS = ['DEBUG', 'INFO', 'WARNING', 'ERROR'];

    public static function log(string $level, string $message, array $context = []): void
    {
        $level = in_array(strtoupper($level), self::LEVELS, true) ? strtoupper($level) : 'INFO';
        $dir = SMARTA_BASE . '/storage/logs';

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $line = sprintf(
            "[%s] %s: %s%s%s",
            date('Y-m-d H:i:s'),
            $level,
            $message,
            $context === [] ? '' : ' ' . json_encode($context, JSON_UNESCAPED_SLASHES),
            PHP_EOL
        );

        @file_put_contents($dir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    public static function info(string $message, array $context = []): void
    {
        self::log('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('ERROR', $message, $context);
    }

    /**
     * Daftarkan handler error & exception global.
     */
    public static function register(bool $debug): void
    {
        // Ubah warning/notice menjadi exception agar tidak tersembunyi.
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler(static function (Throwable $e) use ($debug): void {
            self::log('ERROR', $e->getMessage(), [
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
                'trace' => $debug ? $e->getTraceAsString() : null,
            ]);

            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, 'ERROR: ' . $e->getMessage() . PHP_EOL);
                exit(1);
            }

            if (!headers_sent()) {
                http_response_code(500);
            }

            if ($debug) {
                $detail = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
                    . '<pre style="text-align:left;background:#0f172a;color:#e2e8f0;padding:16px;border-radius:8px;overflow:auto">'
                    . htmlspecialchars($e->getFile() . ':' . $e->getLine() . "\n\n" . $e->getTraceAsString(), ENT_QUOTES, 'UTF-8')
                    . '</pre>';
            } else {
                $detail = '<p>Silakan coba beberapa saat lagi atau hubungi administrator.</p>';
            }

            echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Terjadi Kesalahan</title>'
                . '<meta name="viewport" content="width=device-width, initial-scale=1"></head>'
                . '<body style="font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0">'
                . '<div style="max-width:640px;padding:32px;text-align:center">'
                . '<div style="font-size:14px;font-weight:700;letter-spacing:2px;color:#2563eb;margin-bottom:8px">SMARTA</div>'
                . '<h1 style="font-size:24px;margin:0 0 12px">500 — Terjadi Kesalahan Sistem</h1>'
                . $detail
                . '</div></body></html>';
        });
    }
}
