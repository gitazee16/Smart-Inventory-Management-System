<?php

declare(strict_types=1);

/**
 * Bootstrap seluruh uji CLI (tests/phase*.php dan worker).
 *
 * Default environment: .env.testing (dapat diarahkan lewat SMARTA_ENV_FILE).
 * Menolak APP_ENV=production dan database tanpa akhiran _test/_testing.
 */

if (PHP_SAPI !== 'cli') {
    exit("tests/bootstrap.php hanya untuk CLI.\n");
}

$root = dirname(__DIR__);
$fromEnv = getenv('SMARTA_ENV_FILE');
$envFile = is_string($fromEnv) && $fromEnv !== '' ? $fromEnv : $root . '/.env.testing';

if (!is_file($envFile)) {
    fwrite(STDERR, "Environment uji tidak ditemukan: {$envFile}\n");
    fwrite(STDERR, "Salin .env.testing.example menjadi .env.testing, lalu jalankan php database/setup_test.php.\n");
    exit(1);
}

putenv('SMARTA_ENV_FILE=' . $envFile);
require $root . '/app/bootstrap.php';

$appEnv = (string) config('app.env', 'local');
$dbName = (string) config('database.database', '');

if (strtolower(trim($appEnv)) === 'production') {
    fwrite(STDERR, "DITOLAK: pengujian tidak boleh memakai APP_ENV=production.\n");
    exit(1);
}

if (preg_match('/_test(?:ing)?$/i', $dbName) !== 1) {
    fwrite(STDERR, "DITOLAK: database uji harus berakhiran _test atau _testing (sekarang: {$dbName}).\n");
    exit(1);
}
