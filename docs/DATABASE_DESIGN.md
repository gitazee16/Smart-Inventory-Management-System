# SMARTA — DATABASE DESIGN

Database: **`smarta_inventory`** · Engine: **InnoDB** · Charset: **utf8mb4** · Collation: **utf8mb4_unicode_ci** · Timezone sesi: `+07:00`
Semua timestamp `DATETIME` disimpan dalam waktu Asia/Jakarta. Tidak ada `FLOAT`/`DOUBLE` untuk uang atau kuantitas.

---

## 1. ERD

```mermaid
erDiagram
    USERS ||--o{ STOCK_TRANSACTIONS : "created_by"
    USERS ||--o{ STOCK_TRANSACTIONS : "reversed_by"
    USERS ||--o{ ACTIVITY_LOGS : "user_id"
    USERS ||--o{ LOGIN_ATTEMPTS : "username/ip"
    USERS ||--o{ NOTIFICATION_READS : "user_id"
    USERS ||--o{ USER_REMEMBER_TOKENS : "user_id"

    CATEGORIES ||--o{ PRODUCTS : "category_id"

    PRODUCTS ||--o{ STOCK_TRANSACTION_ITEMS : "product_id"
    PRODUCTS ||--o{ NOTIFICATIONS : "product_id"
    PRODUCTS ||--o| STOCK_TRANSACTIONS : "opening_transaction_id"

    STOCK_TRANSACTIONS ||--|{ STOCK_TRANSACTION_ITEMS : "transaction_id"
    STOCK_TRANSACTIONS ||--o| STOCK_TRANSACTIONS : "reversal_of_id"

    NOTIFICATIONS ||--o{ NOTIFICATION_READS : "notification_id"

    USERS {
        bigint id PK
        varchar full_name
        varchar username UK
        varchar email UK
        varchar password_hash
        enum role "admin|staff"
        tinyint is_active
        datetime last_login_at
        datetime password_changed_at
        tinyint must_change_password
        datetime sessions_invalidated_at
        datetime created_at
        datetime updated_at
    }

    CATEGORIES {
        int id PK
        varchar name UK
        varchar description
        tinyint is_active
        datetime created_at
        datetime updated_at
    }

    PRODUCTS {
        bigint id PK
        varchar sku UK
        varchar name
        int category_id FK
        text description
        varchar unit
        int stock_qty "cache dari ledger, >= 0"
        int min_stock ">= 0"
        decimal purchase_price "15,2 nullable"
        decimal selling_price "15,2 nullable"
        varchar storage_location
        tinyint is_active
        varchar stock_status "stored generated + index"
        bigint opening_transaction_id FK
        datetime created_at
        datetime updated_at
    }

    STOCK_TRANSACTIONS {
        bigint id PK
        varchar trx_number UK
        enum type "in|out|adjustment|reversal"
        enum status "posted|reversed"
        datetime trx_date
        varchar source_or_purpose
        varchar recipient
        varchar notes
        int total_lines
        int total_qty
        bigint created_by FK
        bigint reversed_by FK
        datetime reversed_at
        varchar reversal_reason
        bigint reversal_of_id FK_UK
        datetime created_at
        datetime updated_at
    }

    STOCK_TRANSACTION_ITEMS {
        bigint id PK
        bigint transaction_id FK
        bigint product_id FK
        int qty "magnitudo > 0"
        int qty_change "signed: +in / -out"
        int stock_before
        int stock_after
        decimal unit_cost "nullable"
        datetime created_at
    }

    ACTIVITY_LOGS {
        bigint id PK
        bigint user_id FK_nullable
        varchar user_name
        varchar action
        varchar module
        varchar description
        varchar entity_type
        bigint entity_id
        varchar ip_address
        varchar user_agent
        datetime created_at
    }

    NOTIFICATIONS {
        bigint id PK
        varchar type "low_stock|out_of_stock"
        bigint product_id FK
        varchar title
        varchar message
        varchar dedupe_key UK
        datetime resolved_at
        datetime created_at
    }

    NOTIFICATION_READS {
        bigint notification_id PK_FK
        bigint user_id PK_FK
        datetime read_at
    }

    SETTINGS {
        int id PK
        varchar key UK
        text value
        enum type "string|int|bool|json"
        varchar group
        bigint updated_by FK
        datetime updated_at
    }

    LOGIN_ATTEMPTS {
        bigint id PK
        varchar username
        varchar ip_address
        varchar user_agent
        tinyint successful
        datetime attempted_at
    }

    USER_REMEMBER_TOKENS {
        bigint id PK
        bigint user_id FK
        varchar selector UK
        varchar validator_hash
        datetime expires_at
        datetime created_at
    }
```

---

## 2. Detail Tabel

### 2.1 `users`
Menyimpan akun Admin & Staff. Password hanya sebagai hash bcrypt (`password_hash`, cost 12).

| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | PK |
| `full_name` | VARCHAR(100) | NOT NULL |
| `username` | VARCHAR(50) | NOT NULL, **UNIQUE**, `[a-z0-9._-]{4,30}` (disimpan lowercase) |
| `email` | VARCHAR(150) | NOT NULL, **UNIQUE** (lowercase) |
| `password_hash` | VARCHAR(255) | NOT NULL, tidak pernah keluar ke view/log |
| `role` | ENUM('admin','staff') | NOT NULL DEFAULT 'staff' |
| `is_active` | TINYINT(1) | NOT NULL DEFAULT 1 |
| `last_login_at` | DATETIME NULL | diisi saat login sukses |
| `password_changed_at` | DATETIME NULL | |
| `must_change_password` | TINYINT(1) | DEFAULT 0 (dipaksa ganti setelah reset admin) |
| `sessions_invalidated_at` | DATETIME NULL | sesi dibuat sebelum waktu ini dianggap tidak valid |
| `created_at`, `updated_at` | DATETIME | |

Index: `uk_username`, `uk_email`, `idx_role (role)`, `idx_active (is_active)`.

### 2.2 `categories`

| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | INT UNSIGNED AI | PK |
| `name` | VARCHAR(80) | NOT NULL, **UNIQUE** |
| `description` | VARCHAR(255) NULL | |
| `is_active` | TINYINT(1) | DEFAULT 1 |
| `created_at`, `updated_at` | DATETIME | |

Index: `uk_name`, `idx_active`.

### 2.3 `products`

| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED AI | PK |
| `sku` | VARCHAR(40) | NOT NULL, **UNIQUE**, uppercase `[A-Z0-9-_.]{3,40}` |
| `name` | VARCHAR(150) | NOT NULL |
| `category_id` | INT UNSIGNED | FK → `categories(id)` ON DELETE RESTRICT ON UPDATE CASCADE |
| `description` | TEXT NULL | |
| `unit` | VARCHAR(20) | NOT NULL (pcs, box, rim, pak, roll, unit, set, lusin) |
| `stock_qty` | INT | NOT NULL DEFAULT 0, **CHECK ≥ 0** |
| `min_stock` | INT | NOT NULL DEFAULT 0, CHECK ≥ 0 |
| `purchase_price` | DECIMAL(15,2) NULL | CHECK ≥ 0 |
| `selling_price` | DECIMAL(15,2) NULL | CHECK ≥ 0 |
| `storage_location` | VARCHAR(100) NULL | contoh: "Rak A-01" |
| `is_active` | TINYINT(1) | DEFAULT 1 (nonaktif = soft delete) |
| `stock_status` | VARCHAR(10) GENERATED STORED | `CASE WHEN stock_qty = 0 THEN 'out' WHEN stock_qty <= min_stock THEN 'low' ELSE 'in' END` |
| `opening_transaction_id` | BIGINT UNSIGNED NULL | FK → `stock_transactions(id)` ON DELETE SET NULL |
| `created_at`, `updated_at` | DATETIME | |

Index: `uk_sku`, `idx_category (category_id)`, `idx_name (name)`, `idx_active (is_active)`, `idx_status (stock_status)`, `idx_location (storage_location)`, `idx_active_stock (is_active, stock_qty)`.

> `stock_status` adalah *generated stored column*: status stok selalu konsisten dengan angka stok (tidak mungkin "low stock" dengan stok tinggi), sekaligus bisa difilter/index dengan cepat. Jika target MySQL/MariaDB menolak definisi ini, fallback: hitung status di SQL (`CASE`) dan gunakan `idx_active_stock`. Diverifikasi di Phase 2.

### 2.4 `stock_transactions` (header dokumen)

| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED AI | PK |
| `trx_number` | VARCHAR(30) | NOT NULL, **UNIQUE** — `IN-20261124-0001`, `OUT-…`, `ADJ-…`, `REV-…` |
| `type` | ENUM('in','out','adjustment','reversal') | NOT NULL |
| `status` | ENUM('posted','reversed') | NOT NULL DEFAULT 'posted' |
| `trx_date` | DATETIME | NOT NULL, tidak boleh > sekarang + 1 hari |
| `source_or_purpose` | VARCHAR(150) NULL | "Sumber Barang" (in) / "Tujuan Penggunaan" (out) |
| `recipient` | VARCHAR(100) NULL | "Penerima Barang" (out) |
| `notes` | VARCHAR(255) NULL | |
| `total_lines` | INT UNSIGNED | NOT NULL, jumlah baris |
| `total_qty` | INT UNSIGNED | NOT NULL, Σ qty |
| `created_by` | BIGINT UNSIGNED | FK → `users(id)` ON DELETE RESTRICT |
| `reversed_by` | BIGINT UNSIGNED NULL | FK → `users(id)` ON DELETE RESTRICT |
| `reversed_at` | DATETIME NULL | |
| `reversal_reason` | VARCHAR(255) NULL | wajib bila reversal |
| `reversal_of_id` | BIGINT UNSIGNED NULL | FK → `stock_transactions(id)` ON DELETE RESTRICT, **UNIQUE** |
| `created_at`, `updated_at` | DATETIME | |

Index: `uk_trx_number`, `uk_reversal_of (reversal_of_id)`, `idx_type_date (type, trx_date)`, `idx_date (trx_date)`, `idx_user (created_by)`, `idx_status (status)`.

### 2.5 `stock_transaction_items` (stock ledger)

| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED AI | PK |
| `transaction_id` | BIGINT UNSIGNED | FK → `stock_transactions(id)` ON DELETE RESTRICT |
| `product_id` | BIGINT UNSIGNED | FK → `products(id)` ON DELETE RESTRICT |
| `qty` | INT UNSIGNED | NOT NULL, CHECK > 0 (magnitudo) |
| `qty_change` | INT | NOT NULL, CHECK ≠ 0 — **+n** untuk in/reversal-of-out, **−n** untuk out/reversal-of-in |
| `stock_before` | INT | NOT NULL (snapshot setelah locking) |
| `stock_after` | INT | NOT NULL, CHECK ≥ 0 |
| `unit_cost` | DECIMAL(15,2) NULL | harga beli saat masuk (opsional) |
| `created_at` | DATETIME | |

Index: `idx_transaction (transaction_id)`, `idx_product (product_id)`, `idx_created (created_at)`, `uk_trx_product UNIQUE (transaction_id, product_id)`.
**Saldo ledger produk = `SUM(qty_change)`** dan harus sama dengan `products.stock_qty`.

### 2.6 `activity_logs` (append-only)

| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED AI | PK |
| `user_id` | BIGINT UNSIGNED NULL | FK → `users(id)` ON DELETE SET NULL (null untuk login gagal) |
| `user_name` | VARCHAR(100) | snapshot nama (tetap terbaca meski user di-rename) |
| `action` | VARCHAR(50) | mis. `login`, `login_failed`, `logout`, `product.create`, `stock.in`, `stock.reverse` |
| `module` | VARCHAR(30) | `auth`, `product`, `category`, `stock`, `user`, `settings`, `report` |
| `description` | VARCHAR(500) | teks manusiawi, **tanpa** password/token |
| `entity_type` | VARCHAR(30) NULL | `product`, `category`, `transaction`, `user`, `setting` |
| `entity_id` | BIGINT UNSIGNED NULL | |
| `ip_address` | VARCHAR(45) | IPv4/IPv6 |
| `user_agent` | VARCHAR(255) | dipotong aman |
| `created_at` | DATETIME | |

Index: `idx_user (user_id)`, `idx_action (action)`, `idx_module (module)`, `idx_created (created_at)`, `idx_entity (entity_type, entity_id)`.
Tidak ada endpoint UPDATE/DELETE. Rekomendasi produksi: grant DB user aplikasi tanpa `UPDATE`/`DELETE` pada tabel ini (dijelaskan di README).

### 2.7 `notifications`

| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED AI | PK |
| `type` | VARCHAR(20) | `low_stock`, `out_of_stock` |
| `product_id` | BIGINT UNSIGNED NULL | FK → `products(id)` ON DELETE CASCADE |
| `title` | VARCHAR(150) | "Stok menipis: Kertas A4" |
| `message` | VARCHAR(255) | "Stok 5 rim, minimum 10 rim." |
| `dedupe_key` | VARCHAR(150) | **UNIQUE** — `low_stock:{product_id}:{YYYY-MM-DD}` |
| `resolved_at` | DATETIME NULL | diisi saat stok kembali normal |
| `created_at` | DATETIME | |

Index: `uk_dedupe`, `idx_product`, `idx_created`.

### 2.8 `notification_reads`
`notification_id` + `user_id` PK komposit, FK cascade ke masing-masing tabel, `read_at DATETIME`.

### 2.9 `settings`
| Kolom | Tipe |
|---|---|
| `id` | INT UNSIGNED AI PK |
| `key` | VARCHAR(60) UNIQUE |
| `value` | TEXT NULL |
| `type` | ENUM('string','int','bool','json') DEFAULT 'string' |
| `group` | VARCHAR(30) (app, inventory, security) |
| `updated_by` | BIGINT UNSIGNED NULL FK users |
| `updated_at` | DATETIME |

Seed awal: `app.name=SMARTA`, `app.company`, `app.timezone=Asia/Jakarta`, `inventory.low_stock_notify=1`, `security.session_lifetime=30`, `security.max_login_attempts=5`, `security.lockout_minutes=15`.

### 2.10 `login_attempts`
| Kolom | Tipe |
|---|---|
| `id` | BIGINT UNSIGNED AI PK |
| `username` | VARCHAR(150) (input dinormalisasi lowercase; **bukan** bukti akun ada) |
| `ip_address` | VARCHAR(45) |
| `user_agent` | VARCHAR(255) |
| `successful` | TINYINT(1) |
| `attempted_at` | DATETIME |

Index: `idx_username_time (username, attempted_at)`, `idx_ip_time (ip_address, attempted_at)`.
Housekeeping: hapus record > 30 hari pada CLI `reconcile`/maintenance.

### 2.11 `user_remember_tokens`
`id` PK, `user_id` FK CASCADE, `selector` VARCHAR(32) UNIQUE, `validator_hash` VARCHAR(255), `expires_at`, `created_at`. Satu baris per device; dicabut saat logout/ganti password.

---

## 3. Aturan Integritas & Konsistensi Stok

1. **Satu-satunya penulis stok** adalah `StockService` (dipakai controller transaksi & reversal). Tidak ada `UPDATE products SET stock_qty` di luar service ini.
2. Setiap dokumen stok: `BEGIN` → `SELECT … FOR UPDATE` produk (urut `id ASC`) → validasi (aktif, qty>0, cukup stok) → insert header → insert item (+`stock_before`/`stock_after`) → `UPDATE products SET stock_qty = stock_qty ± qty` → insert activity log → `COMMIT`. Error apa pun → `ROLLBACK`.
3. `CHECK (stock_qty >= 0)` pada `products` dan `CHECK (stock_after >= 0)` pada item sebagai *safety net* — pelanggaran berarti bug, bukan input user.
4. Reversal: transaksi baru `type='reversal'`, `qty_change` berlawanan, `reversal_of_id` unik; transaksi asli `status='reversed'`. Transaksi reversal tidak dapat di-reversal.
5. Membuat produk dengan stok awal > 0 wajib membuat transaksi `in` (sumber "Saldo Awal") dalam transaction yang sama, lalu `products.opening_transaction_id`.
6. `products.is_active = 0` tidak mengubah stok dan tidak menghapus riwayat.
7. Hapus permanen hanya untuk produk tanpa baris di `stock_transaction_items`; kategori dengan produk apa pun tidak bisa dihapus (hanya nonaktif).

### Query rekonsiliasi
```sql
-- Produk yang saldo cache-nya menyimpang dari ledger
SELECT p.id, p.sku, p.name, p.stock_qty AS cached,
       COALESCE(SUM(i.qty_change), 0) AS ledger
FROM products p
LEFT JOIN stock_transaction_items i ON i.product_id = p.id
GROUP BY p.id, p.sku, p.name, p.stock_qty
HAVING cached <> ledger;
```
Versi CLI (`php database/reconcile.php`) mencetak tabel, exit code ≠ 0 bila ada selisih, dan **tidak** memperbaiki otomatis (koreksi harus lewat transaksi adjustment yang tercatat).

---

## 4. Strategi Migrasi & Seeder

### Migrasi (urutan penting karena FK)
| # | File | Isi |
|---|---|---|
| 001 | `001_create_users.php` | tabel `users` |
| 002 | `002_create_categories.php` | tabel `categories` |
| 003 | `003_create_stock_transactions.php` | header transaksi (tanpa `opening_transaction_id`) |
| 004 | `004_create_products.php` | `products` + `opening_transaction_id` |
| 005 | `005_create_stock_transaction_items.php` | ledger |
| 006 | `006_create_activity_logs.php` | log |
| 007 | `007_create_notifications.php` | notifikasi + reads |
| 008 | `008_create_settings.php` | settings |
| 009 | `009_create_login_attempts.php` | throttle |
| 010 | `010_create_user_remember_tokens.php` | remember-me |
| 011 | `011_add_indexes_and_checks.php` | index tambahan + CHECK + generated column (bila belum) |

Runner: `database/migrate.php` mencatat versi di tabel `migrations (id, migration, batch, executed_at)`; mendukung `migrate`, `status`, `rollback` (batch terakhir). Idempoten.

### Seeder
| Seeder | Isi |
|---|---|
| `UserSeeder` | 2 admin + 1 staff, password dari `.env`/argumen CLI (default demo hanya untuk lokal, `must_change_password=1` untuk produksi) |
| `CategorySeeder` | 5 kategori: ATK, Elektronik, Peralatan Kantor, Kebersihan, Konsumsi |
| `ProductSeeder` | 20 produk (SKU `ATK-001` dst.), 4 di antaranya low stock dan 1 out of stock |
| `StockTransactionSeeder` | transaksi tersebar 90 hari terakhir: ±14 masuk, ±14 keluar, multi-item; seluruh saldo dihitung dari ledger (bukan angka acak) |

Prinsip seeder: **stok akhir dihitung dari transaksi**, bukan ditulis manual. Setelah seeding, `reconcile` harus melaporkan 0 selisih — ini juga menjadi uji integritas Phase 2.

---

## 5. Catatan Kompatibilitas MySQL/MariaDB

- `CHECK` constraint ditegakkan MySQL ≥ 8.0.16 dan MariaDB ≥ 10.2.
- *Generated stored column* didukung keduanya; bila ada masalah pada shared hosting, gunakan alternatif yang dijelaskan di 2.3.
- `utf8mb4_unicode_ci` dipakai agar pencarian nama barang/kategori tidak sensitif huruf besar-kecil.
- Tidak memakai `JSON` tipe untuk data inti (hanya nilai setting bertipe json sebagai TEXT), agar kompatibel dengan MariaDB lama.
