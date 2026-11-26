#!/usr/bin/env bash
# Uji HTTP nyata Phase 3 terhadap server lokal:
# login, CSRF, sesi, throttle, dan otorisasi Admin vs Staff.
#
# Pakai:
#   bash tests/phase3_http.sh
#   BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase3_http.sh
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

status() { # jar method path [data]
    local jar="$1" method="$2" path="$3" data="${4:-}"
    if [ -n "$data" ]; then
        curl -s -o "$jar.body" -w '%{http_code}' -b "$jar" -c "$jar" -X "$method" --data "$data" "$BASE$path"
    else
        curl -s -o "$jar.body" -w '%{http_code}' -b "$jar" -c "$jar" -X "$method" "$BASE$path"
    fi
}

token() { # file
    grep -o 'name="_token" value="[a-f0-9]*"' "$1" | head -1 | sed -e 's/.*value="//' -e 's/"$//'
}

guest="$TMP/guest"

# --- Tamu ---------------------------------------------------------------
expect 'GET /login untuk tamu = 200' '200' "$(status "$guest" GET /login)"
expect_contains 'Halaman login tampil' "$guest.body" 'Masuk ke akun Anda'

expect 'GET / tanpa sesi dialihkan (302)' '302' "$(status "$guest" GET /)"

expect 'POST /login tanpa token CSRF = 419' '419' "$(status "$guest" POST /login 'identifier=admin&password=Admin123!%40%23')"
expect_contains 'Halaman 419 jelas' "$guest.body" 'Token keamanan tidak valid'

# --- Login gagal --------------------------------------------------------
status "$guest" GET /login >/dev/null
LOGIN_TOKEN="$(token "$guest.body")"
if [ -z "$LOGIN_TOKEN" ]; then
    no 'Token CSRF ada di form login' 'token kosong'
else
    ok 'Token CSRF ada di form login'
fi

expect 'POST /login password salah = 422' '422' \
    "$(status "$guest" POST /login "_token=$LOGIN_TOKEN&identifier=admin&password=salah-sekali")"
expect_contains 'Pesan kredensial salah generik' "$guest.body" 'Username/email atau password salah.'

# --- Login admin sukses -------------------------------------------------
expect 'POST /login admin = 302' '302' \
    "$(status "$guest" POST /login "_token=$LOGIN_TOKEN&identifier=admin&password=Admin123!%40%23")"

expect 'GET / sebagai admin = 200' '200' "$(status "$guest" GET /)"
expect_contains 'Beranda menampilkan nama admin' "$guest.body" 'Super Admin'
expect_contains 'Badge role Admin tampil' "$guest.body" '>Admin<'

expect 'GET /system/status sebagai admin = 200' '200' "$(status "$guest" GET /system/status)"
expect_contains 'Halaman status sistem terbuka untuk admin' "$guest.body" 'Status Sistem'

expect 'GET /login saat sudah masuk = 302' '302' "$(status "$guest" GET /login)"

status "$guest" GET / >/dev/null
DASH_TOKEN="$(token "$guest.body")"

expect 'POST /logout tanpa token = 419' '419' "$(status "$guest" POST /logout '')"
expect 'POST /logout dengan token = 302' '302' "$(status "$guest" POST /logout "_token=$DASH_TOKEN")"
expect 'GET / setelah logout = 302' '302' "$(status "$guest" GET /)"
expect 'GET /login setelah logout = 200' '200' "$(status "$guest" GET /login)"
expect_contains 'Flash logout tampil di halaman login' "$guest.body" 'Anda telah keluar dari aplikasi.'

# --- Login staff & otorisasi -------------------------------------------
staff="$TMP/staff"
status "$staff" GET /login >/dev/null
STAFF_TOKEN="$(token "$staff.body")"

expect 'POST /login staff = 302' '302' \
    "$(status "$staff" POST /login "_token=$STAFF_TOKEN&identifier=staff&password=Staff123!%40%23")"

expect 'GET / sebagai staff = 200' '200' "$(status "$staff" GET /)"
expect_contains 'Beranda menampilkan nama staff' "$staff.body" 'Staff Gudang'

if grep -qF 'Buka status sistem' "$staff.body"; then
    no 'Menu admin tersembunyi dari staff' 'tautan status sistem terlihat'
else
    ok 'Menu admin tersembunyi dari staff'
fi

expect 'GET /system/status sebagai staff = 403' '403' "$(status "$staff" GET /system/status)"
expect_contains 'Pesan 403 untuk staff' "$staff.body" 'tidak memiliki hak akses'
expect 'Akses staff ke status sistem tidak membocorkan data' '0' \
    "$(grep -c 'Migrasi diterapkan' "$staff.body" || true)"

# Tanpa sesi sama sekali, route admin mengalihkan ke login (bukan 200).
expect 'GET /system/status tanpa sesi = 302' '302' "$(status "$TMP/anonymous" GET /system/status)"

# --- Akun nonaktif ------------------------------------------------------
inactive="$TMP/inactive"
status "$inactive" GET /login >/dev/null
INACTIVE_TOKEN="$(token "$inactive.body")"
expect 'POST /login akun nonaktif = 403' '403' \
    "$(status "$inactive" POST /login "_token=$INACTIVE_TOKEN&identifier=staff2&password=Staff123!%40%23")"
expect_contains 'Pesan akun nonaktif' "$inactive.body" 'Akun Anda tidak aktif'

# --- Throttle brute force ----------------------------------------------
brute="$TMP/brute"
status "$brute" GET /login >/dev/null
BRUTE_TOKEN="$(token "$brute.body")"
for i in 1 2 3 4 5; do
    status "$brute" POST /login "_token=$BRUTE_TOKEN&identifier=bruteforce&password=salah$i" >/dev/null
done
CODE="$(status "$brute" POST /login "_token=$BRUTE_TOKEN&identifier=bruteforce&password=salah6")"
expect 'Percobaan ke-6 diblokir (429)' '429' "$CODE"
expect_contains 'Pesan blokir throttle' "$brute.body" 'Terlalu banyak percobaan masuk'

# --- Log aktivitas nyata -----------------------------------------------
LOG_COUNT="$("$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; echo (int) \App\Core\Database::pdo()->query("SELECT COUNT(*) FROM activity_logs WHERE action IN (\"login\",\"logout\",\"access_denied\",\"login_failed\",\"login_blocked\") AND created_at >= NOW() - INTERVAL 15 MINUTE")->fetchColumn();')"
if [ "${LOG_COUNT:-0}" -ge 5 ]; then
    ok "Activity log auth & access_denied tercatat (${LOG_COUNT} entri)"
else
    no 'Activity log auth & access_denied tercatat' "hanya ${LOG_COUNT} entri"
fi

LOGOUTS="$("$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; echo (int) \App\Core\Database::pdo()->query("SELECT COUNT(*) FROM activity_logs WHERE action = \"logout\" AND created_at >= NOW() - INTERVAL 15 MINUTE")->fetchColumn();')"
if [ "${LOGOUTS:-0}" -ge 1 ]; then
    ok 'Logout nyata tercatat di activity log'
else
    no 'Logout nyata tercatat di activity log' "count=${LOGOUTS:-0}"
fi

DENIED="$("$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; echo (int) \App\Core\Database::pdo()->query("SELECT COUNT(*) FROM activity_logs WHERE action = \"access_denied\" AND created_at >= NOW() - INTERVAL 15 MINUTE")->fetchColumn();')"
if [ "${DENIED:-0}" -ge 1 ]; then
    ok 'Akses staff ke route admin tercatat sebagai access_denied'
else
    no 'Akses staff ke route admin tercatat sebagai access_denied' "count=${DENIED:-0}"
fi

# --- Bersihkan data uji brute force agar tidak mengunci pengguna asli ---
"$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; \App\Core\Database::pdo()->exec("DELETE FROM login_attempts WHERE ip_address IN (\"127.0.0.1\",\"::1\") AND (username IN (\"bruteforce\",\"admin\") OR successful = 1)");' >/dev/null 2>&1

rm -rf "$TMP"

echo
echo "${PASS} PASS, ${FAIL} FAIL"
[ "$FAIL" -eq 0 ] || exit 1
