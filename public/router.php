<?php

declare(strict_types=1);

/**
 * Router untuk PHP built-in server (opsional, untuk development tanpa Apache):
 *
 *   php -S 127.0.0.1:8000 -t public public/router.php
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;

if ($path !== '/' && is_file($file)) {
    return false; // biarkan server menyajikan file statis
}

require __DIR__ . '/index.php';
