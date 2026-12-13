<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescription_templates', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->text('name');
            $table->text('substance')->nullable();
            $table->text('strength')->nullable();
            $table->text('form')->nullable();
            $table->text('making')->nullable();
            $table->text('dosage');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_templates');
    }
};
