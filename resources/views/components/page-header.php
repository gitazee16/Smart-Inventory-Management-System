<?php
/**
 * Judul halaman + deskripsi + area aksi (opsional).
 *
 * @var string $title
 * @var string|null $subtitle
 * @var string|null $actions HTML tombol/aksi
 */
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl"><?= e($title) ?></h1>
        <?php if (!empty($subtitle)): ?>
            <p class="mt-1 text-sm text-slate-500"><?= e($subtitle) ?></p>
        <?php endif; ?>
    </div>
    <?php if (!empty($actions)): ?>
        <div class="flex shrink-0 flex-wrap items-center gap-2"><?= $actions ?></div>
    <?php endif; ?>
</div>
