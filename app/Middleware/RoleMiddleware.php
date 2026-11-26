<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\ActivityLogService;

/**
 * Otorisasi berbasis role di backend.
 * Dipakai sebagai middleware 'admin' pada route khusus administrator.
 * Akses yang ditolak dicatat ke activity log (access_denied).
 */
final class RoleMiddleware
{
    public function __construct(private string $role = 'admin')
    {
    }

    public function handle(Request $request): ?string
    {
        if (!Auth::check()) {
            return Response::redirect(url('/login'));
        }

        if (Auth::hasRole($this->role)) {
            return null;
        }

        $user = Auth::user();

        ActivityLogService::log([
            'action'      => 'access_denied',
            'module'      => 'security',
            'description' => 'Akses ditolak: ' . ($user['full_name'] ?? 'Pengguna')
                . ' (' . ($user['role'] ?? '-') . ') mencoba membuka ' . $request->method() . ' ' . $request->path()
                . ' yang hanya untuk role ' . $this->role . '.',
        ]);

        Response::abort(403, 'Anda tidak memiliki hak akses ke halaman ini.');

        return null;
    }
}
