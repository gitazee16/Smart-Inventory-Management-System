<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\AppException;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\StockService;
use App\Services\TransactionService;

/**
 * Transaksi stok: form barang masuk/keluar, riwayat, detail, dan koreksi.
 *
 * Semua perubahan stok dilakukan StockService (stock ledger). Staff hanya
 * dapat melihat riwayat & detail; membuat transaksi dan koreksi khusus admin.
 */
final class TransactionController extends Controller
{
    public function index(Request $request): string
    {
        $sortRaw = (string) $request->query('sort', 'trx_date:desc');
        [$sortKey, $sortDir] = array_pad(explode(':', $sortRaw, 2), 2, 'desc');

        $filters = [
            'q'         => (string) $request->query('q', ''),
            'type'      => (string) $request->query('type', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to'   => (string) $request->query('date_to', ''),
            'user'      => $request->integerQuery('user', 0),
            'sort'      => $sortKey,
            'dir'       => $sortDir,
        ];

        $result = TransactionService::paginate($filters, max(1, $request->integerQuery('page', 1)));

        $query = array_filter([
            'q'         => $result['filters']['q'],
            'type'      => $result['filters']['type'],
            'date_from' => $result['filters']['date_from'],
            'date_to'   => $result['filters']['date_to'],
            'user'      => $result['filters']['user'] > 0 ? (string) $result['filters']['user'] : '',
            'sort'      => $result['filters']['sort'] . ':' . $result['filters']['dir'],
        ], static fn ($value): bool => $value !== '' && $value !== null);

        return $this->view('transactions/index', [
            'pageTitle'   => 'Riwayat Transaksi',
            'currentPath' => '/transactions',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => null],
                ['label' => 'Transaksi', 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'filters'     => $result['filters'],
            'summary'     => $result['summary'],
            'users'       => TransactionService::users(),
            'pagination'  => [
                'items'    => $result['items'],
                'total'    => $result['total'],
                'page'     => $result['page'],
                'pages'    => $result['pages'],
                'per_page' => $result['per_page'],
                'path'     => '/transactions',
                'query'    => $query,
            ],
        ]);
    }

    public function show(Request $request): string
    {
        $transaction = TransactionService::find($this->id($request));
        if ($transaction === null) {
            Response::abort(404, 'Transaksi tidak ditemukan.');
        }

        $canReverse = Auth::isAdmin()
            && (string) $transaction['status'] === 'posted'
            && in_array((string) $transaction['type'], ['in', 'out'], true);

        return $this->view('transactions/show', [
            'pageTitle'   => 'Detail Transaksi',
            'currentPath' => '/transactions',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => null],
                ['label' => 'Transaksi', 'url' => '/transactions'],
                ['label' => (string) $transaction['trx_number'], 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'transaction' => $transaction,
            'canReverse'  => $canReverse,
        ]);
    }

    public function createIn(Request $request): string
    {
        $this->requireAdmin();

        return $this->renderForm('in', [], $this->emptyForm());
    }

    public function createOut(Request $request): string
    {
        $this->requireAdmin();

        return $this->renderForm('out', [], $this->emptyForm());
    }

    public function storeIn(Request $request): string
    {
        return $this->store($request, 'in');
    }

    public function storeOut(Request $request): string
    {
        return $this->store($request, 'out');
    }

    public function reverse(Request $request): string
    {
        $this->requireAdmin();

        $id = $this->id($request);

        try {
            $reversal = (new StockService())->reverse($id, (string) $request->input('reversal_reason', ''), Auth::id());
        } catch (AppException $e) {
            Session::flash('error', $e->getMessage());

            return $this->redirect('/transactions/' . $id);
        }

        Session::flash('success', 'Transaksi berhasil dikoreksi dengan dokumen ' . $reversal['trx_number'] . '.');

        return $this->redirect('/transactions/' . (int) $reversal['id']);
    }

    private function store(Request $request, string $type): string
    {
        $this->requireAdmin();

        $input = [
            'trx_date'          => (string) $request->input('trx_date', date('Y-m-d')),
            'source_or_purpose' => (string) $request->input('source_or_purpose', ''),
            'recipient'         => (string) $request->input('recipient', ''),
            'notes'             => (string) $request->input('notes', ''),
            'items'             => $this->itemInput($request->input('items', [])),
        ];

        $sourceLabel = $type === 'in' ? 'Sumber barang' : 'Tujuan penggunaan';

        $rules = [
            'trx_date'          => 'required|date',
            'source_or_purpose' => 'required|label:' . $sourceLabel . '|string|min:2|max:150',
            'recipient'         => 'nullable|string|max:100',
            'notes'             => 'nullable|string|max:255',
        ];

        try {
            $validated = $this->validate($request, $rules);

            if ($input['items'] === []) {
                throw new AppException(
                    'Minimal satu barang harus ditambahkan ke transaksi.',
                    ['items' => 'Tambahkan minimal satu barang.']
                );
            }

            $service = new StockService();
            $items = array_map(static fn (array $row): array => [
                'product_id' => $row['product_id'],
                'qty'        => $row['qty'],
                'unit_cost'  => $type === 'in' ? $row['unit_cost'] : null,
            ], $input['items']);

            $header = [
                'trx_date'          => (string) $validated['trx_date'],
                'source_or_purpose' => (string) $validated['source_or_purpose'],
                'recipient'         => (string) ($validated['recipient'] ?? ''),
                'notes'             => (string) ($validated['notes'] ?? ''),
            ];

            $trx = $type === 'in'
                ? $service->createIn($header, $items, Auth::id())
                : $service->createOut($header, $items, Auth::id());
        } catch (AppException $e) {
            return $this->renderForm($type, $e->errors(), $input, $e->getMessage(), 422);
        }

        Session::flash(
            'success',
            ($type === 'in' ? 'Barang masuk' : 'Barang keluar') . ' ' . $trx['trx_number']
            . ' berhasil disimpan — ' . format_number((int) $trx['total_qty']) . ' unit.'
        );

        return $this->redirect('/transactions/' . (int) $trx['id']);
    }

    /**
     * Buang baris yang benar-benar kosong, sisanya dibiarkan untuk divalidasi
     * StockService (pesan error yang spesifik per baris).
     *
     * @param mixed $raw
     * @return array<int,array{product_id:string,qty:string,unit_cost:string}>
     */
    private function itemInput(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $rows = [];

        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }

            $productId = trim((string) ($row['product_id'] ?? ''));
            $qty = trim((string) ($row['qty'] ?? ''));
            $unitCost = trim((string) ($row['unit_cost'] ?? ''));

            if ($productId === '' && $qty === '' && $unitCost === '') {
                continue;
            }

            $rows[] = [
                'product_id' => $productId,
                'qty'        => $qty,
                'unit_cost'  => $unitCost,
            ];
        }

        return $rows;
    }

    /**
     * @return array<string,mixed>
     */
    private function emptyForm(): array
    {
        return [
            'trx_date'          => date('Y-m-d'),
            'source_or_purpose' => '',
            'recipient'         => '',
            'notes'             => '',
            'items'             => [['product_id' => '', 'qty' => '', 'unit_cost' => '']],
        ];
    }

    /**
     * @param array<string,string> $errors
     * @param array<string,mixed> $input
     */
    private function renderForm(string $type, array $errors, array $input, ?string $message = null, int $status = 200): string
    {
        $isIn = $type === 'in';

        if ($input['items'] === []) {
            $input['items'] = [['product_id' => '', 'qty' => '', 'unit_cost' => '']];
        }

        return Response::html(View::render('transactions/form', [
            'pageTitle'    => $isIn ? 'Barang Masuk' : 'Barang Keluar',
            'currentPath'  => '/transactions',
            'breadcrumbs'  => [
                ['label' => 'Inventory', 'url' => null],
                ['label' => 'Transaksi', 'url' => '/transactions'],
                ['label'    => $isIn ? 'Barang Masuk' : 'Barang Keluar', 'url' => null],
            ],
            'user'         => Auth::user(),
            'flashOk'      => Session::pullFlash('success'),
            'flashError'   => Session::pullFlash('error'),
            'type'         => $type,
            'errors'       => $errors,
            'input'        => $input,
            'products'     => TransactionService::activeProducts(),
            'errorMessage' => $message,
        ], 'layouts/app'), $status);
    }

    private function requireAdmin(): void
    {
        if (!Auth::isAdmin()) {
            Response::abort(403, 'Hanya administrator yang dapat membuat atau mengoreksi transaksi stok.');
        }
    }

    private function id(Request $request): int
    {
        $id = (int) $request->routeParam('id', '0');
        if ($id <= 0) {
            Response::abort(404, 'Transaksi tidak ditemukan.');
        }

        return $id;
    }
}
