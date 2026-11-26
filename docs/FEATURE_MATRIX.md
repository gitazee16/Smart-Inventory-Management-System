# SMARTA — FEATURE MATRIX & ACCESS CONTROL

Dua role: **Admin** dan **Staff**. Otorisasi diperiksa **di backend** (middleware route + pengecekan di controller untuk aksi sensitif), bukan hanya menyembunyikan menu.

Legenda: ✅ penuh · 👁 read-only · ❌ tidak diizinkan (403, bukan 404 agar jelas, dan tanpa data bocor) · — tidak relevan

---

## 1. Matriks Modul × Role

| Modul / Kapabilitas | Admin | Staff | Catatan |
|---|---|---|---|
| Login / logout | ✅ | ✅ | CSRF + throttle |
| Dashboard (statistik & chart) | ✅ (global) | ✅ (operasional) | Data agregat, tanpa data user sensitif |
| Data barang — lihat & cari | ✅ | ✅ | |
| Data barang — detail + riwayat stok | ✅ | ✅ | |
| Data barang — tambah | ✅ | ❌ | Termasuk stok awal → transaksi saldo awal |
| Data barang — edit master | ✅ | ❌ | Stok tidak bisa diedit dari form |
| Data barang — nonaktifkan/aktifkan | ✅ | ❌ | |
| Data barang — hapus permanen | ✅ | ❌ | Hanya jika belum pernah bertransaksi |
| Kategori — lihat | ✅ | ✅ | |
| Kategori — tambah/edit/nonaktif/hapus | ✅ | ❌ | Hapus hanya jika tak dipakai |
| Barang masuk (multi-item) | ✅ | ✅ | Stok bertambah |
| Barang keluar (multi-item) | ✅ | ✅ | Validasi stok backend + locking |
| Riwayat transaksi — lihat/filter | ✅ | ✅ (read-only) | Staff bisa melihat semua, tanpa aksi |
| Detail transaksi | ✅ | ✅ | |
| Reversal transaksi | ✅ | ❌ | Wajib alasan; transaksi asli tetap ada |
| Stok menipis (halaman + notifikasi) | ✅ | ✅ | |
| Laporan stok — lihat | ✅ | ✅ (read-only) | |
| Export laporan stok | ✅ | ❌ | Default D2 |
| Laporan transaksi | ✅ | ❌ | |
| Export laporan transaksi | ✅ | ❌ | |
| Log aktivitas | ✅ | ❌ | Append-only |
| Manajemen pengguna | ✅ | ❌ | |
| Reset password user | ✅ | ❌ | Password sementara sekali tampil |
| Pengaturan aplikasi | ✅ | ❌ | |
| Profil sendiri + ganti password | ✅ | ✅ | |

### Aturan tambahan di backend
- `RoleMiddleware::admin` dipasang pada seluruh route admin. Staff yang mengetik URL admin → **403** + log `access_denied`.
- Staff yang mengirim POST ke endpoint admin → 403, **tidak ada perubahan data**.
- Reversal & export memeriksa role **dua kali** (middleware + controller) sebagai pertahanan berlapis.
- Data yang ditampilkan untuk Staff tidak menyertakan kolom sensitif (hash password, token, email pengguna lain, IP log).
- Setiap respons laporan/export difilter berdasarkan role, bukan hanya tombolnya yang disembunyikan.

---

## 2. Matriks Route × Role (lengkap)

| Method | Path | Handler | Guest | Staff | Admin | CSRF |
|---|---|---|---|---|---|---|
| GET | `/login` | Auth@showLogin | ✅ | redirect | redirect | — |
| POST | `/login` | Auth@login | ✅ | — | — | ✅ |
| POST | `/logout` | Auth@logout | ❌ | ✅ | ✅ | ✅ |
| GET | `/` | Dashboard@index | ❌ | ✅ | ✅ | — |
| GET | `/api/dashboard/charts` | Dashboard@charts | ❌ | ✅ | ✅ | — |
| GET | `/api/notifications` | Notification@feed | ❌ | ✅ | ✅ | — |
| GET | `/notifications` | Notification@index | ❌ | ✅ | ✅ | — |
| POST | `/api/notifications/{id}/read` | Notification@markRead | ❌ | ✅ | ✅ | ✅ |
| POST | `/api/notifications/read-all` | Notification@readAll | ❌ | ✅ | ✅ | ✅ |
| GET | `/products` | Product@index | ❌ | ✅ | ✅ | — |
| GET | `/products/create` | Product@create | ❌ | ❌ | ✅ | — |
| POST | `/products` | Product@store | ❌ | ❌ | ✅ | ✅ |
| GET | `/products/{id}` | Product@show | ❌ | ✅ | ✅ | — |
| GET | `/products/{id}/edit` | Product@edit | ❌ | ❌ | ✅ | — |
| POST | `/products/{id}` | Product@update | ❌ | ❌ | ✅ | ✅ |
| POST | `/products/{id}/toggle` | Product@toggleActive | ❌ | ❌ | ✅ | ✅ |
| POST | `/products/{id}/delete` | Product@destroy | ❌ | ❌ | ✅ | ✅ |
| GET | `/api/products/search` | Product@search | ❌ | ✅ | ✅ | — |
| GET | `/inventory/low-stock` | Product@lowStock | ❌ | ✅ | ✅ | — |
| GET | `/categories` | Category@index | ❌ | ✅ | ✅ | — |
| POST | `/categories` | Category@store | ❌ | ❌ | ✅ | ✅ |
| POST | `/categories/{id}` | Category@update | ❌ | ❌ | ✅ | ✅ |
| POST | `/categories/{id}/toggle` | Category@toggleActive | ❌ | ❌ | ✅ | ✅ |
| POST | `/categories/{id}/delete` | Category@destroy | ❌ | ❌ | ✅ | ✅ |
| GET | `/stock-in` | StockIn@index | ❌ | ✅ | ✅ | — |
| POST | `/stock-in` | StockIn@store | ❌ | ✅ | ✅ | ✅ |
| GET | `/stock-out` | StockOut@index | ❌ | ✅ | ✅ | — |
| POST | `/stock-out` | StockOut@store | ❌ | ✅ | ✅ | ✅ |
| GET | `/transactions` | Transaction@index | ❌ | ✅ | ✅ | — |
| GET | `/transactions/{id}` | Transaction@show | ❌ | ✅ | ✅ | — |
| POST | `/transactions/{id}/reverse` | Transaction@reverse | ❌ | ❌ | ✅ | ✅ |
| GET | `/reports/stock` | Report@stock | ❌ | ✅ | ✅ | — |
| GET | `/reports/stock/export` | Report@exportStock | ❌ | ❌ | ✅ | — |
| GET | `/reports/transactions` | Report@transactions | ❌ | ❌ | ✅ | — |
| GET | `/reports/transactions/export` | Report@exportTrx | ❌ | ❌ | ✅ | — |
| GET | `/activity-logs` | ActivityLog@index | ❌ | ❌ | ✅ | — |
| GET | `/activity-logs/{id}` | ActivityLog@show | ❌ | ❌ | ✅ | — |
| GET | `/users` | User@index | ❌ | ❌ | ✅ | — |
| GET | `/users/create` | User@create | ❌ | ❌ | ✅ | — |
| POST | `/users` | User@store | ❌ | ❌ | ✅ | ✅ |
| GET | `/users/{id}` | User@show | ❌ | ❌ | ✅ | — |
| POST | `/users/{id}` | User@update | ❌ | ❌ | ✅ | ✅ |
| POST | `/users/{id}/toggle` | User@toggleActive | ❌ | ❌ | ✅ | ✅ |
| POST | `/users/{id}/reset-password` | User@resetPassword | ❌ | ❌ | ✅ | ✅ |
| GET | `/settings` | Setting@index | ❌ | ❌ | ✅ | — |
| POST | `/settings` | Setting@update | ❌ | ❌ | ✅ | ✅ |
| GET | `/profile` | Profile@edit | ❌ | ✅ | ✅ | — |
| POST | `/profile` | Profile@update | ❌ | ✅ | ✅ | ✅ |
| POST | `/profile/password` | Profile@updatePassword | ❌ | ✅ | ✅ | ✅ |

Non-GET tanpa CSRF valid → **419** (halaman + AJAX JSON), tidak ada perubahan data.

---

## 3. Aturan Validasi per Modul (backend, menjadi acuan Phase 2+)

### 3.1 Auth
| Field | Aturan |
|---|---|
| `identifier` | wajib, 3–150 char (username atau email) |
| `password` | wajib, 1–255 char (jangan batasi ketat saat login) |
| `remember` | opsional boolean |
Pesan gagal login selalu: *"Username/email atau password salah."* Akun nonaktif: *"Akun Anda tidak aktif. Hubungi administrator."* (hanya setelah kredensial valid). Log `login`, `login_failed`, `login_blocked`.

### 3.2 Barang
| Field | Aturan |
|---|---|
| `sku` | wajib, 3–40, regex `^[A-Za-z0-9._-]+$`, disimpan uppercase, unik |
| `name` | wajib, 3–150 |
| `category_id` | wajib, integer, ada di DB **dan aktif** |
| `unit` | wajib, whitelist satuan |
| `min_stock` | wajib, integer ≥ 0, ≤ 1.000.000 |
| `initial_stock` | hanya saat create, integer ≥ 0, ≤ 1.000.000 |
| `purchase_price`, `selling_price` | opsional, numeric ≥ 0, ≤ 999.999.999.999,99; selling ≥ purchase jika keduanya diisi? **Tidak dipaksakan** (harga jual bisa di bawah beli pada kasus tertentu) — hanya peringatan UI |
| `storage_location` | opsional, ≤ 100 |
| `description` | opsional, ≤ 1000 |
| `is_active` | boolean |

### 3.3 Kategori
`name` wajib 2–80 unik (case-insensitive), `description` ≤ 255.
Hapus: ditolak bila `EXISTS(products.category_id)`; nonaktif selalu boleh.

### 3.4 Transaksi masuk/keluar
| Field | Aturan |
|---|---|
| `trx_date` | wajib, format `Y-m-d\TH:i`, tidak boleh > +1 hari dari sekarang |
| `items[]` | wajib, min 1, maks 50 baris |
| `items[].product_id` | wajib, integer, ada, **aktif**, tidak duplikat dalam satu dokumen |
| `items[].qty` | wajib, integer 1..1.000.000 |
| `source_or_purpose` | wajib untuk in & out, 3–150 |
| `recipient` | wajib untuk out, 3–100 |
| `notes` | opsional ≤ 255 |
| (out) stok | `qty ≤ stock_qty` dicek ulang setelah `FOR UPDATE`; error: *"Transaksi gagal. Stok tersedia untuk Kertas A4 hanya 5 rim."* |
| (in) `unit_cost` | opsional, ≥ 0 |

### 3.5 Reversal
`reason` wajib 10–255. Ditolak jika transaksi sudah `reversed`, bertipe `reversal`, atau bukan milik sistem. Untuk reversal yang mengurangi stok: validasi stok cukup (FOR UPDATE).

### 3.6 Pengguna
| Field | Aturan |
|---|---|
| `full_name` | wajib 3–100 |
| `username` | wajib 4–30, `^[a-z0-9._-]+$`, unik |
| `email` | wajib, format email, ≤ 150, unik |
| `role` | in (`admin`,`staff`) |
| `password` | wajib saat create, min 10 char, harus ada huruf + angka; konfirmasi harus sama |
| `is_active` | boolean; admin tidak bisa menonaktifkan diri sendiri |
| reset password | password sementara 12 char acak, `must_change_password=1` |

### 3.7 Pengaturan
Key whitelist + validasi tipe. Perubahan dicatat ke activity log (`settings.update`) dengan daftar key yang berubah (tanpa nilai rahasia).

---

## 4. Status & Badge

| Domain | Nilai | Warna |
|---|---|---|
| Stok | `in` — In Stock | success |
| Stok | `low` — Low Stock (0 < stok ≤ min) | warning |
| Stok | `out` — Out of Stock (stok = 0) | danger |
| Transaksi | `in` — Barang Masuk | success |
| Transaksi | `out` — Barang Keluar | danger |
| Transaksi | `reversal` — Koreksi/Reversal | slate (netral) |
| Transaksi | `adjustment` — Penyesuaian | info |
| Transaksi | status `posted` | netral |
| Transaksi | status `reversed` | slate dengan ikon "dikoreksi" + link ke transaksi koreksi |
| Pengguna | `active` / `inactive` | success / muted |
| Kategori/Barang | `active` / `inactive` | success / muted |

---

## 5. Perilaku UI Wajib (tidak ada tombol mati)

| Elemen | Perilaku nyata |
|---|---|
| Sidebar | active state sesuai route, menu tersembunyi per role, drawer di mobile |
| Notification bell | fetch `/api/notifications`, badge jumlah unread, klik → daftar + tandai dibaca |
| Pencarian tabel | input debounce 350ms → GET dengan query params (server-side), tombol reset |
| Filter & sorting | mengubah URL (`?q=&category=&status=&sort=&dir=&page=`), bisa di-bookmark/back |
| Pagination | server-side, mempertahankan filter |
| Modal hapus/nonaktif | konfirmasi, tombol submit nyata, ESC/klik luar menutup |
| Toast | sukses/gagal dari flash session + respons AJAX |
| Export | tombol mengirim filter aktif ke endpoint export, file terunduh, spinner saat proses |
| Form transaksi | tambah/hapus baris item, pilih barang lewat autocomplete AJAX, tampilkan stok saat ini, validasi klien + server |
| Show/hide password | toggle ikon, `aria-pressed` |
| Profil | update data diri, ganti password (wajib password lama) |
| Empty state | ikon + penjelasan + CTA sesuai role (mis. "Tambah Barang" hanya muncul untuk admin) |

---

## 6. Pemetaan Activity Log (aksi yang dicatat)

| Aksi | `action` | Modul |
|---|---|---|
| Login sukses | `login` | auth |
| Login gagal / diblokir | `login_failed` / `login_blocked` | auth |
| Logout | `logout` | auth |
| Tambah/edit/nonaktif/aktif/hapus barang | `product.create` … | product |
| Tambah/edit/nonaktif/hapus kategori | `category.create` … | category |
| Transaksi masuk | `stock.in` | stock |
| Transaksi keluar | `stock.out` | stock |
| Reversal | `stock.reverse` | stock |
| Buat/edit/aktivasi user, reset password | `user.*` | user |
| Ubah pengaturan | `settings.update` | settings |
| Akses ditolak | `access_denied` | security |
| Export laporan | `report.export` | report |

Setiap entri memuat deskripsi manusiawi + `entity_type/entity_id`. Tidak pernah memuat password, hash, token, atau isi cookie.
