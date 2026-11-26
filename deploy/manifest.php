<?php

declare(strict_types=1);

/**
 * Manifest publikasi SMARTA Inventory — sumber kebenaran tunggal.
 *
 * "publish"     : berkas/folder yang boleh disajikan lewat HTTP.
 *                 Di server, isi folder ini menjadi document root.
 * "server"      : berkas/folder yang tetap diperlukan aplikasi, tetapi WAJIB
 *                 berada di luar document root (tidak boleh diakses HTTP).
 * "runtime_dirs": folder kosong yang harus ada dan writable oleh web server.
 * "never"       : pola yang tidak boleh pernah ikut terunggah, beserta alasannya.
 *
 * Aturan ini ditegakkan oleh deploy/build_release.php.
 */

return [
    'publish' => [
        'public/index.php',
        'public/.htaccess',
        'public/assets',
    ],

    'server' => [
        '.htaccess',              // pertahanan berlapis bila docroot tidak bisa diarahkan ke public/
        'app',
        'routes',
        'resources/views',
        'database/migrate.php',
        'database/migrations',
    ],

    'runtime_dirs' => [
        'storage/logs',
        'storage/cache',
        'storage/exports',
        'public/uploads',
    ],

    'never' => [
        '.env'                        => 'Kredensial database produksi; bocor total bila document root salah.',
        '.env.*'                      => 'Varian environment (termasuk .env.testing); berisi kredensial dan tidak dipakai produksi.',
        'tests'                       => 'Kode uji membuka koneksi DB, memuat akun demo, dan bisa dipicu lewat HTTP.',
        'docs'                        => 'Dokumen internal (arsitektur, rekap uji, rencana) memetakan titik lemah aplikasi.',
        'deploy'                      => 'Alat build rilis; bukan bagian runtime dan tidak perlu ada di server.',
        'dist'                        => 'Hasil build; jangan pernah menyalin folder rilis ke dalam dirinya sendiri.',
        '.git'                        => 'Riwayat versi memuat seluruh source dan konfigurasi lama.',
        '.freebuff'                   => 'Metadata alat pengembangan lokal, bukan bagian aplikasi.',
        'node_modules'                => 'Dependensi build front-end; tidak dipakai PHP saat runtime.',
        'package.json'                => 'Manifest npm untuk build Tailwind; hanya relevan di mesin pengembang.',
        'package-lock.json'           => 'Kunci versi npm; hanya untuk reproduksibilitas build lokal.',
        'tailwind.config.js'          => 'Konfigurasi build CSS; CSS hasil build sudah ada di public/assets/css.',
        'resources/css'               => 'Sumber Tailwind; aset yang disajikan adalah public/assets/css/app.css.',
        'public/router.php'           => 'Router khusus php -S untuk development; tidak dipakai Apache/hosting.',
        'database/seed.php'           => 'Mengisi akun demo berpassword publik dan data contoh; berbahaya bila dijalankan di produksi.',
        'database/seeders'            => 'Data demo & akun default; hanya untuk lingkungan lokal.',
        'database/setup_test.php'     => 'Dapat membuat atau mengosongkan database; khusus pengujian.',
        'database/reconcile.php'      => 'Alat operasional CLI, bukan runtime; jalankan dari checkout tepercaya.',
        'database/smarta_inventory.sql' => 'Dump skema + data demo; membocorkan struktur tabel dan akun contoh.',
        '*.sql'                       => 'Dump database memuat skema dan data; jangan pernah masuk web root.',
        '*.log'                       => 'Log memuat path server, pesan error, dan data pengguna.',
        'vendor'                      => 'Tidak dipakai: aplikasi memakai autoloader sendiri di app/bootstrap.php.',
    ],
];
