<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->string('name')->nullable()->after('date');
            $table->string('surname')->nullable()->after('name');
            $table->string('phone', 60)->nullable()->after('surname');
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropColumn(['name', 'surname', 'phone']);
        });
    }
};
