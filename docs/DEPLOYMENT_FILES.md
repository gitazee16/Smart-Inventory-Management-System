# Pemisahan Berkas Publikasi — SMARTA Inventory

Dokumen ini memisahkan berkas yang **boleh** dan **tidak boleh** dipublikasikan
(diunggah ke server produksi), beserta alasan keamanannya. Sumber kebenaran
teknisnya ada di [`deploy/manifest.php`](../deploy/manifest.php) dan ditegakkan
oleh `php deploy/build_release.php`.

## 1. Tiga kategori

| Kategori | Lokasi di server | Boleh diakses lewat HTTP? | Keterangan |
|---|---|---|---|
| **Publik** (`publish`) | Isi folder `public/` → document root domain | Ya | Hanya entry point dan aset statis. |
| **Server saja** (`server`) | Di luar document root | Tidak | Kode aplikasi, view, migrasi. |
| **Tidak boleh diunggah** (`never`) | — | — | Rahasia, kode uji, alat build, data demo, log. |

Aturan utama: **document root harus diarahkan ke folder `public/`**. Bila hosting
tidak mengizinkan, `.htaccess` root menjadi pertahanan berlapis, tetapi itu
bukan pengganti docroot yang benar.

## 2. Boleh dipublikasikan (document root = `public/`)

| Berkas / folder | Alasan aman |
|---|---|
| `public/index.php` | Satu-satunya front controller. Tidak memuat kredensial; konfigurasi dibaca dari `.env` yang berada di luar docroot. |
| `public/.htaccess` | Rewrite ke `index.php`, menolak berkas `.env`, dan memblokir eksekusi PHP di `uploads/`. |
| `public/assets/css/app.css` | Hasil build Tailwind; statis, tanpa data pengguna. |
| `public/assets/js/*.js` | Skrip UI statis. |
| `public/assets/vendor/*` | Chart.js & Lucide yang disajikan lokal (tanpa CDN). |
| `public/assets/fonts/*` | Font Inter lokal. |
| `public/uploads/` | Folder kosong untuk unggahan pengguna; eksekusi PHP di dalamnya diblokir `.htaccess`. |

## 3. Diunggah, tetapi wajib di luar document root (server saja)

| Berkas / folder | Alasan tidak boleh di web root |
|---|---|
| `app/**` | Berisi bootstrap, service, dan konfigurasi internal; membocorkan logika & path bila terekspos. |
| `routes/web.php` | Peta route dan middleware; membantu penyerang memetakan endpoint. |
| `resources/views/**` | Template PHP; dapat dirender langsung bila docroot salah. |
| `database/migrate.php` | Skrip CLI perubahan skema; tidak boleh dapat dipicu lewat HTTP. |
| `database/migrations/**` | Definisi skema dan constraint; detail internal database. |
| `storage/logs`, `storage/cache`, `storage/exports` | Folder runtime kosong, harus writable; isinya (log/ekspor) tidak boleh ikut terunggah. |
| `.htaccess` (root proyek) | Hanya relevan pada mode cadangan (docroot = root proyek); menolak akses ke folder sensitif. |

## 4. Tidak boleh diunggah (alasan keamanan)

| Berkas / pola | Risiko bila ikut terunggah |
|---|---|
| `.env` | Kredensial database produksi; kebocoran total bila docroot salah atau berkas terbaca. |
| `.env.*` (termasuk `.env.testing`) | Kredensial lingkungan uji/lokal dan konfigurasi internal. |
| `tests/**` | Kode uji membuka koneksi DB, memuat akun demo, dan sebagian dapat dipicu lewat HTTP. |
| `docs/**` | Dokumen arsitektur dan rekap uji memetakan titik lemah aplikasi. |
| `deploy/**` | Alat build rilis; bukan runtime, memperbesar permukaan serangan. |
| `dist/**` | Hasil build; jangan pernah menyalin folder rilis ke dalam dirinya sendiri. |
| `.git/**` | Riwayat versi memuat seluruh source dan konfigurasi lama. |
| `.freebuff/**` | Metadata alat pengembangan lokal, bukan bagian aplikasi. |
| `node_modules/**` | Dependensi build front-end; tidak dipakai PHP saat runtime. |
| `package.json`, `package-lock.json`, `tailwind.config.js` | Alat build CSS; hanya relevan di mesin pengembang. |
| `resources/css/**` | Sumber Tailwind; yang disajikan adalah `public/assets/css/app.css`. |
| `public/router.php` | Router khusus `php -S` untuk development; tidak dipakai Apache/hosting. |
| `database/seed.php`, `database/seeders/**` | Mengisi akun demo berpassword publik dan data contoh; berbahaya bila dijalankan di produksi. |
| `database/setup_test.php` | Dapat membuat atau mengosongkan database; khusus pengujian. |
| `database/reconcile.php` | Alat operasional CLI, bukan runtime; jalankan dari checkout tepercaya. |
| `database/smarta_inventory.sql`, `*.sql` | Dump skema + data demo; membocorkan struktur tabel dan akun contoh. |
| `*.log` | Log memuat path server, pesan error, dan data pengguna. |
| `vendor/**` | Tidak dipakai; aplikasi memakai autoloader sendiri di `app/bootstrap.php`. |

## 5. Membangun paket publikasi

```bash
php deploy/build_release.php
# opsional: php deploy/build_release.php --out=dist/smarta-2026-11-26
```

Hasilnya di `dist/smarta-release/`:

```
dist/smarta-release/
├── public/          → unggah isinya ke document root (mis. public_html/)
├── app/             → di luar document root
├── routes/
├── resources/views/
├── database/migrate.php + migrations/
├── storage/{logs,cache,exports}/   (kosong, writable)
└── .htaccess        (pertahanan berlapis)
```

Skrip menolak berjalan bila tujuan di luar `dist/`, dan keluar dengan **exit 1**
bila hasil build memuat `.env`, `tests/`, `docs/`, `*.sql`, `*.log`,
`node_modules/`, atau bila `storage/logs` tidak kosong. Folder `dist/` tidak
pernah ikut terpublikasi (juga di-ignore Git).

## 6. Langkah setelah unggah

1. Buat `.env` produksi **langsung di server**, di luar document root, dengan
   `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain-anda.com`,
   `SESSION_SECURE_COOKIE=true`.
2. Jalankan `php database/migrate.php` via SSH/cron. **Jangan** menjalankan
   `seed.php`.
3. Pastikan `storage/logs`, `storage/cache`, `storage/exports` writable.
4. Ganti password akun demo, aktifkan HTTPS, dan jadwalkan backup database.
