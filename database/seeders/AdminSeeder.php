<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    /**
     * Seed admin accounts strictly from environment variables (never hardcoded in code).
     */
    public function run(): void
    {
        $roles = [
            ['username' => 'superadmin', 'name' => 'Super Admin', 'role' => 'super_admin', 'env' => 'SUPERADMIN'],
            ['username' => 'admin', 'name' => 'Admin Utama', 'role' => 'admin', 'env' => 'ADMIN'],
            ['username' => 'operator', 'name' => 'Operator Sirkulasi', 'role' => 'operator', 'env' => 'OPERATOR'],
        ];

        $sharedPassword = trim((string) env('SEED_ADMIN_DEFAULT_PASSWORD', ''));

        foreach ($roles as $item) {
            $prefix = $item['env'];
            $email = trim((string) env("SEED_{$prefix}_EMAIL", ''));
            $password = trim((string) env("SEED_{$prefix}_PASSWORD", '')) ?: $sharedPassword;

            if ($email === '' || $password === '') {
                $this->command?->warn(
                    "AdminSeeder: akun [{$item['username']}] dilewati karena SEED_{$prefix}_EMAIL atau password belum diisi di .env."
                );
                continue;
            }

            Admin::updateOrCreate(
                ['username' => $item['username']],
                [
                    'username'  => $item['username'],
                    'name'      => $item['name'],
                    'email'     => $email,
                    'role'      => $item['role'],
                    'is_active' => true,
                    'password'  => Hash::make($password),
                ]
            );
        }
    }
}
