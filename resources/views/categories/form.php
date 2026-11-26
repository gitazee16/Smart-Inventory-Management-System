<?php
/**
 * Form tambah/ubah kategori.
 *
 * @var array<string,mixed>|null $category
 * @var array<string,string> $errors
 * @var array<string,mixed> $input
 * @var string|null $errorMessage
 */
$isEdit = $category !== null;
$action = $isEdit ? url('/categories/' . (int) $category['id']) : url('/categories');
$field = static fn (string $key): string => (string) ($input[$key] ?? '');
$error = static fn (string $key): string => (string) ($errors[$key] ?? '');
?>

<?= partial('components/page-header', [
    'title'    => $isEdit ? 'Ubah Kategori' : 'Tambah Kategori',
    'subtitle' => $isEdit
        ? 'Ubah nama/deskripsi kategori atau aktifkan/nonaktifkan tanpa menghapus data.'
        : 'Kategori baru langsung tersedia di form barang.',
]) ?>

<?php if (!empty($errorMessage) && $errors === []): ?>
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
        <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <span><?= e($errorMessage) ?></span>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="max-w-2xl space-y-4" novalidate>
    <?= csrf_field() ?>

    <div class="card p-4">
        <div class="space-y-4">
            <div>
                <label for="name" class="label">Nama Kategori <span class="text-rose-500">*</span></label>
                <input id="name" name="name" type="text" class="input <?= $error('name') !== '' ? 'border-rose-400' : '' ?>"
                       value="<?= e($field('name')) ?>" maxlength="80" required
                       aria-describedby="name-help" aria-invalid="<?= $error('name') !== '' ? 'true' : 'false' ?>">
                <?php if ($error('name') !== ''): ?>
                    <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('name')) ?></p>
                <?php else: ?>
                    <p id="name-help" class="help">Contoh: ATK, Elektronik, Peralatan Kantor.</p>
                <?php endif; ?>
            </div>

            <div>
                <label for="description" class="label">Deskripsi</label>
                <textarea id="description" name="description" rows="3" maxlength="255"
                          class="input <?= $error('description') !== '' ? 'border-rose-400' : '' ?>"
                          placeholder="Keterangan singkat (opsional)"><?= e($field('description')) ?></textarea>
                <?php if ($error('description') !== ''): ?>
                    <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('description')) ?></p>
                <?php else: ?>
                    <p class="help">Maksimal 255 karakter.</p>
                <?php endif; ?>
            </div>

            <div>
                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 bg-slate-50/60 p-3">
                    <input type="checkbox" name="is_active" value="1" class="mt-0.5 h-4 w-4 rounded border-slate-300"
                        <?= (int) $field('is_active') === 1 ? 'checked' : '' ?>>
                    <span>
                        <span class="block text-sm font-medium text-slate-800">Kategori aktif</span>
                        <span class="block text-xs text-slate-500">Kategori nonaktif tidak muncul di pilihan form barang baru.</span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" class="btn btn-primary">
            <i data-lucide="save" class="h-4 w-4"></i>
            <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Kategori' ?>
        </button>
        <a href="<?= e(url('/categories')) ?>" class="btn btn-secondary">Batal</a>
    </div>
</form>
