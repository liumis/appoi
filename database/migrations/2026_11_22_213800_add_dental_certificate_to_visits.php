<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->date('dental_issued_on')->nullable();
            $table->string('dental_primary_status', 16)->nullable();
            $table->unsignedTinyInteger('dental_primary_k')->nullable();
            $table->unsignedTinyInteger('dental_primary_p')->nullable();
            $table->unsignedTinyInteger('dental_primary_i')->nullable();
            $table->string('dental_permanent_status', 16)->nullable();
            $table->unsignedTinyInteger('dental_permanent_k')->nullable();
            $table->unsignedTinyInteger('dental_permanent_p')->nullable();
            $table->unsignedTinyInteger('dental_permanent_i')->nullable();
            $table->string('dental_bite', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->dropColumn([
                'dental_issued_on',
                'dental_primary_status',
                'dental_primary_k',
                'dental_primary_p',
                'dental_primary_i',
                'dental_permanent_status',
                'dental_permanent_k',
                'dental_permanent_p',
                'dental_permanent_i',
                'dental_bite',
            ]);
        });
    }
};
