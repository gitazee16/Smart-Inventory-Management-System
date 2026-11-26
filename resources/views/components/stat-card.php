<?php
/**
 * Kartu statistik untuk dashboard.
 *
 * @var string $label
 * @var string|int $value
 * @var string|null $hint
 * @var string $icon nama ikon Lucide
 * @var string $tone brand|success|warning|danger|info
 */
$tone = $tone ?? 'brand';
$tones = [
    'brand'   => 'bg-brand-50 text-brand-600',
    'success' => 'bg-emerald-50 text-emerald-600',
    'warning' => 'bg-amber-50 text-amber-600',
    'danger'  => 'bg-rose-50 text-rose-600',
    'info'    => 'bg-sky-50 text-sky-600',
];
$iconClass = $tones[$tone] ?? $tones['brand'];
?>
<div class="card flex items-start justify-between gap-3 p-4">
    <div class="min-w-0">
        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500"><?= e($label) ?></p>
        <p class="mt-1 text-2xl font-bold leading-tight text-slate-900"><?= e($value ?? '0') ?></p>
        <?php if (!empty($hint)): ?>
            <p class="mt-1 text-xs text-slate-500"><?= e($hint) ?></p>
        <?php endif; ?>
    </div>
    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl <?= $iconClass ?>">
        <i data-lucide="<?= e($icon ?? 'box') ?>" class="h-5 w-5"></i>
    </span>
</div>
