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
            $table->string('specialty_codes', 255)->nullable()->after('ipr_reception_id');
        });

        DB::table('company_settings')
            ->whereNull('specialty_codes')
            ->update(['specialty_codes' => '2261']);
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('specialty_codes');
        });
    }
};
