<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Konfigurasi umum aplikasi.
 * Semua nilai sensitif diambil dari .env, bukan hardcoded.
 */
return [
    'name'     => (string) Env::get('APP_NAME', 'SMARTA Inventory Management System'),
    'short'    => 'SMARTA',
    'tagline'  => 'Simplify Your Stock Management',
    'env'      => (string) Env::get('APP_ENV', 'local'),
    'debug'    => Env::bool('APP_DEBUG', false),
    'url'      => rtrim((string) Env::get('APP_URL', ''), '/'),
    'timezone' => (string) Env::get('APP_TIMEZONE', 'Asia/Jakarta'),
    'locale'   => 'id',

    'session' => [
        'name'     => (string) Env::get('SESSION_NAME', 'smarta_session'),
        'lifetime' => (int) Env::get('SESSION_LIFETIME', 60),
        'secure'   => Env::bool('SESSION_SECURE_COOKIE', false),
    ],

    'security' => [
        'login_max_attempts'  => (int) Env::get('LOGIN_MAX_ATTEMPTS', 5),
        'login_lockout_min'   => (int) Env::get('LOGIN_LOCKOUT_MINUTES', 15),
        'password_min_length' => 10,
    ],

    'pagination' => [
        'per_page'     => 10,
        'per_page_max' => 100,
    ],

    'export' => [
        'max_rows' => (int) Env::get('EXPORT_MAX_ROWS', 50000),
    ],
];
