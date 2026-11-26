<?php
/**
 * Shell minimal untuk login & halaman error (tanpa sidebar).
 *
 * @var string $content
 * @var string $pageTitle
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
    <?= $content ?>

    <script src="<?= e(asset('vendor/lucide.min.js')) ?>" defer></script>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
