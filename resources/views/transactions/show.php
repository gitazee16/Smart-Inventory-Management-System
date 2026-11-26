<?php
/**
 * Detail transaksi + baris barang + koreksi (reversal).
 *
 * @var array<string,mixed> $transaction
 * @var bool $canReverse
 */
$type = transaction_type((string) $transaction['type']);
$reversed = (string) $transaction['status'] === 'reversed';
$items = $transaction['items'];

$actions = '<a href="' . e(url('/transactions')) . '" class="btn btn-secondary"><i data-lucide="arrow-left" class="h-4 w-4"></i> Kembali</a>';

if (!empty($transaction['correction_id'])) {
    $actions .= '<a href="' . e(url('/transactions/' . (int) $transaction['correction_id'])) . '" class="btn btn-primary">'
        . 'Lihat Koreksi</a>';
} elseif (!empty($transaction['reversal_of_id'])) {
    $actions .= '<a href="' . e(url('/transactions/' . (int) $transaction['reversal_of_id'])) . '" class="btn btn-primary">'
        . 'Transaksi Asli</a>';
}
?>

<?= partial('components/page-header', [
    'title'    => (string) $transaction['trx_number'],
    'subtitle' => $type['label'] . ' · ' . format_datetime((string) $transaction['trx_date']),
    'actions'  => $actions,
]) ?>

<div class="grid gap-4 lg:grid-cols-3">
    <div class="card p-4 lg:col-span-2">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total Unit</p>
                <p class="mt-1 text-3xl font-bold text-slate-900"><?= format_number((int) $transaction['total_qty']) ?></p>
                <p class="mt-1 text-xs text-slate-500"><?= format_number((int) $transaction['total_lines']) ?> jenis barang</p>
            </div>
            <div class="flex flex-col items-end gap-2">
                <span class="badge <?= e($type['class']) ?>"><?= e($type['label']) ?></span>
                <?= partial('components/badge', [
                    'label' => $reversed ? 'Dikoreksi' : 'Posted',
                    'tone'  => $reversed ? 'warning' : 'success',
                ]) ?>
            </div>
        </div>

        <dl class="mt-5 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500"><?= $transaction['type'] === 'out' ? 'Tujuan Penggunaan' : 'Sumber / Tujuan' ?></dt>
                <dd class="text-sm text-slate-800"><?= e($transaction['source_or_purpose'] ?? '-') ?></dd>
            </div>
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Penerima</dt>
                <dd class="text-sm text-slate-800"><?= e($transaction['recipient'] ?? '-') ?></dd>
            </div>
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Dicatat Oleh</dt>
                <dd class="text-sm text-slate-800"><?= e($transaction['user_name'] ?? 'Sistem') ?></dd>
            </div>
            <div>
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Waktu Pencatatan</dt>
                <dd class="text-sm text-slate-800"><?= e(format_datetime((string) $transaction['created_at'])) ?></dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-[11px] uppercase tracking-wide text-slate-500">Catatan</dt>
                <dd class="text-sm text-slate-800"><?= nl2br(e($transaction['notes'] ?? '-')) ?></dd>
            </div>
            <?php if (!empty($transaction['reversal_of_number'])): ?>
                <div class="sm:col-span-2">
                    <dt class="text-[11px] uppercase tracking-wide text-slate-500">Koreksi Untuk</dt>
                    <dd class="text-sm text-slate-800">
                        <a href="<?= e(url('/transactions/' . (int) $transaction['reversal_of_id'])) ?>" class="font-mono font-semibold text-brand-700 hover:underline">
                            <?= e($transaction['reversal_of_number']) ?>
                        </a>
                    </dd>
                </div>
            <?php endif; ?>
        </dl>
    </div>

    <div class="space-y-4">
        <div class="card p-4">
            <h2 class="text-sm font-semibold text-slate-900">Nilai Persediaan</h2>
            <p class="mt-1 text-2xl font-bold text-slate-900">
                <?= $transaction['total_value'] > 0 ? format_currency((float) $transaction['total_value']) : '-' ?>
            </p>
            <p class="mt-1 text-xs text-slate-500">Dihitung dari harga satuan pada baris dokumen.</p>
        </div>

        <?php if ($reversed): ?>
            <div class="card border-amber-200 p-4">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-amber-800">
                    <i data-lucide="rotate-ccw" class="h-4 w-4"></i> Transaksi sudah dikoreksi
                </h2>
                <p class="mt-2 text-xs leading-relaxed text-slate-600">
                    Dikoreksi oleh <span class="font-semibold"><?= e($transaction['reversed_by_name'] ?? 'Sistem') ?></span>
                    pada <?= e(format_datetime($transaction['reversed_at'] ?? null)) ?>.
                </p>
                <p class="mt-2 rounded-lg bg-amber-50 p-2.5 text-xs text-amber-900">
                    <?= e($transaction['reversal_reason'] ?? '-') ?>
                </p>
                <?php if (!empty($transaction['correction_number'])): ?>
                    <a href="<?= e(url('/transactions/' . (int) $transaction['correction_id'])) ?>" class="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold text-brand-700 hover:underline">
                        <i data-lucide="file-minus" class="h-3.5 w-3.5"></i>
                        <?= e($transaction['correction_number']) ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php elseif ($canReverse): ?>
            <div class="card border-rose-200 p-4">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-rose-800">
                    <i data-lucide="rotate-ccw" class="h-4 w-4"></i> Koreksi Transaksi
                </h2>
                <p class="mt-1 text-xs leading-relaxed text-slate-600">
                    Koreksi membuat dokumen pembalik dan membekukan transaksi ini. Stok berkurang/bertambah
                    sesuai jenis dokumen dan tidak boleh menjadi negatif.
                </p>
                <form method="post" action="<?= e(url('/transactions/' . (int) $transaction['id'] . '/reverse')) ?>"
                      class="mt-3 space-y-2" data-confirm="Koreksi transaksi <?= e((string) $transaction['trx_number']) ?>? Stok akan disesuaikan dan transaksi ini tidak dapat diubah lagi.">
                    <?= csrf_field() ?>
                    <label for="reversal_reason" class="label">Alasan koreksi <span class="text-rose-500">*</span></label>
                    <textarea id="reversal_reason" name="reversal_reason" rows="2" minlength="10" maxlength="200" required
                              class="input" placeholder="Contoh: Salah input jumlah barang"
                              aria-describedby="reversal_reason_hint"></textarea>
                    <p id="reversal_reason_hint" class="text-[11px] text-slate-500">Minimal 10 karakter.</p>
                    <button type="submit" class="btn btn-danger w-full">
                        <i data-lucide="rotate-ccw" class="h-4 w-4"></i> Koreksi Sekarang
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="mt-4">
    <h2 class="mb-2 text-sm font-semibold text-slate-900">Baris Barang</h2>

    <div class="table-shell">
        <table class="data-table max-sm:min-w-[48rem]">
            <thead>
                <tr>
                    <th scope="col">Barang</th>
                    <th scope="col" class="whitespace-nowrap">Lokasi</th>
                    <th scope="col" class="whitespace-nowrap text-right">Jumlah</th>
                    <th scope="col" class="whitespace-nowrap text-right">Perubahan</th>
                    <th scope="col" class="whitespace-nowrap text-right">Saldo</th>
                    <th scope="col" class="whitespace-nowrap text-right">Harga Satuan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $change = (int) $item['qty_change']; ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/products/' . (int) $item['product_id'])) ?>" class="font-medium text-slate-900 hover:text-brand-700">
                                <?= e($item['name']) ?>
                            </a>
                            <p class="font-mono text-[11px] text-slate-500"><?= e($item['sku']) ?></p>
                        </td>
                        <td class="whitespace-nowrap text-slate-600"><?= e($item['storage_location'] ?? '-') ?></td>
                        <td class="whitespace-nowrap text-right text-slate-700">
                            <?= format_number((int) $item['qty']) ?>
                            <span class="text-[11px] text-slate-400"><?= e($item['unit']) ?></span>
                        </td>
                        <td class="whitespace-nowrap text-right font-semibold <?= $change > 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                            <?= $change > 0 ? '+' : '−' ?><?= format_number(abs($change)) ?>
                        </td>
                        <td class="whitespace-nowrap text-right text-slate-600">
                            <?= format_number((int) $item['stock_before']) ?> → <span class="font-semibold text-slate-900"><?= format_number((int) $item['stock_after']) ?></span>
                        </td>
                        <td class="whitespace-nowrap text-right text-slate-600">
                            <?= $item['unit_cost'] === null ? '-' : format_currency((float) $item['unit_cost']) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
