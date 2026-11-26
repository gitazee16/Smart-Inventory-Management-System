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
 * Profil pengguna sendiri: ubah nama/email dan ganti password.
 * Tersedia untuk semua role yang sudah masuk.
 */
final class ProfileController extends Controller
{
    public function edit(Request $request): string
    {
        $user = UserService::find((int) Auth::id());
        if ($user === null) {
            Response::abort(404, 'Profil tidak ditemukan.');
        }

        return $this->render($user);
    }

    public function update(Request $request): string
    {
        $userId = (int) Auth::id();

        try {
            $validated = $this->validate($request, [
                'full_name' => 'required|label:Nama lengkap|string|min:3|max:100',
                'email'     => 'required|label:Email|email|max:150|unique:users,email,' . $userId,
            ]);
        } catch (AppException $e) {
            return $this->render(
                UserService::find($userId) ?? [],
                $e->errors(),
                'profile',
                $e->getMessage(),
                422
            );
        }

        try {
            UserService::updateProfile(
                $userId,
                (string) $validated['full_name'],
                (string) $validated['email'],
                $userId
            );
        } catch (AppException $e) {
            return $this->render(
                UserService::find($userId) ?? [],
                $e->errors(),
                'profile',
                $e->getMessage(),
                422
            );
        }

        Auth::refresh();
        Session::flash('success', 'Profil berhasil diperbarui.');

        return $this->redirect('/profile');
    }

    public function updatePassword(Request $request): string
    {
        $userId = (int) Auth::id();

        try {
            $this->validate($request, [
                'current_password' => 'required|label:Password saat ini|string|max:100',
                'password'         => 'required|label:Password baru|string|min:10|max:100|regex:/^(?=.*[A-Za-z])(?=.*\d).+$/|confirmed',
            ], [
                'password.min'       => 'Password baru minimal 10 karakter.',
                'password.regex'     => 'Password baru harus memuat huruf serta angka.',
                'password.confirmed' => 'Konfirmasi password baru tidak sama.',
            ]);

            UserService::changePassword(
                $userId,
                (string) $request->input('current_password', ''),
                (string) $request->input('password', '')
            );
        } catch (AppException $e) {
            return $this->render(
                UserService::find($userId) ?? [],
                $e->errors(),
                'password',
                $e->getMessage(),
                422
            );
        }

        // Sesi lain sudah dibatalkan oleh service; sesi ini diperbarui agar tetap aktif.
        Auth::renewSession();

        Session::flash('success', 'Password berhasil diganti. Sesi lain Anda telah diakhiri.');

        return $this->redirect('/profile');
    }

    /**
     * @param array<string,mixed> $profile
     * @param array<string,string> $errors
     */
    private function render(
        array $profile,
        array $errors = [],
        string $activeForm = 'profile',
        ?string $message = null,
        int $status = 200
    ): string {
        return Response::html(View::render('profile/index', [
            'pageTitle'    => 'Profil Saya',
            'currentPath'  => '/profile',
            'breadcrumbs'  => [
                ['label' => 'Profil Saya', 'url' => null],
            ],
            'user'         => Auth::user(),
            'flashOk'      => Session::pullFlash('success'),
            'flashError'   => Session::pullFlash('error'),
            'profile'      => $profile,
            'errors'       => $errors,
            'activeForm'   => $activeForm,
            'errorMessage' => $message,
        ], 'layouts/app'), $status);
    }
}
