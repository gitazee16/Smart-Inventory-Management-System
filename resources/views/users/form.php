<?php
/**
 * Form tambah/ubah pengguna.
 * Username tidak dapat diubah setelah dibuat; password hanya diatur saat
 * membuat akun (reset lewat daftar pengguna).
 *
 * @var array<string,mixed>|null $target
 * @var array<string,string> $errors
 * @var array<string,mixed> $input
 * @var string|null $errorMessage
 * @var bool $isSelf
 */
$isEdit = $target !== null;
$action = $isEdit ? url('/users/' . (int) $target['id']) : url('/users');
$field = static fn (string $key): string => (string) ($input[$key] ?? '');
$error = static fn (string $key): string => (string) ($errors[$key] ?? '');
?>

<?= partial('components/page-header', [
    'title'    => $isEdit ? 'Ubah Pengguna' : 'Tambah Pengguna',
    'subtitle' => $isEdit
        ? 'Ubah nama, email, role, dan status akun. Password diubah lewat reset di daftar pengguna.'
        : 'Buat akun baru dengan password awal yang kuat.',
]) ?>

<?php if (!empty($errorMessage)): ?>
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
        <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <span><?= e($errorMessage) ?></span>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="max-w-2xl space-y-4" novalidate>
    <?= csrf_field() ?>

    <div class="card p-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="full_name" class="label">Nama Lengkap <span class="text-rose-500">*</span></label>
                <input id="full_name" name="full_name" type="text" class="input <?= $error('full_name') !== '' ? 'border-rose-400' : '' ?>"
                       value="<?= e($field('full_name')) ?>" maxlength="100" required autocomplete="name">
                <?php if ($error('full_name') !== ''): ?>
                    <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('full_name')) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="username" class="label">Username <span class="text-rose-500">*</span></label>
                <?php if ($isEdit): ?>
                    <input id="username" type="text" class="input bg-slate-100 font-mono" value="<?= e($field('username')) ?>" disabled>
                    <p class="help">Username tidak dapat diubah setelah akun dibuat.</p>
                <?php else: ?>
                    <input id="username" name="username" type="text" class="input font-mono <?= $error('username') !== '' ? 'border-rose-400' : '' ?>"
                           value="<?= e($field('username')) ?>" maxlength="30" required autocomplete="off" pattern="[a-z0-9._-]+">
                    <?php if ($error('username') !== ''): ?>
                        <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('username')) ?></p>
                    <?php else: ?>
                        <p class="help">4–30 karakter: huruf kecil, angka, titik, garis bawah, atau strip.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div>
                <label for="email" class="label">Email <span class="text-rose-500">*</span></label>
                <input id="email" name="email" type="email" class="input <?= $error('email') !== '' ? 'border-rose-400' : '' ?>"
                       value="<?= e($field('email')) ?>" maxlength="150" required autocomplete="email">
                <?php if ($error('email') !== ''): ?>
                    <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('email')) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="role" class="label">Role <span class="text-rose-500">*</span></label>
                <?php if ($isEdit && $isSelf): ?>
                    <input id="role" type="text" class="input bg-slate-100" value="Admin (akun sendiri)" disabled>
                    <input type="hidden" name="role" value="admin">
                    <p class="help">Role akun sendiri tidak dapat diturunkan.</p>
                <?php else: ?>
                    <select id="role" name="role" class="input <?= $error('role') !== '' ? 'border-rose-400' : '' ?>" required>
                        <option value="staff" <?= $field('role') === 'staff' ? 'selected' : '' ?>>Staff</option>
                        <option value="admin" <?= $field('role') === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                    <?php if ($error('role') !== ''): ?>
                        <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('role')) ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div>
                <span class="label">Status Akun</span>
                <?php if ($isEdit && $isSelf): ?>
                    <input type="text" class="input bg-slate-100" value="Aktif (akun sendiri)" disabled>
                    <input type="hidden" name="is_active" value="1">
                <?php else: ?>
                    <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 bg-slate-50/60 p-3">
                        <input type="checkbox" name="is_active" value="1" class="mt-0.5 h-4 w-4 rounded border-slate-300"
                            <?= (int) $field('is_active') === 1 ? 'checked' : '' ?>>
                        <span>
                            <span class="block text-sm font-medium text-slate-800">Akun aktif</span>
                            <span class="block text-xs text-slate-500">Akun nonaktif tidak dapat masuk.</span>
                        </span>
                    </label>
                <?php endif; ?>
            </div>

            <?php if (!$isEdit): ?>
                <div class="sm:col-span-2 border-t border-slate-100 pt-4">
                    <p class="mb-3 text-sm font-semibold text-slate-900">Password Awal</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="password" class="label">Password <span class="text-rose-500">*</span></label>
                            <input id="password" name="password" type="password" class="input <?= $error('password') !== '' ? 'border-rose-400' : '' ?>"
                                   required autocomplete="new-password" minlength="10">
                            <?php if ($error('password') !== ''): ?>
                                <p class="mt-1 text-xs font-medium text-rose-600"><?= e($error('password')) ?></p>
                            <?php else: ?>
                                <p class="help">Minimal 10 karakter, memuat huruf dan angka.</p>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label for="password_confirmation" class="label">Ulangi Password <span class="text-rose-500">*</span></label>
                            <input id="password_confirmation" name="password_confirmation" type="password" class="input"
                                   required autocomplete="new-password" minlength="10">
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" class="btn btn-primary">
            <i data-lucide="save" class="h-4 w-4"></i>
            <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Pengguna' ?>
        </button>
        <a href="<?= e(url('/users')) ?>" class="btn btn-secondary">Batal</a>
    </div>
</form>
