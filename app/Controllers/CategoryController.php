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

/**
 * Master data kategori.
 * Staff: hanya melihat daftar (read-only). Semua perubahan khusus admin
 * (diperiksa middleware 'admin' dan sekali lagi di controller).
 */
final class CategoryController extends Controller
{
    public function index(Request $request): string
    {
        $search = (string) $request->query('q', '');
        $page = max(1, $request->integerQuery('page', 1));
        $result = CategoryService::paginate($search, $page);

        return $this->view('categories/index', [
            'pageTitle'   => 'Kategori Barang',
            'currentPath' => '/categories',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => null],
                ['label' => 'Kategori', 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'search'      => $search,
            'pagination'  => [
                'items'   => $result['items'],
                'total'   => $result['total'],
                'page'    => $result['page'],
                'pages'   => $result['pages'],
                'per_page' => $result['per_page'],
                'path'    => '/categories',
                'query'   => array_filter(['q' => $search], static fn ($v) => $v !== ''),
            ],
        ]);
    }

    public function create(Request $request): string
    {
        $this->requireAdmin();

        return $this->renderForm(null, [], [
            'name'        => '',
            'description' => '',
            'is_active'   => 1,
        ]);
    }

    public function store(Request $request): string
    {
        $this->requireAdmin();

        $input = [
            'name'        => (string) $request->input('name', ''),
            'description' => (string) $request->input('description', ''),
            'is_active'   => $request->input('is_active') ? 1 : 0,
        ];

        try {
            $validated = $this->validate($request, [
                'name'        => 'required|label:Nama kategori|string|min:2|max:80|unique:categories,name',
                'description' => 'nullable|string|max:255',
            ]);
        } catch (AppException $e) {
            return $this->renderForm(null, $e->errors(), $input, $e->getMessage(), 422);
        }

        try {
            CategoryService::create([
                'name'        => (string) $validated['name'],
                'description' => (string) ($validated['description'] ?? ''),
                'is_active'   => $input['is_active'],
            ], Auth::id());
        } catch (AppException $e) {
            return $this->renderForm(null, $e->errors(), $input, $e->getMessage());
        }

        Session::flash('success', 'Kategori "' . $input['name'] . '" berhasil ditambahkan.');

        return $this->redirect('/categories');
    }

    public function edit(Request $request): string
    {
        $this->requireAdmin();

        $category = CategoryService::find($this->id($request));
        if ($category === null) {
            Response::abort(404, 'Kategori tidak ditemukan.');
        }

        return $this->renderForm($category, [], [
            'name'        => (string) $category['name'],
            'description' => (string) ($category['description'] ?? ''),
            'is_active'   => (int) $category['is_active'],
        ]);
    }

    public function update(Request $request): string
    {
        $this->requireAdmin();

        $id = $this->id($request);
        $category = CategoryService::find($id);
        if ($category === null) {
            Response::abort(404, 'Kategori tidak ditemukan.');
        }

        $input = [
            'name'        => (string) $request->input('name', ''),
            'description' => (string) $request->input('description', ''),
            'is_active'   => $request->input('is_active') ? 1 : 0,
        ];

        try {
            $validated = $this->validate($request, [
                'name'        => 'required|label:Nama kategori|string|min:2|max:80|unique:categories,name,' . $id,
                'description' => 'nullable|string|max:255',
            ]);
        } catch (AppException $e) {
            return $this->renderForm($category, $e->errors(), $input, $e->getMessage(), 422);
        }

        try {
            CategoryService::update($id, [
                'name'        => (string) $validated['name'],
                'description' => (string) ($validated['description'] ?? ''),
                'is_active'   => $input['is_active'],
            ], Auth::id());
        } catch (AppException $e) {
            return $this->renderForm($category, $e->errors(), $input, $e->getMessage(), 422);
        }

        Session::flash('success', 'Kategori "' . $input['name'] . '" berhasil diperbarui.');

        return $this->redirect('/categories');
    }

    public function destroy(Request $request): string
    {
        $this->requireAdmin();

        try {
            CategoryService::delete($this->id($request), Auth::id());
            Session::flash('success', 'Kategori berhasil dihapus.');
        } catch (AppException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('/categories');
    }

    public function toggle(Request $request): string
    {
        $this->requireAdmin();

        try {
            $active = CategoryService::toggleActive($this->id($request), Auth::id());
            Session::flash('success', 'Kategori berhasil ' . ($active ? 'diaktifkan' : 'dinonaktifkan') . '.');
        } catch (AppException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('/categories');
    }

    /**
     * @param array<string,mixed>|null $category
     * @param array<string,string> $errors
     * @param array<string,mixed> $input
     */
    private function renderForm(?array $category, array $errors, array $input, ?string $message = null, int $status = 200): string
    {
        return Response::html(View::render('categories/form', [
            'pageTitle'   => $category === null ? 'Tambah Kategori' : 'Ubah Kategori',
            'currentPath' => '/categories',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => null],
                ['label' => 'Kategori', 'url' => '/categories'],
                ['label' => $category === null ? 'Tambah' : 'Ubah', 'url' => null],
            ],
            'user'        => Auth::user(),
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'category'    => $category,
            'errors'      => $errors,
            'input'       => $input,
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
            Response::abort(404, 'Kategori tidak ditemukan.');
        }

        return $id;
    }
}
