<?php
/**
 * Dashboard: 7 kartu ringkasan, 3 grafik, stok kritis, transaksi terbaru,
 * barang paling sering keluar, dan ringkasan aktivitas.
 *
 * @var array{stats:array<string,int>,low_stock:array<int,array<string,mixed>>,recent:array<int,array<string,mixed>>,top_items:array<int,array<string,mixed>>,activities:array<int,array<string,mixed>>,monthly:array{labels:array<int,string>,in:array<int,int>,out:array<int,int>}} $summary
 * @var array<string,mixed> $user
 */
$stats = $summary['stats'];
$lowStock = $summary['low_stock'];
$recent = $summary['recent'];
$topItems = $summary['top_items'];
$activities = $summary['activities'];
$monthly = $summary['monthly'];
$isAdmin = ($user['role'] ?? '') === 'admin';

$hour = (int) date('G');
$greeting = match (true) {
    $hour < 11 => 'Selamat pagi',
    $hour < 15 => 'Selamat siang',
    $hour < 19 => 'Selamat sore',
    default    => 'Selamat malam',
};

$quickActions = '<a href="' . e(url('/transactions')) . '" class="btn btn-secondary"><i data-lucide="history" class="h-4 w-4"></i> Riwayat Transaksi</a>'
    . '<a href="' . e(url('/products')) . '" class="btn btn-secondary"><i data-lucide="package" class="h-4 w-4"></i> Data Barang</a>';

$headerActions = '';
if ($isAdmin) {
    $headerActions = '<a href="' . e(url('/transactions/in/create')) . '" class="btn btn-primary"><i data-lucide="arrow-down-to-line" class="h-4 w-4"></i> Barang Masuk</a>'
        . '<a href="' . e(url('/transactions/out/create')) . '" class="btn btn-secondary"><i data-lucide="arrow-up-from-line" class="h-4 w-4"></i> Barang Keluar</a>';
}
?>

<?= partial('components/page-header', [
    'title'    => 'Dashboard',
    'subtitle' => 'Ringkasan kondisi stok dan pergerakan inventori. Data per ' . date('d M Y H:i') . '.',
    'actions'  => $headerActions,
]) ?>

<?php if (!empty($user['must_change_password'])): ?>
    <div class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
        <i data-lucide="shield-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <p>
            Password akun Anda masih password sementara dari administrator.
            <a href="<?= e(url('/profile')) ?>" class="font-semibold underline">Ganti password sekarang</a>.
        </p>
    </div>
<?php endif; ?>

<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <p class="text-sm text-slate-500">
        <?= e($greeting) ?>, <span class="font-semibold text-slate-800"><?= e($user['full_name'] ?? '-') ?></span>.
        Anda masuk sebagai <?= e(role_label((string) ($user['role'] ?? 'staff'))) ?>.
    </p>
    <div class="flex flex-wrap items-center gap-2"><?= $quickActions ?></div>
</div>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= partial('components/stat-card', [
        'label' => 'Produk Aktif',
        'value' => format_number($stats['products_active']),
        'hint'  => format_number($stats['categories_active']) . ' kategori aktif'
            . ($stats['products_inactive'] > 0 ? ' · ' . format_number($stats['products_inactive']) . ' produk nonaktif' : ''),
        'icon'  => 'package',
        'tone'  => 'brand',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Total Unit Stok',
        'value' => format_number($stats['stock_units']),
        'hint'  => 'Akumulasi stok seluruh produk aktif',
        'icon'  => 'boxes',
        'tone'  => 'success',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Stok Menipis',
        'value' => format_number($stats['low_count']),
        'hint'  => 'Stok di bawah atau sama dengan minimum',
        'icon'  => 'triangle-alert',
        'tone'  => 'warning',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Stok Habis',
        'value' => format_number($stats['out_count']),
        'hint'  => 'Perlu segera diisi ulang',
        'icon'  => 'package-x',
        'tone'  => 'danger',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Transaksi Bulan Ini',
        'value' => format_number($stats['trx_month']),
        'hint'  => format_number($stats['trx_posted']) . ' dokumen posted total',
        'icon'  => 'arrow-left-right',
        'tone'  => 'info',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Unit Keluar Bulan Ini',
        'value' => format_number($stats['qty_out_month']),
        'hint'  => 'Akumulasi barang keluar bulan berjalan',
        'icon'  => 'arrow-up-from-line',
        'tone'  => 'danger',
    ]) ?>

    <?= partial('components/stat-card', [
        'label' => 'Pengguna Aktif',
        'value' => format_number($stats['users_active']),
        'hint'  => 'Akun yang dapat mengakses sistem',
        'icon'  => 'users',
        'tone'  => 'brand',
    ]) ?>
</div>

<div class="mt-4">
    <div class="mb-2 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-900">Analisis Pergerakan Stok</h2>
            <p class="text-xs text-slate-500">Grafik dihitung langsung dari catatan transaksi.</p>
        </div>
        <div class="flex items-center gap-2">
            <label for="chartPeriod" class="text-xs text-slate-500">Periode tren</label>
            <select id="chartPeriod" class="input w-36" aria-label="Pilih periode grafik tren">
                <option value="30">30 hari</option>
                <option value="90">90 hari</option>
                <option value="365">365 hari</option>
            </select>
        </div>
    </div>

    <div id="chartError" class="mb-2 hidden rounded-lg border border-rose-200 bg-rose-50 p-2.5 text-xs text-rose-700" role="alert">
        Gagal memuat data grafik. Coba pilih periode lagi.
    </div>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="min-w-0 xl:col-span-2">
            <?= partial('components/card', [
                'title'    => 'Pergerakan Stok 12 Bulan Terakhir',
                'subtitle' => 'Total unit barang masuk dan keluar per bulan',
                'content'  => '<div class="relative h-64"><canvas id="stockChart" class="absolute inset-0 h-full w-full" aria-label="Grafik pergerakan stok" role="img"></canvas></div>',
            ]) ?>
        </div>

        <div class="min-w-0">
            <?= partial('components/card', [
                'title'    => 'Distribusi Stok per Kategori',
                'subtitle' => 'Akumulasi unit stok produk aktif',
                'content'  => '<div class="relative h-64"><canvas id="categoryChart" class="absolute inset-0 h-full w-full" aria-label="Grafik distribusi stok per kategori" role="img"></canvas></div>',
            ]) ?>
        </div>
    </div>

    <div class="mt-4">
        <?= partial('components/card', [
            'title'    => 'Tren Transaksi',
            'subtitle' => 'Barang masuk vs barang keluar',
            'actions'  => '<span id="trendLabel" class="text-xs text-slate-500">30 hari terakhir (harian)</span>',
            'content'  => '<div class="relative h-56"><canvas id="trendChart" class="absolute inset-0 h-full w-full" aria-label="Grafik tren transaksi" role="img"></canvas></div>',
        ]) ?>
    </div>
</div>

<div class="mt-4 grid gap-4 xl:grid-cols-3">
    <div class="min-w-0 xl:col-span-2">
        <div class="mb-2 flex items-end justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Stok Perlu Perhatian</h2>
                <p class="text-xs text-slate-500">
                    <?= format_number($stats['low_count'] + $stats['out_count']) ?> produk berstatus menipis atau habis.
                </p>
            </div>
            <span class="hidden shrink-0 text-xs text-slate-400 sm:inline">Maksimal 8 baris</span>
        </div>

        <?php if ($lowStock === []): ?>
            <div class="card">
                <?= partial('components/empty-state', [
                    'title'   => 'Semua stok aman',
                    'message' => 'Tidak ada produk yang berada di bawah batas minimum.',
                    'icon'    => 'shield-check',
                ]) ?>
            </div>
        <?php else: ?>
            <div class="table-shell">
                <table class="data-table max-sm:min-w-[44rem]">
                    <thead>
                        <tr>
                            <th scope="col">Barang</th>
                            <th scope="col" class="whitespace-nowrap">Kategori</th>
                            <th scope="col" class="whitespace-nowrap text-right">Stok</th>
                            <th scope="col" class="whitespace-nowrap text-right">Minimum</th>
                            <th scope="col" class="whitespace-nowrap">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lowStock as $product): ?>
                            <?php $status = stock_status((int) $product['stock_qty'], (int) $product['min_stock']); ?>
                            <tr>
                                <td>
                                    <a href="<?= e(url('/products/' . (int) $product['id'])) ?>" class="font-medium text-slate-900 hover:text-brand-700">
                                        <?= e($product['name']) ?>
                                    </a>
                                    <p class="font-mono text-[11px] text-slate-500"><?= e($product['sku']) ?></p>
                                </td>
                                <td class="whitespace-nowrap text-slate-600"><?= e($product['category_name'] ?? '-') ?></td>
                                <td class="whitespace-nowrap text-right font-semibold <?= $status['key'] === 'out' ? 'text-rose-600' : 'text-amber-600' ?>">
                                    <?= format_number((int) $product['stock_qty']) ?>
                                    <span class="text-[11px] font-normal text-slate-400"><?= e($product['unit']) ?></span>
                                </td>
                                <td class="whitespace-nowrap text-right text-slate-500"><?= format_number((int) $product['min_stock']) ?></td>
                                <td class="whitespace-nowrap"><span class="badge <?= e($status['class']) ?>"><?= e($status['label']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="min-w-0">
        <?php
        $topContent = '';

        if ($topItems === []) {
            $topContent = partial('components/empty-state', [
                'title'   => 'Belum ada pemakaian',
                'message' => 'Belum ada barang keluar dalam 90 hari terakhir.',
                'icon'    => 'trending-up',
            ]);
        } else {
            $topContent .= '<ol class="space-y-2.5">';
            foreach ($topItems as $index => $item) {
                $topContent .= '<li class="flex items-center gap-2.5">'
                    . '<span class="grid h-6 w-6 shrink-0 place-items-center rounded-lg bg-slate-100 text-[11px] font-bold text-slate-600">' . ($index + 1) . '</span>'
                    . '<div class="min-w-0 flex-1">'
                    . '<p class="truncate text-xs font-semibold text-slate-800">' . e($item['name']) . '</p>'
                    . '<p class="text-[11px] text-slate-400">' . e($item['sku']) . ' · ' . format_number((int) $item['trx_count']) . ' dokumen</p>'
                    . '</div>'
                    . '<p class="shrink-0 text-xs font-semibold text-slate-700">' . format_number((int) $item['total_out'])
                    . ' <span class="text-[11px] font-normal text-slate-400">' . e($item['unit']) . '</span></p>'
                    . '</li>';
            }
            $topContent .= '</ol>';
        }
        ?>

        <?= partial('components/card', [
            'title'    => 'Paling Sering Keluar',
            'subtitle' => '90 hari terakhir, dari catatan transaksi',
            'content'  => $topContent,
        ]) ?>
    </div>
</div>

<div class="mt-4 grid gap-4 xl:grid-cols-3">
    <div class="min-w-0 xl:col-span-2">
        <?php
        $recentContent = '';

        if ($recent === []) {
            $recentContent = partial('components/empty-state', [
                'title'   => 'Belum ada transaksi',
                'message' => 'Transaksi barang masuk atau keluar akan tampil di sini.',
                'icon'    => 'history',
            ]);
        } else {
            $recentContent .= '<ul class="divide-y divide-slate-100">';
            foreach ($recent as $trx) {
                $type = transaction_type((string) $trx['type']);
                $recentContent .= '<li class="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0">'
                    . '<div class="min-w-0">'
                    . '<a href="' . e(url('/transactions/' . (int) $trx['id'])) . '" class="truncate font-mono text-xs font-semibold text-slate-800 hover:text-brand-700">' . e($trx['trx_number']) . '</a>'
                    . '<p class="mt-0.5 text-[11px] text-slate-500">' . e(format_datetime($trx['trx_date'])) . '</p>'
                    . '<p class="mt-0.5 truncate text-[11px] text-slate-400">' . e($trx['full_name'] ?? 'Sistem') . '</p>'
                    . '</div>'
                    . '<div class="shrink-0 text-right">'
                    . '<span class="badge ' . e($type['class']) . '">' . e($type['label']) . '</span>'
                    . '<p class="mt-1 text-xs font-semibold text-slate-700">' . format_number((int) $trx['total_qty']) . ' unit</p>'
                    . '<p class="text-[11px] text-slate-400">' . (int) $trx['total_lines'] . ' baris</p>'
                    . '</div>'
                    . '</li>';
            }
            $recentContent .= '</ul>';
        }
        ?>

        <?= partial('components/card', [
            'title'    => 'Transaksi Terbaru',
            'subtitle' => format_number($stats['trx_posted']) . ' dokumen tercatat · ' . format_number($stats['trx_month']) . ' bulan ini',
            'content'  => $recentContent,
        ]) ?>
    </div>

    <div class="min-w-0">
        <?php
        $activityContent = '';

        if ($activities === []) {
            $activityContent = partial('components/empty-state', [
                'title'   => 'Belum ada aktivitas',
                'message' => 'Perubahan data dan transaksi akan tercatat di sini.',
                'icon'    => 'activity',
            ]);
        } else {
            $activityContent .= '<ul class="space-y-2.5">';
            foreach ($activities as $activity) {
                $activityContent .= '<li class="text-xs">'
                    . '<p class="leading-snug text-slate-700">' . e($activity['description']) . '</p>'
                    . '<p class="mt-0.5 text-[11px] text-slate-400">' . e($activity['user_name']) . ' · '
                    . e(format_datetime((string) $activity['created_at'])) . '</p>'
                    . '</li>';
            }
            $activityContent .= '</ul>';
        }
        ?>

        <?= partial('components/card', [
            'title'    => 'Ringkasan Aktivitas',
            'subtitle' => '6 aktivitas terakhir',
            'content'  => $activityContent,
        ]) ?>
    </div>
</div>

<?php ob_start(); ?>
<script src="<?= e(asset('vendor/chart.umd.min.js')) ?>" defer></script>
<script>
    window.addEventListener('DOMContentLoaded', function () {
        var monthly = <?= json_encode($monthly, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var monthlyCanvas = document.getElementById('stockChart');
        var categoryCanvas = document.getElementById('categoryChart');
        var trendCanvas = document.getElementById('trendChart');
        var periodSelect = document.getElementById('chartPeriod');
        var trendLabel = document.getElementById('trendLabel');
        var errorBox = document.getElementById('chartError');

        if (!monthlyCanvas || !categoryCanvas || !trendCanvas || typeof window.Chart === 'undefined') {
            return;
        }

        var numberFormat = new Intl.NumberFormat('id-ID');
        var palette = ['#2563eb', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6', '#06b6d4', '#84cc16', '#64748b'];

        var tooltipUnit = function (context) {
            return context.dataset.label + ': ' + numberFormat.format(context.parsed.y ?? context.parsed) + ' unit';
        };

        var monthlyChart = new window.Chart(monthlyCanvas, {
            type: 'bar',
            data: {
                labels: monthly.labels,
                datasets: [
                    {
                        label: 'Barang Masuk',
                        data: monthly.in,
                        backgroundColor: 'rgba(16, 185, 129, 0.75)',
                        borderRadius: 6,
                        maxBarThickness: 24
                    },
                    {
                        label: 'Barang Keluar',
                        data: monthly.out,
                        backgroundColor: 'rgba(244, 63, 94, 0.75)',
                        borderRadius: 6,
                        maxBarThickness: 24
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, font: { family: 'Inter', size: 11 } } },
                    tooltip: { callbacks: { label: tooltipUnit } }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxRotation: 0, minRotation: 0, autoSkip: true, autoSkipPadding: 8, font: { family: 'Inter', size: 11 }, color: '#64748b' }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(148, 163, 184, 0.2)' },
                        ticks: { precision: 0, font: { family: 'Inter', size: 11 }, color: '#64748b', callback: function (value) { return numberFormat.format(value); } }
                    }
                }
            }
        });

        var categoryChart = new window.Chart(categoryCanvas, {
            type: 'doughnut',
            data: {
                labels: [],
                datasets: [{ data: [], backgroundColor: palette, borderWidth: 0 }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '58%',
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, font: { family: 'Inter', size: 11 } } },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                return context.label + ': ' + numberFormat.format(context.parsed) + ' unit';
                            }
                        }
                    }
                }
            }
        });

        var trendChart = new window.Chart(trendCanvas, {
            type: 'line',
            data: {
                labels: [],
                datasets: [
                    { label: 'Barang Masuk', data: [], borderColor: '#10b981', backgroundColor: 'rgba(16, 185, 129, 0.12)', fill: true, tension: 0.3, pointRadius: 2 },
                    { label: 'Barang Keluar', data: [], borderColor: '#f43f5e', backgroundColor: 'rgba(244, 63, 94, 0.12)', fill: true, tension: 0.3, pointRadius: 2 }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, font: { family: 'Inter', size: 11 } } },
                    tooltip: { callbacks: { label: tooltipUnit } }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxRotation: 0, minRotation: 0, autoSkip: true, autoSkipPadding: 10, font: { family: 'Inter', size: 11 }, color: '#64748b' }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(148, 163, 184, 0.2)' },
                        ticks: { precision: 0, font: { family: 'Inter', size: 11 }, color: '#64748b', callback: function (value) { return numberFormat.format(value); } }
                    }
                }
            }
        });

        var apply = function (data) {
            monthlyChart.data.labels = data.monthly.labels;
            monthlyChart.data.datasets[0].data = data.monthly.in;
            monthlyChart.data.datasets[1].data = data.monthly.out;
            monthlyChart.update();

            categoryChart.data.labels = data.categories.labels;
            categoryChart.data.datasets[0].data = data.categories.values;
            categoryChart.update();

            trendChart.data.labels = data.trend.labels;
            trendChart.data.datasets[0].data = data.trend.in;
            trendChart.data.datasets[1].data = data.trend.out;
            trendChart.update();

            trendLabel.textContent = data.period + ' hari terakhir (' + data.trend.unit + ')';
        };

        var load = function (period) {
            periodSelect.disabled = true;
            errorBox.classList.add('hidden');

            window.fetch('<?= e(url('/api/dashboard/charts')) ?>?period=' + encodeURIComponent(period), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }
                    return response.json();
                })
                .then(apply)
                .catch(function () {
                    errorBox.classList.remove('hidden');
                })
                .then(function () {
                    periodSelect.disabled = false;
                });
        };

        periodSelect.addEventListener('change', function () {
            load(periodSelect.value);
        });

        load('30');
    });
</script>
<?php $scripts = (string) ob_get_clean(); ?>
