<?php

declare(strict_types=1);

/**
 * Menyiapkan database uji terpisah dari database aplikasi.
 *
 *   php database/setup_test.php
 *
 * Membaca .env.testing (atau SMARTA_ENV_FILE), membuat database bila belum ada,
 * menjalankan seluruh migrasi, lalu mengisi ulang data demo.
 *
 * Peringatan: skrip ini menghapus data di database uji (bukan database aplikasi).
 */

if (PHP_SAPI !== 'cli') {
    exit("setup_test.php hanya untuk CLI.\n");
}

$root = dirname(__DIR__);
$envFile = getenv('SMARTA_ENV_FILE');
if (!is_string($envFile) || $envFile === '') {
    $envFile = $root . '/.env.testing';
}

if (!is_file($envFile)) {
    fwrite(STDERR, "File environment uji tidak ditemukan: {$envFile}\n");
    fwrite(STDERR, "Salin .env.testing.example menjadi .env.testing terlebih dahulu.\n");
    exit(1);
}

putenv('SMARTA_ENV_FILE=' . $envFile);
require $root . '/app/bootstrap.php';

$appEnv = (string) \App\Core\Config::get('app.env', 'local');
$db = (array) \App\Core\Config::get('database', []);
$dbName = (string) ($db['database'] ?? '');

if (strtolower(trim($appEnv)) === 'production') {
    fwrite(STDERR, "DITOLAK: setup_test.php tidak boleh dijalankan dengan APP_ENV=production.\n");
    exit(1);
}

if (preg_match('/_test(?:ing)?$/i', $dbName) !== 1) {
    fwrite(STDERR, "DITOLAK: nama database uji harus berakhiran _test atau _testing (sekarang: {$dbName}).\n");
    exit(1);
}

$dsn = sprintf(
    'mysql:host=%s;port=%d;charset=%s',
    (string) ($db['host'] ?? '127.0.0.1'),
    (int) ($db['port'] ?? 3306),
    (string) ($db['charset'] ?? 'utf8mb4')
);

try {
    $server = new PDO($dsn, (string) ($db['username'] ?? 'root'), (string) ($db['password'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $quoted = '`' . str_replace('`', '``', $dbName) . '`';
    $server->exec("CREATE DATABASE IF NOT EXISTS {$quoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    fwrite(STDERR, "Gagal membuat database uji: {$e->getMessage()}\n");
    exit(1);
}

echo "Database uji: {$dbName}\n";

/**
 * @param array<int,string> $args
 */
function runTestCommand(string $root, string $script, array $args, string $envFile): int
{
    $command = array_merge([PHP_BINARY, $root . '/database/' . $script], $args);
    $env = getenv();
    if (!is_array($env)) {
        $env = [];
    }
    $env['SMARTA_ENV_FILE'] = $envFile;

    $process = proc_open(
        $command,
        [0 => STDIN, 1 => STDOUT, 2 => STDERR],
        $pipes,
        $root,
        $env
    );

    if (!is_resource($process)) {
        fwrite(STDERR, "Gagal menjalankan {$script}.\n");
        return 1;
    }

    return proc_close($process);
}

if (runTestCommand($root, 'migrate.php', [], $envFile) !== 0) {
    fwrite(STDERR, "Migrasi database uji gagal.\n");
    exit(1);
}

if (runTestCommand($root, 'seed.php', ['--fresh', '--force'], $envFile) !== 0) {
    fwrite(STDERR, "Seeder database uji gagal.\n");
    exit(1);
}

echo "\nDatabase uji siap. Jalankan pengujian dengan:\n";
echo "  php tests/run.php\n";
