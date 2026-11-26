<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Env;
use App\Core\Logger;
use App\Core\Session;

/**
 * Bootstrap aplikasi: autoload, konfigurasi, timezone, error handler, sesi.
 * Dipakai oleh public/index.php maupun script CLI di folder database/.
 */

if (!defined('SMARTA_BASE')) {
    define('SMARTA_BASE', dirname(__DIR__));
}

if (!defined('SMARTA_START')) {
    define('SMARTA_START', microtime(true));
}

// Autoloader PSR-4 sederhana: App\ => app/
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = SMARTA_BASE . '/app/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

require SMARTA_BASE . '/app/Helpers/functions.php';
require SMARTA_BASE . '/app/Helpers/format.php';

// Normalnya .env; runner/CLI uji dapat menunjuk file lain lewat SMARTA_ENV_FILE.
$envFile = getenv('SMARTA_ENV_FILE');
Env::load(is_string($envFile) && $envFile !== '' ? $envFile : SMARTA_BASE . '/.env');
Config::load();

date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));
setlocale(LC_TIME, 'id_ID', 'Indonesian', 'id');

$debug = (bool) Config::get('app.debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', SMARTA_BASE . '/storage/logs/php-error.log');

Logger::register($debug);

// Folder runtime harus ada.
foreach (['/storage/logs', '/storage/cache', '/storage/exports'] as $dir) {
    if (!is_dir(SMARTA_BASE . $dir)) {
        @mkdir(SMARTA_BASE . $dir, 0775, true);
    }
}

if (PHP_SAPI !== 'cli') {
    Session::start();

    // Secure HTTP headers.
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self' data:; base-uri 'self'; form-action 'self'");
    }
}
