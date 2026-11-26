#!/usr/bin/env bash
# Uji HTTP Phase 6: transaksi stok (masuk/keluar multi-item, riwayat, koreksi).
# Mencakup validasi, stok tidak boleh negatif, rollback, hak akses staff,
# CSRF, dan konsistensi stok.
#
# Pakai:
#   bash tests/phase6_http.sh
#   BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase6_http.sh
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
SKU_A="HT-TRX-A-$STAMP"
SKU_B="HT-TRX-B-$STAMP"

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

status "$staff" GET /login >/dev/null
STAFF_TOKEN="$(token "$staff.body")"
status "$staff" POST /login "_token=$STAFF_TOKEN&identifier=staff&password=Staff123!%40%23" >/dev/null

# --- Riwayat transaksi ------------------------------------------------
expect 'GET /transactions admin = 200' '200' "$(status "$admin" GET /transactions)"
expect_contains 'Judul riwayat tampil' "$admin.body" 'Riwayat Transaksi'
expect_contains 'Sidebar memuat menu Transaksi Stok' "$admin.body" "href=\"$BASE/transactions\""
expect_contains 'Tombol barang masuk tampil untuk admin' "$admin.body" 'Barang Masuk'
expect_contains 'Tombol barang keluar tampil untuk admin' "$admin.body" 'Barang Keluar'
expect_contains 'Filter jenis tersedia' "$admin.body" 'name="type"'
expect_contains 'Filter tanggal mulai tersedia' "$admin.body" 'name="date_from"'
expect_contains 'Filter tanggal akhir tersedia' "$admin.body" 'name="date_to"'
expect_contains 'Filter pengguna tersedia' "$admin.body" 'name="user"'
expect_contains 'Sorting tersedia' "$admin.body" 'name="sort"'
expect_missing 'Riwayat tidak menampilkan error PHP' "$admin.body" 'Fatal error'

expect 'GET /transactions?type=in = 200' '200' "$(status "$admin" GET '/transactions?type=in')"
expect_contains 'Filter jenis masuk menampilkan badge' "$admin.body" 'Barang Masuk'
expect 'GET /transactions?type=reversal = 200' '200' "$(status "$admin" GET '/transactions?type=reversal')"
expect 'GET /transactions?date_from&date_to = 200' '200' "$(status "$admin" GET "/transactions?date_from=$(date +%Y-%m-%d)&date_to=$(date +%Y-%m-%d)")"
expect 'GET /transactions?user=1 = 200' '200' "$(status "$admin" GET '/transactions?user=1')"
expect 'GET /transactions?q=tidak-ada = 200 (kosong)' '200' "$(status "$admin" GET '/transactions?q=zzz-tidak-ada')"
expect_contains 'Pencarian tanpa hasil menampilkan empty state' "$admin.body" 'Transaksi tidak ditemukan'
expect 'GET /transactions/999999 = 404' '404' "$(status "$admin" GET '/transactions/999999')"

# --- Form transaksi ----------------------------------------------------
expect 'GET /transactions/in/create = 200' '200' "$(status "$admin" GET /transactions/in/create)"
expect_contains 'Form barang masuk memuat layout' "$admin.body" 'data-sidebar'
expect_contains 'Form barang masuk memuat baris item' "$admin.body" 'name="items[0][product_id]"'
expect_contains 'Form barang masuk memuat tombol tambah baris' "$admin.body" 'Tambah Baris'
expect_contains 'Form barang masuk memuat harga satuan' "$admin.body" 'name="items[0][unit_cost]"'
expect_contains 'Form barang masuk memuat sumber barang' "$admin.body" 'Sumber Barang'

expect 'GET /transactions/out/create = 200' '200' "$(status "$admin" GET /transactions/out/create)"
expect_contains 'Form barang keluar memuat tujuan penggunaan' "$admin.body" 'Tujuan Penggunaan'
expect_missing 'Form barang keluar tanpa harga satuan' "$admin.body" 'items[0][unit_cost]'

# --- Siapkan barang uji ------------------------------------------------
status "$admin" GET /products/create >/dev/null
PROD_TOKEN="$(token "$admin.body")"
status "$admin" POST /products "_token=$PROD_TOKEN&sku=$SKU_A&name=Barang+Transaksi+A+$STAMP&category_id=1&unit=pcs&min_stock=2&opening_stock=10&is_active=1" >/dev/null

status "$admin" GET /products/create >/dev/null
PROD_TOKEN="$(token "$admin.body")"
status "$admin" POST /products "_token=$PROD_TOKEN&sku=$SKU_B&name=Barang+Transaksi+B+$STAMP&category_id=1&unit=box&min_stock=1&opening_stock=5&is_active=1" >/dev/null

PA="$(db "SELECT id FROM products WHERE sku = '$SKU_A' LIMIT 1")"
PB="$(db "SELECT id FROM products WHERE sku = '$SKU_B' LIMIT 1")"
expect "Barang uji A tersedia (id=$PA)" '1' "$([ -n "$PA" ] && echo 1 || echo 0)"
expect "Barang uji B tersedia (id=$PB)" '1' "$([ -n "$PB" ] && echo 1 || echo 0)"

# --- Barang keluar 2 item ---------------------------------------------
status "$admin" GET /transactions/out/create >/dev/null
OUT_TOKEN="$(token "$admin.body")"
OUT_DATA="_token=$OUT_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Pemakaian+uji+$STAMP&recipient=Divisi+Uji&notes=Uji+phase+6&items[0][product_id]=$PA&items[0][qty]=3&items[1][product_id]=$PB&items[1][qty]=2"
expect 'Simpan barang keluar 2 item (redirect)' '302' "$(status "$admin" POST /transactions/out "$OUT_DATA")"

OUT_ID="$(db "SELECT t.id FROM stock_transactions t JOIN stock_transaction_items i ON i.transaction_id = t.id WHERE i.product_id = $PA AND t.type = 'out' ORDER BY t.id DESC LIMIT 1")"
expect "Dokumen keluar tersimpan (id=$OUT_ID)" '1' "$([ -n "$OUT_ID" ] && echo 1 || echo 0)"
expect 'Stok A turun 10 - 3 = 7' '7' "$(db "SELECT stock_qty FROM products WHERE id = $PA")"
expect 'Stok B turun 5 - 2 = 3' '3' "$(db "SELECT stock_qty FROM products WHERE id = $PB")"
expect 'Header total_lines = 2' '2' "$(db "SELECT total_lines FROM stock_transactions WHERE id = $OUT_ID")"
expect 'Header total_qty = 5' '5' "$(db "SELECT total_qty FROM stock_transactions WHERE id = $OUT_ID")"
expect 'Header status posted' 'posted' "$(db "SELECT status FROM stock_transactions WHERE id = $OUT_ID")"
expect 'Ledger A before 10 after 7' '10-7' "$(db "SELECT CONCAT(stock_before,'-',stock_after) FROM stock_transaction_items WHERE transaction_id = $OUT_ID AND product_id = $PA")"
expect 'Ledger B before 5 after 3' '5-3' "$(db "SELECT CONCAT(stock_before,'-',stock_after) FROM stock_transaction_items WHERE transaction_id = $OUT_ID AND product_id = $PB")"
expect 'Qty change A = -3' '-3' "$(db "SELECT qty_change FROM stock_transaction_items WHERE transaction_id = $OUT_ID AND product_id = $PA")"

OUT_NUMBER="$(db "SELECT trx_number FROM stock_transactions WHERE id = $OUT_ID")"
status "$admin" GET /transactions >/dev/null
expect_contains 'Flash sukses transaksi tampil' "$admin.body" 'berhasil disimpan'

status "$admin" GET /transactions >/dev/null
expect_contains 'Riwayat memuat nomor dokumen baru' "$admin.body" "$OUT_NUMBER"

expect 'GET /transactions/{id} = 200' '200' "$(status "$admin" GET "/transactions/$OUT_ID")"
expect_contains 'Detail memuat nomor dokumen' "$admin.body" "$OUT_NUMBER"
expect_contains 'Detail memuat tabel baris barang' "$admin.body" 'Baris Barang'
expect_contains 'Detail barang keluar memuat tujuan' "$admin.body" 'Pemakaian uji'

status "$admin" GET "/products/$PA" >/dev/null
expect_contains 'Riwayat barang memuat dokumen keluar' "$admin.body" "$OUT_NUMBER"

# --- Validasi: stok tidak boleh negatif -------------------------------
HEADERS_BEFORE="$(db 'SELECT COUNT(*) FROM stock_transactions')"
status "$admin" GET /transactions/out/create >/dev/null
OUT_TOKEN="$(token "$admin.body")"
expect 'Keluar melebihi stok ditolak (422)' '422' "$(status "$admin" POST /transactions/out \
    "_token=$OUT_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Uji+oversell&items[0][product_id]=$PA&items[0][qty]=999")"
expect_contains 'Pesan stok tersedia tampil di form' "$admin.body" 'Stok tersedia'
expect 'Stok A tetap 7 setelah penolakan' '7' "$(db "SELECT stock_qty FROM products WHERE id = $PA")"
expect 'Tidak ada dokumen baru setelah penolakan' "$HEADERS_BEFORE" "$(db 'SELECT COUNT(*) FROM stock_transactions')"

# --- Validasi lain -----------------------------------------------------
status "$admin" GET /transactions/out/create >/dev/null
OUT_TOKEN="$(token "$admin.body")"
expect 'Barang duplikat dalam satu dokumen ditolak (422)' '422' "$(status "$admin" POST /transactions/out \
    "_token=$OUT_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Uji+duplikat&items[0][product_id]=$PA&items[0][qty]=1&items[1][product_id]=$PA&items[1][qty]=2")"
expect_contains 'Pesan duplikat barang tampil' "$admin.body" 'tidak boleh muncul lebih dari sekali'

status "$admin" GET /transactions/out/create >/dev/null
OUT_TOKEN="$(token "$admin.body")"
expect 'Jumlah nol ditolak (422)' '422' "$(status "$admin" POST /transactions/out \
    "_token=$OUT_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Uji+nol&items[0][product_id]=$PA&items[0][qty]=0")"
expect_contains 'Pesan jumlah harus > 0 tampil' "$admin.body" 'lebih besar dari nol'

status "$admin" GET /transactions/out/create >/dev/null
OUT_TOKEN="$(token "$admin.body")"
expect 'Tanpa barang sama sekali ditolak (422)' '422' "$(status "$admin" POST /transactions/out \
    "_token=$OUT_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Uji+kosong&items[0][product_id]=&items[0][qty]=")"
expect_contains 'Pesan minimal satu barang tampil' "$admin.body" 'Minimal satu barang'

status "$admin" GET /transactions/out/create >/dev/null
OUT_TOKEN="$(token "$admin.body")"
expect 'Tanpa tujuan penggunaan ditolak (422)' '422' "$(status "$admin" POST /transactions/out \
    "_token=$OUT_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=&items[0][product_id]=$PA&items[0][qty]=1")"
expect_contains 'Pesan tujuan wajib diisi tampil' "$admin.body" 'Tujuan penggunaan wajib diisi'

status "$admin" GET /transactions/in/create >/dev/null
IN_TOKEN="$(token "$admin.body")"
expect 'Tanggal masa depan ditolak (422)' '422' "$(status "$admin" POST /transactions/in \
    "_token=$IN_TOKEN&trx_date=2099-12-31&source_or_purpose=Uji+masa+depan&items[0][product_id]=$PA&items[0][qty]=1")"
expect_contains 'Pesan tanggal masa depan tampil' "$admin.body" 'masa depan'

# --- CSRF --------------------------------------------------------------
expect 'POST transaksi tanpa token = 419' '419' "$(status "$admin" POST /transactions/out \
    "trx_date=$(date +%Y-%m-%d)&source_or_purpose=Tanpa+token&items[0][product_id]=$PA&items[0][qty]=1")"
expect 'Tidak ada dokumen tanpa token' "$HEADERS_BEFORE" "$(db 'SELECT COUNT(*) FROM stock_transactions')"

# --- Koreksi transaksi -------------------------------------------------
status "$admin" GET "/transactions/$OUT_ID" >/dev/null
REV_TOKEN="$(token "$admin.body")"

# Alasan kurang dari 10 karakter harus ditolak sebelum dokumen koreksi dibuat.
status "$admin" POST "/transactions/$OUT_ID/reverse" "_token=$REV_TOKEN&reversal_reason=lima%21" >/dev/null
expect 'Alasan koreksi < 10 karakter ditolak' 'posted' "$(db "SELECT status FROM stock_transactions WHERE id = $OUT_ID")"
expect 'Tidak ada dokumen koreksi untuk alasan pendek' '0' "$(db "SELECT COUNT(*) FROM stock_transactions WHERE reversal_of_id = $OUT_ID")"
status "$admin" GET "/transactions/$OUT_ID" >/dev/null
expect_contains 'Pesan alasan minimal 10 karakter tampil' "$admin.body" 'minimal 10 karakter'

expect 'Koreksi transaksi (redirect)' '302' "$(status "$admin" POST "/transactions/$OUT_ID/reverse" "_token=$REV_TOKEN&reversal_reason=Salah+input+jumlah+keluar")"

REV_ID="$(db "SELECT id FROM stock_transactions WHERE reversal_of_id = $OUT_ID LIMIT 1")"
REV_NUMBER="$(db "SELECT trx_number FROM stock_transactions WHERE id = $REV_ID")"
expect "Dokumen koreksi tersimpan (id=$REV_ID)" '1' "$([ -n "$REV_ID" ] && echo 1 || echo 0)"
expect 'Dokumen koreksi berawalan REV-' '1' "$(db "SELECT trx_number LIKE 'REV-%' FROM stock_transactions WHERE id = $REV_ID")"
expect 'Transaksi asli berstatus reversed' 'reversed' "$(db "SELECT status FROM stock_transactions WHERE id = $OUT_ID")"
expect 'Transaksi asli tidak dihapus' '1' "$(db "SELECT COUNT(*) FROM stock_transactions WHERE id = $OUT_ID")"
expect 'Stok A kembali 10' '10' "$(db "SELECT stock_qty FROM products WHERE id = $PA")"
expect 'Stok B kembali 5' '5' "$(db "SELECT stock_qty FROM products WHERE id = $PB")"
expect 'Koreksi tercatat type reversal' 'reversal' "$(db "SELECT type FROM stock_transactions WHERE id = $REV_ID")"

status "$admin" GET "/transactions/$OUT_ID" >/dev/null
expect_contains 'Detail asli menampilkan status Dikoreksi' "$admin.body" 'Dikoreksi'
expect_contains 'Detail asli menampilkan alasan koreksi' "$admin.body" 'Salah input jumlah keluar'
expect_contains 'Detail asli menautkan dokumen koreksi' "$admin.body" "$REV_NUMBER"
expect_missing 'Detail asli tidak menampilkan form koreksi lagi' "$admin.body" 'Koreksi Sekarang'

expect 'GET detail koreksi = 200' '200' "$(status "$admin" GET "/transactions/$REV_ID")"
expect_contains 'Detail koreksi menautkan transaksi asli' "$admin.body" "$OUT_NUMBER"

# Koreksi ganda ditolak.
status "$admin" GET "/transactions/$OUT_ID" >/dev/null
REV_TOKEN="$(token "$admin.body")"
status "$admin" POST "/transactions/$OUT_ID/reverse" "_token=$REV_TOKEN&reversal_reason=Coba+lagi+sekali" >/dev/null
status "$admin" GET "/transactions/$OUT_ID" >/dev/null
expect_contains 'Pesan koreksi ganda tampil' "$admin.body" 'sudah pernah dikoreksi'
expect 'Tidak ada dokumen koreksi kedua' '1' "$(db "SELECT COUNT(*) FROM stock_transactions WHERE reversal_of_id = $OUT_ID")"

# --- Koreksi masuk ditolak bila stok tidak cukup -----------------------
SKU_C="HT-TRX-C-$STAMP"
status "$admin" GET /products/create >/dev/null
PROD_TOKEN="$(token "$admin.body")"
status "$admin" POST /products "_token=$PROD_TOKEN&sku=$SKU_C&name=Barang+Transaksi+C+$STAMP&category_id=1&unit=pcs&min_stock=0&opening_stock=2&is_active=1" >/dev/null
PC="$(db "SELECT id FROM products WHERE sku = '$SKU_C' LIMIT 1")"
OPENING_TRX="$(db "SELECT opening_transaction_id FROM products WHERE id = $PC")"

status "$admin" GET /transactions/out/create >/dev/null
OUT_TOKEN="$(token "$admin.body")"
status "$admin" POST /transactions/out "_token=$OUT_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Habiskan+stok+C&items[0][product_id]=$PC&items[0][qty]=2" >/dev/null
expect 'Stok C habis (0)' '0' "$(db "SELECT stock_qty FROM products WHERE id = $PC")"

status "$admin" GET "/transactions/$OPENING_TRX" >/dev/null
REV_TOKEN="$(token "$admin.body")"
status "$admin" POST "/transactions/$OPENING_TRX/reverse" "_token=$REV_TOKEN&reversal_reason=Batalkan+saldo+awal" >/dev/null
status "$admin" GET "/transactions/$OPENING_TRX" >/dev/null
expect_contains 'Pesan koreksi stok tidak cukup tampil' "$admin.body" 'tidak cukup'
expect 'Stok C tetap 0' '0' "$(db "SELECT stock_qty FROM products WHERE id = $PC")"
expect 'Transaksi saldo awal tetap posted' 'posted' "$(db "SELECT status FROM stock_transactions WHERE id = $OPENING_TRX")"

# --- Hak akses staff ---------------------------------------------------
expect 'GET /transactions staff = 200' '200' "$(status "$staff" GET /transactions)"
expect_missing 'Staff tidak melihat tombol barang masuk' "$staff.body" 'transactions/in/create'
expect_missing 'Staff tidak melihat tombol barang keluar' "$staff.body" 'transactions/out/create'
expect 'GET /transactions/out/create staff = 403' '403' "$(status "$staff" GET /transactions/out/create)"
expect 'GET /transactions/in/create staff = 403' '403' "$(status "$staff" GET /transactions/in/create)"
expect 'GET /transactions/{id} staff = 200' '200' "$(status "$staff" GET "/transactions/$REV_ID")"
expect_missing 'Staff tidak melihat form koreksi' "$staff.body" 'Koreksi Sekarang'

status "$staff" GET / >/dev/null
STAFF_CSRF="$(token "$staff.body")"
STAFF_HEADERS_BEFORE="$(db 'SELECT COUNT(*) FROM stock_transactions')"
expect 'POST transaksi oleh staff = 403' '403' "$(status "$staff" POST /transactions/out \
    "_token=$STAFF_CSRF&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Coba+staff&items[0][product_id]=$PA&items[0][qty]=1")"
expect 'Dokumen staff tidak tersimpan' "$STAFF_HEADERS_BEFORE" "$(db 'SELECT COUNT(*) FROM stock_transactions')"

expect 'POST koreksi oleh staff = 403' '403' "$(status "$staff" POST "/transactions/$REV_ID/reverse" \
    "_token=$STAFF_CSRF&reversal_reason=Coba+staff")"
expect 'Koreksi staff tidak menambah dokumen' '0' "$(db "SELECT COUNT(*) FROM stock_transactions WHERE reversal_of_id = $REV_ID")"
expect 'Stok A tidak berubah oleh staff' '10' "$(db "SELECT stock_qty FROM products WHERE id = $PA")"

# --- Konsistensi stok --------------------------------------------------
expect 'Rekonsiliasi stok 0 selisih' '0' "$(db "SELECT COUNT(*) FROM (SELECT p.id, p.stock_qty AS cached, COALESCE(SUM(i.qty_change),0) AS ledger FROM products p LEFT JOIN stock_transaction_items i ON i.product_id = p.id GROUP BY p.id, p.stock_qty HAVING cached <> ledger) AS d")"
expect 'Tidak ada stok negatif' '0' "$(db 'SELECT COUNT(*) FROM products WHERE stock_qty < 0')"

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
    $pdo->prepare("UPDATE products SET opening_transaction_id = NULL WHERE id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
}
if ($trx !== []) {
    $in = implode(",", array_fill(0, count($trx), "?"));
    $pdo->prepare("UPDATE stock_transactions SET reversal_of_id = NULL WHERE id IN ({$in})")->execute($trx);
    $pdo->prepare("DELETE FROM stock_transactions WHERE id IN ({$in})")->execute($trx);
}
echo "cleanup selesai\n";
'

rm -rf "$TMP"

echo
echo "${PASS} PASS, ${FAIL} FAIL"
[ "$FAIL" -eq 0 ] || exit 1
