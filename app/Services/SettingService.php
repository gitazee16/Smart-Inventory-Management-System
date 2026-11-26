<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AppException;
use App\Core\Database;

/**
 * Pengaturan aplikasi tersimpan di tabel `settings`.
 *
 * Hanya key pada whitelist yang boleh dibaca/ditulis. Perubahan dicatat ke
 * activity log dengan daftar key yang berubah (tanpa nilai rahasia).
 */
final class SettingService
{
    /**
     * Definisi key: nilai default, tipe, grup, label, dan keterangan.
     *
     * @var array<string,array{value:string,type:string,group:string,label:string,help:string}>
     */
    private const KEYS = [
        'app.name' => [
            'value' => 'SMARTA Inventory Management System',
            'type'  => 'string',
            'group' => 'app',
            'label' => 'Nama aplikasi',
            'help'  => 'Ditampilkan pada halaman masuk.',
        ],
        'app.company' => [
            'value' => 'PT SMARTA Nusantara',
            'type'  => 'string',
            'group' => 'app',
            'label' => 'Nama perusahaan',
            'help'  => 'Nama organisasi pemilik inventori.',
        ],
        'app.timezone' => [
            'value' => 'Asia/Jakarta',
            'type'  => 'string',
            'group' => 'app',
            'label' => 'Zona waktu',
            'help'  => 'Acuan tanggal & jam pada seluruh pencatatan.',
        ],
        'inventory.low_stock_notify' => [
            'value' => '1',
            'type'  => 'bool',
            'group' => 'inventory',
            'label' => 'Notifikasi stok menipis',
            'help'  => 'Buat notifikasi saat stok produk mencapai batas minimum.',
        ],
        'security.session_lifetime' => [
            'value' => '60',
            'type'  => 'int',
            'group' => 'security',
            'label' => 'Batas idle sesi (menit)',
            'help'  => 'Kebijakan idle timeout; nilai runtime dibaca dari konfigurasi environment.',
        ],
        'security.max_login_attempts' => [
            'value' => '5',
            'type'  => 'int',
            'group' => 'security',
            'label' => 'Maksimum percobaan login',
            'help'  => 'Jumlah kegagalan sebelum akun/IP diblokir sementara.',
        ],
        'security.lockout_minutes' => [
            'value' => '15',
            'type'  => 'int',
            'group' => 'security',
            'label' => 'Durasi blokir (menit)',
            'help'  => 'Lama blokir setelah batas percobaan terlampaui.',
        ],
    ];

    /**
     * Seluruh pengaturan (DB digabung dengan default), dikelompokkan.
     *
     * @return array<string,array<string,array{key:string,label:string,help:string,type:string,value:string}>>
     */
    public static function grouped(): array
    {
        $values = self::values();
        $groups = [
            'app'       => 'Identitas Aplikasi',
            'inventory' => 'Kebijakan Stok',
            'security'  => 'Keamanan',
        ];

        $result = [];
        foreach ($groups as $group => $title) {
            $result[$group] = ['title' => $title, 'items' => []];

            foreach (self::KEYS as $key => $meta) {
                if ($meta['group'] !== $group) {
                    continue;
                }

                $result[$group]['items'][$key] = [
                    'key'   => $key,
                    'label' => $meta['label'],
                    'help'  => $meta['help'],
                    'type'  => $meta['type'],
                    'value' => $values[$key] ?? $meta['value'],
                ];
            }
        }

        return $result;
    }

    /**
     * Daftar key pengaturan yang diizinkan.
     *
     * @return array<int,string>
     */
    public static function keys(): array
    {
        return array_keys(self::KEYS);
    }

    /**
     * Nilai satu pengaturan; fallback ke default bila belum ada di database.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        if (!isset(self::KEYS[$key])) {
            return $default;
        }

        $values = self::values();

        return $values[$key] ?? ($default ?? self::KEYS[$key]['value']);
    }

    /**
     * @return array<string,string>
     */
    public static function values(): array
    {
        $values = [];
        foreach (self::KEYS as $key => $meta) {
            $values[$key] = $meta['value'];
        }

        try {
            $rows = Database::pdo()->query('SELECT `key`, `value` FROM settings')->fetchAll();
        } catch (\Throwable) {
            // Tabel belum ada (mis. saat migrasi): pakai default.
            return $values;
        }

        foreach ($rows as $row) {
            $key = (string) $row['key'];
            if (isset(self::KEYS[$key])) {
                $values[$key] = (string) ($row['value'] ?? '');
            }
        }

        return $values;
    }

    /**
     * Simpan pengaturan dari form. Mengembalikan daftar key yang benar-benar berubah.
     *
     * @param array<string,mixed> $input
     * @return array<int,string>
     */
    public static function update(array $input, ?int $userId = null): array
    {
        $normalized = [];
        $errors = [];

        foreach (self::KEYS as $key => $meta) {
            $raw = $input[$key] ?? null;

            if ($meta['type'] === 'bool') {
                $normalized[$key] = $raw === '1' || $raw === 1 || $raw === true ? '1' : '0';
                continue;
            }

            $value = is_string($raw) ? trim($raw) : (string) ($raw ?? '');

            if ($meta['type'] === 'int') {
                if (!preg_match('/^\d+$/', $value)) {
                    $errors[$key] = $meta['label'] . ' harus berupa angka bulat.';
                    continue;
                }
                $int = (int) $value;
                [$min, $max] = match ($key) {
                    'security.session_lifetime'   => [5, 480],
                    'security.max_login_attempts' => [3, 20],
                    'security.lockout_minutes'    => [1, 60],
                    default                       => [0, 1000000],
                };
                if ($int < $min || $int > $max) {
                    $errors[$key] = $meta['label'] . ' harus antara ' . $min . ' dan ' . $max . '.';
                    continue;
                }
                $normalized[$key] = (string) $int;
                continue;
            }

            // string
            if ($value === '') {
                $errors[$key] = $meta['label'] . ' wajib diisi.';
                continue;
            }

            if ($key === 'app.timezone') {
                $allowed = ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'];
                if (!in_array($value, $allowed, true)) {
                    $errors[$key] = 'Zona waktu tidak valid.';
                    continue;
                }
            }

            $maxLength = $key === 'app.name' ? 80 : ($key === 'app.company' ? 120 : 60);
            if (mb_strlen($value) < 2 || mb_strlen($value) > $maxLength) {
                $errors[$key] = $meta['label'] . ' harus 2–' . $maxLength . ' karakter.';
                continue;
            }

            $normalized[$key] = $value;
        }

        if ($errors !== []) {
            throw new AppException('Periksa kembali pengaturan.', $errors);
        }

        $current = self::values();
        $changed = [];

        foreach ($normalized as $key => $value) {
            if (($current[$key] ?? null) !== $value) {
                $changed[] = $key;
            }
        }

        if ($changed === []) {
            return [];
        }

        $now = date('Y-m-d H:i:s');
        $pdo = Database::pdo();

        Database::transaction(static function () use ($normalized, $changed, $now, $pdo, $userId): void {
            $stmt = $pdo->prepare(
                'INSERT INTO settings (`key`, `value`, `type`, `group`, updated_by, updated_at)
                 VALUES (:key, :value, :type, :group, :updated_by, :updated_at)
                 ON DUPLICATE KEY UPDATE
                    `value` = VALUES(`value`),
                    updated_by = VALUES(updated_by),
                    updated_at = VALUES(updated_at)'
            );

            foreach ($changed as $key) {
                $stmt->execute([
                    'key'        => $key,
                    'value'      => $normalized[$key],
                    'type'       => self::KEYS[$key]['type'],
                    'group'      => self::KEYS[$key]['group'],
                    'updated_by' => $userId,
                    'updated_at' => $now,
                ]);
            }

            ActivityLogService::log([
                'action'      => 'settings.update',
                'module'      => 'settings',
                'description' => 'Mengubah pengaturan: ' . implode(', ', $changed) . '.',
                'entity_type' => 'settings',
                'entity_id'   => null,
                'user_id'     => $userId,
            ]);
        });

        return $changed;
    }

    /**
     * @return array<string,string>
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::KEYS as $key => $meta) {
            $labels[$key] = $meta['label'];
        }

        return $labels;
    }
}
