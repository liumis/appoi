<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->text('e025_complaint')->nullable();
            $table->text('e025_anamnesis')->nullable();
            $table->text('e025_objective')->nullable();
            $table->text('e025_plan')->nullable();
            $table->text('e025_tests')->nullable();
            $table->text('e025_treatment')->nullable();
            $table->text('e025_recommendations')->nullable();
            $table->text('e025_remarks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn([
                'e025_complaint',
                'e025_anamnesis',
                'e025_objective',
                'e025_plan',
                'e025_tests',
                'e025_treatment',
                'e025_recommendations',
                'e025_remarks',
            ]);
        });
    }
};
