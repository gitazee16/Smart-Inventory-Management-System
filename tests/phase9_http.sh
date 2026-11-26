#!/usr/bin/env bash
# Uji HTTP Phase 9: manajemen pengguna, reset password + paksa ganti,
# profil, log aktivitas (append-only), pengaturan, dan otorisasi role.
#
# Pakai:
#   bash tests/phase9_http.sh
#   BASE=http://127.0.0.1:8099 PHP_BIN=php bash tests/phase9_http.sh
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
STAMP="$(date +%H%M%S)$$"
USERNAME="qa_h9_${STAMP}"
EMAIL="${USERNAME}@smarta.test"
TEMP_PASSWORD=""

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

db_param() { # sql param
    "$PHP_BIN" -r 'require getcwd() . "/app/bootstrap.php"; $s=\App\Core\Database::pdo()->prepare($argv[1]); $s->execute(["v"=>$argv[2]]); echo (string) $s->fetchColumn();' "$1" "$2"
}

cleanup() {
    "$PHP_BIN" -r '
require getcwd() . "/app/bootstrap.php";
$pdo = \App\Core\Database::pdo();
$stmt = $pdo->prepare("SELECT id FROM users WHERE username = :u");
$stmt->execute(["u" => $argv[1]]);
$id = (int) ($stmt->fetchColumn() ?: 0);
if ($id > 0) {
    $pdo->prepare("DELETE FROM activity_logs WHERE entity_type = \"user\" AND entity_id = :id")->execute(["id" => $id]);
    $pdo->prepare("DELETE FROM users WHERE id = :id")->execute(["id" => $id]);
}
$pdo->prepare("DELETE FROM activity_logs WHERE action = \"settings.update\" AND description LIKE :d")
    ->execute(["d" => "%app.company%"]);
' "$USERNAME"
    rm -rf "$TMP"
}
# Didaftarkan sebagai hook helper: trap EXIT milik _test_env.sh yang menjalankannya
# lalu mematikan server, jadi tidak ada pemanggilan test_env_cleanup yang ganda.
test_env_cleanup_add cleanup

# --- Login -------------------------------------------------------------
admin="$TMP/admin"
staff="$TMP/staff"
guest="$TMP/guest"
newbie="$TMP/newbie"
fresh="$TMP/fresh"
other="$TMP/other"

status "$admin" GET /login >/dev/null
ADMIN_TOKEN="$(token "$admin.body")"
status "$admin" POST /login "_token=$ADMIN_TOKEN&identifier=admin&password=Admin123!%40%23" >/dev/null
ADMIN_ID="$(db "SELECT id FROM users WHERE username='admin'")"

status "$staff" GET /login >/dev/null
STAFF_TOKEN="$(token "$staff.body")"
status "$staff" POST /login "_token=$STAFF_TOKEN&identifier=staff&password=Staff123!%40%23" >/dev/null

# --- Halaman pengguna (admin) -----------------------------------------
expect 'GET /users admin = 200' '200' "$(status "$admin" GET /users)"
expect_contains 'Judul manajemen pengguna tampil' "$admin.body" 'Manajemen Pengguna'
expect_contains 'Nama admin tampil' "$admin.body" 'Super Admin'
expect_contains 'Nama staff tampil' "$admin.body" 'Staff Gudang'
expect_contains 'Filter role tampil' "$admin.body" 'name="role"'
expect_contains 'Filter status tampil' "$admin.body" 'name="status"'
expect_contains 'Tombol tambah pengguna tampil' "$admin.body" 'Tambah Pengguna'
expect_contains 'Ringkasan total pengguna tampil' "$admin.body" 'Total Pengguna'
expect_contains 'Ringkasan admin aktif tampil' "$admin.body" 'Admin Aktif'
expect_contains 'Menu pengguna ada di sidebar' "$admin.body" "href=\"$BASE/users\""
expect_missing 'Halaman pengguna tanpa fatal error' "$admin.body" 'Fatal error'

status "$admin" GET '/users?q=Staff' >/dev/null
expect_contains 'Pencarian pengguna berfungsi' "$admin.body" 'Staff Gudang'
expect_missing 'Pencarian menyembunyikan baris admin' "$admin.body" "/users/$ADMIN_ID/edit"

status "$admin" GET '/users?role=admin' >/dev/null
expect_contains 'Filter admin menampilkan admin' "$admin.body" 'Super Admin'
expect_missing 'Filter admin menyembunyikan staff aktif' "$admin.body" 'Staff Gudang'

status "$admin" GET '/users?status=inactive' >/dev/null
expect_contains 'Filter nonaktif menampilkan akun nonaktif' "$admin.body" 'Staff Nonaktif'
expect_missing 'Filter nonaktif menyembunyikan akun aktif' "$admin.body" "/users/$ADMIN_ID/edit"

# --- Form tambah -------------------------------------------------------
expect 'GET /users/create admin = 200' '200' "$(status "$admin" GET /users/create)"
expect_contains 'Form tambah memuat field nama' "$admin.body" 'name="full_name"'
expect_contains 'Form tambah memuat field username' "$admin.body" 'name="username"'
expect_contains 'Form tambah memuat field password' "$admin.body" 'name="password"'
expect_contains 'Form tambah memuat konfirmasi password' "$admin.body" 'name="password_confirmation"'
CREATE_TOKEN="$(token "$admin.body")"

# --- Buat pengguna -----------------------------------------------------
expect 'POST /users valid = 302' '302' "$(status "$admin" POST /users "_token=$CREATE_TOKEN&full_name=QA+HTTP+Nine&username=$USERNAME&email=$EMAIL&role=staff&is_active=1&password=RahasiaHttp123&password_confirmation=RahasiaHttp123")"
expect_contains 'Redirect setelah simpan ke daftar pengguna' "$admin.headers" "Location: $BASE/users"
NEW_ID="$(db_param 'SELECT id FROM users WHERE username = :v' "$USERNAME")"
expect 'Pengguna baru ada di database' 'yes' "$([ -n "$NEW_ID" ] && echo yes || echo no)"

status "$admin" GET "/users?q=$USERNAME" >/dev/null
expect_contains 'Pengguna baru tampil di daftar' "$admin.body" "$USERNAME"
expect_contains 'Email pengguna baru tampil' "$admin.body" "$EMAIL"

# --- Validasi ----------------------------------------------------------
status "$admin" GET /users/create >/dev/null
CREATE_TOKEN="$(token "$admin.body")"
expect 'Username duplikat = 422' '422' "$(status "$admin" POST /users "_token=$CREATE_TOKEN&full_name=Duplikat&username=$USERNAME&email=dup_$EMAIL&role=staff&is_active=1&password=RahasiaHttp123&password_confirmation=RahasiaHttp123")"
expect_contains 'Pesan username duplikat jelas' "$admin.body" 'sudah digunakan'
expect_missing 'Tidak ada pengguna ganda dibuat' "$admin.body" 'Fatal error'

expect 'Password lemah = 422' '422' "$(status "$admin" POST /users "_token=$CREATE_TOKEN&full_name=Lemah+Sekali&username=qa_lemah_$STAMP&email=lemah_$EMAIL&role=staff&is_active=1&password=abc&password_confirmation=abc")"
expect_contains 'Pesan password lemah jelas' "$admin.body" 'minimal 10 karakter'
expect 'Pengguna password lemah tidak dibuat' '' "$(db_param 'SELECT id FROM users WHERE username = :v' "qa_lemah_$STAMP")"

expect 'Konfirmasi password beda = 422' '422' "$(status "$admin" POST /users "_token=$CREATE_TOKEN&full_name=Beda+Sekali&username=qa_beda_$STAMP&email=beda_$EMAIL&role=staff&is_active=1&password=RahasiaHttp123&password_confirmation=RahasiaHttp124")"
expect_contains 'Pesan konfirmasi password jelas' "$admin.body" 'tidak sama'

expect 'POST tanpa CSRF = 419' '419' "$(status "$admin" POST /users "full_name=Tanpa+Token&username=qa_csrf_$STAMP&email=csrf_$EMAIL&role=staff&is_active=1&password=RahasiaHttp123&password_confirmation=RahasiaHttp123")"
expect 'Pengguna tanpa CSRF tidak dibuat' '' "$(db_param 'SELECT id FROM users WHERE username = :v' "qa_csrf_$STAMP")"

# --- Ubah & nonaktifkan ------------------------------------------------
expect 'GET edit pengguna = 200' '200' "$(status "$admin" GET "/users/$NEW_ID/edit")"
expect_contains 'Form ubah memuat username' "$admin.body" "$USERNAME"
expect_contains 'Form ubah menjelaskan username tetap' "$admin.body" 'tidak dapat diubah'
EDIT_TOKEN="$(token "$admin.body")"

expect 'POST ubah pengguna = 302' '302' "$(status "$admin" POST "/users/$NEW_ID" "_token=$EDIT_TOKEN&full_name=QA+HTTP+Nine+Updated&email=upd_$EMAIL&role=staff&is_active=1")"
expect 'Nama pengguna berubah di database' 'QA HTTP Nine Updated' "$(db "SELECT full_name FROM users WHERE id=$NEW_ID")"

expect 'Nonaktifkan pengguna = 302' '302' "$(status "$admin" POST "/users/$NEW_ID/toggle" "_token=$EDIT_TOKEN")"
expect 'Status pengguna menjadi nonaktif' '0' "$(db "SELECT is_active FROM users WHERE id=$NEW_ID")"
expect 'Sesi pengguna diinvalidasi saat nonaktif' 'yes' "$([ -n "$(db "SELECT sessions_invalidated_at FROM users WHERE id=$NEW_ID")" ] && echo yes || echo no)"

status "$admin" GET "/users?q=$USERNAME" >/dev/null
expect_contains 'Daftar menunjukkan status nonaktif' "$admin.body" 'Nonaktif'

expect 'Aktifkan kembali pengguna = 302' '302' "$(status "$admin" POST "/users/$NEW_ID/toggle" "_token=$EDIT_TOKEN")"
expect 'Status pengguna aktif kembali' '1' "$(db "SELECT is_active FROM users WHERE id=$NEW_ID")"

# --- Proteksi akun sendiri --------------------------------------------
expect 'Nonaktifkan diri sendiri ditolak (flash)' '302' "$(status "$admin" POST "/users/$ADMIN_ID/toggle" "_token=$EDIT_TOKEN")"
status "$admin" GET /users >/dev/null
expect_contains 'Pesan tolak nonaktif sendiri tampil' "$admin.body" 'tidak dapat menonaktifkan akun sendiri'
expect 'Admin tetap aktif' '1' "$(db "SELECT is_active FROM users WHERE id=$ADMIN_ID")"

# --- Reset password ----------------------------------------------------
expect 'Reset password pengguna = 302' '302' "$(status "$admin" POST "/users/$NEW_ID/reset-password" "_token=$EDIT_TOKEN")"
status "$admin" GET /users >/dev/null
expect_contains 'Panel password sementara tampil sekali' "$admin.body" 'Password sementara untuk'
TEMP_PASSWORD="$("$PHP_BIN" -r '$h = file_get_contents($argv[1]); preg_match("/tracking-wider text-slate-900\">\s*([A-Za-z0-9]{12})/", $h, $m); echo $m[1] ?? "";' "$admin.body")"
expect 'Password sementara terbaca 12 karakter' '12' "${#TEMP_PASSWORD}"
expect 'must_change_password diset' '1' "$(db "SELECT must_change_password FROM users WHERE id=$NEW_ID")"
expect 'Log reset password tercatat' '1' "$(db "SELECT COUNT(*) FROM activity_logs WHERE action='user.reset_password' AND entity_id=$NEW_ID")"

status "$admin" GET /users >/dev/null
expect_missing 'Password sementara tidak tampil lagi setelah dibaca' "$admin.body" 'Password sementara untuk'

# --- Login dengan password sementara & dipaksa ganti ------------------
status "$newbie" GET /login >/dev/null
NEWBIE_TOKEN="$(token "$newbie.body")"
expect 'Login password lama = 422' '422' "$(status "$newbie" POST /login "_token=$NEWBIE_TOKEN&identifier=$USERNAME&password=RahasiaHttp123")"

status "$fresh" GET /login >/dev/null
FRESH_TOKEN="$(token "$fresh.body")"
expect 'Login password sementara = 302' '302' "$(status "$fresh" POST /login "_token=$FRESH_TOKEN&identifier=$USERNAME&password=$TEMP_PASSWORD")"
expect 'Pengguna wajib ganti password (redirect ke profil)' '302' "$(status "$fresh" GET /)"
expect_contains 'Redirect paksa menuju profil' "$fresh.headers" "Location: $BASE/profile"
expect 'GET /profile saat wajib ganti = 200' '200' "$(status "$fresh" GET /profile)"
expect_contains 'Peringatan password sementara tampil' "$fresh.body" 'password sementara'
PROFILE_TOKEN="$(token "$fresh.body")"

expect 'Akses halaman lain tetap dialihkan' '302' "$(status "$fresh" GET /products)"
expect_contains 'Redirect halaman lain ke profil' "$fresh.headers" "Location: $BASE/profile"

# Sesi kedua pengguna yang sama, untuk menguji invalidasi sesi lain.
status "$other" GET /login >/dev/null
OTHER_TOKEN="$(token "$other.body")"
expect 'Sesi kedua pengguna berhasil masuk' '302' "$(status "$other" POST /login "_token=$OTHER_TOKEN&identifier=$USERNAME&password=$TEMP_PASSWORD")"

expect 'Ganti password dengan password lama salah = 422' '422' "$(status "$fresh" POST /profile/password "_token=$PROFILE_TOKEN&current_password=SalahTotal123&password=PasswordBaru456&password_confirmation=PasswordBaru456")"
expect_contains 'Pesan password lama salah' "$fresh.body" 'tidak sesuai'

expect 'Ganti password berhasil = 302' '302' "$(status "$fresh" POST /profile/password "_token=$PROFILE_TOKEN&current_password=$TEMP_PASSWORD&password=PasswordBaru456&password_confirmation=PasswordBaru456")"
expect 'must_change_password kembali 0' '0' "$(db "SELECT must_change_password FROM users WHERE id=$NEW_ID")"

expect 'Sesi lain diakhiri setelah ganti password' '302' "$(status "$other" GET /profile)"
expect_contains 'Sesi lain diarahkan ke halaman login' "$other.headers" "Location: $BASE/login"

status "$fresh" GET /profile >/dev/null
expect_contains 'Profil dapat diakses setelah ganti' "$fresh.body" 'Profil Saya'
expect_missing 'Peringatan password sementara hilang' "$fresh.body" 'Password Anda masih password sementara'
PROFILE_TOKEN="$(token "$fresh.body")"

expect 'Ubah profil = 302' '302' "$(status "$fresh" POST /profile "_token=$PROFILE_TOKEN&full_name=QA+Profil+HTTP&email=prof_$EMAIL")"
expect 'Nama profil berubah di database' 'QA Profil HTTP' "$(db "SELECT full_name FROM users WHERE id=$NEW_ID")"

status "$fresh" GET /products >/dev/null
expect_contains 'Halaman lain dapat diakses setelah ganti password' "$fresh.body" 'Data Barang'

# Password sementara sudah tidak berlaku.
status "$newbie" GET /login >/dev/null
NEWBIE_TOKEN="$(token "$newbie.body")"
expect 'Login password sementara lama = 422' '422' "$(status "$newbie" POST /login "_token=$NEWBIE_TOKEN&identifier=$USERNAME&password=$TEMP_PASSWORD")"

status "$newbie" GET /login >/dev/null
NEWBIE_TOKEN="$(token "$newbie.body")"
expect 'Login password baru = 302' '302' "$(status "$newbie" POST /login "_token=$NEWBIE_TOKEN&identifier=$USERNAME&password=PasswordBaru456")"

# --- Otorisasi staff & tamu -------------------------------------------
expect 'GET /users staff = 403' '403' "$(status "$staff" GET /users)"
expect_missing 'Staff tidak menerima data pengguna' "$staff.body" 'Super Admin'
expect 'GET /users/create staff = 403' '403' "$(status "$staff" GET /users/create)"
expect 'GET edit pengguna staff = 403' '403' "$(status "$staff" GET "/users/$NEW_ID/edit")"
expect 'POST users staff = 403' '403' "$(status "$staff" POST /users "_token=$STAFF_TOKEN&full_name=Hack&username=qa_hack_$STAMP&email=hack_$EMAIL&role=admin&is_active=1&password=RahasiaHttp123&password_confirmation=RahasiaHttp123")"
expect 'Staff tidak membuat pengguna' '' "$(db_param 'SELECT id FROM users WHERE username = :v' "qa_hack_$STAMP")"
expect 'GET /activity-logs staff = 403' '403' "$(status "$staff" GET /activity-logs)"
expect_missing 'Staff tidak menerima isi log' "$staff.body" 'Manajemen Pengguna'
expect 'GET /settings staff = 403' '403' "$(status "$staff" GET /settings)"

expect 'GET /users tamu = 302' '302' "$(status "$guest" GET /users)"
expect 'GET /activity-logs tamu = 302' '302' "$(status "$guest" GET /activity-logs)"
expect 'GET /settings tamu = 302' '302' "$(status "$guest" GET /settings)"
expect 'GET /profile tamu = 302' '302' "$(status "$guest" GET /profile)"

# --- Log aktivitas (admin) --------------------------------------------
expect 'GET /activity-logs admin = 200' '200' "$(status "$admin" GET /activity-logs)"
expect_contains 'Halaman log memuat judul' "$admin.body" 'Log Aktivitas'
expect_contains 'Filter pengguna log tampil' "$admin.body" 'name="user"'
expect_contains 'Filter aksi log tampil' "$admin.body" 'name="action"'
expect_contains 'Filter modul log tampil' "$admin.body" 'name="module"'
expect_contains 'Filter tanggal log tampil' "$admin.body" 'name="date_from"'
expect_contains 'Log memuat aksi login' "$admin.body" 'action'
expect_contains 'Catatan append-only tampil' "$admin.body" 'append-only'
expect_missing 'Log tanpa fatal error' "$admin.body" 'Fatal error'

status "$admin" GET "/activity-logs?q=$USERNAME" >/dev/null
expect_contains 'Pencarian log menemukan pengguna uji' "$admin.body" "$USERNAME"

status "$admin" GET '/activity-logs?action=user.reset_password' >/dev/null
expect_contains 'Filter aksi log menampilkan reset password' "$admin.body" 'user.reset_password'
expect_missing 'Filter aksi menyembunyikan deskripsi aksi lain' "$admin.body" 'Mengganti password akun sendiri'

LOG_ID="$(db "SELECT id FROM activity_logs WHERE action='user.reset_password' AND entity_id=$NEW_ID ORDER BY id DESC LIMIT 1")"
expect 'GET detail log = 200' '200' "$(status "$admin" GET "/activity-logs/$LOG_ID")"
expect_contains 'Detail log memuat deskripsi' "$admin.body" 'Mereset password pengguna'
expect_contains 'Detail log memuat alamat IP' "$admin.body" 'Alamat IP'
expect_contains 'Detail log memuat user agent' "$admin.body" 'User Agent'
expect_missing 'Detail log tidak memuat password sementara' "$admin.body" "$TEMP_PASSWORD"

expect 'POST hapus log = 404 (route tidak ada)' '404' "$(status "$admin" POST "/activity-logs/$LOG_ID/delete" "_token=$EDIT_TOKEN")"
expect 'Log tetap ada setelah percobaan hapus' '1' "$(db "SELECT COUNT(*) FROM activity_logs WHERE id=$LOG_ID")"
expect 'POST /activity-logs = 405' '405' "$(status "$admin" POST /activity-logs "_token=$EDIT_TOKEN")"

# --- Pengaturan --------------------------------------------------------
expect 'GET /settings admin = 200' '200' "$(status "$admin" GET /settings)"
expect_contains 'Grup identitas tampil' "$admin.body" 'Identitas Aplikasi'
expect_contains 'Grup kebijakan stok tampil' "$admin.body" 'Kebijakan Stok'
expect_contains 'Grup keamanan tampil' "$admin.body" 'Keamanan'
expect_contains 'Field nama aplikasi tampil' "$admin.body" 's_app__name'
expect_contains 'Field nama perusahaan tampil' "$admin.body" 's_app__company'
expect_contains 'Field zona waktu tampil' "$admin.body" 's_app__timezone'
expect_contains 'Field notifikasi stok tampil' "$admin.body" 's_inventory__low_stock_notify'
expect_contains 'Field batas sesi tampil' "$admin.body" 's_security__session_lifetime'
SETTINGS_TOKEN="$(token "$admin.body")"

COMPANY_BEFORE="$(db "SELECT value FROM settings WHERE \`key\`='app.company'")"
COMPANY_TEST="PT QA HTTP $STAMP"

expect 'POST settings valid = 302' '302' "$(status "$admin" POST /settings "_token=$SETTINGS_TOKEN&s_app__name=SMARTA+Inventory+Management+System&s_app__company=$COMPANY_TEST&s_app__timezone=Asia/Jakarta&s_inventory__low_stock_notify=1&s_security__session_lifetime=60&s_security__max_login_attempts=5&s_security__lockout_minutes=15")"
expect 'Nama perusahaan tersimpan' "$COMPANY_TEST" "$(db "SELECT value FROM settings WHERE \`key\`='app.company'")"
expect 'Perubahan pengaturan tercatat di log' '1' "$([ "$(db "SELECT COUNT(*) FROM activity_logs WHERE action='settings.update' AND description LIKE '%app.company%'")" -ge 1 ] && echo 1 || echo 0)"

status "$admin" GET /settings >/dev/null
expect_contains 'Flash sukses pengaturan tampil' "$admin.body" 'Pengaturan disimpan'

status "$guest" GET /login >/dev/null
expect_contains 'Nama aplikasi dari pengaturan dipakai di halaman masuk' "$guest.body" 'SMARTA Inventory Management System'

status "$admin" GET /settings >/dev/null
SETTINGS_TOKEN="$(token "$admin.body")"
expect 'POST settings tidak valid = 422' '422' "$(status "$admin" POST /settings "_token=$SETTINGS_TOKEN&s_app__name=SMARTA+Inventory+Management+System&s_app__company=PT+QA&s_app__timezone=Mars/Olympus&s_inventory__low_stock_notify=1&s_security__session_lifetime=1&s_security__max_login_attempts=5&s_security__lockout_minutes=15")"
expect_contains 'Pesan validasi pengaturan tampil' "$admin.body" 'Periksa kembali pengaturan'
expect 'Nilai lama tidak berubah saat validasi gagal' "$COMPANY_TEST" "$(db "SELECT value FROM settings WHERE \`key\`='app.company'")"

status "$admin" GET /settings >/dev/null
SETTINGS_TOKEN="$(token "$admin.body")"
status "$admin" POST /settings "_token=$SETTINGS_TOKEN&s_app__name=SMARTA+Inventory+Management+System&s_app__company=$COMPANY_BEFORE&s_app__timezone=Asia/Jakarta&s_inventory__low_stock_notify=1&s_security__session_lifetime=60&s_security__max_login_attempts=5&s_security__lockout_minutes=15" >/dev/null
expect 'Nama perusahaan awal dipulihkan' "$COMPANY_BEFORE" "$(db "SELECT value FROM settings WHERE \`key\`='app.company'")"

# --- Profil staff ------------------------------------------------------
expect 'GET /profile staff = 200' '200' "$(status "$staff" GET /profile)"
expect_contains 'Profil staff menampilkan role' "$staff.body" 'Staff'
expect_missing 'Profil staff tidak bisa mengubah username' "$staff.body" 'name="username"'

# --- Bersih-bersih -----------------------------------------------------
"$PHP_BIN" -r '
require getcwd() . "/app/bootstrap.php";
$pdo = \App\Core\Database::pdo();
$pdo->prepare("DELETE FROM activity_logs WHERE action = \"settings.update\" AND description LIKE :d")
    ->execute(["d" => "%app.company%"]);
' "$USERNAME"

echo
echo "${PASS} PASS, ${FAIL} FAIL"
[ "$FAIL" -eq 0 ] || exit 1
