# SMARTA INVENTORY MANAGEMENT SYSTEM — PROJECT PLAN

> **Simplify Your Stock Management**
> Dokumen ini adalah hasil **PHASE 1: PROJECT PLANNING**. Belum ada kode aplikasi yang ditulis.
> Status: **menunggu persetujuan** sebelum masuk PHASE 2 (Foundation & Database).

---

## 1. Ringkasan Proyek

| Item | Keterangan |
|---|---|
| Nama aplikasi | SMARTA Inventory Management System |
| Tagline | Simplify Your Stock Management |
| Jenis | Aplikasi web manajemen inventaris (portfolio project) |
| Arsitektur | PHP Native 8.2+, pola MVC berlapis + front controller |
| Database | MySQL 8 (`smarta_inventory`), InnoDB, foreign key, index |
| Frontend | HTML5, Tailwind CSS, JavaScript ES6, Chart.js, Lucide Icons |
| Auth | Session-based, 2 role (Admin, Staff), RBAC di backend |
| Export | CSV (PHP native) + XLSX (PhpSpreadsheet via Composer) |
| Target runtime | Laragon / XAMPP di lokal, kemudian shared hosting (cPanel) |

### Tujuan
1. Aplikasi inventory yang **benar-benar berfungsi**, bukan mockup.
2. Business logic stok konsisten dan dapat direkonsiliasi (stock ledger).
3. Keamanan berlapis: CSRF, prepared statement, RBAC backend, brute-force throttle, audit trail.
4. Tampilan sekelas SaaS komersial: sidebar, card-based, charts, responsive.
5. Mudah dipelajari & dikembangkan developer pemula (kode eksplisit, tanpa "magic").

### Non-goals (tidak dikerjakan kecuali diminta)
- Multi-warehouse / multi-cabang, multi-currency, barcode scanner hardware.
- Self-service "forgot password" via email (butuh mail server; diganti reset oleh Admin).
- REST API publik / mobile app. Endpoint AJAX hanya internal (session + CSRF).
- Approval workflow transaksi bertingkat.

---

## 2. Temuan Lingkungan (hasil pemeriksaan folder kerja)

Folder kerja: `C:\laragon\www\SMARTA` (kosong, hanya `.freebuff/`).

| Komponen | Terdeteksi | Catatan |
|---|---|---|
| Web server | Laragon — Apache `httpd-2.4.54-win64-VS16` | Bukan XAMPP, tetapi ekuivalen. README akan memuat instruksi XAMPP **dan** Laragon. |
| PHP | `C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64` | **PHP 8.1.10**, sedangkan spesifikasi meminta 8.2+. Lihat risiko R1. |
| Ekstensi PHP (CLI PATH) | `pdo_mysql`, `mbstring`, `zip`, `gd`, `intl`, `openssl`, `fileinfo`, `xml*` | Cukup untuk PhpSpreadsheet. Perlu diverifikasi ulang pada PHP Laragon di Phase 2. |
| MySQL | `C:\laragon\bin\mysql\mysql-8.0.30-winx64` | Service **belum berjalan** (port 3306 tidak listening). Harus dinyalakan via Laragon saat Phase 2. |
| Composer | `C:\laragon\bin\composer\composer.phar` | Belum di PATH; dipanggil sebagai `php composer.phar`. |
| Node.js | v24.18.0 | Dipakai hanya untuk build Tailwind CSS (output di-commit, bukan runtime). |
| Git | 2.56.0 | Untuk versioning proyek. |

> Tidak ada `AGENTS.md`/`CLAUDE.md` di folder ini, sehingga konvensi mengikuti dokumen ini.

---

## 3. Keputusan Arsitektur

### 3.1 Pola aplikasi
Front controller tunggal (`public/index.php`) → bootstrap → Router → Middleware chain → Controller → Service → Model (PDO) → View.

```
Request ──► public/index.php
              │  (load .env, timezone, error handler, session)
              ▼
           Core\Router  ── match route ──► Middleware (Auth / Guest / Role / Csrf)
              │                                   │
              │                                   ▼
              │                            Controller  ──► Service ──► Model ──► MySQL (PDO)
              │                                   │
              ▼                                   ▼
        Response (HTML view | JSON | File download)
```

**Aturan lapisan (wajib, menjadi bahan review di setiap fase):**
- **Controller**: validasi request, otorisasi, panggil service/model, pilih view/JSON. Maksimum ±200 baris per file; tanpa SQL langsung.
- **Service**: business logic (stok, laporan, export, log). Semua perubahan stok **hanya** lewat `StockService`.
- **Model**: query PDO prepared statement per entitas; tanpa logic UI.
- **View**: presentasi saja, escape output dengan helper `e()`. Tanpa query database.
- **Core**: infrastruktur reusable (DB, Auth, Router, Validator, Csrf, Response, View, Session).

### 3.2 Routing
- Clean URL: `/products`, `/products/12/edit`.
- `.htaccess` di `public/` untuk rewrite ke `index.php`.
- Nama route → array `method`, `path` (dengan placeholder `{id}`), `handler`, `middleware`.
- 404 dan 405 ditangani Router; error 500 ditangani global handler (detail hanya ke `storage/logs`).

### 3.3 Document root
Dua opsi, keduanya didukung (dijelaskan di README):
1. **Rekomendasi:** virtual host Laragon `smarta.test` dengan document root `C:\laragon\www\SMARTA\public`.
2. Fallback tanpa vhost: `.htaccess` di root proyek yang me-rewrite semua request ke `public/`, **plus** `.htaccess` deny di `app/`, `database/`, `storage/`, `routes/`, `vendor/`, `docs/`. Folder `public/` tetap menjadi satu-satunya entry point.

### 3.4 Konfigurasi & environment
- `.env` (tidak di-commit) + `.env.example` (di-commit). Loader `.env` buatan sendiri (±40 baris, tanpa dependency).
- Kunci konfigurasi: `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_TIMEZONE=Asia/Jakarta`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `SESSION_LIFETIME`, `SESSION_SECURE_COOKIE`, `LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCKOUT_MINUTES`, `EXPORT_MAX_ROWS`.
- Tidak ada kredensial hardcoded. `APP_DEBUG=false` pada production → pesan error generik + error log.

### 3.5 Tailwind & aset frontend
- Tailwind dibangun dengan **Tailwind CLI** (Node sudah tersedia) menjadi `public/assets/css/app.css` dan **di-commit**, sehingga aplikasi tetap jalan di shared hosting tanpa Node/build.
- Chart.js & Lucide di-*download* ke `public/assets/vendor/` (bukan CDN) agar tidak bergantung internet/ pihak ketiga dan tetap ringan.
- Design token (warna brand) didefinisikan di `tailwind.config.js` → konsisten dengan palet di bagian 4.

### 3.6 Timezone & format
- `date_default_timezone_set('Asia/Jakarta')` saat bootstrap.
- Koneksi MySQL: `SET time_zone = '+07:00'` setelah connect (Asia/Jakarta tanpa DST).
- Simpan DATETIME di zona lokal (bukan UTC) sesuai aturan #14 spesifikasi.
- Tampilan tanggal: `24 Nov 2026 14:05` (helper `format_datetime()`); angka: `1.234` / `Rp 12.500,00`.

---

## 4. Branding & Design System

### 4.1 Palet (design token Tailwind)

| Token | Hex | Pemakaian |
|---|---|---|
| `brand` | `#2563EB` | tombol primer, active menu, link, chart utama |
| `brand-dark` | `#1D4ED8` | hover tombol primer |
| `bg` | `#F8FAFC` | latar aplikasi |
| `surface` | `#FFFFFF` | card, sidebar, modal |
| `ink` | `#0F172A` | judul, teks utama |
| `muted` | `#64748B` | label, teks sekunder |
| `line` | `#E2E8F0` | border, divider, tabel |
| `success` | `#16A34A` | stok in, badge aman |
| `warning` | `#F59E0B` | low stock |
| `danger` | `#DC2626` | out of stock, barang keluar, hapus |
| `info` | `#0EA5E9` | info, adjustment |

### 4.2 Prinsip UI
- Sidebar 260px (fixed, collapsible di < 1024px menjadi drawer + overlay), topbar 64px sticky.
- Card radius `rounded-xl`, shadow halus (`shadow-sm`), border `line`, padding 20–24px.
- Tipografi: Inter (self-host, fallback system-ui). Skala 12/13/14/16/20/24/30.
- Tabel: header sticky, zebra halus, badge status, kolom aksi ikon + tooltip, pagination server-side.
- Feedback: toast (sukses/error/info) di kanan atas, modal konfirmasi untuk aksi destruktif, skeleton loading untuk tabel AJAX, empty state bergambar ikon + CTA.
- Semua halaman memakai `overflow-x-hidden` pada wrapper dan tabel di dalam `overflow-x-auto` → tidak ada horizontal overflow di mobile.
- Aksesibilitas dasar: label form terhubung `for`, `aria-*` pada modal/dropdown, focus ring terlihat, kontras AA.

### 4.3 Komponen reusable (`resources/views/components/`)
`breadcrumb`, `page-header`, `stat-card`, `badge`, `button`, `input`, `select`, `textarea`, `modal`, `confirm-dialog`, `toast`, `pagination`, `empty-state`, `table-toolbar`, `flash-messages`, `chart-card`, `avatar`, `dropdown`.

---

## 5. Struktur Folder Final

```
SMARTA/
├── app/
│   ├── Config/{app.php, database.php}
│   ├── Core/{Database.php, Router.php, Controller.php, Model.php, Auth.php,
│   │          Validator.php, Csrf.php, Session.php, Response.php, View.php,
│   │          Request.php, Env.php, Logger.php}
│   ├── Middleware/{AuthMiddleware.php, GuestMiddleware.php, RoleMiddleware.php,
│   │               CsrfMiddleware.php}
│   ├── Models/{User.php, Category.php, Product.php, StockTransaction.php,
│   │           StockTransactionItem.php, ActivityLog.php, Notification.php,
│   │           Setting.php, LoginAttempt.php}
│   ├── Services/{StockService.php, ReportService.php, ExportService.php,
│   │            ActivityLogService.php, NotificationService.php,
│   │            DashboardService.php, UserService.php}
│   ├── Controllers/{AuthController.php, DashboardController.php, ProductController.php,
│   │                CategoryController.php, StockInController.php, StockOutController.php,
│   │                TransactionController.php, ReportController.php, UserController.php,
│   │                ActivityLogController.php, NotificationController.php,
│   │                ProfileController.php, SettingController.php, SetupController.php (CLI)}
│   ├── Helpers/{functions.php, format.php}
│   └── bootstrap.php
├── resources/
│   ├── views/{layouts, components, auth, dashboard, products, categories,
│   │           stock-in, stock-out, transactions, reports, users,
│   │           activity-logs, notifications, settings, profile, errors, setup}
│   ├── css/{input.css}
│   └── js/{app.js, charts.js, products.js, transactions.js, notifications.js,
│           form-validation.js, table-ajax.js}
├── database/
│   ├── migrations/{001_create_users.php … 011_create_settings.php}
│   ├── seeders/{DatabaseSeeder.php, UserSeeder.php, CategorySeeder.php,
│   │            ProductSeeder.php, StockTransactionSeeder.php}
│   ├── migrate.php          (CLI: migrate / status / rollback)
│   ├── seed.php             (CLI: db:seed)
│   ├── reconcile.php        (CLI: cek saldo stok vs ledger)
│   └── smarta_inventory.sql (dump skema final, sumber kebenaran untuk shared hosting)
├── public/
│   ├── index.php
│   ├── .htaccess
│   └── assets/{css, js, images, vendor}
├── routes/web.php
├── storage/{logs, cache, exports}
├── tests/{...}
├── docs/{PROJECT_PLAN.md, DATABASE_DESIGN.md, FEATURE_MATRIX.md, IMPLEMENTATION_ROADMAP.md}
├── .env.example
├── .gitignore
├── composer.json
├── package.json
├── tailwind.config.js
└── README.md
```

`storage/exports` dipakai untuk file XLSX sementara (dihapus setelah dikirim) agar tidak menumpuk.

---

## 6. Daftar Halaman

| # | Halaman | Path | Role | Inti |
|---|---|---|---|---|
| 1 | Login | `/login` | guest | form login, show/hide password |
| 2 | Dashboard | `/` | admin, staff | 7 stat card, 3 chart, recent trx, low stock, top items |
| 3 | Data Barang | `/products` | admin, staff | list, search, filter, sort, pagination |
| 4 | Detail Barang | `/products/{id}` | admin, staff | info, status stok, riwayat pergerakan |
| 5 | Tambah Barang | `/products/create` | admin | form + stok awal |
| 6 | Edit Barang | `/products/{id}/edit` | admin | edit master, stok read-only |
| 7 | Kategori | `/categories` | admin, staff (read) | list + CRUD (admin) |
| 8 | Barang Masuk | `/stock-in` | admin, staff | form multi-item + daftar transaksi masuk |
| 9 | Barang Keluar | `/stock-out` | admin, staff | form multi-item dengan validasi stok |
| 10 | Riwayat Transaksi | `/transactions` | admin, staff | filter lengkap, badge jenis |
| 11 | Detail Transaksi | `/transactions/{id}` | admin, staff | header, item, reversal (admin) |
| 12 | Stok Menipis | `/inventory/low-stock` | admin, staff | daftar low + out of stock |
| 13 | Laporan Stok | `/reports/stock` | admin, staff (read) | ringkasan + tabel + export (admin) |
| 14 | Laporan Transaksi | `/reports/transactions` | admin | filter periode + export |
| 15 | Log Aktivitas | `/activity-logs` | admin | append-only, filter, detail |
| 16 | Manajemen Pengguna | `/users` | admin | CRUD, aktivasi, reset password |
| 17 | Pengaturan | `/settings` | admin | profil aplikasi, kebijakan stok, keamanan |
| 18 | Profil Saya | `/profile` | admin, staff | data diri, ganti password |
| 19 | Notifikasi | `/notifications` | admin, staff | feed notifikasi + tandai dibaca |
| 20 | Error 403/404/419/500 | `errors/*` | semua | halaman error konsisten |

---

## 7. Route Mapping (ringkas)

Detail lengkap + matriks akses ada di `docs/FEATURE_MATRIX.md`. Bentuk: `METHOD path → Controller@action`.

**Auth & profil**
```
GET  /login                  AuthController@showLogin          [guest]
POST /login                  AuthController@login              [guest, csrf, throttle]
POST /logout                 AuthController@logout             [auth, csrf]
GET  /profile                ProfileController@edit            [auth]
POST /profile                ProfileController@update          [auth, csrf]
POST /profile/password       ProfileController@updatePassword  [auth, csrf]
```

**Dashboard & notifikasi**
```
GET  /                                   DashboardController@index      [auth]
GET  /api/dashboard/charts               DashboardController@charts     [auth]
GET  /api/notifications                  NotificationController@feed    [auth]
POST /api/notifications/{id}/read        NotificationController@markRead[auth, csrf]
POST /api/notifications/read-all         NotificationController@readAll [auth, csrf]
GET  /notifications                      NotificationController@index   [auth]
```

**Master data**
```
GET  /products                ProductController@index            [auth]
GET  /products/create         ProductController@create           [admin]
POST /products                ProductController@store            [admin, csrf]
GET  /products/{id}           ProductController@show             [auth]
GET  /products/{id}/edit      ProductController@edit             [admin]
POST /products/{id}           ProductController@update           [admin, csrf]
POST /products/{id}/toggle    ProductController@toggleActive     [admin, csrf]
POST /products/{id}/delete    ProductController@destroy          [admin, csrf]  (hanya jika tanpa transaksi)
GET  /api/products/search     ProductController@search           [auth]        (autocomplete)
GET  /categories              CategoryController@index           [auth]
POST /categories              CategoryController@store           [admin, csrf]
POST /categories/{id}         CategoryController@update          [admin, csrf]
POST /categories/{id}/toggle  CategoryController@toggleActive    [admin, csrf]
POST /categories/{id}/delete  CategoryController@destroy         [admin, csrf]  (hanya jika tak dipakai)
```

**Transaksi stok**
```
GET  /stock-in                StockInController@index            [auth]
POST /stock-in                StockInController@store            [auth, csrf]
GET  /stock-out               StockOutController@index           [auth]
POST /stock-out               StockOutController@store           [auth, csrf]
GET  /transactions            TransactionController@index        [auth]
GET  /transactions/{id}       TransactionController@show         [auth]
POST /transactions/{id}/reverse TransactionController@reverse    [admin, csrf]
GET  /inventory/low-stock     ProductController@lowStock         [auth]
```

**Laporan & export**
```
GET  /reports/stock                          ReportController@stock          [auth]
GET  /reports/stock/export                   ReportController@exportStock    [admin]
GET  /reports/transactions                   ReportController@transactions   [admin]
GET  /reports/transactions/export            ReportController@exportTrx      [admin]
```
`?format=csv|xlsx` pada endpoint export; filter identik dengan halaman laporan.

**Sistem**
```
GET  /activity-logs           ActivityLogController@index        [admin]
GET  /activity-logs/{id}      ActivityLogController@show         [admin]
GET  /users                   UserController@index               [admin]
GET  /users/create            UserController@create              [admin]
POST /users                   UserController@store               [admin, csrf]
GET  /users/{id}              UserController@show                [admin]
POST /users/{id}              UserController@update              [admin, csrf]
POST /users/{id}/toggle       UserController@toggleActive        [admin, csrf]
POST /users/{id}/reset-password UserController@resetPassword     [admin, csrf]
GET  /settings                SettingController@index            [admin]
POST /settings                SettingController@update           [admin, csrf]
```

**CLI (tidak punya route HTTP)**: `php database/migrate.php`, `php database/seed.php`, `php database/reconcile.php`.

---

## 8. Business Logic: Analisis & Rekomendasi

Bagian ini menjawab permintaan "periksa apakah ada business logic yang belum lengkap atau berpotensi menyebabkan inkonsistensi stok".

### 8.1 [Rekomendasi utama] Sumber kebenaran stok: ledger, bukan `products.stock_qty`
`products.stock_qty` diperlakukan sebagai **cache** yang di-update atomik bersama baris ledger `stock_transaction_items`. Saldo yang benar = `SUM(qty_change)` per produk. Rekonsiliasi (CLI + laporan) membandingkan keduanya dan melaporkan selisih. Stok tidak punya kolom yang bisa diedit dari form barang mana pun.

### 8.2 [Gap] Saldo awal (opening balance)
Spesifikasi menyebut stok awal dicatat sebagai transaksi. Rekomendasi konkret: saat produk dibuat dengan `initial_stock > 0`, sistem otomatis membuat transaksi `type = 'in'` dengan `source = 'Saldo Awal'`, nomor `IN-...`, lalu menautkannya di `products.opening_transaction_id`. Jika `initial_stock = 0`, tidak ada transaksi (stok 0 sudah konsisten). Dengan cara ini ledger selalu = stok.

### 8.3 [Gap] Semantik reversal
- Reversal **tidak** mengubah/menghapus transaksi asli. Ia membuat transaksi baru `type = 'reversal'` dengan item berlawanan arah dan `reversal_of_id = id asli`.
- Transaksi asli diubah `status` menjadi `reversed`. **Tidak ada update pada angka stok selain lewat transaksi reversal.**
- `UNIQUE(reversal_of_id)` mencegah reversal ganda. Reversal dari transaksi reversal ditolak.
- Reversal hanya untuk Admin, wajib alasan (≥10 karakter), dan otomatis tercatat di activity log.
- Reversal mengembalikan/mengurangi stok; jika reversal transaksi **masuk** akan mengurangi stok, maka validasi stok cukup dilakukan seperti transaksi keluar (tidak boleh negatif).

### 8.4 [Gap] Race condition
- Semua baris produk yang terlibat di-`SELECT ... FOR UPDATE` **dalam urutan `id ASC`** (mencegah deadlock), lalu divalidasi, lalu di-update.
- `products.stock_qty` diberi `CHECK (stock_qty >= 0)` sebagai jaring pengaman terakhir.
- Satu request = satu `BEGIN … COMMIT`; kegagalan apa pun → `ROLLBACK` + pesan error.
- Transaksi memakai `SELECT ... FOR UPDATE` juga untuk header nomor dokumen (sequence) agar nomor unik.

### 8.5 [Gap] Nomor transaksi
Format: `IN-YYYYMMDD-0001`, `OUT-…`, `ADJ-…`, `REV-…`. Sequence dihitung per prefix+tanggal di dalam DB transaction, dengan `UNIQUE(trx_number)` dan retry maksimal 3× bila bentrok. Zona waktu Asia/Jakarta.

### 8.6 [Gap] Barang ganda dalam satu transaksi
Satu produk tidak boleh muncul dua kali dalam satu dokumen. Ditolak di validasi dengan pesan jelas (bukan digabung diam-diam) agar user sadar. Maksimum 50 baris per dokumen, qty 1..1.000.000 per baris.

### 8.7 [Gap] Kuantitas pecahan
Spesifikasi meminta integer untuk kuantitas, tetapi satuan seperti "kg" berpotensi pecahan. **Keputusan:** kuantitas integer (sesuai spesifikasi), satuan dibatasi satuan bulat (pcs, box, rim, unit, pak, roll). Jika nanti perlu pecahan, migrasi ke `DECIMAL(15,3)` — dicatat sebagai backlog, bukan dikerjakan sekarang.

### 8.8 [Gap] Definisi low stock
- `stock_qty = 0` → **Out of Stock**.
- `0 < stock_qty <= min_stock` → **Low Stock**.
- `min_stock = 0` → hanya Out of Stock yang mungkin muncul (bukan low stock abadi).
- Hanya produk **aktif** yang masuk daftar/notifikasi. Produk nonaktif dikecualikan dari statistik dashboard? **Rekomendasi:** statistik total & low stock hanya menghitung produk aktif; total stok keseluruhan tetap menjumlahkan semua produk aktif (barang nonaktif bukan persediaan operasional).

### 8.9 [Gap] Notifikasi: read-state per user
`notifications` adalah feed event (dibuat oleh `NotificationService` saat transaksi membuat stok ≤ min). Agar "sudah dibaca" tidak global, ditambahkan tabel `notification_reads (notification_id, user_id)`. Notifikasi low stock dibuat **idempoten per produk per hari** (`UNIQUE(dedupe_key)`) agar tidak membanjiri feed. Saat stok kembali di atas minimum, notifikasi low stock produk tsb. ditandai `resolved_at`.

### 8.10 [Gap] Transaksi yang memengaruhi stok produk nonaktif
Barang nonaktif tidak boleh dipilih pada transaksi baru, **tetapi** reversal transaksi lama untuk produk yang sudah nonaktif harus tetap bisa (jika tidak, stok terkunci). Rekomendasi: validasi "produk aktif" hanya untuk transaksi `in`/`out`; reversal mengizinkan produk nonaktif.

### 8.11 [Gap] Hapus produk vs jejak audit
Produk dengan transaksi → hard delete ditolak (FK `RESTRICT` + cek eksplisit), hanya boleh dinonaktifkan. Produk tanpa transaksi apa pun boleh dihapus permanen oleh Admin (dengan konfirmasi). SKU tetap `UNIQUE` global, termasuk produk nonaktif — produk nonaktif bisa diaktifkan kembali.

### 8.12 [Gap] Kategori
- `UNIQUE(name)` dengan collation `utf8mb4_unicode_ci` → "ATK" dan "atk" dianggap duplikat (case-insensitive).
- Kategori yang dipakai produk (aktif maupun nonaktif) tidak bisa dihapus → hanya nonaktif.
- Kategori nonaktif tidak muncul di dropdown barang baru, tetapi tetap tampil di filter (agar data lama bisa difilter) dan tetap valid sebagai referensi produk lama.

### 8.13 [Gap] Password reset
Tidak ada mail server → reset oleh Admin menghasilkan **password sementara acak** (12 karakter, ditampilkan sekali di modal, tidak pernah disimpan plaintext, tidak masuk log), `must_change_password = 1`, dan user dipaksa mengganti password saat login berikutnya. Semua sesi user tersebut di-invalidasi (`sessions_invalidated_at`).

### 8.14 [Gap] Login terakhir admin aktif
Admin tidak boleh menonaktifkan/menurunkan role dirinya sendiri. Menonaktifkan admin lain ditolak jika akan menyisakan **0 admin aktif** (dicek dalam transaction + `FOR UPDATE` pada baris user).

### 8.15 [Gap] Staff & laporan/riwayat
Spesifikasi ambigu ("sesuai kebijakan akses", "riwayat yang diizinkan"). **Usulan default:**
- Staff: dashboard, barang, kategori (read), transaksi in/out, riwayat transaksi (read-only, semua transaksi), low stock, laporan stok (read, **tanpa** tombol export), profil.
- Admin: semua + laporan transaksi, export, log aktivitas, user, settings, reversal.
Semua keputusan ini bisa diubah — lihat daftar keputusan di bagian 11.

### 8.16 [Gap] Export tidak boleh terpotong pagination
Export memakai query terpisah tanpa `LIMIT/OFFSET` (mengikuti filter yang sama), dibatasi `EXPORT_MAX_ROWS` (default 50.000) dengan pesan jelas bila melebihi. CSV di-stream langsung ke output; XLSX memakai PhpSpreadsheet lalu dikirim tanpa menyimpan permanen.

### 8.17 Keamanan tambahan yang akan diterapkan
- **CSRF**: token per session, `hash_equals`, valid pada semua POST (termasuk login) dan request AJAX (`X-CSRF-Token`).
- **Session**: `session_regenerate_id(true)` setelah login, cookie `HttpOnly`, `SameSite=Lax`, `Secure` otomatis saat HTTPS, idle timeout 30 menit + absolute 8 jam, pesan "sesi berakhir" saat 419.
- **Brute force**: tabel `login_attempts`; ≥5 kegagalan per username **atau** per IP dalam 15 menit → blokir 15 menit dengan pesan generik. Pesan login gagal selalu sama ("Username/email atau password salah") agar tidak membocorkan keberadaan akun.
- **Headers**: `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, CSP dasar (self + inline style/script terbatas karena Chart.js config inline → CSP dengan nonce).
- **Upload**: tidak ada fitur upload di scope; folder `public/uploads` tetap disertakan `.htaccess` pemutus eksekusi PHP untuk masa depan.
- **Formula injection export**: nilai yang diawali `= + - @ \t \r` diberi prefix `'` pada CSV dan diperlakukan sebagai string pada XLSX.

---

## 9. Risiko Teknis

| ID | Risiko | Dampak | Mitigasi |
|---|---|---|---|
| R1 | PHP di mesin ini **8.1.10**, spesifikasi minta 8.2+ | Sintaks 8.2 (readonly class, DNF type) gagal | Kode ditulis kompatibel 8.1 **dan** 8.2 (`declare(strict_types=1)`, typed properties, enum, tanpa fitur khusus 8.2). Rekomendasi: pasang PHP 8.2 di Laragon. `composer.json` `"php": ">=8.1"`. **Butuh keputusan Anda** (D1). |
| R2 | MySQL service belum aktif | Phase 2 tidak bisa uji koneksi | Nyalakan MySQL Laragon sebelum Phase 2. Saya akan cek koneksi nyata sebelum lanjut. |
| R3 | PhpSpreadsheet butuh Composer + internet | Install bisa gagal | Pasang di Phase 8; CSV native tidak bergantung padanya. Fallback: XLSX via minimal writer bila Composer tidak tersedia (hanya bila terpaksa, dengan izin). |
| R4 | Docroot salah → folder `app/`, `.env` terekspos | Kebocoran kredensial | `.htaccess` deny di semua folder sensitif + `.env` di luar `public` + instruksi vhost di README. |
| R5 | Race condition stok | Stok negatif / tidak sinkron | `FOR UPDATE` berurutan, CHECK constraint, uji konkurensi di Phase 6. |
| R6 | Timezone ganda (PHP vs MySQL) | Selisih jam 7 jam pada laporan | Set keduanya di bootstrap, uji di Phase 2. |
| R7 | CDN Chart.js/Lucide/Tailwind | Aplikasi rusak offline & di shared hosting tanpa internet | Semua aset di-vendor lokal; Tailwind di-build dan di-commit. |
| R8 | Nomor transaksi bentrok pada konkurensi | Gagal simpan | Sequence dalam transaction + UNIQUE + retry terbatas. |
| R9 | Export besar memori habis | 500 | Streaming CSV, `EXPORT_MAX_ROWS`, XLSX dengan `setReadDataOnly`/cell caching sederhana. |
| R10 | Scope sangat besar untuk satu sesi | Kualitas turun / setengah jadi | Roadmap 10 fase dengan gate persetujuan dan uji per fase (bagian 10). |

---

## 10. Roadmap (ringkas)

Rincian deliverable, kriteria lulus, dan skenario uji per fase ada di `docs/IMPLEMENTATION_ROADMAP.md`.

| Fase | Fokus | Hasil yang bisa Anda lihat |
|---|---|---|
| 1 | Planning (dokumen ini) | 4 dokumen, menunggu approval |
| 2 | Foundation & DB | Struktur folder, .env, Router, PDO, migrasi 11 tabel, seeder, koneksi teruji |
| 3 | Auth & RBAC | Login/logout, session, CSRF, middleware role, uji akses Admin vs Staff |
| 4 | UI Foundation | Layout, sidebar, navbar, komponen, halaman login final, responsive |
| 5 | Master data | CRUD kategori & barang, search/filter/sort/pagination, detail barang |
| 6 | Transaksi stok | Stock ledger, in/out multi-item, riwayat, detail, reversal, uji konkurensi |
| 7 | Dashboard & notifikasi | Statistik nyata, 3 chart, low stock, dropdown notifikasi |
| 8 | Laporan & export | Laporan stok/transaksi, filter, CSV, XLSX |
| 9 | User mgmt & audit | CRUD user, aktivasi, reset password, activity log append-only |
| 10 | Testing & finalisasi | Uji fungsional/keamanan/integritas/responsive, bugfix, README, review |

Setiap fase diakhiri: daftar fitur, daftar file, cara uji, laporan error, lalu **menunggu persetujuan**.

---

## 11. Keputusan yang Saya Butuhkan Sebelum Phase 2

| ID | Pertanyaan | Rekomendasi default (dipakai bila Anda setuju semua) |
|---|---|---|
| D1 | PHP: pasang 8.2 di Laragon, atau target 8.1? | Tulis kode kompatibel **8.1–8.3** dan jalankan di 8.1.10 yang ada; upgrade 8.2 kapan pun tanpa ubah kode. |
| D2 | Apakah Staff boleh **export** laporan stok? | Tidak. Staff read-only, export khusus Admin. |
| D3 | Apakah Staff boleh melihat **semua** riwayat transaksi? | Ya, read-only (dibutuhkan untuk operasional), tanpa reversal. |
| D4 | Remember-me (cookie persisten) diimplementasikan? | Ya, token selector+validator di tabel `user_remember_tokens` (30 hari, di-hash, dicabut saat logout/ganti password). |
| D5 | Satuan pecahan (kg/liter)? | Tidak; kuantitas integer, satuan bulat. |
| D6 | Apakah Admin boleh menghapus produk tanpa transaksi? | Ya (hard delete + konfirmasi). Produk bertransaksi hanya nonaktif. |
| D7 | Nama database & prefix tabel? | `smarta_inventory`, tanpa prefix. |
| D8 | Bahasa UI | Bahasa Indonesia (label, pesan, format tanggal), kode & komentar Inggris ringkas. |

Jika Anda tidak ingin memutuskan satu per satu, cukup balas **"setuju default"** dan Phase 2 dimulai dengan semua rekomendasi di atas.

---

## 12. Definition of Done (proyek)

Mengacu bagian 17 spesifikasi. Checklist lengkap akan diisi hasil uji nyata pada Phase 10, termasuk: login 2 role, CRUD barang/kategori, transaksi in/out akurat, stok tidak negatif, riwayat lengkap, low stock nyata, search/filter, laporan stok & transaksi, export CSV/XLSX, activity log, dashboard data aktual, responsive, tanpa tombol mati, tanpa error kritis, README instalasi, dan hasil uji utama yang benar-benar dijalankan.
