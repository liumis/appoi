<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->timestamp('espbi_arrived_at')->nullable();
            $table->string('espbi_encounter_ref')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('personal_code', 11)->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('espbi_practitioner_id', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn(['espbi_arrived_at', 'espbi_encounter_ref']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('personal_code');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('espbi_practitioner_id');
        });
    }
};
