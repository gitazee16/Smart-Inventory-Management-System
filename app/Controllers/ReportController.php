<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CategoryService;
use App\Services\ReportService;
use App\Services\TransactionService;

/**
 * Laporan stok & transaksi.
 *
 * Halaman laporan dapat dilihat semua pengguna yang sudah masuk.
 * Export CSV/XLSX khusus administrator (middleware route + pemeriksaan ulang
 * di controller), karena berisi seluruh data inventori.
 */
final class ReportController extends Controller
{
    public function index(Request $request): string
    {
        $tab = (string) $request->query('tab', 'stock');
        if (!in_array($tab, ReportService::TABS, true)) {
            $tab = 'stock';
        }

        $page = max(1, $request->integerQuery('page', 1));
        $stock = null;
        $transactions = null;
        $filters = [];
        $pagination = null;

        if ($tab === 'transactions') {
            $transactions = ReportService::transactionReport($request->all(), $page);
            $filters = $transactions['filters'];
            $pagination = [
                'items'    => $transactions['items'],
                'total'    => $transactions['total'],
                'page'     => $transactions['page'],
                'pages'    => $transactions['pages'],
                'per_page' => $transactions['per_page'],
                'path'     => '/reports',
                'query'    => self::query($tab, $filters),
            ];
        } else {
            $stock = ReportService::stockReport($request->all(), $page);
            $filters = $stock['filters'];
            $pagination = [
                'items'    => $stock['items'],
                'total'    => $stock['total'],
                'page'     => $stock['page'],
                'pages'    => $stock['pages'],
                'per_page' => $stock['per_page'],
                'path'     => '/reports',
                'query'    => self::query($tab, $filters),
            ];
        }

        return $this->view('reports/index', [
            'pageTitle'    => 'Laporan',
            'currentPath'  => '/reports',
            'breadcrumbs'  => [
                ['label' => 'Laporan', 'url' => null],
            ],
            'flashOk'      => Session::pullFlash('success'),
            'flashError'   => Session::pullFlash('error'),
            'tab'          => $tab,
            'stock'        => $stock,
            'transactions' => $transactions,
            'filters'      => $filters,
            'pagination'   => $pagination,
            'categories'   => CategoryService::all(),
            'products'     => $tab === 'transactions' ? ReportService::productOptions() : [],
            'users'        => $tab === 'transactions' ? TransactionService::users() : [],
        ]);
    }

    public function export(Request $request): string
    {
        if (!Auth::isAdmin()) {
            Response::abort(403, 'Export laporan hanya tersedia untuk administrator.');
        }

        $tab = (string) $request->query('tab', 'stock');
        if (!in_array($tab, ReportService::TABS, true)) {
            Response::abort(400, 'Jenis laporan tidak dikenal.');
        }

        $format = strtolower((string) $request->query('format', 'csv'));
        if (!in_array($format, ['csv', 'xlsx'], true)) {
            Response::abort(400, 'Format export harus CSV atau XLSX.');
        }

        $content = $format === 'csv'
            ? ReportService::csv($tab, $request->all())
            : ReportService::xlsx($tab, $request->all());

        $contentType = $format === 'csv'
            ? 'text/csv; charset=UTF-8'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return Response::download(ReportService::filename($tab, $format), $contentType, $content);
    }

    /**
     * Query string untuk pagination (tanpa page) dan tautan export.
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private static function query(string $tab, array $filters): array
    {
        $clean = array_filter(
            $filters,
            static fn (mixed $value): bool => $value !== '' && $value !== 0 && $value !== null
        );

        return array_merge(['tab' => $tab], $clean);
    }
}
