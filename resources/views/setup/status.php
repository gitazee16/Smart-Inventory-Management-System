<?php
/**
 * Status sistem (khusus admin): lingkungan, database, migrasi, konsistensi stok.
 *
 * @var string $phpVersion
 * @var string $phpTimezone
 * @var string $env
 * @var bool $debug
 * @var array<string,bool> $extensions
 * @var bool $storageWritable
 * @var bool $envFileExists
 * @var string|null $dbError
 * @var string $dbVersion
 * @var string $dbName
 * @var string $dbTimezone
 * @var array<string,int> $tableCounts
 * @var array<int,array<string,mixed>> $migrations
 * @var int|null $reconcileDiff
 */
$dbOk = $dbError === null;
$extOk = !in_array(false, $extensions, true);
$migrationOk = $dbOk && count($migrations) >= 6;
$reconcileOk = $dbOk && $reconcileDiff === 0;
$badge = static fn (bool $ok, string $yes = 'OK', string $no = 'Cek'): string => partial('components/badge', [
    'label' => $ok ? $yes : $no,
    'tone'  => $ok ? 'success' : 'danger',
]);
?>

<?= partial('components/page-header', [
    'title'    => 'Status Sistem',
    'subtitle' => 'Pemeriksaan langsung terhadap lingkungan PHP, database, migrasi, dan konsistensi stok.',
]) ?>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= partial('components/stat-card', [
        'label' => 'PHP',
        'value' => $phpVersion,
        'hint'  => $phpTimezone . ' · ' . $env . ($debug ? ' (debug aktif)' : ''),
        'icon'  => 'code-2',
        'tone'  => version_compare($phpVersion, '8.1.0', '>=') ? 'brand' : 'warning',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Database',
        'value' => $dbOk ? 'Terhubung' : 'Gagal',
        'hint'  => $dbOk ? 'MySQL ' . $dbVersion . ' · ' . $dbName : 'Periksa .env dan server MySQL',
        'icon'  => 'database',
        'tone'  => $dbOk ? 'success' : 'danger',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Migrasi',
        'value' => count($migrations) . ' diterapkan',
        'hint'  => $migrationOk ? 'Skema lengkap' : 'Skema belum lengkap',
        'icon'  => 'git-branch',
        'tone'  => $migrationOk ? 'info' : 'warning',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Rekonsiliasi Stok',
        'value' => $reconcileOk ? 'Konsisten' : ($reconcileDiff ?? '-') . ' selisih',
        'hint'  => 'Saldo produk vs total stock ledger',
        'icon'  => 'scale',
        'tone'  => $reconcileOk ? 'success' : 'danger',
    ]) ?>
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <?php
    $extRows = '';
    foreach ($extensions as $extension => $loaded) {
        $extRows .= '<li class="flex items-center justify-between gap-3 py-1.5 text-sm">'
            . '<span class="font-mono text-xs text-slate-600">' . e($extension) . '</span>'
            . partial('components/badge', ['label' => $loaded ? 'aktif' : 'tidak ada', 'tone' => $loaded ? 'success' : 'danger'])
            . '</li>';
    }

    $envRows = '<li class="flex items-center justify-between gap-3 py-1.5 text-sm">'
        . '<span class="text-slate-600">File <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">.env</code></span>'
        . partial('components/badge', ['label' => $envFileExists ? 'ada' : 'tidak ada', 'tone' => $envFileExists ? 'success' : 'danger'])
        . '</li>'
        . '<li class="flex items-center justify-between gap-3 py-1.5 text-sm">'
        . '<span class="text-slate-600">Folder <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">storage/logs</code> dapat ditulis</span>'
        . partial('components/badge', ['label' => $storageWritable ? 'ya' : 'tidak', 'tone' => $storageWritable ? 'success' : 'danger'])
        . '</li>'
        . '<li class="flex items-center justify-between gap-3 py-1.5 text-sm">'
        . '<span class="text-slate-600">Timezone MySQL</span>'
        . '<span class="font-mono text-xs text-slate-700">' . e($dbTimezone) . '</span>'
        . '</li>';
    ?>

    <?= partial('components/card', [
        'title'    => 'Lingkungan',
        'subtitle' => 'Ekstensi PHP & berkas konfigurasi',
        'content'  => '<div class="mb-2">' . partial('components/badge', [
            'label' => $extOk ? 'Semua ekstensi tersedia' : 'Ada ekstensi belum aktif',
            'tone'  => $extOk ? 'success' : 'warning',
        ]) . '</div><ul class="divide-y divide-slate-100">' . $envRows . $extRows . '</ul>',
    ]) ?>

    <?php
    $dbContent = '';
    if (!$dbOk) {
        $dbContent = '<div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">'
            . '<p class="font-semibold">Koneksi database gagal.</p>'
            . '<p class="mt-1 text-xs">' . e((string) $dbError) . '</p></div>';
    } else {
        $dbContent = '<ul class="divide-y divide-slate-100">'
            . '<li class="flex items-center justify-between gap-3 py-1.5 text-sm"><span class="text-slate-600">Koneksi</span>' . $badge(true, 'tersambung') . '</li>'
            . '<li class="flex items-center justify-between gap-3 py-1.5 text-sm"><span class="text-slate-600">Server</span><span class="text-xs text-slate-700">MySQL ' . e($dbVersion) . '</span></li>'
            . '<li class="flex items-center justify-between gap-3 py-1.5 text-sm"><span class="text-slate-600">Database</span><code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">' . e($dbName) . '</code></li>'
            . '<li class="flex items-center justify-between gap-3 py-1.5 text-sm"><span class="text-slate-600">Migrasi diterapkan</span>' . $badge($migrationOk, count($migrations) . ' migrasi', count($migrations) . ' migrasi') . '</li>'
            . '<li class="flex items-center justify-between gap-3 py-1.5 text-sm"><span class="text-slate-600">Rekonsiliasi stok</span>' . $badge($reconcileOk, 'konsisten', (string) $reconcileDiff . ' selisih') . '</li>'
            . '</ul>';
    }
    ?>

    <?= partial('components/card', [
        'title'    => 'Database',
        'subtitle' => 'Koneksi, migrasi, dan konsistensi stok',
        'content'  => $dbContent,
    ]) ?>
</div>

<?php if ($dbOk): ?>
    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <?php
        $countCards = '';
        foreach ($tableCounts as $table => $count) {
            $countCards .= '<li class="rounded-lg border border-slate-100 bg-slate-50/60 px-3 py-2">'
                . '<p class="text-[11px] uppercase tracking-wide text-slate-500">' . e($table) . '</p>'
                . '<p class="text-lg font-bold text-slate-900">' . format_number($count) . '</p>'
                . '</li>';
        }
        ?>

        <?= partial('components/card', [
            'title'   => 'Jumlah Data',
            'content' => '<ul class="grid grid-cols-2 gap-2">' . $countCards . '</ul>',
        ]) ?>

        <?php
        $migrationRows = '';
        if ($migrations === []) {
            $migrationRows = '<tr><td colspan="3" class="text-center text-xs text-slate-500">Belum ada migrasi dijalankan.</td></tr>';
        } else {
            foreach ($migrations as $migration) {
                $migrationRows .= '<tr>'
                    . '<td class="font-mono text-[11px]">' . e($migration['migration']) . '</td>'
                    . '<td class="text-slate-500">' . (int) $migration['batch'] . '</td>'
                    . '<td class="text-xs text-slate-500">' . e(format_datetime((string) $migration['executed_at'])) . '</td>'
                    . '</tr>';
            }
        }
        ?>

        <?= partial('components/card', [
            'title'   => 'Riwayat Migrasi',
            'flush'   => true,
            'content' => '<div class="overflow-x-auto"><table class="data-table"><thead><tr><th scope="col">Migrasi</th><th scope="col">Batch</th><th scope="col">Dijalankan</th></tr></thead><tbody>'
                . $migrationRows . '</tbody></table></div>',
        ]) ?>
    </div>
<?php endif; ?>

<p class="mt-4 text-xs text-slate-400">
    Halaman ini hanya untuk administrator. Data ditampilkan apa adanya dari pemeriksaan saat request berjalan.
</p>
