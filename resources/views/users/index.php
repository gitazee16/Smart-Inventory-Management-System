<?php
/**
 * Daftar pengguna + filter role/status + pagination (admin).
 *
 * @var array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,per_page:int,path:string,query:array<string,mixed>} $pagination
 * @var array<string,int> $summary
 * @var string $search
 * @var string $roleFilter
 * @var string $statusFilter
 * @var array{username:string,name:string,password:string}|null $temporary
 */
$items = $pagination['items'];
$hasFilter = $search !== '' || $roleFilter !== '' || $statusFilter !== '';
$selfId = (int) (auth_user()['id'] ?? 0);
?>

<?= partial('components/page-header', [
    'title'    => 'Manajemen Pengguna',
    'subtitle' => 'Kelola akun administrator dan staff, atur status, dan reset password.',
    'actions'  => '<a href="' . e(url('/users/create')) . '" class="btn btn-primary"><i data-lucide="user-plus" class="h-4 w-4"></i> Tambah Pengguna</a>',
]) ?>

<?php if ($temporary !== null): ?>
    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4" role="status">
        <div class="flex items-start gap-3">
            <i data-lucide="key-round" class="mt-0.5 h-5 w-5 shrink-0 text-amber-600"></i>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-amber-900">
                    Password sementara untuk <?= e($temporary['name']) ?> (<?= e($temporary['username']) ?>)
                </p>
                <p class="mt-2 break-all rounded-lg border border-amber-300 bg-white px-3 py-2 font-mono text-base font-bold tracking-wider text-slate-900">
                    <?= e($temporary['password']) ?>
                </p>
                <p class="mt-2 text-xs text-amber-800">
                    Tampil hanya sekali dan tidak tersimpan di log. Serahkan kepada pengguna melalui saluran aman.
                    Pengguna wajib mengganti password saat masuk berikutnya.
                </p>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Total Pengguna</p>
        <p class="text-lg font-bold text-slate-900"><?= format_number($summary['total']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Admin Aktif</p>
        <p class="text-lg font-bold text-brand-700"><?= format_number($summary['admin_active']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Staff Aktif</p>
        <p class="text-lg font-bold text-emerald-600"><?= format_number($summary['staff_active']) ?></p>
    </div>
    <div class="card px-3 py-2">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Nonaktif</p>
        <p class="text-lg font-bold text-slate-700"><?= format_number($summary['inactive']) ?></p>
        <p class="text-[11px] text-slate-400"><?= format_number($summary['must_change']) ?> wajib ganti password</p>
    </div>
</div>

<div class="card mb-4 p-3">
    <form method="get" action="<?= e(url('/users')) ?>" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12">
        <div class="relative lg:col-span-5">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
            <input type="search" name="q" value="<?= e($search) ?>" class="input pl-9"
                   placeholder="Cari nama, username, atau email" maxlength="150" aria-label="Cari pengguna">
        </div>

        <div class="lg:col-span-2">
            <select name="role" class="input" aria-label="Filter role">
                <option value="">Semua role</option>
                <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                <option value="staff" <?= $roleFilter === 'staff' ? 'selected' : '' ?>>Staff</option>
            </select>
        </div>

        <div class="lg:col-span-2">
            <select name="status" class="input" aria-label="Filter status akun">
                <option value="">Semua status</option>
                <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option>
                <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>

        <div class="flex items-center gap-2 lg:col-span-3">
            <button type="submit" class="btn btn-secondary"><i data-lucide="filter" class="h-4 w-4"></i> Terapkan</button>
            <?php if ($hasFilter): ?>
                <a href="<?= e(url('/users')) ?>" class="btn btn-ghost">Reset filter</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ($items === []): ?>
    <div class="card">
        <?= partial('components/empty-state', [
            'title'   => $hasFilter ? 'Pengguna tidak ditemukan' : 'Belum ada pengguna',
            'message' => $hasFilter
                ? 'Tidak ada pengguna yang cocok dengan filter. Ubah kata kunci atau reset filter.'
                : 'Tambahkan akun pertama untuk mulai bekerja.',
            'icon'    => $hasFilter ? 'search-x' : 'users',
            'action'  => $hasFilter
                ? ''
                : '<a href="' . e(url('/users/create')) . '" class="btn btn-primary"><i data-lucide="plus" class="h-4 w-4"></i> Tambah Pengguna</a>',
        ]) ?>
    </div>
<?php else: ?>
    <div class="table-shell">
        <table class="data-table max-sm:min-w-[56rem]">
            <thead>
                <tr>
                    <th scope="col">Pengguna</th>
                    <th scope="col" class="whitespace-nowrap">Username</th>
                    <th scope="col" class="whitespace-nowrap">Role</th>
                    <th scope="col" class="whitespace-nowrap">Status</th>
                    <th scope="col" class="whitespace-nowrap">Login Terakhir</th>
                    <th scope="col" class="whitespace-nowrap text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <?php
                    $active = (int) $row['is_active'] === 1;
                    $isSelf = (int) $row['id'] === $selfId;
                    $mustChange = (int) $row['must_change_password'] === 1;
                    ?>
                    <tr>
                        <td>
                            <p class="font-medium text-slate-900">
                                <?= e($row['full_name']) ?>
                                <?php if ($isSelf): ?>
                                    <span class="ml-1 badge badge-info">Akun Anda</span>
                                <?php endif; ?>
                            </p>
                            <p class="text-xs text-slate-500"><?= e($row['email']) ?></p>
                        </td>
                        <td class="whitespace-nowrap font-mono text-xs text-slate-600"><?= e($row['username']) ?></td>
                        <td class="whitespace-nowrap">
                            <?= partial('components/badge', [
                                'label' => role_label((string) $row['role']),
                                'tone'  => (string) $row['role'] === 'admin' ? 'info' : 'neutral',
                            ]) ?>
                        </td>
                        <td class="whitespace-nowrap">
                            <?= partial('components/badge', [
                                'label' => $active ? 'Aktif' : 'Nonaktif',
                                'tone'  => $active ? 'success' : 'neutral',
                            ]) ?>
                            <?php if ($mustChange): ?>
                                <span class="ml-1 badge badge-warning">Wajib ganti password</span>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap text-xs text-slate-500">
                            <?= e(format_datetime($row['last_login_at'] ?? null, 'Belum pernah')) ?>
                        </td>
                        <td class="whitespace-nowrap text-right">
                            <div class="flex items-center justify-end gap-1">
                                <a href="<?= e(url('/users/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-secondary">Ubah</a>

                                <?php if ($isSelf): ?>
                                    <span class="btn btn-sm btn-secondary cursor-not-allowed opacity-50" aria-disabled="true"
                                          title="Akun sendiri tidak dapat dinonaktifkan">Nonaktifkan</span>
                                <?php else: ?>
                                    <form method="post" action="<?= e(url('/users/' . (int) $row['id'] . '/toggle')) ?>">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-secondary">
                                            <?= $active ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>

                                    <form method="post" action="<?= e(url('/users/' . (int) $row['id'] . '/reset-password')) ?>"
                                          data-confirm="Reset password &quot;<?= e($row['username']) ?>&quot;? Password lama langsung tidak berlaku dan semua sesinya diakhiri.">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-secondary">Reset Password</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= partial('components/pagination', ['pagination' => $pagination]) ?>
<?php endif; ?>

<p class="mt-4 text-xs text-slate-400">
    Sistem selalu menyisakan minimal satu administrator aktif. Penonaktifan dan reset password dicatat di log aktivitas.
</p>
