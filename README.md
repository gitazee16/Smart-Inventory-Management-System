# SMARTA — Inventory Management System

**Simplify Your Stock Management** — aplikasi inventori PHP native (tanpa framework) dengan Tailwind CSS, MySQL, dan arsitektur MVC sederhana. Setiap perubahan stok dicatat pada ledger yang dapat diaudit, dengan pemisahan akses Admin/Staff, laporan, dan export.

![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white) ![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?logo=mysql&logoColor=white) ![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3.4-06B6D4?logo=tailwindcss&logoColor=white) ![Tests](https://img.shields.io/badge/tests-1037%20passing-2ea44f) ![License](https://img.shields.io/badge/license-proprietary-lightgrey)

> **Status:** seluruh 10 fase roadmap selesai dan diuji. Hasil pengujian nyata ada di [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md).

---

## Tangkapan Layar

| Login | Dashboard |
| :---: | :---: |
| ![Halaman login](docs/screenshots/login.png) | ![Dashboard](docs/screenshots/dashboard.png) |

| Master data barang | Form transaksi stok |
| :---: | :---: |
| ![Daftar barang](docs/screenshots/products.png) | ![Form transaksi](docs/screenshots/transaction-form.png) |

<p align="center">
  <img src="docs/screenshots/dashboard-mobile.png" alt="Dashboard pada layar mobile" width="280">
  <br>
  <em>Dashboard pada layar 375px — sidebar berubah menjadi drawer</em>
</p>

## Dokumentasi

Seluruh dokumen teknis tersedia di folder [`docs/`](docs/README.md), dengan urutan baca yang disarankan pada indeks tersebut.

| Dokumen | Isi |
|---|---|
| [`docs/PROJECT_PLAN.md`](docs/PROJECT_PLAN.md) | Latar belakang, ruang lingkup, kebutuhan, dan keputusan desain. |
| [`docs/DATABASE_DESIGN.md`](docs/DATABASE_DESIGN.md) | ERD, skema tabel, index, dan aturan integritas data. |
| [`docs/FEATURE_MATRIX.md`](docs/FEATURE_MATRIX.md) | Matriks fitur dan hak akses Admin/Staff per modul. |
| [`docs/IMPLEMENTATION_ROADMAP.md`](docs/IMPLEMENTATION_ROADMAP.md) | Rencana 10 fase beserta status penyelesaian. |
| [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md) | Lingkungan uji, rincian 1037 assertion, dan temuan yang diperbaiki. |
| [`docs/DEPLOYMENT_FILES.md`](docs/DEPLOYMENT_FILES.md) | Berkas yang boleh/tidak boleh dipublikasikan beserta alasan keamanannya. |

## Daftar Isi

1. [Fitur](#1-fitur)
2. [Kebutuhan sistem](#2-kebutuhan-sistem)
3. [Struktur folder](#3-struktur-folder)
4. [Instalasi di Laragon (Windows)](#4-instalasi-di-laragon-windows)
5. [Instalasi di XAMPP](#5-instalasi-di-xampp)
6. [Konfigurasi `.env`](#6-konfigurasi-env)
7. [Database](#7-database)
8. [Menjalankan aplikasi](#8-menjalankan-aplikasi)
9. [Akun demo & hak akses](#9-akun-demo--hak-akses)
10. [Alur kerja utama](#10-alur-kerja-utama)
11. [Aset frontend](#11-aset-frontend)
12. [Pengujian](#12-pengujian)
13. [Deployment shared hosting](#13-deployment-shared-hosting)
14. [Keamanan](#14-keamanan)
15. [Troubleshooting](#15-troubleshooting)
16. [Batasan & pengembangan lanjutan](#16-batasan--pengembangan-lanjutan)

---

## 1. Fitur

- **Autentikasi & sesi**: login username/email, CSRF, throttle brute force, idle timeout, ganti password, pemaksaan ganti password sementara.
- **Dashboard**: 7 kartu ringkasan, 3 grafik (pergerakan 12 bulan, distribusi kategori, tren transaksi), stok kritis, transaksi terbaru, aktivitas terbaru.
- **Master data**: kategori (CRUD, aktif/nonaktif, proteksi hapus) dan barang (CRUD, SKU unik, stok awal sebagai transaksi, filter/sort/pagination, detail + riwayat stok).
- **Transaksi stok**: barang masuk/keluar multi-item, validasi stok dengan `FOR UPDATE`, nomor dokumen, ledger `stock_before/stock_after`, reversal dengan alasan.
- **Notifikasi**: stok menipis/habis per pengguna, dedupe harian, resolve otomatis saat stok normal.
- **Laporan**: stok & transaksi dengan filter lengkap, ringkasan, pagination; export CSV/XLSX khusus Admin.
- **Pengguna & audit**: manajemen pengguna, aktivasi/nonaktif, reset password sementara, proteksi admin terakhir, log aktivitas append-only, pengaturan aplikasi.
- **Keamanan**: PDO prepared statement, escape output, middleware role + pemeriksaan ulang di controller, header keamanan, anti formula injection pada export.

## 2. Kebutuhan sistem

| Komponen | Minimum |
|---|---|
| PHP | 8.1 (disarankan 8.2/8.3) |
| Ekstensi PHP | `pdo_mysql`, `mbstring`, `zip`, `curl`, `openssl`, `fileinfo` |
| MySQL | 5.7+ / 8.0 (diuji 8.0.30) |
| Web server | Apache dengan `mod_rewrite`, atau PHP built-in server untuk development |
| Node.js | 18+ (hanya untuk build Tailwind; aset hasil build sudah disertakan) |

Tidak ada dependency Composer wajib. `vendor/` hanya berisi autoloader/aset bila ada; aplikasi memakai autoloader sendiri di `app/bootstrap.php`.

## 3. Struktur folder

```
SMARTA/
├── app/                 # bootstrap, Config, Controllers, Core, Helpers, Middleware, Services
├── database/            # migrate.php, seed.php, setup_test.php, reconcile.php, migrations/, seeders/
├── deploy/              # manifest.php + build_release.php (paket rilis)
├── docs/                # PROJECT_PLAN, DATABASE_DESIGN, FEATURE_MATRIX, ROADMAP, TEST_REPORT, DEPLOYMENT_FILES
├── public/              # document root: index.php, router.php, .htaccess, assets/
├── resources/           # views/ (PHP), css/ (sumber Tailwind), js/
├── routes/web.php       # daftar route + middleware
├── storage/             # logs, cache, exports (harus writable)
├── tests/               # uji per fase + tests/run.php
├── .env.example
├── .htaccess            # proteksi folder & rewrite ke public/
├── composer.json
├── package.json
└── tailwind.config.js
```

## 4. Instalasi di Laragon (Windows)

1. Salin proyek ke `C:\laragon\www\SMARTA`.
2. Jalankan Laragon → **Start All** (Apache + MySQL).
3. Salin konfigurasi:
   ```bash
   cp .env.example .env
   ```
   Sesuaikan `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (default Laragon: `root`, password kosong).
4. Buat database:
   ```sql
   CREATE DATABASE smarta_inventory CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
5. Jalankan migrasi dan seeder:
   ```bash
   php database/migrate.php
   php database/seed.php
   ```
6. Buka `http://localhost/SMARTA/` (root `.htaccess` mengarahkan ke `public/`).
   Bila `AllowOverride` dimatikan, buka `http://localhost/SMARTA/public/` atau buat virtual host dengan document root `C:\laragon\www\SMARTA\public`.

## 5. Instalasi di XAMPP

1. Salin proyek ke `C:\xampp\htdocs\SMARTA`.
2. Aktifkan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Pastikan `mod_rewrite` aktif dan `AllowOverride All` untuk `htdocs` (file `httpd.conf`).
4. Ikuti langkah 3–6 pada bagian Laragon.
5. Jika port 80 dipakai aplikasi lain, sesuaikan `httpd.conf` atau gunakan `php -S`.

## 6. Konfigurasi `.env`

| Variabel | Keterangan |
|---|---|
| `APP_NAME` | Nama tampilan aplikasi. |
| `APP_ENV` | `local` atau `production`. |
| `APP_DEBUG` | **`false` di production** (menyembunyikan detail error). |
| `APP_URL` | URL dasar, mis. `https://inventory.example.com`. Kosongkan untuk deteksi otomatis. |
| `APP_TIMEZONE` | Default `Asia/Jakarta`; dipakai PHP dan sesi MySQL. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Koneksi MySQL. |
| `SESSION_NAME` | Nama cookie sesi. |
| `SESSION_LIFETIME` | Menit idle sebelum sesi berakhir. |
| `SESSION_SECURE_COOKIE` | `true` bila memakai HTTPS. |
| `LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCKOUT_MINUTES` | Kebijakan throttle login. |
| `EXPORT_MAX_ROWS` | Batas baris export laporan. |

Jangan commit `.env`. Gunakan `.env.example` sebagai templat.

Untuk pengujian, gunakan file terpisah `.env.testing` (disalin dari `.env.testing.example`) dengan database berakhiran `_test`. File ini diabaikan Git dan tidak boleh dipakai di produksi.

## 7. Database

```bash
php database/migrate.php            # jalankan migrasi yang belum dieksekusi
php database/migrate.php status     # daftar migrasi
php database/migrate.php rollback   # batalkan batch terakhir
php database/seed.php               # isi data demo (hanya bila kosong)
php database/seed.php --fresh       # hapus data demo lalu isi ulang (konfirmasi "YA")
php database/setup_test.php         # buat DB uji dari .env.testing, migrasi + seed
php database/reconcile.php          # bandingkan stok dengan ledger
```

- Migrasi saat ini: **7** (termasuk `007_user_session_precision`, wajib untuk invalidasi sesi presisi mikrodetik).
- `database/smarta_inventory.sql` adalah dump skema + data demo untuk import cepat di shared hosting. **Jangan import dump ini ke produksi** karena berisi akun demo; gunakan migrasi.
- `reconcile.php` harus melaporkan **KONSISTEN**. Bila tidak, jangan lanjut memakai data tanpa investigasi.

## 8. Menjalankan aplikasi

**PHP built-in server (development):**

```bash
php -S 127.0.0.1:8099 -t public public/router.php
```

Buka `http://127.0.0.1:8099`. Gunakan loopback, jangan `0.0.0.0`, terutama di Windows.

**Apache:** arahkan document root ke folder `public/` (disarankan). Alternatif: biarkan root proyek dan andalkan `.htaccess` yang me-rewrite ke `public/`.

## 9. Akun demo & hak akses

| Username | Password | Role | Status |
|---|---|---|---|
| `admin` | `Admin123!@#` | Admin | Aktif |
| `manager` | `Manager123!@#` | Admin | Aktif |
| `staff` | `Staff123!@#` | Staff | Aktif |
| `staff2` | `Staff123!@#` | Staff | Nonaktif |

**Ganti atau hapus akun demo sebelum produksi.**

| Kapabilitas | Admin | Staff |
|---|---|---|
| Dashboard, barang/kategori (baca), riwayat & detail transaksi, laporan stok, notifikasi | ✅ | ✅ |
| Tambah/ubah/hapus barang & kategori, transaksi masuk/keluar, reversal | ✅ | ❌ |
| Laporan transaksi, export CSV/XLSX | ✅ | ❌ |
| Manajemen pengguna, reset password, log aktivitas, pengaturan | ✅ | ❌ |
| Profil sendiri & ganti password | ✅ | ✅ |

## 10. Alur kerja utama

1. **Siapkan master data**: buat kategori lalu barang. Stok awal > 0 otomatis menjadi transaksi masuk `Saldo Awal`.
2. **Catat transaksi**: menu Transaksi Stok → Barang Masuk/Keluar. Tambah beberapa baris barang; stok divalidasi ulang di server.
3. **Koreksi**: buka detail transaksi → Reversal (Admin) dengan alasan wajib minimal 10 karakter. Transaksi asli tetap ada berstatus `reversed`.
4. **Pantau**: dashboard, stok kritis, dan notifikasi memperbarui angka dari ledger.
5. **Laporkan**: menu Laporan → tab Stok/Transaksi → filter → export (Admin).
6. **Kelola akun**: Admin → Pengguna. Reset password menghasilkan password sementara 12 karakter yang **hanya tampil sekali**; pengguna dipaksa mengganti saat login.
7. **Audit**: Admin → Log Aktivitas (filter pengguna/aksi/modul/tanggal, detail IP & user agent). Tidak ada aksi ubah/hapus.
8. **Kebijakan**: Admin → Pengaturan (identitas aplikasi, notifikasi stok, kebijakan keamanan).

## 11. Aset frontend

- Sumber Tailwind: `resources/css/app.css`; konfigurasi `tailwind.config.js`.
- Build produksi:
  ```bash
  npm install
  npm run build:css
  ```
- Watch saat mengembangkan: `npm run watch:css`.
- Chart.js, Lucide, dan font Inter disajikan lokal dari `public/assets/` (tidak bergantung CDN).

## 12. Pengujian

Pengujian **tidak boleh** memakai database aplikasi. Siapkan database uji terpisah sekali saja:

```bash
cp .env.testing.example .env.testing
# sesuaikan DB_* bila perlu; DB_DATABASE wajib berakhiran _test/_testing
php database/setup_test.php
```

`setup_test.php` membuat database uji, menjalankan seluruh migrasi, dan mengisi ulang data demo. Skrip ini menolak `APP_ENV=production`, database yang tidak berakhiran `_test`/`_testing`, dan akses non-CLI.

Seluruh skrip uji memakai `.env.testing` secara default. Set `SMARTA_ENV_FILE=/path/.env.testing` hanya bila ingin memakai file environment uji lain.

```bash
# End-to-end Phase 10: menyalakan server sendiri pada port acak
php tests/run.php

# Menggunakan server yang sudah berjalan (loopback saja)
# (server harus memakai .env.testing dan database yang sama dengan CLI)
php tests/run.php --base=http://127.0.0.1:8099

# Uji per fase: default .env.testing, tanpa menyentuh database aplikasi
php tests/phase9_users.php
PHP_BIN=php bash tests/phase9_http.sh
PHP_BIN=php bash tests/phase8_http.sh

# Skrip HTTP menyalakan server loopback sementara pada port acak.
# Untuk memakai server uji yang sudah berjalan, set BASE (loopback saja):
BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase9_http.sh
```

Seluruh `tests/phase*.php` dan `tests/phase*.sh` memakai `.env.testing` secara default; skrip HTTP memakai `tests/_test_env.sh` untuk menyalakan dan mematikan server uji otomatis. `tests/run.php` dan helper menolak `APP_ENV=production`, database tanpa akhiran `_test`/`_testing`, serta `--base`/`BASE` non-loopback. Data master/transaksi uji dibersihkan di database uji; entri audit login tetap tersimpan sebagai log append-only. Database aplikasi tidak disentuh. Hasil terakhir: **1037 PASS / 0 FAIL** — rincian di [`docs/TEST_REPORT.md`](docs/TEST_REPORT.md).

## 13. Deployment shared hosting

0. Bangun paket publikasi dengan `php deploy/build_release.php`. Skrip hanya menyalin berkas aman ke `dist/smarta-release/` dan menolak `.env`, `tests/`, `docs/`, `*.sql`, `*.log`, serta `node_modules/`. Pemisahan berkas dan alasan keamanannya: [`docs/DEPLOYMENT_FILES.md`](docs/DEPLOYMENT_FILES.md).
1. **Jangan** upload `.env` contoh; buat `.env` produksi langsung di server.
2. Set:
   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://domain-anda.com
   SESSION_SECURE_COOKIE=true
   ```
3. Struktur ideal: document root domain → folder `public/`, sementara `app/`, `database/`, `storage/`, `vendor/` berada di luar web root.
   Bila hosting tidak mengizinkan mengubah document root, upload seluruh proyek dan pastikan `.htaccess` root diizinkan (`AllowOverride All`) sehingga request diarahkan ke `public/` dan folder sensitif diblokir.
4. Impor skema dengan `php database/migrate.php` (via SSH/cron) atau impor dump skema tanpa data demo. **Jangan jalankan seeder produksi.**
5. Pastikan `storage/logs`, `storage/cache`, `storage/exports` writable oleh user web server.
6. Ganti password akun demo, nonaktifkan akun yang tidak dipakai.
7. Aktifkan HTTPS dan backup database terjadwal.
8. Jangan menaruh `tests/`, `docs/`, `node_modules/`, `.env.testing`, atau file `.sql` di web root publik.

## 14. Keamanan

- Password disimpan dengan `password_hash` (bcrypt); tidak pernah plaintext atau di log.
- Semua POST memakai token CSRF; token gagal → 419.
- Query memakai PDO prepared statement (`EMULATE_PREPARES=false`).
- Output di-escape dengan `e()`; input pengguna tidak dirender mentah.
- Route admin memakai middleware `admin` **dan** pemeriksaan ulang di controller.
- Login dibatasi 5 kegagalan / 15 menit per username & IP; pesan gagal bersifat generik.
- Sesi diregenerasi saat login; reset password/nonaktif meninvalidasi sesi lain (presisi mikrodetik).
- Export CSV memberi prefix `'` pada nilai berawalan `= + - @` untuk mencegah formula injection.
- Header: CSP, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`.
- Log aktivitas tidak pernah memuat password, hash, token, atau cookie.

Risiko yang masih perlu ditangani di level operasional: HTTPS/redirect, 2FA, backup, pembatasan akses basis data, dan rotasi kredensial.

## 15. Troubleshooting

| Gejala | Penyebab umum | Solusi |
|---|---|---|
| "Tidak dapat terhubung ke database" | MySQL mati / `.env` salah | Nyalakan MySQL, periksa `DB_*`, buat database. |
| Halaman 404 di semua route | `mod_rewrite`/`AllowOverride` mati | Aktifkan modul, set `AllowOverride All`, atau pakai built-in server. |
| CSS tidak terbaca / tampilan polos | Aset belum dibuild | `npm install && npm run build:css`, pastikan `APP_URL` benar. |
| 403 saat membuka folder proyek | `.htaccess` memblokir folder sensitif | Normal; akses lewat `public/`. |
| Sesi sering berakhir | `SESSION_LIFETIME` kecil | Sesuaikan `.env`. |
| Login diblokir sementara | Throttle 5 kegagalan/15 menit | Tunggu, atau bersihkan `login_attempts` (hati-hati di produksi). |
| Export XLSX gagal | Ekstensi `zip` tidak aktif | Aktifkan `php_zip` lalu restart web server. |
| Jam laporan selisih | Timezone PHP/MySQL berbeda | Set `APP_TIMEZONE=Asia/Jakarta`, pastikan MySQL memakai offset yang sama. |
| Migrasi gagal di `007` | Versi MySQL sangat lama | Gunakan MySQL 5.7+/8.0; `DATETIME(6)` didukung. |
| "Periksa kembali isian Anda" tanpa detail | Validasi field | Lihat pesan di bawah field terkait. |
| Runner menolak: `APP_ENV=production` | Guard keselamatan uji | Jalankan dengan `.env.testing`; jangan matikan guard. |
| Runner menolak: database harus `_test` | Guard isolasi | Ubah `DB_DATABASE` di `.env.testing`, lalu `php database/setup_test.php`. |
| `Environment uji tidak ditemukan` | `.env.testing` belum ada | `cp .env.testing.example .env.testing` lalu setup. |

## 16. Batasan & pengembangan lanjutan

- Kuantitas berupa integer (belum mendukung pecahan kg/liter).
- CSV export dibentuk di memori dengan batas baris; belum streaming.
- XLSX dibuat native (OOXML + ZipArchive), belum diuji dibuka di semua versi Excel.
- Remember-me belum diimplementasikan; sesi berakhir saat browser ditutup atau idle.
- Kebijakan keamanan di `/settings` tersimpan sebagai acuan; nilai runtime login/sesi masih dari `.env`.
- Belum ada email (reset password dilakukan manual oleh Admin), 2FA, atau password history.
- Belum ada uji beban; performa diuji dengan `EXPLAIN` pada dataset kecil.
- Kandidat lanjutan: FULLTEXT search, streaming export, pecahan kuantitas, REST API, notifikasi email/WhatsApp, multi-gudang.

---

## Lisensi

Proyek ini bersifat **proprietary** (lihat `composer.json`). Tidak ada lisensi open-source yang diberikan; hubungi pemilik repositori sebelum menggunakan atau mendistribusikan kode ini.
