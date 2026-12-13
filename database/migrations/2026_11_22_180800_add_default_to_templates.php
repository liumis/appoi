<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'arrival_templates',
            'visit_descriptions',
            'diagnosis_templates',
            'referral_templates',
            'prescription_templates',
        ] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->boolean('is_default')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'arrival_templates',
            'visit_descriptions',
            'diagnosis_templates',
            'referral_templates',
            'prescription_templates',
        ] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('is_default');
            });
        }
    }
};
