<?php
/**
 * Daftar barang: search, filter kategori/status stok/status aktif, sorting,
 * dan pagination server-side.
 *
 * @var array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,path:string,query:array<string,mixed>} $pagination
 * @var array{q:string,category:int,stock:string,active:string,sort:string,dir:string} $filters
 * @var array<int,array<string,mixed>> $categories
 * @var array{total:int,low:int,out:int,inactive:int} $summary
 */
$isAdmin = is_admin();
$items = $pagination['items'];
$sortValue = $filters['sort'] . ':' . $filters['dir'];
$hasFilter = $filters['q'] !== '' || $filters['category'] > 0 || $filters['stock'] !== '' || $filters['active'] !== '';
?>

<?= partial('components/page-header', [
    'title'    => 'Data Barang',
    'subtitle' => 'Master barang beserta stok terkini dari catatan pergerakan stok.',
    'actions'  => $isAdmin
        ? '<a href="' . e(url('/products/create')) . '" class="btn btn-primary"><i data-lucide="plus" class="h-4 w-4"></i> Tambah Barang</a>'
        : '',
]) ?>

<div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Hasil Pencarian</p>
        <p class="text-lg font-bold text-slate-900"><?= format_number($summary['total']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Stok Menipis</p>
        <p class="text-lg font-bold text-amber-600"><?= format_number($summary['low']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Stok Habis</p>
        <p class="text-lg font-bold text-rose-600"><?= format_number($summary['out']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Barang Nonaktif</p>
        <p class="text-lg font-bold text-slate-500"><?= format_number($summary['inactive']) ?></p>
    </div>
</div>

<div class="card mb-4 p-3">
    <form method="get" action="<?= e(url('/products')) ?>" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12">
        <div class="relative lg:col-span-4">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
            <input type="search" name="q" value="<?= e($filters['q']) ?>" class="input pl-9"
                   placeholder="Cari SKU, nama, lokasi, kategori" maxlength="100" aria-label="Cari barang">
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
                <option value="">Semua status</option>
                <option value="1" <?= $filters['active'] === '1' ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= $filters['active'] === '0' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>

        <div class="lg:col-span-2">
            <select name="sort" class="input" aria-label="Urutkan">
                <?php
                $sortOptions = [
                    'name:asc'       => 'Nama (A–Z)',
                    'name:desc'      => 'Nama (Z–A)',
                    'sku:asc'        => 'SKU (A–Z)',
                    'stock:asc'      => 'Stok terendah',
                    'stock:desc'     => 'Stok tertinggi',
                    'category:asc'   => 'Kategori',
                    'created_at:desc' => 'Terbaru',
                ];
                ?>
                <?php foreach ($sortOptions as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $sortValue === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-12">
            <button type="submit" class="btn btn-secondary"><i data-lucide="filter" class="h-4 w-4"></i> Terapkan</button>
            <?php if ($hasFilter || $sortValue !== 'name:asc'): ?>
                <a href="<?= e(url('/products')) ?>" class="btn btn-ghost">Reset filter</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ($items === []): ?>
    <div class="card">
        <?= partial('components/empty-state', [
            'title'   => $hasFilter ? 'Barang tidak ditemukan' : 'Belum ada barang',
            'message' => $hasFilter
                ? 'Tidak ada barang yang cocok dengan filter yang dipilih. Coba ubah kata kunci atau reset filter.'
                : 'Tambahkan barang pertama beserta stok awalnya.',
            'icon'    => $hasFilter ? 'search-x' : 'package',
            'action'  => $isAdmin && !$hasFilter
                ? '<a href="' . e(url('/products/create')) . '" class="btn btn-primary"><i data-lucide="plus" class="h-4 w-4"></i> Tambah Barang</a>'
                : '',
        ]) ?>
    </div>
<?php else: ?>
    <div class="table-shell">
        <table class="data-table max-sm:min-w-[52rem]">
            <thead>
                <tr>
                    <th scope="col">Barang</th>
                    <th scope="col" class="whitespace-nowrap">Kategori</th>
                    <th scope="col" class="whitespace-nowrap text-right">Stok</th>
                    <th scope="col" class="whitespace-nowrap text-right">Minimum</th>
                    <th scope="col" class="whitespace-nowrap">Status</th>
                    <th scope="col" class="whitespace-nowrap">Aktif</th>
                    <th scope="col" class="whitespace-nowrap text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $product): ?>
                    <?php
                    $status = stock_status((int) $product['stock_qty'], (int) $product['min_stock']);
                    $active = (int) $product['is_active'] === 1;
                    ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/products/' . (int) $product['id'])) ?>" class="font-medium text-slate-900 hover:text-brand-700">
                                <?= e($product['name']) ?>
                            </a>
                            <p class="font-mono text-[11px] text-slate-500"><?= e($product['sku']) ?></p>
                        </td>
                        <td class="whitespace-nowrap text-slate-600"><?= e($product['category_name']) ?></td>
                        <td class="whitespace-nowrap text-right font-semibold <?= $status['key'] === 'out' ? 'text-rose-600' : ($status['key'] === 'low' ? 'text-amber-600' : 'text-slate-800') ?>">
                            <?= format_number((int) $product['stock_qty']) ?>
                            <span class="text-[11px] font-normal text-slate-400"><?= e($product['unit']) ?></span>
                        </td>
                        <td class="whitespace-nowrap text-right text-slate-500"><?= format_number((int) $product['min_stock']) ?></td>
                        <td class="whitespace-nowrap">
                            <?= partial('components/badge', ['label' => $status['label'], 'tone' => $status['key'] === 'out' ? 'danger' : ($status['key'] === 'low' ? 'warning' : 'success')]) ?>
                        </td>
                        <td class="whitespace-nowrap">
                            <?= partial('components/badge', ['label' => $active ? 'Aktif' : 'Nonaktif', 'tone' => $active ? 'success' : 'neutral']) ?>
                        </td>
                        <td class="whitespace-nowrap text-right">
                            <div class="flex items-center justify-end gap-1">
                                <a href="<?= e(url('/products/' . (int) $product['id'])) ?>" class="btn btn-sm btn-secondary">Detail</a>
                                <?php if ($isAdmin): ?>
                                    <a href="<?= e(url('/products/' . (int) $product['id'] . '/edit')) ?>" class="btn btn-sm btn-secondary">Ubah</a>
                                    <form method="post" action="<?= e(url('/products/' . (int) $product['id'] . '/toggle')) ?>">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-secondary"><?= $active ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= partial('components/pagination', ['pagination' => $pagination]) ?>
<?php endif; ?>

<p class="mt-4 text-xs text-slate-400">
    Stok hanya berubah melalui transaksi barang masuk/keluar. Form barang tidak mengubah stok.
</p>
