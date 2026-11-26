<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Renderer view PHP sederhana dengan dukungan layout.
 */
final class View
{
    /**
     * @param array<string,mixed> $data
     */
    public static function render(string $view, array $data = [], ?string $layout = null): string
    {
        $viewFile = SMARTA_BASE . '/resources/views/' . $view . '.php';

        if (!is_file($viewFile)) {
            throw new \RuntimeException('View tidak ditemukan: ' . $view);
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        if ($layout === null) {
            return $content;
        }

        $layoutFile = SMARTA_BASE . '/resources/views/' . $layout . '.php';
        if (!is_file($layoutFile)) {
            throw new \RuntimeException('Layout tidak ditemukan: ' . $layout);
        }

        ob_start();
        require $layoutFile;

        return (string) ob_get_clean();
    }
}
