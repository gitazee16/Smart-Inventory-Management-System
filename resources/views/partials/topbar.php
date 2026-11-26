<?php
/**
 * Topbar: tombol drawer (mobile), breadcrumb, dropdown profil.
 *
 * @var array<int,array{label:string,url:?string}> $breadcrumbs
 */
$u = auth_user();
$initial = mb_strtoupper(mb_substr((string) ($u['full_name'] ?? '?'), 0, 1));
?>
<header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
    <button type="button" data-drawer-open class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" aria-label="Buka menu">
        <i data-lucide="menu" class="h-5 w-5"></i>
    </button>

    <nav aria-label="Breadcrumb" class="min-w-0 flex-1">
        <ol class="flex items-center gap-2 text-sm">
            <?php foreach ($breadcrumbs as $index => $crumb): ?>
                <?php if ($index > 0): ?>
                    <li aria-hidden="true" class="text-slate-300">/</li>
                <?php endif; ?>
                <li class="min-w-0 truncate <?= $crumb['url'] === null ? 'font-semibold text-slate-900' : 'text-slate-500' ?>">
                    <?php if ($crumb['url'] !== null): ?>
                        <a href="<?= e(url($crumb['url'])) ?>" class="hover:text-slate-900"><?= e($crumb['label']) ?></a>
                    <?php else: ?>
                        <?= e($crumb['label']) ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </nav>

    <?php
    $bell = \App\Services\NotificationService::bell((int) ($u['id'] ?? 0));
    $unread = (int) $bell['unread'];
    ?>
    <div class="relative shrink-0" data-dropdown>
        <button type="button" data-dropdown-toggle aria-expanded="false" aria-label="Notifikasi"
                class="relative rounded-xl border border-slate-200 bg-white p-2 text-slate-600 hover:bg-slate-50">
            <i data-lucide="bell" class="h-5 w-5"></i>
            <?php if ($unread > 0): ?>
                <span class="absolute -right-1.5 -top-1.5 grid h-5 min-w-[1.25rem] place-items-center rounded-full bg-rose-500 px-1 text-[10px] font-bold leading-none text-white"
                      data-notification-badge><?= format_number($unread) ?></span>
            <?php endif; ?>
        </button>

        <div data-dropdown-panel class="absolute right-0 mt-2 hidden w-80 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-3 py-2.5">
                <p class="text-sm font-semibold text-slate-900">Notifikasi</p>
                <span class="text-[11px] text-slate-500"><?= format_number($unread) ?> belum dibaca</span>
            </div>

            <?php if ($bell['items'] === []): ?>
                <p class="px-3 py-4 text-xs text-slate-500">Belum ada notifikasi.</p>
            <?php else: ?>
                <ul class="max-h-72 divide-y divide-slate-100 overflow-y-auto">
                    <?php foreach ($bell['items'] as $note): ?>
                        <?php $unreadItem = (int) $note['is_read'] === 0 && $note['resolved_at'] === null; ?>
                        <li>
                            <a href="<?= e(url('/notifications')) ?>" class="flex gap-2 px-3 py-2.5 hover:bg-slate-50">
                                <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full <?= $unreadItem ? 'bg-rose-500' : 'bg-slate-300' ?>"></span>
                                <span class="min-w-0">
                                    <span class="block truncate text-xs font-semibold <?= $unreadItem ? 'text-slate-900' : 'text-slate-600' ?>"><?= e($note['title']) ?></span>
                                    <span class="mt-0.5 block text-[11px] leading-snug text-slate-500"><?= e($note['message']) ?></span>
                                    <span class="mt-0.5 block text-[11px] text-slate-400"><?= e(format_datetime((string) $note['created_at'])) ?></span>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <a href="<?= e(url('/notifications')) ?>" class="block border-t border-slate-100 px-3 py-2 text-center text-xs font-semibold text-brand-700 hover:bg-slate-50">
                Lihat semua notifikasi
            </a>
        </div>
    </div>

    <div class="relative shrink-0" data-dropdown>
        <button type="button" data-dropdown-toggle aria-expanded="false"
                class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2 py-1.5 text-left hover:bg-slate-50">
            <span class="grid h-7 w-7 place-items-center rounded-full bg-brand-100 text-xs font-bold text-brand-700"><?= e($initial) ?></span>
            <span class="hidden sm:block">
                <span class="block max-w-[16ch] truncate text-xs font-semibold text-slate-800"><?= e($u['full_name'] ?? '-') ?></span>
                <span class="block text-[11px] text-slate-500"><?= e(role_label((string) ($u['role'] ?? 'staff'))) ?></span>
            </span>
            <i data-lucide="chevron-down" class="h-4 w-4 text-slate-400"></i>
        </button>

        <div data-dropdown-panel class="absolute right-0 mt-2 hidden w-60 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg">
            <div class="border-b border-slate-100 px-3 py-2.5">
                <p class="truncate text-sm font-semibold text-slate-900"><?= e($u['full_name'] ?? '-') ?></p>
                <p class="truncate text-xs text-slate-500"><?= e($u['email'] ?? '-') ?></p>
                <p class="mt-1 text-[11px] text-slate-400">Role: <?= e(role_label((string) ($u['role'] ?? 'staff'))) ?></p>
            </div>
            <a href="<?= e(url('/profile')) ?>" class="flex items-center gap-2 border-t border-slate-100 px-3 py-2.5 text-left text-sm font-medium text-slate-700 hover:bg-slate-50">
                <i data-lucide="user-round" class="h-4 w-4"></i> Profil Saya
            </a>
            <form method="post" action="<?= e(url('/logout')) ?>" data-submit-once>
                <?= csrf_field() ?>
                <button type="submit" class="flex w-full items-center gap-2 px-3 py-2.5 text-left text-sm font-medium text-rose-600 hover:bg-rose-50">
                    <i data-lucide="log-out" class="h-4 w-4"></i> Keluar
                </button>
            </form>
        </div>
    </div>
</header>
