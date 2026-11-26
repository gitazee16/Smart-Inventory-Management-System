<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;

/**
 * Semua request non-GET wajib menyertakan token CSRF yang valid
 * (hidden input _token atau header X-CSRF-Token).
 * Token tidak valid → 419 dan tidak ada perubahan data.
 */
final class CsrfMiddleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request): ?string
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return null;
        }

        if (Csrf::validateRequest($request)) {
            return null;
        }

        Response::abort(419, 'Token keamanan tidak valid atau sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.');

        return null;
    }
}
