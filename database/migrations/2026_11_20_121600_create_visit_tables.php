<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('color', 45)->nullable();
            $table->unsignedInteger('default_time')->default(30);
            $table->timestamps();
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users');
            $table->foreignId('cabinet_id')->constrained('users');
            $table->foreignId('doctor_id')->constrained('users');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('visit_type_id')->constrained('visit_types');
            $table->dateTime('visit_starts');
            $table->dateTime('visit_ends');
            $table->text('comment')->nullable();
            $table->string('customer_informed')->nullable();
            $table->timestamps();

            $table->index('visit_starts');
            $table->index('customer_informed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
        Schema::dropIfExists('visit_types');
    }
};
