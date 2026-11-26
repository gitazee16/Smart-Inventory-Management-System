<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

/**
 * Koneksi database tunggal (lazy) + helper transaksi.
 * Semua query di aplikasi memakai prepared statement melalui PDO ini.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        /** @var array<string,mixed> $config */
        $config = require dirname(__DIR__) . '/Config/database.php';

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        try {
            self::$pdo = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
                PDO::ATTR_PERSISTENT         => false,
            ]);

            // Pastikan zona waktu & collation konsisten dengan PHP (Asia/Jakarta).
            self::$pdo->exec("SET time_zone = '" . $config['timezone'] . "'");
            self::$pdo->exec("SET NAMES {$config['charset']} COLLATE {$config['collation']}");
        } catch (PDOException $e) {
            Logger::error('Koneksi database gagal: ' . $e->getMessage());
            throw new \RuntimeException('Tidak dapat terhubung ke database. Periksa konfigurasi .env dan pastikan MySQL berjalan.', 0, $e);
        }

        return self::$pdo;
    }

    /**
     * Jalankan callback dalam transaksi database.
     * Bila sudah berada di dalam transaksi, callback ikut transaksi induk
     * (mencegah COMMIT bersarang).
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    public static function transaction(callable $callback)
    {
        $pdo = self::pdo();

        if ($pdo->inTransaction()) {
            return $callback();
        }

        $pdo->beginTransaction();

        try {
            $result = $callback();
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function inTransaction(): bool
    {
        return self::pdo()->inTransaction();
    }
}
