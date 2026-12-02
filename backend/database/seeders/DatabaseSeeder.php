<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\LegacyUserPermissionMapper;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (User::count() === 0) {
            User::factory()->admin()->create([
                'name' => 'Administrator',
                'username' => 'admin',
                'email' => 'admin@example.com',
                'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
            ]);
        }

        $this->call([
            StockMutationSeeder::class,
            StockOpnameSeeder::class,
        ]);
    }
}
