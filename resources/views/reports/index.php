<?php
/**
 * Laporan stok & transaksi: tab, filter, ringkasan, tabel, dan export.
 *
 * @var string $tab
 * @var array<string,mixed>|null $stock
 * @var array<string,mixed>|null $transactions
 * @var array<string,mixed> $filters
 * @var array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,path:string,query:array<string,mixed>} $pagination
 * @var array<int,array<string,mixed>> $categories
 * @var array<int,array<string,mixed>> $products
 * @var array<int,array<string,mixed>> $users
 */
$isAdmin = is_admin();
$isStock = $tab === 'stock';
$items = $pagination['items'];
$maxExport = \App\Services\ReportService::MAX_EXPORT_ROWS;
$sortValue = $isStock ? $filters['sort'] . ':' . $filters['dir'] : '';

$hasFilter = $isStock
    ? ($filters['q'] !== '' || $filters['category'] > 0 || $filters['stock'] !== ''
        || $filters['active'] !== '' || $sortValue !== 'name:asc')
    : ($filters['q'] !== '' || $filters['type'] !== '' || $filters['date_from'] !== ''
        || $filters['date_to'] !== '' || $filters['user'] > 0
        || $filters['product'] > 0 || $filters['category'] > 0);

$exportUrl = static function (string $format) use ($tab, $filters): string {
    $query = array_filter(
        $filters,
        static fn (mixed $value): bool => $value !== '' && $value !== 0 && $value !== null
    );
    $query = array_merge(['tab' => $tab, 'format' => $format], $query);

    return url('/reports/export') . '?' . http_build_query($query);
};

$actions = '';
if ($isAdmin) {
    $actions = '<a href="' . e($exportUrl('csv')) . '" class="btn btn-secondary"><i data-lucide="download" class="h-4 w-4"></i> Export CSV</a>'
        . '<a href="' . e($exportUrl('xlsx')) . '" class="btn btn-primary"><i data-lucide="file-spreadsheet" class="h-4 w-4"></i> Export XLSX</a>';
}
?>

<?= partial('components/page-header', [
    'title'    => 'Laporan',
    'subtitle' => 'Laporan stok dan transaksi dengan filter, ringkasan, dan export untuk administrator.',
    'actions'  => $actions,
]) ?>

<div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <nav class="inline-flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-white p-1" aria-label="Jenis laporan">
        <a href="<?= e(url('/reports?tab=stock')) ?>"
           class="btn btn-sm <?= $isStock ? 'btn-primary' : 'btn-ghost' ?>"
           <?= $isStock ? 'aria-current="page"' : '' ?>>
            <i data-lucide="package" class="h-4 w-4"></i> Laporan Stok
        </a>
        <a href="<?= e(url('/reports?tab=transactions')) ?>"
           class="btn btn-sm <?= $isStock ? 'btn-ghost' : 'btn-primary' ?>"
           <?= $isStock ? '' : 'aria-current="page"' ?>>
            <i data-lucide="arrow-left-right" class="h-4 w-4"></i> Laporan Transaksi
        </a>
    </nav>

    <p class="text-xs text-slate-500">
        Ringkasan dihitung dari seluruh hasil filter, bukan hanya halaman ini.
    </p>
</div>

<?php if ($isStock): ?>
    <?php $summary = $stock['summary']; ?>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Jumlah Barang</p>
            <p class="text-lg font-bold text-slate-900"><?= format_number($summary['total']) ?></p>
            <p class="text-[11px] text-slate-400"><?= format_number($summary['active']) ?> aktif · <?= format_number($summary['inactive']) ?> nonaktif</p>
        </div>
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Total Unit Stok</p>
            <p class="text-lg font-bold text-slate-900"><?= format_number($summary['units']) ?></p>
            <p class="text-[11px] text-slate-400">Akumulasi seluruh barang pada filter</p>
        </div>
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Stok Menipis</p>
            <p class="text-lg font-bold text-amber-600"><?= format_number($summary['low']) ?></p>
            <p class="text-[11px] text-slate-400">Stok di bawah/sama dengan minimum</p>
        </div>
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Stok Habis</p>
            <p class="text-lg font-bold text-rose-600"><?= format_number($summary['out']) ?></p>
            <p class="text-[11px] text-slate-400">Perlu segera diisi ulang</p>
        </div>
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Nilai Persediaan</p>
            <p class="text-lg font-bold text-slate-900"><?= format_currency($summary['value']) ?></p>
            <p class="text-[11px] text-slate-400">Stok × harga beli</p>
        </div>
    </div>

    <div class="card mb-4 p-3">
        <form method="get" action="<?= e(url('/reports')) ?>" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12">
            <input type="hidden" name="tab" value="stock">

            <div class="relative lg:col-span-3">
                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                <input type="search" name="q" value="<?= e($filters['q']) ?>" class="input pl-9"
                       placeholder="Cari SKU, nama, kategori, lokasi" maxlength="100" aria-label="Cari barang">
            </div>

            <div class="lg:col-span-2">
                <select name="category" class="input" aria-label="Filter kategori">
                    <option value="">Semua kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>" <?= (int) $filters['category'] === (int) $category['id'] ? 'selected' : '' ?>>
                            <?= e($category['name']) ?><?= (int) $category['is_active'] === 1 ? '' : ' (nonaktif)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lg:col-span-2">
                <select name="stock" class="input" aria-label="Filter status stok">
                    <option value="">Semua stok</option>
                    <option value="in" <?= $filters['stock'] === 'in' ? 'selected' : '' ?>>Stok aman</option>
                    <option value="low" <?= $filters['stock'] === 'low' ? 'selected' : '' ?>>Stok menipis</option>
                    <option value="out" <?= $filters['stock'] === 'out' ? 'selected' : '' ?>>Stok habis</option>
                </select>
            </div>

            <div class="lg:col-span-2">
                <select name="active" class="input" aria-label="Filter status barang">
                    <option value="">Semua status barang</option>
                    <option value="1" <?= $filters['active'] === '1' ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $filters['active'] === '0' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>

            <div class="lg:col-span-3">
                <select name="sort" class="input" aria-label="Urutkan laporan stok">
                    <?php
                    $sortOptions = [
                        'name:asc'     => 'Nama (A–Z)',
                        'name:desc'    => 'Nama (Z–A)',
                        'stock:asc'    => 'Stok terendah',
                        'stock:desc'   => 'Stok tertinggi',
                        'value:desc'   => 'Nilai stok tertinggi',
                        'category:asc' => 'Kategori',
                        'sku:asc'      => 'SKU (A–Z)',
                    ];
                    ?>
                    <?php foreach ($sortOptions as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $sortValue === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-12">
                <button type="submit" class="btn btn-secondary"><i data-lucide="filter" class="h-4 w-4"></i> Terapkan</button>
                <?php if ($hasFilter): ?>
                    <a href="<?= e(url('/reports?tab=stock')) ?>" class="btn btn-ghost">Reset filter</a>
                <?php endif; ?>
                <span class="ml-auto text-xs text-slate-400"><?= format_number($summary['total']) ?> barang pada hasil filter</span>
            </div>
        </form>
    </div>
<?php else: ?>
    <?php $summary = $transactions['summary']; ?>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Dokumen</p>
            <p class="text-lg font-bold text-slate-900"><?= format_number($summary['documents']) ?></p>
            <p class="text-[11px] text-slate-400"><?= format_number($summary['lines']) ?> baris barang</p>
        </div>
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Unit Masuk</p>
            <p class="text-lg font-bold text-emerald-600"><?= format_number($summary['qty_in']) ?></p>
            <p class="text-[11px] text-slate-400">Transaksi masuk berstatus posted</p>
        </div>
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Unit Keluar</p>
            <p class="text-lg font-bold text-rose-600"><?= format_number($summary['qty_out']) ?></p>
            <p class="text-[11px] text-slate-400">Transaksi keluar berstatus posted</p>
        </div>
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Selisih Masuk − Keluar</p>
            <p class="text-lg font-bold <?= $summary['net'] < 0 ? 'text-rose-600' : 'text-slate-900' ?>">
                <?= ($summary['net'] > 0 ? '+' : '') . format_number($summary['net']) ?>
            </p>
            <p class="text-[11px] text-slate-400">Dari dokumen posted</p>
        </div>
        <div class="card px-3 py-2">
            <p class="text-[11px] uppercase tracking-wide text-slate-500">Dokumen Koreksi</p>
            <p class="text-lg font-bold text-slate-900"><?= format_number($summary['corrections']) ?></p>
            <p class="text-[11px] text-slate-400">Dokumen REV</p>
        </div>
    </div>

    <div class="card mb-4 p-3">
        <form method="get" action="<?= e(url('/reports')) ?>" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
            <input type="hidden" name="tab" value="transactions">

            <div class="relative lg:col-span-2">
                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                <input type="search" name="q" value="<?= e($filters['q']) ?>" class="input pl-9"
                       placeholder="Cari dokumen / keterangan / pengguna" maxlength="100" aria-label="Cari transaksi">
            </div>

            <div class="lg:col-span-1">
                <select name="type" class="input" aria-label="Filter jenis transaksi">
                    <option value="">Semua jenis</option>
                    <option value="in" <?= $filters['type'] === 'in' ? 'selected' : '' ?>>Barang masuk</option>
                    <option value="out" <?= $filters['type'] === 'out' ? 'selected' : '' ?>>Barang keluar</option>
                    <option value="reversal" <?= $filters['type'] === 'reversal' ? 'selected' : '' ?>>Koreksi</option>
                </select>
            </div>

            <div class="lg:col-span-1">
                <select name="category" class="input" aria-label="Filter kategori barang">
                    <option value="">Semua kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>" <?= (int) $filters['category'] === (int) $category['id'] ? 'selected' : '' ?>>
                            <?= e($category['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lg:col-span-1">
                <select name="product" class="input" aria-label="Filter barang">
                    <option value="">Semua barang</option>
                    <?php foreach ($products as $product): ?>
                        <option value="<?= (int) $product['id'] ?>" <?= (int) $filters['product'] === (int) $product['id'] ? 'selected' : '' ?>>
                            <?= e($product['name']) ?><?= (int) $product['is_active'] === 1 ? '' : ' (nonaktif)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lg:col-span-1">
                <select name="user" class="input" aria-label="Filter pengguna">
                    <option value="">Semua pengguna</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int) $user['id'] ?>" <?= (int) $filters['user'] === (int) $user['id'] ? 'selected' : '' ?>>
                            <?= e($user['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lg:col-span-1">
                <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" class="input" aria-label="Tanggal mulai">
            </div>

            <div class="lg:col-span-1">
                <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" class="input" aria-label="Tanggal akhir">
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-4">
                <button type="submit" class="btn btn-secondary"><i data-lucide="filter" class="h-4 w-4"></i> Terapkan</button>
                <?php if ($hasFilter): ?>
                    <a href="<?= e(url('/reports?tab=transactions')) ?>" class="btn btn-ghost">Reset filter</a>
                <?php endif; ?>
                <span class="ml-auto text-xs text-slate-400"><?= format_number($summary['documents']) ?> dokumen pada hasil filter</span>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php if ($items === []): ?>
    <div class="card">
        <?= partial('components/empty-state', [
            'title'   => $hasFilter ? 'Tidak ada data pada filter ini' : 'Belum ada data laporan',
            'message' => $hasFilter
                ? 'Ubah atau reset filter untuk melihat data lainnya.'
                : ($isStock
                    ? 'Tambahkan barang terlebih dahulu agar laporan stok terisi.'
                    : 'Catat transaksi barang masuk atau keluar agar laporan transaksi terisi.'),
            'icon'    => $hasFilter ? 'search-x' : 'file-text',
        ]) ?>
    </div>
<?php elseif ($isStock): ?>
    <div class="table-shell">
        <table class="data-table max-sm:min-w-[64rem]">
            <thead>
                <tr>
                    <th scope="col">Barang</th>
                    <th scope="col" class="whitespace-nowrap">Kategori</th>
                    <th scope="col" class="whitespace-nowrap text-right">Stok</th>
                    <th scope="col" class="whitespace-nowrap text-right">Minimum</th>
                    <th scope="col" class="whitespace-nowrap">Status Stok</th>
                    <th scope="col" class="whitespace-nowrap text-right">Harga Beli</th>
                    <th scope="col" class="whitespace-nowrap text-right">Nilai Stok</th>
                    <th scope="col" class="whitespace-nowrap">Lokasi</th>
                    <th scope="col" class="whitespace-nowrap">Status Barang</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <?php $status = stock_status((int) $row['stock_qty'], (int) $row['min_stock']); ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/products/' . (int) $row['id'])) ?>" class="font-medium text-slate-900 hover:text-brand-700">
                                <?= e($row['name']) ?>
                            </a>
                            <p class="font-mono text-[11px] text-slate-500"><?= e($row['sku']) ?></p>
                        </td>
                        <td class="whitespace-nowrap text-slate-600"><?= e($row['category_name']) ?></td>
                        <td class="whitespace-nowrap text-right font-semibold text-slate-800">
                            <?= format_number((int) $row['stock_qty']) ?>
                            <span class="text-[11px] font-normal text-slate-400"><?= e($row['unit']) ?></span>
                        </td>
                        <td class="whitespace-nowrap text-right text-slate-500"><?= format_number((int) $row['min_stock']) ?></td>
                        <td class="whitespace-nowrap"><span class="badge <?= e($status['class']) ?>"><?= e($status['label']) ?></span></td>
                        <td class="whitespace-nowrap text-right text-slate-600">
                            <?= $row['purchase_price'] === null ? '-' : format_currency((float) $row['purchase_price']) ?>
                        </td>
                        <td class="whitespace-nowrap text-right font-semibold text-slate-800"><?= format_currency((float) $row['stock_value']) ?></td>
                        <td class="whitespace-nowrap text-slate-600"><?= e($row['storage_location'] ?? '-') ?></td>
                        <td class="whitespace-nowrap">
                            <?= partial('components/badge', [
                                'label' => (int) $row['is_active'] === 1 ? 'Aktif' : 'Nonaktif',
                                'tone'  => (int) $row['is_active'] === 1 ? 'success' : 'neutral',
                            ]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= partial('components/pagination', ['pagination' => $pagination]) ?>
<?php else: ?>
    <div class="table-shell">
        <table class="data-table max-sm:min-w-[60rem]">
            <thead>
                <tr>
                    <th scope="col">Dokumen</th>
                    <th scope="col" class="whitespace-nowrap">Tanggal</th>
                    <th scope="col" class="whitespace-nowrap">Jenis</th>
                    <th scope="col">Sumber / Tujuan</th>
                    <th scope="col" class="whitespace-nowrap">Penerima</th>
                    <th scope="col" class="whitespace-nowrap">Dibuat Oleh</th>
                    <th scope="col" class="whitespace-nowrap text-right">Baris</th>
                    <th scope="col" class="whitespace-nowrap text-right">Unit</th>
                    <th scope="col" class="whitespace-nowrap">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <?php
                    $type = transaction_type((string) $row['type']);
                    $reversed = (string) $row['status'] === 'reversed';
                    ?>
                    <tr>
                        <td class="whitespace-nowrap">
                            <a href="<?= e(url('/transactions/' . (int) $row['id'])) ?>" class="font-mono text-xs font-semibold text-slate-800 hover:text-brand-700">
                                <?= e($row['trx_number']) ?>
                            </a>
                        </td>
                        <td class="whitespace-nowrap text-slate-500"><?= e(format_datetime((string) $row['trx_date'])) ?></td>
                        <td class="whitespace-nowrap"><span class="badge <?= e($type['class']) ?>"><?= e($type['label']) ?></span></td>
                        <td class="max-w-[18rem] truncate text-slate-600"><?= e($row['source_or_purpose'] ?? '-') ?></td>
                        <td class="whitespace-nowrap text-slate-600"><?= e($row['recipient'] ?? '-') ?></td>
                        <td class="whitespace-nowrap text-slate-600"><?= e($row['user_name'] ?? '-') ?></td>
                        <td class="whitespace-nowrap text-right text-slate-500"><?= format_number((int) $row['total_lines']) ?></td>
                        <td class="whitespace-nowrap text-right font-semibold text-slate-800"><?= format_number((int) $row['total_qty']) ?></td>
                        <td class="whitespace-nowrap">
                            <?= partial('components/badge', [
                                'label' => $reversed ? 'Dikoreksi' : 'Posted',
                                'tone'  => $reversed ? 'warning' : 'success',
                            ]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= partial('components/pagination', ['pagination' => $pagination]) ?>
<?php endif; ?>

<p class="mt-4 text-xs text-slate-400">
    Data dihitung langsung dari tabel produk dan transaksi stok.
    <?php if ($isAdmin): ?>
        Export maksimal <?= format_number($maxExport) ?> baris; persempit filter bila hasil lebih besar.
    <?php else: ?>
        Export CSV/XLSX hanya tersedia untuk administrator.
    <?php endif; ?>
</p>
