<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Hanya pengguna yang sudah masuk. Pada setiap request:
 * - memuat ulang pengguna dari database (role/status selalu terbaru),
 * - menolak akun yang dinonaktifkan,
 * - menolak sesi yang dibuat sebelum sessions_invalidated_at (mis. setelah
 *   reset password oleh admin),
 * - menyimpan URL tujuan agar bisa dilanjutkan setelah login.
 */
final class AuthMiddleware
{
    public function handle(Request $request): ?string
    {
        $user = Auth::refresh();

        if ($user === null) {
            return $this->toLogin($request);
        }

        if ((int) $user['is_active'] !== 1) {
            Auth::logout();
            Session::flash('error', 'Akun Anda tidak aktif. Hubungi administrator.');

            return Response::redirect(url('/login'));
        }

        $invalidatedAt = $user['sessions_invalidated_at'];
        if (is_string($invalidatedAt) && $invalidatedAt !== ''
            && self::timestamp($invalidatedAt) > Auth::loginAt()) {
            Auth::logout();
            Session::flash('error', 'Sesi Anda telah diakhiri karena perubahan keamanan akun. Silakan masuk kembali.');

            return Response::redirect(url('/login'));
        }

        // Password sementara dari administrator wajib diganti sebelum
        // pengguna bisa memakai halaman lain.
        if ((int) $user['must_change_password'] === 1) {
            $allowed = ['/profile', '/profile/password', '/logout'];

            if (!in_array($request->path(), $allowed, true)) {
                Session::flash('error', 'Password Anda masih password sementara. Ganti password terlebih dahulu.');

                return Response::redirect(url('/profile'));
            }
        }

        return null;
    }

    /**
     * Timestamp float (termasuk mikrodetik) dari DATETIME MySQL.
     */
    private static function timestamp(string $value): float
    {
        try {
            return (float) (new \DateTimeImmutable($value))->format('U.u');
        } catch (\Exception) {
            return 0.0;
        }
    }

    private function toLogin(Request $request): string
    {
        if ($request->isPost()) {
            Session::flash('error', 'Sesi Anda tidak valid. Silakan masuk kembali.');
        } elseif ($request->path() !== '/') {
            Session::set('_intended', $request->path() . $this->queryString());
        }

        return Response::redirect(url('/login'));
    }

    private function queryString(): string
    {
        $query = (string) ($_SERVER['QUERY_STRING'] ?? '');

        return $query === '' ? '' : '?' . $query;
    }
}
