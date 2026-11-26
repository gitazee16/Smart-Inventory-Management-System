<?php
/**
 * Riwayat transaksi stok: search, filter jenis/tanggal/pengguna, sorting,
 * dan pagination server-side.
 *
 * @var array{q:string,type:string,date_from:string,date_to:string,user:int,sort:string,dir:string} $filters
 * @var array{total:int,qty:int,in:int,out:int} $summary
 * @var array<int,array<string,mixed>> $users
 * @var array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,path:string,query:array<string,mixed>} $pagination
 */
$isAdmin = is_admin();
$items = $pagination['items'];
$sortValue = $filters['sort'] . ':' . $filters['dir'];
$hasFilter = $filters['q'] !== '' || $filters['type'] !== '' || $filters['date_from'] !== ''
    || $filters['date_to'] !== '' || $filters['user'] > 0;

$actions = '';
if ($isAdmin) {
    $actions = '<a href="' . e(url('/transactions/in/create')) . '" class="btn btn-primary"><i data-lucide="arrow-down-to-line" class="h-4 w-4"></i> Barang Masuk</a>'
        . '<a href="' . e(url('/transactions/out/create')) . '" class="btn btn-secondary"><i data-lucide="arrow-up-from-line" class="h-4 w-4"></i> Barang Keluar</a>';
}
?>

<?= partial('components/page-header', [
    'title'    => 'Riwayat Transaksi',
    'subtitle' => 'Seluruh dokumen barang masuk, barang keluar, dan koreksi stok.',
    'actions'  => $actions,
]) ?>

<div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Transaksi (filter)</p>
        <p class="text-lg font-bold text-slate-900"><?= format_number($summary['total']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Total Unit (filter)</p>
        <p class="text-lg font-bold text-slate-900"><?= format_number($summary['qty']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Masuk Hari Ini</p>
        <p class="text-lg font-bold text-emerald-600"><?= format_number($summary['in']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Keluar Hari Ini</p>
        <p class="text-lg font-bold text-rose-600"><?= format_number($summary['out']) ?></p>
    </div>
</div>

<div class="card mb-4 p-3">
    <form method="get" action="<?= e(url('/transactions')) ?>" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12">
        <div class="relative lg:col-span-3">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
            <input type="search" name="q" value="<?= e($filters['q']) ?>" class="input pl-9"
                   placeholder="Cari nomor dokumen / keterangan" maxlength="100" aria-label="Cari transaksi">
        </div>

        <div class="lg:col-span-2">
            <select name="type" class="input" aria-label="Filter jenis transaksi">
                <option value="">Semua jenis</option>
                <option value="in" <?= $filters['type'] === 'in' ? 'selected' : '' ?>>Barang masuk</option>
                <option value="out" <?= $filters['type'] === 'out' ? 'selected' : '' ?>>Barang keluar</option>
                <option value="reversal" <?= $filters['type'] === 'reversal' ? 'selected' : '' ?>>Koreksi</option>
            </select>
        </div>

        <div class="lg:col-span-2">
            <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" class="input" aria-label="Tanggal mulai">
        </div>

        <div class="lg:col-span-2">
            <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" class="input" aria-label="Tanggal akhir">
        </div>

        <div class="lg:col-span-2">
            <select name="user" class="input" aria-label="Filter pengguna">
                <option value="">Semua pengguna</option>
                <?php foreach ($users as $user): ?>
                    <option value="<?= (int) $user['id'] ?>" <?= $filters['user'] === (int) $user['id'] ? 'selected' : '' ?>>
                        <?= e($user['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="lg:col-span-1">
            <select name="sort" class="input" aria-label="Urutkan">
                <?php
                $sortOptions = [
                    'trx_date:desc'   => 'Terbaru',
                    'trx_date:asc'    => 'Terlama',
                    'total_qty:desc'  => 'Unit terbanyak',
                    'trx_number:asc'  => 'Nomor dokumen',
                ];
                ?>
                <?php foreach ($sortOptions as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $sortValue === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-12">
            <button type="submit" class="btn btn-secondary"><i data-lucide="filter" class="h-4 w-4"></i> Terapkan</button>
            <?php if ($hasFilter || $sortValue !== 'trx_date:desc'): ?>
                <a href="<?= e(url('/transactions')) ?>" class="btn btn-ghost">Reset filter</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ($items === []): ?>
    <div class="card">
        <?= partial('components/empty-state', [
            'title'   => $hasFilter ? 'Transaksi tidak ditemukan' : 'Belum ada transaksi',
            'message' => $hasFilter
                ? 'Tidak ada transaksi yang cocok dengan filter. Ubah kata kunci atau reset filter.'
                : 'Catat barang masuk atau barang keluar pertama untuk mengisi riwayat stok.',
            'icon'    => $hasFilter ? 'search-x' : 'arrow-left-right',
            'action'  => $isAdmin && !$hasFilter
                ? '<a href="' . e(url('/transactions/in/create')) . '" class="btn btn-primary"><i data-lucide="plus" class="h-4 w-4"></i> Barang Masuk</a>'
                : '',
        ]) ?>
    </div>
<?php else: ?>
    <div class="table-shell">
        <table class="data-table max-sm:min-w-[56rem]">
            <thead>
                <tr>
                    <th scope="col">Dokumen</th>
                    <th scope="col" class="whitespace-nowrap">Tanggal</th>
                    <th scope="col" class="whitespace-nowrap">Jenis</th>
                    <th scope="col">Sumber / Tujuan</th>
                    <th scope="col" class="whitespace-nowrap">Penerima</th>
                    <th scope="col" class="whitespace-nowrap text-right">Baris</th>
                    <th scope="col" class="whitespace-nowrap text-right">Total Unit</th>
                    <th scope="col" class="whitespace-nowrap">Status</th>
                    <th scope="col" class="whitespace-nowrap text-right">Aksi</th>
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
                        <td class="whitespace-nowrap text-right text-slate-500"><?= format_number((int) $row['total_lines']) ?></td>
                        <td class="whitespace-nowrap text-right font-semibold text-slate-800"><?= format_number((int) $row['total_qty']) ?></td>
                        <td class="whitespace-nowrap">
                            <?= partial('components/badge', [
                                'label' => $reversed ? 'Dikoreksi' : 'Posted',
                                'tone'  => $reversed ? 'warning' : 'success',
                            ]) ?>
                        </td>
                        <td class="whitespace-nowrap text-right">
                            <a href="<?= e(url('/transactions/' . (int) $row['id'])) ?>" class="btn btn-sm btn-secondary">Detail</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= partial('components/pagination', ['pagination' => $pagination]) ?>
<?php endif; ?>

<p class="mt-4 text-xs text-slate-400">
    Setiap dokumen mengubah stok lewat stock ledger. Transaksi yang salah dikoreksi, bukan dihapus.
</p>
