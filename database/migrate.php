<?php

declare(strict_types=1);

/**
 * CLI migration runner.
 *
 *   php database/migrate.php            jalankan migrasi yang belum dijalankan
 *   php database/migrate.php status     tampilkan daftar migrasi
 *   php database/migrate.php rollback   batalkan batch terakhir
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$command = $argv[1] ?? 'migrate';

function ensureMigrationsTable(): void
{
    Database::pdo()->exec(
        "CREATE TABLE IF NOT EXISTS migrations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            migration VARCHAR(191) NOT NULL,
            batch INT UNSIGNED NOT NULL,
            executed_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_migrations_name (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/**
 * @return array<string,array{up:array<int,string>,down:array<int,string>}>
 */
function loadMigrations(): array
{
    $files = glob(SMARTA_BASE . '/database/migrations/*.php') ?: [];
    sort($files);

    $migrations = [];
    foreach ($files as $file) {
        $definition = require $file;
        $migrations[basename($file, '.php')] = $definition;
    }

    return $migrations;
}

/**
 * @return array<string,int>
 */
function executedMigrations(): array
{
    $rows = Database::pdo()->query('SELECT migration, batch FROM migrations ORDER BY id')->fetchAll();
    $result = [];
    foreach ($rows as $row) {
        $result[$row['migration']] = (int) $row['batch'];
    }

    return $result;
}

ensureMigrationsTable();

if ($command === 'status') {
    $executed = executedMigrations();
    $migrations = loadMigrations();

    printf("%-46s %-10s %s\n", 'MIGRATION', 'STATUS', 'BATCH');
    echo str_repeat('-', 70) . PHP_EOL;
    foreach ($migrations as $name => $definition) {
        $status = isset($executed[$name]) ? 'applied' : 'pending';
        printf("%-46s %-10s %s\n", $name, $status, $executed[$name] ?? '-');
    }
    exit(0);
}

if ($command === 'rollback') {
    $executed = executedMigrations();
    if ($executed === []) {
        echo "Tidak ada migrasi untuk dibatalkan.\n";
        exit(0);
    }

    $migrations = loadMigrations();
    $lastBatch = max($executed);
    $toRollback = array_filter($executed, static fn (int $batch): bool => $batch === $lastBatch);

    // Rollback dalam urutan terbalik. DDL MySQL auto-commit, jadi tidak
    // dibungkus transaksi (transaksi akan langsung berakhir di statement DDL).
    foreach (array_reverse(array_keys($toRollback)) as $name) {
        if (!isset($migrations[$name])) {
            echo "Definisi migrasi tidak ditemukan: {$name}\n";
            exit(1);
        }

        try {
            foreach ($migrations[$name]['down'] as $sql) {
                Database::pdo()->exec($sql);
            }
            $stmt = Database::pdo()->prepare('DELETE FROM migrations WHERE migration = :name');
            $stmt->execute(['name' => $name]);
            echo "ROLLBACK {$name}\n";
        } catch (Throwable $e) {
            echo "GAGAL rollback {$name}: {$e->getMessage()}\n";
            exit(1);
        }
    }

    exit(0);
}

// migrate
$executed = executedMigrations();
$migrations = loadMigrations();
$pending = array_diff_key($migrations, $executed);

if ($pending === []) {
    echo "Semua migrasi sudah dijalankan. Tidak ada perubahan.\n";
    exit(0);
}

$batch = ($executed === [] ? 0 : max($executed)) + 1;

// DDL MySQL menyebabkan implicit commit, sehingga transaksi tidak memberi
// jaminan rollback. Migrasi dijalankan berurutan dan dicatat bila berhasil.
foreach ($pending as $name => $definition) {
    $pdo = Database::pdo();

    try {
        foreach ($definition['up'] as $index => $sql) {
            try {
                $pdo->exec($sql);
            } catch (Throwable $e) {
                throw new RuntimeException('statement #' . ($index + 1) . ': ' . $e->getMessage(), 0, $e);
            }
        }

        $stmt = $pdo->prepare('INSERT INTO migrations (migration, batch, executed_at) VALUES (:name, :batch, :at)');
        $stmt->execute(['name' => $name, 'batch' => $batch, 'at' => date('Y-m-d H:i:s')]);

        echo "OK  {$name}\n";
    } catch (Throwable $e) {
        echo "GAGAL {$name}: {$e->getMessage()}\n";
        echo "Perbaiki statement tersebut lalu jalankan ulang migrasi.\n";
        exit(1);
    }
}

echo "Selesai. Batch {$batch}, " . count($pending) . " migrasi diterapkan.\n";
