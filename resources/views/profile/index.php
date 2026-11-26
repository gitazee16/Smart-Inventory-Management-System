<?php
/**
 * Profil sendiri: data diri + ganti password.
 *
 * @var array<string,mixed> $profile
 * @var array<string,string> $errors
 * @var string $activeForm profile|password
 * @var string|null $errorMessage
 */
$fieldError = static fn (string $key): string => (string) ($errors[$key] ?? '');
$mustChange = (int) ($profile['must_change_password'] ?? 0) === 1;
?>

<?= partial('components/page-header', [
    'title'    => 'Profil Saya',
    'subtitle' => 'Perbarui data diri dan kelola password akun Anda.',
]) ?>

<?php if ($mustChange): ?>
    <div class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800" role="alert">
        <i data-lucide="shield-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <p>
            Password Anda masih password sementara dari administrator.
            Ganti password melalui formulir di bawah sebelum memakai halaman lain.
        </p>
    </div>
<?php endif; ?>

<?php if (!empty($errorMessage) && $errors === []): ?>
    <div class="mb-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
        <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <span><?= e($errorMessage) ?></span>
    </div>
<?php endif; ?>

<div class="grid gap-4 lg:grid-cols-2">
    <form method="post" action="<?= e(url('/profile')) ?>" class="card p-4" novalidate>
        <?= csrf_field() ?>
        <h2 class="mb-1 text-sm font-semibold text-slate-900">Data Diri</h2>
        <p class="mb-4 text-xs text-slate-500">Username dan role hanya dapat diubah administrator.</p>

        <div class="space-y-4">
            <div>
                <label for="full_name" class="label">Nama Lengkap <span class="text-rose-500">*</span></label>
                <input id="full_name" name="full_name" type="text"
                       class="input <?= $fieldError('full_name') !== '' ? 'border-rose-400' : '' ?>"
                       value="<?= e($profile['full_name'] ?? '') ?>" maxlength="100" required autocomplete="name">
                <?php if ($fieldError('full_name') !== ''): ?>
                    <p class="mt-1 text-xs font-medium text-rose-600"><?= e($fieldError('full_name')) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="email" class="label">Email <span class="text-rose-500">*</span></label>
                <input id="email" name="email" type="email"
                       class="input <?= $fieldError('email') !== '' ? 'border-rose-400' : '' ?>"
                       value="<?= e($profile['email'] ?? '') ?>" maxlength="150" required autocomplete="email">
                <?php if ($fieldError('email') !== ''): ?>
                    <p class="mt-1 text-xs font-medium text-rose-600"><?= e($fieldError('email')) ?></p>
                <?php endif; ?>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <span class="label">Username</span>
                    <input type="text" class="input bg-slate-100 font-mono" value="<?= e($profile['username'] ?? '') ?>" disabled>
                </div>
                <div>
                    <span class="label">Role</span>
                    <input type="text" class="input bg-slate-100" value="<?= e(role_label((string) ($profile['role'] ?? 'staff'))) ?>" disabled>
                </div>
            </div>

            <dl class="grid gap-2 rounded-lg bg-slate-50 px-3 py-2.5 text-xs text-slate-500 sm:grid-cols-2">
                <div>
                    <dt class="uppercase tracking-wide">Login terakhir</dt>
                    <dd class="font-medium text-slate-700"><?= e(format_datetime($profile['last_login_at'] ?? null, 'Belum pernah')) ?></dd>
                </div>
                <div>
                    <dt class="uppercase tracking-wide">Password diubah</dt>
                    <dd class="font-medium text-slate-700"><?= e(format_datetime($profile['password_changed_at'] ?? null, '-')) ?></dd>
                </div>
            </dl>
        </div>

        <div class="mt-4">
            <button type="submit" class="btn btn-primary">
                <i data-lucide="save" class="h-4 w-4"></i> Simpan Profil
            </button>
        </div>
    </form>

    <form method="post" action="<?= e(url('/profile/password')) ?>" class="card p-4" novalidate>
        <?= csrf_field() ?>
        <h2 class="mb-1 text-sm font-semibold text-slate-900">Ganti Password</h2>
        <p class="mb-4 text-xs text-slate-500">
            Masukkan password saat ini. Setelah berhasil, semua sesi lain Anda diakhiri.
        </p>

        <?php if ($activeForm === 'password' && !empty($errorMessage) && $errors !== []): ?>
            <div class="mb-3 flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-2.5 text-xs text-rose-800" role="alert">
                <i data-lucide="alert-triangle" class="mt-0.5 h-3.5 w-3.5 shrink-0"></i>
                <span><?= e($errorMessage) ?></span>
            </div>
        <?php endif; ?>

        <div class="space-y-4">
            <div>
                <label for="current_password" class="label">Password Saat Ini <span class="text-rose-500">*</span></label>
                <div class="relative">
                    <input id="current_password" name="current_password" type="password"
                           class="input pr-20 <?= $fieldError('current_password') !== '' ? 'border-rose-400' : '' ?>"
                           required autocomplete="current-password">
                    <button type="button" data-pw-toggle="current_password" aria-pressed="false" aria-controls="current_password"
                            class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded-md px-2 py-1 text-xs font-semibold text-brand-600 hover:bg-brand-50">
                        Lihat
                    </button>
                </div>
                <?php if ($fieldError('current_password') !== ''): ?>
                    <p class="mt-1 text-xs font-medium text-rose-600"><?= e($fieldError('current_password')) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="password" class="label">Password Baru <span class="text-rose-500">*</span></label>
                <div class="relative">
                    <input id="password" name="password" type="password"
                           class="input pr-20 <?= $fieldError('password') !== '' ? 'border-rose-400' : '' ?>"
                           required minlength="10" autocomplete="new-password">
                    <button type="button" data-pw-toggle="password" aria-pressed="false" aria-controls="password"
                            class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded-md px-2 py-1 text-xs font-semibold text-brand-600 hover:bg-brand-50">
                        Lihat
                    </button>
                </div>
                <?php if ($fieldError('password') !== ''): ?>
                    <p class="mt-1 text-xs font-medium text-rose-600"><?= e($fieldError('password')) ?></p>
                <?php else: ?>
                    <p class="help">Minimal 10 karakter, memuat huruf dan angka, berbeda dari password lama.</p>
                <?php endif; ?>
            </div>

            <div>
                <label for="password_confirmation" class="label">Ulangi Password Baru <span class="text-rose-500">*</span></label>
                <div class="relative">
                    <input id="password_confirmation" name="password_confirmation" type="password" class="input pr-20"
                           required minlength="10" autocomplete="new-password">
                    <button type="button" data-pw-toggle="password_confirmation" aria-pressed="false" aria-controls="password_confirmation"
                            class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded-md px-2 py-1 text-xs font-semibold text-brand-600 hover:bg-brand-50">
                        Lihat
                    </button>
                </div>
            </div>
        </div>

        <div class="mt-4">
            <button type="submit" class="btn btn-primary">
                <i data-lucide="key-round" class="h-4 w-4"></i> Simpan Password Baru
            </button>
        </div>
    </form>
</div>
