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
use App\Services\CategoryService;
use App\Services\ProductService;

/**
 * Master data barang (termasuk stok awal saat barang dibuat).
 * Staff: daftar & detail (read-only). Perubahan khusus admin.
 */
final class ProductController extends Controller
{
    public function index(Request $request): string
    {
        // Sorting dikirim sebagai satu nilai "kolom:arah" dari dropdown.
        $sortRaw = (string) $request->query('sort', 'name:asc');
        [$sortKey, $sortDir] = array_pad(explode(':', $sortRaw, 2), 2, 'asc');

        $filters = [
            'q'        => (string) $request->query('q', ''),
            'category' => $request->integerQuery('category', 0),
            'stock'    => (string) $request->query('stock', ''),
            'active'   => (string) $request->query('active', ''),
            'sort'     => $sortKey,
            'dir'      => $sortDir,
        ];

        $result = ProductService::paginate($filters, max(1, $request->integerQuery('page', 1)));

        // Query string filter yang dipakai lagi untuk pagination & sorting.
        $query = array_filter([
            'q'        => $result['filters']['q'],
            'category' => $result['filters']['category'] > 0 ? (string) $result['filters']['category'] : '',
            'stock'    => $result['filters']['stock'],
            'active'   => $result['filters']['active'],
            'sort'     => $result['filters']['sort'] . ':' . $result['filters']['dir'],
        ], static fn ($value) => $value !== '' && $value !== null);

        return $this->view('products/index', [
            'pageTitle'   => 'Data Barang',
            'currentPath' => '/products',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => null],
                ['label' => 'Barang', 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'pagination'  => [
                'items'    => $result['items'],
                'total'    => $result['total'],
                'page'     => $result['page'],
                'pages'    => $result['pages'],
                'per_page' => $result['per_page'],
                'path'     => '/products',
                'query'    => $query,
            ],
            'filters'     => $result['filters'],
            'categories'  => CategoryService::all(false),
            'summary'     => [
                'total'    => $result['total'],
                'low'      => (int) \App\Core\Database::pdo()->query("SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_status = 'low'")->fetchColumn(),
                'out'      => (int) \App\Core\Database::pdo()->query("SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_status = 'out'")->fetchColumn(),
                'inactive' => (int) \App\Core\Database::pdo()->query('SELECT COUNT(*) FROM products WHERE is_active = 0')->fetchColumn(),
            ],
        ]);
    }

    public function show(Request $request): string
    {
        $product = ProductService::find($this->id($request));
        if ($product === null) {
            Response::abort(404, 'Barang tidak ditemukan.');
        }

        return $this->view('products/show', [
            'pageTitle'   => 'Detail Barang',
            'currentPath' => '/products',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => null],
                ['label' => 'Barang', 'url' => '/products'],
                ['label' => (string) $product['sku'], 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'product'     => $product,
            'history'     => ProductService::history((int) $product['id'], 50),
            'hasTrx'      => ProductService::hasTransactions((int) $product['id']),
        ]);
    }

    public function create(Request $request): string
    {
        $this->requireAdmin();

        return $this->renderForm(null, [], [
            'sku'              => '',
            'name'             => '',
            'category_id'      => '',
            'description'      => '',
            'unit'             => 'pcs',
            'min_stock'        => '0',
            'purchase_price'   => '',
            'selling_price'    => '',
            'storage_location' => '',
            'is_active'        => 1,
            'opening_stock'    => '0',
        ]);
    }

    public function store(Request $request): string
    {
        $this->requireAdmin();

        $input = $this->formInput($request);
        $input['opening_stock'] = (string) $request->input('opening_stock', '0');

        $rules = [
            'sku'              => 'required|string|min:2|max:40|unique:products,sku',
            'name'             => 'required|label:Nama barang|string|min:2|max:150',
            'category_id'      => 'required|integer|exists:categories,id',
            'unit'             => 'required|in:' . implode(',', ProductService::UNITS),
            'min_stock'        => 'required|integer|min_value:0|max_value:1000000',
            'opening_stock'    => 'required|integer|min_value:0|max_value:1000000',
            'purchase_price'   => 'nullable|numeric|min_value:0|max_value:999999999999',
            'selling_price'    => 'nullable|numeric|min_value:0|max_value:999999999999',
            'storage_location' => 'nullable|string|max:100',
            'description'      => 'nullable|string|max:2000',
        ];

        try {
            $validated = $this->validate($request, $rules);
            $this->assertCategoryUsable((int) $validated['category_id']);
        } catch (AppException $e) {
            return $this->renderForm(null, $e->errors(), $input, $e->getMessage(), 422);
        }

        try {
            ProductService::create([
                'sku'              => (string) $validated['sku'],
                'name'             => (string) $validated['name'],
                'category_id'      => (int) $validated['category_id'],
                'description'      => (string) ($validated['description'] ?? ''),
                'unit'             => (string) $validated['unit'],
                'min_stock'        => (int) $validated['min_stock'],
                'purchase_price'   => $validated['purchase_price'] ?? null,
                'selling_price'    => $validated['selling_price'] ?? null,
                'storage_location' => (string) ($validated['storage_location'] ?? ''),
                'is_active'        => $input['is_active'],
                'opening_stock'    => (int) ($validated['opening_stock'] ?? 0),
            ], Auth::id());
        } catch (AppException $e) {
            return $this->renderForm(null, $e->errors(), $input, $e->getMessage(), 422);
        }

        $opening = (int) ($validated['opening_stock'] ?? 0);
        Session::flash('success', 'Barang "' . $input['name'] . '" berhasil ditambahkan'
            . ($opening > 0 ? ' dengan stok awal ' . $opening . ' ' . $input['unit'] . '.' : '.'));

        return $this->redirect('/products');
    }

    public function edit(Request $request): string
    {
        $this->requireAdmin();

        $product = ProductService::find($this->id($request));
        if ($product === null) {
            Response::abort(404, 'Barang tidak ditemukan.');
        }

        return $this->renderForm($product, [], [
            'sku'              => (string) $product['sku'],
            'name'             => (string) $product['name'],
            'category_id'      => (string) $product['category_id'],
            'description'      => (string) ($product['description'] ?? ''),
            'unit'             => (string) $product['unit'],
            'min_stock'        => (string) $product['min_stock'],
            'purchase_price'   => $product['purchase_price'] === null ? '' : (string) $product['purchase_price'],
            'selling_price'    => $product['selling_price'] === null ? '' : (string) $product['selling_price'],
            'storage_location' => (string) ($product['storage_location'] ?? ''),
            'is_active'        => (int) $product['is_active'],
        ]);
    }

    public function update(Request $request): string
    {
        $this->requireAdmin();

        $id = $this->id($request);
        $product = ProductService::find($id);
        if ($product === null) {
            Response::abort(404, 'Barang tidak ditemukan.');
        }

        $input = $this->formInput($request);

        $rules = [
            'sku'              => 'required|string|min:2|max:40|unique:products,sku,' . $id,
            'name'             => 'required|label:Nama barang|string|min:2|max:150',
            'category_id'      => 'required|integer|exists:categories,id',
            'unit'             => 'required|in:' . implode(',', ProductService::UNITS),
            'min_stock'        => 'required|integer|min_value:0|max_value:1000000',
            'purchase_price'   => 'nullable|numeric|min_value:0|max_value:999999999999',
            'selling_price'    => 'nullable|numeric|min_value:0|max_value:999999999999',
            'storage_location' => 'nullable|string|max:100',
            'description'      => 'nullable|string|max:2000',
        ];

        try {
            $validated = $this->validate($request, $rules);

            // Kategori nonaktif tidak boleh dipilih untuk barang baru/pindah kategori,
            // tetapi barang yang sudah di kategori tsb boleh tetap di sana.
            if ((int) $validated['category_id'] !== (int) $product['category_id']) {
                $this->assertCategoryUsable((int) $validated['category_id']);
            }
        } catch (AppException $e) {
            return $this->renderForm($product, $e->errors(), $input, $e->getMessage(), 422);
        }

        try {
            ProductService::update($id, [
                'sku'              => (string) $validated['sku'],
                'name'             => (string) $validated['name'],
                'category_id'      => (int) $validated['category_id'],
                'description'      => (string) ($validated['description'] ?? ''),
                'unit'             => (string) $validated['unit'],
                'min_stock'        => (int) $validated['min_stock'],
                'purchase_price'   => $validated['purchase_price'] ?? null,
                'selling_price'    => $validated['selling_price'] ?? null,
                'storage_location' => (string) ($validated['storage_location'] ?? ''),
                'is_active'        => $input['is_active'],
            ], Auth::id());
        } catch (AppException $e) {
            return $this->renderForm($product, $e->errors(), $input, $e->getMessage(), 422);
        }

        Session::flash('success', 'Data barang "' . $input['name'] . '" berhasil diperbarui.');

        return $this->redirect('/products/' . $id);
    }

    public function destroy(Request $request): string
    {
        $this->requireAdmin();

        try {
            ProductService::delete($this->id($request), Auth::id());
            Session::flash('success', 'Barang berhasil dihapus.');
        } catch (AppException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('/products');
    }

    public function toggle(Request $request): string
    {
        $this->requireAdmin();

        try {
            $active = ProductService::toggleActive($this->id($request), Auth::id());
            Session::flash('success', 'Barang berhasil ' . ($active ? 'diaktifkan' : 'dinonaktifkan') . '.');
        } catch (AppException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('/products');
    }

    /**
     * @return array<string,mixed>
     */
    private function formInput(Request $request): array
    {
        return [
            'sku'              => (string) $request->input('sku', ''),
            'name'             => (string) $request->input('name', ''),
            'category_id'      => (string) $request->input('category_id', ''),
            'description'      => (string) $request->input('description', ''),
            'unit'             => (string) $request->input('unit', 'pcs'),
            'min_stock'        => (string) $request->input('min_stock', '0'),
            'purchase_price'   => (string) $request->input('purchase_price', ''),
            'selling_price'    => (string) $request->input('selling_price', ''),
            'storage_location' => (string) $request->input('storage_location', ''),
            'is_active'        => $request->input('is_active') ? 1 : 0,
        ];
    }

    private function assertCategoryUsable(int $categoryId): void
    {
        $category = CategoryService::find($categoryId);

        if ($category === null) {
            throw new AppException('Kategori tidak valid.', ['category_id' => 'Kategori tidak ditemukan.']);
        }

        if ((int) $category['is_active'] !== 1) {
            throw new AppException(
                'Kategori "' . (string) $category['name'] . '" sedang nonaktif.',
                ['category_id' => 'Kategori nonaktif tidak dapat dipilih.']
            );
        }
    }

    /**
     * @param array<string,mixed>|null $product
     * @param array<string,string> $errors
     * @param array<string,mixed> $input
     */
    private function renderForm(?array $product, array $errors, array $input, ?string $message = null, int $status = 200): string
    {
        $categories = CategoryService::all(false);

        return Response::html(View::render('products/form', [
            'pageTitle'    => $product === null ? 'Tambah Barang' : 'Ubah Barang',
            'currentPath'  => '/products',
            'breadcrumbs'  => [
                ['label' => 'Inventory', 'url' => null],
                ['label' => 'Barang', 'url' => '/products'],
                ['label' => $product === null ? 'Tambah' : 'Ubah', 'url' => null],
            ],
            'user'         => Auth::user(),
            'flashOk'      => Session::pullFlash('success'),
            'flashError'   => Session::pullFlash('error'),
            'product'      => $product,
            'errors'       => $errors,
            'input'        => $input,
            'categories'   => $categories,
            'units'        => ProductService::UNITS,
            'errorMessage' => $message,
        ], 'layouts/app'), $status);
    }

    private function requireAdmin(): void
    {
        if (!Auth::isAdmin()) {
            Response::abort(403, 'Hanya administrator yang dapat mengubah data master.');
        }
    }

    private function id(Request $request): int
    {
        $id = (int) $request->routeParam('id', '0');
        if ($id <= 0) {
            Response::abort(404, 'Barang tidak ditemukan.');
        }

        return $id;
    }
}
