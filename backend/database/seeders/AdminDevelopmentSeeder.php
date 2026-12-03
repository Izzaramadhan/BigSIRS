<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\LegacyUserPermissionMapper;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminDevelopmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            abort(403, 'Seeder ini hanya untuk environment lokal atau testing.');
        }

        $username = config('auth.dev_admin_username') ?: env('DEV_ADMIN_USERNAME');
        $password = env('DEV_ADMIN_PASSWORD');

        if (! $username || ! $password) {
            $this->command->warn('DEV_ADMIN_USERNAME atau DEV_ADMIN_PASSWORD belum diatur di .env. Seeder diabaikan.');

            return;
        }

        User::updateOrCreate(
            ['username' => $username],
            [
                'name' => 'Administrator',
                'email' => 'admin@example.com',
                'role' => User::ROLE_ADMIN,
                'permissions' => User::ADMIN_DEFAULT_PERMISSIONS,
                'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
                'password' => Hash::make($password),
            ]
        );

        $this->command->info('Admin user seeded successfully.');
    }
}
