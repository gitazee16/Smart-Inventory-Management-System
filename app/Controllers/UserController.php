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
use App\Services\UserService;

/**
 * Manajemen pengguna — khusus administrator.
 * Middleware route 'admin' dipasang, dan controller memeriksa ulang role
 * sebagai pertahanan berlapis (staff tetap mendapat 403 tanpa data).
 */
final class UserController extends Controller
{
    public function index(Request $request): string
    {
        $this->requireAdmin();

        $search = trim((string) $request->query('q', ''));
        $role = (string) $request->query('role', '');
        $status = (string) $request->query('status', '');
        $page = max(1, $request->integerQuery('page', 1));

        $result = UserService::paginate($search, $role, $status, $page);

        $temporary = Session::pull('_temp_password');
        $temporary = is_array($temporary) ? $temporary : null;

        return $this->view('users/index', [
            'pageTitle'   => 'Manajemen Pengguna',
            'currentPath' => '/users',
            'breadcrumbs' => [
                ['label' => 'Sistem', 'url' => null],
                ['label' => 'Pengguna', 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'search'      => $search,
            'roleFilter'  => in_array($role, UserService::ROLES, true) ? $role : '',
            'statusFilter' => in_array($status, UserService::STATUSES, true) ? $status : '',
            'summary'     => $result['summary'],
            'temporary'   => $temporary,
            'pagination'  => [
                'items'    => $result['items'],
                'total'    => $result['total'],
                'page'     => $result['page'],
                'pages'    => $result['pages'],
                'per_page' => $result['per_page'],
                'path'     => '/users',
                'query'    => array_filter([
                    'q'      => $search,
                    'role'   => $role,
                    'status' => $status,
                ], static fn (mixed $value): bool => $value !== ''),
            ],
        ]);
    }

    public function create(Request $request): string
    {
        $this->requireAdmin();

        return $this->renderForm(null, [], [
            'full_name' => '',
            'username'  => '',
            'email'     => '',
            'role'      => 'staff',
            'is_active' => 1,
        ]);
    }

    public function store(Request $request): string
    {
        $this->requireAdmin();

        $input = [
            'full_name' => trim((string) $request->input('full_name', '')),
            'username'  => strtolower(trim((string) $request->input('username', ''))),
            'email'     => strtolower(trim((string) $request->input('email', ''))),
            'role'      => (string) $request->input('role', 'staff'),
            'is_active' => $request->input('is_active') ? 1 : 0,
        ];

        try {
            $validated = $this->validate($request, [
                'full_name' => 'required|label:Nama lengkap|string|min:3|max:100',
                'username'  => 'required|label:Username|string|min:4|max:30|regex:/^[a-z0-9._-]+$/|unique:users,username',
                'email'     => 'required|label:Email|email|max:150|unique:users,email',
                'role'      => 'required|label:Role|in:admin,staff',
                'password'  => 'required|label:Password|string|min:10|max:100|regex:/^(?=.*[A-Za-z])(?=.*\d).+$/|confirmed',
            ], [
                'password.min'       => 'Password minimal 10 karakter.',
                'password.regex'     => 'Password harus memuat huruf serta angka.',
                'password.confirmed' => 'Konfirmasi password tidak sama.',
            ]);
        } catch (AppException $e) {
            return $this->renderForm(null, $e->errors(), $input, $e->getMessage(), 422);
        }

        try {
            UserService::create([
                'full_name' => (string) $validated['full_name'],
                'username'  => (string) $validated['username'],
                'email'     => (string) $validated['email'],
                'role'      => (string) $validated['role'],
                'password'  => (string) $request->input('password', ''),
                'is_active' => $input['is_active'],
            ], Auth::id());
        } catch (AppException $e) {
            return $this->renderForm(null, $e->errors(), $input, $e->getMessage(), 422);
        }

        Session::flash('success', 'Pengguna "' . $input['username'] . '" berhasil ditambahkan.');

        return $this->redirect('/users');
    }

    public function edit(Request $request): string
    {
        $this->requireAdmin();

        $user = UserService::find($this->id($request));
        if ($user === null) {
            Response::abort(404, 'Pengguna tidak ditemukan.');
        }

        return $this->renderForm($user, [], [
            'full_name' => (string) $user['full_name'],
            'username'  => (string) $user['username'],
            'email'     => (string) $user['email'],
            'role'      => (string) $user['role'],
            'is_active' => (int) $user['is_active'],
        ]);
    }

    public function update(Request $request): string
    {
        $this->requireAdmin();

        $id = $this->id($request);
        $user = UserService::find($id);
        if ($user === null) {
            Response::abort(404, 'Pengguna tidak ditemukan.');
        }

        $input = [
            'full_name' => trim((string) $request->input('full_name', '')),
            'username'  => (string) $user['username'],
            'email'     => strtolower(trim((string) $request->input('email', ''))),
            'role'      => (string) $request->input('role', 'staff'),
            'is_active' => $request->input('is_active') ? 1 : 0,
        ];

        try {
            $validated = $this->validate($request, [
                'full_name' => 'required|label:Nama lengkap|string|min:3|max:100',
                'email'     => 'required|label:Email|email|max:150|unique:users,email,' . $id,
                'role'      => 'required|label:Role|in:admin,staff',
            ]);
        } catch (AppException $e) {
            return $this->renderForm($user, $e->errors(), $input, $e->getMessage(), 422);
        }

        try {
            UserService::update($id, [
                'full_name' => (string) $validated['full_name'],
                'email'     => (string) $validated['email'],
                'role'      => (string) $validated['role'],
                'is_active' => $input['is_active'],
            ], Auth::id());
        } catch (AppException $e) {
            return $this->renderForm($user, $e->errors(), $input, $e->getMessage(), 422);
        }

        Session::flash('success', 'Pengguna "' . $input['username'] . '" berhasil diperbarui.');

        return $this->redirect('/users');
    }

    public function toggle(Request $request): string
    {
        $this->requireAdmin();

        try {
            $active = UserService::toggleActive($this->id($request), Auth::id());
            Session::flash('success', 'Pengguna berhasil ' . ($active ? 'diaktifkan' : 'dinonaktifkan') . '.');
        } catch (AppException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('/users');
    }

    public function resetPassword(Request $request): string
    {
        $this->requireAdmin();

        $id = $this->id($request);

        try {
            $user = UserService::find($id);
            if ($user === null) {
                Response::abort(404, 'Pengguna tidak ditemukan.');
            }

            $temporary = UserService::resetPassword($id, Auth::id());

            // Ditampilkan sekali pada halaman berikutnya; hanya ada di sesi
            // sampai dibaca dan tidak pernah ditulis ke log.
            Session::set('_temp_password', [
                'username' => (string) $user['username'],
                'name'     => (string) $user['full_name'],
                'password' => $temporary,
            ]);

            Session::flash('success', 'Password pengguna "' . $user['username'] . '" berhasil direset.');
        } catch (AppException $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('/users');
    }

    /**
     * @param array<string,mixed>|null $target
     * @param array<string,string> $errors
     * @param array<string,mixed> $input
     */
    private function renderForm(?array $target, array $errors, array $input, ?string $message = null, int $status = 200): string
    {
        return Response::html(View::render('users/form', [
            'pageTitle'    => $target === null ? 'Tambah Pengguna' : 'Ubah Pengguna',
            'currentPath'  => '/users',
            'breadcrumbs'  => [
                ['label' => 'Sistem', 'url' => null],
                ['label' => 'Pengguna', 'url' => '/users'],
                ['label'      => $target === null ? 'Tambah' : 'Ubah', 'url' => null],
            ],
            'user'         => Auth::user(),
            'flashOk'      => Session::pullFlash('success'),
            'flashError'   => Session::pullFlash('error'),
            'target'       => $target,
            'errors'       => $errors,
            'input'        => $input,
            'errorMessage' => $message,
            'isSelf'       => $target !== null && Auth::id() === (int) $target['id'],
        ], 'layouts/app'), $status);
    }

    private function requireAdmin(): void
    {
        if (!Auth::isAdmin()) {
            Response::abort(403, 'Hanya administrator yang dapat mengelola pengguna.');
        }
    }

    private function id(Request $request): int
    {
        $id = (int) $request->routeParam('id', '0');
        if ($id <= 0) {
            Response::abort(404, 'Pengguna tidak ditemukan.');
        }

        return $id;
    }
}
