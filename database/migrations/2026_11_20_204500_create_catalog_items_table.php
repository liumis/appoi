<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->string('catalog', 32);
            $table->string('code', 64);
            $table->text('name');
            $table->timestamps();

            $table->unique(['catalog', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');
    }
};
