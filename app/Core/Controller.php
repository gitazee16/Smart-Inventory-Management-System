<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Base controller: helper render, redirect, JSON, dan validasi.
 */
abstract class Controller
{
    /**
     * @param array<string,mixed> $data
     */
    protected function view(string $view, array $data = [], string $layout = 'layouts/app'): string
    {
        // Variabel yang selalu dibutuhkan layout aplikasi.
        $user = Auth::user();
        $data += [
            'user'        => $user,
            'currentPath' => $data['currentPath'] ?? '/',
            'breadcrumbs' => $data['breadcrumbs'] ?? [],
        ];

        return Response::html(View::render($view, $data, $layout));
    }

    /**
     * @param array<string,mixed> $data
     */
    protected function json(array $data, int $status = 200): string
    {
        return Response::json($data, $status);
    }

    protected function redirect(string $path, int $status = 302): string
    {
        return Response::redirect(url($path), $status);
    }

    protected function back(string $fallback = '/'): string
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $sameHost = $referer !== '' && parse_url($referer, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '');

        return Response::redirect($sameHost ? $referer : url($fallback));
    }

    /**
     * Validasi input. Mengembalikan data bersih atau melempar AppException
     * berisi pesan error per field.
     *
     * @param array<string,string> $rules
     * @param array<string,mixed> $messages
     * @return array<string,mixed>
     */
    protected function validate(Request $request, array $rules, array $messages = []): array
    {
        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            throw new AppException('Periksa kembali isian Anda.', $validator->errors());
        }

        return $validator->validated();
    }

    protected function requirePost(Request $request): void
    {
        if (!$request->isPost()) {
            Response::abort(405, 'Metode HTTP tidak diizinkan untuk halaman ini.');
        }
    }
}
