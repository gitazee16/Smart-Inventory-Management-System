<?php
/**
 * Halaman login final (Tailwind).
 *
 * @var string|null $error
 * @var string $identifier
 * @var string|null $flashError
 * @var string|null $flashOk
 * @var string $tagline
 * @var string $appName
 */
?>
<div class="grid min-h-screen lg:grid-cols-2">
    <div class="relative hidden flex-col justify-between overflow-hidden bg-brand-700 p-10 text-white lg:flex">
        <div class="absolute -right-24 -top-24 h-72 w-72 rounded-full bg-brand-500/40 blur-2xl"></div>
        <div class="absolute -bottom-28 -left-24 h-80 w-80 rounded-full bg-brand-900/50 blur-2xl"></div>

        <div class="relative flex items-center gap-3">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-white/15 text-sm font-black ring-1 ring-white/30">S</span>
            <div>
                <p class="text-sm font-bold tracking-[0.22em]">SMARTA</p>
                <p class="text-xs text-brand-100"><?= e($appName) ?></p>
            </div>
        </div>

        <div class="relative max-w-md">
            <h1 class="text-3xl font-bold leading-snug">Kelola stok dengan catatan yang bisa ditelusuri.</h1>
            <p class="mt-3 text-sm text-brand-100"><?= e($tagline) ?>.</p>

            <ul class="mt-8 space-y-4 text-sm">
                <li class="flex items-start gap-3">
                    <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-white/15">
                        <i data-lucide="layers" class="h-4 w-4"></i>
                    </span>
                    <span>Setiap perubahan stok tercatat di stock ledger dan bisa direkonsiliasi.</span>
                </li>
                <li class="flex items-start gap-3">
                    <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-white/15">
                        <i data-lucide="shield-check" class="h-4 w-4"></i>
                    </span>
                    <span>Akses Admin dan Staff dipisahkan dan diperiksa di sisi server.</span>
                </li>
                <li class="flex items-start gap-3">
                    <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-white/15">
                        <i data-lucide="history" class="h-4 w-4"></i>
                    </span>
                    <span>Audit log mencatat login, perubahan data, dan akses yang ditolak.</span>
                </li>
            </ul>
        </div>

        <p class="relative text-xs text-brand-200">© <?= e(date('Y')) ?> SMARTA</p>
    </div>

    <div class="flex items-center justify-center px-4 py-10 sm:px-8">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex items-center gap-3 lg:hidden">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-600 text-sm font-black text-white">S</span>
                <div>
                    <p class="text-sm font-bold tracking-[0.22em] text-slate-900">SMARTA</p>
                    <p class="text-xs text-slate-500">Inventory Management System</p>
                </div>
            </div>

            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Masuk ke akun Anda</h1>
            <p class="mt-1 text-sm text-slate-500">Gunakan username atau email yang diberikan administrator.</p>

            <?php if (!empty($flashOk)): ?>
                <div class="mt-5 flex items-start gap-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
                    <i data-lucide="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0"></i>
                    <span><?= e($flashOk) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($flashError)): ?>
                <div class="mt-5 flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
                    <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>
                    <span><?= e($flashError) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="mt-5 flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
                    <i data-lucide="alert-circle" class="mt-0.5 h-4 w-4 shrink-0"></i>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('/login')) ?>" class="mt-6 space-y-4" data-submit-once novalidate>
                <?= csrf_field() ?>

                <div>
                    <label for="identifier" class="label">Username atau Email</label>
                    <input
                        id="identifier"
                        name="identifier"
                        type="text"
                        class="input"
                        value="<?= e($identifier) ?>"
                        maxlength="150"
                        autocomplete="username"
                        autofocus
                        required
                    >
                </div>

                <div>
                    <label for="password" class="label">Password</label>
                    <div class="relative">
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="input pr-20"
                            maxlength="255"
                            autocomplete="current-password"
                            required
                        >
                        <button type="button" data-pw-toggle="password" aria-pressed="false" aria-controls="password"
                                class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded-md px-2 py-1 text-xs font-semibold text-brand-600 hover:bg-brand-50">
                            Lihat
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-full">
                    <i data-lucide="log-in" class="h-4 w-4"></i>
                    Masuk
                </button>
            </form>

            <p class="mt-6 text-center text-xs text-slate-500">
                Lupa password? Hubungi administrator untuk reset.
            </p>
        </div>
    </div>
</div>
