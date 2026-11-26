<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Pengguna demo: 2 admin aktif, 1 staff aktif, 1 staff nonaktif.
 * Password hanya disimpan sebagai hash (password_hash).
 */
final class UserSeeder
{
    /**
     * @return array<string,string> username => password plain (hanya untuk laporan CLI)
     */
    public static function run(): array
    {
        $now = date('Y-m-d H:i:s');

        $users = [
            [
                'full_name' => 'Super Admin',
                'username'  => 'admin',
                'email'     => 'admin@smarta.test',
                'password'  => 'Admin123!@#',
                'role'      => 'admin',
                'is_active' => 1,
            ],
            [
                'full_name' => 'Manager Operasional',
                'username'  => 'manager',
                'email'     => 'manager@smarta.test',
                'password'  => 'Manager123!@#',
                'role'      => 'admin',
                'is_active' => 1,
            ],
            [
                'full_name' => 'Staff Gudang',
                'username'  => 'staff',
                'email'     => 'staff@smarta.test',
                'password'  => 'Staff123!@#',
                'role'      => 'staff',
                'is_active' => 1,
            ],
            [
                'full_name' => 'Staff Nonaktif',
                'username'  => 'staff2',
                'email'     => 'staff2@smarta.test',
                'password'  => 'Staff123!@#',
                'role'      => 'staff',
                'is_active' => 0,
            ],
        ];

        $stmt = Database::pdo()->prepare(
            'INSERT INTO users
                (full_name, username, email, password_hash, role, is_active,
                 password_changed_at, must_change_password, created_at, updated_at)
             VALUES
                (:full_name, :username, :email, :password_hash, :role, :is_active,
                 :password_changed_at, 0, :created_at, :updated_at)'
        );

        $credentials = [];
        foreach ($users as $user) {
            $stmt->execute([
                'full_name'           => $user['full_name'],
                'username'            => $user['username'],
                'email'               => $user['email'],
                'password_hash'       => password_hash($user['password'], PASSWORD_DEFAULT),
                'role'                => $user['role'],
                'is_active'           => $user['is_active'],
                'password_changed_at' => $now,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);

            $credentials[$user['username']] = $user['password'];
        }

        return $credentials;
    }
}
