<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->text('diagnosis_complaint')->nullable()->after('diagnosis_circumstances');
            $table->text('diagnosis_anamnesis')->nullable()->after('diagnosis_complaint');
            $table->text('diagnosis_objective')->nullable()->after('diagnosis_anamnesis');
            $table->text('diagnosis_treatment')->nullable()->after('diagnosis_objective');
            $table->text('diagnosis_recommendations')->nullable()->after('diagnosis_treatment');
        });

        Schema::table('diagnosis_templates', function (Blueprint $table) {
            $table->text('complaint')->nullable()->after('circumstances');
            $table->text('anamnesis')->nullable()->after('complaint');
            $table->text('objective')->nullable()->after('anamnesis');
            $table->text('treatment')->nullable()->after('objective');
            $table->text('recommendations')->nullable()->after('treatment');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn([
                'diagnosis_complaint',
                'diagnosis_anamnesis',
                'diagnosis_objective',
                'diagnosis_treatment',
                'diagnosis_recommendations',
            ]);
        });

        Schema::table('diagnosis_templates', function (Blueprint $table) {
            $table->dropColumn(['complaint', 'anamnesis', 'objective', 'treatment', 'recommendations']);
        });
    }
};
