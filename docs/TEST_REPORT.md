# SMARTA — LAPORAN PENGUJIAN

Tanggal pengujian: **25 November 2026**
Fase: **Phase 10 — Testing & Finalization**

## 1. Lingkungan

| Item | Nilai |
|---|---|
| OS | Windows (Laragon) |
| PHP | 8.1.10 (CLI + built-in server) |
| MySQL | 8.0.30 |
| Node.js | v24.18.0 (hanya build Tailwind) |
| Browser | Chromium (preview desktop) |
| Basis data | Aplikasi: `smarta_inventory`; uji: `smarta_inventory_test` (charset `utf8mb4`, zona waktu `+07:00`) |
| Migrasi | 7/7 applied (termasuk `007_user_session_precision`) |
| Data awal | 4 user, 20 produk, 10 dokumen transaksi, 164 baris ledger |

## 2. Metode

- **Uji service/CLI**: memanggil service dan query SQL pembanding secara langsung (bukan mock).
- **Uji HTTP**: request nyata dengan cURL (cookie jar, CSRF token, redirect tidak diikuti) terhadap PHP built-in server loopback sementara yang dinyalakan `tests/_test_env.sh`.
- **Isolasi database**: seluruh `tests/phase*.php` dan `tests/phase*.sh` memakai `.env.testing` secara default dan menolak produksi/database non-uji; tidak ada yang menyentuh database aplikasi.
- **Test runner Phase 10**: `tests/run.php` memakai `.env.testing`, menyalakan server terisolasi pada port acak, menjalankan alur end-to-end, lalu mematikan server dan membersihkan data uji. Runner menolak `APP_ENV=production` dan database tanpa akhiran `_test`/`_testing`.
- **Responsive**: `window.innerWidth` vs `document.documentElement.scrollWidth` pada 375/768/1440 px; halaman Phase 9 juga ditinjau lewat screenshot.
- **Performa**: `EXPLAIN` pada query utama dan pemeriksaan indeks.
- **Keamanan**: uji 403/419, XSS, SQLi, formula injection, header, dan pemeriksaan kode.

## 3. Ringkasan hasil

| Suite | Hasil |
|---|---|
| `tests/phase2_integrity.php` | 20 PASS / 0 FAIL |
| `tests/phase3_auth.php` | 29 PASS / 0 FAIL |
| `tests/phase3_http.sh` | 35 PASS / 0 FAIL |
| `tests/phase4_dashboard.php` | 19 PASS / 0 FAIL |
| `tests/phase4_ui.sh` | 47 PASS / 0 FAIL |
| `tests/phase5_masterdata.php` | 32 PASS / 0 FAIL |
| `tests/phase5_http.sh` | 73 PASS / 0 FAIL |
| `tests/phase6_stock.php` | 62 PASS / 0 FAIL |
| `tests/phase6_http.sh` | 100 PASS / 0 FAIL |
| `tests/phase7_dashboard.php` | 54 PASS / 0 FAIL |
| `tests/phase7_http.sh` | 74 PASS / 0 FAIL |
| `tests/phase8_reports.php` | 102 PASS / 0 FAIL |
| `tests/phase8_http.sh` | 98 PASS / 0 FAIL |
| `tests/phase9_users.php` | 73 PASS / 0 FAIL |
| `tests/phase9_http.sh` | 133 PASS / 0 FAIL |
| `tests/run.php` (Phase 10) | 86 PASS / 0 FAIL |
| **Total** | **1037 PASS / 0 FAIL** |

Pemeriksaan tambahan:

- `php -l` pada seluruh file PHP di `app/`, `database/`, `routes/`, `tests/`, dan `public/`: bersih.
- `npm run build:css`: sukses.
- `php database/reconcile.php`: **KONSISTEN** — saldo semua produk sama dengan ledger (164 baris).
- Data master/transaksi uji dihapus di akhir suite pada database uji (`QA10-*`, `HT-*`, `UJI-*`, user `qa_*`); database aplikasi diverifikasi tidak berubah (164 baris ledger/20 produk sebelum dan sesudah). Entri audit login dari pengujian tetap tersimpan di database uji — konsisten dengan sifat append-only.
- Guard isolasi diverifikasi: `APP_ENV=production` → exit 1 tanpa query; `DB_DATABASE` tanpa akhiran `_test` → exit 1; `BASE` non-loopback → exit 1; runner normal memakai `smarta_inventory_test` dan 86 assertion lulus. Seluruh `phase*.php`/`phase*.sh` juga dijalankan tanpa environment khusus; helper memakai `.env.testing`, menyalakan server loopback sementara, dan mematikannya setelah selesai.

## 4. Skenario spesifikasi §13

| Area | Skenario | Status | Bukti |
|---|---|---|---|
| Auth | Login admin & staff sukses | PASS | `phase3_auth`, `run.php` |
| Auth | Password salah ditolak dengan pesan generik | PASS | `phase3_auth`, `run.php` |
| Auth | Akun nonaktif ditolak | PASS | `phase3_auth`, `run.php` |
| Auth | Staff diblokir dari halaman admin | PASS | `phase3_http`, `phase9_http`, `run.php` |
| Auth | CSRF: POST tanpa token → 419 | PASS | `phase3_http`, `run.php` |
| Produk | Tambah barang + stok awal | PASS | `phase5_http`, `run.php` |
| Produk | SKU duplikat ditolak | PASS | `phase5_masterdata`, `run.php` |
| Produk | Edit master tidak mengubah stok | PASS | `phase5_http`, `run.php` |
| Produk | Hapus ditolak bila sudah bertransaksi | PASS | `phase5_http`, `run.php` |
| Stock in | Transaksi sukses, stok bertambah | PASS | `phase6_stock`, `phase6_http` |
| Stock in | Gagal tidak mengubah stok | PASS | `phase6_stock` (rollback) |
| Stock out | Sukses, stok berkurang | PASS | `phase6_http`, `run.php` |
| Stock out | Stok kurang ditolak, tanpa perubahan | PASS | `phase6_http`, `run.php` |
| Stock out | Dua transaksi bersamaan tidak negatif | PASS | `phase6_stock` (uji konkurensi) |
| Laporan | Saldo benar (dibanding query manual) | PASS | `phase8_reports` |
| Laporan | Filter tanggal/kategori/jenis/pengguna | PASS | `phase8_http` |
| Laporan | Export CSV berisi seluruh baris | PASS | `phase8_http`, `run.php` |
| Laporan | Export XLSX valid | PASS | `phase8_http` (7 bagian OOXML) |
| Activity log | Login tercatat | PASS | `run.php`, `phase9_http` |
| Activity log | Perubahan barang tercatat | PASS | `phase9_http`, `run.php` |
| Activity log | Transaksi tercatat | PASS | `run.php` |
| Activity log | Staff tidak bisa mengubah log | PASS | `phase9_http`, `run.php` |
| Reversal | Koreksi mengembalikan stok, asli `reversed` | PASS | `phase6_http`, `run.php` |
| Reversal | Alasan kurang dari 10 karakter ditolak | PASS | `phase6_stock`, `phase6_http` |
| Reversal | Alasan tepat 10 karakter diterima | PASS | `phase6_stock` |
| Reversal | Reversal ganda ditolak | PASS | `phase6_http`, `run.php` |

## 5. Uji Phase 10 (`tests/run.php`) — cakupan

1. **Lingkungan**: PHP ≥ 8.1, zona waktu PHP & MySQL, 7 migrasi, stok = ledger.
2. **Auth & role**: login admin/staff, dashboard, `/users`, produk; staff 403 pada user/log/settings/export; password salah; akun nonaktif; tamu diarahkan; CSRF login.
3. **Master data**: tambah barang stok awal 10 → stok + ledger + transaksi `Saldo Awal`; SKU duplikat; edit tanpa ubah stok; hapus produk bertransaksi ditolak; hapus produk tanpa transaksi berhasil.
4. **Transaksi**: keluar 3 unit → stok 7; keluar 999 ditolak dengan pesan stok; stok & jumlah dokumen tidak berubah; staff tidak bisa membuka form.
5. **Laporan**: halaman stok dengan filter; CSV header + 1 baris; formula injection `=2+2` diberi prefix `'`; laporan & CSV transaksi memuat nomor dokumen.
6. **Activity log**: filter/pencarian, login & product & stock tercatat, detail memuat IP + user agent, staff tidak bisa menghapus, endpoint ubah log 405, jumlah log tetap.
7. **Keamanan**: XSS di-escape, SQLi tidak error, POST tanpa CSRF 419 tanpa data baru, header keamanan ada.
8. **End-to-end**: login → tambah barang → keluar → laporan → export → reversal → stok pulih → rekonsiliasi konsisten.

## 6. Responsive

Diuji dengan mengukur `scrollWidth` dokumen terhadap viewport (tidak ada horizontal overflow halaman; tabel lebar memakai scroll di dalam `.table-shell`).

| Halaman | 375 px | 768 px | 1440 px |
|---|---|---|---|
| Dashboard | PASS (358/375) | PASS (751/768) | PASS (1440/1440) |
| Data Barang | PASS | PASS | PASS |
| Riwayat Transaksi | PASS (358/375) | PASS (768/768) | PASS |
| Laporan | PASS | PASS | PASS |
| Pengguna | PASS | PASS (768/768) | PASS (1440/1440) |
| Log Aktivitas | PASS (visual + 358/375) | PASS (751/768) | PASS (visual) |
| Pengaturan | PASS (visual + 358/375) | PASS (768/768) | PASS (visual) |
| Profil | PASS (visual + screenshot) | PASS (768/768) | PASS (visual) |

Screenshot tersimpan di `docs/screenshots/` (Phase 9: users, logs, settings, profile pada 1440 & 375). Temuan visual yang diperbaiki: bantuan checkbox ganda, batas input angka, tombol lihat password, header kolom log ganda, kartu ringkasan pengguna di mobile.

## 7. Performa

Indeks tersedia: `products` (sku, category, name, is_active, stock_status, is_active+stock_qty), `stock_transactions` (trx_number, type+trx_date, trx_date, created_by, status, reversal_of), `stock_transaction_items` (transaction+product, product), `activity_logs` (user, action, module, created_at, entity).

| Query | Plan | Catatan |
|---|---|---|
| Daftar produk (ORDER BY name) | `type=ALL`, 20 baris, `Using filesort` | Tabel masih 20 baris; `idx_products_name` tersedia dan akan dipakai pada data lebih besar. |
| Produk filter status stok | `type=ref`, `idx_products_status`, 5 baris | Indeks dipakai. |
| Pencarian produk `LIKE '%…%'` | `type=ALL`, 20 baris | Leading wildcard tidak bisa memakai B-tree; kandidat FULLTEXT bila data besar. |
| Riwayat transaksi default | `type=ALL`, 10 baris, `filesort` | Dataset 10 dokumen; `idx_transactions_date` tersedia. |
| Filter jenis + tanggal | `type=range`, `idx_transactions_type_date`, 7 baris, backward scan | Indeks komposit dipakai. |
| Ringkasan transaksi (agregat) | `type=ALL`, 10 baris | Agregat seluruh tabel/filter; wajar untuk dataset ini. |
| Log filter aksi | `type=ref`, `idx_logs_action`, 96 baris, `filesort` | Indeks aksi dipakai, sort pada hasil terfilter. |
| Log filter pengguna | `type=ref`, `idx_logs_user`, 225 baris, `filesort` | Indeks pengguna dipakai. |

Tidak ditemukan N+1: daftar memakai satu query + join; halaman detail memakai query terpisah yang jumlahnya tetap; opsi filter log memakai 3 query tetap.

## 8. Keamanan (ringkas OWASP)

| Kontrol | Status | Bukti |
|---|---|---|
| Broken access control | Lulus | Middleware `admin` + pemeriksaan ulang di controller; staff 403 di user/log/settings/export/reversal. |
| CSRF | Lulus | Semua POST memakai token; 419 diuji. |
| Injection (SQL) | Lulus | PDO prepared statement; percobaan `' OR 1=1 --` tidak error dan tidak membocorkan SQL. |
| XSS | Lulus | Semua output lewat `e()`; input `<script>` tampil ter-escape. |
| Autentikasi & sesi | Lulus | `password_hash`, regenerasi sesi, throttle 5/15 menit, invalidasi sesi (presisi mikrodetik). |
| Data sensitif | Lulus | Password sementara hanya tampil sekali; tidak ada hash/password di log; kolom sensitif tidak dikirim ke staff. |
| Header keamanan | Lulus | CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy. |
| Formula injection export | Lulus | Nilai berawalan `= + - @` diberi prefix `'` pada CSV. |
| File upload | Tidak ada fitur | Tidak ada permukaan upload; aturan PHP di `uploads/` disiapkan. |
| Brute force | Lulus | `login_attempts` per username & IP; pesan tetap generik. |
| Audit trail | Lulus | Append-only di level aplikasi (tanpa route/method ubah/hapus). |

Risiko residual yang tidak dihilangkan pada fase ini:

- Tidak ada 2FA, password history, atau kebijakan rotasi password.
- Enforce HTTPS bergantung pada konfigurasi server (`SESSION_SECURE_COOKIE=true` + redirect HTTPS).
- Log append-only di level aplikasi; administrator database masih bisa mengubah baris.
- Throttle per IP dapat memblokir beberapa pengguna di balik NAT yang sama.
- Nilai kebijakan keamanan di `/settings` tersimpan sebagai kebijakan; nilai runtime login/sesi tetap dari `.env`.

## 9. Bug yang ditemukan & diperbaiki

| # | Temuan | Perbaikan |
|---|---|---|
| 1 | Sesi lain tidak terinvalidasi bila dibuat pada detik yang sama dengan ganti/reset password | Kolom `sessions_invalidated_at` → `DATETIME(6)`, waktu login memakai mikrodetik, perbandingan `DateTimeImmutable`. |
| 2 | Potensi deadlock saat dua perubahan status admin bersamaan (urutan lock berbeda) | Semua transaksi mengunci baris admin aktif lebih dulu dengan `ORDER BY id FOR UPDATE`. |
| 3 | Deskripsi log dipotong per byte (bisa memutus UTF-8) | `mb_substr(..., 500)`. |
| 4 | Pesan kustom password menimpa pesan konfirmasi | Validator mendukung pesan per-aturan (`password.confirmed`, dst.). |
| 5 | Bantuan checkbox pengaturan tampil ganda | Bantuan hanya dirender sekali. |
| 6 | Batas input angka pengaturan tidak sesuai aturan backend | Rentang per field (`5–480`, `3–20`, `1–60`). |
| 7 | Field password profil tanpa tombol lihat password | Ditambahkan toggle `data-pw-toggle` (konsisten dengan login). |
| 8 | Dua kolom log berjudul "Aksi" | Kolom tombol menjadi "Detail". |
| 9 | Kartu ringkasan pengguna terlalu tinggi & label ambigu di mobile | Grid 2 kolom di mobile, kartu "Nonaktif" + keterangan wajib ganti. |
| 10 | Runner uji gagal menghapus transaksi reversal (FK RESTRICT) | Lepas `reversal_of_id` sebelum hapus data uji. |
| 11 | Runner terpengaruh throttle login dari suite lain | `login_attempts` loopback dibersihkan di setup/cleanup runner. |

## 10. Yang belum diuji / batasan

- **XLSX** divalidasi sebagai arsip OOXML (7 bagian, isi sheet, tipe sel) tetapi **belum dibuka di Excel/LibreOffice desktop**.
- CSV dibentuk di memori (batas 5.000 baris), belum streaming per baris.
- Pemeriksaan visual memakai Chromium; belum diuji Safari/Firefox atau pembaca layar.
- Belum ada uji beban/volume besar (dataset saat ini kecil, sehingga optimizer memilih full scan pada beberapa query).
- Uji konkurensi stok dijalankan pada `phase6_stock`; runner Phase 10 tidak mengulang skenario paralel.
- PHP di mesin ini 8.1.10 (spesifikasi menyarankan 8.2+); kode ditulis untuk 8.1+ dan baru diuji di 8.1.10, belum di 8.2/8.3.
- Remember-me belum diimplementasikan; sesi berakhir saat idle/browser ditutup.
- Runner bergantung pada akun demo (`admin`, `staff`, `staff2`), kata sandi demo, dan minimal satu kategori aktif. Mengganti kata sandi demo atau mengaktifkan `staff2` akan membuat runner gagal.
- Opsi `--base` hanya menerima loopback dan mengasumsikan server target memakai `.env.testing` yang sama dengan CLI; runner tidak memverifikasi identitas database server target.
- Cleanup runner menghapus baris `activity_logs` milik entitas uji, sehingga append-only hanya ditegakkan di level aplikasi, bukan di level database.

## 11. Cara menjalankan ulang

```bash
# Siapkan database uji sekali
cp .env.testing.example .env.testing
php database/setup_test.php

# Uji end-to-end Phase 10 (menyalakan server sendiri)
php tests/run.php

# Uji per fase: default .env.testing, server loopback otomatis
php tests/phase9_users.php
PHP_BIN=php bash tests/phase9_http.sh

# Memakai server uji yang sudah berjalan (loopback saja)
BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase9_http.sh
```

## 12. Checklist penerimaan akhir

| Kriteria | Status |
|---|---|
| Login dua role berjalan | ✅ |
| CRUD kategori & barang | ✅ |
| Transaksi masuk/keluar akurat, stok tidak negatif | ✅ |
| Riwayat transaksi & reversal | ✅ |
| Low stock & notifikasi nyata | ✅ |
| Search/filter/sort/pagination server-side | ✅ |
| Laporan stok & transaksi + export CSV/XLSX | ✅ |
| Activity log append-only dengan filter & detail | ✅ |
| Manajemen pengguna, reset password, profil | ✅ |
| Dashboard dengan data aktual | ✅ |
| Responsive 375/768/1440 tanpa overflow halaman | ✅ |
| Tidak ada route tanpa implementasi / tombol mati | ✅ (review route & aksi) |
| Isolasi database uji & guard produksi | ✅ (diuji manual) |
| Tanpa error PHP/SQL kritis pada alur uji | ✅ |
| README instalasi & deployment | ✅ |
| Hasil uji nyata dilaporkan | ✅ (dokumen ini) |

**Kesimpulan:** seluruh skenario yang direncanakan berjalan dan lulus pada lingkungan uji ini. Batasan yang tercantum di bagian 10 perlu diperhatikan sebelum produksi.
