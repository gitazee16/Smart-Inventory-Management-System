<?php
/**
 * Daftar kategori + pencarian & pagination server-side.
 *
 * @var array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,path:string,query:array<string,mixed>} $pagination
 * @var string $search
 * @var bool $isAdmin
 */
$isAdmin = is_admin();
$items = $pagination['items'];
?>

<?= partial('components/page-header', [
    'title'    => 'Kategori Barang',
    'subtitle' => 'Kelompokkan barang agar laporan dan pencarian lebih rapi.',
    'actions'  => $isAdmin
        ? '<a href="' . e(url('/categories/create')) . '" class="btn btn-primary"><i data-lucide="plus" class="h-4 w-4"></i> Tambah Kategori</a>'
        : '',
]) ?>

<div class="card mb-4 p-3">
    <form method="get" action="<?= e(url('/categories')) ?>" class="flex flex-col gap-2 sm:flex-row sm:items-center">
        <div class="relative flex-1">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
            <input type="search" name="q" value="<?= e($search) ?>" class="input pl-9"
                   placeholder="Cari nama atau deskripsi kategori" maxlength="80" aria-label="Cari kategori">
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="btn btn-secondary"><i data-lucide="filter" class="h-4 w-4"></i> Cari</button>
            <?php if ($search !== ''): ?>
                <a href="<?= e(url('/categories')) ?>" class="btn btn-ghost">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ($items === []): ?>
    <div class="card">
        <?= partial('components/empty-state', [
            'title'   => $search !== '' ? 'Kategori tidak ditemukan' : 'Belum ada kategori',
            'message' => $search !== ''
                ? 'Tidak ada kategori yang cocok dengan pencarian "' . $search . '".'
                : 'Tambahkan kategori pertama agar barang bisa dikelompokkan.',
            'icon'    => $search !== '' ? 'search-x' : 'tags',
            'action'  => $isAdmin && $search === ''
                ? '<a href="' . e(url('/categories/create')) . '" class="btn btn-primary"><i data-lucide="plus" class="h-4 w-4"></i> Tambah Kategori</a>'
                : '',
        ]) ?>
    </div>
<?php else: ?>
    <div class="table-shell">
        <table class="data-table max-sm:min-w-[42rem]">
            <thead>
                <tr>
                    <th scope="col">Nama</th>
                    <th scope="col" class="whitespace-nowrap text-right">Barang</th>
                    <th scope="col" class="whitespace-nowrap">Status</th>
                    <?php if ($isAdmin): ?>
                        <th scope="col" class="whitespace-nowrap text-right">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $category): ?>
                    <?php $active = (int) $category['is_active'] === 1; ?>
                    <tr>
                        <td>
                            <p class="font-medium text-slate-900"><?= e($category['name']) ?></p>
                            <?php if (!empty($category['description'])): ?>
                                <p class="mt-0.5 line-clamp-1 text-xs text-slate-500"><?= e($category['description']) ?></p>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap text-right text-slate-600"><?= format_number((int) $category['product_count']) ?></td>
                        <td class="whitespace-nowrap">
                            <?= partial('components/badge', [
                                'label' => $active ? 'Aktif' : 'Nonaktif',
                                'tone'  => $active ? 'success' : 'neutral',
                            ]) ?>
                        </td>
                        <?php if ($isAdmin): ?>
                            <td class="whitespace-nowrap text-right">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="<?= e(url('/categories/' . (int) $category['id'] . '/edit')) ?>"
                                       class="btn btn-sm btn-secondary">Ubah</a>

                                    <form method="post" action="<?= e(url('/categories/' . (int) $category['id'] . '/toggle')) ?>">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-secondary">
                                            <?= $active ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>

                                    <form method="post" action="<?= e(url('/categories/' . (int) $category['id'] . '/delete')) ?>"
                                          data-confirm="Hapus kategori &quot;<?= e($category['name']) ?>&quot;? Tindakan ini tidak dapat dibatalkan.">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= partial('components/pagination', ['pagination' => $pagination]) ?>
<?php endif; ?>

<p class="mt-4 text-xs text-slate-400">
    Kategori yang masih dipakai barang tidak dapat dihapus — pindahkan barangnya atau nonaktifkan kategorinya.
</p>
