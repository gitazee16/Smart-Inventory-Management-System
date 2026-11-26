<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Throwable;

/**
 * Halaman status fondasi (Phase 2).
 * Menampilkan kondisi nyata: PHP, database, migrasi, jumlah data,
 * dan hasil rekonsiliasi stok. Akan diganti dashboard/login pada Phase 3.
 */
final class FoundationController extends Controller
{
    public function index(Request $request): string
    {
        // Pertahanan berlapis: middleware 'admin' + pemeriksaan role di controller.
        if (!Auth::isAdmin()) {
            Response::abort(403, 'Halaman status sistem hanya dapat diakses administrator.');
        }

        $pdo = null;
        $dbError = null;
        $tableCounts = [];
        $migrations = [];
        $dbVersion = '-';
        $dbName = '-';
        $dbTimezone = '-';
        $reconcileDiff = null;

        try {
            $pdo = Database::pdo();
            $dbVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
            $dbTimezone = (string) $pdo->query('SELECT @@session.time_zone')->fetchColumn();

            foreach (['users', 'categories', 'products', 'stock_transactions', 'stock_transaction_items', 'activity_logs', 'settings'] as $table) {
                $tableCounts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
            }

            $migrations = $pdo->query('SELECT migration, batch, executed_at FROM migrations ORDER BY id')->fetchAll();

            $diff = $pdo->query(
                "SELECT COUNT(*) FROM (
                    SELECT p.id, p.stock_qty AS cached, COALESCE(SUM(i.qty_change), 0) AS ledger
                    FROM products p
                    LEFT JOIN stock_transaction_items i ON i.product_id = p.id
                    GROUP BY p.id, p.stock_qty
                    HAVING cached <> ledger
                ) AS differences"
            )->fetchColumn();

            $reconcileDiff = (int) $diff;
        } catch (Throwable $e) {
            $dbError = $e->getMessage();
        }

        $extensions = ['pdo_mysql', 'mbstring', 'zip', 'gd', 'intl', 'openssl', 'fileinfo'];
        $extensionStatus = [];
        foreach ($extensions as $extension) {
            $extensionStatus[$extension] = extension_loaded($extension);
        }

        return $this->view('setup/status', [
            'pageTitle'       => 'Status Sistem',
            'currentPath'     => $request->path(),
            'breadcrumbs'     => [['label' => 'Status Sistem', 'url' => null]],
            'flashOk'         => Session::pullFlash('success'),
            'flashError'      => Session::pullFlash('error'),
            'appName'         => (string) config('app.name'),
            'phpVersion'      => PHP_VERSION,
            'phpTimezone'     => date_default_timezone_get(),
            'env'             => (string) config('app.env'),
            'debug'           => (bool) config('app.debug'),
            'extensions'      => $extensionStatus,
            'storageWritable' => is_writable(SMARTA_BASE . '/storage/logs'),
            'envFileExists'   => is_file(SMARTA_BASE . '/.env'),
            'dbError'         => $dbError,
            'dbVersion'       => $dbVersion,
            'dbName'          => $dbName,
            'dbTimezone'      => $dbTimezone,
            'tableCounts'     => $tableCounts,
            'migrations'      => $migrations,
            'reconcileDiff'   => $reconcileDiff,
        ]);
    }
}
