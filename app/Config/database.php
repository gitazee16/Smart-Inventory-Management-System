<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Konfigurasi koneksi database MySQL (PDO).
 */
return [
    'host'      => (string) Env::get('DB_HOST', '127.0.0.1'),
    'port'      => (int) Env::get('DB_PORT', 3306),
    'database'  => (string) Env::get('DB_DATABASE', 'smarta_inventory'),
    'username'  => (string) Env::get('DB_USERNAME', 'root'),
    'password'  => (string) Env::get('DB_PASSWORD', ''),
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'timezone'  => '+07:00', // Asia/Jakarta (tanpa DST)
];
