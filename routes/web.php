<?php

declare(strict_types=1);

use App\Controllers\ActivityLogController;
use App\Controllers\AuthController;
use App\Controllers\CategoryController;
use App\Controllers\DashboardController;
use App\Controllers\FoundationController;
use App\Controllers\NotificationController;
use App\Controllers\ProductController;
use App\Controllers\ProfileController;
use App\Controllers\ReportController;
use App\Controllers\SettingController;
use App\Controllers\TransactionController;
use App\Controllers\UserController;
use App\Core\Router;

/**
 * Daftar route aplikasi.
 * Format: $router->get('/path', [Controller::class, 'method'], ['middleware']);
 *
 * Phase 3: autentikasi, sesi, CSRF, dan otorisasi role.
 * Phase 5: master data kategori & barang (baca untuk semua role,
 *          perubahan data khusus admin).
 */
return static function (Router $router): void {
    // Autentikasi
    $router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $router->post('/login', [AuthController::class, 'login'], ['guest', 'csrf']);
    $router->post('/logout', [AuthController::class, 'logout'], ['auth', 'csrf']);

    // Beranda (semua pengguna yang sudah masuk)
    $router->get('/', [DashboardController::class, 'index'], ['auth']);
    $router->get('/api/dashboard/charts', [DashboardController::class, 'charts'], ['auth']);

    // Notifikasi per pengguna (semua role)
    $router->get('/notifications', [NotificationController::class, 'index'], ['auth']);
    $router->post('/notifications/read-all', [NotificationController::class, 'readAll'], ['auth', 'csrf']);
    $router->post('/notifications/{id}/read', [NotificationController::class, 'read'], ['auth', 'csrf']);

    // Laporan (baca untuk semua role, export khusus admin)
    $router->get('/reports', [ReportController::class, 'index'], ['auth']);
    $router->get('/reports/export', [ReportController::class, 'export'], ['auth', 'admin']);

    // Profil sendiri (semua role)
    $router->get('/profile', [ProfileController::class, 'edit'], ['auth']);
    $router->post('/profile', [ProfileController::class, 'update'], ['auth', 'csrf']);
    $router->post('/profile/password', [ProfileController::class, 'updatePassword'], ['auth', 'csrf']);

    // Khusus administrator — diuji untuk memastikan staff mendapat 403
    $router->get('/system/status', [FoundationController::class, 'index'], ['auth', 'admin']);

    // Manajemen pengguna & audit log (admin)
    $router->get('/users', [UserController::class, 'index'], ['auth', 'admin']);
    $router->get('/users/create', [UserController::class, 'create'], ['auth', 'admin']);
    $router->post('/users', [UserController::class, 'store'], ['auth', 'admin', 'csrf']);
    $router->get('/users/{id}/edit', [UserController::class, 'edit'], ['auth', 'admin']);
    $router->post('/users/{id}', [UserController::class, 'update'], ['auth', 'admin', 'csrf']);
    $router->post('/users/{id}/toggle', [UserController::class, 'toggle'], ['auth', 'admin', 'csrf']);
    $router->post('/users/{id}/reset-password', [UserController::class, 'resetPassword'], ['auth', 'admin', 'csrf']);

    $router->get('/activity-logs', [ActivityLogController::class, 'index'], ['auth', 'admin']);
    $router->get('/activity-logs/{id}', [ActivityLogController::class, 'show'], ['auth', 'admin']);

    // Pengaturan aplikasi (admin)
    $router->get('/settings', [SettingController::class, 'index'], ['auth', 'admin']);
    $router->post('/settings', [SettingController::class, 'update'], ['auth', 'admin', 'csrf']);

    // Master data: kategori
    $router->get('/categories', [CategoryController::class, 'index'], ['auth']);
    $router->get('/categories/create', [CategoryController::class, 'create'], ['auth', 'admin']);
    $router->post('/categories', [CategoryController::class, 'store'], ['auth', 'admin', 'csrf']);
    $router->get('/categories/{id}/edit', [CategoryController::class, 'edit'], ['auth', 'admin']);
    $router->post('/categories/{id}', [CategoryController::class, 'update'], ['auth', 'admin', 'csrf']);
    $router->post('/categories/{id}/delete', [CategoryController::class, 'destroy'], ['auth', 'admin', 'csrf']);
    $router->post('/categories/{id}/toggle', [CategoryController::class, 'toggle'], ['auth', 'admin', 'csrf']);

    // Master data: barang ("create" harus didaftarkan sebelum pola {id})
    $router->get('/products', [ProductController::class, 'index'], ['auth']);
    $router->get('/products/create', [ProductController::class, 'create'], ['auth', 'admin']);
    $router->post('/products', [ProductController::class, 'store'], ['auth', 'admin', 'csrf']);
    $router->get('/products/{id}', [ProductController::class, 'show'], ['auth']);
    $router->get('/products/{id}/edit', [ProductController::class, 'edit'], ['auth', 'admin']);
    $router->post('/products/{id}', [ProductController::class, 'update'], ['auth', 'admin', 'csrf']);
    $router->post('/products/{id}/delete', [ProductController::class, 'destroy'], ['auth', 'admin', 'csrf']);
    $router->post('/products/{id}/toggle', [ProductController::class, 'toggle'], ['auth', 'admin', 'csrf']);

    // Transaksi stok (route spesifik didaftarkan sebelum pola {id})
    $router->get('/transactions', [TransactionController::class, 'index'], ['auth']);
    $router->get('/transactions/in/create', [TransactionController::class, 'createIn'], ['auth', 'admin']);
    $router->post('/transactions/in', [TransactionController::class, 'storeIn'], ['auth', 'admin', 'csrf']);
    $router->get('/transactions/out/create', [TransactionController::class, 'createOut'], ['auth', 'admin']);
    $router->post('/transactions/out', [TransactionController::class, 'storeOut'], ['auth', 'admin', 'csrf']);
    $router->get('/transactions/{id}', [TransactionController::class, 'show'], ['auth']);
    $router->post('/transactions/{id}/reverse', [TransactionController::class, 'reverse'], ['auth', 'admin', 'csrf']);
};
