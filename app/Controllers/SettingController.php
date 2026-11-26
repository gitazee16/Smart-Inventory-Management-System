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
use App\Services\SettingService;

/**
 * Pengaturan aplikasi — khusus administrator.
 */
final class SettingController extends Controller
{
    public function index(Request $request): string
    {
        $this->requireAdmin();

        return $this->renderView([], null, 200);
    }

    public function update(Request $request): string
    {
        $this->requireAdmin();

        try {
            // Nama field form memakai awalan s_ karena titik pada nama field
            // tidak aman di $_POST; dipetakan kembali ke key pengaturan asli.
            $payload = [];
            foreach (SettingService::keys() as $key) {
                $payload[$key] = $request->input('s_' . str_replace('.', '__', $key), null);
            }

            $changed = SettingService::update($payload, Auth::id());
        } catch (AppException $e) {
            return $this->renderView($e->errors(), $e->getMessage(), 422);
        }

        if ($changed === []) {
            Session::flash('success', 'Tidak ada perubahan pengaturan.');
        } else {
            $labels = SettingService::labels();
            $names = array_map(static fn (string $key): string => $labels[$key] ?? $key, $changed);
            Session::flash('success', 'Pengaturan disimpan: ' . implode(', ', $names) . '.');
        }

        return $this->redirect('/settings');
    }

    /**
     * @param array<string,string> $errors
     */
    private function renderView(array $errors, ?string $message = null, int $status = 200): string
    {
        return Response::html(View::render('settings/index', [
            'pageTitle'    => 'Pengaturan',
            'currentPath'  => '/settings',
            'breadcrumbs'  => [
                ['label' => 'Sistem', 'url' => null],
                ['label' => 'Pengaturan', 'url' => null],
            ],
            'user'         => Auth::user(),
            'flashOk'      => Session::pullFlash('success'),
            'flashError'   => Session::pullFlash('error'),
            'groups'       => SettingService::grouped(),
            'errors'       => $errors,
            'errorMessage' => $message,
        ], 'layouts/app'), $status);
    }

    private function requireAdmin(): void
    {
        if (!Auth::isAdmin()) {
            Response::abort(403, 'Pengaturan hanya dapat diubah administrator.');
        }
    }
}
