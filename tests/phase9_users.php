<?php

declare(strict_types=1);

/**
 * Phase 9 — uji service manajemen pengguna, log aktivitas, dan pengaturan.
 *
 * Uji ini menyentuh database nyata (bukan mock) lalu membersihkan data
 * uji di akhir. Password sementara diverifikasi terhadap hash di database,
 * bukan hanya panjangnya.
 *
 *   php tests/phase9_users.php
 */

require __DIR__ . '/bootstrap.php';

use App\Core\AppException;
use App\Core\Database;
use App\Services\ActivityLogService;
use App\Services\SettingService;
use App\Services\UserService;

$pass = 0;
$fail = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
    global $pass, $fail;

    if ($condition) {
        $pass++;
        echo "PASS  {$label}\n";

        return;
    }

    $fail++;
    echo "FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function scalar(string $sql, array $params = []): mixed
{
    $stmt = Database::pdo()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

function throwsAppException(callable $callback): ?string
{
    try {
        $callback();
    } catch (AppException $e) {
        return $e->getMessage();
    }

    return null;
}

$pdo = Database::pdo();
$stamp = date('His') . random_int(100, 999);
$username = 'qa_p9_' . $stamp;
$email = $username . '@smarta.test';
$adminId = (int) scalar("SELECT id FROM users WHERE username = 'admin' LIMIT 1");
$staffId = (int) scalar("SELECT id FROM users WHERE username = 'staff' LIMIT 1");
$managerId = (int) scalar("SELECT id FROM users WHERE username = 'manager' LIMIT 1");
$logStart = (int) scalar('SELECT COALESCE(MAX(id), 0) FROM activity_logs');
$createdIds = [];
$extraAdminId = null;
$deactivated = [];
$settingBefore = SettingService::get('app.company');

try {
    // ------------------------------------------------------------ create
    echo "== Membuat pengguna ==\n";

    $newId = UserService::create([
        'full_name' => 'QA Phase Nine',
        'username'  => $username,
        'email'     => $email,
        'role'      => 'staff',
        'password'  => 'RahasiaUji123',
        'is_active' => 1,
    ], $adminId);
    $createdIds[] = $newId;

    $created = UserService::find($newId);
    check('Pengguna baru tersimpan', $created !== null && $created['username'] === $username);
    check('Role pengguna baru staff', (string) $created['role'] === 'staff');
    check('Pengguna baru aktif', (int) $created['is_active'] === 1);
    check('must_change_password awal 0', (int) $created['must_change_password'] === 0);

    $hash = (string) scalar('SELECT password_hash FROM users WHERE id = :id', ['id' => $newId]);
    check('Password disimpan sebagai hash', $hash !== '' && $hash !== 'RahasiaUji123');
    check('Hash dapat diverifikasi', password_verify('RahasiaUji123', $hash));
    check('Plaintext password tidak tersimpan', !str_contains($hash, 'RahasiaUji123'));

    $logCreate = scalar(
        "SELECT COUNT(*) FROM activity_logs WHERE action = 'user.create' AND entity_id = :id",
        ['id' => $newId]
    );
    check('Pembuatan pengguna tercatat di log', (int) $logCreate === 1);

    $duplicate = throwsAppException(static fn (): int => UserService::create([
        'full_name' => 'Duplikat',
        'username'  => $username,
        'email'     => 'lain_' . $email,
        'role'      => 'staff',
        'password'  => 'RahasiaUji123',
        'is_active' => 1,
    ], $adminId));
    check('Username duplikat ditolak', $duplicate !== null && str_contains((string) $duplicate, 'sudah digunakan'));

    $duplicateEmail = throwsAppException(static fn (): int => UserService::create([
        'full_name' => 'Duplikat Email',
        'username'  => 'qa_dup_' . substr($stamp, -5),
        'email'     => $email,
        'role'      => 'staff',
        'password'  => 'RahasiaUji123',
        'is_active' => 1,
    ], $adminId));
    check('Email duplikat ditolak', $duplicateEmail !== null && str_contains((string) $duplicateEmail, 'sudah digunakan'));

    // ------------------------------------------------------------ filters
    echo "== Filter dan pencarian ==\n";

    $bySearch = UserService::paginate($username, '', '', 1);
    check('Pencarian username menemukan pengguna', $bySearch['total'] === 1 && (int) $bySearch['items'][0]['id'] === $newId);

    $byEmail = UserService::paginate($email, '', '', 1);
    check('Pencarian email menemukan pengguna', $byEmail['total'] === 1);

    $byRole = UserService::paginate('', 'staff', '', 1, 100);
    $roleIds = array_map(static fn (array $row): int => (int) $row['id'], $byRole['items']);
    check('Filter role staff hanya berisi staff', in_array($newId, $roleIds, true));
    check('Filter role staff tidak berisi admin', (int) scalar("SELECT id FROM users WHERE username='admin'") !== 0
        && !in_array($adminId, $roleIds, true));

    $inactivePage = UserService::paginate($username, '', 'inactive', 1);
    check('Filter status nonaktif menyaring pengguna aktif', $inactivePage['total'] === 0);

    $summary = UserService::summary();
    check('Ringkasan total pengguna sesuai DB', $summary['total'] === (int) scalar('SELECT COUNT(*) FROM users'));
    check('Ringkasan admin aktif sesuai DB',
        $summary['admin_active'] === (int) scalar("SELECT COUNT(*) FROM users WHERE role='admin' AND is_active=1"));

    // ------------------------------------------------------------ update
    echo "== Ubah pengguna ==\n";

    UserService::update($newId, [
        'full_name' => 'QA Phase Nine Updated',
        'email'     => 'updated_' . $email,
        'role'      => 'admin',
        'is_active' => 1,
    ], $adminId);

    $updated = UserService::find($newId);
    check('Nama pengguna diperbarui', $updated['full_name'] === 'QA Phase Nine Updated');
    check('Email pengguna diperbarui', $updated['email'] === 'updated_' . $email);
    check('Role pengguna diperbarui', (string) $updated['role'] === 'admin');
    check('Perubahan pengguna tercatat di log',
        (int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action='user.update' AND entity_id=:id", ['id' => $newId]) >= 1);

    // ------------------------------------------------- proteksi akun sendiri
    echo "== Proteksi akun sendiri ==\n";

    $selfDemote = throwsAppException(static fn (): array => UserService::update($adminId, [
        'full_name' => 'Super Admin',
        'email'     => 'admin@smarta.test',
        'role'      => 'staff',
        'is_active' => 1,
    ], $adminId));
    check('Admin tidak bisa menurunkan role sendiri', $selfDemote !== null && str_contains((string) $selfDemote, 'sendiri'));

    $selfDeactivate = throwsAppException(static fn (): bool => UserService::toggleActive($adminId, $adminId));
    check('Admin tidak bisa menonaktifkan diri sendiri', $selfDeactivate !== null && str_contains((string) $selfDeactivate, 'sendiri'));

    $selfReset = throwsAppException(static fn (): string => UserService::resetPassword($adminId, $adminId));
    check('Admin tidak bisa reset password sendiri lewat manajemen', $selfReset !== null && str_contains((string) $selfReset, 'Profil'));

    check('Admin tetap aktif setelah percobaan', (int) scalar('SELECT is_active FROM users WHERE id = :id', ['id' => $adminId]) === 1);
    check('Role admin tidak berubah setelah percobaan', (string) scalar('SELECT role FROM users WHERE id = :id', ['id' => $adminId]) === 'admin');

    // ------------------------------------------------- admin terakhir
    echo "== Proteksi admin terakhir ==\n";

    // Siapkan kondisi: hanya admin utama yang aktif.
    if ($managerId > 0) {
        UserService::toggleActive($managerId, $adminId);
        $deactivated[] = $managerId;
    }
    UserService::toggleActive($newId, $adminId);
    $deactivated[] = $newId;

    $activeAdmins = (int) scalar("SELECT COUNT(*) FROM users WHERE role='admin' AND is_active=1");
    check('Kondisi uji menyisakan satu admin aktif', $activeAdmins === 1);

    $lastToggle = throwsAppException(static fn (): bool => UserService::toggleActive($adminId, $staffId));
    check('Admin aktif terakhir tidak bisa dinonaktifkan', $lastToggle !== null && str_contains((string) $lastToggle, 'minimal satu administrator'));

    $lastDemote = throwsAppException(static fn (): array => UserService::update($adminId, [
        'full_name' => 'Super Admin',
        'email'     => 'admin@smarta.test',
        'role'      => 'staff',
        'is_active' => 1,
    ], $staffId));
    check('Admin aktif terakhir tidak bisa diturunkan role', $lastDemote !== null && str_contains((string) $lastDemote, 'minimal satu administrator'));

    check('Admin utama tetap aktif & admin', (int) scalar("SELECT is_active FROM users WHERE id=:id", ['id' => $adminId]) === 1
        && (string) scalar("SELECT role FROM users WHERE id=:id", ['id' => $adminId]) === 'admin');

    // Pulihkan.
    foreach (array_reverse($deactivated) as $restoreId) {
        UserService::toggleActive($restoreId, $adminId);
    }
    $deactivated = [];
    check('Admin pendukung aktif kembali', (int) scalar("SELECT COUNT(*) FROM users WHERE role='admin' AND is_active=1") >= 2);

    // ------------------------------------------------- reset password
    echo "== Reset password ==\n";

    $temporary = UserService::resetPassword($newId, $adminId);
    $resetRow = UserService::find($newId);
    $resetHash = (string) scalar('SELECT password_hash FROM users WHERE id = :id', ['id' => $newId]);

    check('Password sementara 12 karakter', strlen($temporary) === 12);
    check('Password sementara memuat huruf besar', preg_match('/[A-Z]/', $temporary) === 1);
    check('Password sementara memuat huruf kecil', preg_match('/[a-z]/', $temporary) === 1);
    check('Password sementara memuat angka', preg_match('/\d/', $temporary) === 1);
    check('Hash password sementara tersimpan', password_verify($temporary, $resetHash));
    check('Password lama tidak berlaku lagi', !password_verify('RahasiaUji123', $resetHash));
    check('must_change_password diset setelah reset', (int) $resetRow['must_change_password'] === 1);
    check('Sesi pengguna diinvalidasi setelah reset', $resetRow['sessions_invalidated_at'] !== null);

    $resetLog = (string) scalar(
        "SELECT description FROM activity_logs WHERE action='user.reset_password' AND entity_id=:id ORDER BY id DESC LIMIT 1",
        ['id' => $newId]
    );
    check('Reset password tercatat di log', $resetLog !== '');
    check('Password sementara tidak ada di log', !str_contains($resetLog, $temporary));
    check('Hash tidak ada di log', !str_contains($resetLog, $resetHash));

    // ------------------------------------------------- ganti password
    echo "== Ganti password sendiri ==\n";

    $wrongCurrent = throwsAppException(static function () use ($newId): void {
        UserService::changePassword($newId, 'SalahSekali123', 'PasswordBaru123');
    });
    check('Password lama salah ditolak', $wrongCurrent !== null && str_contains((string) $wrongCurrent, 'tidak sesuai'));

    $samePassword = throwsAppException(static function () use ($newId, $temporary): void {
        UserService::changePassword($newId, $temporary, $temporary);
    });
    check('Password baru sama dengan lama ditolak', $samePassword !== null && str_contains((string) $samePassword, 'berbeda'));

    UserService::changePassword($newId, $temporary, 'PasswordBaru123');
    $changedHash = (string) scalar('SELECT password_hash FROM users WHERE id = :id', ['id' => $newId]);
    $afterChange = UserService::find($newId);

    check('Password baru dapat diverifikasi', password_verify('PasswordBaru123', $changedHash));
    check('Password sementara tidak berlaku setelah ganti', !password_verify($temporary, $changedHash));
    check('must_change_password kembali 0', (int) $afterChange['must_change_password'] === 0);
    check('Ganti password tercatat di log',
        (int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action='user.password_changed' AND entity_id=:id", ['id' => $newId]) === 1);

    // ------------------------------------------------- profil
    echo "== Profil ==\n";

    UserService::updateProfile($newId, 'QA Profil Baru', 'profil_' . $email, $newId);
    $profile = UserService::find($newId);
    check('Nama profil diperbarui', $profile['full_name'] === 'QA Profil Baru');
    check('Email profil diperbarui', $profile['email'] === 'profil_' . $email);

    $emailTaken = throwsAppException(static fn (): array => UserService::updateProfile($newId, 'QA Profil Baru', 'admin@smarta.test', $newId));
    check('Email milik pengguna lain ditolak saat ubah profil', $emailTaken !== null && str_contains((string) $emailTaken, 'sudah digunakan'));

    // ------------------------------------------------- log aktivitas
    echo "== Log aktivitas ==\n";

    $filtered = ActivityLogService::paginate(['action' => 'user.reset_password'], 1);
    check('Filter aksi log berfungsi', $filtered['total'] >= 1);
    check('Seluruh baris filter beraksi sama',
        array_reduce($filtered['items'], static fn (bool $ok, array $row): bool => $ok && $row['action'] === 'user.reset_password', true));

    $byUser = ActivityLogService::paginate(['user' => $newId], 1);
    check('Filter pengguna log berfungsi', $byUser['total'] >= 1);
    check('Log memuat IP address', (string) $byUser['items'][0]['ip_address'] !== '');
    check('Log memuat user agent', (string) $byUser['items'][0]['user_agent'] !== '');

    $today = date('Y-m-d');
    $byDate = ActivityLogService::paginate(['date_from' => $today, 'date_to' => $today], 1);
    check('Filter tanggal hari ini berfungsi', $byDate['total'] >= 1);

    $invalidDate = ActivityLogService::paginate(['date_from' => '2026-13-40'], 1);
    check('Tanggal tidak valid diabaikan', $invalidDate['total'] >= $byDate['total']);

    $firstLogId = (int) $byUser['items'][0]['id'];
    $detail = ActivityLogService::find($firstLogId);
    check('Detail log dapat dibaca', $detail !== null && (int) $detail['id'] === $firstLogId);
    check('Detail log tidak memuat hash password', !str_contains(json_encode($detail), '$2y$'));

    check('ActivityLogService tidak punya method update', !method_exists(ActivityLogService::class, 'update'));
    check('ActivityLogService tidak punya method delete', !method_exists(ActivityLogService::class, 'delete'));

    $options = ActivityLogService::filterOptions();
    check('Pilihan filter pengguna tersedia', $options['users'] !== []);
    check('Pilihan filter aksi tersedia', in_array('user.reset_password', $options['actions'], true));

    // ------------------------------------------------- pengaturan
    echo "== Pengaturan ==\n";

    $newCompany = 'PT QA ' . $stamp;
    $changedKeys = SettingService::update([
        'app.name'                    => 'SMARTA Inventory Management System',
        'app.company'                 => $newCompany,
        'app.timezone'                => 'Asia/Jakarta',
        'inventory.low_stock_notify'  => '1',
        'security.session_lifetime'   => '60',
        'security.max_login_attempts' => '5',
        'security.lockout_minutes'    => '15',
    ], $adminId);

    check('Perubahan pengaturan melaporkan key yang berubah', $changedKeys === ['app.company']);
    check('Nilai pengaturan tersimpan', SettingService::get('app.company') === $newCompany);
    check('Perubahan pengaturan tercatat di log',
        (int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action='settings.update' AND id > :id", ['id' => $logStart]) >= 1);

    $settingsLog = (string) scalar(
        "SELECT description FROM activity_logs WHERE action='settings.update' ORDER BY id DESC LIMIT 1"
    );
    check('Log pengaturan memuat daftar key', str_contains($settingsLog, 'app.company'));

    $repeat = SettingService::update([
        'app.name'                    => 'SMARTA Inventory Management System',
        'app.company'                 => $newCompany,
        'app.timezone'                => 'Asia/Jakarta',
        'inventory.low_stock_notify'  => '1',
        'security.session_lifetime'   => '60',
        'security.max_login_attempts' => '5',
        'security.lockout_minutes'    => '15',
    ], $adminId);
    check('Menyimpan nilai sama tidak menghasilkan perubahan', $repeat === []);

    $invalidInt = throwsAppException(static fn (): array => SettingService::update([
        'app.name'                    => 'SMARTA Inventory Management System',
        'app.company'                 => 'PT QA',
        'app.timezone'                => 'Asia/Jakarta',
        'inventory.low_stock_notify'  => '1',
        'security.session_lifetime'   => '9999',
        'security.max_login_attempts' => '5',
        'security.lockout_minutes'    => '15',
    ], $adminId));
    check('Nilai integer di luar rentang ditolak', $invalidInt !== null && str_contains((string) $invalidInt, 'Periksa kembali'));

    $zoneException = null;
    try {
        SettingService::update([
            'app.name'                    => 'SMARTA Inventory Management System',
            'app.company'                 => 'PT QA',
            'app.timezone'                => 'Mars/Olympus',
            'inventory.low_stock_notify'  => '1',
            'security.session_lifetime'   => '60',
            'security.max_login_attempts' => '5',
            'security.lockout_minutes'    => '15',
        ], $adminId);
    } catch (AppException $e) {
        $zoneException = $e;
    }
    check(
        'Zona waktu tidak dikenal ditolak',
        $zoneException !== null
            && str_contains($zoneException->getMessage(), 'Periksa kembali')
            && str_contains(implode(' ', $zoneException->errors()), 'Zona waktu')
    );

    $boolOff = SettingService::update([
        'app.name'                    => 'SMARTA Inventory Management System',
        'app.company'                 => $newCompany,
        'app.timezone'                => 'Asia/Jakarta',
        'security.session_lifetime'   => '60',
        'security.max_login_attempts' => '5',
        'security.lockout_minutes'    => '15',
    ], $adminId);
    check('Checkbox notifikasi yang tidak dikirim menjadi 0', in_array('inventory.low_stock_notify', $boolOff, true));
    check('Nilai boolean tersimpan sebagai 0', SettingService::get('inventory.low_stock_notify') === '0');
} finally {
    // --------------------------------------------------------- pembersihan
    foreach ($deactivated as $restoreId) {
        try {
            UserService::toggleActive($restoreId, $adminId);
        } catch (Throwable) {
            // abaikan
        }
    }

    // Kembalikan pengaturan awal.
    if (is_string($settingBefore) && $settingBefore !== '') {
        try {
            SettingService::update([
                'app.name'                    => 'SMARTA Inventory Management System',
                'app.company'                 => $settingBefore,
                'app.timezone'                => 'Asia/Jakarta',
                'inventory.low_stock_notify'  => '1',
                'security.session_lifetime'   => '60',
                'security.max_login_attempts' => '5',
                'security.lockout_minutes'    => '15',
            ], $adminId);
        } catch (Throwable) {
            // abaikan
        }
    }

    if ($createdIds !== []) {
        $in = implode(',', array_map('intval', $createdIds));
        $pdo->exec('DELETE FROM activity_logs WHERE entity_type = "user" AND entity_id IN (' . $in . ')');
        $pdo->exec('DELETE FROM users WHERE id IN (' . $in . ')');
    }

    // Hapus log khusus uji ini (pengaturan) tanpa menyentuh log lain.
    $pdo->prepare("DELETE FROM activity_logs WHERE action = 'settings.update' AND id > :id AND description LIKE '%app.company%'")
        ->execute(['id' => $logStart]);
}

echo "\n{$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
