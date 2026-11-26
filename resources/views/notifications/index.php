<?php
/**
 * Halaman notifikasi pengguna.
 *
 * @var array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,path:string,query:array<string,mixed>} $pagination
 * @var int $unread
 */
$items = $pagination['items'];

$actions = '';
if ($unread > 0) {
    $actions = '<form method="post" action="' . e(url('/notifications/read-all')) . '" data-submit-once>'
        . csrf_field()
        . '<button type="submit" class="btn btn-secondary"><i data-lucide="check-check" class="h-4 w-4"></i> Tandai Semua Dibaca</button>'
        . '</form>';
}
?>

<?= partial('components/page-header', [
    'title'    => 'Notifikasi',
    'subtitle' => $unread > 0
        ? format_number($unread) . ' notifikasi belum dibaca.'
        : 'Semua notifikasi sudah dibaca.',
    'actions'  => $actions,
]) ?>

<?php if ($items === []): ?>
    <div class="card">
        <?= partial('components/empty-state', [
            'title'   => 'Belum ada notifikasi',
            'message' => 'Pemberitahuan stok menipis akan muncul di sini setelah transaksi mengurangi stok hingga batas minimum.',
            'icon'    => 'bell-off',
        ]) ?>
    </div>
<?php else: ?>
    <ul class="space-y-2">
        <?php foreach ($items as $note): ?>
            <?php
            $read = (int) $note['is_read'] === 1;
            $resolved = $note['resolved_at'] !== null;
            ?>
            <li class="card p-4 <?= $read ? '' : 'border-brand-200' ?>">
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl <?= $resolved ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600' ?>">
                        <i data-lucide="<?= $resolved ? 'check-circle-2' : 'triangle-alert' ?>" class="h-4 w-4"></i>
                    </span>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-semibold <?= $read ? 'text-slate-700' : 'text-slate-900' ?>"><?= e($note['title']) ?></p>
                            <?= partial('components/badge', [
                                'label' => $read ? 'Sudah dibaca' : 'Baru',
                                'tone'  => $read ? 'neutral' : 'info',
                            ]) ?>
                            <?php if ($resolved): ?>
                                <?= partial('components/badge', ['label' => 'Selesai', 'tone' => 'success']) ?>
                            <?php endif; ?>
                        </div>
                        <p class="mt-1 text-xs leading-relaxed text-slate-600"><?= e($note['message']) ?></p>
                        <p class="mt-1 text-[11px] text-slate-400">
                            <?= e(format_datetime((string) $note['created_at'])) ?>
                            <?php if ($resolved): ?>
                                · selesai <?= e(format_datetime($note['resolved_at'])) ?>
                            <?php endif; ?>
                        </p>
                    </div>

                    <div class="flex shrink-0 flex-col items-end gap-2">
                        <?php if (!empty($note['product_id'])): ?>
                            <a href="<?= e(url('/products/' . (int) $note['product_id'])) ?>" class="btn btn-sm btn-secondary">Barang</a>
                        <?php endif; ?>
                        <?php if (!$read): ?>
                            <form method="post" action="<?= e(url('/notifications/' . (int) $note['id'] . '/read')) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-secondary">Tandai dibaca</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>

    <?= partial('components/pagination', ['pagination' => $pagination]) ?>
<?php endif; ?>
