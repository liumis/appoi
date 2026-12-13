<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->text('referral_complaint')->nullable()->after('referral_note');
            $table->text('referral_anamnesis')->nullable()->after('referral_complaint');
            $table->text('referral_objective')->nullable()->after('referral_anamnesis');
            $table->text('referral_treatment')->nullable()->after('referral_objective');
        });

        Schema::table('referral_templates', function (Blueprint $table) {
            $table->text('complaint')->nullable()->after('note');
            $table->text('anamnesis')->nullable()->after('complaint');
            $table->text('objective')->nullable()->after('anamnesis');
            $table->text('treatment')->nullable()->after('objective');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn([
                'referral_complaint',
                'referral_anamnesis',
                'referral_objective',
                'referral_treatment',
            ]);
        });

        Schema::table('referral_templates', function (Blueprint $table) {
            $table->dropColumn(['complaint', 'anamnesis', 'objective', 'treatment']);
        });
    }
};
