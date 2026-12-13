<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('prescription_type')->nullable();
            $table->text('prescription_name')->nullable();
            $table->text('prescription_substance')->nullable();
            $table->text('prescription_strength')->nullable();
            $table->text('prescription_form')->nullable();
            $table->text('prescription_making')->nullable();
            $table->text('prescription_dosage')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn([
                'prescription_type',
                'prescription_name',
                'prescription_substance',
                'prescription_strength',
                'prescription_form',
                'prescription_making',
                'prescription_dosage',
            ]);
        });
    }
};
