<?php
/**
 * Detail satu entri log aktivitas (baca saja).
 *
 * @var array<string,mixed> $log
 */
$fields = [
    'Waktu'         => format_datetime((string) $log['created_at']),
    'Pengguna'      => (string) $log['user_name'] . ($log['user_id'] !== null ? ' (ID ' . (int) $log['user_id'] . ')' : ''),
    'Aksi'          => (string) $log['action'],
    'Modul'         => (string) $log['module'],
    'Entitas'       => $log['entity_type'] !== null
        ? (string) $log['entity_type'] . ($log['entity_id'] !== null ? ' #' . (int) $log['entity_id'] : '')
        : '-',
    'Alamat IP'     => (string) $log['ip_address'],
    'User Agent'    => (string) $log['user_agent'],
];
?>

<?= partial('components/page-header', [
    'title'    => 'Detail Log Aktivitas',
    'subtitle' => 'Entri #' . (int) $log['id'] . ' — catatan audit tidak dapat diubah.',
    'actions'  => '<a href="' . e(url('/activity-logs')) . '" class="btn btn-secondary"><i data-lucide="arrow-left" class="h-4 w-4"></i> Kembali ke Log</a>',
]) ?>

<div class="max-w-3xl space-y-4">
    <div class="card p-4">
        <h2 class="mb-2 text-sm font-semibold text-slate-900">Deskripsi</h2>
        <p class="whitespace-pre-line break-words text-sm leading-relaxed text-slate-700"><?= e($log['description']) ?></p>
    </div>

    <div class="card overflow-hidden">
        <table class="w-full text-sm">
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($fields as $label => $value): ?>
                    <tr>
                        <th scope="row" class="w-40 bg-slate-50/60 px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <?= e($label) ?>
                        </th>
                        <td class="break-words px-4 py-2.5 <?= $label === 'Aksi' ? 'font-mono text-xs' : '' ?> text-slate-700">
                            <?= e($value) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
