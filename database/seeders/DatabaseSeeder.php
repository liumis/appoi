<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@appoi.test'],
            [
                'username' => 'admin',
                'name' => 'Admin',
                'surname' => null,
                'status' => UserStatus::Active,
                'roles' => [UserRole::Admin],
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $this->call(PriceItemSeeder::class);
    }
}
