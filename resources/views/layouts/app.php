<?php
/**
 * Layout aplikasi: sidebar per role, topbar, area konten, footer.
 *
 * @var string $content
 * @var string $pageTitle
 * @var string $currentPath
 * @var array<int,array{label:string,url:?string}> $breadcrumbs
 * @var string|null $flashOk
 * @var string|null $flashError
 * @var string|null $scripts
 */
?>
<!doctype html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'SMARTA') ?> — SMARTA</title>
    <link rel="preload" href="<?= e(asset('fonts/inter-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="min-h-full bg-slate-50">
    <div data-drawer-overlay class="fixed inset-0 z-30 hidden bg-slate-900/50 lg:hidden"></div>

    <?= partial('partials/sidebar', ['currentPath' => $currentPath ?? '/']) ?>

    <div class="flex min-h-screen flex-col lg:pl-64">
        <?= partial('partials/topbar', ['breadcrumbs' => $breadcrumbs ?? []]) ?>

        <?= partial('partials/flash', [
            'flashOk'    => $flashOk ?? null,
            'flashError' => $flashError ?? null,
        ]) ?>

        <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
            <?= $content ?>
        </main>

        <footer class="border-t border-slate-200 px-4 py-4 text-xs text-slate-400 sm:px-6 lg:px-8">
            SMARTA Inventory Management System · <?= e(date('Y')) ?> ·
            zona waktu <?= e((string) config('app.timezone')) ?>
        </footer>
    </div>

    <?= $scripts ?? '' ?>
    <script src="<?= e(asset('vendor/lucide.min.js')) ?>" defer></script>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
