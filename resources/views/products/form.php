<?php
/**
 * Form tambah/ubah barang.
 * Stok TIDAK pernah diedit dari form ini; stok awal hanya saat membuat barang
 * dan dikirim ke StockService sebagai transaksi "Saldo Awal".
 *
 * @var array<string,mixed>|null $product
 * @var array<string,string> $errors
 * @var array<string,mixed> $input
 * @var array<int,array<string,mixed>> $categories
 * @var array<int,string> $units
 * @var string|null $errorMessage
 */
$isEdit = $product !== null;
$action = $isEdit ? url('/products/' . (int) $product['id']) : url('/products');
$field = static fn (string $key): string => (string) ($input[$key] ?? '');
$error = static fn (string $key): string => (string) ($errors[$key] ?? '');
$activeCategories = array_values(array_filter($categories, static fn (array $c): bool => (int) $c['is_active'] === 1));
$currentCategoryActive = $isEdit && (int) $product['category_active'] === 1;
?>

<?= partial('components/page-header', [
    'title'    => $isEdit ? 'Ubah Barang' : 'Tambah Barang',
    'subtitle' => $isEdit
        ? 'Perubahan di sini tidak mengubah jumlah stok.'
        : 'Barang baru dapat langsung diberi stok awal melalui transaksi "Saldo Awal".',
]) ?>

<?php if (!empty($errorMessage)): ?>
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
        <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <div>
            <p class="font-semibold">Periksa kembali isian Anda.</p>
            <p class="mt-0.5 text-xs"><?= e($errorMessage) ?></p>
        </div>
    </div>
<?php endif; ?>

<?php if ($isEdit): ?>
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">
        <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <p>
            Stok saat ini <span class="font-semibold"><?= format_number((int) $product['stock_qty']) ?> <?= e($product['unit']) ?></span>.
            Stok hanya berubah melalui transaksi barang masuk/keluar, bukan dari form ini.
        </p>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="space-y-4" novalidate>
    <?= csrf_field() ?>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <div class="card p-4">
                <h2 class="mb-4 text-sm font-semibold text-slate-900">Identitas Barang</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="sku" class="label">SKU <span class="text-rose-500">*</span></label>
                        <input id="sku" name="sku" type="text" class="input font-mono <?= $error('sku') !== '' ? 'border-rose-400' : '' ?>"
                               value="<?= e($field('sku')) ?>" maxlength="40" required autocomplete="off">
                        <?php if ($error('sku') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('sku')) ?></p>
                        <?php else: ?>
                            <p class="help">Unik, termasuk untuk barang nonaktif.</p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="unit" class="label">Satuan <span class="text-rose-500">*</span></label>
                        <select id="unit" name="unit" class="input <?= $error('unit') !== '' ? 'border-rose-400' : '' ?>" required>
                            <?php foreach ($units as $unit): ?>
                                <option value="<?= e($unit) ?>" <?= $field('unit') === $unit ? 'selected' : '' ?>><?= e($unit) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($error('unit') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('unit')) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="name" class="label">Nama Barang <span class="text-rose-500">*</span></label>
                        <input id="name" name="name" type="text" class="input <?= $error('name') !== '' ? 'border-rose-400' : '' ?>"
                               value="<?= e($field('name')) ?>" maxlength="150" required>
                        <?php if ($error('name') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('name')) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="description" class="label">Deskripsi</label>
                        <textarea id="description" name="description" rows="3" maxlength="2000" class="input"
                                  placeholder="Spesifikasi atau keterangan tambahan (opsional)"><?= e($field('description')) ?></textarea>
                        <?php if ($error('description') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('description')) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="card p-4">
                <h2 class="mb-4 text-sm font-semibold text-slate-900">Kategori &amp; Stok</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="category_id" class="label">Kategori <span class="text-rose-500">*</span></label>
                        <select id="category_id" name="category_id" class="input <?= $error('category_id') !== '' ? 'border-rose-400' : '' ?>" required>
                            <option value="">Pilih kategori</option>
                            <?php foreach ($activeCategories as $category): ?>
                                <option value="<?= (int) $category['id'] ?>" <?= (int) $field('category_id') === (int) $category['id'] ? 'selected' : '' ?>>
                                    <?= e($category['name']) ?>
                                </option>
                            <?php endforeach; ?>
                            <?php if ($isEdit && !$currentCategoryActive): ?>
                                <option value="<?= (int) $product['category_id'] ?>" selected>
                                    <?= e($product['category_name']) ?> (nonaktif)
                                </option>
                            <?php endif; ?>
                        </select>
                        <?php if ($error('category_id') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('category_id')) ?></p>
                        <?php else: ?>
                            <p class="help">Hanya kategori aktif. Kelola di menu Kategori.</p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="storage_location" class="label">Lokasi Penyimpanan</label>
                        <input id="storage_location" name="storage_location" type="text" class="input"
                               value="<?= e($field('storage_location')) ?>" maxlength="100" placeholder="Contoh: Rak A-1">
                        <?php if ($error('storage_location') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('storage_location')) ?></p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="min_stock" class="label">Stok Minimum <span class="text-rose-500">*</span></label>
                        <input id="min_stock" name="min_stock" type="number" min="0" max="1000000" step="1"
                               class="input <?= $error('min_stock') !== '' ? 'border-rose-400' : '' ?>"
                               value="<?= e($field('min_stock')) ?>" required>
                        <?php if ($error('min_stock') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('min_stock')) ?></p>
                        <?php else: ?>
                            <p class="help">Batas peringatan stok menipis.</p>
                        <?php endif; ?>
                    </div>

                    <?php if (!$isEdit): ?>
                        <div>
                            <label for="opening_stock" class="label">Stok Awal</label>
                            <input id="opening_stock" name="opening_stock" type="number" min="0" max="1000000" step="1"
                                   class="input <?= $error('opening_stock') !== '' ? 'border-rose-400' : '' ?>"
                                   value="<?= e($field('opening_stock')) ?>">
                            <?php if ($error('opening_stock') !== ''): ?>
                                <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('opening_stock')) ?></p>
                            <?php else: ?>
                                <p class="help">Bila &gt; 0, dibuat transaksi masuk <span class="font-semibold">Saldo Awal</span>.</p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="sm:col-span-2">
                        <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 bg-slate-50/60 p-3">
                            <input type="checkbox" name="is_active" value="1" class="mt-0.5 h-4 w-4 rounded border-slate-300"
                                <?= (int) $field('is_active') === 1 ? 'checked' : '' ?>>
                            <span>
                                <span class="block text-sm font-medium text-slate-800">Barang aktif</span>
                                <span class="block text-xs text-slate-500">Barang nonaktif tidak dapat dipilih pada transaksi baru.</span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card p-4">
                <h2 class="mb-4 text-sm font-semibold text-slate-900">Harga</h2>
                <div class="space-y-4">
                    <div>
                        <label for="purchase_price" class="label">Harga Beli</label>
                        <input id="purchase_price" name="purchase_price" type="number" min="0" step="0.01" class="input"
                               value="<?= e($field('purchase_price')) ?>" placeholder="0">
                        <?php if ($error('purchase_price') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('purchase_price')) ?></p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="selling_price" class="label">Harga Jual</label>
                        <input id="selling_price" name="selling_price" type="number" min="0" step="0.01" class="input"
                               value="<?= e($field('selling_price')) ?>" placeholder="0">
                        <?php if ($error('selling_price') !== ''): ?>
                            <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('selling_price')) ?></p>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs text-slate-500">Harga opsional. Disimpan sebagai angka desimal.</p>
                </div>
            </div>

            <div class="card p-4">
                <h2 class="mb-2 text-sm font-semibold text-slate-900">Catatan</h2>
                <ul class="space-y-1.5 text-xs text-slate-500">
                    <li>Stok tidak dapat diubah dari halaman ini.</li>
                    <li>SKU harus unik dan tidak boleh dipakai barang lain.</li>
                    <li>Barang yang sudah bertransaksi tidak dapat dihapus.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" class="btn btn-primary">
            <i data-lucide="save" class="h-4 w-4"></i>
            <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Barang' ?>
        </button>
        <a href="<?= e($isEdit ? url('/products/' . (int) $product['id']) : url('/products')) ?>" class="btn btn-secondary">Batal</a>
    </div>
</form>
