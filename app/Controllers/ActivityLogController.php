<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\ActivityLogService;

/**
 * Log aktivitas — khusus administrator, hanya baca.
 * Tidak ada route/method untuk mengubah atau menghapus entri log.
 */
final class ActivityLogController extends Controller
{
    public function index(Request $request): string
    {
        $this->requireAdmin();

        $page = max(1, $request->integerQuery('page', 1));
        $result = ActivityLogService::paginate([
            'q'         => $request->query('q', ''),
            'user'      => $request->query('user', 0),
            'action'    => $request->query('action', ''),
            'module'    => $request->query('module', ''),
            'date_from' => $request->query('date_from', ''),
            'date_to'   => $request->query('date_to', ''),
        ], $page);

        $filters = $result['filters'];
        $options = ActivityLogService::filterOptions();

        return $this->view('activity-logs/index', [
            'pageTitle'   => 'Log Aktivitas',
            'currentPath' => '/activity-logs',
            'breadcrumbs' => [
                ['label' => 'Sistem', 'url' => null],
                ['label' => 'Log Aktivitas', 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'filters'     => $filters,
            'options'     => $options,
            'pagination'  => [
                'items'    => $result['items'],
                'total'    => $result['total'],
                'page'     => $result['page'],
                'pages'    => $result['pages'],
                'per_page' => $result['per_page'],
                'path'     => '/activity-logs',
                'query'    => array_filter($filters, static fn (mixed $value): bool => $value !== '' && $value !== 0),
            ],
        ]);
    }

    public function show(Request $request): string
    {
        $this->requireAdmin();

        $id = (int) $request->routeParam('id', '0');
        if ($id <= 0) {
            Response::abort(404, 'Entri log tidak ditemukan.');
        }

        $log = ActivityLogService::find($id);
        if ($log === null) {
            Response::abort(404, 'Entri log tidak ditemukan.');
        }

        return $this->view('activity-logs/show', [
            'pageTitle'   => 'Detail Log Aktivitas',
            'currentPath' => '/activity-logs',
            'breadcrumbs' => [
                ['label' => 'Sistem', 'url' => null],
                ['label' => 'Log Aktivitas', 'url' => '/activity-logs'],
                ['label' => 'Detail', 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'log'         => $log,
        ]);
    }

    private function requireAdmin(): void
    {
        if (!\App\Core\Auth::isAdmin()) {
            Response::abort(403, 'Log aktivitas hanya dapat dilihat administrator.');
        }
    }
}
