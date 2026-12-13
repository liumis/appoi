<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('surname')->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email')->nullable();
            $table->text('comment')->nullable();
            $table->date('birthdate')->nullable();
            $table->string('status')->default('active');
            $table->boolean('accept_sms')->default(false);
            $table->boolean('accept_email')->default(false);
            $table->timestamps();

            $table->index('status');
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
