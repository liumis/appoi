<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('id');
            $table->string('surname')->nullable()->after('name');
            $table->string('phone', 50)->nullable()->after('surname');
            $table->string('status')->default('active')->after('email');
            $table->text('position')->nullable()->after('phone');
            $table->json('roles')->nullable()->after('position');
        });

        $taken = [];

        foreach (DB::table('users')->orderBy('id')->get(['id', 'email']) as $user) {
            $base = strstr((string) $user->email, '@', true) ?: 'user';
            $base = str($base)->slug('_')->toString() ?: 'user';
            $username = $base;
            $suffix = 1;

            while (isset($taken[$username]) || DB::table('users')->where('username', $username)->exists()) {
                $username = $base.'_'.$suffix;
                $suffix++;
            }

            $taken[$username] = true;

            DB::table('users')->where('id', $user->id)->update([
                'username' => $username,
                'status' => 'active',
                'roles' => json_encode(['admin']),
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'surname', 'phone', 'status', 'position', 'roles']);
        });
    }
};
