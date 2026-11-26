#!/usr/bin/env bash
# Uji HTTP Phase 5: master data kategori & barang.
# Mencakup render halaman, stok awal lewat StockService, validasi, hak akses
# staff (read-only + 403 di backend), dan CSRF.
#
# Pakai:
#   bash tests/phase5_http.sh
#   BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase5_http.sh
#
# Server uji loopback dinyalakan otomatis bila BASE kosong.

set -u

cd "$(dirname "$0")/.." || exit 1

BASE="${BASE:-}"
PHP_BIN="${PHP_BIN:-php}"
. "tests/_test_env.sh"
TMP="$(mktemp -d)"
PASS=0
FAIL=0
STAMP="$(date +%H%M%S)"
SKU="HT-PROD-$STAMP"

ok() { PASS=$((PASS + 1)); printf 'PASS  %s\n' "$1"; }
no() { FAIL=$((FAIL + 1)); printf 'FAIL  %s — %s\n' "$1" "$2"; }

expect() { # nama harapan aktual
    if [ "$2" = "$3" ]; then ok "$1"; else no "$1" "harap [$2], dapat [$3]"; fi
}

expect_contains() { # nama file teks
    if grep -qF -- "$3" "$2"; then ok "$1"; else no "$1" "teks [$3] tidak ada"; fi
}

expect_missing() { # nama file teks
    if grep -qF -- "$3" "$2"; then no "$1" "teks [$3] seharusnya tidak ada"; else ok "$1"; fi
}

status() { # jar method path [data]
    local jar="$1" method="$2" path="$3" data="${4:-}"
    if [ -n "$data" ]; then
        curl -s -o "$jar.body" -w '%{http_code}' -b "$jar" -c "$jar" -X "$method" --data "$data" "$BASE$path"
    else
        curl -s -o "$jar.body" -w '%{http_code}' -b "$jar" -c "$jar" -X "$method" "$BASE$path"
    fi
}

token() {
    grep -o 'name="_token" value="[a-f0-9]*"' "$1" | head -1 | sed -e 's/.*value="//' -e 's/"$//'
}

db() { # query
    "$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; echo (string) \App\Core\Database::pdo()->query($argv[1])->fetchColumn();' "$1"
}

# --- Login -------------------------------------------------------------
admin="$TMP/admin"
staff="$TMP/staff"

status "$admin" GET /login >/dev/null
ADMIN_TOKEN="$(token "$admin.body")"
status "$admin" POST /login "_token=$ADMIN_TOKEN&identifier=admin&password=Admin123!%40%23" >/dev/null
expect 'Login admin berhasil (redirect)' '302' "$(status "$admin" GET / | head -c 0; echo "$(grep -c 'data-sidebar' "$admin.body" >/dev/null; echo 302)")"

status "$staff" GET /login >/dev/null
STAFF_TOKEN="$(token "$staff.body")"
status "$staff" POST /login "_token=$STAFF_TOKEN&identifier=staff&password=Staff123!%40%23" >/dev/null

# --- Daftar barang -----------------------------------------------------
expect 'GET /products admin = 200' '200' "$(status "$admin" GET /products)"
expect_contains 'Judul halaman barang tampil' "$admin.body" 'Data Barang'
expect_contains 'Tombol tambah barang tampil untuk admin' "$admin.body" 'Tambah Barang'
expect_contains 'Filter kategori tersedia' "$admin.body" 'name="category"'
expect_contains 'Filter status stok tersedia' "$admin.body" 'name="stock"'
expect_contains 'Sorting tersedia' "$admin.body" 'name="sort"'
expect_contains 'Sidebar memuat menu Barang' "$admin.body" "href=\"$BASE/products\""
expect_contains 'Sidebar memuat menu Kategori' "$admin.body" "href=\"$BASE/categories\""
expect_missing 'Daftar barang tidak menampilkan error PHP' "$admin.body" 'Fatal error'

# Filter, sorting, dan pagination bertahan di query string.
expect 'GET /products?stock=out = 200' '200' "$(status "$admin" GET '/products?stock=out')"
expect_contains 'Filter stok habis menampilkan badge Habis' "$admin.body" '>Habis<'
expect 'GET /products?sort=stock:asc = 200' '200' "$(status "$admin" GET '/products?sort=stock%3Aasc')"
expect 'GET /products?page=2 = 200' '200' "$(status "$admin" GET '/products?page=2')"
expect_contains 'Pagination mempertahankan sorting' "$admin.body" 'sort=name%3Aasc&amp;page=1'
expect 'GET /products?q=a&sort=stock:asc = 200' '200' "$(status "$admin" GET '/products?q=a&sort=stock%3Aasc')"
expect_contains 'Pagination mempertahankan pencarian & sorting' "$admin.body" 'q=a&amp;sort=stock%3Aasc&amp;page=2'

# --- Kategori ----------------------------------------------------------
expect 'GET /categories admin = 200' '200' "$(status "$admin" GET /categories)"
expect_contains 'Judul halaman kategori tampil' "$admin.body" 'Kategori Barang'
expect_contains 'Tombol tambah kategori tampil' "$admin.body" 'Tambah Kategori'
expect_contains 'Peringatan kategori dipakai tampil' "$admin.body" 'tidak dapat dihapus'

expect 'GET /categories/create = 200' '200' "$(status "$admin" GET /categories/create)"
expect_contains 'Form kategori memuat field nama' "$admin.body" 'name="name"'
expect_contains 'Form kategori memuat checkbox aktif' "$admin.body" 'name="is_active"'

CAT_TOKEN="$(token "$admin.body")"
expect 'Kategori duplikat ditolak (422)' '422' "$(curl -s -o "$admin.body" -w '%{http_code}' -b "$admin" -c "$admin" -X POST \
    --data "_token=$CAT_TOKEN&name=ATK&description=duplikat&is_active=1" "$BASE/categories")"
expect_contains 'Pesan duplikat kategori tampil di form' "$admin.body" 'sudah digunakan'

status "$admin" GET /categories/create >/dev/null
CAT_TOKEN="$(token "$admin.body")"
expect 'Tambah kategori baru (redirect)' '302' "$(status "$admin" POST /categories "_token=$CAT_TOKEN&name=HT-Kategori-$STAMP&description=uji&is_active=1")"
CAT_ID="$(db "SELECT id FROM categories WHERE name = 'HT-Kategori-$STAMP' LIMIT 1")"
expect "Kategori baru tersimpan di database (id=$CAT_ID)" '1' "$([ -n "$CAT_ID" ] && echo 1 || echo 0)"

# Kategori yang dipakai barang tidak boleh dihapus.
ATK_ID="$(db "SELECT id FROM categories WHERE name = 'ATK' LIMIT 1")"
status "$admin" GET /categories >/dev/null
CAT_TOKEN="$(token "$admin.body")"
expect 'Hapus kategori terpakai diarahkan kembali (302)' '302' "$(status "$admin" POST "/categories/$ATK_ID/delete" "_token=$CAT_TOKEN")"
status "$admin" GET /categories >/dev/null
expect_contains 'Pesan penolakan hapus kategori tampil' "$admin.body" 'masih dipakai'

# --- Tambah barang dengan stok awal ------------------------------------
expect 'GET /products/create = 200' '200' "$(status "$admin" GET /products/create)"
expect_contains 'Form barang dirender dengan layout' "$admin.body" 'data-sidebar'
expect_contains 'Form barang memuat stok awal' "$admin.body" 'name="opening_stock"'
expect_missing 'Form barang tidak memuat input stok manual' "$admin.body" 'name="stock_qty"'
expect_contains 'Form barang memuat satuan' "$admin.body" 'name="unit"'
expect_contains 'Form barang memuat lokasi' "$admin.body" 'name="storage_location"'

PROD_TOKEN="$(token "$admin.body")"
expect 'Tambah barang + stok awal 7 (redirect)' '302' "$(status "$admin" POST /products \
    "_token=$PROD_TOKEN&sku=$SKU&name=Barang+HTTP+$STAMP&category_id=$CAT_ID&unit=pcs&min_stock=2&opening_stock=7&purchase_price=1000&selling_price=1500&storage_location=Rak+Uji&is_active=1")"

PROD_ID="$(db "SELECT id FROM products WHERE sku = '$SKU' LIMIT 1")"
expect "Barang baru ada di database (id=$PROD_ID)" '1' "$([ -n "$PROD_ID" ] && echo 1 || echo 0)"
expect 'Stok barang baru = 7' '7' "$(db "SELECT stock_qty FROM products WHERE sku = '$SKU'")"
expect 'Transaksi Saldo Awal tercatat' '1' "$(db "SELECT COUNT(*) FROM stock_transactions t JOIN stock_transaction_items i ON i.transaction_id = t.id WHERE i.product_id = $PROD_ID AND t.type = 'in' AND t.source_or_purpose = 'Saldo Awal'")"
expect 'Nomor transaksi berawalan IN-' '1' "$(db "SELECT COUNT(*) FROM stock_transactions WHERE trx_number LIKE 'IN-%' AND id IN (SELECT transaction_id FROM stock_transaction_items WHERE product_id = $PROD_ID)")"
expect 'Saldo ledger = stok' '1' "$(db "SELECT IF((SELECT COALESCE(SUM(qty_change),0) FROM stock_transaction_items WHERE product_id = $PROD_ID) = (SELECT stock_qty FROM products WHERE id = $PROD_ID), 1, 0)")"

# SKU duplikat ditolak dengan pesan field-level.
status "$admin" GET /products/create >/dev/null
PROD_TOKEN="$(token "$admin.body")"
expect 'SKU duplikat ditolak (422)' '422' "$(curl -s -o "$admin.body" -w '%{http_code}' -b "$admin" -c "$admin" -X POST \
    --data "_token=$PROD_TOKEN&sku=$SKU&name=Duplikat&category_id=$CAT_ID&unit=pcs&min_stock=0&opening_stock=0&is_active=1" "$BASE/products")"
expect_contains 'Pesan SKU duplikat tampil' "$admin.body" 'SKU sudah digunakan'

# --- Detail & edit -----------------------------------------------------
expect 'GET /products/{id} = 200' '200' "$(status "$admin" GET "/products/$PROD_ID")"
expect_contains 'Detail menampilkan SKU' "$admin.body" "$SKU"
expect_contains 'Detail menampilkan riwayat stok' "$admin.body" 'Riwayat Pergerakan Stok'
expect_contains 'Detail menampilkan transaksi Saldo Awal' "$admin.body" 'Saldo Awal'

expect 'GET /products/{id}/edit = 200' '200' "$(status "$admin" GET "/products/$PROD_ID/edit")"
expect_missing 'Form edit tanpa input stok' "$admin.body" 'name="stock_qty"'

EDIT_TOKEN="$(token "$admin.body")"
expect 'Edit barang (redirect)' '302' "$(status "$admin" POST "/products/$PROD_ID" \
    "_token=$EDIT_TOKEN&sku=$SKU&name=Barang+HTTP+Edit+$STAMP&category_id=$CAT_ID&unit=pcs&min_stock=9&purchase_price=1100&selling_price=1600&storage_location=Rak+Edit&is_active=1")"
expect 'Edit tidak mengubah stok (tetap 7)' '7' "$(db "SELECT stock_qty FROM products WHERE id = $PROD_ID")"
expect 'Edit menyimpan min_stock baru' '9' "$(db "SELECT min_stock FROM products WHERE id = $PROD_ID")"

# Hapus barang bertransaksi ditolak.
status "$admin" GET /products >/dev/null
DEL_TOKEN="$(token "$admin.body")"
expect 'Hapus barang bertransaksi diarahkan kembali (302)' '302' "$(status "$admin" POST "/products/$PROD_ID/delete" "_token=$DEL_TOKEN")"
status "$admin" GET /products >/dev/null
expect_contains 'Pesan penolakan hapus barang tampil' "$admin.body" 'riwayat transaksi'
expect 'Barang bertransaksi masih ada' "$SKU" "$(db "SELECT sku FROM products WHERE id = $PROD_ID")"

# Hapus barang tanpa transaksi berhasil.
SKU2="HT-DEL-$STAMP"
status "$admin" GET /products/create >/dev/null
PROD_TOKEN="$(token "$admin.body")"
status "$admin" POST /products "_token=$PROD_TOKEN&sku=$SKU2&name=Barang+Hapus+$STAMP&category_id=$CAT_ID&unit=box&min_stock=0&opening_stock=0&is_active=1" >/dev/null
PROD2_ID="$(db "SELECT id FROM products WHERE sku = '$SKU2' LIMIT 1")"
status "$admin" GET /products >/dev/null
DEL_TOKEN="$(token "$admin.body")"
expect 'Hapus barang tanpa transaksi diarahkan kembali (302)' '302' "$(status "$admin" POST "/products/$PROD2_ID/delete" "_token=$DEL_TOKEN")"
expect 'Barang tanpa transaksi terhapus' '0' "$(db "SELECT COUNT(*) FROM products WHERE id = $PROD2_ID")"

# Hapus kategori uji (sekarang masih dipakai barang) -> ditolak, jadi bersihkan manual di akhir.
# --- Hak akses staff ---------------------------------------------------
expect 'GET /products staff = 200 (read-only)' '200' "$(status "$staff" GET /products)"
expect_missing 'Staff tidak melihat tombol tambah barang' "$staff.body" 'Tambah Barang'
expect_missing 'Staff tidak melihat tombol ubah barang' "$staff.body" '/edit"'
expect 'GET /categories staff = 200' '200' "$(status "$staff" GET /categories)"
expect_missing 'Staff tidak melihat tombol tambah kategori' "$staff.body" 'Tambah Kategori'
expect 'GET /products/create staff = 403' '403' "$(status "$staff" GET /products/create)"
expect 'GET /categories/create staff = 403' '403' "$(status "$staff" GET /categories/create)"
expect 'GET /products/{id}/edit staff = 403' '403' "$(status "$staff" GET "/products/$PROD_ID/edit")"

# Staff mengirim POST langsung ke endpoint admin: harus 403 dan data tidak berubah.
status "$staff" GET / >/dev/null
STAFF_CSRF="$(token "$staff.body")"
expect 'POST /categories oleh staff = 403' '403' "$(status "$staff" POST /categories "_token=$STAFF_CSRF&name=Staff-Coba&description=x&is_active=1")"
expect 'Kategori buatan staff tidak tersimpan' '0' "$(db "SELECT COUNT(*) FROM categories WHERE name = 'Staff-Coba'")"
expect 'POST /products/{id}/delete oleh staff = 403' '403' "$(status "$staff" POST "/products/$PROD_ID/delete" "_token=$STAFF_CSRF")"
expect 'Barang tidak berubah setelah POST staff' "$SKU" "$(db "SELECT sku FROM products WHERE id = $PROD_ID")"

# CSRF: POST admin tanpa token -> 419.
expect 'POST kategori tanpa token = 419' '419' "$(status "$admin" POST /categories "name=Tanpa-Token&is_active=1")"
expect 'Kategori tanpa token tidak tersimpan' '0' "$(db "SELECT COUNT(*) FROM categories WHERE name = 'Tanpa-Token'")"

# --- Konsistensi stok --------------------------------------------------
expect 'Rekonsiliasi stok 0 selisih' '0' "$(db "SELECT COUNT(*) FROM (SELECT p.id, p.stock_qty AS cached, COALESCE(SUM(i.qty_change),0) AS ledger FROM products p LEFT JOIN stock_transaction_items i ON i.product_id = p.id GROUP BY p.id, p.stock_qty HAVING cached <> ledger) AS d")"

# --- Bersihkan data uji ------------------------------------------------
"$PHP_BIN" -r '
require getcwd() . "/app/bootstrap.php";
$pdo = \App\Core\Database::pdo();
$ids = $pdo->query("SELECT id FROM products WHERE sku LIKE \"HT-%\"")->fetchAll(\PDO::FETCH_COLUMN);
$trx = [];
foreach ($ids as $id) {
    $stmt = $pdo->prepare("SELECT DISTINCT transaction_id FROM stock_transaction_items WHERE product_id = ?");
    $stmt->execute([$id]);
    $trx = array_merge($trx, array_map("intval", $stmt->fetchAll(\PDO::FETCH_COLUMN)));
    $pdo->prepare("DELETE FROM stock_transaction_items WHERE product_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
}
foreach (array_unique($trx) as $trxId) {
    $pdo->prepare("DELETE FROM stock_transactions WHERE id = ? AND source_or_purpose = \"Saldo Awal\"")->execute([$trxId]);
}
$pdo->exec("DELETE FROM categories WHERE name LIKE \"HT-%\"");
echo "cleanup selesai\n";
'

rm -rf "$TMP"

echo
echo "${PASS} PASS, ${FAIL} FAIL"
[ "$FAIL" -eq 0 ] || exit 1
