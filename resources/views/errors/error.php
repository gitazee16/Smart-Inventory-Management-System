<?php
/**
 * Halaman error umum (403/404/405/419/429/500).
 *
 * @var int $status
 * @var string $title
 * @var string $message
 */
$icons = [
    403 => 'shield-x',
    404 => 'search-x',
    405 => 'ban',
    419 => 'timer-off',
    429 => 'hourglass',
    500 => 'server-crash',
];
$icon = $icons[$status] ?? 'alert-triangle';
$isGuest = !auth_check();
?>
<div class="flex min-h-screen items-center justify-center px-4 py-10">
    <div class="w-full max-w-md">
        <div class="mb-6 flex items-center justify-center gap-3">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-600 text-sm font-black text-white">S</span>
            <div>
                <p class="text-sm font-bold tracking-[0.22em] text-slate-900">SMARTA</p>
                <p class="text-xs text-slate-500">Inventory Management System</p>
            </div>
        </div>

        <div class="card p-6 text-center">
            <span class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-rose-50 text-rose-600">
                <i data-lucide="<?= e($icon) ?>" class="h-6 w-6"></i>
            </span>
            <p class="mt-4 text-3xl font-black tracking-tight text-slate-900"><?= (int) $status ?></p>
            <h1 class="mt-1 text-lg font-semibold text-slate-900"><?= e($title) ?></h1>
            <?php if (!empty($message)): ?>
                <p class="mt-2 text-sm text-slate-500"><?= e($message) ?></p>
            <?php endif; ?>

            <div class="mt-6 flex flex-wrap items-center justify-center gap-2">
                <a href="<?= e($isGuest ? url('/login') : url('/')) ?>" class="btn btn-primary">
                    <i data-lucide="home" class="h-4 w-4"></i>
                    <?= $isGuest ? 'Ke halaman masuk' : 'Kembali ke dashboard' ?>
                </a>
                <?php if (!$isGuest): ?>
                    <form method="post" action="<?= e(url('/logout')) ?>" data-submit-once>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-secondary">
                            <i data-lucide="log-out" class="h-4 w-4"></i>
                            Keluar
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <p class="mt-6 text-center text-xs text-slate-400">
            Jika masalah berlanjut, hubungi administrator dan sertakan kode <?= (int) $status ?>.
        </p>
    </div>
</div>
