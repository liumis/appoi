<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arrival_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('help_type')->nullable();
            $table->string('event_class')->nullable();
            $table->string('encounter_type')->nullable();
            $table->string('service_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('arrival_templates');
    }
};
