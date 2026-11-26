#!/usr/bin/env bash
# Uji HTTP Phase 8: halaman laporan stok/transaksi, filter, ringkasan,
# otorisasi export (admin saja), CSV, dan XLSX.
#
# Pakai:
#   bash tests/phase8_http.sh
#   BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase8_http.sh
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

db() {
    "$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; echo (string) \App\Core\Database::pdo()->query($argv[1])->fetchColumn();' "$1"
}

csv_lines() { # file
    "$PHP_BIN" -r '$s = file_get_contents($argv[1]); $s = ltrim($s, "\xEF\xBB\xBF"); $lines = preg_split("/\r\n|\n/", trim($s)); echo count($lines);' "$1"
}

# --- Login -------------------------------------------------------------
admin="$TMP/admin"
staff="$TMP/staff"
guest="$TMP/guest"

status "$admin" GET /login >/dev/null
ADMIN_TOKEN="$(token "$admin.body")"
status "$admin" POST /login "_token=$ADMIN_TOKEN&identifier=admin&password=Admin123!%40%23" >/dev/null

status "$staff" GET /login >/dev/null
STAFF_TOKEN="$(token "$staff.body")"
status "$staff" POST /login "_token=$STAFF_TOKEN&identifier=staff&password=Staff123!%40%23" >/dev/null

# Notifikasi sisa suite sebelumnya bisa muncul di topbar dan mengganggu filter.
"$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; $pdo = \App\Core\Database::pdo(); $pdo->exec("DELETE FROM notification_reads"); $pdo->exec("DELETE FROM notifications");'

# Referensi dokumen diambil dari data seed agar tidak bergantung tanggal seed.
REF_ROW="$(db "SELECT CONCAT(trx_number, '|', DATE(trx_date)) FROM stock_transactions WHERE type = 'out' ORDER BY trx_date ASC, id ASC LIMIT 1")"
REF_NUMBER="${REF_ROW%%|*}"
REF_DATE="${REF_ROW##*|}"
REF_FROM="${REF_DATE:0:7}-01"
REF_TO="$(db "SELECT LAST_DAY('$REF_DATE')")"
OTHER_NUMBER="$(db "SELECT trx_number FROM stock_transactions WHERE type = 'out' AND DATE_FORMAT(trx_date, '%Y-%m') <> DATE_FORMAT('$REF_DATE', '%Y-%m') ORDER BY trx_date ASC, id ASC LIMIT 1")"
IN_NUMBER="$(db "SELECT trx_number FROM stock_transactions WHERE type = 'in' ORDER BY trx_date ASC, id ASC LIMIT 1")"

# --- Halaman laporan stok (admin) --------------------------------------
expect 'GET /reports admin = 200' '200' "$(status "$admin" GET /reports)"
expect_contains 'Judul halaman laporan tampil' "$admin.body" '<h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Laporan</h1>'
expect_contains 'Tab laporan stok tampil' "$admin.body" 'Laporan Stok'
expect_contains 'Tab laporan transaksi tampil' "$admin.body" 'Laporan Transaksi'
expect_contains 'Ringkasan jumlah barang tampil' "$admin.body" 'Jumlah Barang'
expect_contains 'Ringkasan total unit tampil' "$admin.body" 'Total Unit Stok'
expect_contains 'Ringkasan stok menipis tampil' "$admin.body" 'Stok Menipis'
expect_contains 'Ringkasan stok habis tampil' "$admin.body" 'Stok Habis'
expect_contains 'Ringkasan nilai persediaan tampil' "$admin.body" 'Nilai Persediaan'
expect_contains 'Filter kategori tampil' "$admin.body" 'name="category"'
expect_contains 'Filter status stok tampil' "$admin.body" 'name="stock"'
expect_contains 'Filter status barang tampil' "$admin.body" 'name="active"'
expect_contains 'Filter urutan laporan stok tampil' "$admin.body" 'name="sort"'
expect_contains 'Opsi sort stok terendah tampil' "$admin.body" 'Stok terendah'
expect_contains 'Tabel memuat barang nyata' "$admin.body" 'ATK-001'
expect_contains 'Tabel memuat nilai stok rupiah' "$admin.body" 'Rp '
expect_contains 'Tombol export CSV tampil untuk admin' "$admin.body" 'Export CSV'
expect_contains 'Tombol export XLSX tampil untuk admin' "$admin.body" 'Export XLSX'
expect_contains 'Tautan export CSV mengarah ke route export' "$admin.body" '/reports/export?tab=stock&amp;format=csv'
expect_contains 'Tautan export XLSX mengarah ke route export' "$admin.body" '/reports/export?tab=stock&amp;format=xlsx'
expect_contains 'Menu laporan ada di sidebar' "$admin.body" "href=\"$BASE/reports\""
expect_missing 'Laporan stok tanpa fatal error' "$admin.body" 'Fatal error'
expect_missing 'Laporan stok tanpa warning PHP' "$admin.body" 'Warning:'

# --- Halaman laporan transaksi (admin) ---------------------------------
expect 'GET /reports?tab=transactions = 200' '200' "$(status "$admin" GET '/reports?tab=transactions')"
expect_contains 'Ringkasan dokumen tampil' "$admin.body" '>Dokumen<'
expect_contains 'Ringkasan unit masuk tampil' "$admin.body" 'Unit Masuk'
expect_contains 'Ringkasan unit keluar tampil' "$admin.body" 'Unit Keluar'
expect_contains 'Ringkasan selisih tampil' "$admin.body" 'Selisih Masuk'
expect_contains 'Ringkasan koreksi tampil' "$admin.body" 'Dokumen Koreksi'
expect_contains 'Filter jenis transaksi tampil' "$admin.body" 'name="type"'
expect_contains 'Filter tanggal mulai tampil' "$admin.body" 'name="date_from"'
expect_contains 'Filter tanggal akhir tampil' "$admin.body" 'name="date_to"'
expect_contains 'Filter pengguna tampil' "$admin.body" 'name="user"'
expect_contains 'Filter kategori barang tampil' "$admin.body" 'name="category"'
expect_contains 'Filter barang tampil' "$admin.body" 'name="product"'
expect_contains 'Tabel transaksi memuat dokumen nyata' "$admin.body" "$REF_NUMBER"
expect_contains 'Tabel transaksi memuat pembuat dokumen' "$admin.body" 'Super Admin'
expect_contains 'Tautan export transaksi mempertahankan tab' "$admin.body" '/reports/export?tab=transactions&amp;format=csv'
expect_missing 'Laporan transaksi tanpa fatal error' "$admin.body" 'Fatal error'

# --- Filter laporan stok ----------------------------------------------
status "$admin" GET '/reports?tab=stock&q=Kertas' >/dev/null
expect_contains 'Filter pencarian menampilkan Kertas A4' "$admin.body" 'Kertas A4'
expect_missing 'Filter pencarian menyembunyikan Pulpen Hitam' "$admin.body" 'Pulpen Hitam'
expect_contains 'Filter pencarian mengisi input q' "$admin.body" 'value="Kertas"'

status "$admin" GET '/reports?tab=stock&category=1' >/dev/null
expect_contains 'Filter kategori menampilkan ATK-001' "$admin.body" 'ATK-001'
expect_missing 'Filter kategori menyembunyikan ELK-001' "$admin.body" 'ELK-001'

status "$admin" GET '/reports?tab=stock&stock=out' >/dev/null
expect_contains 'Filter stok habis menampilkan Pensil 2B' "$admin.body" 'Pensil 2B'
expect_missing 'Filter stok habis menyembunyikan Kertas A4' "$admin.body" 'Kertas A4'

status "$admin" GET '/reports?tab=stock&active=0' >/dev/null
expect_contains 'Filter nonaktif menampilkan empty state' "$admin.body" 'Tidak ada data pada filter ini'
expect_missing 'Filter nonaktif tidak menampilkan barang aktif' "$admin.body" 'ATK-001'

status "$admin" GET '/reports?tab=stock&q=%3Cscript%3Ealert(1)%3C%2Fscript%3E' >/dev/null
expect_contains 'Input pencarian di-escape' "$admin.body" '&lt;script&gt;alert(1)&lt;/script&gt;'
expect_missing 'Tidak ada script mentah dari input' "$admin.body" '<script>alert(1)</script>'

# --- Filter laporan transaksi -----------------------------------------
status "$admin" GET '/reports?tab=transactions&type=out' >/dev/null
expect_contains 'Filter jenis keluar menampilkan dokumen keluar' "$admin.body" "$REF_NUMBER"
expect_missing 'Filter jenis keluar menyembunyikan dokumen masuk' "$admin.body" "$IN_NUMBER"

status "$admin" GET "/reports?tab=transactions&date_from=$REF_FROM&date_to=$REF_TO" >/dev/null
expect_contains 'Filter tanggal menampilkan dokumen pada bulan referensi' "$admin.body" "$REF_NUMBER"
expect_missing 'Filter tanggal menyembunyikan dokumen bulan lain' "$admin.body" "$OTHER_NUMBER"

status "$admin" GET '/reports?tab=transactions&user=3' >/dev/null
expect_contains 'Filter pengguna tanpa transaksi menampilkan empty state' "$admin.body" 'Tidak ada data pada filter ini'
expect_missing 'Filter pengguna tanpa transaksi menyembunyikan dokumen admin' "$admin.body" "$REF_NUMBER"

status "$admin" GET '/reports?tab=transactions&date_from=2026-13-40&date_to=kemarin' >/dev/null
expect_contains 'Tanggal tidak valid diabaikan di halaman' "$admin.body" "$OTHER_NUMBER"

status "$admin" GET '/reports?tab=abc' >/dev/null
expect_contains 'Tab tidak dikenal jatuh ke laporan stok' "$admin.body" 'Jumlah Barang'
expect_missing 'Tab tidak dikenal tidak menampilkan laporan transaksi' "$admin.body" 'Selisih Masuk'

# --- Otorisasi staff & tamu -------------------------------------------
expect 'GET /reports staff = 200' '200' "$(status "$staff" GET /reports)"
expect_contains 'Staff melihat laporan' "$staff.body" 'ATK-001'
expect_contains 'Staff diberi tahu export khusus admin' "$staff.body" 'hanya tersedia untuk administrator'
expect_missing 'Staff tidak melihat tautan export' "$staff.body" '/reports/export?'

expect 'GET export CSV staff = 403' '403' "$(status "$staff" GET '/reports/export?tab=stock&format=csv')"
expect_missing 'Staff tidak menerima data CSV' "$staff.body" 'SKU,Nama Barang'
expect 'GET export XLSX staff = 403' '403' "$(status "$staff" GET '/reports/export?tab=stock&format=xlsx')"
expect_missing 'Staff tidak menerima data XLSX' "$staff.body" 'PK'

expect 'GET /reports tamu = 302' '302' "$(status "$guest" GET /reports)"
expect 'GET export tamu = 302' '302' "$(status "$guest" GET '/reports/export?tab=stock&format=csv')"

# --- Export CSV admin --------------------------------------------------
expect 'GET export CSV stok admin = 200' '200' "$(status "$admin" GET '/reports/export?tab=stock&format=csv')"
expect_contains 'CSV bertipe text/csv' "$admin.headers" 'Content-Type: text/csv; charset=UTF-8'
expect_contains 'CSV diunduh sebagai lampiran' "$admin.headers" 'Content-Disposition: attachment; filename="laporan-stok_'
expect_contains 'CSV tidak di-cache' "$admin.headers" 'Cache-Control: no-store'
expect_contains 'CSV memuat header kolom' "$admin.body" 'Nama Barang'
expect_contains 'CSV memuat data barang' "$admin.body" 'ATK-001'
expect_contains 'CSV memuat nilai persediaan' "$admin.body" 'Nilai Stok'
expect_missing 'CSV tanpa fatal error' "$admin.body" 'Fatal error'

BOM="$("$PHP_BIN" -r 'echo substr(file_get_contents($argv[1]), 0, 3) === "\xEF\xBB\xBF" ? "yes" : "no";' "$admin.body")"
expect 'CSV diawali BOM UTF-8' 'yes' "$BOM"

PRODUCT_ROWS="$(db 'SELECT COUNT(*) FROM products')"
CSV_ROWS="$(csv_lines "$admin.body")"
expect 'Jumlah baris CSV sama dengan jumlah barang' "$((PRODUCT_ROWS + 1))" "$CSV_ROWS"

status "$admin" GET '/reports/export?tab=stock&format=csv&q=Kertas' >/dev/null
expect_contains 'Export mengikuti filter pencarian' "$admin.body" 'Kertas A4'
expect_missing 'Export filter menyembunyikan barang lain' "$admin.body" 'Pulpen Hitam'

status "$admin" GET '/reports/export?tab=transactions&format=csv' >/dev/null
expect_contains 'CSV transaksi memuat header' "$admin.body" 'Nomor Dokumen'
expect_contains 'CSV transaksi memuat dokumen' "$admin.body" "$REF_NUMBER"
expect_contains 'CSV transaksi memuat pengguna' "$admin.body" 'Super Admin'

status "$admin" GET '/reports/export?tab=transactions&format=csv&date_from=2030-01-01' >/dev/null
expect 'Export CSV hasil kosong = 200' '200' "$(status "$admin" GET '/reports/export?tab=transactions&format=csv&date_from=2030-01-01')"
expect 'CSV hasil kosong hanya berisi header' '1' "$(csv_lines "$admin.body")"

status "$admin" GET '/reports/export?tab=stock&format=CSV' >/dev/null
expect_contains 'Format CSV huruf besar diterima' "$admin.headers" 'Content-Type: text/csv'

# --- Export XLSX admin -------------------------------------------------
expect 'GET export XLSX stok admin = 200' '200' "$(status "$admin" GET '/reports/export?tab=stock&format=xlsx')"
expect_contains 'XLSX bertipe spreadsheetml' "$admin.headers" 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
expect_contains 'XLSX diunduh sebagai lampiran' "$admin.headers" 'Content-Disposition: attachment; filename="laporan-stok_'
expect 'XLSX diawali tanda PK' 'PK' "$("$PHP_BIN" -r 'echo substr(file_get_contents($argv[1]), 0, 2);' "$admin.body")"

XLSX_INFO="$("$PHP_BIN" -r '
$z = new ZipArchive();
if ($z->open($argv[1]) !== true) { echo "fail"; exit; }
$data = (string) $z->getFromName("xl/worksheets/sheet2.xml");
$summary = (string) $z->getFromName("xl/worksheets/sheet1.xml");
echo $z->numFiles . "|" . (str_contains($data, "ATK-001") ? 1 : 0) . "|"
    . (str_contains($data, "SKU") ? 1 : 0) . "|" . (str_contains($summary, "Laporan Stok") ? 1 : 0);
$z->close();
' "$admin.body")"
expect 'XLSX valid, berisi data dan ringkasan' '7|1|1|1' "$XLSX_INFO"

status "$admin" GET '/reports/export?tab=transactions&format=xlsx' >/dev/null
XLSX_TRX="$("$PHP_BIN" -r '
$z = new ZipArchive();
if ($z->open($argv[1]) !== true) { echo "fail"; exit; }
$data = (string) $z->getFromName("xl/worksheets/sheet2.xml");
echo (str_contains($data, "Nomor Dokumen") ? 1 : 0) . "|"
    . (str_contains($data, $argv[2]) ? 1 : 0) . "|"
    . (str_contains($data, "s=\"6\"") ? 1 : 0);
$z->close();
' "$admin.body" "$REF_NUMBER")"
expect 'XLSX transaksi berisi header, dokumen, dan sel tanggal' '1|1|1' "$XLSX_TRX"

# --- Validasi export ---------------------------------------------------
expect 'Format export tidak dikenal = 400' '400' "$(status "$admin" GET '/reports/export?tab=stock&format=pdf')"
expect_contains 'Pesan format export jelas' "$admin.body" 'Format export harus CSV atau XLSX'
expect 'Jenis laporan tidak dikenal = 400' '400' "$(status "$admin" GET '/reports/export?tab=abc&format=csv')"
expect_contains 'Pesan jenis laporan jelas' "$admin.body" 'Jenis laporan tidak dikenal'
expect 'POST export = 405' '405' "$(status "$admin" POST '/reports/export?tab=stock&format=csv')"

rm -rf "$TMP"

echo
echo "${PASS} PASS, ${FAIL} FAIL"
[ "$FAIL" -eq 0 ] || exit 1
