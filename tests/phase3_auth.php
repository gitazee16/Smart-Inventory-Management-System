<?php

declare(strict_types=1);

/**
 * Uji Phase 3 (CLI): autentikasi, throttle, role, dan activity log.
 * Semua data uji berada dalam transaksi yang di-ROLLBACK.
 *
 * Jalankan: php tests/phase3_auth.php
 */

require __DIR__ . '/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Services\LoginThrottle;

$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;

    if ($ok) {
        $pass++;
        echo "PASS  {$name}\n";

        return;
    }

    $fail++;
    echo "FAIL  {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$pdo = Database::pdo();
$pdo->beginTransaction();

$ip = '203.0.113.9';       // IP uji terpisah, tidak memengaruhi 127.0.0.1
$bruteIp = '203.0.113.10';

try {
    // 1. Hash password di database benar-benar hash (bukan plaintext).
    $hash = (string) $pdo->query("SELECT password_hash FROM users WHERE username = 'admin'")->fetchColumn();
    check('Password tersimpan sebagai hash', str_starts_with($hash, '$') && !str_contains($hash, 'Admin123'));
    check('password_verify cocok untuk admin', password_verify('Admin123!@#', $hash));

    // 2. Login sukses.
    $_SESSION = [];
    $result = Auth::attempt('admin', 'Admin123!@#', $ip);
    check('Login admin berhasil', $result['status'] === 'ok', 'status=' . $result['status']);
    check('Sesi menyimpan role admin', Auth::isAdmin());
    check('Sesi menyimpan id pengguna', Auth::id() === (int) $pdo->query("SELECT id FROM users WHERE username='admin'")->fetchColumn());
    check('Auth::user berisi nama lengkap', (Auth::user()['full_name'] ?? '') === 'Super Admin');
    check('last_login_at diperbarui', $pdo->query("SELECT last_login_at FROM users WHERE username='admin'")->fetchColumn() !== null);

    // 3. Logout.
    Auth::logout();
    check('Logout membersihkan sesi', !Auth::check() && Auth::user() === null);

    // 4. Identifier tidak peka huruf besar & login via email.
    $_SESSION = [];
    $result = Auth::attempt('ADMIN', 'Admin123!@#', $ip);
    check('Username tidak peka huruf besar', $result['status'] === 'ok');
    Auth::logout();

    $_SESSION = [];
    $result = Auth::attempt('staff@smarta.test', 'Staff123!@#', $ip);
    check('Login dengan email berhasil', $result['status'] === 'ok');
    check('Role staff terdeteksi', Auth::isStaff() && !Auth::isAdmin());
    Auth::logout();

    // 5. Password salah.
    $_SESSION = [];
    $result = Auth::attempt('admin', 'password-salah', $ip);
    check('Password salah ditolak', $result['status'] === 'invalid');
    check('Password salah tidak membuat sesi', !Auth::check());
    check('Sisa percobaan berkurang menjadi 4', $result['attempts_left'] === 4, 'sisa=' . $result['attempts_left']);

    // 6. Username tidak dikenal → pesan sama (tidak membocorkan akun).
    $result = Auth::attempt('tidak-ada-user', 'apapun', $ip);
    check('Username tidak dikenal ditolak sebagai invalid', $result['status'] === 'invalid');

    // 7. Akun nonaktif dengan password benar.
    $result = Auth::attempt('staff2', 'Staff123!@#', $ip);
    check('Akun nonaktif ditolak dengan status khusus', $result['status'] === 'inactive', 'status=' . $result['status']);
    check('Akun nonaktif tidak membuat sesi', !Auth::check());

    // 8. Throttle: 5 kegagalan per username + IP.
    for ($i = 1; $i <= 5; $i++) {
        Auth::attempt('bruteforce', 'salah', $bruteIp);
    }

    $throttle = new LoginThrottle($bruteIp, 'bruteforce');
    check('Throttle menghitung 5 kegagalan', $throttle->failedCount() >= 5, 'count=' . $throttle->failedCount());
    check('Throttle memblokir setelah batas', $throttle->isBlocked());

    $result = Auth::attempt('bruteforce', 'salah', $bruteIp);
    check('Percobaan ke-6 diblokir meski password apa pun', $result['status'] === 'blocked');
    check('retry_after wajar (60..900 detik)', $result['retry_after'] >= 60 && $result['retry_after'] <= 900, 'retry=' . $result['retry_after']);

    // 9. Login sukses mereset penghitung.
    $throttle->recordSuccess();
    check('Login sukses mereset penghitung kegagalan', !$throttle->isBlocked());

    // 10. Role helper.
    $_SESSION = [];
    Auth::attempt('admin', 'Admin123!@#', $ip);
    check('hasRole(admin) untuk admin', Auth::hasRole('admin'));
    check('hasRole(staff) false untuk admin', !Auth::hasRole('staff'));
    Auth::logout();

    // 11. Activity log tercatat tanpa data sensitif.
    $count = static function (string $action) use ($pdo): int {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM activity_logs WHERE action = :action');
        $stmt->execute(['action' => $action]);

        return (int) $stmt->fetchColumn();
    };

    check("Log 'login' tercatat", $count('login') > 0);
    check("Log 'login_failed' tercatat", $count('login_failed') > 0);
    check("Log 'login_blocked' tercatat", $count('login_blocked') > 0);

    $leak = (int) $pdo->query(
        "SELECT COUNT(*) FROM activity_logs
         WHERE description LIKE '%Admin123%' OR description LIKE '%password-salah%'"
    )->fetchColumn();
    check('Activity log tidak memuat password', $leak === 0, 'temuan=' . $leak);

    $plain = (int) $pdo->query(
        "SELECT COUNT(*) FROM login_attempts WHERE username LIKE '%Admin123%'"
    )->fetchColumn();
    check('login_attempts tidak memuat password', $plain === 0);
} catch (Throwable $e) {
    $fail++;
    echo 'FAIL  Exception: ' . $e->getMessage() . "\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION = [];
}

echo "\n{$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
