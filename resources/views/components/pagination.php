<?php
/**
 * Pagination server-side yang mempertahankan filter di query string.
 *
 * @var array{items:array<int,mixed>,total:int,page:int,pages:int,per_page:int,path:string,query:array<string,mixed>} $pagination
 */
$page = max(1, (int) $pagination['page']);
$pages = max(1, (int) $pagination['pages']);
$total = (int) $pagination['total'];
$perPage = max(1, (int) $pagination['per_page']);
$from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
$to = min($total, $page * $perPage);

$link = static function (int $target) use ($pagination): string {
    $query = $pagination['query'] ?? [];
    $query['page'] = $target;

    return url($pagination['path']) . '?' . http_build_query($query);
};

$start = max(1, min($page - 2, $pages - 4));
$end = min($pages, $start + 4);
?>
<div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
    <p class="text-xs text-slate-500">
        Menampilkan
        <span class="font-semibold text-slate-700"><?= format_number($from) ?>–<?= format_number($to) ?></span>
        dari <?= format_number($total) ?> data
    </p>

    <?php if ($pages > 1): ?>
        <nav class="flex flex-wrap items-center gap-1" aria-label="Navigasi halaman">
            <?php if ($page > 1): ?>
                <a href="<?= e($link($page - 1)) ?>" class="btn btn-sm btn-secondary" rel="prev">Sebelumnya</a>
            <?php else: ?>
                <span class="btn btn-sm btn-secondary cursor-not-allowed opacity-50" aria-disabled="true">Sebelumnya</span>
            <?php endif; ?>

            <?php for ($p = $start; $p <= $end; $p++): ?>
                <?php if ($p === $page): ?>
                    <span class="btn btn-sm btn-primary" aria-current="page"><?= format_number($p) ?></span>
                <?php else: ?>
                    <a href="<?= e($link($p)) ?>" class="btn btn-sm btn-secondary"><?= format_number($p) ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $pages): ?>
                <a href="<?= e($link($page + 1)) ?>" class="btn btn-sm btn-secondary" rel="next">Berikutnya</a>
            <?php else: ?>
                <span class="btn btn-sm btn-secondary cursor-not-allowed opacity-50" aria-disabled="true">Berikutnya</span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
