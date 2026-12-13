<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('type', 20);
            $table->unsignedTinyInteger('week_day');
            $table->string('time_start', 5);
            $table->string('time_end', 5);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();

            $table->index(['user_id', 'type', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_schedules');
    }
};
