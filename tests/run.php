<?php

declare(strict_types=1);

/**
 * SMARTA — test runner utama (Phase 10).
 *
 * Menjalankan skenario bagian 13 spesifikasi terhadap aplikasi nyata:
 * auth & role, master data, transaksi masuk/keluar, laporan & export,
 * activity log, keamanan dasar, dan alur end-to-end termasuk reversal.
 *
 *   php tests/run.php
 *   php tests/run.php --base=http://127.0.0.1:8099   (pakai server yang sudah jalan)
 *
 * Environment default: .env.testing (dapat diarahkan lewat SMARTA_ENV_FILE).
 * Runner menolak APP_ENV=production dan database tanpa akhiran _test/_testing.
 *
 * Bila --base tidak diberikan, runner menyalakan PHP built-in server sendiri
 * pada port acak (loopback) lalu mematikannya saat selesai. Data uji selalu
 * dibersihkan di akhir, termasuk bila ada kegagalan.
 */

if (PHP_SAPI !== 'cli') {
    exit("tests/run.php hanya untuk CLI.\n");
}

$root = dirname(__DIR__);
$fromEnv = getenv('SMARTA_ENV_FILE');
$envFile = is_string($fromEnv) && $fromEnv !== '' ? $fromEnv : $root . '/.env.testing';

if (!is_file($envFile)) {
    fwrite(STDERR, "Environment uji tidak ditemukan: {$envFile}\n");
    fwrite(STDERR, "Salin .env.testing.example menjadi .env.testing, lalu jalankan php database/setup_test.php.\n");
    exit(2);
}

putenv('SMARTA_ENV_FILE=' . $envFile);
require $root . '/app/bootstrap.php';

use App\Core\Database;

$appEnv = (string) config('app.env', 'local');
$dbName = (string) config('database.database', '');

if (strtolower(trim($appEnv)) === 'production') {
    fwrite(STDERR, "DITOLAK: tests/run.php tidak boleh dijalankan dengan APP_ENV=production.\n");
    exit(2);
}

if (preg_match('/_test(?:ing)?$/i', $dbName) !== 1) {
    fwrite(STDERR, "DITOLAK: database uji harus berakhiran _test atau _testing (sekarang: {$dbName}).\n");
    fwrite(STDERR, "Periksa DB_DATABASE pada environment uji, lalu jalankan php database/setup_test.php.\n");
    exit(2);
}
$pass = 0;
$fail = 0;
$failures = [];
$server = null;
$serverLog = null;

/**
 * @param array<int,string> $argv
 */
function option(array $argv, string $name): ?string
{
    foreach ($argv as $arg) {
        if (str_starts_with($arg, '--' . $name . '=')) {
            return substr($arg, strlen($name) + 3);
        }
    }

    return null;
}

function check(string $label, bool $condition, string $detail = ''): bool
{
    global $pass, $fail, $failures;

    if ($condition) {
        $pass++;
        echo "PASS  {$label}\n";

        return true;
    }

    $fail++;
    $failures[] = $label . ($detail !== '' ? ' — ' . $detail : '');
    echo "FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";

    return false;
}

function section(string $title): void
{
    echo "\n== {$title} ==\n";
}

function scalar(string $sql, array $params = []): mixed
{
    $stmt = Database::pdo()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

/**
 * @return array<int,array<string,mixed>>
 */
function rows(string $sql, array $params = []): array
{
    $stmt = Database::pdo()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function freePort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

    if ($socket === false) {
        throw new RuntimeException('Tidak bisa mencari port kosong: ' . $error);
    }

    $name = (string) stream_socket_get_name($socket, false);
    fclose($socket);

    return (int) substr($name, strrpos($name, ':') + 1);
}

function startServer(string $root, string $envFile): array
{
    $port = freePort();
    $log = sys_get_temp_dir() . '/smarta-test-server-' . getmypid() . '.log';
    $command = escapeshellarg(PHP_BINARY)
        . ' -S 127.0.0.1:' . $port
        . ' -t ' . escapeshellarg($root . '/public')
        . ' ' . escapeshellarg($root . '/public/router.php');

    $env = getenv();
    if (!is_array($env)) {
        $env = [];
    }
    $env['SMARTA_ENV_FILE'] = $envFile;

    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $root,
        $env,
        ['bypass_shell' => true]
    );

    if (!is_resource($process)) {
        throw new RuntimeException('Gagal menyalakan server uji.');
    }

    return [$process, 'http://127.0.0.1:' . $port, $log];
}

function waitForServer(string $base, $process): bool
{
    for ($i = 0; $i < 60; $i++) {
        $ch = curl_init($base . '/login');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($status === 200 && is_string($body) && str_contains($body, 'Masuk ke akun Anda')) {
            return true;
        }

        $state = proc_get_status($process);
        if (!$state['running']) {
            return false;
        }

        usleep(200000);
    }

    return false;
}

final class Client
{
    private string $jar;

    public function __construct(private string $base, string $name)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'smarta-jar-' . $name . '-') ?: '';
    }

    public function __destruct()
    {
        if ($this->jar !== '' && is_file($this->jar)) {
            @unlink($this->jar);
        }
    }

    /**
     * @param array<string,mixed>|string|null $data
     * @return array{status:int,headers:string,body:string,location:?string}
     */
    public function request(string $method, string $path, array|string|null $data = null): array
    {
        $ch = curl_init($this->base . $path);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_COOKIEFILE     => $this->jar,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_TIMEOUT        => 20,
        ];

        if ($data !== null) {
            $options[CURLOPT_POSTFIELDS] = is_array($data) ? http_build_query($data) : $data;
        }

        curl_setopt_array($ch, $options);
        $raw = (string) curl_exec($ch);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $headers = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);

        return [
            'status'   => $status,
            'headers'  => $headers,
            'body'     => $body,
            'location' => preg_match('/^Location:\s*(.+)$/mi', $headers, $m) === 1 ? trim($m[1]) : null,
        ];
    }

    /**
     * @return array{status:int,headers:string,body:string,location:?string}
     */
    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    /**
     * @param array<string,mixed>|string $data
     * @return array{status:int,headers:string,body:string,location:?string}
     */
    public function post(string $path, array|string $data): array
    {
        return $this->request('POST', $path, $data);
    }

    public function token(string $html): string
    {
        return preg_match('/name="_token" value="([a-f0-9]+)"/', $html, $m) === 1 ? $m[1] : '';
    }

    /**
     * @return array{status:int,headers:string,body:string,location:?string}
     */
    public function login(string $identifier, string $password): array
    {
        $page = $this->get('/login');
        $token = $this->token($page['body']);

        return $this->post('/login', [
            '_token'     => $token,
            'identifier' => $identifier,
            'password'   => $password,
        ]);
    }
}

function contains(array $response, string $needle): bool
{
    return str_contains($response['body'], $needle);
}

function cleanupTestData(): void
{
    $pdo = Database::pdo();

    // Isolasi uji: throttle login dari uji fase lain memakai IP loopback yang
    // sama, sehingga status blokir harus direset sebelum skenario dijalankan.
    $pdo->exec("DELETE FROM login_attempts WHERE ip_address IN ('127.0.0.1', '::1')");
    $products = $pdo->query("SELECT id FROM products WHERE sku LIKE 'QA10-%'")->fetchAll(PDO::FETCH_COLUMN);

    if ($products !== []) {
        $ids = implode(',', array_map('intval', $products));

        $trxIds = $pdo->query(
            'SELECT DISTINCT transaction_id FROM stock_transaction_items WHERE product_id IN (' . $ids . ')'
        )->fetchAll(PDO::FETCH_COLUMN);
        $trxList = $trxIds === [] ? '0' : implode(',', array_map('intval', $trxIds));

        $pdo->exec('DELETE FROM notification_reads WHERE notification_id IN (SELECT id FROM notifications WHERE product_id IN (' . $ids . '))');
        $pdo->exec('DELETE FROM notifications WHERE product_id IN (' . $ids . ')');
        $pdo->exec('DELETE FROM stock_transaction_items WHERE product_id IN (' . $ids . ')');
        // Lepas relasi reversal lebih dulu: FK reversal_of_id bersifat RESTRICT.
        $pdo->exec('UPDATE stock_transactions SET reversal_of_id = NULL WHERE id IN (' . $trxList . ')');
        $pdo->exec('DELETE FROM stock_transactions WHERE id IN (' . $trxList . ')');
        $pdo->exec('DELETE FROM activity_logs WHERE (entity_type = "product" AND entity_id IN (' . $ids . '))'
            . ' OR (entity_type = "transaction" AND entity_id IN (' . $trxList . '))'
            . " OR description LIKE '%QA10%'");
        $pdo->exec('DELETE FROM products WHERE id IN (' . $ids . ')');
    }

    $pdo->exec("DELETE FROM activity_logs WHERE description LIKE '%QA10%'");
}

// --------------------------------------------------------------- setup
cleanupTestData();

$base = option($argv, 'base');

if ($base !== null) {
    $host = strtolower((string) parse_url($base, PHP_URL_HOST));
    if (!in_array($host, ['127.0.0.1', 'localhost', '::1', '[::1]'], true)) {
        fwrite(STDERR, "DITOLAK: --base hanya boleh menunjuk loopback (127.0.0.1/localhost/::1).\n");
        exit(2);
    }

    $base = rtrim($base, '/');
    check('Server target dapat diakses', (new Client($base, 'ping'))->get('/login')['status'] === 200);
} else {
    [$server, $base, $serverLog] = startServer($root, $envFile);
    check('Server uji terisolasi menyala', waitForServer($base, $server), $serverLog ?? '');

    register_shutdown_function(static function () use ($server, $serverLog): void {
        if (is_resource($server)) {
            proc_terminate($server);
            proc_close($server);
        }
        if (is_string($serverLog) && is_file($serverLog)) {
            @unlink($serverLog);
        }
    });
}

$admin = new Client($base, 'admin');
$staff = new Client($base, 'staff');
$guest = new Client($base, 'guest');

$stamp = date('His') . random_int(10, 99);
$skuA = 'QA10-A-' . $stamp;
$skuB = 'QA10-B-' . $stamp;
$skuC = 'QA10-C-' . $stamp;
$categoryId = (int) scalar('SELECT id FROM categories WHERE is_active = 1 ORDER BY id ASC LIMIT 1');

try {
    // ------------------------------------------------------- environment
    section('Lingkungan & integritas database');

    check('PHP >= 8.1', version_compare(PHP_VERSION, '8.1.0', '>='), PHP_VERSION);
    check('Timezone PHP Asia/Jakarta', date_default_timezone_get() === 'Asia/Jakarta', date_default_timezone_get());
    check('Timezone MySQL Asia/Jakarta', (string) scalar('SELECT @@session.time_zone') === '+07:00', (string) scalar('SELECT @@session.time_zone'));
    check('Migrasi tercatat di database', (int) scalar('SELECT COUNT(*) FROM migrations') >= 7);

    $mismatch = (int) scalar(
        'SELECT COUNT(*) FROM products p
         WHERE p.stock_qty <> (SELECT COALESCE(SUM(i.qty_change), 0) FROM stock_transaction_items i WHERE i.product_id = p.id)'
    );
    check('Stok semua produk sama dengan ledger', $mismatch === 0, "selisih={$mismatch}");

    // -------------------------------------------------------------- auth
    section('Autentikasi & otorisasi');

    $loginPage = $guest->get('/login');
    check('GET /login = 200', $loginPage['status'] === 200);
    check('Halaman login memuat form', contains($loginPage, 'Masuk ke akun Anda'));

    $adminLogin = $admin->login('admin', 'Admin123!@#');
    check('Login admin berhasil (302)', $adminLogin['status'] === 302);
    check('Dashboard admin dapat dibuka', $admin->get('/')['status'] === 200);
    check('Admin dapat membuka /users', $admin->get('/users')['status'] === 200);

    $staffLogin = $staff->login('staff', 'Staff123!@#');
    check('Login staff berhasil (302)', $staffLogin['status'] === 302);
    check('Staff dapat membuka data barang', $staff->get('/products')['status'] === 200);

    check('Staff ditolak di /users (403)', $staff->get('/users')['status'] === 403);
    check('Staff ditolak di /activity-logs (403)', $staff->get('/activity-logs')['status'] === 403);
    check('Staff ditolak di /settings (403)', $staff->get('/settings')['status'] === 403);
    check('Staff ditolak export laporan (403)', $staff->get('/reports/export?tab=stock&format=csv')['status'] === 403);

    $wrong = $guest->login('admin', 'PasswordSalah123');
    check('Password salah ditolak (422)', $wrong['status'] === 422);
    check('Pesan login gagal generik', contains($wrong, 'Username/email atau password salah'));

    $inactive = (new Client($base, 'inactive'))->login('staff2', 'Staff123!@#');
    check('Akun nonaktif ditolak (403)', $inactive['status'] === 403);
    check('Pesan akun nonaktif jelas', contains($inactive, 'tidak aktif'));

    check('Tamu diarahkan ke login', $guest->get('/products')['status'] === 302
        && str_contains((string) $guest->get('/products')['location'], '/login'));

    $noCsrf = $guest->post('/login', ['identifier' => 'admin', 'password' => 'Admin123!@#']);
    check('POST login tanpa CSRF = 419', $noCsrf['status'] === 419);

    // ------------------------------------------------------- master data
    section('Master data barang');

    $createForm = $admin->get('/products/create');
    $formToken = $admin->token($createForm['body']);
    check('Form tambah barang dapat dibuka', $createForm['status'] === 200);

    $createProduct = static function (string $sku, string $name, int $opening) use ($admin, $formToken, $categoryId): array {
        return $admin->post('/products', [
            '_token'           => $formToken,
            'sku'              => $sku,
            'name'             => $name,
            'category_id'      => $categoryId,
            'unit'             => 'pcs',
            'min_stock'        => 2,
            'opening_stock'    => $opening,
            'purchase_price'   => 1000,
            'selling_price'    => 1500,
            'storage_location' => 'Rak Uji',
            'description'      => 'Data uji otomatis QA10',
            'is_active'        => 1,
        ]);
    };

    $created = $createProduct($skuA, 'QA10 Barang A', 10);
    check('Tambah barang + stok awal = 302', $created['status'] === 302);

    $productA = rows('SELECT id, stock_qty FROM products WHERE sku = :sku', ['sku' => $skuA])[0] ?? null;
    check('Barang tersimpan di database', $productA !== null);
    check('Stok awal 10 tercatat', $productA !== null && (int) $productA['stock_qty'] === 10);

    $openingTrx = $productA === null ? null : rows(
        "SELECT t.id, t.type, t.source_or_purpose FROM stock_transactions t
         INNER JOIN stock_transaction_items i ON i.transaction_id = t.id
         WHERE i.product_id = :id AND t.type = 'in' LIMIT 1",
        ['id' => (int) $productA['id']]
    )[0] ?? null;
    check('Stok awal dibuat sebagai transaksi masuk', $openingTrx !== null && (string) $openingTrx['source_or_purpose'] === 'Saldo Awal');

    $ledgerA = $productA === null ? -1 : (int) scalar(
        'SELECT COALESCE(SUM(qty_change), 0) FROM stock_transaction_items WHERE product_id = :id',
        ['id' => (int) $productA['id']]
    );
    check('Ledger barang A = stok 10', $ledgerA === 10, "ledger={$ledgerA}");

    $duplicate = $createProduct($skuA, 'QA10 Duplikat', 0);
    check('SKU duplikat ditolak (422)', $duplicate['status'] === 422);
    check('Pesan SKU duplikat jelas', contains($duplicate, 'sudah digunakan'));

    $editForm = $admin->get('/products/' . (int) $productA['id'] . '/edit');
    $editToken = $admin->token($editForm['body']);
    $edit = $admin->post('/products/' . (int) $productA['id'], [
        '_token'           => $editToken,
        'sku'              => $skuA,
        'name'             => 'QA10 Barang A Diubah',
        'category_id'      => $categoryId,
        'unit'             => 'pcs',
        'min_stock'        => 2,
        'purchase_price'   => 1000,
        'selling_price'    => 1500,
        'storage_location' => 'Rak Uji',
        'description'      => 'Data uji otomatis QA10',
        'is_active'        => 1,
    ]);
    check('Edit master barang = 302', $edit['status'] === 302);
    check('Edit tidak mengubah stok', (int) scalar('SELECT stock_qty FROM products WHERE id = :id', ['id' => (int) $productA['id']]) === 10);
    check('Nama barang berubah', (string) scalar('SELECT name FROM products WHERE id = :id', ['id' => (int) $productA['id']]) === 'QA10 Barang A Diubah');

    $deleteUsed = $admin->post('/products/' . (int) $productA['id'] . '/delete', ['_token' => $editToken]);
    check('Hapus barang bertransaksi = 302 (ditolak dengan pesan)', $deleteUsed['status'] === 302);
    check('Barang bertransaksi tetap ada', (int) scalar('SELECT COUNT(*) FROM products WHERE id = :id', ['id' => (int) $productA['id']]) === 1);

    $createProduct($skuB, 'QA10 Barang B', 0);
    $productB = rows('SELECT id FROM products WHERE sku = :sku', ['sku' => $skuB])[0] ?? null;
    check('Barang tanpa transaksi dapat dibuat', $productB !== null);
    $admin->post('/products/' . (int) $productB['id'] . '/delete', ['_token' => $editToken]);
    check('Barang tanpa transaksi dapat dihapus', (int) scalar('SELECT COUNT(*) FROM products WHERE id = :id', ['id' => (int) $productB['id']]) === 0);

    // ------------------------------------------------------ stock out
    section('Transaksi stok keluar');

    $outForm = $admin->get('/transactions/out/create');
    $outToken = $admin->token($outForm['body']);
    check('Form barang keluar dapat dibuka', $outForm['status'] === 200);

    $outPayload = static fn (int $qty): array => [
        '_token'            => $outToken,
        'trx_date'          => date('Y-m-d\TH:i'),
        'source_or_purpose' => 'Pemakaian uji QA10',
        'recipient'         => 'Bagian Uji',
        'notes'             => 'Uji otomatis QA10',
        'items'             => [
            ['product_id' => (int) $productA['id'], 'qty' => $qty, 'unit_cost' => ''],
        ],
    ];

    $outOk = $admin->post('/transactions/out', $outPayload(3));
    check('Barang keluar 3 unit = 302', $outOk['status'] === 302);
    check('Stok berkurang menjadi 7', (int) scalar('SELECT stock_qty FROM products WHERE id = :id', ['id' => (int) $productA['id']]) === 7);

    $outTrx = rows(
        "SELECT t.id, t.trx_number, t.status FROM stock_transactions t
         INNER JOIN stock_transaction_items i ON i.transaction_id = t.id
         WHERE i.product_id = :id AND t.type = 'out' ORDER BY t.id DESC LIMIT 1",
        ['id' => (int) $productA['id']]
    )[0] ?? null;
    check('Dokumen barang keluar tercatat', $outTrx !== null && str_starts_with((string) $outTrx['trx_number'], 'OUT-'));

    $outCountBefore = (int) scalar("SELECT COUNT(*) FROM stock_transactions WHERE type = 'out'");
    $insufficient = $admin->post('/transactions/out', $outPayload(999));
    check('Keluar melebihi stok ditolak (422)', $insufficient['status'] === 422);
    check('Pesan stok tidak cukup jelas', contains($insufficient, 'Stok tersedia'));
    check('Stok tidak berubah setelah penolakan', (int) scalar('SELECT stock_qty FROM products WHERE id = :id', ['id' => (int) $productA['id']]) === 7);
    check('Tidak ada dokumen keluar tambahan', (int) scalar("SELECT COUNT(*) FROM stock_transactions WHERE type = 'out'") === $outCountBefore);

    $staffOut = $staff->get('/transactions/out/create');
    check('Staff tidak dapat membuka form transaksi (403)', $staffOut['status'] === 403);

    // --------------------------------------------------------- reports
    section('Laporan & export');

    $report = $admin->get('/reports?tab=stock&q=' . urlencode($skuA));
    check('Laporan stok dapat dibuka', $report['status'] === 200);
    check('Filter laporan menemukan barang uji', contains($report, $skuA));

    $csv = $admin->get('/reports/export?tab=stock&format=csv&q=' . urlencode($skuA));
    check('Export CSV = 200', $csv['status'] === 200);
    check('CSV bertipe text/csv', stripos($csv['headers'], 'Content-Type: text/csv') !== false);
    check('CSV memuat barang uji', contains($csv, $skuA));
    $csvBody = ltrim($csv['body'], "\xEF\xBB\xBF");
    $lines = preg_split('/\r\n|\n/', trim($csvBody));
    check('CSV berisi header + 1 baris data', is_array($lines) && count($lines) === 2, 'baris=' . (is_array($lines) ? count($lines) : 0));

    $createProduct($skuC, '=2+2 QA10 Formula', 0);
    $formulaCsv = $admin->get('/reports/export?tab=stock&format=csv&q=' . urlencode($skuC));
    check('Nama berawalan = tidak dieksekusi (prefix kutip)', contains($formulaCsv, "'=2+2"));

    $trxReport = $admin->get('/reports?tab=transactions&q=' . urlencode((string) $outTrx['trx_number']));
    check('Laporan transaksi dapat dibuka', $trxReport['status'] === 200);
    check('Laporan transaksi memuat dokumen', contains($trxReport, (string) $outTrx['trx_number']));

    $trxCsv = $admin->get('/reports/export?tab=transactions&format=csv&q=' . urlencode((string) $outTrx['trx_number']));
    check('Export CSV transaksi = 200', $trxCsv['status'] === 200);
    check('CSV transaksi memuat dokumen', contains($trxCsv, (string) $outTrx['trx_number']));

    // ----------------------------------------------------- activity log
    section('Activity log');

    $logs = $admin->get('/activity-logs?q=' . urlencode('QA10'));
    check('Log aktivitas dapat dibuka', $logs['status'] === 200);
    check('Log memuat aktivitas uji', contains($logs, 'QA10'));

    $loginLogged = (int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'login' AND user_name = 'Super Admin'");
    check('Login admin tercatat di log', $loginLogged >= 1);

    $productLogged = (int) scalar(
        "SELECT COUNT(*) FROM activity_logs WHERE action = 'product.create' AND entity_id = :id",
        ['id' => (int) $productA['id']]
    );
    check('Pembuatan barang tercatat di log', $productLogged === 1);

    $stockLogged = (int) scalar("SELECT COUNT(*) FROM activity_logs WHERE action = 'stock.out' AND entity_id = :id", ['id' => (int) $outTrx['id']]);
    check('Transaksi keluar tercatat di log', $stockLogged === 1);

    $logId = (int) scalar("SELECT id FROM activity_logs WHERE action = 'stock.out' AND entity_id = :id LIMIT 1", ['id' => (int) $outTrx['id']]);
    $logDetail = $admin->get('/activity-logs/' . $logId);
    check('Detail log dapat dibuka', $logDetail['status'] === 200);
    check('Detail log memuat IP', contains($logDetail, '127.0.0.1'));
    check('Detail log memuat user agent', contains($logDetail, 'User Agent'));

    $logRowsBefore = (int) scalar('SELECT COUNT(*) FROM activity_logs');
    $staffDelete = $staff->post('/activity-logs/' . $logId . '/delete', ['_token' => 'x']);
    check('Staff tidak dapat menghapus log', in_array($staffDelete['status'], [403, 404], true), 'status=' . $staffDelete['status']);
    $adminPostLogs = $admin->post('/activity-logs', ['_token' => $editToken]);
    check('Endpoint ubah log tidak tersedia (405)', $adminPostLogs['status'] === 405);
    check('Jumlah log tidak berubah (append-only)', (int) scalar('SELECT COUNT(*) FROM activity_logs') === $logRowsBefore);

    // --------------------------------------------------------- security
    section('Keamanan dasar');

    $xss = $admin->get('/products?q=' . urlencode('<script>alert(1)</script>'));
    check('Pencarian XSS di-escape', contains($xss, '&lt;script&gt;alert(1)&lt;/script&gt;'));
    check('Tidak ada script mentah', !contains($xss, '<script>alert(1)</script>'));

    $sqli = $admin->get('/products?q=' . urlencode("' OR 1=1 --"));
    check('Percobaan SQLi tidak error (200)', $sqli['status'] === 200);
    check('Tidak ada pesan SQL bocor', !contains($sqli, 'SQLSTATE') && !contains($sqli, 'Fatal error'));

    $productCountBefore = (int) scalar('SELECT COUNT(*) FROM products');
    $noCsrfProduct = $admin->post('/products', ['sku' => $skuA . '-X', 'name' => 'QA10 Tanpa Token']);
    check('POST barang tanpa CSRF = 419', $noCsrfProduct['status'] === 419);
    check('Tidak ada barang dibuat tanpa CSRF', (int) scalar('SELECT COUNT(*) FROM products') === $productCountBefore);

    $home = $admin->get('/');
    check('Header X-Frame-Options terpasang', stripos($home['headers'], 'X-Frame-Options: SAMEORIGIN') !== false);
    check('Header X-Content-Type-Options terpasang', stripos($home['headers'], 'X-Content-Type-Options: nosniff') !== false);

    // ------------------------------------------------- end-to-end reversal
    section('End-to-end: reversal & rekonsiliasi');

    $trxDetail = $admin->get('/transactions/' . (int) $outTrx['id']);
    $reverseToken = $admin->token($trxDetail['body']);
    check('Detail transaksi dapat dibuka', $trxDetail['status'] === 200 && contains($trxDetail, (string) $outTrx['trx_number']));

    $reverse = $admin->post('/transactions/' . (int) $outTrx['id'] . '/reverse', [
        '_token'          => $reverseToken,
        'reversal_reason' => 'Koreksi otomatis QA10 untuk pengujian',
    ]);
    check('Reversal oleh admin = 302', $reverse['status'] === 302);
    check('Stok kembali menjadi 10', (int) scalar('SELECT stock_qty FROM products WHERE id = :id', ['id' => (int) $productA['id']]) === 10);
    check('Transaksi asli berstatus reversed', (string) scalar('SELECT status FROM stock_transactions WHERE id = :id', ['id' => (int) $outTrx['id']]) === 'reversed');
    check('Dokumen reversal dibuat', (int) scalar("SELECT COUNT(*) FROM stock_transactions WHERE type = 'reversal' AND reversal_of_id = :id", ['id' => (int) $outTrx['id']]) === 1);

    $reverseAgain = $admin->post('/transactions/' . (int) $outTrx['id'] . '/reverse', [
        '_token'          => $reverseToken,
        'reversal_reason' => 'Percobaan reversal ganda QA10',
    ]);
    check('Reversal ganda ditolak (302 + pesan)', $reverseAgain['status'] === 302);
    check('Tidak ada reversal kedua', (int) scalar("SELECT COUNT(*) FROM stock_transactions WHERE type = 'reversal' AND reversal_of_id = :id", ['id' => (int) $outTrx['id']]) === 1);

    check('Staff tidak dapat reversal (403)', $staff->post('/transactions/' . (int) $outTrx['id'] . '/reverse', ['_token' => 'x'])['status'] === 403);

    $mismatchAfter = (int) scalar(
        'SELECT COUNT(*) FROM products p
         WHERE p.stock_qty <> (SELECT COALESCE(SUM(i.qty_change), 0) FROM stock_transaction_items i WHERE i.product_id = p.id)'
    );
    check('Rekonsiliasi tetap konsisten setelah alur end-to-end', $mismatchAfter === 0, "selisih={$mismatchAfter}");
} finally {
    cleanupTestData();
}

echo "\n";
echo "TOTAL: {$pass} PASS, {$fail} FAIL\n";

if ($fail > 0) {
    echo "Kegagalan:\n";
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
}

exit($fail === 0 ? 0 : 1);
