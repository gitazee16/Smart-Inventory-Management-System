#!/usr/bin/env bash
# Uji HTTP Phase 4: layout, aset statis, dashboard data nyata, sidebar per role.
#
# Pakai:
#   bash tests/phase4_ui.sh
#   BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase4_ui.sh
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
    if grep -qF -- "$3" "$2"; then ok "$1"; else no "$1" "teks [$3] tidak ada di $2"; fi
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

# --- Aset statis -------------------------------------------------------
for asset in "assets/css/app.css" "assets/js/app.js" "assets/vendor/chart.umd.min.js" "assets/vendor/lucide.min.js" "assets/fonts/inter-latin.woff2"; do
    CODE="$(curl -s -o "$TMP/asset.out" -w '%{http_code}' "$BASE/$asset")"
    expect "Aset $asset tersedia (200)" '200' "$CODE"
done

curl -s -D "$TMP/css.headers" -o "$TMP/app.css" "$BASE/assets/css/app.css"
expect_contains 'CSS hasil build Tailwind berisi .btn-primary' "$TMP/app.css" '.btn-primary'
expect_contains 'CSS berisi kelas responsive sidebar (lg:pl-64)' "$TMP/app.css" 'lg\:pl-64'
expect_contains 'CSS memuat @font-face Inter' "$TMP/app.css" 'inter-latin.woff2'
expect_contains 'Content-Type CSS' "$TMP/css.headers" 'Content-Type: text/css'

# --- Halaman login -----------------------------------------------------
guest="$TMP/guest"
expect 'GET /login = 200' '200' "$(status "$guest" GET /login)"
expect_contains 'Login memakai layout Tailwind (app.css)' "$guest.body" 'assets/css/app.css'
expect_contains 'Login memakai Inter' "$guest.body" 'fonts/inter-latin.woff2'
expect_contains 'Panel brand login tampil' "$guest.body" 'Kelola stok dengan catatan yang bisa ditelusuri.'
expect_contains 'Tombol lihat password nyata' "$guest.body" 'data-pw-toggle="password"'
expect_missing 'Login tidak lagi memakai <style> inline lama' "$guest.body" '.auth-wrap'
expect_missing 'Tidak ada error PHP di halaman login' "$guest.body" 'Fatal error'

# --- Dashboard admin ---------------------------------------------------
admin="$TMP/admin"
status "$admin" GET /login >/dev/null
ADMIN_TOKEN="$(token "$admin.body")"
status "$admin" POST /login "_token=$ADMIN_TOKEN&identifier=admin&password=Admin123!%40%23" >/dev/null

expect 'GET / admin = 200' '200' "$(status "$admin" GET /)"
expect_contains 'Layout aplikasi memuat sidebar' "$admin.body" 'data-sidebar'
expect_contains 'Layout memuat topbar drawer (mobile)' "$admin.body" 'data-drawer-open'
expect_contains 'Layout memuat dropdown profil' "$admin.body" 'data-dropdown-toggle'
expect_contains 'Sidebar admin memuat Status Sistem' "$admin.body" 'Status Sistem'
expect_contains 'Kartu ringkasan produk tampil' "$admin.body" 'Produk Aktif'
expect_contains 'Kartu total unit stok tampil' "$admin.body" 'Total Unit Stok'
expect_contains 'Grafik 12 bulan tampil' "$admin.body" 'Pergerakan Stok 12 Bulan Terakhir'
expect_contains 'Canvas grafik ada' "$admin.body" 'id="stockChart"'
expect_contains 'Data grafik dikirim ke halaman' "$admin.body" '"labels":["'
expect_contains 'Tabel stok perlu perhatian tampil' "$admin.body" 'Stok Perlu Perhatian'
expect_missing 'Dashboard tidak menampilkan error PHP' "$admin.body" 'Fatal error'
expect_missing 'Dashboard tidak menampilkan warning PHP' "$admin.body" 'Warning:'

# Angka kartu harus sama dengan database.
read -r DB_PRODUCTS DB_UNITS DB_LOW DB_OUT <<<"$("$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; $p = \App\Core\Database::pdo(); echo (int) $p->query("SELECT COUNT(*) FROM products WHERE is_active=1")->fetchColumn() . " " . (int) $p->query("SELECT COALESCE(SUM(stock_qty),0) FROM products WHERE is_active=1")->fetchColumn() . " " . (int) $p->query("SELECT COUNT(*) FROM products WHERE stock_status=\"low\"")->fetchColumn() . " " . (int) $p->query("SELECT COUNT(*) FROM products WHERE stock_status=\"out\"")->fetchColumn();')"

FORMATTED_PRODUCTS="$(printf "%'d" "$DB_PRODUCTS" 2>/dev/null || echo "$DB_PRODUCTS")"
expect_contains "Angka produk aktif di dashboard = ${DB_PRODUCTS}" "$admin.body" ">${DB_PRODUCTS}<"
expect_contains "Angka total unit stok di dashboard cocok" "$admin.body" ">$(echo "$DB_UNITS" | sed ':a;s/\B[0-9]\{3\}\>/.$&/;ta')<"
expect_contains "Angka stok menipis di dashboard = ${DB_LOW}" "$admin.body" ">${DB_LOW}<"
expect_contains "Angka stok habis di dashboard = ${DB_OUT}" "$admin.body" ">${DB_OUT}<"

# --- Dashboard staff ---------------------------------------------------
staff="$TMP/staff"
status "$staff" GET /login >/dev/null
STAFF_TOKEN="$(token "$staff.body")"
status "$staff" POST /login "_token=$STAFF_TOKEN&identifier=staff&password=Staff123!%40%23" >/dev/null

expect 'GET / staff = 200' '200' "$(status "$staff" GET /)"
expect_contains 'Dashboard staff memuat data' "$staff.body" 'Total Unit Stok'
expect_missing 'Sidebar staff tanpa menu Status Sistem' "$staff.body" '>Status Sistem<'
expect_missing 'Staff tidak melihat tautan admin di sidebar' "$staff.body" "href=\"$BASE/system/status\""

# --- Halaman status sistem (admin only) --------------------------------
expect 'GET /system/status admin = 200' '200' "$(status "$admin" GET /system/status)"
expect_contains 'Status sistem memakai layout aplikasi' "$admin.body" 'data-sidebar'
expect_contains 'Status sistem memuat riwayat migrasi' "$admin.body" 'Riwayat Migrasi'
expect_contains 'Status sistem memuat rekonsiliasi' "$admin.body" 'Rekonsiliasi Stok'

expect 'GET /system/status staff = 403' '403' "$(status "$staff" GET /system/status)"
expect_contains 'Halaman 403 baru memakai layout Tailwind' "$staff.body" 'Kembali ke dashboard'
expect_contains 'Halaman 403 menampilkan judul' "$staff.body" 'Akses Ditolak'

# --- Error 404 ---------------------------------------------------------
expect 'GET /tidak-ada = 404' '404' "$(status "$staff" GET /tidak-ada)"
expect_contains 'Halaman 404 memuat pesan jelas' "$staff.body" 'Halaman Tidak Ditemukan'
expect_contains 'Halaman 404 memakai CSS aplikasi' "$staff.body" 'assets/css/app.css'

rm -rf "$TMP"

echo
echo "${PASS} PASS, ${FAIL} FAIL"
[ "$FAIL" -eq 0 ] || exit 1
