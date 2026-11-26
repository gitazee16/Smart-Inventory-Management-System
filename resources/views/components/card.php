<?php
/**
 * Kartu dengan header opsional.
 *
 * @var string|null $title
 * @var string|null $subtitle
 * @var string|null $actions HTML
 * @var string $content HTML isi kartu
 * @var string|null $class kelas tambahan pembungkus
 * @var bool|null $flush tanpa padding isi
 */
?>
<section class="card <?= e($class ?? '') ?>">
    <?php if (!empty($title) || !empty($actions)): ?>
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
            <div class="min-w-0">
                <?php if (!empty($title)): ?>
                    <h2 class="text-sm font-semibold text-slate-900"><?= e($title) ?></h2>
                <?php endif; ?>
                <?php if (!empty($subtitle)): ?>
                    <p class="text-xs text-slate-500"><?= e($subtitle) ?></p>
                <?php endif; ?>
            </div>
            <?php if (!empty($actions)): ?>
                <div class="shrink-0"><?= $actions ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="<?= !empty($flush) ? '' : 'p-4' ?>"><?= $content ?? '' ?></div>
</section>
