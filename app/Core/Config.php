<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Penyimpan konfigurasi aplikasi (hasil require app/Config/*.php).
 */
final class Config
{
    /** @var array<string,mixed> */
    private static array $items = [];

    public static function load(): void
    {
        self::$items = [
            'app'      => require dirname(__DIR__) . '/Config/app.php',
            'database' => require dirname(__DIR__) . '/Config/database.php',
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = self::$items;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * @return array<string,mixed>
     */
    public static function all(): array
    {
        return self::$items;
    }
}
