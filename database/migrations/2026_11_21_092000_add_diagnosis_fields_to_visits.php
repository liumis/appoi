<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('diagnosis_code')->nullable();
            $table->string('diagnosis_type')->nullable();
            $table->string('diagnosis_status')->nullable();
            $table->string('diagnosis_verification')->nullable();
            $table->string('diagnosis_severity')->nullable();
            $table->date('diagnosis_date')->nullable();
            $table->text('diagnosis_notes')->nullable();
            $table->text('diagnosis_circumstances')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn([
                'diagnosis_code',
                'diagnosis_type',
                'diagnosis_status',
                'diagnosis_verification',
                'diagnosis_severity',
                'diagnosis_date',
                'diagnosis_notes',
                'diagnosis_circumstances',
            ]);
        });
    }
};
