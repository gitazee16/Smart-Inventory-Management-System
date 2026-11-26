<?php
/**
 * Empty state: ikon, judul, penjelasan, aksi opsional.
 *
 * @var string $title
 * @var string|null $message
 * @var string $icon
 * @var string|null $action HTML
 */
?>
<div class="flex flex-col items-center justify-center px-4 py-10 text-center">
    <span class="grid h-11 w-11 place-items-center rounded-full bg-slate-100 text-slate-400">
        <i data-lucide="<?= e($icon ?? 'inbox') ?>" class="h-5 w-5"></i>
    </span>
    <p class="mt-3 text-sm font-semibold text-slate-700"><?= e($title) ?></p>
    <?php if (!empty($message)): ?>
        <p class="mt-1 max-w-sm text-xs text-slate-500"><?= e($message) ?></p>
    <?php endif; ?>
    <?php if (!empty($action)): ?>
        <div class="mt-4"><?= $action ?></div>
    <?php endif; ?>
</div>
