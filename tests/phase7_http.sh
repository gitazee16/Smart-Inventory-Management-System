#!/usr/bin/env bash
# Uji HTTP Phase 7: dashboard 7 kartu, 3 grafik + endpoint periode,
# lonceng notifikasi, status baca per pengguna, dan resolusi otomatis.
#
# Pakai:
#   bash tests/phase7_http.sh
#   BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase7_http.sh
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
SKU="HT-NOTIF-$STAMP"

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
        curl -s -D "$jar.headers" -o "$jar.body" -w '%{http_code}' -b "$jar" -c "$jar" -X "$method" --data "$data" "$BASE$path"
    else
        curl -s -D "$jar.headers" -o "$jar.body" -w '%{http_code}' -b "$jar" -c "$jar" -X "$method" "$BASE$path"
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

# Suite ini menguji kondisi notifikasi kosong; bersihkan sisa suite sebelumnya.
"$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; $pdo = \App\Core\Database::pdo(); $pdo->exec("DELETE FROM notification_reads"); $pdo->exec("DELETE FROM notifications");'

# --- Dashboard ---------------------------------------------------------
expect 'GET / admin = 200' '200' "$(status "$admin" GET /)"
expect_contains 'Kartu Produk Aktif tampil' "$admin.body" 'Produk Aktif'
expect_contains 'Kartu Total Unit Stok tampil' "$admin.body" 'Total Unit Stok'
expect_contains 'Kartu Stok Menipis tampil' "$admin.body" 'Stok Menipis'
expect_contains 'Kartu Stok Habis tampil' "$admin.body" 'Stok Habis'
expect_contains 'Kartu Transaksi Bulan Ini tampil' "$admin.body" 'Transaksi Bulan Ini'
expect_contains 'Kartu Unit Keluar Bulan Ini tampil' "$admin.body" 'Unit Keluar Bulan Ini'
expect_contains 'Kartu Pengguna Aktif tampil' "$admin.body" 'Pengguna Aktif'
expect_contains 'Grafik bulanan 12 bulan tampil' "$admin.body" 'Pergerakan Stok 12 Bulan Terakhir'
expect_contains 'Grafik distribusi kategori tampil' "$admin.body" 'Distribusi Stok per Kategori'
expect_contains 'Grafik tren transaksi tampil' "$admin.body" 'Tren Transaksi'
expect_contains 'Canvas grafik bulanan ada' "$admin.body" 'id="stockChart"'
expect_contains 'Canvas grafik kategori ada' "$admin.body" 'id="categoryChart"'
expect_contains 'Canvas grafik tren ada' "$admin.body" 'id="trendChart"'
expect_contains 'Pemilih periode grafik ada' "$admin.body" 'id="chartPeriod"'
expect_contains 'Data grafik awal dikirim ke halaman' "$admin.body" '"labels":["'
expect_contains 'Tabel stok perlu perhatian tampil' "$admin.body" 'Stok Perlu Perhatian'
expect_contains 'Panel paling sering keluar tampil' "$admin.body" 'Paling Sering Keluar'
expect_contains 'Ringkasan aktivitas tampil' "$admin.body" 'Ringkasan Aktivitas'
expect_contains 'Aksi cepat barang masuk tampil untuk admin' "$admin.body" '/transactions/in/create'
expect_contains 'Lonceng notifikasi ada' "$admin.body" 'aria-label="Notifikasi"'
expect_contains 'Menu notifikasi ada di sidebar' "$admin.body" "href=\"$BASE/notifications\""
expect_missing 'Dashboard tanpa error PHP' "$admin.body" 'Fatal error'
expect_missing 'Dashboard tanpa warning PHP' "$admin.body" 'Warning:'

expect 'GET / staff = 200' '200' "$(status "$staff" GET /)"
expect_contains 'Staff melihat kartu ringkasan' "$staff.body" 'Total Unit Stok'
expect_contains 'Staff melihat ringkasan aktivitas' "$staff.body" 'Ringkasan Aktivitas'

# --- Endpoint grafik ---------------------------------------------------
expect 'GET /api/dashboard/charts = 200' '200' "$(status "$admin" GET /api/dashboard/charts)"
expect_contains 'Respons default period 30' "$admin.body" '"period":30'
expect_contains 'Respons memuat monthly' "$admin.body" '"monthly"'
expect_contains 'Respons memuat categories' "$admin.body" '"categories"'
expect_contains 'Respons memuat trend' "$admin.body" '"trend"'
expect_contains 'Respons bertipe JSON' "$admin.headers" 'Content-Type: application/json'
expect_contains 'Respons grafik tidak di-cache' "$admin.headers" 'Cache-Control: no-store'

expect 'GET charts?period=90 = 200' '200' "$(status "$admin" GET '/api/dashboard/charts?period=90')"
expect_contains 'Period 90 diterapkan' "$admin.body" '"period":90'
TREND_LABELS="$("$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; $c = \App\Services\DashboardService::charts("90"); echo count($c["trend"]["labels"]);')"
expect 'Tren 90 hari berisi 90 label harian' '90' "$TREND_LABELS"

expect 'GET charts?period=365 = 200' '200' "$(status "$admin" GET '/api/dashboard/charts?period=365')"
expect_contains 'Period 365 memakai bucket bulanan' "$admin.body" '"unit":"bulanan"'
expect_contains 'Period 365 diterapkan' "$admin.body" '"period":365'

expect 'GET charts?period=abc = 200 (fallback 30)' '200' "$(status "$admin" GET '/api/dashboard/charts?period=abc')"
expect_contains 'Periode tidak valid jatuh ke 30' "$admin.body" '"period":30'

guest="$TMP/guest"
expect 'GET charts tanpa login = 302 (redirect)' '302' "$(status "$guest" GET /api/dashboard/charts)"
expect_missing 'Respons tanpa login tidak memuat data grafik' "$guest.body" '"monthly"'

# --- Notifikasi belum ada ---------------------------------------------
expect 'GET /notifications admin = 200' '200' "$(status "$admin" GET /notifications)"
expect_contains 'Halaman notifikasi memakai layout' "$admin.body" 'data-sidebar'
expect_contains 'Empty state notifikasi tampil' "$admin.body" 'Belum ada notifikasi'
expect_missing 'Belum ada badge notifikasi di dashboard' "$admin.body" 'data-notification-badge'

# --- Picu notifikasi low stock ----------------------------------------
status "$admin" GET /products/create >/dev/null
PROD_TOKEN="$(token "$admin.body")"
status "$admin" POST /products \
    "_token=$PROD_TOKEN&sku=$SKU&name=Barang+Notif+$STAMP&category_id=1&unit=pcs&min_stock=5&opening_stock=10&is_active=1" >/dev/null
PROD_ID="$(db "SELECT id FROM products WHERE sku = '$SKU' LIMIT 1")"

status "$admin" GET /transactions/out/create >/dev/null
OUT_TOKEN="$(token "$admin.body")"
status "$admin" POST /transactions/out \
    "_token=$OUT_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Uji+notifikasi+$STAMP&items[0][product_id]=$PROD_ID&items[0][qty]=6" >/dev/null

NOTE_ID="$(db "SELECT id FROM notifications WHERE product_id = $PROD_ID LIMIT 1")"
expect "Notifikasi low stock tersimpan (id=$NOTE_ID)" '1' "$([ -n "$NOTE_ID" ] && echo 1 || echo 0)"
expect 'Stok produk uji = 4' '4' "$(db "SELECT stock_qty FROM products WHERE id = $PROD_ID")"

status "$admin" GET / >/dev/null
expect_contains 'Badge notifikasi tampil di dashboard admin' "$admin.body" 'data-notification-badge'
expect_contains 'Dropdown lonceng memuat judul notifikasi' "$admin.body" 'Stok menipis'

status "$staff" GET / >/dev/null
expect_contains 'Badge notifikasi tampil juga untuk staff' "$staff.body" 'data-notification-badge'

status "$admin" GET /notifications >/dev/null
expect_contains 'Halaman notifikasi memuat barang uji' "$admin.body" "Barang Notif $STAMP"
expect_contains 'Notifikasi berstatus Baru' "$admin.body" '>Baru<'
expect_contains 'Tombol tandai semua dibaca ada' "$admin.body" 'Tandai Semua Dibaca'

# --- Tandai dibaca (per pengguna) -------------------------------------
READ_TOKEN="$(token "$admin.body")"
expect 'POST tandai satu notifikasi (redirect)' '302' "$(status "$admin" POST "/notifications/$NOTE_ID/read" "_token=$READ_TOKEN")"
expect 'Admin tercatat membaca' '1' "$(db "SELECT COUNT(*) FROM notification_reads WHERE notification_id = $NOTE_ID AND user_id = 1")"
expect 'Staff belum membaca' '0' "$(db "SELECT COUNT(*) FROM notification_reads WHERE notification_id = $NOTE_ID AND user_id = 3")"

status "$admin" GET /notifications >/dev/null
expect_contains 'Notifikasi admin berstatus sudah dibaca' "$admin.body" 'Sudah dibaca'
status "$admin" GET / >/dev/null
expect_missing 'Badge admin hilang setelah dibaca' "$admin.body" 'data-notification-badge'
status "$staff" GET / >/dev/null
expect_contains 'Badge staff masih tampil' "$staff.body" 'data-notification-badge'

# Staff menandai semua dibaca.
status "$staff" GET /notifications >/dev/null
STAFF_READ_TOKEN="$(token "$staff.body")"
expect 'POST tandai semua dibaca staff (redirect)' '302' "$(status "$staff" POST /notifications/read-all "_token=$STAFF_READ_TOKEN")"
expect 'Staff tercatat membaca' '1' "$(db "SELECT COUNT(*) FROM notification_reads WHERE notification_id = $NOTE_ID AND user_id = 3")"
status "$staff" GET / >/dev/null
expect_missing 'Badge staff hilang setelah dibaca' "$staff.body" 'data-notification-badge'

# CSRF.
expect 'POST tandai dibaca tanpa token = 419' '419' "$(status "$admin" POST "/notifications/$NOTE_ID/read" "")"
expect 'POST tandai semua tanpa token = 419' '419' "$(status "$admin" POST /notifications/read-all "")"

# Notifikasi tidak ada → pesan jelas.
READ_TOKEN="$(token "$admin.body")"
expect 'POST notifikasi tidak ada tetap redirect' '302' "$(status "$admin" POST "/notifications/99999999/read" "_token=$READ_TOKEN")"
status "$admin" GET /notifications >/dev/null
expect_contains 'Pesan notifikasi tidak ditemukan tampil' "$admin.body" 'Notifikasi tidak ditemukan'

# --- Resolusi otomatis saat stok normal --------------------------------
status "$admin" GET /transactions/in/create >/dev/null
IN_TOKEN="$(token "$admin.body")"
status "$admin" POST /transactions/in \
    "_token=$IN_TOKEN&trx_date=$(date +%Y-%m-%d)&source_or_purpose=Uji+pulih+$STAMP&items[0][product_id]=$PROD_ID&items[0][qty]=5" >/dev/null

expect 'Stok kembali di atas minimum' '1' "$(db "SELECT IF(stock_qty > min_stock, 1, 0) FROM products WHERE id = $PROD_ID")"
expect 'Notifikasi ter-resolve otomatis' '1' "$(db "SELECT IF(resolved_at IS NOT NULL, 1, 0) FROM notifications WHERE id = $NOTE_ID")"
status "$admin" GET /notifications >/dev/null
expect_contains 'Notifikasi selesai ditandai Selesai' "$admin.body" '>Selesai<'
expect_missing 'Badge tidak menghitung notifikasi selesai' "$admin.body" 'data-notification-badge'

# --- Halaman publik ----------------------------------------------------
expect 'GET /notifications tanpa login = 302' '302' "$(status "$guest" GET /notifications)"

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
