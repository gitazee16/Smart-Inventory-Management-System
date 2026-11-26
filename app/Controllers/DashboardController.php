<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\DashboardService;

/**
 * Dashboard dengan data nyata: ringkasan stok, stok menipis,
 * transaksi terbaru, dan grafik 6 bulan terakhir.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): string
    {
        return $this->view('dashboard/index', [
            'pageTitle'   => 'Dashboard',
            'currentPath' => $request->path(),
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'url' => null],
            ],
            'user'        => Auth::user(),
            'summary'     => DashboardService::summary(),
            'loginAt'     => Auth::loginAt(),
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
        ]);
    }

    /**
     * Endpoint grafik: /api/dashboard/charts?period=30|90|365.
     *
     * @return array<string,mixed>
     */
    public function charts(Request $request): array
    {
        return DashboardService::charts((string) $request->query('period', '30'));
    }
}
