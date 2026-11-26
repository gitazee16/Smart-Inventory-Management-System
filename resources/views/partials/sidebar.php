<?php
/**
 * Sidebar: grup menu difilter berdasarkan role pengguna.
 * Item menu berasal dari app/Config/navigation.php (hanya route yang nyata).
 *
 * @var string $currentPath
 */
$navRole = (string) (auth_user()['role'] ?? 'staff');
$groups = require SMARTA_BASE . '/app/Config/navigation.php';
$path = $currentPath ?? '/';

$isActive = static function (string $path, array $match): bool {
    foreach ($match as $candidate) {
        $candidate = rtrim($candidate, '/');
        if ($candidate === '') {
            if ($path === '/') {
                return true;
            }
            continue;
        }
        if ($path === $candidate || str_starts_with($path, $candidate . '/')) {
            return true;
        }
    }

    return false;
};
?>
<aside data-sidebar class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-slate-200 bg-white transition-transform duration-200 lg:translate-x-0">
    <div class="flex h-16 items-center justify-between gap-2 border-b border-slate-100 px-4">
        <a href="<?= e(url('/')) ?>" class="flex items-center gap-2.5">
            <span class="grid h-9 w-9 place-items-center rounded-xl bg-brand-600 text-sm font-black text-white">S</span>
            <span class="leading-tight">
                <span class="block text-sm font-bold tracking-[0.18em] text-slate-900">SMARTA</span>
                <span class="block text-[11px] text-slate-500">Inventory System</span>
            </span>
        </a>
        <button type="button" data-drawer-close class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Tutup menu">
            <i data-lucide="x" class="h-5 w-5"></i>
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 pb-4" aria-label="Menu utama">
        <?php foreach ($groups as $group): ?>
            <?php
            $items = array_values(array_filter(
                $group['items'],
                static fn (array $item): bool => in_array($navRole, $item['roles'], true)
            ));
            ?>
            <?php if ($items === []) {
                continue;
            } ?>
            <p class="nav-group-label"><?= e($group['label']) ?></p>
            <ul class="space-y-1">
                <?php foreach ($items as $item): ?>
                    <?php $active = $isActive($path, $item['match']); ?>
                    <li>
                        <a href="<?= e(url($item['route'])) ?>"
                           class="nav-link <?= $active ? 'nav-link-active' : '' ?>"
                           <?= $active ? 'aria-current="page"' : '' ?>>
                            <i data-lucide="<?= e($item['icon']) ?>" class="h-4 w-4 shrink-0"></i>
                            <span><?= e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>

        <p class="nav-group-label">Sesi</p>
        <div class="rounded-lg bg-slate-50 px-3 py-2.5 text-[11px] leading-relaxed text-slate-500">
            Masuk sebagai <span class="font-semibold text-slate-700"><?= e(role_label($navRole)) ?></span>.
            Sesi berakhir setelah <?= (int) config('app.session.lifetime', 60) ?> menit tanpa aktivitas.
        </div>
    </nav>

    <div class="border-t border-slate-100 px-4 py-3 text-[11px] text-slate-400">
        SMARTA v1.0 · <?= e(date('Y')) ?>
    </div>
</aside>
