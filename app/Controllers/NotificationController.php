<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\NotificationService;

/**
 * Halaman notifikasi + tandai dibaca (per pengguna).
 * Semua role dapat melihat dan menandai notifikasinya sendiri.
 */
final class NotificationController extends Controller
{
    public function index(Request $request): string
    {
        $userId = (int) (Auth::id() ?? 0);
        $result = NotificationService::paginate($userId, max(1, $request->integerQuery('page', 1)));

        return $this->view('notifications/index', [
            'pageTitle'   => 'Notifikasi',
            'currentPath' => '/notifications',
            'breadcrumbs' => [
                ['label' => 'Notifikasi', 'url' => null],
            ],
            'flashOk'     => Session::pullFlash('success'),
            'flashError'  => Session::pullFlash('error'),
            'pagination'  => [
                'items'    => $result['items'],
                'total'    => $result['total'],
                'page'     => $result['page'],
                'pages'    => $result['pages'],
                'per_page' => $result['per_page'],
                'path'     => '/notifications',
                'query'    => [],
            ],
            'unread'      => $result['unread'],
        ]);
    }

    public function read(Request $request): string
    {
        $id = (int) $request->routeParam('id', '0');

        if (NotificationService::markRead($id, (int) (Auth::id() ?? 0))) {
            Session::flash('success', 'Notifikasi ditandai sudah dibaca.');
        } else {
            Session::flash('error', 'Notifikasi tidak ditemukan.');
        }

        return $this->redirect('/notifications');
    }

    public function readAll(Request $request): string
    {
        $count = NotificationService::markAllRead((int) (Auth::id() ?? 0));

        Session::flash(
            'success',
            $count > 0
                ? format_number($count) . ' notifikasi ditandai sudah dibaca.'
                : 'Tidak ada notifikasi baru untuk ditandai.'
        );

        return $this->redirect('/notifications');
    }
}
