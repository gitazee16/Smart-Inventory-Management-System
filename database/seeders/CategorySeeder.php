<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * 5 kategori barang contoh.
 */
final class CategorySeeder
{
    public static function run(): void
    {
        $now = date('Y-m-d H:i:s');

        $categories = [
            ['ATK', 'Kertas, pulpen, pensil, dan perlengkapan tulis lainnya.'],
            ['Elektronik', 'Perangkat dan aksesoris elektronik kantor.'],
            ['Peralatan Kantor', 'Perlengkapan kerja sehari-hari di kantor.'],
            ['Kebersihan', 'Bahan dan alat kebersihan kantor.'],
            ['Konsumsi', 'Persediaan makanan dan minuman kantor.'],
        ];

        $stmt = Database::pdo()->prepare(
            'INSERT INTO categories (name, description, is_active, created_at, updated_at)
             VALUES (:name, :description, 1, :created_at, :updated_at)'
        );

        foreach ($categories as [$name, $description]) {
            $stmt->execute([
                'name'        => $name,
                'description' => $description,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }
}
