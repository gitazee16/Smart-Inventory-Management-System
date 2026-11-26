<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\ActivityLogService;
use App\Services\SettingService;

/**
 * Login & logout. Verifikasi kredensial, throttle, dan pencatatan
 * aktivitas ditangani Auth::attempt().
 */
final class AuthController extends Controller
{
    public function showLogin(Request $request): string
    {
        return $this->renderLogin(null, '', 200);
    }

    public function login(Request $request): string
    {
        $validator = Validator::make($request->all(), [
            'identifier' => 'required|string|min:3|max:150',
            'password'   => 'required|string|max:255',
        ], [
            'identifier' => 'Username atau email wajib diisi (minimal 3 karakter).',
            'password'   => 'Password wajib diisi.',
        ]);

        if ($validator->fails()) {
            $errors = $validator->errors();

            return $this->renderLogin((string) reset($errors), (string) $request->input('identifier', ''), 422);
        }

        $result = Auth::attempt(
            (string) $request->input('identifier', ''),
            (string) $request->input('password', ''),
            $request->ip()
        );

        if ($result['status'] === 'ok') {
            $intended = Session::pull('_intended');
            $target = is_string($intended) && $intended !== '' && !str_starts_with($intended, '/login')
                ? $intended
                : '/';

            return $this->redirect($target);
        }

        if ($result['status'] === 'blocked') {
            $minutes = (int) ceil($result['retry_after'] / 60);
            if (!headers_sent()) {
                header('Retry-After: ' . (int) $result['retry_after']);
            }

            return $this->renderLogin(
                'Terlalu banyak percobaan masuk. Coba lagi dalam ' . max(1, $minutes) . ' menit.',
                (string) $request->input('identifier', ''),
                429
            );
        }

        if ($result['status'] === 'inactive') {
            return $this->renderLogin(
                'Akun Anda tidak aktif. Hubungi administrator.',
                (string) $request->input('identifier', ''),
                403
            );
        }

        $message = 'Username/email atau password salah.';
        if ($result['attempts_left'] > 0 && $result['attempts_left'] <= 2) {
            $message .= ' Sisa ' . $result['attempts_left'] . ' percobaan sebelum akun diblokir sementara.';
        }

        return $this->renderLogin($message, (string) $request->input('identifier', ''), 422);
    }

    public function logout(Request $request): string
    {
        $user = Auth::user();

        ActivityLogService::log([
            'action'      => 'logout',
            'module'      => 'auth',
            'description' => (string) ($user['full_name'] ?? 'Pengguna') . ' keluar dari aplikasi.',
            'entity_type' => 'user',
            'entity_id'   => (int) ($user['id'] ?? 0),
        ]);

        Auth::logout();
        Session::flash('success', 'Anda telah keluar dari aplikasi.');

        return $this->redirect('/login');
    }

    private function renderLogin(?string $error, string $identifier, int $status): string
    {
        return Response::html(View::render('auth/login', [
            'pageTitle'  => 'Masuk',
            'appName'    => (string) SettingService::get('app.name', (string) config('app.name')),
            'tagline'    => (string) config('app.tagline'),
            'error'      => $error,
            'identifier' => $identifier,
            'flashError' => Session::pullFlash('error'),
            'flashOk'    => Session::pullFlash('success'),
        ], 'layouts/blank'), $status);
    }
}
