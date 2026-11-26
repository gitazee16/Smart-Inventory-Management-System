<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Orkestrator seeder: seluruh proses dalam satu transaksi database.
 * Bila salah satu langkah gagal, semua data demo dibatalkan.
 */
final class DatabaseSeeder
{
    /**
     * @return array{users:array<string,string>,transactions:array<int,string>}
     */
    public static function run(): array
    {
        require_once __DIR__ . '/UserSeeder.php';
        require_once __DIR__ . '/CategorySeeder.php';
        require_once __DIR__ . '/ProductSeeder.php';
        require_once __DIR__ . '/StockTransactionSeeder.php';

        return Database::transaction(static function (): array {
            $credentials = UserSeeder::run();
            CategorySeeder::run();
            ProductSeeder::run();
            $transactions = StockTransactionSeeder::run();
            self::seedSettings();

            return [
                'users'        => $credentials,
                'transactions' => $transactions,
            ];
        });
    }

    private static function seedSettings(): void
    {
        $now = date('Y-m-d H:i:s');

        $settings = [
            ['app.name', 'SMARTA Inventory Management System', 'string', 'app'],
            ['app.company', 'PT SMARTA Nusantara', 'string', 'app'],
            ['app.timezone', 'Asia/Jakarta', 'string', 'app'],
            ['inventory.low_stock_notify', '1', 'bool', 'inventory'],
            ['security.session_lifetime', '60', 'int', 'security'],
            ['security.max_login_attempts', '5', 'int', 'security'],
            ['security.lockout_minutes', '15', 'int', 'security'],
        ];

        $stmt = Database::pdo()->prepare(
            'INSERT INTO settings (`key`, `value`, `type`, `group`, updated_at)
             VALUES (:key, :value, :type, :group, :updated_at)'
        );

        foreach ($settings as [$key, $value, $type, $group]) {
            $stmt->execute([
                'key'        => $key,
                'value'      => $value,
                'type'       => $type,
                'group'      => $group,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Hapus seluruh data demo (FK-safe) untuk seed ulang.
     */
    public static function truncate(): void
    {
        $pdo = Database::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        foreach ([
            'notification_reads',
            'notifications',
            'activity_logs',
            'stock_transaction_items',
            'stock_transactions',
            'products',
            'categories',
            'settings',
            'login_attempts',
            'users',
        ] as $table) {
            $pdo->exec('TRUNCATE TABLE ' . $table);
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
