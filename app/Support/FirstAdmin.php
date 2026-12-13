<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Nauja aplinka be vartotojų gauna laikiną admin/admin, kad būtų galima prisijungti ir importuoti duomenis.
 * Importas vartotojus pakeičia, todėl šis vartotojas dingsta.
 */
class FirstAdmin
{
    public static function createWhenNoUsers(): bool
    {
        if (DB::table('users')->exists()) {
            return false;
        }

        DB::table('users')->insert([
            'name' => 'Admin',
            'username' => 'admin',
            'email' => 'admin@appoi.app',
            'password' => Hash::make('admin'),
            'status' => 'active',
            'roles' => json_encode(['admin']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return true;
    }
}
