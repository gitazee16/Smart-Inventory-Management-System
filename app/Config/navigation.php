<?php

declare(strict_types=1);

/**
 * Definisi navigasi sidebar.
 * Hanya route yang BENAR-BENAR sudah diimplementasikan yang dimasukkan di sini;
 * grup/modul berikutnya ditambahkan pada fase masing-masing.
 *
 * roles  : role yang boleh melihat menu
 * match  : daftar path yang membuat menu aktif (prefix dibandingkan)
 */
return [
    [
        'label' => 'Overview',
        'items' => [
            [
                'label' => 'Dashboard',
                'route' => '/',
                'icon'  => 'layout-dashboard',
                'roles' => ['admin', 'staff'],
                'match' => ['/'],
            ],
            [
                'label' => 'Notifikasi',
                'route' => '/notifications',
                'icon'  => 'bell',
                'roles' => ['admin', 'staff'],
                'match' => ['/notifications'],
            ],
        ],
    ],
    [
        'label' => 'Inventory',
        'items' => [
            [
                'label' => 'Barang',
                'route' => '/products',
                'icon'  => 'package',
                'roles' => ['admin', 'staff'],
                'match' => ['/products'],
            ],
            [
                'label' => 'Kategori',
                'route' => '/categories',
                'icon'  => 'tags',
                'roles' => ['admin', 'staff'],
                'match' => ['/categories'],
            ],
            [
                'label' => 'Transaksi Stok',
                'route' => '/transactions',
                'icon'  => 'arrow-left-right',
                'roles' => ['admin', 'staff'],
                'match' => ['/transactions'],
            ],
        ],
    ],
    [
        'label' => 'Laporan',
        'items' => [
            [
                'label' => 'Laporan Stok & Transaksi',
                'route' => '/reports',
                'icon'  => 'file-text',
                'roles' => ['admin', 'staff'],
                'match' => ['/reports'],
            ],
        ],
    ],
    [
        'label' => 'Sistem',
        'items' => [
            [
                'label' => 'Pengguna',
                'route' => '/users',
                'icon'  => 'users',
                'roles' => ['admin'],
                'match' => ['/users'],
            ],
            [
                'label' => 'Log Aktivitas',
                'route' => '/activity-logs',
                'icon'  => 'scroll-text',
                'roles' => ['admin'],
                'match' => ['/activity-logs'],
            ],
            [
                'label' => 'Pengaturan',
                'route' => '/settings',
                'icon'  => 'settings',
                'roles' => ['admin'],
                'match' => ['/settings'],
            ],
            [
                'label' => 'Status Sistem',
                'route' => '/system/status',
                'icon'  => 'activity',
                'roles' => ['admin'],
                'match' => ['/system'],
            ],
        ],
    ],
];
