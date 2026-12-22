<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->timestamp('private_key_saved_at')->nullable()->after('private_key');
        });

        DB::table('company_settings')
            ->whereNotNull('private_key')
            ->where('private_key', '!=', '')
            ->whereNull('private_key_saved_at')
            ->update([
                'private_key_saved_at' => DB::raw('updated_at'),
            ]);
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('private_key_saved_at');
        });
    }
};
