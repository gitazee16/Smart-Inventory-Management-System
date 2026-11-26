<?php
/**
 * Detail barang + riwayat pergerakan stok dari ledger.
 *
 * @var array<string,mixed> $product
 * @var array<int,array<string,mixed>> $history
 * @var bool $hasTrx
 */
$isAdmin = is_admin();
$status = stock_status((int) $product['stock_qty'], (int) $product['min_stock']);
$active = (int) $product['is_active'] === 1;

$actions = '<a href="' . e(url('/products')) . '" class="btn btn-secondary"><i data-lucide="arrow-left" class="h-4 w-4"></i> Kembali</a>';
if ($isAdmin) {
    $actions .= '<a href="' . e(url('/products/' . (int) $product['id'] . '/edit')) . '" class="btn btn-primary"><i data-lucide="pencil" class="h-4 w-4"></i> Ubah</a>';
    $actions .= '<form method="post" action="' . e(url('/products/' . (int) $product['id'] . '/toggle')) . '">'
        . csrf_field()
        . '<button type="submit" class="btn btn-secondary">' . ($active ? 'Nonaktifkan' : 'Aktifkan') . '</button></form>';
    if (!$hasTrx) {
        $actions .= '<form method="post" action="' . e(url('/products/' . (int) $product['id'] . '/delete')) . '"'
            . ' data-confirm="Hapus barang &quot;' . e((string) $product['name']) . '&quot;? Barang ini belum punya transaksi, penghapusan permanen.">'
            . csrf_field()
            . '<button type="submit" class="btn btn-danger"><i data-lucide="trash-2" class="h-4 w-4"></i> Hapus</button></form>';
    }
}
?>

<?= partial('components/page-header', [
    'title'    => (string) $product['name'],
    'subtitle' => 'SKU ' . (string) $product['sku'] . ' · ' . (string) $product['category_name'],
    'actions'  => $actions,
]) ?>

<div class="grid gap-4 lg:grid-cols-3">
    <div class="card p-4 lg:col-span-2">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Stok Saat Ini</p>
                <p class="mt-1 text-3xl font-bold text-slate-900">
                    <?= format_number((int) $product['stock_qty']) ?>
                    <span class="text-sm font-medium text-slate-400"><?= e($product['unit']) ?></span>
                </p>
                <p class="mt-1 text-xs text-slate-500">Minimum <?= format_number((int) $product['min_stock']) ?> <?= e($product['unit']) ?></p>
            </div>
            <div class="flex flex-col items-end gap-2">
                <?= partial('components/badge', ['label' => $status['label'], 'tone' => $status['key'] === 'out' ? 'danger' : ($status['key'] === 'low' ? 'warning' : 'success')]) ?>
                <?= partial('components/badge', ['label' => $active ? 'Barang aktif' : 'Barang nonaktif', 'tone' => $active ? 'success' : 'neutral']) ?>
            </div>
        </div>

        <dl class="mt-5 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Kategori</dt>
                <dd class="text-sm text-slate-800"><?= e($product['category_name']) ?></dd>
            </div>
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Lokasi Penyimpanan</dt>
                <dd class="text-sm text-slate-800"><?= e($product['storage_location'] ?? '-') ?></dd>
            </div>
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Harga Beli</dt>
                <dd class="text-sm text-slate-800"><?= $product['purchase_price'] === null ? '-' : format_currency((float) $product['purchase_price']) ?></dd>
            </div>
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Harga Jual</dt>
                <dd class="text-sm text-slate-800"><?= $product['selling_price'] === null ? '-' : format_currency((float) $product['selling_price']) ?></dd>
            </div>
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Dibuat</dt>
                <dd class="text-sm text-slate-800"><?= e(format_datetime((string) $product['created_at'])) ?></dd>
            </div>
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Terakhir Diubah</dt>
                <dd class="text-sm text-slate-800"><?= e(format_datetime((string) $product['updated_at'])) ?></dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Deskripsi</dt>
                <dd class="text-sm text-slate-800"><?= nl2br(e($product['description'] ?? '-')) ?></dd>
            </div>
        </dl>
    </div>

    <div class="card p-4">
        <h2 class="text-sm font-semibold text-slate-900">Ringkasan Ledger</h2>
        <p class="mt-1 text-xs text-slate-500">Saldo stok dihitung dari riwayat pergerakan, bukan input manual.</p>
        <ul class="mt-3 space-y-2 text-sm">
            <li class="flex items-center justify-between gap-3">
                <span class="text-slate-600">Baris pergerakan</span>
                <span class="font-semibold text-slate-900"><?= format_number(count($history)) ?><?= count($history) === 50 ? '+' : '' ?></span>
            </li>
            <li class="flex items-center justify-between gap-3">
                <span class="text-slate-600">Punya transaksi</span>
                <span class="font-semibold text-slate-900"><?= $hasTrx ? 'Ya' : 'Belum' ?></span>
            </li>
            <li class="flex items-center justify-between gap-3">
                <span class="text-slate-600">Boleh dihapus</span>
                <span class="font-semibold <?= $hasTrx ? 'text-rose-600' : 'text-emerald-600' ?>"><?= $hasTrx ? 'Tidak' : 'Ya' ?></span>
            </li>
        </ul>
        <?php if ($hasTrx): ?>
            <p class="mt-3 rounded-lg bg-slate-50 p-2.5 text-[11px] leading-relaxed text-slate-500">
                Barang yang sudah bertransaksi tidak dapat dihapus agar riwayat stok tetap utuh. Gunakan status nonaktif.
            </p>
        <?php endif; ?>
    </div>
</div>

<div class="mt-4">
    <div class="mb-2 flex items-end justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-900">Riwayat Pergerakan Stok</h2>
            <p class="text-xs text-slate-500">Diambil langsung dari stock ledger, terbaru di atas.</p>
        </div>
        <span class="hidden shrink-0 text-xs text-slate-400 sm:inline">Maksimal 50 baris</span>
    </div>

    <?php if ($history === []): ?>
        <div class="card">
            <?= partial('components/empty-state', [
                'title'   => 'Belum ada pergerakan stok',
                'message' => 'Transaksi barang masuk atau keluar untuk barang ini akan muncul di sini.',
                'icon'    => 'history',
            ]) ?>
        </div>
    <?php else: ?>
        <div class="table-shell">
            <table class="data-table max-sm:min-w-[44rem]">
                <thead>
                    <tr>
                        <th scope="col">Dokumen</th>
                        <th scope="col" class="whitespace-nowrap">Tanggal</th>
                        <th scope="col" class="whitespace-nowrap">Jenis</th>
                        <th scope="col" class="whitespace-nowrap text-right">Perubahan</th>
                        <th scope="col" class="whitespace-nowrap text-right">Saldo</th>
                        <th scope="col" class="whitespace-nowrap">Sumber / Tujuan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $row): ?>
                        <?php
                        $type = transaction_type((string) $row['type']);
                        $change = (int) $row['qty_change'];
                        ?>
                        <tr>
                            <td class="whitespace-nowrap font-mono text-xs font-semibold text-slate-800"><?= e($row['trx_number']) ?></td>
                            <td class="whitespace-nowrap text-slate-500"><?= e(format_datetime((string) $row['trx_date'])) ?></td>
                            <td class="whitespace-nowrap">
                                <span class="badge <?= e($type['class']) ?>"><?= e($type['label']) ?></span>
                            </td>
                            <td class="whitespace-nowrap text-right font-semibold <?= $change > 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                                <?= $change > 0 ? '+' : '−' ?><?= format_number(abs($change)) ?>
                            </td>
                            <td class="whitespace-nowrap text-right text-slate-600">
                                <?= format_number((int) $row['stock_before']) ?> → <span class="font-semibold text-slate-900"><?= format_number((int) $row['stock_after']) ?></span>
                            </td>
                            <td class="max-w-[16rem] truncate text-slate-600"><?= e($row['source_or_purpose'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
