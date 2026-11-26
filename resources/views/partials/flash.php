<?php
/**
 * Flash message sebagai toast (auto-dismiss oleh app.js).
 *
 * @var string|null $flashOk
 * @var string|null $flashError
 */
?>
<?php if (!empty($flashOk) || !empty($flashError)): ?>
    <div class="pointer-events-none fixed right-4 top-20 z-50 flex w-[min(22rem,calc(100vw-2rem))] flex-col gap-2">
        <?php if (!empty($flashOk)): ?>
            <div data-toast class="toast toast-success">
                <i data-lucide="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0"></i>
                <p class="flex-1 text-sm font-medium"><?= e($flashOk) ?></p>
                <button type="button" data-toast-close class="rounded p-0.5 text-slate-400 hover:text-slate-600" aria-label="Tutup notifikasi">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
        <?php endif; ?>

        <?php if (!empty($flashError)): ?>
            <div data-toast class="toast toast-error">
                <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>
                <p class="flex-1 text-sm font-medium"><?= e($flashError) ?></p>
                <button type="button" data-toast-close class="rounded p-0.5 text-slate-400 hover:text-slate-600" aria-label="Tutup notifikasi">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
