<?php

declare(strict_types=1);

/**
 * Membangun paket publikasi SMARTA Inventory dari deploy/manifest.php.
 *
 *   php deploy/build_release.php
 *   php deploy/build_release.php --out=dist/smarta-2026-11-26
 *
 * Hanya berkas pada kategori publish/server dan folder runtime yang disalin.
 * Skrip berhenti dengan exit code 1 bila hasil build memuat berkas terlarang.
 */

$root = str_replace('\\', '/', dirname(__DIR__));
$out  = $root . '/dist/smarta-release';

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Pemakaian: php deploy/build_release.php [--out=dist/<nama>]\n");
        exit(0);
    }

    if (str_starts_with($arg, '--out=')) {
        $candidate = substr($arg, 6);
        $isAbsolute = str_starts_with($candidate, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $candidate) === 1;
        $out = str_replace('\\', '/', $isAbsolute ? $candidate : $root . '/' . $candidate);
        continue;
    }

    fwrite(STDERR, "Argumen tidak dikenal: {$arg}\n");
    exit(2);
}

$out = rtrim($out, '/');
$distPrefix = $root . '/dist/';

if (!str_starts_with($out, $distPrefix) || $out === rtrim($distPrefix, '/')) {
    fwrite(STDERR, "Tujuan harus berada di dalam folder dist/ proyek, mis. --out=dist/smarta-release\n");
    exit(2);
}

$manifest = require __DIR__ . '/manifest.php';
$never    = $manifest['never'] ?? [];
$requiredKeys = ['publish', 'server', 'runtime_dirs', 'never'];

foreach ($requiredKeys as $key) {
    if (!array_key_exists($key, $manifest)) {
        fwrite(STDERR, "Manifest tidak lengkap: bagian '{$key}' tidak ada.\n");
        exit(2);
    }
}

/**
 * Mencocokkan path relatif terhadap daftar pola terlarang.
 * Pola tanpa "*" diperlakukan sebagai awalan folder/berkas.
 */
$matchesNever = static function (string $relative, array $never): ?string {
    $relative = str_replace('\\', '/', $relative);
    $basename = basename($relative);

    foreach ($never as $pattern => $reason) {
        $pattern = (string) $pattern;

        if (str_contains($pattern, '*')) {
            if (fnmatch($pattern, $relative, FNM_PATHNAME) || fnmatch($pattern, $basename, FNM_PATHNAME)) {
                return (string) $reason;
            }
            continue;
        }

        if ($relative === $pattern || str_starts_with($relative, $pattern . '/')) {
            return (string) $reason;
        }
    }

    return null;
};

$removeTree = static function (string $dir) use (&$removeTree): void {
    if (!is_dir($dir)) {
        return;
    }

    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $path = $dir . '/' . $entry;
        if (is_dir($path) && !is_link($path)) {
            $removeTree($path);
        } else {
            @unlink($path);
        }
    }

    @rmdir($dir);
};

$stats = [
    'publish' => ['files' => 0, 'bytes' => 0],
    'server'  => ['files' => 0, 'bytes' => 0],
];
$skipped = [];
$copied  = [];

$copyEntry = static function (string $abs, string $relative, string $category) use (
    $root,
    $out,
    $never,
    $matchesNever,
    &$stats,
    &$skipped,
    &$copied,
    &$copyEntry
): void {
    $reason = $matchesNever($relative, $never);
    if ($reason !== null) {
        $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;
        return;
    }

    if (is_dir($abs)) {
        $target = $out . '/' . $relative;
        if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
            throw new RuntimeException("Gagal membuat folder: {$target}");
        }

        foreach (scandir($abs) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $copyEntry($abs . '/' . $entry, $relative . '/' . $entry, $category);
        }

        return;
    }

    $target = $out . '/' . $relative;
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
        throw new RuntimeException("Gagal membuat folder untuk: {$target}");
    }

    if (!copy($abs, $target)) {
        throw new RuntimeException("Gagal menyalin: {$relative}");
    }

    $stats[$category]['files']++;
    $stats[$category]['bytes'] += (int) filesize($target);
    $copied[$relative] = $category;
};

try {
    $removeTree($out);
    if (!mkdir($out, 0775, true) && !is_dir($out)) {
        throw new RuntimeException("Gagal membuat folder tujuan: {$out}");
    }

    foreach (['publish', 'server'] as $category) {
        foreach ($manifest[$category] as $relative) {
            $relative = trim(str_replace('\\', '/', (string) $relative), '/');
            $abs = $root . '/' . $relative;

            if ($relative === '' || !file_exists($abs)) {
                throw new RuntimeException("Berkas wajib tidak ditemukan: {$relative}");
            }

            $copyEntry($abs, $relative, $category);
        }
    }

    foreach ($manifest['runtime_dirs'] as $relative) {
        $relative = trim(str_replace('\\', '/', (string) $relative), '/');
        $target = $out . '/' . $relative;

        if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
            throw new RuntimeException("Gagal membuat folder runtime: {$relative}");
        }

        file_put_contents($target . '/.gitkeep', '');
    }
} catch (RuntimeException $e) {
    fwrite(STDERR, "GAGAL: {$e->getMessage()}\n");
    exit(1);
}

// --- Pemeriksaan keamanan atas hasil build -------------------------------

$violations = [];
$walk = static function (string $dir, string $prefix) use (&$walk, &$violations, $matchesNever, $never): void {
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $relative = $prefix === '' ? $entry : $prefix . '/' . $entry;
        $reason = $matchesNever($relative, $never);
        if ($reason !== null) {
            $violations[] = "{$relative} — {$reason}";
        }

        if (is_dir($dir . '/' . $entry)) {
            $walk($dir . '/' . $entry, $relative);
        }
    }
};
$walk($out, '');

$requiredFiles = [
    'public/index.php',
    'public/.htaccess',
    'app/bootstrap.php',
    'routes/web.php',
    'resources/views/layouts/app.php',
    'database/migrate.php',
];

foreach ($requiredFiles as $required) {
    if (!is_file($out . '/' . $required)) {
        $violations[] = "{$required} — berkas runtime wajib tidak ada di paket";
    }
}

$emptyStorage = is_dir($out . '/storage/logs') && count(array_diff(scandir($out . '/storage/logs') ?: [], ['.', '..', '.gitkeep'])) === 0;

if (!$emptyStorage) {
    $violations[] = 'storage/logs — harus kosong saat publikasi (log lokal tidak boleh terbawa)';
}

$relativeOut = str_replace($root . '/', '', $out);
$totalFiles = $stats['publish']['files'] + $stats['server']['files'];
$totalBytes = $stats['publish']['bytes'] + $stats['server']['bytes'];

$formatBytes = static function (int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }

    return number_format($bytes / 1024, 1, ',', '.') . ' KB';
};

fwrite(STDOUT, "== SMARTA — paket publikasi ==\n");
fwrite(STDOUT, 'Tujuan       : ' . $relativeOut . "\n");
fwrite(STDOUT, 'Document root: ' . $relativeOut . "/public  (isi folder ini menjadi docroot)\n");
fwrite(STDOUT, 'PUBLIK       : ' . $stats['publish']['files'] . ' berkas (' . $formatBytes($stats['publish']['bytes']) . ")\n");
fwrite(STDOUT, 'SERVER saja  : ' . $stats['server']['files'] . ' berkas (' . $formatBytes($stats['server']['bytes']) . ")\n");
fwrite(STDOUT, 'Folder runtime: ' . count($manifest['runtime_dirs']) . " folder kosong dibuat\n");
fwrite(STDOUT, 'Total        : ' . $totalFiles . ' berkas, ' . $formatBytes($totalBytes) . "\n");

if ($skipped !== []) {
    fwrite(STDOUT, "Dilewati karena alasan keamanan:\n");
    arsort($skipped);
    foreach ($skipped as $reason => $count) {
        fwrite(STDOUT, '  - ' . $count . ' entri: ' . $reason . "\n");
    }
}

if ($violations !== []) {
    fwrite(STDERR, "\nPEMERIKSAAN KEAMANAN GAGAL (" . count($violations) . " temuan):\n");
    foreach ($violations as $violation) {
        fwrite(STDERR, '  - ' . $violation . "\n");
    }
    exit(1);
}

fwrite(STDOUT, "Pemeriksaan keamanan: OK — tidak ada .env, tests/, docs/, *.sql, *.log, node_modules/, atau log lokal.\n");
fwrite(STDOUT, "Langkah berikutnya: unggah isi public/ ke document root dan folder lain ke luar docroot.\n");

exit(0);
