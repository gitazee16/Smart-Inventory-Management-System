<?php
/**
 * Log aktivitas (append-only) dengan filter dan pagination.
 *
 * @var array{q:string,user:int,action:string,module:string,date_from:string,date_to:string} $filters
 * @var array{users:array<int,array<string,mixed>>,actions:array<int,string>,modules:array<int,string>} $options
 * @var array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,path:string,query:array<string,mixed>} $pagination
 */
$items = $pagination['items'];
$hasFilter = $filters['q'] !== '' || $filters['user'] > 0 || $filters['action'] !== ''
    || $filters['module'] !== '' || $filters['date_from'] !== '' || $filters['date_to'] !== '';

$tone = static function (string $action): string {
    return match (true) {
        $action === 'login'                    => 'success',
        $action === 'logout'                   => 'neutral',
        str_contains($action, 'delete')        => 'danger',
        str_contains($action, 'create')        => 'success',
        str_contains($action, 'update')        => 'info',
        str_contains($action, 'reset')         => 'warning',
        str_contains($action, 'failed'),
        str_contains($action, 'blocked'),
        $action === 'access_denied'            => 'danger',
        default                                => 'neutral',
    };
};
?>

<?= partial('components/page-header', [
    'title'    => 'Log Aktivitas',
    'subtitle' => 'Jejak audit seluruh aksi penting: siapa, kapan, dari IP mana. Hanya bisa dibaca.',
]) ?>

<div class="card mb-4 p-3">
    <form method="get" action="<?= e(url('/activity-logs')) ?>" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12">
        <div class="relative lg:col-span-4">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
            <input type="search" name="q" value="<?= e($filters['q']) ?>" class="input pl-9"
                   placeholder="Cari deskripsi, pengguna, aksi, atau IP" maxlength="150" aria-label="Cari log">
        </div>

        <div class="lg:col-span-2">
            <select name="user" class="input" aria-label="Filter pengguna">
                <option value="">Semua pengguna</option>
                <?php foreach ($options['users'] as $option): ?>
                    <option value="<?= (int) $option['id'] ?>" <?= $filters['user'] === (int) $option['id'] ? 'selected' : '' ?>>
                        <?= e($option['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="lg:col-span-2">
            <select name="module" class="input" aria-label="Filter modul">
                <option value="">Semua modul</option>
                <?php foreach ($options['modules'] as $module): ?>
                    <option value="<?= e($module) ?>" <?= $filters['module'] === $module ? 'selected' : '' ?>><?= e($module) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="lg:col-span-2">
            <select name="action" class="input" aria-label="Filter aksi">
                <option value="">Semua aksi</option>
                <?php foreach ($options['actions'] as $action): ?>
                    <option value="<?= e($action) ?>" <?= $filters['action'] === $action ? 'selected' : '' ?>><?= e($action) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="lg:col-span-1">
            <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" class="input" aria-label="Tanggal mulai">
        </div>

        <div class="lg:col-span-1">
            <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" class="input" aria-label="Tanggal akhir">
        </div>

        <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-12">
            <button type="submit" class="btn btn-secondary"><i data-lucide="filter" class="h-4 w-4"></i> Terapkan</button>
            <span class="text-xs text-slate-500"><?= format_number($pagination['total']) ?> entri</span>
            <?php if ($hasFilter): ?>
                <a href="<?= e(url('/activity-logs')) ?>" class="btn btn-ghost">Reset filter</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ($items === []): ?>
    <div class="card">
        <?= partial('components/empty-state', [
            'title'   => $hasFilter ? 'Log tidak ditemukan' : 'Belum ada aktivitas',
            'message' => $hasFilter
                ? 'Tidak ada log yang cocok dengan filter. Ubah kata kunci atau rentang tanggal.'
                : 'Aktivitas login, perubahan data, dan transaksi akan tercatat di sini.',
            'icon'    => $hasFilter ? 'search-x' : 'scroll-text',
        ]) ?>
    </div>
<?php else: ?>
    <div class="table-shell">
        <table class="data-table max-sm:min-w-[64rem]">
            <thead>
                <tr>
                    <th scope="col" class="whitespace-nowrap">Waktu</th>
                    <th scope="col" class="whitespace-nowrap">Pengguna</th>
                    <th scope="col" class="whitespace-nowrap">Aksi</th>
                    <th scope="col" class="whitespace-nowrap">Modul</th>
                    <th scope="col">Deskripsi</th>
                    <th scope="col" class="whitespace-nowrap">IP</th>
                    <th scope="col" class="whitespace-nowrap text-right">Detail</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500"><?= e(format_datetime((string) $row['created_at'])) ?></td>
                        <td class="whitespace-nowrap text-slate-700"><?= e($row['user_name']) ?></td>
                        <td class="whitespace-nowrap">
                            <span class="badge badge-<?= e($tone((string) $row['action'])) ?> font-mono text-[10px]"><?= e($row['action']) ?></span>
                        </td>
                        <td class="whitespace-nowrap text-xs text-slate-500"><?= e($row['module']) ?></td>
                        <td class="max-w-[26rem] truncate text-slate-600"><?= e($row['description']) ?></td>
                        <td class="whitespace-nowrap font-mono text-xs text-slate-500"><?= e($row['ip_address']) ?></td>
                        <td class="whitespace-nowrap text-right">
                            <a href="<?= e(url('/activity-logs/' . (int) $row['id'])) ?>" class="btn btn-sm btn-secondary">Detail</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= partial('components/pagination', ['pagination' => $pagination]) ?>
<?php endif; ?>

<p class="mt-4 text-xs text-slate-400">
    Log bersifat append-only: tidak ada tombol atau endpoint untuk mengubah maupun menghapus entri.
    Password, hash, dan token tidak pernah dicatat.
</p>
