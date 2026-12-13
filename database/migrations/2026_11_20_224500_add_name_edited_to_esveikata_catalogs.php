<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['catalog_items', 'diagnoses', 'prescriptions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->boolean('name_edited')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['catalog_items', 'diagnoses', 'prescriptions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('name_edited');
            });
        }
    }
};
