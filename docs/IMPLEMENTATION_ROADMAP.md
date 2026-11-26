# SMARTA — IMPLEMENTATION ROADMAP

Aturan kerja: **satu fase pada satu waktu**. Setiap fase berakhir dengan laporan (fitur, file, cara uji, error) lalu **menunggu persetujuan**. Tidak ada fase yang dinyatakan selesai tanpa pengujian yang benar-benar dijalankan.

---

## Phase 1 — Project Planning ✅ (dokumen ini)
**Deliverable:** `docs/PROJECT_PLAN.md`, `docs/DATABASE_DESIGN.md`, `docs/FEATURE_MATRIX.md`, `docs/IMPLEMENTATION_ROADMAP.md`.
**Gate:** persetujuan Anda + jawaban keputusan D1–D8 (atau "setuju default").

---

## Phase 2 — Foundation & Database

**Deliverable**
- Struktur folder final + `.gitignore`, `.env.example`, `composer.json`, `package.json`, `tailwind.config.js`.
- `app/bootstrap.php`: autoloader PSR-4 sederhana (App\\), loader `.env`, timezone, error/exception handler, session, header keamanan.
- `app/Core`: `Env`, `Database` (PDO singleton, `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, `SET time_zone`), `Router` (GET/POST + params + middleware), `Request`, `Response`, `View`, `Controller`, `Model` (query helper prepared statement), `Session`, `Csrf`, `Validator`, `Logger`.
- `app/Middleware`: `Auth`, `Guest`, `Role`, `Csrf` (kerangka, dipakai penuh di Phase 3).
- `routes/web.php` (route terdaftar; handler yang belum ada diarahkan ke placeholder yang jelas, **bukan** route mati tanpa implementasi).
- `database/migrate.php` + 11 migrasi + tabel `migrations`.
- `database/seed.php` + seeder (user, kategori, produk, transaksi 90 hari).
- `database/reconcile.php`.
- `public/index.php`, `public/.htaccess`, `.htaccess` proteksi folder sensitif.
- `database/smarta_inventory.sql` (dump skema hasil migrasi).

**Uji (harus benar-benar dijalankan dan hasilnya dilaporkan)**
1. MySQL Laragon aktif, `php database/migrate.php` sukses; `status` menunjukkan 11 migrasi.
2. `php database/seed.php` sukses; jumlah baris sesuai target (2+1 user, 5 kategori, 20 produk, ≥28 transaksi).
3. `php database/reconcile.php` → **0 selisih** (stok = SUM ledger).
4. `php -r` smoke test: koneksi PDO, query produk + kategori, timezone `Asia/Jakarta` pada PHP dan MySQL.
5. Request ke `/` mengembalikan halaman placeholder (bukan error 500) dan header keamanan terpasang.
6. Akses langsung `http://localhost/SMARTA/app/Config/database.php` → 403.

**Gate:** laporan + persetujuan.

---

## Phase 3 — Authentication & Authorization

**Deliverable**
- `AuthController`: login (username/email), logout, session regeneration, `last_login_at`, remember-me token.
- `Auth`: `attempt()`, `login()`, `logout()`, `user()`, `check()`, `id()`, `isAdmin()`.
- Throttle brute force via `login_attempts` (5/15 menit per username & IP) + pesan generik.
- CSRF penuh (semua POST + header AJAX), halaman 419.
- Middleware `Auth`, `Guest`, `Role('admin')` aktif; halaman 403.
- `must_change_password` → redirect paksa ke form ganti password.
- Halaman login fungsional (styling final menyusul Phase 4, tetapi sudah memakai token desain).
- Activity log: `login`, `login_failed`, `login_blocked`, `logout`, `access_denied`.

**Uji**
- Login admin & staff sukses; password salah ditolak dengan pesan generik; akun nonaktif ditolak.
- 6 percobaan gagal → diblokir; pesan tidak membedakan user ada/tidak.
- Staff membuka `/users`, `/activity-logs`, `/settings` → 403 dan tidak ada data di body.
- Staff POST ke endpoint admin → 403, data tidak berubah.
- CSRF: POST tanpa token → 419.
- Session fixation: ID berubah setelah login; idle timeout berperilaku benar (diuji dengan lifetime kecil).

---

## Phase 4 — UI Foundation

**Deliverable**
- Build Tailwind (`public/assets/css/app.css`), Inter di `public/assets/fonts`, Chart.js & Lucide di `public/assets/vendor`.
- Layout `app.blade`-style PHP: sidebar (grup OVERVIEW/INVENTORY/REPORTS/SYSTEM), topbar (breadcrumb, search barang, notifikasi, profil dropdown), area konten, footer.
- Komponen reusable (15 komponen di `PROJECT_PLAN.md` §4.3).
- Halaman login final, halaman error 403/404/419/500, toast/flash, modal & confirm-dialog, pagination, empty state.
- `app.js` (dropdown, drawer, modal, toast, password toggle), `form-validation.js`.
- Responsive: desktop/tablet/mobile tanpa horizontal overflow.

**Uji**
- Navigasi semua menu (yang tampil sesuai role) tanpa error; active state benar di tiap halaman.
- Mobile 375px: sidebar jadi drawer, tabel scroll di dalam container.
- Semua komponen dirender di halaman contoh (`/styleguide` internal sementara, dihapus sebelum final? — **tidak**: halaman ini dipertahankan hanya bila Anda setuju; default dihapus setelah Phase 4).

---

## Phase 5 — Master Data (Kategori & Barang)

**Deliverable**
- CRUD kategori (search, pagination, aktif/nonaktif, tolak hapus bila dipakai).
- CRUD barang + stok awal sebagai transaksi `in` "Saldo Awal"; SKU unik; kategori aktif; harga DECIMAL; soft-delete.
- List barang: search (SKU/nama/lokasi/kategori), filter kategori, filter status stok, sorting, pagination server-side.
- Detail barang: info lengkap + riwayat pergerakan stok (dari ledger) + status.
- `ActivityLogService` dipakai untuk semua aksi master data.

**Uji**
- Tambah barang stok awal 25 → muncul transaksi `IN-...` dan stok 25; reconcile 0 selisih.
- SKU duplikat ditolak (pesan field-level); SKU nonaktif tetap unik.
- Edit barang tidak mengubah stok (form tidak punya field stok).
- Hapus produk bertransaksi ditolak; produk tanpa transaksi berhasil dihapus.
- Kategori dipakai produk tidak bisa dihapus; kategori nonaktif hilang dari dropdown create.
- Filter+search+sort+pagination bertahan bersamaan; staff hanya melihat tombol read-only.

---

## Phase 6 — Inventory Transactions (inti)

**Deliverable**
- `StockService`: `createStockIn()`, `createStockOut()`, `reverse()` — transaction + `FOR UPDATE` (urut id), nomor dokumen, item ledger dengan `stock_before/after`, update stok, log.
- Form multi-item barang masuk & keluar (autocomplete AJAX, stok saat ini, tambah/hapus baris, validasi klien).
- Riwayat transaksi: search, filter jenis/tanggal/pengguna, sorting, pagination, badge warna.
- Detail transaksi + reversal (admin, alasan wajib) + tautan transaksi koreksi.
- Notifikasi low stock dipicu setelah commit (Phase 7 menyempurnakan UI).

**Uji**
- Masuk 2 item → stok naik tepat, total header benar, ledger cocok.
- Keluar melebihi stok ditolak: *"Transaksi gagal. Stok tersedia untuk X hanya 5 unit."* dan **tidak ada** perubahan stok/header.
- Duplikat produk dalam satu dokumen ditolak.
- Simulasi kegagalan di tengah transaksi (mis. produk kedua tidak valid) → rollback: tidak ada header, item, atau perubahan stok.
- Konkurensi: dua request keluar stok 10 dengan stok tersedia 15 → satu sukses, satu ditolak; stok akhir 5, tidak pernah negatif. (Diuji dengan dua proses PHP CLI/curl paralel + laporan stok.)
- Reversal transaksi masuk mengurangi stok dan ditolak jika stok tidak cukup; reversal ganda ditolak; transaksi asli tetap ada dengan status `reversed`.
- Staff tidak bisa reversal (403/UI absen).
- Reconcile 0 selisih setelah semua skenario.

---

## Phase 7 — Dashboard & Notifikasi

**Deliverable**
- `DashboardService`: 7 summary card, recent transactions, low stock list, top frequently used items (dari ledger), ringkasan aktivitas.
- 3 chart Chart.js: in/out per bulan (12 bulan), distribusi stok per kategori, tren transaksi harian/bulanan — endpoint `/api/dashboard/charts` (filter periode 30/90/365 hari).
- Quick actions sesuai role.
- Notification bell + dropdown + halaman notifikasi + tandai dibaca (per user) + dedupe harian + resolve saat stok normal.

**Uji**
- Semua angka dashboard cocok dengan query SQL manual (dibuktikan dengan output query pembanding).
- Chart berubah saat periode diganti; data dari DB (ubah 1 transaksi → angka berubah).
- Notifikasi muncul saat stok turun ≤ minimum, tidak duplikat di hari sama, hilang/ter-resolve saat stok naik.
- Badge unread per user berbeda antara admin dan staff (dua sesi).

---

## Phase 8 — Laporan & Export

**Deliverable**
- `ReportService`: laporan stok (filter kategori/status/search/sort + ringkasan 4 angka), laporan transaksi (periode/barang/kategori/pengguna/jenis + total masuk/keluar/jumlah transaksi).
- `ExportService`: CSV native (streaming, BOM UTF-8, delimiter `,`, anti formula-injection `'`) dan XLSX PhpSpreadsheet (header style, format angka `#,##0`, tanggal `dd-mm-yyyy`, autosize, freeze header).
- Nama file: `laporan-stok_2026-11-24_1412.csv/.xlsx`.
- Semua filter halaman ikut ke export; tanpa LIMIT pagination; batas `EXPORT_MAX_ROWS`.

**Uji**
- Angka laporan = query manual; filter tanggal/kategori/jenis/pengguna benar.
- Export berisi **seluruh** baris (bukan hanya halaman pertama) — dibandingkan jumlah baris dengan COUNT query.
- CSV dibuka di Excel/LibreOffice: kolom rapi, karakter `;`/`,` benar, sel yang dimulai `=` tidak dieksekusi.
- XLSX valid (dibuka PhpSpreadsheet/Excel), tipe angka & tanggal benar.
- Staff tidak bisa mengakses endpoint export (403).
- Filter kosong / rentang tanggal kosong tidak error.

---

## Phase 9 — User Management & Audit Log

**Deliverable**
- CRUD user (khusus admin), filter role, search, pagination, aktivasi/nonaktif, reset password aman (temporary password sekali tampil + `must_change_password`), proteksi admin terakhir.
- Profil: ubah nama/email, ganti password (verifikasi password lama), invalidasi sesi lain.
- Activity log: halaman list + filter (pengguna/aksi/modul/tanggal) + detail; append-only (tanpa endpoint edit/hapus).
- Pengaturan aplikasi: nama perusahaan, kebijakan stok & keamanan, tersimpan di `settings` + log.

**Uji**
- Username/email duplikat ditolak; password lemah ditolak.
- Admin menonaktifkan diri sendiri ditolak; menonaktifkan admin terakhir ditolak.
- Reset password → login dengan password lama gagal, password sementara sukses, dipaksa ganti.
- Semua aksi penting muncul di log dengan IP & user agent; tidak ada password/token di log.
- Staff tidak bisa membuka log/user/settings.

---

## Phase 10 — Testing & Finalization

**Deliverable**
- Test runner minimal tanpa framework berat: `tests/run.php` + helper (assert, HTTP client via cURL, DB snapshot) menjalankan skenario di spesifikasi bagian 13.
- Hasil uji nyata ditulis ke `docs/TEST_REPORT.md` (tanggal, lingkungan, per skenario: PASS/FAIL, bukti).
- Perbaikan bug yang ditemukan + regresi.
- `README.md` lengkap (16 bagian sesuai spesifikasi), termasuk XAMPP & Laragon, migrasi, seeder, `.env`, akun demo, deployment shared hosting, troubleshooting, keamanan.
- Review performa: `EXPLAIN` query utama (list barang, riwayat transaksi, laporan), pastikan index dipakai; tidak ada N+1.
- Review keamanan: checklist OWASP ringkas, uji 403/419/XSS escaping/SQLi attempt/formula injection.
- Final acceptance checklist (bagian 17) diisi dengan status nyata.

**Uji**
- Seluruh skenario bagian 13 dieksekusi; hasil dilaporkan apa adanya (termasuk yang gagal/diblokir).
- Responsive check 375/768/1440 px pada halaman utama.
- Uji ulang alur end-to-end: login → tambah barang → masuk → keluar → laporan → export → reversal.

---

## Rencana Pengujian Keseluruhan (spesifikasi §13)

| Area | Skenario | Fase |
|---|---|---|
| Auth | login admin/staff sukses; password salah; akun nonaktif; staff blokir halaman admin | 3 |
| Produk | tambah; SKU duplikat; edit; hapus ditolak bila bertransaksi | 5 |
| Stock in | transaksi sukses; stok bertambah; gagal tidak mengubah stok | 6 |
| Stock out | sukses; stok berkurang; stok kurang ditolak; dua transaksi bersamaan tidak negatif | 6 |
| Laporan | saldo benar; filter tanggal; filter kategori; export CSV; export XLSX | 8 |
| Activity log | login tercatat; perubahan barang tercatat; transaksi tercatat; user biasa tidak bisa mengubah log | 3, 6, 9 |

---

## Definition of Done per Fase
1. Fitur berjalan dan diuji manual/otomatis — hasil nyata dilaporkan.
2. Tidak ada error/warning PHP, error console JS, atau error SQL yang tersisa.
3. Tidak ada route yang belum diimplementasikan dan tidak ada tombol tanpa aksi.
4. Role check diverifikasi di backend.
5. Tidak menghapus/mengubah kode fase sebelumnya tanpa alasan teknis yang dijelaskan.
6. Laporan fase + daftar file + cara uji, lalu menunggu persetujuan.
