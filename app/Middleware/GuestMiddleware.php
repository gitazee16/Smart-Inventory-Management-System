<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Hanya untuk tamu (halaman login). Pengguna yang sudah masuk
 * diarahkan ke beranda agar tidak login dua kali.
 */
final class GuestMiddleware
{
    public function handle(Request $request): ?string
    {
        if (Auth::check()) {
            return Response::redirect(url('/'));
        }

        return null;
    }
}
