<?php
/**
 * Form transaksi barang masuk / barang keluar (multi-item).
 *
 * @var string $type "in" atau "out"
 * @var array<string,string> $errors
 * @var array<string,mixed> $input
 * @var array<int,array<string,mixed>> $products
 * @var string|null $errorMessage
 */
$isIn = $type === 'in';
$rows = array_values($input['items']);
$field = static fn (string $key): string => (string) ($input[$key] ?? '');
$error = static fn (string $key): string => (string) ($errors[$key] ?? '');
$action = $isIn ? url('/transactions/in') : url('/transactions/out');
?>

<?= partial('components/page-header', [
    'title'    => $isIn ? 'Barang Masuk' : 'Barang Keluar',
    'subtitle' => $isIn
        ? 'Catat penerimaan barang dari pembelian, hibah, atau sumber lain.'
        : 'Catat pengeluaran barang untuk pemakaian, permintaan divisi, atau tujuan lain.',
]) ?>

<?php if (!empty($errorMessage)): ?>
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
        <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <div>
            <p class="font-semibold">Transaksi belum disimpan.</p>
            <p class="mt-0.5 text-xs"><?= e($errorMessage) ?></p>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="space-y-4" data-submit-once data-transaction-form novalidate>
    <?= csrf_field() ?>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card p-4 lg:col-span-2">
            <h2 class="mb-4 text-sm font-semibold text-slate-900">Informasi Dokumen</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="trx_date" class="label">Tanggal <span class="text-rose-500">*</span></label>
                    <input id="trx_date" name="trx_date" type="date" class="input <?= $error('trx_date') !== '' ? 'border-rose-400' : '' ?>"
                           value="<?= e($field('trx_date')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
                    <?php if ($error('trx_date') !== ''): ?>
                        <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('trx_date')) ?></p>
                    <?php else: ?>
                        <p class="help">Tidak boleh melewati tanggal hari ini.</p>
                    <?php endif; ?>
                </div>

                <div>
                    <label for="recipient" class="label"><?= $isIn ? 'Penerima / Pemasok' : 'Penerima' ?></label>
                    <input id="recipient" name="recipient" type="text" class="input" maxlength="100"
                           value="<?= e($field('recipient')) ?>" placeholder="<?= $isIn ? 'Contoh: PT Sumber Makmur' : 'Contoh: Divisi Marketing' ?>">
                    <?php if ($error('recipient') !== ''): ?>
                        <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('recipient')) ?></p>
                    <?php endif; ?>
                </div>

                <div class="sm:col-span-2">
                    <label for="source_or_purpose" class="label">
                        <?= $isIn ? 'Sumber Barang' : 'Tujuan Penggunaan' ?> <span class="text-rose-500">*</span>
                    </label>
                    <input id="source_or_purpose" name="source_or_purpose" type="text" maxlength="150"
                           class="input <?= $error('source_or_purpose') !== '' ? 'border-rose-400' : '' ?>"
                           value="<?= e($field('source_or_purpose')) ?>"
                           placeholder="<?= $isIn ? 'Contoh: Pembelian dari PT Sumber Makmur' : 'Contoh: Pemakaian operasional kantor' ?>" required>
                    <?php if ($error('source_or_purpose') !== ''): ?>
                        <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('source_or_purpose')) ?></p>
                    <?php endif; ?>
                </div>

                <div class="sm:col-span-2">
                    <label for="notes" class="label">Catatan</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="255" class="input"
                              placeholder="Keterangan tambahan (opsional)"><?= e($field('notes')) ?></textarea>
                    <?php if ($error('notes') !== ''): ?>
                        <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('notes')) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card p-4">
            <h2 class="text-sm font-semibold text-slate-900">Ketentuan Stok</h2>
            <ul class="mt-2 space-y-1.5 text-xs text-slate-500">
                <?php if ($isIn): ?>
                    <li>Stok bertambah tepat sebesar jumlah yang dicatat.</li>
                    <li>Harga satuan opsional, dipakai untuk nilai persediaan.</li>
                <?php else: ?>
                    <li>Stok berkurang dan tidak boleh menjadi negatif.</li>
                    <li>Jumlah melebihi stok tersedia akan ditolak seluruh dokumen.</li>
                <?php endif; ?>
                <li>Barang yang sama hanya boleh muncul satu kali per dokumen.</li>
                <li>Maksimal 50 jenis barang per transaksi.</li>
            </ul>
        </div>
    </div>

    <div class="card p-4">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Daftar Barang</h2>
                <p class="text-xs text-slate-500">Pilih barang lalu isi jumlah. Stok terkini ditampilkan otomatis.</p>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" data-item-add>
                <i data-lucide="plus" class="h-4 w-4"></i> Tambah Baris
            </button>
        </div>

        <?php if ($error('items') !== ''): ?>
            <p class="mb-2 text-xs font-medium text-rose-600"><?= e($error('items')) ?></p>
        <?php endif; ?>

        <div class="space-y-2" data-item-list>
            <?php foreach ($rows as $index => $row): ?>
                <?php
                $rowProduct = (string) ($row['product_id'] ?? '');
                $rowQty = (string) ($row['qty'] ?? '');
                $rowCost = (string) ($row['unit_cost'] ?? '');
                ?>
                <div class="grid gap-2 rounded-lg border border-slate-200 bg-slate-50/40 p-3 sm:grid-cols-12" data-item-row>
                    <div class="sm:col-span-<?= $isIn ? '5' : '6' ?>">
                        <label class="label" for="items-<?= $index ?>-product">Barang</label>
                        <select id="items-<?= $index ?>-product" name="items[<?= $index ?>][product_id]" class="input" data-item-product>
                            <option value="">Pilih barang</option>
                            <?php foreach ($products as $product): ?>
                                <option value="<?= (int) $product['id'] ?>"
                                    data-stock="<?= (int) $product['stock_qty'] ?>"
                                    data-unit="<?= e($product['unit']) ?>"
                                    data-cost="<?= $product['purchase_price'] === null ? '' : e((string) $product['purchase_price']) ?>"
                                    <?= $rowProduct === (string) $product['id'] ? 'selected' : '' ?>>
                                    <?= e($product['sku']) ?> — <?= e($product['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="sm:col-span-3">
                        <label class="label" for="items-<?= $index ?>-qty">Jumlah</label>
                        <input id="items-<?= $index ?>-qty" type="number" min="1" max="1000000" step="1"
                               name="items[<?= $index ?>][qty]" value="<?= e($rowQty) ?>" class="input" data-item-qty>
                        <p class="help" data-item-hint></p>
                    </div>

                    <?php if ($isIn): ?>
                        <div class="sm:col-span-3">
                            <label class="label" for="items-<?= $index ?>-cost">Harga Satuan</label>
                            <input id="items-<?= $index ?>-cost" type="number" min="0" step="0.01"
                                   name="items[<?= $index ?>][unit_cost]" value="<?= e($rowCost) ?>" class="input" placeholder="0">
                        </div>
                    <?php endif; ?>

                    <div class="flex items-end sm:col-span-1">
                        <button type="button" class="btn btn-sm btn-secondary w-full" data-item-remove aria-label="Hapus baris">
                            <i data-lucide="trash-2" class="h-4 w-4"></i>
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <template data-item-template>
            <div class="grid gap-2 rounded-lg border border-slate-200 bg-slate-50/40 p-3 sm:grid-cols-12" data-item-row>
                <div class="sm:col-span-<?= $isIn ? '5' : '6' ?>">
                    <label class="label">Barang</label>
                    <select name="items[__INDEX__][product_id]" class="input" data-item-product>
                        <option value="">Pilih barang</option>
                        <?php foreach ($products as $product): ?>
                            <option value="<?= (int) $product['id'] ?>"
                                data-stock="<?= (int) $product['stock_qty'] ?>"
                                data-unit="<?= e($product['unit']) ?>"
                                data-cost="<?= $product['purchase_price'] === null ? '' : e((string) $product['purchase_price']) ?>">
                                <?= e($product['sku']) ?> — <?= e($product['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <label class="label">Jumlah</label>
                    <input type="number" min="1" max="1000000" step="1" name="items[__INDEX__][qty]" class="input" data-item-qty>
                    <p class="help" data-item-hint></p>
                </div>

                <?php if ($isIn): ?>
                    <div class="sm:col-span-3">
                        <label class="label">Harga Satuan</label>
                        <input type="number" min="0" step="0.01" name="items[__INDEX__][unit_cost]" class="input" placeholder="0">
                    </div>
                <?php endif; ?>

                <div class="flex items-end sm:col-span-1">
                    <button type="button" class="btn btn-sm btn-secondary w-full" data-item-remove aria-label="Hapus baris">
                        <i data-lucide="trash-2" class="h-4 w-4"></i>
                    </button>
                </div>
            </div>
        </template>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" class="btn btn-primary">
            <i data-lucide="save" class="h-4 w-4"></i>
            Simpan <?= $isIn ? 'Barang Masuk' : 'Barang Keluar' ?>
        </button>
        <a href="<?= e(url('/transactions')) ?>" class="btn btn-secondary">Batal</a>
    </div>
</form>

<script src="<?= e(asset('js/transactions.js')) ?>" defer></script>
