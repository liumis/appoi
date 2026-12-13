<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('e025_espbi_id')->nullable();
            $table->timestamp('e025_signed_at')->nullable();
            $table->string('diagnosis_espbi_id')->nullable();
            $table->timestamp('diagnosis_signed_at')->nullable();
            $table->string('referral_espbi_id')->nullable();
            $table->timestamp('referral_signed_at')->nullable();
            $table->string('prescription_espbi_id')->nullable();
            $table->timestamp('prescription_signed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn([
                'e025_espbi_id',
                'e025_signed_at',
                'diagnosis_espbi_id',
                'diagnosis_signed_at',
                'referral_espbi_id',
                'referral_signed_at',
                'prescription_espbi_id',
                'prescription_signed_at',
            ]);
        });
    }
};
