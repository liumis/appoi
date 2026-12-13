<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('espbi_pin')->nullable()->after('espbi_practitioner_id');
        });

        foreach (DB::table('users')->get(['id', 'roles']) as $user) {
            $roles = json_decode((string) $user->roles, true);

            if (! is_array($roles) || ! in_array('doctor', $roles, true)) {
                continue;
            }

            DB::table('users')->where('id', $user->id)->update([
                'espbi_pin' => Hash::make('0000'),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('espbi_pin');
        });
    }
};
