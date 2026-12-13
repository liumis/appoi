<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_types', function (Blueprint $table) {
            $table->boolean('non_functional')->default(false)->after('default_time');
        });

        DB::table('visit_types')
            ->whereIn('name', ['ATOSTOGOS', 'Kursai', 'Pietūs', 'REZERVUOTAS LAIKAS', 'test sms'])
            ->update(['non_functional' => true]);
    }

    public function down(): void
    {
        Schema::table('visit_types', function (Blueprint $table) {
            $table->dropColumn('non_functional');
        });
    }
};
