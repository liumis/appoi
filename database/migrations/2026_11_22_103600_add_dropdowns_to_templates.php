<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diagnosis_templates', function (Blueprint $table) {
            $table->string('code')->nullable()->after('name');
            $table->string('type')->nullable()->after('code');
            $table->string('status')->nullable()->after('type');
            $table->string('verification')->nullable()->after('status');
            $table->string('severity')->nullable()->after('verification');
        });

        Schema::table('referral_templates', function (Blueprint $table) {
            $table->string('type')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('diagnosis_templates', function (Blueprint $table) {
            $table->dropColumn(['code', 'type', 'status', 'verification', 'severity']);
        });

        Schema::table('referral_templates', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
