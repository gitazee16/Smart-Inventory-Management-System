<?php

declare(strict_types=1);

/**
 * Helper format tampilan (tanggal Indonesia, angka, rupiah, status).
 */

if (!function_exists('format_date')) {
    function format_date(?string $datetime, string $fallback = '-'): string
    {
        if ($datetime === null || $datetime === '' || str_starts_with($datetime, '0000-00-00')) {
            return $fallback;
        }

        $timestamp = strtotime($datetime);

        return $timestamp === false ? $fallback : date('d M Y', $timestamp);
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime(?string $datetime, string $fallback = '-'): string
    {
        if ($datetime === null || $datetime === '' || str_starts_with($datetime, '0000-00-00')) {
            return $fallback;
        }

        $timestamp = strtotime($datetime);

        return $timestamp === false ? $fallback : date('d M Y H:i', $timestamp);
    }
}

if (!function_exists('format_number')) {
    function format_number(int|float|string|null $value, int $decimals = 0): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        return number_format((float) $value, $decimals, ',', '.');
    }
}

if (!function_exists('format_currency')) {
    function format_currency(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return 'Rp ' . number_format((float) $value, 2, ',', '.');
    }
}

if (!function_exists('stock_status')) {
    /**
     * Status stok dari angka stok & minimum stock.
     *
     * @return array{key:string,label:string,class:string}
     */
    function stock_status(int $stock, int $minStock): array
    {
        if ($stock <= 0) {
            return [
                'key'   => 'out',
                'label' => 'Habis',
                'class' => 'badge badge-danger',
            ];
        }

        if ($stock <= $minStock) {
            return [
                'key'   => 'low',
                'label' => 'Menipis',
                'class' => 'badge badge-warning',
            ];
        }

        return [
            'key'   => 'in',
            'label' => 'Aman',
            'class' => 'badge badge-success',
        ];
    }
}

if (!function_exists('transaction_type')) {
    /**
     * @return array{label:string,class:string}
     */
    function transaction_type(string $type): array
    {
        return match ($type) {
            'in'         => ['label' => 'Barang Masuk', 'class' => 'badge badge-success'],
            'out'        => ['label' => 'Barang Keluar', 'class' => 'badge badge-danger'],
            'reversal'   => ['label' => 'Koreksi', 'class' => 'badge badge-neutral'],
            'adjustment' => ['label' => 'Penyesuaian', 'class' => 'badge badge-info'],
            default      => ['label' => ucfirst($type), 'class' => 'badge badge-neutral'],
        };
    }
}

if (!function_exists('role_label')) {
    function role_label(string $role): string
    {
        return $role === 'admin' ? 'Admin' : 'Staff';
    }
}
